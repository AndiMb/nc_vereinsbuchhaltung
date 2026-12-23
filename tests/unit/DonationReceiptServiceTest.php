<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Debtor;
use OCA\Vereinsbuchhaltung\Db\DebtorMapper;
use OCA\Vereinsbuchhaltung\Db\Donation;
use OCA\Vereinsbuchhaltung\Db\DonationMapper;
use OCA\Vereinsbuchhaltung\Db\DonationReceipt;
use OCA\Vereinsbuchhaltung\Db\DonationReceiptMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLine;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\NumberRange;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationLedger;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptPdfRenderer;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptService;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptSettings;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptStorage;
use OCA\Vereinsbuchhaltung\Service\InvoiceSettings;
use OCA\Vereinsbuchhaltung\Service\NumberRangeService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\AppConfigStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Zuwendungsbestätigungen über Mitgliedsbeiträge (Issue #10): welche Zahlungen
 * in welches Jahr fallen, wann ausgestellt werden darf, Stornieren.
 */
class DonationReceiptServiceTest extends TestCase {

	private const COMPLETE = [
		DonationReceiptSettings::SETTING_ENABLED => '1',
		DonationReceiptSettings::SETTING_FEES_DEDUCTIBLE => '1',
		DonationReceiptSettings::SETTING_BASIS => 'freistellung',
		DonationReceiptSettings::SETTING_TAX_OFFICE => 'Musterstadt',
		DonationReceiptSettings::SETTING_TAX_NUMBER => '12/345/67890',
		DonationReceiptSettings::SETTING_NOTICE_DATE => '2024-03-01',
		DonationReceiptSettings::SETTING_ASSESSMENT_PERIOD => '2022',
		DonationReceiptSettings::SETTING_PURPOSES => 'der Bildung und Erziehung',
		DonationReceiptSettings::SETTING_ACCOUNTS => '50',
	];

	/** Spendenkonto der Tests. */
	private const DONATIONS = 50;

	/** @var array<int, Donation> journalId => Spenderzuordnung */
	private array $donations = [];
	/** @var array<int, list<JournalLine>> journalId => Zeilen */
	private array $lines = [];
	private ?Debtor $debtor = null;
	private ?bool $renderedFeesDeductible = null;
	private ?string $renderedType = null;

	/** @var list<OpenItem> */
	private array $items = [];
	/** @var array<int, Journal> */
	private array $journals = [];
	/** @var list<DonationReceipt> */
	private array $stored = [];
	private ?string $renderedFor = null;
	/** @var list<array{0: string, 1: array<string, mixed>}> */
	private array $audit = [];
	/** @var list<string> Nummern der gelöschten Bestätigungen und ihrer Dateien */
	private array $deleted = [];

	private function service(array $config = self::COMPLETE, string $today = '2026-11-18 10:00:00', ?Member $member = null): DonationReceiptService {
		$member ??= $this->member();
		$members = $this->createMock(MemberMapper::class);
		$members->method('find')->willReturn($member);
		$openItems = $this->createMock(OpenItemMapper::class);
		$openItems->method('findByMember')->willReturnCallback(fn (): array => $this->items);
		$openItems->method('find')->willReturnCallback(fn (int $id): OpenItem => array_values(array_filter($this->items, static fn (OpenItem $i): bool => $i->getId() === $id))[0]);
		$journals = $this->createMock(JournalMapper::class);
		$journals->method('findByIds')->willReturnCallback(fn (string $user, array $ids): array => array_intersect_key($this->journals, array_flip($ids)));

		$receipts = $this->createMock(DonationReceiptMapper::class);
		$receipts->method('findByMember')->willReturnCallback(fn (int $id): array => array_values(array_filter(array_reverse($this->stored), static fn (DonationReceipt $r): bool => $r->getMemberId() === $id)));
		$receipts->method('findByDebtor')->willReturnCallback(fn (int $id): array => array_values(array_filter(array_reverse($this->stored), static fn (DonationReceipt $r): bool => $r->getDebtorId() === $id)));
		$receipts->method('find')->willReturnCallback(fn (int $id): DonationReceipt => $this->stored[$id - 1]);
		$receipts->method('update')->willReturnArgument(0);

		$storage = $this->createMock(DonationReceiptStorage::class);
		$storage->method('store')->willReturnCallback(function (DonationReceipt $r, string $content): DonationReceipt {
			$r->setId(count($this->stored) + 1);
			$r->setSha256(hash('sha256', $content));
			$r->setFileId(0);
			$this->stored[] = $r;
			return $r;
		});
		$storage->method('verify')->willReturn('ok');
		$storage->method('deleteFiles')->willReturnCallback(function (array $gone): void {
			foreach ($gone as $r) {
				$this->deleted[] = 'Datei ' . $r->getNumber();
			}
		});
		$receipts->method('delete')->willReturnCallback(function (DonationReceipt $r): DonationReceipt {
			$this->deleted[] = $r->getNumber();
			return $r;
		});

		$renderer = $this->createMock(DonationReceiptPdfRenderer::class);
		$renderer->method('render')->willReturnCallback(function (array $receipt, array $club): string {
			$this->renderedFeesDeductible = $club['feesDeductible'];
			$this->renderedType = $receipt['type'];
			$this->renderedFor = $receipt['number'] . '|' . implode(',', array_column($receipt['items'], 'date')) . '|' . $receipt['amountCents'];
			return '%PDF-test';
		});

		$numbers = $this->createMock(NumberRangeService::class);
		$numbers->method('issue')->willReturnCallback(fn (string $kind): array => [
			'number' => ($kind === NumberRange::KIND_DONATION_RECEIPT ? 'ZB-2026-' : 'X-') . sprintf('%04d', count($this->stored) + 1),
			'rangeId' => 1,
		]);

		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$transaction->method('afterCommit')->willReturnCallback(static function (callable $fn): void {
			$fn();
		});

		$audit = $this->createMock(AuditService::class);
		$audit->method('log')->willReturnCallback(function (string $action, ?string $type = null, ?int $id = null, array $details = []): void {
			$this->audit[] = [$action, $details];
		});

		$invoiceSettings = $this->createMock(InvoiceSettings::class);
		$invoiceSettings->method('issuer')->willReturn([
			'name' => 'Förderverein Musterschule e. V.', 'street' => 'Schulweg 1', 'postalCode' => '12345', 'city' => 'Musterstadt',
		]);

		$settings = new DonationReceiptSettings(AppConfigStub::create($this, $config), $invoiceSettings, $this->l10n());
		$donations = $this->createMock(DonationMapper::class);
		$donations->method('findByDonor')->willReturnCallback(fn (string $kind, int $id): array => array_values(array_filter(
			$this->donations,
			static fn (Donation $d): bool => $d->donor() === [$kind, $id],
		)));
		$donations->method('findByJournal')->willReturnCallback(fn (int $id): ?Donation => $this->donations[$id] ?? null);
		$donations->method('delete')->willReturnCallback(function (Donation $d): Donation {
			unset($this->donations[$d->getJournalId()]);
			return $d;
		});
		$lines = $this->createMock(JournalLineMapper::class);
		$lines->method('findByJournals')->willReturnCallback(fn (array $ids): array => array_intersect_key($this->lines, array_flip($ids)));
		$debtors = $this->createMock(DebtorMapper::class);
		$debtors->method('findAllByMember')->willReturnCallback(fn (int $id): array => $this->debtor !== null && $this->debtor->getMemberId() === $id ? [$this->debtor] : []);
		$debtors->method('find')->willReturnCallback(fn (): Debtor => $this->debtor ?? throw new \OCP\AppFramework\Db\DoesNotExistException('debtor'));

		return new DonationReceiptService(
			$receipts,
			$storage,
			$settings,
			$renderer,
			$members,
			$openItems,
			$journals,
			$numbers,
			$transaction,
			$audit,
			ClubClockStub::at($today),
			$this->l10n(),
			new DonationLedger($settings, $donations, $journals, $lines, $openItems),
			$donations,
			$debtors,
		);
	}

	/** Eine Spendenbuchung: Haben auf dem Spendenkonto, dazu eine fremde Zeile. */
	private function donation(int $journalId, string $date, int $cents, string $kind = Donation::DONOR_MEMBER, int $donorId = 7, bool $waiver = false): void {
		$this->journal($journalId, $date);
		$this->lines[$journalId] = [$this->line($journalId, 1, $cents, 0), $this->line($journalId, self::DONATIONS, 0, $cents)];
		$d = new Donation();
		$d->setJournalId($journalId);
		$d->setMemberId($kind === Donation::DONOR_MEMBER ? $donorId : 0);
		$d->setDebtorId($kind === Donation::DONOR_DEBTOR ? $donorId : 0);
		$d->setWaiver($waiver ? 1 : 0);
		$this->donations[$journalId] = $d;
	}

	private function line(int $journalId, int $account, int $debit, int $credit): JournalLine {
		$l = new JournalLine();
		$l->setJournalId($journalId);
		$l->setAccountId($account);
		$l->setDebitCents($debit);
		$l->setCreditCents($credit);
		return $l;
	}

	private function sponsor(bool $address = true): Debtor {
		$d = new Debtor();
		$d->setId(3);
		$d->setKind(Debtor::KIND_ORGANISATION);
		$d->setName('Autohaus Beispiel GmbH');
		$d->setCountry('DE');
		if ($address) {
			$d->setStreet('Industriestraße 3');
			$d->setPostalCode('12345');
			$d->setCity('Musterstadt');
		}
		return $d;
	}

	private function l10n(): IL10N&MockObject {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		return $l10n;
	}

	private function member(bool $address = true): Member {
		$m = new Member();
		$m->setId(7);
		$m->setMemberType(Member::TYPE_PERSON);
		$m->setFirstName('Erika');
		$m->setLastName('Mustermann');
		if ($address) {
			$m->setStreet('Hauptstraße 5');
			$m->setPostalCode('12345');
			$m->setCity('Musterstadt');
		}
		return $m;
	}

	private function paid(int $id, int $cents, ?int $journalId = null, ?string $settledAt = null, string $type = OpenItem::TYPE_CONTRIBUTION, string $status = 'paid'): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setMemberId(7);
		$item->setType($type);
		$item->setStatus($status);
		$item->setAmountCents($cents);
		$item->setPaidJournalId($journalId);
		$item->setSettledAt($settledAt);
		$item->setDueDate('2025-01-15');
		$item->setDescription('Beitrag ' . $id);
		return $item;
	}

	private function journal(int $id, string $date): void {
		$j = new Journal();
		$j->setId($id);
		$j->setDate($date);
		$this->journals[$id] = $j;
	}

	public function testZahltagIstDasBuchungsdatumSonstDerTagDerMarkierung(): void {
		$this->journal(100, '2025-12-30');
		$this->items = [
			$this->paid(1, 6000, 100),
			// Ohne Buchung: Tag der Markierung, in der Zeitzone des Vereins (UTC 23:30 = 1. Januar).
			$this->paid(2, 6000, null, '2025-12-31T23:30:00+00:00'),
			$this->paid(3, 500, null, '2025-06-01T10:00:00+00:00', OpenItem::TYPE_FEE),
			$this->paid(4, 6000, null, '2025-06-01T10:00:00+00:00', OpenItem::TYPE_CONTRIBUTION, 'waived'),
		];
		$payments = $this->service()->payments(7);
		$this->assertSame([[1, '2025-12-30'], [2, '2026-01-01']], array_map(static fn (array $p): array => [$p['openItemId'], $p['date']], $payments));
	}

	public function testUebersichtNenntNurAbgeschlosseneJahre(): void {
		$this->journal(100, '2025-03-01');
		$this->journal(101, '2025-09-01');
		$this->journal(102, '2026-03-01');
		$this->items = [$this->paid(1, 6000, 100), $this->paid(2, 4000, 101), $this->paid(3, 6000, 102)];
		$overview = $this->service()->overview(7);
		$this->assertTrue($overview['enabled']);
		$this->assertSame([], $overview['problems']);
		$this->assertSame([['year' => 2025, 'amountCents' => 10000, 'count' => 2, 'receiptId' => null]], $overview['years']);
	}

	public function testAusgeschaltetZeigtNichts(): void {
		$overview = $this->service([DonationReceiptSettings::SETTING_ENABLED => '0'])->overview(7);
		$this->assertFalse($overview['enabled']);
		$this->assertSame([], $overview['years']);
	}

	public function testStelltDieSammelbestaetigungEinesJahresAus(): void {
		$this->journal(100, '2025-03-01');
		$this->journal(101, '2025-09-01');
		$this->journal(102, '2026-03-01');
		$this->items = [$this->paid(2, 4000, 101), $this->paid(1, 6000, 100), $this->paid(3, 6000, 102)];

		$receipt = $this->service()->issue(7, 2025, 'kassenwart');

		$this->assertSame('ZB-2026-0001', $receipt->getNumber());
		$this->assertSame(10000, $receipt->getAmountCents());
		$this->assertSame(['2025-01-01', '2025-12-31'], [$receipt->getPeriodFrom(), $receipt->getPeriodTo()]);
		$this->assertSame([1, 2], array_column($receipt->itemList(), 'openItemId'));
		$this->assertSame('ZB-2026-0001|2025-03-01,2025-09-01|10000', $this->renderedFor);
		$this->assertSame('kassenwart', $receipt->getIssuedBy());
		$this->assertStringStartsWith('ZB-2026-0001', $receipt->getFileName());
		$this->assertSame('Zuwendungsbestätigung ausgestellt', $this->audit[0][0]);
		$this->assertSame(hash('sha256', '%PDF-test'), $this->audit[0][1]['sha256']);
	}

	public function testLaufendesJahrErstNachSeinemEnde(): void {
		$this->expectExceptionMessage('erst nach Ablauf des Kalenderjahres');
		$this->service()->issue(7, 2026, 'kassenwart');
	}

	public function testOhneAbziehbareBeitraegeNurSpenden(): void {
		$config = self::COMPLETE;
		unset($config[DonationReceiptSettings::SETTING_FEES_DEDUCTIBLE]);
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service($config);
		try {
			$service->issue(7, 2025, 'kassenwart');
			$this->fail('Beiträge eines Sportvereins dürfen nicht bestätigt werden');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString('keine Zuwendungen', $e->getMessage());
		}

		$this->donation(200, '2025-06-01', 10000);
		$receipt = $service->issue(7, 2025, 'kassenwart');
		$this->assertSame(10000, $receipt->getAmountCents());
		$this->assertSame(['j:200'], array_map([DonationReceipt::class, 'itemKey'], $receipt->itemList()));
		$this->assertFalse($this->renderedFeesDeductible, 'Satz für nicht abziehbare Beiträge gehört aufs PDF');
	}

	public function testSammelbestaetigungEnthaeltBeitraegeUndSpendenNurVomSpendenkonto(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$this->donation(200, '2025-06-01', 10000, waiver: true);
		// Eine Buchung mit nur 30 € auf dem Spendenkonto, 70 € auf einem anderen.
		$this->donation(201, '2025-07-01', 3000);
		$this->lines[201][] = $this->line(201, 1, 7000, 0);
		$this->lines[201][] = $this->line(201, 60, 0, 7000);

		$overview = $this->service()->overview(7);
		$this->assertSame([['year' => 2025, 'amountCents' => 19000, 'count' => 3, 'receiptId' => null]], $overview['years']);

		$receipt = $this->service()->issue(7, 2025, 'kassenwart');
		$this->assertSame(19000, $receipt->getAmountCents());
		$items = $receipt->itemList();
		$this->assertSame(['beitrag', 'spende', 'spende'], array_column($items, 'type'));
		$this->assertSame([false, true, false], array_column($items, 'waiver'));
		$this->assertSame('sammel', $this->renderedType);
	}

	public function testEinzelbestaetigungSofortUndNichtNochEinmalInDerSammelbestaetigung(): void {
		$this->donation(200, '2025-06-01', 10000);
		$this->donation(201, '2025-08-01', 2500);
		$service = $this->service();

		$single = $service->issueSingle(200, 'kassenwart');
		$this->assertSame(DonationReceipt::TYPE_SINGLE, $single->getReceiptType());
		$this->assertSame(['2025-06-01', '2025-06-01'], [$single->getPeriodFrom(), $single->getPeriodTo()]);
		$this->assertSame('einzel', $this->renderedType);

		try {
			$service->issueSingle(200, 'kassenwart');
			$this->fail('Dieselbe Spende zweimal bestätigt');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString($single->getNumber(), $e->getMessage());
		}

		$this->assertSame(2500, $service->overview(7)['years'][0]['amountCents']);
		$collective = $service->issue(7, 2025, 'kassenwart');
		$this->assertSame(['j:201'], array_map([DonationReceipt::class, 'itemKey'], $collective->itemList()));
	}

	public function testEinzelbestaetigungAuchImLaufendenJahrAberNichtVorDerGutschrift(): void {
		$this->donation(200, '2026-11-03', 5000);
		$this->donation(201, '2026-12-01', 5000);
		$service = $this->service();
		$this->assertSame(2026, $service->issueSingle(200, 'kassenwart')->getReceiptYear());
		$this->expectExceptionMessage('Tag der Gutschrift');
		$service->issueSingle(201, 'kassenwart');
	}

	public function testExternerSpenderBrauchtEineAnschrift(): void {
		$this->donation(200, '2025-06-01', 10000, Donation::DONOR_DEBTOR, 3);
		$this->debtor = $this->sponsor(false);
		$service = $this->service();
		try {
			$service->issueCollective(Donation::DONOR_DEBTOR, 3, 2025, 'kassenwart');
			$this->fail('Ohne Anschrift');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString('Anschrift des Spenders', $e->getMessage());
		}

		$this->debtor = $this->sponsor();
		$receipt = $service->issueCollective(Donation::DONOR_DEBTOR, 3, 2025, 'kassenwart');
		$this->assertSame([0, 3], [$receipt->getMemberId(), $receipt->getDebtorId()]);
		$this->assertStringContainsString('Autohaus Beispiel GmbH', $receipt->getFileName());
		$this->assertSame(['Autohaus Beispiel GmbH', 'Industriestraße 3', '12345 Musterstadt'], DonationReceiptService::debtorLines($this->debtor));
	}

	public function testGeaenderteSpendenbuchungMachtDieBestaetigungUeberholt(): void {
		$this->donation(200, '2025-06-01', 10000);
		$service = $this->service();
		$service->issueSingle(200, 'kassenwart');
		$this->assertFalse($service->overview(7)['receipts'][0]['outdated']);

		$this->lines[200][1]->setCreditCents(9000);
		$this->assertTrue($service->overview(7)['receipts'][0]['outdated']);
		$this->lines[200][1]->setCreditCents(10000);
		$this->donations[200]->setWaiver(1);
		$this->assertTrue($service->overview(7)['receipts'][0]['outdated']);
	}

	public function testAbgelaufenerFreistellungsbescheidSperrt(): void {
		$config = [DonationReceiptSettings::SETTING_NOTICE_DATE => '2021-11-17'] + self::COMPLETE;
		$this->expectExceptionMessage('älter als 5 Jahre');
		$this->service($config)->issue(7, 2025, 'kassenwart');
	}

	public function testGueltigkeitNachParagraph63Abs5AO(): void {
		$this->assertFalse(DonationReceiptSettings::isExpired('freistellung', '2021-11-18', '2026-11-18'));
		$this->assertTrue(DonationReceiptSettings::isExpired('freistellung', '2021-11-17', '2026-11-18'));
		$this->assertFalse(DonationReceiptSettings::isExpired('feststellung', '2023-11-18', '2026-11-18'));
		$this->assertTrue(DonationReceiptSettings::isExpired('feststellung', '2023-11-17', '2026-11-18'));
	}

	public function testOhneAnschriftKeineBestaetigung(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$this->expectExceptionMessage('fehlt die Anschrift');
		$this->service(member: $this->member(false))->issue(7, 2025, 'kassenwart');
	}

	public function testJeJahrNurEineGueltigeBestaetigung(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service();
		$first = $service->issue(7, 2025, 'kassenwart');
		try {
			$service->issue(7, 2025, 'kassenwart');
			$this->fail('Zweite Bestätigung für dasselbe Jahr');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString($first->getNumber(), $e->getMessage());
		}

		// Nach dem Stornieren geht es wieder; die stornierte bleibt erhalten.
		$service->void((int)$first->getId(), 'Anschrift falsch', 'kassenwart');
		$second = $service->issue(7, 2025, 'kassenwart');
		$this->assertSame('ZB-2026-0002', $second->getNumber());
		$this->assertTrue($first->isVoided());
		$this->assertSame('Anschrift falsch', $first->getVoidReason());
	}

	/** Bestätigungen des aus dem Mitglied angelegten Rechnungsempfängers tragen denselben Namen (member_id = 0). */
	public function testAnonymisierungLoeschtAuchBestaetigungenDesRechnungsempfaengers(): void {
		$this->debtor = $this->sponsor();
		$this->debtor->setMemberId(7);
		$this->donation(60, '2025-04-01', 5000);
		$this->donation(61, '2025-05-01', 7000, Donation::DONOR_DEBTOR, 3);
		$this->donation(62, '2025-06-01', 9000, Donation::DONOR_DEBTOR, 4);
		$service = $this->service();
		$own = $service->issueSingle(60, 'kassier')->getNumber();
		$asDebtor = $service->issueSingle(61, 'kassier')->getNumber();
		$foreign = $service->issueSingle(62, 'kassier')->getNumber();

		$service->deleteForMember(7);

		$this->assertSame([62], array_keys($this->donations));
		$this->assertEqualsCanonicalizing([$own, 'Datei ' . $own, $asDebtor, 'Datei ' . $asDebtor], $this->deleted);
		$this->assertNotContains($foreign, $this->deleted);
	}

	public function testStornierenBrauchtEinenGrund(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service();
		$receipt = $service->issue(7, 2025, 'kassenwart');
		$this->expectException(\InvalidArgumentException::class);
		$service->void((int)$receipt->getId(), '  ', 'kassenwart');
	}

	public function testRuecklastschriftMachtDieBestaetigungUeberholt(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service();
		$service->issue(7, 2025, 'kassenwart');
		$this->assertFalse($service->overview(7)['receipts'][0]['outdated']);

		$this->items[0]->setStatus('open');
		$this->assertTrue($service->overview(7)['receipts'][0]['outdated']);
	}

	public function testMitgliedSiehtNurEigeneGueltigeBestaetigungen(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service();
		$receipt = $service->issue(7, 2025, 'kassenwart');

		$service->assertBelongsTo($receipt, 7);
		$own = $service->forMember(7);
		$this->assertCount(1, $own);
		$this->assertArrayNotHasKey('issuedBy', $own[0]);

		$this->expectException(UserFacingException::class);
		$service->assertBelongsTo($receipt, 8);
	}

	public function testStornierteGibtEsImSelfServiceNicht(): void {
		$this->journal(100, '2025-03-01');
		$this->items = [$this->paid(1, 6000, 100)];
		$service = $this->service();
		$receipt = $service->issue(7, 2025, 'kassenwart');
		$service->void((int)$receipt->getId(), 'falsch', 'kassenwart');
		$this->assertSame([], $service->forMember(7));
		$this->expectException(UserFacingException::class);
		$service->assertBelongsTo($receipt, 7);
	}

	/** Eingezogene Spende (#406): der Spender steht an der Forderung, eine Zuordnung braucht es nicht. */
	public function testEingezogeneSpendeLaesstSichEinzelnBestaetigen(): void {
		$this->items = [$this->paid(9, 2500, 200, type: OpenItem::TYPE_DONATION)];
		$this->journal(200, '2026-03-15');

		$receipt = $this->service()->issueSingle(0, 'kasse', 9);

		$this->assertSame(2500, $receipt->getAmountCents());
		$this->assertSame(7, $receipt->getMemberId());
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->issueSingle(0, 'kasse', 9);
	}

	public function testOffeneSpendeLaesstSichNichtBestaetigen(): void {
		$this->items = [$this->paid(9, 2500, null, type: OpenItem::TYPE_DONATION, status: 'open')];

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->issueSingle(0, 'kasse', 9);
	}

	public function testSammelbestaetigungEnthaeltBeitragUndSpende(): void {
		$this->items = [$this->paid(1, 6000, 100), $this->paid(9, 2500, 200, type: OpenItem::TYPE_DONATION)];
		$this->journal(100, '2025-01-15');
		$this->journal(200, '2025-01-15');

		$this->assertSame(8500, $this->service()->issue(7, 2025, 'kasse')->getAmountCents());
	}
}
