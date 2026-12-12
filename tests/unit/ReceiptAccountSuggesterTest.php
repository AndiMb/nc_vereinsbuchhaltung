<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\Attachment;
use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLine;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\ReceiptIndexMapper;
use OCA\Vereinsbuchhaltung\Db\Rule;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\RulePart;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptAccountSuggester;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptFacts;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Kontovorschlag der Belegvorbelegung: Reihenfolge der Quellen, Sicherungen
 * (aktives Aufwandskonto, nur Empfängerregeln) und die Suche bekannter Firmen.
 */
class ReceiptAccountSuggesterTest extends TestCase {
	private const USER = '__verein__';
	private const VENDOR = 'Muster Sport GmbH';

	private ReceiptIndexMapper&MockObject $index;
	private BankTransactionMapper&MockObject $bank;
	private AttachmentMapper&MockObject $attachments;
	private JournalMapper&MockObject $journals;
	private JournalLineMapper&MockObject $lines;
	private AccountMapper&MockObject $accounts;
	private RuleMapper&MockObject $rules;
	private IAppConfig&MockObject $config;

	/** @var array<int, array<string,mixed>> */
	private array $indexRows = [];
	/** @var list<Attachment> */
	private array $linked = [];
	/** @var array<int, Journal> */
	private array $journalById = [];
	/** @var array<int, list<JournalLine>> */
	private array $linesByJournal = [];
	/** @var list<array{counterparty:string, contraAccountId:int, count:int}> */
	private array $outgoing = [];
	/** @var list<string> */
	private array $incoming = [];
	/** @var list<Account> */
	private array $accountList = [];
	/** @var list<Rule> */
	private array $ruleList = [];
	private string $clubName = '';

	protected function setUp(): void {
		$this->index = $this->createMock(ReceiptIndexMapper::class);
		$this->bank = $this->createMock(BankTransactionMapper::class);
		$this->attachments = $this->createMock(AttachmentMapper::class);
		$this->journals = $this->createMock(JournalMapper::class);
		$this->lines = $this->createMock(JournalLineMapper::class);
		$this->accounts = $this->createMock(AccountMapper::class);
		$this->rules = $this->createMock(RuleMapper::class);
		$this->config = $this->createMock(IAppConfig::class);

		$this->index->method('findAll')->willReturnCallback(fn (): array => $this->indexRows);
		$this->bank->method('outgoingCounterpartyHistory')->willReturnCallback(fn (): array => $this->outgoing);
		$this->bank->method('incomingCounterpartyNames')->willReturnCallback(fn (): array => $this->incoming);
		$this->attachments->method('findLinked')->willReturnCallback(fn (): array => $this->linked);
		$this->journals->method('findByIds')->willReturnCallback(
			fn (string $u, array $ids): array => array_intersect_key($this->journalById, array_flip($ids)),
		);
		$this->lines->method('findByJournals')->willReturnCallback(
			fn (array $ids): array => array_intersect_key($this->linesByJournal, array_flip($ids)),
		);
		$this->accounts->method('findAll')->willReturnCallback(fn (): array => $this->accountList);
		$this->rules->method('findAll')->willReturnCallback(fn (): array => $this->ruleList);
		$this->config->method('getValueString')->willReturnCallback(fn (): string => $this->clubName);

		// Aufwandskonten 42, 43, 50; Bank 10; inaktiv 44; Ertrag 60.
		$this->accountList = [
			self::account(42, 'expense'),
			self::account(43, 'expense'),
			self::account(50, 'expense'),
			self::account(10, 'asset', true),
			self::account(44, 'expense', false, false),
			self::account(60, 'income'),
		];
	}

	private function suggester(): ReceiptAccountSuggester {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-12 12:00:00', new \DateTimeZone('UTC')));
		return new ReceiptAccountSuggester(
			$this->index, $this->bank, $this->attachments, $this->journals, $this->lines,
			$this->accounts, $this->rules, $this->config, new ClubClock($time),
		);
	}

	private static function account(int $id, string $type, bool $isBank = false, bool $active = true): Account {
		$a = new Account();
		$a->setId($id);
		$a->setType($type);
		$a->setIsBank($isBank);
		$a->setActive($active);
		return $a;
	}

	private function indexVendor(int $fileId, string $vendor): void {
		$this->indexRows[$fileId] = [
			'size' => 1, 'mtime' => 1, 'version' => 1,
			'facts' => new ReceiptFacts(ReceiptFacts::SOURCE_EINVOICE, ReceiptFacts::STATUS_OK, vendor: $vendor),
		];
	}

	/** Verknüpfter Beleg → Buchung vom $date mit Aufwandszeile $accountId und Geldkontozeile 10. */
	private function booking(int $fileId, int $journalId, string $date, int $accountId): void {
		$att = new Attachment();
		$att->setJournalId($journalId);
		$att->setFileId($fileId);
		$this->linked[] = $att;

		$j = new Journal();
		$j->setId($journalId);
		$j->setDate($date);
		$this->journalById[$journalId] = $j;

		$this->linesByJournal[$journalId] = [
			self::line($journalId, $accountId, 1000, 0),
			self::line($journalId, 10, 0, 1000),
		];
	}

	private static function line(int $journalId, int $accountId, int $debit, int $credit): JournalLine {
		$l = new JournalLine();
		$l->setJournalId($journalId);
		$l->setAccountId($accountId);
		$l->setDebitCents($debit);
		$l->setCreditCents($credit);
		return $l;
	}

	private static function rule(string $field, string $value, int $account, array $parts = []): Rule {
		$r = new Rule();
		$r->setMatchField($field);
		$r->setMatchValue($value);
		$r->setContraAccountId($account);
		$r->setPartsList($parts);
		return $r;
	}

	private function outgoing(string $counterparty, int $account, int $count = 1): void {
		$this->outgoing[] = ['counterparty' => $counterparty, 'contraAccountId' => $account, 'count' => $count];
	}

	public function testFruehereBuchungGewinnt(): void {
		$this->indexVendor(1, self::VENDOR);
		$this->indexVendor(2, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 42);
		$this->booking(2, 102, '2026-11-01', 42);
		$this->outgoing(self::VENDOR, 43, 5);

		$this->assertSame(['id' => 42, 'source' => 'history'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testHaeufigstesKontoDerLetzten24Monate(): void {
		$this->indexVendor(1, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 42);
		$this->booking(1, 102, '2026-11-01', 42);
		$this->booking(1, 103, '2024-01-15', 50);
		$this->booking(1, 104, '2024-02-15', 50);
		$this->booking(1, 105, '2024-03-15', 50);

		$this->assertSame(['id' => 42, 'source' => 'history'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testGeldkontoZeileZaehltNicht(): void {
		$this->indexVendor(1, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 42);

		$result = $this->suggester()->suggest(self::USER, self::VENDOR, '');

		$this->assertSame(42, $result['id'] ?? null);
		$this->assertNotSame(10, $result['id'] ?? null);
	}

	public function testBankhistorieWennKeineBeleghistorie(): void {
		$this->outgoing('MUSTER SPORT GmbH', 43, 2);

		$this->assertSame(['id' => 43, 'source' => 'bank'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testBankregelNurEmpfaengerMitSicherung(): void {
		$text = 'Rechnung der Telekom Deutschland, Miete für Dezember';

		$this->ruleList = [self::rule('counterparty', 'Telekom', 42)];
		$this->assertSame(['id' => 42, 'source' => 'rule'], $this->suggester()->suggest(self::USER, null, $text));

		$this->ruleList = [self::rule('purpose', 'Miete', 42)];
		$this->assertNull($this->suggester()->suggest(self::USER, null, $text));

		$this->ruleList = [self::rule('counterparty', 'Tel', 42)];
		$this->assertNull($this->suggester()->suggest(self::USER, null, $text));

		$part = new RulePart();
		$this->ruleList = [self::rule('counterparty', 'Telekom', 42, [$part])];
		$this->assertNull($this->suggester()->suggest(self::USER, null, $text));
	}

	public function testInaktivesOderErtragskontoFaelltDurch(): void {
		$this->indexVendor(1, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 44);
		$this->outgoing(self::VENDOR, 43);
		$this->assertSame(['id' => 43, 'source' => 'bank'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));

		$this->linked = [];
		$this->journalById = [];
		$this->linesByJournal = [];
		$this->booking(1, 102, '2026-10-01', 60);
		$this->assertSame(['id' => 43, 'source' => 'bank'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testOhneFirmaNurRegelGegenText(): void {
		$this->ruleList = [self::rule('counterparty', 'Stadtwerke', 43)];

		$this->assertSame(['id' => 43, 'source' => 'rule'], $this->suggester()->suggest(self::USER, null, 'Abrechnung Stadtwerke Musterstadt'));
		$this->assertNull($this->suggester()->suggest(self::USER, null, 'Abrechnung irgendeiner Firma'));
	}

	public function testBekannteFirmenOhneVereinsnamen(): void {
		$this->clubName = 'TV Musterstadt e. V.';
		$this->outgoing('TV Musterstadt e.V.', 42);
		$this->outgoing('MUSTER SPORT', 42);
		$this->indexVendor(1, 'Muster Sport GmbH');

		$this->assertSame(['Muster Sport GmbH'], $this->suggester()->knownVendors(self::USER));
	}

	public function testFindVendorLaengsterTreffer(): void {
		$this->outgoing('Muster', 42);
		$this->outgoing('Muster Sport GmbH', 42);

		$this->assertSame(
			'Muster Sport GmbH',
			$this->suggester()->findVendor(self::USER, 'Rechnung von Muster Sport GmbH an den Verein, Muster'),
		);
		$this->assertNull($this->suggester()->findVendor(self::USER, 'Rechnung von Unbekannt'));
	}

	public function testBekannteFirmenBrauchenBuchstabenUndVierZeichen(): void {
		$this->outgoing('1234', 42);
		$this->outgoing('AB', 42);
		$this->outgoing('A&B', 42);
		$this->outgoing('Obi', 42);
		$this->outgoing('REWE', 42);
		$this->indexVendor(1, '4711 GmbH');

		$this->assertSame(['REWE'], $this->suggester()->knownVendors(self::USER));
		$this->assertNull($this->suggester()->findVendor(self::USER, 'Kundennummer 1234, Filiale AB'));
	}

	public function testZahlerMitEingaengenSindKeineFirmen(): void {
		// Ein Mitglied, dem der Verein Auslagen erstattet hat und das auch Beiträge zahlt.
		$this->outgoing('Max Müller', 42);
		$this->outgoing('REWE', 43);
		$this->incoming = ['MAX MÜLLER'];

		$this->assertSame(['REWE'], $this->suggester()->knownVendors(self::USER));
		$this->assertSame('REWE', $this->suggester()->findVendor(self::USER, "REWE Markt GmbH\nz. Hd. Max Müller\nSumme 12,00"));
	}

	public function testFindVendorZweiVerschiedeneNamenLeer(): void {
		$this->outgoing('REWE', 42);
		$this->outgoing('Sparkasse Musterstadt', 50);

		$this->assertNull($this->suggester()->findVendor(self::USER, "REWE Markt GmbH\nBankverbindung: Sparkasse Musterstadt"));
		$this->assertSame('REWE', $this->suggester()->findVendor(self::USER, 'REWE Markt GmbH'));
	}

	public function testGleichstandInDerBeleghistorieUeberlaesstDerBankDasWort(): void {
		$this->indexVendor(1, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 42);
		$this->booking(1, 102, '2026-11-01', 43);
		$this->outgoing(self::VENDOR, 50);

		$this->assertSame(['id' => 50, 'source' => 'bank'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testGleichstandInDerBankhistorieUeberlaesstDerRegelDasWort(): void {
		$this->outgoing(self::VENDOR, 42, 2);
		$this->outgoing('MUSTER SPORT', 43, 2);
		$this->ruleList = [self::rule('counterparty', 'Muster Sport', 50)];

		$this->assertSame(['id' => 50, 'source' => 'rule'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testAufteilungZaehltJedesAufwandskontoEinmal(): void {
		// Buchung 101 hat drei Aufwandszeilen auf 43, die Buchungen 102 und 103 je eine
		// auf 42: je Buchung gezählt gewinnt 42 (2:1), nicht 43 nach Zeilen (3:2).
		$this->indexVendor(1, self::VENDOR);
		$this->booking(1, 101, '2026-10-01', 43);
		$this->linesByJournal[101][] = self::line(101, 43, 500, 0);
		$this->linesByJournal[101][] = self::line(101, 43, 500, 0);
		$this->booking(1, 102, '2026-11-01', 42);
		$this->booking(1, 103, '2026-11-15', 42);

		$this->assertSame(['id' => 42, 'source' => 'history'], $this->suggester()->suggest(self::USER, self::VENDOR, ''));
	}

	public function testErsteTreffendeRegelMitUngeeignetemKontoBeendetDieRegelquelle(): void {
		$this->ruleList = [
			self::rule('counterparty', 'Telekom', 60),
			self::rule('counterparty', 'Telekom', 42),
		];

		$this->assertNull($this->suggester()->suggest(self::USER, null, 'Rechnung der Telekom Deutschland'));
	}
}
