<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEventMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFile;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFileMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ForbiddenException;
use OCA\Vereinsbuchhaltung\Exception\PeriodClosedException;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCA\Vereinsbuchhaltung\Service\NumberRangeService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementEventLog;
use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementMailService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementPaymentReverter;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementSettings;
use OCA\Vereinsbuchhaltung\Service\TravelDetails;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Statusmaschine, Rechte und Zählung der Auslagenerstattung
 * (docs/specs/reimbursement-design.md §4).
 *
 * Mapper sind durch einfache Ablagen im Speicher ersetzt, die Historie läuft
 * über den echten {@see ReimbursementEventLog}: so prüft jeder Test auch, dass
 * die Hash-Kette am Ende stimmt.
 */
class ReimbursementServiceTest extends TestCase {

	private const IBAN = 'DE89370400440532013000';

	/** @var array<int, Reimbursement> */
	private array $reimbursements = [];
	/** @var list<ReimbursementEvent> */
	private array $events = [];
	/** @var list<OpenItem> */
	private array $openItems = [];

	private ReimbursementSettings&MockObject $settings;
	private ReimbursementFileService&MockObject $files;
	private ReimbursementFileMapper&MockObject $fileMapper;
	private ReimbursementMailService&MockObject $mail;
	private JournalMapper&MockObject $journals;
	private AuditService&MockObject $audit;
	private BookingService&MockObject $booking;
	private JournalService&MockObject $journalService;
	private ReimbursementPaymentReverter&MockObject $reverter;
	private PeriodService&MockObject $periods;
	private ?Reimbursement $paidByJournal = null;
	private int $numberCounter = 0;

	/** @var list<string> Verwalter, die nach Einstellung freigeben dürfen */
	private array $approvers = ['vera', 'viktor', 'valentin'];
	private int $required = 2;

	protected function setUp(): void {
		$this->reimbursements = [];
		$this->events = [];
		$this->openItems = [];
		$this->approvers = ['vera', 'viktor', 'valentin'];
		$this->required = 2;

		$this->settings = $this->createMock(ReimbursementSettings::class);
		$this->settings->method('isEnabled')->willReturn(true);
		$this->settings->method('requiredApprovals')->willReturnCallback(fn (): int => $this->required);
		$this->settings->method('approverUids')->willReturnCallback(fn (): array => $this->approvers);
		$this->settings->method('approversFor')->willReturnCallback(
			fn (string $uid): array => array_values(array_filter($this->approvers, static fn (string $a): bool => $a !== $uid)),
		);

		$this->files = $this->createMock(ReimbursementFileService::class);
		$this->files->method('add')->willReturnCallback(function (Reimbursement $r, string $name): ReimbursementFile {
			$file = new ReimbursementFile();
			$file->setId(1);
			$file->setReimbursementId($r->getId());
			$file->setFileName($name);
			return $file;
		});
		$this->files->method('duplicatesOf')->willReturn([]);

		$this->fileMapper = $this->createMock(ReimbursementFileMapper::class);
		$this->mail = $this->createMock(ReimbursementMailService::class);
		$this->journals = $this->createMock(JournalMapper::class);
		$this->journals->method('find')->willReturn(new Journal());
		$this->audit = $this->createMock(AuditService::class);
		$this->booking = $this->createMock(BookingService::class);
		$this->journalService = $this->createMock(JournalService::class);
		$this->reverter = $this->createMock(ReimbursementPaymentReverter::class);
		$this->periods = $this->createMock(PeriodService::class);
		$this->numberCounter = 0;
	}

	private function service(): ReimbursementService {
		$mapper = $this->createMock(ReimbursementMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Reimbursement $r): Reimbursement {
			$r->setId(count($this->reimbursements) + 1);
			$this->reimbursements[$r->getId()] = $r;
			return $r;
		});
		$mapper->method('find')->willReturnCallback(function (int $id): Reimbursement {
			return $this->reimbursements[$id] ?? throw new DoesNotExistException('nope');
		});
		$mapper->method('update')->willReturnArgument(0);
		$mapper->method('findPaidByJournal')->willReturnCallback(fn (): ?Reimbursement => $this->paidByJournal);
		$mapper->method('countTransferredApproved')->willReturnCallback(fn (): int => count(array_filter(
			$this->reimbursements,
			static fn (Reimbursement $r): bool => $r->getStatus() === Reimbursement::STATUS_APPROVED && $r->getTransferredAt() !== null,
		)));
		$mapper->method('pendingTotals')->willReturnCallback(function (): array {
			$totals = [];
			foreach ($this->reimbursements as $r) {
				if (in_array($r->getStatus(), Reimbursement::STATUSES_PENDING, true)) {
					$totals[$r->getStatus()]['count'] = ($totals[$r->getStatus()]['count'] ?? 0) + 1;
					$totals[$r->getStatus()]['cents'] = ($totals[$r->getStatus()]['cents'] ?? 0) + $r->getAmountCents();
				}
			}
			return $totals;
		});

		$mapper->method('transferTotals')->willReturn(['cents' => 1200, 'overdue' => 1]);

		$eventMapper = $this->createMock(ReimbursementEventMapper::class);
		$eventMapper->method('findLast')->willReturnCallback(function (int $id): ?ReimbursementEvent {
			$mine = array_values(array_filter($this->events, static fn (ReimbursementEvent $e): bool => $e->getReimbursementId() === $id));
			return $mine === [] ? null : $mine[count($mine) - 1];
		});
		$eventMapper->method('insert')->willReturnCallback(function (ReimbursementEvent $e): ReimbursementEvent {
			$e->setId(count($this->events) + 1);
			$this->events[] = $e;
			return $e;
		});
		$eventMapper->method('findByReimbursement')->willReturnCallback(
			fn (int $id): array => array_values(array_filter($this->events, static fn (ReimbursementEvent $e): bool => $e->getReimbursementId() === $id)),
		);
		$eventMapper->method('approverUids')->willReturnCallback(function (int $id): array {
			$uids = [];
			foreach ($this->events as $e) {
				if ($e->getReimbursementId() !== $id) {
					continue;
				}
				if (in_array($e->getAction(), ReimbursementEvent::ACTIONS_VOIDING_APPROVALS, true)) {
					$uids = [];
				} elseif ($e->getAction() === ReimbursementEvent::ACTION_APPROVED) {
					$uids[] = $e->getActorUid();
				}
			}
			return array_values(array_unique($uids));
		});

		$openItemMapper = $this->createMock(OpenItemMapper::class);
		$openItemMapper->method('insert')->willReturnCallback(function (OpenItem $item): OpenItem {
			$item->setId(count($this->openItems) + 77);
			$this->openItems[$item->getId()] = $item;
			return $item;
		});
		$openItemMapper->method('find')->willReturnCallback(fn (int $id): OpenItem => $this->openItems[$id]);
		$openItemMapper->method('update')->willReturnArgument(0);

		$memberMapper = $this->createMock(MemberMapper::class);
		$memberMapper->method('find')->willReturnCallback(fn (int $id): Member => $this->member($id));

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime('2026-11-01 10:00:00'));

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$numbers = $this->createMock(NumberRangeService::class);
		$numbers->method('issue')->willReturnCallback(fn (): array => ['number' => sprintf('AUSL-2026-%04d', ++$this->numberCounter), 'rangeId' => 1]);

		return new ReimbursementService(
			$mapper,
			$this->fileMapper,
			$openItemMapper,
			$memberMapper,
			$this->journals,
			new ReimbursementEventLog($eventMapper, $time),
			$this->settings,
			$this->files,
			$this->mail,
			new IbanValidator($l10n),
			new TransactionRunner($this->createMock(IDBConnection::class)),
			$this->audit,
			$time,
			$l10n,
			$numbers,
			$this->booking,
			$this->journalService,
			$this->reverter,
			$this->periods,
		);
	}

	private function member(int $id = 1): Member {
		$member = new Member();
		$member->setId($id);
		$member->setFirstName('Anna');
		$member->setLastName('Musterfrau');
		return $member;
	}

	private function submit(ReimbursementService $service, string $actor = 'anna'): Reimbursement {
		return $this->submitWith($service, [], $actor);
	}

	/**
	 * Reicht mit gültigen Standardangaben ein; `$override` ersetzt einzelne davon (Schlüssel wie die
	 * Parameter von `ReimbursementService::submit()`).
	 *
	 * @param array<string,mixed> $override
	 */
	private function submitWith(ReimbursementService $service, array $override, string $actor = 'anna'): Reimbursement {
		return $service->submit(...array_replace([
			'member' => $this->member(),
			'amountCents' => 1250,
			'expenseDate' => '2026-10-15',
			'purpose' => 'Material Jugendfreizeit',
			'invoiceNumber' => 'R-2026-17',
			'supplier' => 'Bastelshop',
			'iban' => self::IBAN,
			'accountHolder' => 'Anna Musterfrau',
			'declarationAccepted' => true,
			'uploads' => [['name' => 'beleg.pdf', 'content' => '%PDF']],
			'actorUid' => $actor,
		], $override));
	}

	private function assertChainIsValid(ReimbursementService $service, int $id): void {
		$this->assertTrue(ReimbursementEventLog::verify($service->history($id)), 'Hash-Kette der Historie ist gebrochen');
	}

	// --- Einreichen ---------------------------------------------------------

	public function testEinreichenLegtAntragMitSchwellenSnapshotAnUndProtokolliert(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->assertSame(Reimbursement::STATUS_SUBMITTED, $r->getStatus());
		$this->assertSame(2, $r->getRequiredApprovals());
		$this->assertSame(1250, $r->getAmountCents());
		$this->assertSame(self::IBAN, $r->getIban());
		$this->assertSame('anna', $r->getSubmittedBy());

		$history = $service->history($r->getId());
		$this->assertCount(1, $history);
		$this->assertSame(ReimbursementEvent::ACTION_SUBMITTED, $history[0]->getAction());
		$this->assertSame(['beleg.pdf'], $history[0]->decodedData()['receipts']);
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testEinreichenNormalisiertDieIban(): void {
		$service = $this->service();
		$r = $this->submitWith($service, ['iban' => 'de89 3704 0044 0532 0130 00']);

		$this->assertSame(self::IBAN, $r->getIban());
	}

	public function testEinreichenOhneAktiveFunktionScheitert(): void {
		$settings = $this->createMock(ReimbursementSettings::class);
		$settings->method('isEnabled')->willReturn(false);
		$this->settings = $settings;

		$this->expectException(\InvalidArgumentException::class);
		$this->submit($this->service());
	}

	/** @param array<string,mixed> $override Abweichungen vom gültigen Antrag (siehe submitWith) */
	#[DataProvider('ungueltigeAntraege')]
	public function testEinreichenPrueftDieAngaben(array $override): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->submitWith($this->service(), $override);
	}

	public static function ungueltigeAntraege(): array {
		return [
			'Betrag null' => [['amountCents' => 0]],
			'Betrag negativ' => [['amountCents' => -5]],
			'Datum in der Zukunft' => [['expenseDate' => '2026-12-24']],
			'Datum kein Datum' => [['expenseDate' => 'gestern']],
			'Zweck leer' => [['purpose' => '   ']],
			'Zweck zu lang' => [['purpose' => str_repeat('x', 501)]],
			'Rechnungsnummer zu lang' => [['invoiceNumber' => str_repeat('1', 101)]],
			'Lieferant zu lang' => [['supplier' => str_repeat('x', 256)]],
			'Kontoinhaber zu lang' => [['accountHolder' => str_repeat('x', 256)]],
			'IBAN leer' => [['iban' => '  ']],
			'IBAN kaputt' => [['iban' => 'kein iban']],
			'Ohne Erklärung' => [['declarationAccepted' => false]],
			'Ohne Beleg' => [['uploads' => []]],
			'Zu viele Belege' => [['uploads' => array_fill(0, ReimbursementService::MAX_FILES + 1, ['name' => 'b.pdf', 'content' => '%PDF'])]],
			// Ungültiges UTF-8 ließe sich gespeichert nicht mehr als JSON ausliefern.
			'Zweck kein UTF-8' => [['purpose' => "Material \xC3\x28"]],
			'Rechnungsnummer kein UTF-8' => [['invoiceNumber' => "R-\xC3\x28"]],
			'Lieferant kein UTF-8' => [['supplier' => "Shop \xC3\x28"]],
			'Kontoinhaber kein UTF-8' => [['accountHolder' => "Anna \xC3\x28"]],
		];
	}

	public function testRechnungsnummerUndLieferantWerdenGespeichertLeereAlsNull(): void {
		$r = $this->submit($this->service());
		$this->assertSame('R-2026-17', $r->getInvoiceNumber());
		$this->assertSame('Bastelshop', $r->getSupplier());

		$r = $this->submitWith($this->service(), ['invoiceNumber' => '  ', 'supplier' => null]);
		$this->assertNull($r->getInvoiceNumber(), 'leere Angaben werden nicht als leerer Text gespeichert');
		$this->assertNull($r->getSupplier());
	}

	public function testKontoinhaberFehltDannGiltDerNameDesMitglieds(): void {
		$r = $this->submitWith($this->service(), ['accountHolder' => '  ']);

		$this->assertSame('Anna Musterfrau', $r->getAccountHolder());
	}

	public function testKontoinhaberWirdGetrimmtGespeichert(): void {
		$r = $this->submitWith($this->service(), ['accountHolder' => ' Familie Musterfrau ']);

		$this->assertSame('Familie Musterfrau', $r->getAccountHolder());
	}

	/**
	 * Feldinjektion in den GiroCode (Review 2026-11-18, Sicherheit I-1): der
	 * Kontoinhaber ist ein einzeiliges Feld. Ein Zeilenumbruch könnte im
	 * GiroCode eine eigene IBAN- und Betragszeile vortäuschen.
	 */
	#[DataProvider('kontoinhaberMitSteuerzeichen')]
	public function testKontoinhaberMitSteuerzeichenWirdAbgelehnt(string $holder): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Der Kontoinhaber darf keine Zeilenumbrüche oder Steuerzeichen enthalten.');
		$this->submitWith($this->service(), ['accountHolder' => $holder]);
	}

	public static function kontoinhaberMitSteuerzeichen(): array {
		return [
			'LF' => ["Max\nDE89370400440532013000\nEUR1234.00"],
			'CR' => ["Max\rMuster"],
			'Tab' => ["Max\tMuster"],
			'NUL' => ["Max\x00Muster"],
			'Zeilentrenner U+2028' => ["Max\u{2028}Muster"],
		];
	}

	public function testDieBestaetigteErklaerungStehtInDerHistorie(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->assertSame($service->declarationText(), $service->history($r->getId())[0]->decodedData()['declaration']);
		$this->assertStringContainsString('im Auftrag des Vereins', $service->declarationText());
		$this->assertChainIsValid($service, $r->getId());
	}

	// --- Reisekosten (#353) ------------------------------------------------------

	private function travel(): TravelDetails {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		return TravelDetails::fromInput([
			'destination' => 'Landesturnier Kassel',
			'start' => '2026-10-20T07:30',
			'end' => '2026-10-20T19:15',
			'items' => [
				['type' => 'travel', 'transport' => 'car', 'route' => 'Vereinsheim – Kassel', 'distanceKm' => 184, 'amountCents' => 5520],
				['type' => 'parking', 'note' => 'Parkhaus', 'amountCents' => 800],
			],
		], $l10n, true);
	}

	public function testReisekostenGehenOhneBelegUndOhneRechnungsangaben(): void {
		$service = $this->service();
		$travel = $this->travel();

		$r = $this->submitWith($service, [
			'amountCents' => 6320,
			'expenseDate' => '2026-10-20',
			'purpose' => 'Fahrt zum Landesturnier',
			'uploads' => [],
			'travel' => $travel,
		]);

		$this->assertTrue($r->isTravel());
		$this->assertSame(6320, $r->getAmountCents());
		$this->assertNull($r->getInvoiceNumber(), 'Eine Reise hat keine Rechnungsnummer');
		$this->assertNull($r->getSupplier());
		$this->assertSame($travel->toArray(), TravelDetails::decode($r->getTravelDetails()));
		$this->assertSame('travel', $r->jsonSerialize()['kind']);
		$submitted = $service->history($r->getId())[0]->decodedData();
		$this->assertSame('travel', $submitted['kind']);
		$this->assertArrayNotHasKey('travel', $submitted, 'Strecken gehören nicht in die unveränderliche Historie');
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testReisekostenBetragMussDerSummeDerPositionenEntsprechen(): void {
		$service = $this->service();
		$this->expectException(\InvalidArgumentException::class);
		$this->submitWith($service, ['amountCents' => 9999, 'expenseDate' => '2026-10-20', 'uploads' => [], 'travel' => $this->travel()]);
	}

	public function testGewoehnlicheAuslageBleibtArtExpense(): void {
		$r = $this->submit($this->service());
		$this->assertFalse($r->isTravel());
		$this->assertSame('expense', $r->getKind());
		$this->assertNull($r->getTravelDetails());
	}

	public function testMehrereRechnungenSindMehrereUnabhaengigeAntraege(): void {
		$service = $this->service();
		$first = $this->submitWith($service, ['purpose' => 'Noten', 'amountCents' => 1000]);
		$second = $this->submitWith($service, ['purpose' => 'Porto', 'amountCents' => 550]);

		$service->approve($first->getId(), 'vera');
		$service->reject($second->getId(), 'viktor', 'Privat');

		$this->assertSame(Reimbursement::STATUS_PARTIALLY_APPROVED, $first->getStatus());
		$this->assertSame(Reimbursement::STATUS_REJECTED, $second->getStatus());
		$this->assertNotSame($first->getId(), $second->getId());
	}

	public function testEinreichenScheitertWennNichtGenugFreigeberUebrigSind(): void {
		// Zwei Freigaben nötig, aber ohne den einreichenden Verwalter bleibt nur einer.
		$this->approvers = ['vera', 'viktor'];

		$this->expectException(\InvalidArgumentException::class);
		$this->submit($this->service(), 'vera');
	}

	// --- Freigeben ------------------------------------------------------------

	public function testErsteFreigabeMachtDenAntragTeilweiseFreigegebenOhnePosten(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$r = $service->approve($r->getId(), 'vera');

		$this->assertSame(Reimbursement::STATUS_PARTIALLY_APPROVED, $r->getStatus());
		$this->assertNull($r->getOpenItemId());
		$this->assertSame([], $this->openItems);
		$this->assertSame(['approved' => 1, 'required' => 2], $service->progress($r));
	}

	public function testLetzteNoetigeFreigabeLegtDenOffenenPostenAn(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$service->approve($r->getId(), 'vera');
		$r = $service->approve($r->getId(), 'viktor');

		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertNotNull($r->getDecidedAt());
		$this->assertCount(1, $this->openItems);
		$item = $this->openItems[$r->getOpenItemId()];
		$this->assertNull($item->getType(), 'Ein Typ machte den Posten zum Teil des Beitragsmoduls');
		$this->assertSame($r->getId(), $item->getReimbursementId());
		$this->assertSame(1250, $item->getAmountCents());
		$this->assertSame('open', $item->getStatus());
		$this->assertSame('Anna Musterfrau', $item->getDebtor());
		$this->assertSame('AUSL-' . $r->getId(), $item->getReference());
		$this->assertAuslageIstKeineForderung($item);
		$this->assertChainIsValid($service, $r->getId());
	}

	private function assertAuslageIstKeineForderung(OpenItem $item): void {
		$this->assertNull($item->getMemberId(), 'memberId bliebe gesetzt, würde der Posten als Beitragsforderung gelten');
		$this->assertFalse($item->isClaim());
		$this->assertTrue($item->belongsToReimbursement());
		$this->assertNull($item->getDueDate());
		$this->assertFalse($item->isOverdue());
	}

	public function testEineFreigabeGenuegtBeiSchwelleEins(): void {
		$this->required = 1;
		$service = $this->service();
		$r = $this->submit($service);

		$r = $service->approve($r->getId(), 'vera');

		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertCount(1, $this->openItems);
	}

	public function testDerEinreicherGibtSeinenAntragNichtFrei(): void {
		$service = $this->service();
		$r = $this->submit($service, 'vera');

		$this->expectException(ForbiddenException::class);
		$service->approve($r->getId(), 'vera');
	}

	public function testNurVerwalterGebenFrei(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(ForbiddenException::class);
		$service->approve($r->getId(), 'buchhalter');
	}

	public function testJederVerwalterZaehltHoechstensEinmal(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		try {
			$service->approve($r->getId(), 'vera');
			$this->fail('Zweite Freigabe derselben Person muss scheitern');
		} catch (ForbiddenException) {
		}
		$this->assertSame(Reimbursement::STATUS_PARTIALLY_APPROVED, $this->reimbursements[$r->getId()]->getStatus());
		$this->assertSame(['approved' => 1, 'required' => 2], $service->progress($r));
	}

	public function testBereitsFreigegebenerAntragStehtNichtMehrZurEntscheidung(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');
		$service->approve($r->getId(), 'viktor');

		$this->expectException(\InvalidArgumentException::class);
		$service->approve($r->getId(), 'valentin');
	}

	public function testDieSchwelleBleibtAmAntragAuchWennDieEinstellungSpaeterSinkt(): void {
		$service = $this->service();
		$r = $this->submit($service); // N = 2 wird am Antrag festgehalten
		$this->required = 1;

		$r = $service->approve($r->getId(), 'vera');

		$this->assertSame(2, $r->getRequiredApprovals());
		$this->assertSame(Reimbursement::STATUS_PARTIALLY_APPROVED, $r->getStatus());
		$this->assertSame([], $this->openItems);
	}

	public function testDieZaehlungStehtInDerHistorie(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');
		$service->approve($r->getId(), 'viktor');

		$approvals = array_values(array_filter(
			$service->history($r->getId()),
			static fn (ReimbursementEvent $e): bool => $e->getAction() === ReimbursementEvent::ACTION_APPROVED,
		));
		$this->assertSame(['count' => 1, 'required' => 2, 'final' => false], $approvals[0]->decodedData());
		$this->assertSame(['count' => 2, 'required' => 2, 'final' => true], $approvals[1]->decodedData());
		$this->assertSame('vera', $approvals[0]->getActorUid());
	}

	// --- Korrigieren (#353) ----------------------------------------------------

	public function testEinVerwalterKorrigiertDenBetragMitBegruendung(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$this->mail->expects($this->once())->method('corrected')->with($this->anything(), 1250, 'Beleg weist 9,80 € aus');

		$r = $service->correctAmount($r->getId(), 'vera', 980, '  Beleg weist 9,80 € aus ');

		$this->assertSame(980, $r->getAmountCents());
		$this->assertSame(Reimbursement::STATUS_SUBMITTED, $r->getStatus());
		$last = $service->history($r->getId())[count($service->history($r->getId())) - 1];
		$this->assertSame(ReimbursementEvent::ACTION_AMOUNT_CORRECTED, $last->getAction());
		$this->assertSame(['from' => 1250, 'to' => 980], $last->decodedData());
		$this->assertSame('Beleg weist 9,80 € aus', $last->getComment());
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testEineKorrekturLaesstFruehereFreigabenVerfallen(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		$r = $service->correctAmount($r->getId(), 'viktor', 1000, 'Pfand nicht erstattungsfähig');

		$this->assertSame(Reimbursement::STATUS_SUBMITTED, $r->getStatus());
		$this->assertSame(['approved' => 0, 'required' => 2], $service->progress($r));
		// vera darf (und muss) den korrigierten Antrag erneut freigeben.
		$service->approve($r->getId(), 'vera');
		$r = $service->approve($r->getId(), 'viktor');
		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertSame(1000, $this->openItems[$r->getOpenItemId()]->getAmountCents());
	}

	/** @return array<string, array{0: int, 1: string}> */
	public static function ungueltigeKorrekturen(): array {
		return [
			'ohne Begründung' => [980, '   '],
			'unveränderter Betrag' => [1250, 'gleich'],
			'Betrag null' => [0, 'nichts'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('ungueltigeKorrekturen')]
	public function testUngueltigeKorrekturWirdAbgelehnt(int $amount, string $reason): void {
		$service = $this->service();
		$r = $this->submit($service);
		$this->expectException(\InvalidArgumentException::class);
		$service->correctAmount($r->getId(), 'vera', $amount, $reason);
	}

	public function testDenEigenenAntragKorrigiertNiemand(): void {
		$service = $this->service();
		$r = $this->submit($service, 'vera');
		$this->expectException(ForbiddenException::class);
		$service->correctAmount($r->getId(), 'vera', 900, 'selbst');
	}

	public function testNachDerFreigabeIstKeineKorrekturMehrMoeglich(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');
		$service->approve($r->getId(), 'viktor');
		$this->expectException(\InvalidArgumentException::class);
		$service->correctAmount($r->getId(), 'vera', 900, 'zu spät');
	}

	// --- Ablehnen -------------------------------------------------------------

	public function testEinVerwalterLehntSofortEndgueltigAb(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$r = $service->reject($r->getId(), 'vera', '  Beleg unleserlich ');

		$this->assertSame(Reimbursement::STATUS_REJECTED, $r->getStatus());
		$this->assertSame('Beleg unleserlich', $r->getRejectionReason());
		$this->assertSame([], $this->openItems);
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testAblehnenIstAuchNachTeilfreigabeMoeglich(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		$r = $service->reject($r->getId(), 'viktor', 'Nicht vereinsbezogen');

		$this->assertSame(Reimbursement::STATUS_REJECTED, $r->getStatus());
	}

	public function testAblehnenVerlangtEineBegruendung(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(\InvalidArgumentException::class);
		$service->reject($r->getId(), 'vera', '   ');
	}

	public function testDenEigenenAntragLehntNiemandAb(): void {
		$service = $this->service();
		$r = $this->submit($service, 'vera');

		$this->expectException(ForbiddenException::class);
		$service->reject($r->getId(), 'vera', 'Doch nicht');
	}

	public function testAbgelehnterAntragLaesstSichNichtMehrFreigeben(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->reject($r->getId(), 'vera', 'Nein');

		$this->expectException(\InvalidArgumentException::class);
		$service->approve($r->getId(), 'viktor');
	}

	// --- Zurückziehen -----------------------------------------------------------

	public function testDasMitgliedZiehtDenAntragVorDerErstenFreigabeZurueck(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$r = $service->withdraw($r->getId(), 1, 'anna');

		$this->assertSame(Reimbursement::STATUS_WITHDRAWN, $r->getStatus());
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testNachEinerFreigabeLaesstSichNichtMehrZurueckziehen(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		$this->expectException(\InvalidArgumentException::class);
		$service->withdraw($r->getId(), 1, 'anna');
	}

	public function testEinFremderAntragLaesstSichNichtZurueckziehen(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(DoesNotExistException::class);
		$service->withdraw($r->getId(), 2, 'bernd');
	}

	public function testZurueckgezogenerAntragLaesstSichNichtFreigeben(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->withdraw($r->getId(), 1, 'anna');

		$this->expectException(\InvalidArgumentException::class);
		$service->approve($r->getId(), 'vera');
	}

	// --- Belege -----------------------------------------------------------------

	public function testUmlauteBleibenGueltig(): void {
		$r = $this->submitWith($this->service(), ['purpose' => 'Grüße für Jürgen', 'supplier' => 'Bäckerei Öz']);

		$this->assertSame('Grüße für Jürgen', $r->getPurpose());
	}

	/** Die Obergrenze je Antrag gilt auch über mehrere Aufrufe zum Nachreichen hinweg. */
	public function testBelegNachreichenEndetAnDerObergrenze(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$this->fileMapper->method('countActive')->willReturn(ReimbursementService::MAX_FILES);
		$this->files->expects($this->never())->method('add');

		$this->expectException(\InvalidArgumentException::class);
		$service->addReceipt($r->getId(), 1, 'anna', 'elfter.pdf', 'x');
	}

	/** Ist die Auslagenerstattung aus, sehen Mitglieder ihre Anträge nur noch. */
	public function testBelegNachreichenOhneAktiveFunktionScheitert(): void {
		$r = $this->submit($this->service());
		$settings = $this->createMock(ReimbursementSettings::class);
		$settings->method('isEnabled')->willReturn(false);
		$this->settings = $settings;
		$this->files->expects($this->never())->method('add');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->addReceipt($r->getId(), 1, 'anna', 'zweiter.pdf', 'x');
	}

	public function testBelegNachreichenIstNurVorDerErstenFreigabeMoeglich(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		$this->expectException(\InvalidArgumentException::class);
		$service->addReceipt($r->getId(), 1, 'anna', 'zweiter.pdf', 'x');
	}

	public function testBelegNachreichenStehtInDerHistorie(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$service->addReceipt($r->getId(), 1, 'anna', 'zweiter.pdf', 'x');

		$actions = array_map(static fn (ReimbursementEvent $e): string => $e->getAction(), $service->history($r->getId()));
		$this->assertSame([ReimbursementEvent::ACTION_SUBMITTED, ReimbursementEvent::ACTION_RECEIPT_ADDED], $actions);
	}

	public function testDerLetzteBelegBleibt(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$file = new ReimbursementFile();
		$file->setId(5);
		$file->setReimbursementId($r->getId());
		$this->files->method('findActiveFor')->willReturn($file);
		$this->fileMapper->method('countActive')->willReturn(1);

		$this->expectException(\InvalidArgumentException::class);
		$service->removeReceipt($r->getId(), 5, 1, 'anna');
	}

	public function testBelegEntfernenWennNochAndereDaSind(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$file = new ReimbursementFile();
		$file->setId(5);
		$file->setReimbursementId($r->getId());
		$file->setFileName('alt.pdf');
		$this->files->method('findActiveFor')->willReturn($file);
		$this->fileMapper->method('countActive')->willReturn(2);
		$this->files->expects($this->once())->method('remove')->with($file);

		$service->removeReceipt($r->getId(), 5, 1, 'anna');

		$history = $service->history($r->getId());
		$this->assertSame(ReimbursementEvent::ACTION_RECEIPT_REMOVED, $history[count($history) - 1]->getAction());
		$this->assertSame(['file' => 'alt.pdf'], $history[count($history) - 1]->decodedData());
	}

	public function testDateiEinesAnderenAntragsLaesstSichNichtEntfernen(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$this->files->method('findActiveFor')->willThrowException(new DoesNotExistException('nope'));
		$this->files->expects($this->never())->method('remove');

		$this->expectException(DoesNotExistException::class);
		$service->removeReceipt($r->getId(), 5, 1, 'anna');
	}

	// --- Auszahlen ---------------------------------------------------------------

	private function approved(ReimbursementService $service): Reimbursement {
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');
		return $service->approve($r->getId(), 'viktor');
	}

	public function testAuszahlenErledigtAntragUndOffenenPostenUndHaengtDieBelegeAn(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$this->files->expects($this->once())->method('linkToJournal')->with($r, 42);

		$r = $service->markPaid($r->getId(), 42, '2026-11-01', 'berta');

		$this->assertSame(Reimbursement::STATUS_PAID, $r->getStatus());
		$this->assertSame('2026-11-01', $r->getPaidAt());
		$this->assertSame(42, $r->getJournalId());
		$item = $this->openItems[$r->getOpenItemId()];
		$this->assertSame('paid', $item->getStatus());
		$this->assertSame(42, $item->getPaidJournalId());
		$this->assertSame(1250, $item->getSettledCents());
		$this->assertSame('berta', $item->getSettledBy());
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testNurEinFreigegebenerAntragLaesstSichAuszahlen(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$service->approve($r->getId(), 'vera');

		$this->expectException(\InvalidArgumentException::class);
		$service->markPaid($r->getId(), 42, '2026-11-01', 'berta');
	}

	public function testZweimalAuszahlenGehtNicht(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$service->markPaid($r->getId(), 42, '2026-11-01', 'berta');

		$this->expectException(\InvalidArgumentException::class);
		$service->markPaid($r->getId(), 43, '2026-11-02', 'berta');
	}

	public function testAuszahlenVerlangtEineVorhandeneBuchung(): void {
		$this->journals = $this->createMock(JournalMapper::class);
		$this->journals->method('find')->willThrowException(new DoesNotExistException('nope'));
		$service = $this->service();
		$r = $this->approved($service);
		$this->files->expects($this->never())->method('linkToJournal');

		try {
			$service->markPaid($r->getId(), 999, '2026-11-01', 'berta');
			$this->fail('Eine nicht vorhandene Buchung muss abgelehnt werden');
		} catch (\InvalidArgumentException) {
		}
		$this->assertSame(Reimbursement::STATUS_APPROVED, $this->reimbursements[$r->getId()]->getStatus());
	}

	/** #304: in einem abgeschlossenen Jahr hängen keine Belege mehr an eine Buchung. */
	public function testAuszahlenAnEineBuchungImAbgeschlossenenJahrGehtNicht(): void {
		$journal = new Journal();
		$journal->setDate('2012-12-31');
		$this->journals = $this->createMock(JournalMapper::class);
		$this->journals->method('find')->willReturn($journal);
		$this->periods->method('assertOpen')->with(Application::BOOK, '2012-12-31')
			->willThrowException(new PeriodClosedException('Das Geschäftsjahr 2012 ist abgeschlossen.'));
		$service = $this->service();
		$r = $this->approved($service);
		$this->files->expects($this->never())->method('linkToJournal');

		try {
			$service->markPaid($r->getId(), 42, '2026-11-01', 'berta');
			$this->fail('Eine Buchung im abgeschlossenen Jahr muss abgelehnt werden');
		} catch (PeriodClosedException) {
		}
		$this->assertSame(Reimbursement::STATUS_APPROVED, $this->reimbursements[$r->getId()]->getStatus());
	}

	/** #304: eine Buchung, die schon eine andere Auslage belegt, lässt sich nicht noch einmal verwenden. */
	public function testAuszahlenAnDieBuchungEinerAnderenAuslageGehtNicht(): void {
		$other = new Reimbursement();
		$other->setId(999);
		$this->paidByJournal = $other;
		$service = $this->service();
		$r = $this->approved($service);
		$this->files->expects($this->never())->method('linkToJournal');

		$this->expectException(\InvalidArgumentException::class);
		$service->markPaid($r->getId(), 42, '2026-11-01', 'berta');
	}

	public function testAuszahlungsdatumDarfNichtInDerZukunftLiegen(): void {
		$service = $this->service();
		$r = $this->approved($service);

		$this->expectException(\InvalidArgumentException::class);
		$service->markPaid($r->getId(), 42, '2027-01-01', 'berta');
	}

	// --- Mitgliedersicht ------------------------------------------------------------

	public function testEinFremderAntragVerhaeltSichWieNichtVorhanden(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(DoesNotExistException::class);
		$service->findForMember($r->getId(), 2);
	}

	// --- Mails ------------------------------------------------------------------------

	public function testNeuerAntragBenachrichtigtDieVerwalter(): void {
		$this->mail->expects($this->once())->method('submitted')->with($this->isInstanceOf(Reimbursement::class));
		$this->mail->expects($this->never())->method('approved');

		$this->submit($this->service());
	}

	public function testTeilfreigabeSchicktKeineMailLetzteFreigabeSchon(): void {
		$service = $this->service();
		$r = $this->submit($service);
		$this->mail->expects($this->once())->method('approved');

		$service->approve($r->getId(), 'vera');
		$service->approve($r->getId(), 'viktor');
	}

	public function testAblehnungUndAuszahlungSchickenJeEineMail(): void {
		$service = $this->service();
		$rejected = $this->submit($service);
		$this->mail->expects($this->once())->method('rejected');
		$this->mail->expects($this->once())->method('paid');

		$service->reject($rejected->getId(), 'vera', 'Nein');
		$approved = $this->approved($service);
		$service->markPaid($approved->getId(), 42, '2026-11-01', 'berta');
	}

	public function testScheiterndeEinreichungSchicktKeineMail(): void {
		$this->mail->expects($this->never())->method('submitted');

		try {
			$this->submitWith($this->service(), ['amountCents' => 0]);
		} catch (\InvalidArgumentException) {
		}
	}

	public function testDerKomplettverlaufHinterlaesstEineLueckenloseKette(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$service->markPaid($r->getId(), 42, '2026-11-01', 'berta');

		$actions = array_map(static fn (ReimbursementEvent $e): string => $e->getAction(), $service->history($r->getId()));
		$this->assertSame(['submitted', 'approved', 'approved', 'paid'], $actions);
		$this->assertChainIsValid($service, $r->getId());
	}

	public function testEinreichenVergibtFortlaufendeAuslagennummern(): void {
		$service = $this->service();
		$first = $this->submit($service);
		$second = $this->submit($service);

		$this->assertSame('AUSL-2026-0001', $first->getNumber());
		$this->assertSame('AUSL-2026-0002', $second->getNumber());
	}

	// --- Überweisung vormerken und Kontoumsatz zuordnen -------------------------------

	public function testUeberweisungVormerkenBleibtFreigegebenUndStehtInDerHistorie(): void {
		$service = $this->service();
		$r = $this->approved($service);

		$r = $service->markTransferred($r->getId(), 'berta');

		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertNotNull($r->getTransferredAt());
		$this->assertSame(ReimbursementEvent::ACTION_TRANSFERRED, $service->history($r->getId())[3]->getAction());
		$this->assertChainIsValid($service, $r->getId());
		// ein zweiter Klick ändert nichts und schreibt nichts in die Historie
		$service->markTransferred($r->getId(), 'berta');
		$this->assertCount(4, $service->history($r->getId()));
	}

	public function testNurEinFreigegebenerAntragLaesstSichAlsUeberwiesenVormerken(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(\InvalidArgumentException::class);
		$service->markTransferred($r->getId(), 'berta');
	}

	private function outflow(int $cents = -1250, string $status = 'unassigned'): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(7);
		$tx->setUserId('book');
		$tx->setAmountCents($cents);
		$tx->setStatus($status);
		$tx->setBookingDate('2026-11-01');
		return $tx;
	}

	public function testKontoumsatzOrdnenBuchtGegenAufwandskontoUndZahltAus(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$tx = $this->outflow();
		$this->booking->expects($this->once())->method('assign')->with($tx, 31)->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});

		$r = $service->payFromBankTransaction($r->getId(), $tx, 31, 'berta');

		$this->assertSame(Reimbursement::STATUS_PAID, $r->getStatus());
		$this->assertSame(55, $r->getJournalId());
		$this->assertSame('2026-11-01', $r->getPaidAt());
		$this->assertSame('paid', $this->openItems[$r->getOpenItemId()]->getStatus());
		$this->assertChainIsValid($service, $r->getId());
	}

	/** Issue #333: die im Dialog gewaehlte Verteilung reist zur Zuordnung des Umsatzes mit. */
	public function testAuszahlungReichtDieVerteilungAnDieZuordnungDurch(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$tx = $this->outflow();
		$allocations = [['costCenterId' => 3, 'amountCents' => $r->getAmountCents()]];
		$this->booking->expects($this->once())->method('assign')->with($tx, 31, $allocations)->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});

		$r = $service->payFromBankTransaction($r->getId(), $tx, 31, 'berta', $allocations);

		$this->assertSame(Reimbursement::STATUS_PAID, $r->getStatus());
	}

	public function testAuszahlungOhneAngabeRuftAssignWieBisher(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$tx = $this->outflow();
		$this->booking->expects($this->once())->method('assign')->with($tx, 31, null)->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});

		$service->payFromBankTransaction($r->getId(), $tx, 31, 'berta');
	}

	public function testUngueltigeVerteilungLaesstDieAuslageUnbezahlt(): void {
		$service = $this->service();
		$r = $this->approved($service);
		$this->booking->method('assign')->willThrowException(new \InvalidArgumentException('Verteilung zu hoch'));

		try {
			$service->payFromBankTransaction($r->getId(), $this->outflow(), 31, 'berta', [['costCenterId' => 3, 'amountCents' => 999999]]);
			$this->fail('Die Auszahlung haette scheitern muessen.');
		} catch (\InvalidArgumentException) {
		}

		$this->assertSame(Reimbursement::STATUS_APPROVED, $service->find($r->getId())->getStatus());
	}

	#[DataProvider('unpassendeUmsaetze')]
	public function testKontoumsatzMussZurAuslagePassen(int $cents, string $status): void {
		$service = $this->service();
		$r = $this->approved($service);
		$this->booking->expects($this->never())->method('assign');

		$this->expectException(\InvalidArgumentException::class);
		$service->payFromBankTransaction($r->getId(), $this->outflow($cents, $status), 31, 'berta');
	}

	/** @return array<string, array{int, string}> */
	public static function unpassendeUmsaetze(): array {
		return [
			'falscher Betrag' => [-1000, 'unassigned'],
			'Eingang statt Abgang' => [1250, 'unassigned'],
			'schon zugeordnet' => [-1250, 'assigned'],
		];
	}

	public function testVormerkungLaesstSichZuruecknehmen(): void {
		$service = $this->service();
		$r = $service->markTransferred($this->approved($service)->getId(), 'berta');

		$r = $service->unmarkTransferred($r->getId(), 'berta');

		$this->assertNull($r->getTransferredAt());
		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertSame(ReimbursementEvent::ACTION_TRANSFER_REVOKED, $service->history($r->getId())[4]->getAction());
		$this->assertChainIsValid($service, $r->getId());
		// ohne Vormerkung passiert nichts
		$service->unmarkTransferred($r->getId(), 'berta');
		$this->assertCount(5, $service->history($r->getId()));
	}

	public function testVormerkungNurBeiFreigegebenemAntragZuruecknehmen(): void {
		$service = $this->service();
		$r = $this->submit($service);

		$this->expectException(\InvalidArgumentException::class);
		$service->unmarkTransferred($r->getId(), 'berta');
	}

	public function testZahlungZuruecknehmenLoeschtDieBuchung(): void {
		$service = $this->service();
		$r = $service->markPaid($this->approved($service)->getId(), 42, '2026-11-01', 'berta');
		$this->journalService->expects($this->once())->method('deleteBooking')->with(42, Application::BOOK);
		$this->reverter->expects($this->never())->method('revertForJournal');

		$service->revertPayment($r->getId());
	}

	public function testZahlungOhneVorhandeneBuchungWirdDirektZurueckgesetzt(): void {
		$service = $this->service();
		$r = $service->markPaid($this->approved($service)->getId(), 42, '2026-11-01', 'berta');
		$this->journalService->method('deleteBooking')->willThrowException(new DoesNotExistException('weg'));
		$this->reverter->expects($this->once())->method('revertForJournal')->with(42);

		$service->revertPayment($r->getId());
	}

	public function testNurEineAusgezahlteAuslageLaesstSichZuruecknehmen(): void {
		$service = $this->service();
		$r = $this->approved($service);

		$this->expectException(\InvalidArgumentException::class);
		$service->revertPayment($r->getId());
	}

	public function testOpenSummaryZaehltNurNichtAbgeschlossene(): void {
		$service = $this->service();
		foreach ([
			[Reimbursement::STATUS_SUBMITTED, 1000],
			[Reimbursement::STATUS_PARTIALLY_APPROVED, 2500],
			[Reimbursement::STATUS_APPROVED, 500],
			[Reimbursement::STATUS_APPROVED, 700],
			[Reimbursement::STATUS_PAID, 9900],
			[Reimbursement::STATUS_REJECTED, 9900],
			[Reimbursement::STATUS_WITHDRAWN, 9900],
		] as $i => [$status, $cents]) {
			$r = new Reimbursement();
			$r->setId($i + 1);
			$r->setStatus($status);
			$r->setAmountCents($cents);
			$this->reimbursements[$i + 1] = $r;
		}
		$this->reimbursements[4]->setTransferredAt('2026-11-02 10:00:00');

		$this->assertSame(
			['count' => 4, 'totalCents' => 4700, 'awaitingApproval' => 2, 'toTransfer' => 1, 'toTransferCents' => 1200, 'overdue' => 1, 'awaitingBooking' => 1],
			$service->openSummary(),
		);
	}

	// --- Rechnungen zur Zahlung durch den Verein (#498) ----------------------

	private function invoice(string $submitter = 'petra', int $amountCents = 45000): Reimbursement {
		$r = new Reimbursement();
		$r->setId(count($this->reimbursements) + 1);
		$r->setNumber('AUSL-2026-0099');
		$r->setKind(Reimbursement::KIND_INVOICE);
		$r->setMemberId(Reimbursement::NO_MEMBER);
		$r->setSubmittedBy($submitter);
		$r->setSubmittedAt('2026-11-01 09:00:00');
		$r->setStatus(Reimbursement::STATUS_SUBMITTED);
		$r->setRequiredApprovals(1);
		$r->setProject('Sommerkonzert');
		$r->setPurpose('');
		$r->setAmountCents($amountCents);
		$r->setSupplier('Stadthalle GmbH');
		$r->setExpenseDate('2026-10-20');
		$r->setIban('');
		return $this->reimbursements[$r->getId()] = $r;
	}

	public function testRechnungFreigebenErzeugtPostenAnDenRechnungssteller(): void {
		$service = $this->service();
		$r = $service->approve($this->invoice()->getId(), 'vera');

		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$item = $this->openItems[$r->getOpenItemId()];
		$this->assertSame('Stadthalle GmbH', $item->getDebtor());
		$this->assertSame('Rechnung: Sommerkonzert', $item->getDescription());
		$this->assertSame(45000, $item->getAmountCents());
	}

	public function testRechnungOhneBetragLaesstSichNichtFreigeben(): void {
		$service = $this->service();
		$id = $this->invoice(amountCents: 0)->getId();

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Betrag, Rechnungssteller und Rechnungsdatum');
		$service->approve($id, 'vera');
	}

	public function testEinreichenderVerwalterGibtDieEigeneRechnungNichtFrei(): void {
		$service = $this->service();
		$id = $this->invoice('vera')->getId();

		$this->expectException(ForbiddenException::class);
		$service->approve($id, 'vera');
	}

	/** Wer einen alten Stand vor sich hat, gibt nichts frei, was er nicht gesehen hat. */
	public function testFreigabeEinesVeraltetenStandsScheitert(): void {
		$service = $this->service();
		$r = $this->submit($service);

		try {
			$service->approve($r->getId(), 'vera', 0);
			$this->fail('Freigabe eines veralteten Stands ging durch');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString('inzwischen geändert', $e->getMessage());
		}
		$this->assertSame([], $service->approverUids($r->getId()));
		$this->assertSame(['vera'], $service->approverUids($service->approve($r->getId(), 'vera', 1)->getId()));
	}

	public function testBetragEinerRechnungNichtUeberDieKorrektur(): void {
		$service = $this->service();
		$id = $this->invoice()->getId();

		$this->expectException(\InvalidArgumentException::class);
		$service->correctAmount($id, 'vera', 100, 'anders');
	}

	/** IDOR: fremde Rechnungen und die eigene Auslage sind über den Einreichweg nicht vorhanden. */
	public function testEinreicherErreichtNurEigeneRechnungen(): void {
		$service = $this->service();
		$invoice = $this->invoice('petra');
		$expense = $this->submit($service, 'petra');

		$this->assertSame($invoice, $service->findInvoiceForSubmitter($invoice->getId(), 'petra'));
		foreach ([[$invoice->getId(), 'paul'], [$expense->getId(), 'petra'], [$invoice->getId(), ''], [999, 'petra']] as [$id, $uid]) {
			try {
				$service->findInvoiceForSubmitter($id, $uid);
				$this->fail("Zugriff auf $id als „{$uid}“ ging durch");
			} catch (DoesNotExistException) {
				$this->addToAssertionCount(1);
			}
		}
		$this->expectException(DoesNotExistException::class);
		$service->withdrawInvoice($invoice->getId(), 'paul');
	}

	/** Nach der Löschung des Kontos steht keine Kennung mehr am Antrag; die leere darf niemandem gehören. */
	public function testLeereKennungGehoertNiemandem(): void {
		$service = $this->service();
		$id = $this->invoice('')->getId();

		$this->expectException(DoesNotExistException::class);
		$service->findInvoiceForSubmitter($id, '');
	}

	public function testRechnungZurueckziehenNurVorDerFreigabe(): void {
		$service = $this->service();
		$id = $this->invoice()->getId();
		$service->approve($id, 'vera');

		$this->expectException(\InvalidArgumentException::class);
		$service->withdrawInvoice($id, 'petra');
	}

	/** Die Kennung am Antrag ist gelöst (Konto gelöscht, Umzug); wer eingereicht hat, steht noch in der Historie. */
	public function testGeloesteKennungErlaubtKeineSelbstfreigabe(): void {
		$service = $this->service();
		$invoice = $this->submit($service, 'vera');
		$invoice->setKind(Reimbursement::KIND_INVOICE);
		$invoice->setSubmittedBy('');

		$this->expectException(ForbiddenException::class);
		$service->approve($invoice->getId(), 'vera');
	}
}
