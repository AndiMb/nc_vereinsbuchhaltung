<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\BudgetOverviewService;
use OCA\Vereinsbuchhaltung\Service\BudgetSourceResolver;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Finanzplan: Ist aus einem Dimensionswert im Soll-Ist-Vergleich (#381).
 */
class BudgetOverviewServiceSourceTest extends TestCase {

	private const USER = 'anna';
	private const ERTRAG = 4000;
	private const WERT = 7;
	private const DIM_BUDGETJAHR = 3;
	private const DIM_STANDARD = 1;

	private AccountMapper&MockObject $accountMapper;
	private BudgetMapper&MockObject $budgetMapper;
	private JournalLineMapper&MockObject $lineMapper;
	private PeriodService&MockObject $periods;
	private LineAllocationMapper&MockObject $allocations;
	private BookingCostCenterMapper&MockObject $values;
	private DimensionService&MockObject $dimensions;

	protected function setUp(): void {
		$income = new Account();
		$income->setId(self::ERTRAG);
		$income->setNumber('4000');
		$income->setName('Beiträge');
		$income->setType('income');
		$income->setIsBank(false);

		$period = new Period();
		$period->setId(5);
		$period->setLabel('2026');
		$period->setStartDate('2026-01-01');
		$period->setEndDate('2026-12-31');

		$this->accountMapper = $this->createMock(AccountMapper::class);
		$this->accountMapper->method('findAll')->willReturn([$income]);
		$this->budgetMapper = $this->createMock(BudgetMapper::class);
		$this->budgetMapper->method('findByPeriod')->willReturn([self::ERTRAG => ['amount' => 5000000, 'note' => 'Plan']]);
		$this->lineMapper = $this->createMock(JournalLineMapper::class);
		$this->periods = $this->createMock(PeriodService::class);
		$this->periods->method('selectedOrCurrent')->willReturn($period);
		$this->periods->method('previous')->willReturn(null);
		$this->allocations = $this->createMock(LineAllocationMapper::class);
		$this->values = $this->createMock(BookingCostCenterMapper::class);
		$this->dimensions = $this->createMock(DimensionService::class);
	}

	private function service(): BudgetOverviewService {
		return new BudgetOverviewService(
			$this->accountMapper,
			$this->budgetMapper,
			$this->lineMapper,
			$this->periods,
			new BudgetSourceResolver($this->allocations, $this->values, $this->dimensions),
		);
	}

	private function value(int $id, string $code, string $name, bool $active = true): BookingCostCenter {
		$value = new BookingCostCenter();
		$value->setId($id);
		$value->setCode($code);
		$value->setName($name);
		$value->setActive($active);
		return $value;
	}

	private function dimension(int $id, string $name, string $singular, bool $default = false): Dimension {
		$dimension = new Dimension();
		$dimension->setId($id);
		$dimension->setName($name);
		$dimension->setSingular($singular);
		$dimension->setIsDefault($default);
		return $dimension;
	}

	/**
	 * Wert 7 "2028" und der inaktive Wert 8 "2027" liegen im Budgetjahr, Wert 9 in der Standarddimension.
	 *
	 * @param array<int, int> $ofValue
	 */
	private function wireDimension(array $ofValue = [self::WERT => self::DIM_BUDGETJAHR, 8 => self::DIM_BUDGETJAHR, 9 => self::DIM_STANDARD]): void {
		$budgetjahr = $this->dimension(self::DIM_BUDGETJAHR, 'Budgetjahre', 'Budgetjahr');
		$standard = $this->dimension(self::DIM_STANDARD, '', '', true);
		$this->values->method('find')->willReturnCallback(fn (int $id): BookingCostCenter => match ($id) {
			self::WERT => $this->value(7, '2028', 'Budget 2028'),
			default => throw new DoesNotExistException('nope'),
		});
		$this->values->method('findAll')->willReturn([
			$this->value(7, '2028', 'Budget 2028'),
			$this->value(8, '2027', 'Budget 2027', false),
			$this->value(9, 'JUG', 'Jugend'),
		]);
		$this->dimensions->method('label')->willReturnCallback(static fn (Dimension $d): string => $d->getName() ?: 'Kostenstellen');
		$this->dimensions->method('csvLabel')->willReturnCallback(static fn (Dimension $d): string => $d->getName() ?: 'Kostenstellen');
		$this->dimensions->method('valueDimensions')->willReturn($ofValue);
		$this->dimensions->method('ensureDefault')->willReturn($standard);
		$this->dimensions->method('resolve')->willReturnCallback(
			fn (string $userId, ?int $id): Dimension => $id === self::DIM_BUDGETJAHR ? $budgetjahr : $standard,
		);
	}

	/**
	 * @param array<string, mixed> $result
	 * @return array<string, mixed>
	 */
	private function node(array $result, int $accountId): array {
		foreach ($result['nodes'] as $node) {
			if ($node['id'] === $accountId) {
				return $node;
			}
		}
		$this->fail('Knoten ' . $accountId . ' fehlt');
	}

	public function testOhneQuelleUnveraendert(): void {
		$this->lineMapper->expects($this->once())->method('sumResultByAccount')
			->willReturn([self::ERTRAG => ['debit' => 0, 'credit' => 1200000]]);
		$this->allocations->expects($this->never())->method('sumByAccountForValue');
		$this->allocations->expects($this->never())->method('linesWithDimensionShare');

		$result = $this->service()->build(self::USER, 5, 0);

		$this->assertNull($result['source']);
		$this->assertNull($result['unallocated']);
		$this->assertSame(1200000, $this->node($result, self::ERTRAG)['own']['actual']);
	}

	public function testQuelleNimmtIstAusZuordnungen(): void {
		$this->wireDimension();
		$this->lineMapper->expects($this->never())->method('sumResultByAccount');
		$this->allocations->method('sumByAccountForValue')->with(self::USER, self::WERT)
			->willReturn([self::ERTRAG => ['debit' => 0, 'credit' => 4800000]]);
		$this->allocations->method('linesWithDimensionShare')->willReturn([]);

		$result = $this->service()->build(self::USER, 5, 0, 'actual', self::WERT);

		$this->assertSame(4800000, $this->node($result, self::ERTRAG)['own']['actual']);
		$this->assertSame(5000000, $this->node($result, self::ERTRAG)['own']['plan']);
		$this->assertSame(4800000, $result['totals']['actualIncome']);
		$this->assertSame(['income' => 0, 'expense' => 0], array_intersect_key($result['unallocated'], ['income' => 0, 'expense' => 0]));
		$this->assertArrayNotHasKey('lines', $result['unallocated']);
	}

	public function testQuelleSchaltetVergleichAb(): void {
		$this->wireDimension();
		$this->allocations->method('sumByAccountForValue')->willReturn([]);
		$this->allocations->method('linesWithDimensionShare')->willReturn([]);

		$result = $this->service()->build(self::USER, 5, null, 'actual', self::WERT);

		$this->assertNull($result['comparison']);
		$this->assertArrayNotHasKey('compare', $this->node($result, self::ERTRAG)['own']);
		$this->assertSame(0, $result['totals']['compareIncome']);
		$this->assertSame(0, $result['totals']['compareExpense']);
	}

	public function testQuelleLiefertKopfangaben(): void {
		$this->wireDimension();
		$this->allocations->method('sumByAccountForValue')->willReturn([]);
		$this->allocations->method('linesWithDimensionShare')->willReturn([]);

		$result = $this->service()->build(self::USER, 5, 0, 'actual', self::WERT);

		$this->assertSame([
			'valueId' => 7,
			'valueCode' => '2028',
			'valueName' => 'Budget 2028',
			'dimensionId' => self::DIM_BUDGETJAHR,
			'dimensionName' => 'Budgetjahre',
			'dimensionSingular' => 'Budgetjahr',
			'dimensionLabel' => 'Budgetjahre',
			'dimensionCsvLabel' => 'Budgetjahre',
		], $result['source']);
	}

	public function testNichtZugeordnetNutztWerteDerDimension(): void {
		$this->wireDimension();
		$this->allocations->method('sumByAccountForValue')->willReturn([]);
		$this->allocations->expects($this->once())->method('linesWithDimensionShare')
			->with(self::USER, '2026-01-01', '2026-12-31', $this->callback(function (array $ids): bool {
				sort($ids);
				return $ids === [7, 8];
			}))
			->willReturn([[
				'lineId' => 1, 'accountId' => self::ERTRAG, 'date' => '2026-03-01', 'entryNo' => 1,
				'documentRef' => null, 'description' => 'Beitrag', 'debit' => 0, 'credit' => 10000, 'allocated' => 6000,
			]]);

		$result = $this->service()->build(self::USER, 5, 0, 'actual', self::WERT);

		$this->assertSame(4000, $result['unallocated']['income']);
		$this->assertCount(1, $result['unallocated']['accounts']);
		$this->assertArrayNotHasKey('lines', $result['unallocated']);
	}

	public function testUnallocatedLinesLiefertZeilen(): void {
		$this->wireDimension();
		$this->allocations->method('linesWithDimensionShare')->willReturn([[
			'lineId' => 1, 'accountId' => self::ERTRAG, 'date' => '2026-03-01', 'entryNo' => 1,
			'documentRef' => null, 'description' => 'Beitrag', 'debit' => 0, 'credit' => 10000, 'allocated' => 0,
		]]);

		$result = $this->service()->unallocatedLines(self::USER, 5, self::WERT);

		$this->assertSame('2026', $result['period']->getLabel());
		$this->assertSame(7, $result['source']['valueId']);
		$this->assertCount(1, $result['lines']);
		$this->assertSame(10000, $result['lines'][0]['rest']);
	}

	public function testWertOhneDimensionGehoertZurStandarddimension(): void {
		// Kein Eintrag für Wert 7: er zählt zur Standarddimension (Wert 9 dort ebenfalls).
		$this->wireDimension([9 => self::DIM_STANDARD]);
		$this->allocations->method('sumByAccountForValue')->willReturn([]);
		$this->allocations->expects($this->once())->method('linesWithDimensionShare')
			->with(self::USER, '2026-01-01', '2026-12-31', $this->callback(function (array $ids): bool {
				sort($ids);
				return $ids === [7, 8, 9];
			}))
			->willReturn([]);

		$result = $this->service()->build(self::USER, 5, 0, 'actual', self::WERT);

		$this->assertSame(self::DIM_STANDARD, $result['source']['dimensionId']);
	}

	public function testUnbekannterWertWirft(): void {
		$this->wireDimension();

		$this->expectException(DoesNotExistException::class);
		$this->service()->build(self::USER, 5, 0, 'actual', 99);
	}
}
