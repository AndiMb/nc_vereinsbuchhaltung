<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Proposal;
use OCA\Vereinsbuchhaltung\Db\ProposalMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Exception\PeriodClosedException;
use OCA\Vereinsbuchhaltung\Exception\ProposalLimitException;
use OCA\Vereinsbuchhaltung\Exception\ProposalValidationException;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #321: Buchungsvorschläge anderer Apps – Prüfung, Anlegen, Ersetzen,
 * Zurückziehen und Verwerfen.
 */
class ProposalServiceTest extends TestCase {

	private const ACC_1200 = 1;
	private const ACC_4000 = 2;
	private const ACC_4999 = 3;
	private const ACC_6000 = 4;
	private const CC_AKTIV = 10;
	private const CC_INAKTIV = 11;

	private ProposalMapper&MockObject $proposals;
	private AccountMapper&MockObject $accounts;
	private BookingCostCenterMapper&MockObject $costCenters;
	private CostCenterSettings&MockObject $settings;
	private PeriodService&MockObject $periods;
	private AuditService&MockObject $audit;
	private JournalMapper&MockObject $journals;

	protected function setUp(): void {
		$this->proposals = $this->createMock(ProposalMapper::class);
		$this->accounts = $this->createMock(AccountMapper::class);
		$this->costCenters = $this->createMock(BookingCostCenterMapper::class);
		$this->settings = $this->createMock(CostCenterSettings::class);
		$this->periods = $this->createMock(PeriodService::class);
		$this->audit = $this->createMock(AuditService::class);
		$this->journals = $this->createMock(JournalMapper::class);

		$all = [
			self::account(self::ACC_1200, '1200', 'Bank', 'asset', true),
			self::account(self::ACC_4000, '4000', 'Beiträge', 'income', true),
			self::account(self::ACC_4999, '4999', 'Alt', 'income', false),
			self::account(self::ACC_6000, '6000', 'Porto', 'expense', true),
		];
		$this->accounts->method('findAll')->willReturn($all);
		$this->accounts->method('find')->willReturnCallback(static function (int $id) use ($all): Account {
			foreach ($all as $account) {
				if ($account->getId() === $id) {
					return $account;
				}
			}
			throw new DoesNotExistException('');
		});

		$aktiv = self::costCenter(self::CC_AKTIV, 'JU', 'Jugend', true);
		$inaktiv = self::costCenter(self::CC_INAKTIV, 'AL', 'Alt', false);
		$this->costCenters->method('findAll')->willReturn([$aktiv, $inaktiv]);
		$this->costCenters->method('find')->willReturnCallback(static function (int $id) use ($aktiv, $inaktiv): BookingCostCenter {
			return match ($id) {
				self::CC_AKTIV => $aktiv,
				self::CC_INAKTIV => $inaktiv,
				default => throw new DoesNotExistException(''),
			};
		});

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []): string => $text);
		$this->l10n = $l10n;
	}

	private IL10N&MockObject $l10n;

	private static function account(int $id, string $number, string $name, string $type, bool $active): Account {
		$a = new Account();
		$a->setId($id);
		$a->setNumber($number);
		$a->setName($name);
		$a->setType($type);
		$a->setActive($active);
		return $a;
	}

	private static function costCenter(int $id, string $code, string $name, bool $active): BookingCostCenter {
		$c = new BookingCostCenter();
		$c->setId($id);
		$c->setCode($code);
		$c->setName($name);
		$c->setActive($active);
		return $c;
	}

	private function service(bool $costCentersOn = false): ProposalService {
		$this->settings->method('isEnabled')->willReturn($costCentersOn);
		$runner = $this->createMock(TransactionRunner::class);
		$runner->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$runner->method('runWithRetry')->willReturnCallback(static fn (callable $fn) => $fn());
		return $this->build($runner);
	}

	private function build(TransactionRunner $runner): ProposalService {
		return new ProposalService(
			$this->proposals,
			$this->accounts,
			$this->costCenters,
			$this->settings,
			$this->periods,
			$runner,
			$this->audit,
			$this->l10n,
			$this->journals,
		);
	}

	private static function proposal(int $id, string $ref, int $cents, string $status = Proposal::STATUS_OPEN): Proposal {
		$p = new Proposal();
		$p->setId($id);
		$p->setUserId('__verein__');
		$p->setExternalRef($ref);
		$p->setProposalDate('2027-01-15');
		$p->setAmountCents($cents);
		$p->setDescription('alt');
		$p->setStatus($status);
		$p->setCreatedBy('test2');
		$p->setCreatedAt(new \DateTime('2027-01-01 10:00:00'));
		$p->setUpdatedAt(new \DateTime('2027-01-01 10:00:00'));
		return $p;
	}

	/** @return array<string,mixed> */
	private static function ok(): array {
		return ['externalRef' => 'vv:beitrag:2027-erw', 'date' => '2027-01-15', 'amountCents' => 124000, 'description' => 'Beiträge'];
	}

	public static function ungueltig(): array {
		$ok = self::ok();
		return [
			'Referenz fehlt' => ['externalRef', array_diff_key($ok, ['externalRef' => 1])],
			'Referenz leer' => ['externalRef', ['externalRef' => '  '] + $ok],
			'Referenz 191' => ['externalRef', ['externalRef' => str_repeat('a', 191)] + $ok],
			// Datenbanken vergleichen "a" und "a " unterschiedlich: keine Ränder aus Leerraum.
			'Referenz mit Leerzeichen vorn' => ['externalRef', ['externalRef' => ' vv:a'] + $ok],
			'Referenz mit Leerzeichen hinten' => ['externalRef', ['externalRef' => 'vv:a '] + $ok],
			'Referenz mit Tabulator hinten' => ['externalRef', ['externalRef' => "vv:a\t"] + $ok],
			'Referenz mit Zeilenumbruch hinten' => ['externalRef', ['externalRef' => "vv:a\n"] + $ok],
			'Datum 30.02.' => ['date', ['date' => '2026-02-30'] + $ok],
			'Datum mit Zeilenumbruch' => ['date', ['date' => "2026-12-12\n"] + $ok],
			'Datum deutsch' => ['date', ['date' => '12.12.2026'] + $ok],
			'Datum Jahr 1' => ['date', ['date' => '0001-01-01'] + $ok],
			'Datum vor 2000' => ['date', ['date' => '1999-12-31'] + $ok],
			'Datum nach 2100' => ['date', ['date' => '2101-01-01'] + $ok],
			'Betrag 0' => ['amountCents', ['amountCents' => 0] + $ok],
			'Betrag Komma' => ['amountCents', ['amountCents' => 1240.5] + $ok],
			'Betrag mit Zeilenumbruch' => ['amountCents', ['amountCents' => "124000\n"] + $ok],
			'Betrag bool' => ['amountCents', ['amountCents' => true] + $ok],
			'Betrag null' => ['amountCents', ['amountCents' => null] + $ok],
			'Betrag zu groß' => ['amountCents', ['amountCents' => 100000000001] + $ok],
			'Referenz kein UTF-8' => ['externalRef', ['externalRef' => "a\xC3\x28"] + $ok],
			'Text kein UTF-8' => ['description', ['description' => "a\xC3\x28"] + $ok],
			'Gruppe kein UTF-8' => ['group', ['group' => "a\xC3\x28"] + $ok],
			'Quelle kein UTF-8' => ['source', ['source' => "a\xC3\x28"] + $ok],
			'Text leer' => ['description', ['description' => '   '] + $ok],
			'Text 256' => ['description', ['description' => str_repeat('x', 256)] + $ok],
			'Konto inaktiv' => ['accountId', ['accountId' => self::ACC_4999] + $ok],
			'Konto Bank' => ['accountId', ['accountId' => self::ACC_1200] + $ok],
			'Konto unbekannt' => ['accountId', ['accountId' => 999] + $ok],
			'Kostenstelle ohne Konto' => ['costCenterId', ['costCenterId' => self::CC_AKTIV] + $ok],
			'Kostenstelle inaktiv' => ['costCenterId', ['accountId' => self::ACC_4000, 'costCenterId' => self::CC_INAKTIV] + $ok],
			'Kostenstelle unbekannt' => ['costCenterId', ['accountId' => self::ACC_4000, 'costCenterId' => 999] + $ok],
			'Gruppe 191' => ['group', ['group' => str_repeat('g', 191)] + $ok],
			'Quelle 65' => ['source', ['source' => str_repeat('s', 65)] + $ok],
			'Datei 0' => ['fileId', ['fileId' => 0] + $ok],
		];
	}

	#[DataProvider('ungueltig')]
	public function testValidierung(string $field, array $input): void {
		$this->proposals->expects($this->never())->method('insert');
		$this->proposals->expects($this->never())->method('updateIfOpen');
		try {
			$this->service(costCentersOn: true)->upsert('__verein__', $input, 'test2');
			$this->fail('keine Ausnahme');
		} catch (ProposalValidationException $e) {
			$this->assertSame($field, $e->field);
		}
	}

	public function testGrenzwerteWerdenAngenommen(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('insert')->willReturnArgument(0);
		// 190 Umlaute, Betrag -10^11 als Ziffern-Zeichenkette, 255 Zeichen Text
		$r = $this->service()->upsert('__verein__', [
			'externalRef' => str_repeat('ä', 190),
			'date' => '2027-01-15',
			'amountCents' => '-100000000000',
			'description' => str_repeat('x', 255),
		], 'test2');
		$this->assertSame(-100000000000, $r['proposal']->getAmountCents());
		$this->assertNull($r['proposal']->getSource());
		$this->assertNull($r['proposal']->getGroupKey());
	}

	public function testDatumsgrenzenWerdenAngenommen(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('insert')->willReturnArgument(0);
		foreach (['2000-01-01', '2100-12-31'] as $date) {
			$r = $this->service()->upsert('__verein__', ['date' => $date] + self::ok(), 'test2');
			$this->assertSame($date, $r['proposal']->getProposalDate());
		}
	}

	public function testReferenzMitLeerzeichenInnenTextGetrimmtGespeichert(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('insert')->willReturnArgument(0);
		$r = $this->service()->upsert('__verein__', ['externalRef' => 'vv:a b', 'description' => '  Text  ', 'group' => '', 'source' => ''] + self::ok(), 'test2');
		$this->assertSame('vv:a b', $r['proposal']->getExternalRef());
		$this->assertSame('Text', $r['proposal']->getDescription());
		$this->assertNull($r['proposal']->getGroupKey());
		$this->assertNull($r['proposal']->getSource());
	}

	public function testKostenstelleBeiAusgeschalteterFunktion(): void {
		try {
			$this->service(costCentersOn: false)->upsert('__verein__', ['accountId' => self::ACC_4000, 'costCenterId' => self::CC_AKTIV] + self::ok(), 'test2');
			$this->fail('keine Ausnahme');
		} catch (ProposalValidationException $e) {
			$this->assertSame('costCenterId', $e->field);
		}
	}

	public function testGueltigesKontoUndGueltigeKostenstelle(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('insert')->willReturnArgument(0);
		$r = $this->service(costCentersOn: true)->upsert('__verein__', [
			'accountId' => self::ACC_4000, 'costCenterId' => self::CC_AKTIV, 'fileId' => '77', 'group' => 'G', 'source' => 'vereinsverwaltung',
		] + self::ok(), 'test2');
		$this->assertSame(self::ACC_4000, $r['proposal']->getAccountId());
		$this->assertSame(self::CC_AKTIV, $r['proposal']->getCostCenterId());
		$this->assertSame(77, $r['proposal']->getFileId());
		$this->assertSame('G', $r['proposal']->getGroupKey());
	}

	public function testNeueReferenzWirdAngelegt(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('countOpen')->willReturn(3);
		$this->proposals->expects($this->once())->method('insert')->willReturnCallback(static function (Proposal $p): Proposal {
			$p->setId(9);
			return $p;
		});
		$this->periods->expects($this->once())->method('assertOpen')->with('__verein__', '2027-01-15');
		$this->audit->expects($this->once())->method('log')->with(
			'Vorschlag angelegt', 'proposal', 9,
			// Text und Referenz wie bei den übrigen Einträgen (description), die Quelle nur, wenn gesetzt.
			['description' => 'Beiträge', 'externalRef' => 'vv:beitrag:2027-erw', 'amount' => 1240.0],
			'test2',
		);
		$r = $this->service()->upsert('__verein__', self::ok(), 'test2');
		$this->assertTrue($r['created']);
		$p = $r['proposal'];
		$this->assertSame(Proposal::STATUS_OPEN, $p->getStatus());
		$this->assertSame('test2', $p->getCreatedBy());
		$this->assertSame('__verein__', $p->getUserId());
		$this->assertSame('2027-01-15', $p->getProposalDate());
	}

	public function testProtokollNenntDieQuelle(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->method('insert')->willReturnArgument(0);
		$this->audit->expects($this->once())->method('log')->with(
			'Vorschlag angelegt', 'proposal', $this->anything(),
			['description' => 'Beiträge', 'externalRef' => 'vv:beitrag:2027-erw', 'amount' => 1240.0, 'source' => 'Vereinsverwaltung'],
			'test2',
		);
		$this->service()->upsert('__verein__', ['source' => 'Vereinsverwaltung'] + self::ok(), 'test2');
	}

	public function testOffeneReferenzWirdErsetzt(): void {
		$existing = self::proposal(3, 'vv:beitrag:2027-erw', 100000);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->expects($this->never())->method('insert');
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->audit->expects($this->once())->method('log')->with('Vorschlag ersetzt', 'proposal', 3, $this->anything(), 'test2');
		$r = $this->service()->upsert('__verein__', ['description' => 'Neuer Text'] + self::ok(), 'test2');
		$this->assertFalse($r['created']);
		$this->assertSame(3, $r['proposal']->getId());
		$this->assertSame(124000, $r['proposal']->getAmountCents());
		$this->assertSame('Neuer Text', $r['proposal']->getDescription());
	}

	public static function bebuchtOderVerworfen(): array {
		return [
			'gebucht' => [Proposal::STATUS_BOOKED],
			'verworfen' => [Proposal::STATUS_DISMISSED],
		];
	}

	#[DataProvider('bebuchtOderVerworfen')]
	public function testGebuchteOderVerworfeneBleibtUnveraendert(string $status): void {
		$existing = self::proposal(4, 'vv:beitrag:2027-erw', 100000, $status);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->periods->method('assertOpen')->willThrowException(new PeriodClosedException('zu'));
		$this->periods->expects($this->never())->method('assertOpen');
		$this->proposals->expects($this->never())->method('insert');
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->audit->expects($this->never())->method('log');
		$r = $this->service()->upsert('__verein__', self::ok(), 'test2');
		$this->assertFalse($r['created']);
		$this->assertFalse($r['changed']);
		$this->assertSame($existing, $r['proposal']);
		$this->assertSame(100000, $r['proposal']->getAmountCents());
	}

	/**
	 * Gebucht oder verworfen: die erneute Lieferung ist nur eine Bestätigung,
	 * auch mit Daten, die heute nicht mehr gültig wären (etwa ein inzwischen
	 * deaktiviertes Konto). Geprüft wird nur die Referenz selbst.
	 */
	#[DataProvider('bebuchtOderVerworfen')]
	public function testGebuchteOderVerworfeneVorDerPruefung(string $status): void {
		$existing = self::proposal(4, 'vv:beitrag:2027-erw', 100000, $status);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->audit->expects($this->never())->method('log');
		$r = $this->service()->upsert('__verein__', [
			'externalRef' => 'vv:beitrag:2027-erw',
			'date' => '1999-12-31',
			'amountCents' => 0,
			'description' => '',
			'accountId' => self::ACC_4999,
		], 'test2');
		$this->assertFalse($r['created']);
		$this->assertSame($existing, $r['proposal']);
	}

	#[DataProvider('bebuchtOderVerworfen')]
	public function testGebuchteOderVerworfeneMitUngueltigerReferenz(string $status): void {
		$this->proposals->method('findByRef')->willReturn(self::proposal(4, 'vv:a ', 100000, $status));
		try {
			$this->service()->upsert('__verein__', ['externalRef' => 'vv:a '] + self::ok(), 'test2');
			$this->fail('keine Ausnahme');
		} catch (ProposalValidationException $e) {
			$this->assertSame('externalRef', $e->field);
		}
	}

	/** Gleiche Daten noch einmal: nichts schreiben, nichts protokollieren, Stand bleibt. */
	public function testUnveraenderteLieferungSchreibtNichts(): void {
		$existing = self::proposal(3, 'vv:beitrag:2027-erw', 124000);
		$existing->setDescription('Beiträge');
		$existing->setAccountId(self::ACC_4000);
		$existing->setCostCenterId(self::CC_AKTIV);
		$existing->setGroupKey('lauf-1');
		$existing->setSource('Vereinsverwaltung');
		$existing->setFileId(77);
		$version = $existing->version();
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->expects($this->never())->method('insert');
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->proposals->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('log');

		$r = $this->service(costCentersOn: true)->upsert('__verein__', [
			'accountId' => (string)self::ACC_4000, 'costCenterId' => self::CC_AKTIV, 'group' => ' lauf-1 ',
			'source' => 'Vereinsverwaltung', 'fileId' => 77, 'description' => ' Beiträge ',
		] + self::ok(), 'test2');

		$this->assertFalse($r['created']);
		$this->assertFalse($r['changed']);
		$this->assertSame($existing, $r['proposal']);
		$this->assertSame($version, $r['proposal']->version());
	}

	/**
	 * Ersetzen in derselben Sekunde wie der vorige Schreibvorgang: updatedAt
	 * hat Sekundengenauigkeit, der Stand muss sich trotzdem sichtbar ändern.
	 */
	public function testErsetzenRueckDenStandMindestensEineSekundeVor(): void {
		$existing = self::proposal(3, 'vv:beitrag:2027-erw', 124000);
		// Voriger Stand liegt (wie bei mehreren Ersetzungen in einer Sekunde)
		// nicht vor der Jetzt-Zeit.
		$future = new \DateTime('@' . (time() + 30));
		$existing->setUpdatedAt(clone $future);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->method('updateIfOpen')->willReturn(1);

		$r = $this->service()->upsert('__verein__', ['amountCents' => 124001] + self::ok(), 'test2');

		$this->assertTrue($r['changed']);
		$this->assertSame((clone $future)->modify('+1 second')->format(\DATE_ATOM), $r['proposal']->getUpdatedAt()->format(\DATE_ATOM));
	}

	public function testErsetzenNimmtSonstDieJetztZeit(): void {
		$existing = self::proposal(3, 'vv:beitrag:2027-erw', 124000);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->method('updateIfOpen')->willReturn(1);
		$before = time();

		$r = $this->service()->upsert('__verein__', ['amountCents' => 124001] + self::ok(), 'test2');

		$this->assertGreaterThanOrEqual($before, $r['proposal']->getUpdatedAt()->getTimestamp());
	}

	/** @return array<string, array{array<string,mixed>}> */
	public static function einFeldAnders(): array {
		return [
			'Datum' => [['date' => '2027-01-16']],
			'Betrag' => [['amountCents' => 124001]],
			'Text' => [['description' => 'Beiträge neu']],
			'Konto weg' => [['accountId' => null, 'costCenterId' => null]],
			'Kostenstelle weg' => [['costCenterId' => null]],
			'Gruppe' => [['group' => 'lauf-2']],
			'Quelle weg' => [['source' => null]],
			'Datei' => [['fileId' => 78]],
		];
	}

	#[DataProvider('einFeldAnders')]
	public function testEinFeldAndersWirdErsetzt(array $change): void {
		$existing = self::proposal(3, 'vv:beitrag:2027-erw', 124000);
		$existing->setDescription('Beiträge');
		$existing->setAccountId(self::ACC_4000);
		$existing->setCostCenterId(self::CC_AKTIV);
		$existing->setGroupKey('lauf-1');
		$existing->setSource('Vereinsverwaltung');
		$existing->setFileId(77);
		$this->proposals->method('findByRef')->willReturn($existing);
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->audit->expects($this->once())->method('log');

		$r = $this->service(costCentersOn: true)->upsert('__verein__', $change + [
			'accountId' => self::ACC_4000, 'costCenterId' => self::CC_AKTIV, 'group' => 'lauf-1',
			'source' => 'Vereinsverwaltung', 'fileId' => 77,
		] + self::ok(), 'test2');

		$this->assertFalse($r['created']);
		$this->assertTrue($r['changed']);
	}

	public function testFestgeschriebenesJahr(): void {
		$this->proposals->method('findByRef')->willReturn(null);
		$this->proposals->expects($this->never())->method('insert');
		$this->periods->method('assertOpen')->willThrowException(new PeriodClosedException('zu'));
		$this->expectException(PeriodClosedException::class);
		$this->service()->upsert('__verein__', self::ok(), 'test2');
	}

	public function testObergrenze(): void {
		$this->proposals->method('countOpen')->willReturn(ProposalService::MAX_OPEN);
		$this->proposals->method('findByRef')->willReturnOnConsecutiveCalls(null, self::proposal(3, 'vv:beitrag:2027-erw', 100000));
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->proposals->expects($this->never())->method('insert');
		$service = $this->service();
		try {
			$service->upsert('__verein__', self::ok(), 'test2');
			$this->fail('keine Ausnahme');
		} catch (ProposalLimitException) {
			$this->addToAssertionCount(1);
		}
		// Eine vorhandene offene Referenz wird auch bei 500 ersetzt.
		$r = $service->upsert('__verein__', self::ok(), 'test2');
		$this->assertFalse($r['created']);
	}

	public function testGleichzeitigeDoppelteLieferung(): void {
		$this->settings->method('isEnabled')->willReturn(false);
		$attempts = 0;
		$runner = $this->createMock(TransactionRunner::class);
		$runner->expects($this->never())->method('run');
		$runner->expects($this->once())->method('runWithRetry')->willReturnCallback(static function (callable $fn) use (&$attempts) {
			while (true) {
				$attempts++;
				try {
					return $fn();
				} catch (DbException $e) {
					if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
						throw $e;
					}
				}
			}
		});
		$existing = self::proposal(5, 'vv:beitrag:2027-erw', 124000);
		$this->proposals->method('findByRef')->willReturnOnConsecutiveCalls(null, $existing);
		$this->proposals->method('countOpen')->willReturn(0);
		$this->proposals->expects($this->once())->method('insert')->willThrowException(self::uniqueViolation());
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$r = $this->build($runner)->upsert('__verein__', self::ok(), 'test2');
		$this->assertSame(2, $attempts);
		$this->assertFalse($r['created']);
		$this->assertSame(5, $r['proposal']->getId());
	}

	private static function uniqueViolation(): DbException {
		return new class('dup') extends DbException {
			public function getReason(): ?int {
				return self::REASON_UNIQUE_CONSTRAINT_VIOLATION;
			}
		};
	}

	public function testListe(): void {
		$p = self::proposal(1, 'vv:x', 100);
		$this->proposals->expects($this->once())->method('findFiltered')->with('__verein__', 'vv:x', 'open', 500)->willReturn([$p]);
		$this->assertSame([$p], $this->service()->list('__verein__', 'vv:x', 'open'));
		try {
			$this->service()->list('__verein__', null, 'offen');
			$this->fail('keine Ausnahme');
		} catch (ProposalValidationException $e) {
			$this->assertSame('status', $e->field);
		}
	}

	public function testListOpen(): void {
		$p = self::proposal(1, 'vv:x', 100);
		$this->proposals->expects($this->once())->method('findFiltered')->with('__verein__', null, 'open', 500)->willReturn([$p]);
		$this->assertSame([$p], $this->service()->listOpen('__verein__'));
	}

	public function testZurueckziehen(): void {
		$offen = self::proposal(1, 'vv:offen', 100);
		$gebucht = self::proposal(2, 'vv:gebucht', 100, Proposal::STATUS_BOOKED);
		$this->proposals->method('findByRef')->willReturnCallback(static fn (string $u, string $ref): ?Proposal => match ($ref) {
			'vv:offen' => $offen,
			'vv:gebucht' => $gebucht,
			default => null,
		});
		$this->proposals->expects($this->once())->method('deleteIfOpen')->with($offen)->willReturn(1);
		$this->audit->expects($this->once())->method('log')->with('Vorschlag zurückgezogen', 'proposal', 1, $this->anything(), $this->anything());
		$service = $this->service();
		$service->withdraw('__verein__', 'vv:offen');
		try {
			$service->withdraw('__verein__', 'vv:gebucht');
			$this->fail('keine Ausnahme');
		} catch (ConflictException) {
			$this->addToAssertionCount(1);
		}
		$this->expectException(DoesNotExistException::class);
		$service->withdraw('__verein__', 'vv:unbekannt');
	}

	public function testVerwerfen(): void {
		$offen = self::proposal(1, 'vv:offen', 100);
		$verworfen = self::proposal(2, 'vv:v', 100, Proposal::STATUS_DISMISSED);
		$this->proposals->method('find')->willReturnCallback(static function (int $id) use ($offen, $verworfen): Proposal {
			return match ($id) {
				1 => $offen,
				2 => $verworfen,
				default => throw new DoesNotExistException(''),
			};
		});
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->audit->expects($this->once())->method('log')->with('Vorschlag verworfen', 'proposal', 1, $this->anything(), $this->anything());
		$service = $this->service();
		$this->assertSame(Proposal::STATUS_DISMISSED, $service->dismiss('__verein__', 1)->getStatus());
		try {
			$service->dismiss('__verein__', 2);
			$this->fail('keine Ausnahme');
		} catch (ConflictException) {
			$this->addToAssertionCount(1);
		}
		$this->expectException(DoesNotExistException::class);
		$service->dismiss('__verein__', 99);
	}

	public function testKontenNurAktiveErtragsUndAufwandskonten(): void {
		$this->assertSame([
			['id' => self::ACC_4000, 'number' => '4000', 'name' => 'Beiträge', 'type' => 'income'],
			['id' => self::ACC_6000, 'number' => '6000', 'name' => 'Porto', 'type' => 'expense'],
		], $this->service()->accounts('__verein__'));
	}

	public function testKostenstellenNurAktive(): void {
		$this->assertSame(
			[['id' => self::CC_AKTIV, 'code' => 'JU', 'name' => 'Jugend']],
			$this->service(costCentersOn: true)->costCenters('__verein__'),
		);
	}

	public function testErsetzenBeiVerlorenemStatusLiefertBestehenden(): void {
		$stale = self::proposal(3, 'vv:beitrag:2027-erw', 100000);
		$booked = self::proposal(3, 'vv:beitrag:2027-erw', 100000, Proposal::STATUS_BOOKED);
		$this->proposals->method('findByRef')->willReturnOnConsecutiveCalls($stale, $booked);
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(0);
		$this->audit->expects($this->never())->method('log');
		$r = $this->service()->upsert('__verein__', self::ok(), 'test2');
		$this->assertFalse($r['created']);
		$this->assertSame($booked, $r['proposal']);
	}

	public function testVerwerfenBeiVerlorenemStatus(): void {
		$offen = self::proposal(1, 'vv:offen', 100);
		$this->proposals->method('find')->willReturn($offen);
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(0);
		$this->audit->expects($this->never())->method('log');
		$this->expectException(ConflictException::class);
		$this->service()->dismiss('__verein__', 1);
	}

	public function testZurueckziehenBeiVerlorenemStatus(): void {
		$offen = self::proposal(1, 'vv:offen', 100);
		$this->proposals->method('findByRef')->willReturn($offen);
		$this->proposals->expects($this->once())->method('deleteIfOpen')->willReturn(0);
		$this->audit->expects($this->never())->method('log');
		$this->expectException(ConflictException::class);
		$this->service()->withdraw('__verein__', 'vv:offen');
	}

	public function testZurueckziehenBeiVerschwundenerZeile(): void {
		$offen = self::proposal(1, 'vv:offen', 100);
		$this->proposals->method('findByRef')->willReturnOnConsecutiveCalls($offen, null);
		$this->proposals->expects($this->once())->method('deleteIfOpen')->willReturn(0);
		$this->expectException(DoesNotExistException::class);
		$this->service()->withdraw('__verein__', 'vv:offen');
	}

	public function testKostenstellenLeerWennAus(): void {
		$costCenters = $this->createMock(BookingCostCenterMapper::class);
		$costCenters->expects($this->never())->method($this->anything());
		$this->costCenters = $costCenters;
		$this->assertSame([], $this->service(costCentersOn: false)->costCenters('__verein__'));
	}

	// --- Als gebucht markieren und wieder öffnen ------------------------------

	private function buchung(int $id): Journal {
		$j = new Journal();
		$j->setId($id);
		$j->setUserId('__verein__');
		return $j;
	}

	private static function bankzeile(int $cents, ?int $journalId): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(3);
		$tx->setUserId('__verein__');
		$tx->setAmountCents($cents);
		$tx->setJournalId($journalId);
		return $tx;
	}

	/** @param list<Proposal> $found */
	private function vorhanden(array $found): void {
		$this->journals->method('find')->willReturnCallback(fn (int $id): Journal => $id === 77
			? $this->buchung(77)
			: throw new DoesNotExistException(''));
		$this->proposals->method('findByIds')->willReturn($found);
	}

	public function testMarkBookedSetztGebucht(): void {
		$a = self::proposal(5, 'vv:a', 100000);
		$b = self::proposal(6, 'vv:b', 24000);
		$this->vorhanden([$a, $b]);
		$this->proposals->expects($this->exactly(2))->method('updateIfOpen')->willReturn(1);
		$logged = [];
		$this->audit->expects($this->exactly(2))->method('log')->willReturnCallback(
			static function (string $action, string $type, int $id, array $details) use (&$logged): void {
				$logged[] = [$action, $id, $details['journalId'] ?? null];
			},
		);

		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77));

		foreach ([$a, $b] as $p) {
			$this->assertSame(Proposal::STATUS_BOOKED, $p->getStatus());
			$this->assertSame(77, $p->getJournalId());
		}
		$this->assertSame([['Vorschlag gebucht', 5, 77], ['Vorschlag gebucht', 6, 77]], $logged);
	}

	public function testMarkBookedOhneBankzeile(): void {
		$a = self::proposal(9, 'vv:a', -2000);
		$this->vorhanden([$a]);
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->service()->markBooked('__verein__', [9], 77, null);
		$this->assertSame(Proposal::STATUS_BOOKED, $a->getStatus());
	}

	public function testMarkBookedNichtOffen(): void {
		$this->vorhanden([
			self::proposal(5, 'vv:a', 100000),
			self::proposal(6, 'vv:b', 24000, Proposal::STATUS_DISMISSED),
		]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->audit->expects($this->never())->method('log');
		$this->expectException(ConflictException::class);
		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77));
	}

	public function testMarkBookedUnbekannteId(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(ConflictException::class);
		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77));
	}

	/** Ein gleichzeitiges Verwerfen zwischen Lesen und Schreiben: nichts darf still durchgehen. */
	public function testMarkBookedBeiVerlorenemStatus(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000), self::proposal(6, 'vv:b', 24000)]);
		$this->proposals->method('updateIfOpen')->willReturnOnConsecutiveCalls(1, 0);
		$this->audit->expects($this->never())->method('log');
		$this->expectException(ConflictException::class);
		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77));
	}

	public function testMarkBookedFremdeBuchung(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000), self::proposal(6, 'vv:b', 24000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 78));
	}

	public function testMarkBookedUnbekannteBuchung(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', [5], 78, null);
	}

	public function testMarkBookedSummeWeichtAb(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000), self::proposal(6, 'vv:b', 20000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77));
	}

	public function testMarkBookedVorzeichenZaehlt(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 124000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', [5], 77, self::bankzeile(-124000, 77));
	}

	public static function ungueltigeIds(): array {
		return [
			'leer' => [[]],
			'null' => [[0]],
			'negativ' => [[-5]],
			'doppelt' => [[5, 5]],
			'Zeichenkette' => [['5']],
		];
	}

	#[DataProvider('ungueltigeIds')]
	public function testMarkBookedLeer(array $ids): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', $ids, 77, null);
	}

	// --- Stand der Vorschläge beim Buchen (#321, Ersetzen während der Dialog offen ist)

	public function testMarkBookedMitPassendemStand(): void {
		$a = self::proposal(5, 'vv:a', 100000);
		$b = self::proposal(6, 'vv:b', 24000);
		$this->vorhanden([$a, $b]);
		$this->proposals->expects($this->exactly(2))->method('updateIfOpen')->willReturn(1);
		$versions = [5 => $a->version(), 6 => $b->version()];

		$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77), $versions);

		$this->assertSame(Proposal::STATUS_BOOKED, $a->getStatus());
		$this->assertSame(Proposal::STATUS_BOOKED, $b->getStatus());
	}

	/** Über die Schnittstelle ersetzt, während der Buchhalter den alten Stand vor sich hatte. */
	public function testMarkBookedMitAbweichendemStand(): void {
		$a = self::proposal(5, 'vv:a', 100000);
		$b = self::proposal(6, 'vv:b', 24000);
		$this->vorhanden([$a, $b]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->audit->expects($this->never())->method('log');
		$versions = [5 => $a->version(), 6 => '2026-12-31T23:59:59+00:00'];

		try {
			$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77), $versions);
			$this->fail('keine Ausnahme');
		} catch (ConflictException) {
			$this->addToAssertionCount(1);
		}
		$this->assertSame(Proposal::STATUS_OPEN, $a->getStatus());
	}

	/**
	 * Ersetzt zwischen dem Lesen und dem bedingten Schreiben: der Stand steht
	 * in der WHERE-Klausel, 0 betroffene Zeilen heißt veraltet – nichts wird
	 * als gebucht markiert oder protokolliert.
	 */
	public function testMarkBookedStandSchuetztAuchDasSchreiben(): void {
		$a = self::proposal(5, 'vv:a', 100000);
		$b = self::proposal(6, 'vv:b', 24000);
		$this->vorhanden([$a, $b]);
		$versions = [5 => $a->version(), 6 => $b->version()];
		$expected = [];
		$this->proposals->expects($this->once())->method('updateIfOpen')
			->willReturnCallback(function (Proposal $p, ?\DateTime $expectedUpdatedAt) use (&$expected): int {
				$expected[] = $expectedUpdatedAt;
				return 0;
			});
		$this->audit->expects($this->never())->method('log');

		try {
			$this->service()->markBooked('__verein__', [5, 6], 77, self::bankzeile(124000, 77), $versions);
			$this->fail('keine Ausnahme');
		} catch (ConflictException) {
			$this->addToAssertionCount(1);
		}
		// Erwartet wird der gelesene Stand, nicht der neue Zeitpunkt.
		$this->assertCount(1, $expected);
		$this->assertInstanceOf(\DateTime::class, $expected[0]);
		$this->assertSame('2027-01-01 10:00:00', $expected[0]->format('Y-m-d H:i:s'));
	}

	public function testMarkBookedOhneStandSchreibtOhneStandBedingung(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->expects($this->once())->method('updateIfOpen')
			->with($this->isInstanceOf(Proposal::class), $this->isNull())
			->willReturn(1);
		$this->service()->markBooked('__verein__', [5], 77, null, null);
	}

	public function testMarkBookedOhneStandWieBisher(): void {
		$a = self::proposal(5, 'vv:a', 100000);
		$a->setUpdatedAt(new \DateTime('2030-06-01 12:00:00'));
		$this->vorhanden([$a]);
		$this->proposals->expects($this->once())->method('updateIfOpen')->willReturn(1);
		$this->service()->markBooked('__verein__', [5], 77, null, null);
		$this->assertSame(Proposal::STATUS_BOOKED, $a->getStatus());
	}

	/** @return array<string, array{mixed}> */
	public static function ungueltigeStaende(): array {
		return [
			'kein Datum' => [[5 => 'gestern']],
			'Zahl' => [[5 => 1767225600]],
			'null' => [[5 => null]],
			'ohne Zeitzone' => [[5 => '2027-01-01T10:00:00']],
			'Eintrag fehlt' => [[6 => '2027-01-01T10:00:00+00:00']],
			'Eintrag zu viel' => [[5 => '2027-01-01T10:00:00+00:00', 6 => '2027-01-01T10:00:00+00:00']],
			'Liste statt Zuordnung' => [['2027-01-01T10:00:00+00:00']],
		];
	}

	#[DataProvider('ungueltigeStaende')]
	public function testMarkBookedUngueltigerStand(array $versions): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->expects($this->never())->method('updateIfOpen');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->markBooked('__verein__', [5], 77, null, $versions);
	}

	public function testMarkBookedOeffnetKeineEigeneTransaktion(): void {
		$this->vorhanden([self::proposal(5, 'vv:a', 100000)]);
		$this->proposals->method('updateIfOpen')->willReturn(1);
		$runner = $this->createMock(TransactionRunner::class);
		$runner->expects($this->never())->method('run');
		$runner->expects($this->never())->method('runWithRetry');
		$this->build($runner)->markBooked('__verein__', [5], 77, null);
	}

	public function testReopenForJournal(): void {
		$a = self::proposal(5, 'vv:a', 100000, Proposal::STATUS_BOOKED);
		$a->setJournalId(77);
		$b = self::proposal(6, 'vv:b', 24000, Proposal::STATUS_BOOKED);
		$b->setJournalId(77);
		$this->proposals->expects($this->once())->method('findByJournal')->with('__verein__', 77)->willReturn([$a, $b]);
		$this->proposals->expects($this->exactly(2))->method('update')->willReturnArgument(0);
		$this->audit->expects($this->exactly(2))->method('log')->with('Vorschlag wieder offen', 'proposal', $this->anything(), $this->anything(), $this->anything());

		$this->assertSame([5, 6], $this->service()->reopenForJournal('__verein__', 77));

		foreach ([$a, $b] as $p) {
			$this->assertSame(Proposal::STATUS_OPEN, $p->getStatus());
			$this->assertNull($p->getJournalId());
		}
	}

	public function testReopenOhneVorschlaege(): void {
		$this->proposals->method('findByJournal')->willReturn([]);
		$this->proposals->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('log');
		$this->assertSame([], $this->service()->reopenForJournal('__verein__', 77));
	}
}
