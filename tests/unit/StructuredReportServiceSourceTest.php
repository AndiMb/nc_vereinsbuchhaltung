<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\BudgetSourceResolver;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\Report\BuiltinReportTemplates;
use OCA\Vereinsbuchhaltung\Service\Report\CostCenterResolver;
use OCA\Vereinsbuchhaltung\Service\Report\StructuredReportService;
use OCA\Vereinsbuchhaltung\Service\ReportService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Der Gliederungsbericht mit der Quelle „Ist aus Dimensionswert“ (#381).
 */
class StructuredReportServiceSourceTest extends TestCase {

	private const USER = 'u1';

	private JournalLineMapper&MockObject $lineMapper;
	private BudgetSourceResolver&MockObject $resolver;
	private StructuredReportService $service;
	private IL10N $l10n;

	protected function setUp(): void {
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$period = new Period();
		$period->setId(7);
		$period->setLabel('2028');
		$period->setStartDate('2028-01-01');
		$period->setEndDate('2028-12-31');

		$account = new Account();
		$account->setId(11);
		$account->setNumber('4000');
		$account->setName('Konto 4000');
		$account->setType('expense');
		$account->setActive(true);
		$account->setSphere('zweckbetrieb');

		$accountMapper = $this->createMock(AccountMapper::class);
		$accountMapper->method('findAll')->willReturn([$account]);
		$budgetMapper = $this->createMock(BudgetMapper::class);
		$budgetMapper->method('findByPeriod')->willReturn([11 => ['amount' => 48_000, 'note' => '']]);
		$this->lineMapper = $this->createMock(JournalLineMapper::class);
		$periods = $this->createMock(PeriodService::class);
		$periods->method('selectedOrCurrent')->willReturn($period);
		$periods->method('previous')->willReturn(null);
		$reports = $this->createMock(ReportService::class);
		$reports->method('costCenterResolver')->willReturn(new CostCenterResolver('group', [], [], $this->l10n));

		$this->resolver = $this->createMock(BudgetSourceResolver::class);
		$this->resolver->method('resolve')->willReturn([
			'source' => [
				'valueId' => 7,
				'valueCode' => '2028',
				'valueName' => 'Budget 2028',
				'dimensionId' => 3,
				'dimensionName' => 'Budgets',
				'dimensionSingular' => 'Budget',
				'dimensionLabel' => 'Budgets',
				'dimensionCsvLabel' => 'Budgets',
			],
			'valueIds' => [7, 8],
		]);
		$this->resolver->method('actualCents')->willReturn([11 => 45_000]);
		$this->resolver->method('unallocated')->willReturn([
			'income' => 51_600,
			'expense' => 0,
			'accounts' => [['accountId' => 11, 'number' => '4000', 'name' => 'Konto 4000', 'type' => 'expense', 'amount' => 600]],
			'lines' => [['lineId' => 1]],
		]);

		$this->service = new StructuredReportService($accountMapper, $budgetMapper, $this->lineMapper, $periods, $reports, $this->l10n, $this->resolver);
	}

	/** @param list<array{source:string, periodOffset:int}> $columns */
	private function template(array $columns): array {
		$tpl = (new BuiltinReportTemplates($this->l10n))->find(BuiltinReportTemplates::GRANTOR);
		$this->assertNotNull($tpl);
		$def = $tpl['definition'];
		$def['columns'] = $columns;
		return ['id' => 'tpl', 'name' => $tpl['name'], 'definition' => $def];
	}

	public function testQuelleErsetztIstUndDifferenzPlanBleibt(): void {
		$this->lineMapper->expects($this->never())->method('sumResultByAccount');
		$tpl = $this->template([
			['source' => 'plan', 'periodOffset' => 0],
			['source' => 'actual', 'periodOffset' => 0],
			['source' => 'diff', 'periodOffset' => 0],
			['source' => 'actual', 'periodOffset' => -1],
		]);

		$r = $this->service->build(self::USER, $tpl, null, null, '2028-06-30', 7);

		$this->assertSame(['plan', 'actual', 'diff'], array_column($r['columns'], 'source'));
		$this->assertSame(1, $r['hiddenColumns']);
		$this->assertSame('Ist aus 2028 Budget 2028', $r['columns'][1]['label']);
		$this->assertSame('Plan 2028', $r['columns'][0]['label']);
		$this->assertSame(7, $r['source']['valueId']);
		$rows = array_values(array_filter($r['rows'], static fn (array $row): bool => $row['kind'] === 'account' && $row['accountId'] === 11));
		$this->assertNotEmpty($rows);
		$this->assertSame([48_000, 45_000, -3_000], $rows[0]['values']);
	}

	public function testIstAusWertWirdNurEinmalGeladen(): void {
		$this->resolver->expects($this->once())->method('actualCents');
		$tpl = $this->template([
			['source' => 'actual', 'periodOffset' => 0],
			['source' => 'diff', 'periodOffset' => 0],
		]);

		$this->service->build(self::USER, $tpl, null, null, null, 7);
	}

	public function testVorlageNurMitVorjahresspaltenLiefertLeereSpalten(): void {
		$tpl = $this->template([['source' => 'actual', 'periodOffset' => -1]]);

		$r = $this->service->build(self::USER, $tpl, null, null, null, 7);

		$this->assertSame([], $r['columns']);
		$this->assertSame(1, $r['hiddenColumns']);
		$this->assertNotEmpty($r['rows']);
	}

	public function testOhneQuelleUnveraendert(): void {
		$this->resolver->expects($this->never())->method($this->anything());
		$this->lineMapper->method('sumResultByAccount')->willReturn([]);
		$tpl = $this->template([['source' => 'actual', 'periodOffset' => 0]]);

		$r = $this->service->build(self::USER, $tpl, null);

		$this->assertNull($r['source']);
		$this->assertNull($r['unallocated']);
		$this->assertSame(0, $r['hiddenColumns']);
	}

	public function testNichtZugeordnetOhneZeilen(): void {
		$tpl = $this->template([['source' => 'actual', 'periodOffset' => 0]]);

		$r = $this->service->build(self::USER, $tpl, null, null, null, 7);

		$this->assertArrayNotHasKey('lines', $r['unallocated']);
		$this->assertSame(51_600, $r['unallocated']['income']);
		$this->assertCount(1, $r['unallocated']['accounts']);
	}

	public function testQuelleOhneResolverWirftLogicException(): void {
		$service = new StructuredReportService(
			$this->createMock(AccountMapper::class),
			$this->createMock(BudgetMapper::class),
			$this->lineMapper,
			$this->createMock(PeriodService::class),
			$this->createMock(ReportService::class),
			$this->l10n,
		);
		$this->expectException(\LogicException::class);

		$service->build(self::USER, $this->template([]), null, null, null, 7);
	}
}
