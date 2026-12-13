<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AccountEvaluationLock;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ChartTemplates;
use OCA\Vereinsbuchhaltung\Service\CostCenterService;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;
use OCA\Vereinsbuchhaltung\Service\SepaDebtorAccountService;
use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Anlegen des Kontenrahmens aus einer Vorlage (Issue #4): genau die Konten der
 * Vorlage, nur in einem leeren Bestand, eine unbekannte Vorlage legt nichts an.
 */
class AccountSeedTemplateTest extends TestCase {
	private const BOOK = Application::BOOK;

	private AccountMapper&MockObject $mapper;
	private AuditService&MockObject $audit;
	/** @var list<Account> */
	private array $inserted = [];
	/** Das wievielte insert() scheitert (0 = keins). */
	private int $failAt = 0;
	private ?\Throwable $failure = null;

	protected function setUp(): void {
		$this->mapper = $this->createMock(AccountMapper::class);
		$this->audit = $this->createMock(AuditService::class);
		$this->inserted = [];
		$this->mapper->method('findByNumber')->willReturn(null);
		$this->mapper->method('insert')->willReturnCallback(function (Account $account): Account {
			if ($this->failAt > 0 && count($this->inserted) + 1 === $this->failAt && $this->failure !== null) {
				throw $this->failure;
			}
			$account->setId(count($this->inserted) + 1);
			$this->inserted[] = $account;
			return $account;
		});
		$this->mapper->method('findAll')->willReturnCallback(fn (): array => $this->inserted);
	}

	private function service(?TransactionRunner $runner = null): AccountService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []) => vsprintf($text, (array)$params));
		if ($runner === null) {
			$runner = $this->createMock(TransactionRunner::class);
			$runner->method('run')->willReturnCallback(static fn (callable $work) => $work());
		}

		return new AccountService(
			$this->mapper,
			$this->createMock(JournalLineMapper::class),
			$this->createMock(RuleMapper::class),
			$this->createMock(BudgetMapper::class),
			$runner,
			$this->createMock(RowNormalizer::class),
			$this->createMock(CostCenterService::class),
			$this->createMock(AccountEvaluationLock::class),
			$this->audit,
			$this->createMock(IbanValidator::class),
			$this->createMock(SepaDebtorAccountService::class),
			$this->createMock(SepaImportSettingsService::class),
			$l10n,
		);
	}

	/** @return array<string, array{string}> */
	public static function templates(): array {
		return ['standard' => ['standard'], 'choir' => ['choir'], 'orchestra' => ['orchestra'], 'sports' => ['sports']];
	}

	/** @return list<array<string, mixed>> */
	private static function shape(array $accounts): array {
		return array_map(static fn (Account $a): array => [
			'number' => $a->getNumber(),
			'name' => $a->getName(),
			'type' => $a->getType(),
			'category' => $a->getCategory(),
			'isBank' => $a->getIsBank(),
			'sphere' => $a->getSphere(),
		], $accounts);
	}

	/** @return list<array<string, mixed>> */
	private static function expected(string $key): array {
		return array_map(static fn (array $a): array => [
			'number' => $a['number'],
			'name' => $a['name'],
			'type' => $a['type'],
			'category' => $a['category'],
			'isBank' => $a['isBank'] ?? false,
			'sphere' => $a['sphere'] ?? null,
		], ChartTemplates::accounts($key));
	}

	/** @dataProvider templates */
	public function testLegtGenauDieKontenDerVorlageAn(string $key): void {
		$this->mapper->method('countForUser')->willReturn(0);

		$result = $this->service()->seedDefaults(self::BOOK, $key);

		$this->assertSame(self::expected($key), self::shape($this->inserted));
		$this->assertSame($this->inserted, $result);
		foreach ($this->inserted as $account) {
			$this->assertSame(self::BOOK, $account->getUserId());
			$this->assertTrue($account->getActive());
		}
	}

	public function testOhneVorlageGiltDerStandard(): void {
		$this->mapper->method('countForUser')->willReturn(0);
		$this->audit->expects($this->once())->method('log')
			->with('Standard-Kontenrahmen angelegt', 'account', null, ['konten' => 14]);

		$this->service()->seedDefaults(self::BOOK);

		$this->assertSame(self::expected('standard'), self::shape($this->inserted));
	}

	public function testVorlageStehtImProtokoll(): void {
		$this->mapper->method('countForUser')->willReturn(0);
		$this->audit->expects($this->once())->method('log')
			->with('Kontenrahmen aus Vorlage angelegt', 'account', null, ['konten' => 31, 'vorlage' => 'sports']);

		$this->service()->seedDefaults(self::BOOK, 'sports');
	}

	public function testUnbekannteVorlageLegtNichtsAn(): void {
		$this->mapper->method('countForUser')->willReturn(0);
		$this->mapper->expects($this->never())->method('insert');
		$this->audit->expects($this->never())->method('log');

		try {
			$this->service()->seedDefaults(self::BOOK, 'verein');
			$this->fail('unbekannte Vorlage angenommen');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Unbekannte Kontenrahmen-Vorlage: verein', $e->getMessage());
		}
		$this->assertSame([], $this->inserted);
	}

	/** Bestehende Installationen bleiben unberührt: eine Vorlage gibt es nur bei der allerersten Einrichtung. */
	public function testMitVorhandenenKontenKommtNichtsHinzu(): void {
		$this->mapper->method('countForUser')->willReturn(3);
		$this->mapper->expects($this->never())->method('insert');
		$this->audit->expects($this->never())->method('log');

		$this->assertSame([], $this->service()->seedDefaults(self::BOOK, 'choir'));
	}

	/**
	 * Alles oder nichts: scheitert ein späteres Konto, rollt die eine äußere
	 * Transaktion auch die schon angelegten zurück. create() läuft verschachtelt
	 * im selben TransactionRunner und öffnet keine eigene Transaktion.
	 */
	public function testScheitertEinSpaeteresKontoBleibtNichtsStehen(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');
		$this->mapper->method('countForUser')->willReturn(0);
		$failure = $this->createMock(DbException::class);
		$failure->method('getReason')->willReturn(DbException::REASON_CONNECTION_LOST);
		$this->failure = $failure;
		$this->failAt = 20;
		$this->audit->expects($this->never())->method('log');

		$this->expectException(DbException::class);
		$this->service(new TransactionRunner($db))->seedDefaults(self::BOOK, 'sports');
	}

	public function testErfolgreichesAnlegenIstEineTransaktionSamtProtokoll(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');
		$this->mapper->method('countForUser')->willReturn(0);
		$runner = new TransactionRunner($db);
		$this->audit->expects($this->once())->method('log')
			->willReturnCallback(function () use ($runner): void {
				$this->assertTrue($runner->isActive(), 'Protokolleintrag innerhalb der Transaktion');
			});

		$this->assertCount(31, $this->service($runner)->seedDefaults(self::BOOK, 'sports'));
	}
}
