<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AccountEvaluationLock;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterService;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;
use OCA\Vereinsbuchhaltung\Service\SepaDebtorAccountService;
use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pflicht je Dimension am Konto (#354): requiredDimensionIds ersetzt die Menge,
 * costCenterRequired berührt nur die Standarddimension und spiegelt sie.
 */
class AccountRequiredDimensionsTest extends TestCase {
	private const BOOK = Application::BOOK;
	private const STANDARD = 1;
	private const TRAEGER = 2;

	private AccountRequiredDimensionMapper&MockObject $required;
	private AccountMapper&MockObject $mapper;
	private AuditService&MockObject $audit;
	private bool $inTransaction = false;
	/** @var list<string> Schreibzugriffe ausserhalb der Transaktion */
	private array $outsideWrites = [];

	private function account(string $type = 'expense'): Account {
		$account = new Account();
		$account->setId(7);
		$account->setUserId(self::BOOK);
		$account->setNumber('5300');
		$account->setName('Ausrüstung');
		$account->setType($type);
		$account->setIsBank(false);
		$account->setActive(true);
		return $account;
	}

	private function recordWrite(string $what): void {
		if (!$this->inTransaction) {
			$this->outsideWrites[] = $what;
		}
	}

	private function dimension(int $id, bool $default): Dimension {
		$d = new Dimension();
		$d->setId($id);
		$d->setIsDefault($default);
		return $d;
	}

	/** @param array<int, list<int>> $stored Konto => Dimensionen */
	private function service(Account $account, array $stored = []): AccountService {
		$this->mapper = $this->createMock(AccountMapper::class);
		$this->mapper->method('find')->willReturn($account);
		$this->mapper->method('findAll')->willReturn([$account]);
		$this->mapper->method('update')->willReturnCallback(function (Account $a): Account {
			$this->recordWrite('update');
			return $a;
		});
		$this->mapper->method('insert')->willReturnCallback(function (Account $a): Account {
			$this->recordWrite('insert');
			$a->setId(7);
			return $a;
		});
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []) => vsprintf($text, (array)$params));
		$this->required = $this->createMock(AccountRequiredDimensionMapper::class);
		$this->required->method('findByAccounts')->willReturn($stored);
		$this->required->method('replace')->willReturnCallback(function (): void {
			$this->recordWrite('replace');
		});
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('all')->willReturn([$this->dimension(self::STANDARD, true), $this->dimension(self::TRAEGER, false)]);
		$dimensions->method('ensureDefault')->willReturn($this->dimension(self::STANDARD, true));

		$this->audit = $this->createMock(AuditService::class);
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(function (callable $work) {
			$this->inTransaction = true;
			try {
				return $work();
			} finally {
				$this->inTransaction = false;
			}
		});

		return new AccountService(
			$this->mapper,
			$this->createMock(JournalLineMapper::class),
			$this->createMock(RuleMapper::class),
			$this->createMock(BudgetMapper::class),
			$transaction,
			$this->createMock(RowNormalizer::class),
			$this->createMock(CostCenterService::class),
			$this->createMock(AccountEvaluationLock::class),
			$this->audit,
			$this->createMock(IbanValidator::class),
			$this->createMock(SepaDebtorAccountService::class),
			$this->createMock(SepaImportSettingsService::class),
			$l10n,
			$this->required,
			$dimensions,
		);
	}

	public function testRequiredDimensionIdsErsetztMenge(): void {
		$account = $this->account();
		$service = $this->service($account, [7 => [self::STANDARD]]);
		$this->required->expects($this->once())->method('replace')->with(self::BOOK, 7, [self::TRAEGER]);

		$saved = $service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER]]);

		$this->assertSame([self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertFalse($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testRequiredDimensionIdsMitStandardSpiegeltFlag(): void {
		$service = $this->service($this->account());

		$saved = $service->update(7, self::BOOK, ['requiredDimensionIds' => [self::STANDARD, self::TRAEGER]]);

		$this->assertSame([self::STANDARD, self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertTrue($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testCostCenterRequiredAendertNurStandard(): void {
		$account = $this->account();
		$account->setCostCenterRequired(true);
		$service = $this->service($account, [7 => [self::STANDARD, self::TRAEGER]]);
		$this->required->expects($this->once())->method('replace')->with(self::BOOK, 7, [self::TRAEGER]);

		$saved = $service->update(7, self::BOOK, ['costCenterRequired' => false]);

		$this->assertSame([self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertFalse($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testCostCenterRequiredFuegtStandardHinzu(): void {
		$service = $this->service($this->account(), [7 => [self::TRAEGER]]);

		$saved = $service->update(7, self::BOOK, ['costCenterRequired' => true]);

		$this->assertSame([self::STANDARD, self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertTrue($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testRequiredDimensionIdsGewinntGegenCostCenterRequired(): void {
		$service = $this->service($this->account());

		$saved = $service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER], 'costCenterRequired' => true]);

		$this->assertSame([self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertFalse($saved->jsonSerialize()['costCenterRequired']);
	}

	/** Das Konto-Formular sendet alle Felder mit: ein unverändertes Speichern ist ein No-op. */
	public function testErneutesSpeichernMitFlagSchreibtNichts(): void {
		$account = $this->account();
		$account->setCostCenterRequired(true);
		$service = $this->service($account, [7 => [self::STANDARD, self::TRAEGER]]);
		$this->required->expects($this->never())->method('replace');
		$this->audit->expects($this->never())->method('log');

		$saved = $service->update(7, self::BOOK, ['costCenterRequired' => true]);

		$this->assertSame([self::STANDARD, self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
	}

	public function testAndereReihenfolgeDerListeSchreibtNichts(): void {
		$account = $this->account();
		$account->setCostCenterRequired(true);
		$service = $this->service($account, [7 => [self::STANDARD, self::TRAEGER]]);
		$this->required->expects($this->never())->method('replace');
		$this->audit->expects($this->never())->method('log');

		$service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER, self::STANDARD, self::TRAEGER]]);
	}

	public function testGespeicherteMengeWirdSortiertAusgegeben(): void {
		$service = $this->service($this->account(), [7 => [self::TRAEGER, self::STANDARD]]);

		$this->assertSame([self::STANDARD, self::TRAEGER], $service->find(7, self::BOOK)->jsonSerialize()['requiredDimensionIds']);
	}

	public function testOhneAngabeBleibtDieMengeUnveraendert(): void {
		$service = $this->service($this->account(), [7 => [self::TRAEGER]]);
		$this->required->expects($this->never())->method('replace');

		$saved = $service->update(7, self::BOOK, ['name' => 'Neu']);

		$this->assertSame([self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
	}

	public function testUnbekannteDimension400(): void {
		$service = $this->service($this->account());
		$this->required->expects($this->never())->method('replace');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Dimension nicht gefunden');
		$service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER, 99]]);
	}

	public function testTypwechselLeertMenge(): void {
		$account = $this->account();
		$account->setCostCenterRequired(true);
		$service = $this->service($account, [7 => [self::STANDARD, self::TRAEGER]]);
		$this->required->expects($this->once())->method('replace')->with(self::BOOK, 7, []);

		$saved = $service->update(7, self::BOOK, ['type' => 'asset']);

		$this->assertSame([], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertFalse($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testKontoOhneKostenstelleKannKeineMengeTragen(): void {
		$service = $this->service($this->account('asset'));

		$saved = $service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER]]);

		$this->assertSame([], $saved->jsonSerialize()['requiredDimensionIds']);
	}

	public function testFindAllHaengtMengeAn(): void {
		$service = $this->service($this->account(), [7 => [self::TRAEGER]]);
		$this->required->expects($this->once())->method('findByAccounts')->with(self::BOOK, null)->willReturn([7 => [self::TRAEGER]]);

		$all = $service->findAll(self::BOOK);

		$this->assertSame([self::TRAEGER], $all[0]->jsonSerialize()['requiredDimensionIds']);
	}

	public function testFindHaengtMengeAn(): void {
		$service = $this->service($this->account(), [7 => [self::TRAEGER]]);

		$this->assertSame([self::TRAEGER], $service->find(7, self::BOOK)->jsonSerialize()['requiredDimensionIds']);
	}

	public function testCreateMitMengeGewinntGegenFlag(): void {
		$service = $this->service($this->account());
		$this->required->expects($this->once())->method('replace')->with(self::BOOK, 7, [self::TRAEGER]);

		$saved = $service->create(self::BOOK, '5300', 'Ausrüstung', 'expense', null, false, costCenterRequired: true, requiredDimensionIds: [self::TRAEGER]);

		$this->assertSame([self::TRAEGER], $saved->jsonSerialize()['requiredDimensionIds']);
		$this->assertFalse($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testCreateMitFlagSetztStandarddimension(): void {
		$service = $this->service($this->account());
		$this->required->expects($this->once())->method('replace')->with(self::BOOK, 7, [self::STANDARD]);

		$saved = $service->create(self::BOOK, '5300', 'Ausrüstung', 'expense', null, false, costCenterRequired: true);

		$this->assertTrue($saved->jsonSerialize()['costCenterRequired']);
	}

	public function testCreateSchreibtKontoUndPflichtmengeInEinerTransaktion(): void {
		$service = $this->service($this->account());

		$service->create(self::BOOK, '5300', 'Ausrüstung', 'expense', null, false, requiredDimensionIds: [self::TRAEGER]);

		$this->assertSame([], $this->outsideWrites);
	}

	public function testUpdateSchreibtKontoUndPflichtmengeInEinerTransaktion(): void {
		$service = $this->service($this->account(), [7 => [self::STANDARD]]);

		$service->update(7, self::BOOK, ['requiredDimensionIds' => [self::TRAEGER]]);

		$this->assertSame([], $this->outsideWrites);
	}

	public function testCreateOhnePflichtSchreibtNichts(): void {
		$service = $this->service($this->account());
		$this->required->expects($this->never())->method('replace');

		$saved = $service->create(self::BOOK, '5300', 'Ausrüstung', 'expense', null, false);

		$this->assertSame([], $saved->jsonSerialize()['requiredDimensionIds']);
	}

	public function testDeleteRaeumtMengeAb(): void {
		$service = $this->service($this->account());
		$this->required->expects($this->once())->method('deleteByAccount')->with(self::BOOK, 7);

		$service->delete(7, self::BOOK);
	}
}
