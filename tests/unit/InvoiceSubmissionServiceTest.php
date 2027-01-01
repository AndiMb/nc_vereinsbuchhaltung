<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEventMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFile;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionSettings;
use OCA\Vereinsbuchhaltung\Service\NumberRangeService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementEventLog;
use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementMailService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementSettings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Rechnungen einreichen und ergänzen (#498). Die Historie läuft über den
 * echten {@see ReimbursementEventLog}, damit auch die Hash-Kette geprüft ist.
 */
class InvoiceSubmissionServiceTest extends TestCase {

	private const IBAN = 'DE89370400440532013000';
	private const UPLOAD = [['name' => 'rechnung.pdf', 'content' => '%PDF']];

	private ?Reimbursement $stored = null;
	/** @var list<ReimbursementEvent> */
	private array $events = [];
	private bool $maySubmit = true;
	/** @var list<string> */
	private array $approvers = ['vera'];
	private OpenItemMapper&MockObject $openItems;

	protected function setUp(): void {
		$this->stored = null;
		$this->events = [];
		$this->maySubmit = true;
		$this->approvers = ['vera'];
		$this->openItems = $this->createMock(OpenItemMapper::class);
	}

	private function service(): InvoiceSubmissionService {
		$mapper = $this->createMock(ReimbursementMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Reimbursement $r): Reimbursement {
			$r->setId(5);
			return $this->stored = $r;
		});
		$mapper->method('find')->willReturnCallback(fn (): Reimbursement => $this->stored);
		$mapper->method('update')->willReturnArgument(0);

		$eventMapper = $this->createMock(ReimbursementEventMapper::class);
		$eventMapper->method('findLast')->willReturnCallback(fn (): ?ReimbursementEvent => $this->events === [] ? null : $this->events[count($this->events) - 1]);
		$eventMapper->method('insert')->willReturnCallback(function (ReimbursementEvent $e): ReimbursementEvent {
			return $this->events[] = $e;
		});

		$files = $this->createMock(ReimbursementFileService::class);
		$files->method('add')->willReturnCallback(static function (Reimbursement $r, string $name): ReimbursementFile {
			$file = new ReimbursementFile();
			$file->setFileName($name);
			return $file;
		});
		$files->method('duplicatesOf')->willReturn([]);

		$approvers = $this->createMock(ReimbursementSettings::class);
		$approvers->method('approversFor')->willReturnCallback(fn (string $uid): array => array_values(array_diff($this->approvers, [$uid])));
		$settings = $this->createMock(InvoiceSubmissionSettings::class);
		$settings->method('maySubmit')->willReturnCallback(fn (): bool => $this->maySubmit);
		$settings->method('requiredApprovals')->willReturn(1);
		$numbers = $this->createMock(NumberRangeService::class);
		$numbers->method('issue')->willReturn(['number' => 'AUSL-2026-0005', 'rangeId' => 1]);
		$defaults = $this->createMock(CostCenterDefaults::class);
		$defaults->method('usableIds')->willReturn([3]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime('2026-11-01 10:00:00'));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));

		return new InvoiceSubmissionService(
			$mapper,
			$this->openItems,
			new ReimbursementEventLog($eventMapper, $time),
			$files,
			$this->createMock(ReimbursementMailService::class),
			$approvers,
			$settings,
			$numbers,
			$defaults,
			$this->createMock(BookingCostCenterMapper::class),
			new IbanValidator($l10n),
			new TransactionRunner($this->createMock(IDBConnection::class)),
			$this->createMock(AuditService::class),
			$time,
			$l10n,
		);
	}

	public function testDokumentUndProjektGenuegen(): void {
		$r = $this->service()->submit('petra', ['project' => ' Sommerkonzert '], self::UPLOAD);

		$this->assertSame(Reimbursement::KIND_INVOICE, $r->getKind());
		$this->assertSame('Sommerkonzert', $r->getProject());
		$this->assertSame(Reimbursement::NO_MEMBER, $r->getMemberId());
		$this->assertSame('petra', $r->getSubmittedBy());
		$this->assertSame(['amount', 'supplier', 'expenseDate'], $r->missingDetails());
		$this->assertSame(2026, $r->receiptYear());
		$this->assertTrue(ReimbursementEventLog::verify($this->events));
	}

	/** @return array<string, array{array<string, mixed>, list<array{name: string, content: string}>, string}> */
	public static function invalidSubmissions(): array {
		return [
			'ohne Projekt' => [[], self::UPLOAD, 'Projekt'],
			'Projekt nur Leerzeichen' => [['project' => '   '], self::UPLOAD, 'Projekt'],
			'ohne Dokument' => [['project' => 'P'], [], 'Dokument'],
			'Umbruch im Rechnungssteller' => [['project' => 'P', 'supplier' => "Halle\nDE00"], self::UPLOAD, 'Zeilenumbrüche'],
			'falsche Prüfziffer' => [['project' => 'P', 'iban' => 'DE88370400440532013000'], self::UPLOAD, 'Prüfziffer'],
			'Rechnungsdatum in der Zukunft' => [['project' => 'P', 'expenseDate' => '2026-12-01'], self::UPLOAD, 'Zukunft'],
			'kein Datum' => [['project' => 'P', 'dueDate' => '2026-02-31'], self::UPLOAD, 'gültiges Datum'],
			'fremde Kostenstelle' => [['project' => 'P', 'costCenterId' => 99], self::UPLOAD, 'Kostenstelle'],
			'Feld als Liste' => [['project' => ['P']], self::UPLOAD, 'Projekt'],
		];
	}

	#[DataProvider('invalidSubmissions')]
	public function testUngueltigeEinreichung(array $details, array $uploads, string $message): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		$this->service()->submit('petra', $details, $uploads);
	}

	public function testOhneFreischaltungKeineEinreichung(): void {
		$this->maySubmit = false;
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->submit('petra', ['project' => 'P'], self::UPLOAD);
	}

	public function testOhneAnderenVerwalterKeineEinreichung(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->submit('vera', ['project' => 'P'], self::UPLOAD);
	}

	public function testErgaenzenHaeltAltUndNeuFestAberDieIbanNurMaskiert(): void {
		$service = $this->service();
		$service->submit('petra', ['project' => 'P'], self::UPLOAD);
		$r = $service->updateDetails(5, 'bert', ['amountCents' => 45000, 'supplier' => 'Stadthalle', 'expenseDate' => '2026-10-20', 'iban' => 'de89 3704 0044 0532 0130 00']);

		$this->assertSame([], $r->missingDetails());
		$this->assertSame(self::IBAN, $r->getIban());
		$event = $this->events[1];
		$this->assertSame(ReimbursementEvent::ACTION_DETAILS_CHANGED, $event->getAction());
		$this->assertSame(['from' => 0, 'to' => 45000], $event->decodedData()['changes']['amountCents']);
		$this->assertStringNotContainsString(self::IBAN, (string)$event->getData());
		$this->assertTrue(ReimbursementEventLog::verify($this->events));
	}

	public function testUnveraenderteAngabenErgebenKeinenEintrag(): void {
		$service = $this->service();
		$service->submit('petra', ['project' => 'P'], self::UPLOAD);
		$service->updateDetails(5, 'bert', ['project' => 'P', 'supplier' => '', 'iban' => '', 'amountCents' => 0, 'expenseDate' => '', 'dueDate' => '']);
		$this->assertCount(1, $this->events);
	}

	private function approved(): InvoiceSubmissionService {
		$service = $this->service();
		$service->submit('petra', ['project' => 'P', 'amountCents' => 45000, 'supplier' => 'Stadthalle', 'expenseDate' => '2026-10-20'], self::UPLOAD);
		$this->stored->setStatus(Reimbursement::STATUS_APPROVED);
		$this->stored->setOpenItemId(77);
		return $service;
	}

	public function testBetragNachDerFreigabeAendernHebtSieAuf(): void {
		$service = $this->approved();
		$item = new OpenItem();
		$this->openItems->method('find')->with(77)->willReturn($item);
		$this->openItems->expects($this->once())->method('delete')->with($item);

		$r = $service->updateDetails(5, 'bert', ['amountCents' => 54000]);

		$this->assertSame(Reimbursement::STATUS_SUBMITTED, $r->getStatus());
		$this->assertNull($r->getOpenItemId());
		$this->assertSame(ReimbursementEvent::ACTION_DETAILS_RESET, $this->events[1]->getAction());
	}

	public function testIbanNachDerFreigabeErgaenzenLaesstSieBestehen(): void {
		$service = $this->approved();
		$this->openItems->expects($this->never())->method('delete');

		$r = $service->updateDetails(5, 'bert', ['iban' => self::IBAN]);

		$this->assertSame(Reimbursement::STATUS_APPROVED, $r->getStatus());
		$this->assertSame(ReimbursementEvent::ACTION_DETAILS_CHANGED, $this->events[1]->getAction());
	}

	public function testNachDerUeberweisungIstSchluss(): void {
		$service = $this->approved();
		$this->stored->setTransferredAt('2026-11-02 10:00:00');
		$this->expectException(\InvalidArgumentException::class);
		$service->updateDetails(5, 'bert', ['iban' => self::IBAN]);
	}

	public function testAuslagenLassenSichSoNichtAendern(): void {
		$service = $this->approved();
		$this->stored->setKind(Reimbursement::KIND_EXPENSE);
		$this->expectException(\InvalidArgumentException::class);
		$service->updateDetails(5, 'bert', ['iban' => self::IBAN]);
	}
}
