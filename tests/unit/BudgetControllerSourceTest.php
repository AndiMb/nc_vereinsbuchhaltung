<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\BudgetController;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\BudgetOverviewService;
use OCA\Vereinsbuchhaltung\Service\BudgetSnapshotService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Schnittstelle zum Ist aus einem Dimensionswert (#381): `source` und
 * `unallocated` in der Finanzplan-Antwort, dazu die Liste der Restbeträge.
 */
class BudgetControllerSourceTest extends TestCase {

	private BudgetOverviewService&MockObject $overview;

	private const SOURCE = [
		'valueId' => 7, 'valueCode' => 'K1', 'valueName' => 'Kinderchor',
		'dimensionId' => 2, 'dimensionName' => 'Projekte', 'dimensionSingular' => 'Projekt',
		'dimensionLabel' => 'Projekte', 'dimensionCsvLabel' => 'Projekte',
	];

	protected function setUp(): void {
		$this->overview = $this->createMock(BudgetOverviewService::class);
	}

	private function controller(): BudgetController {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return new BudgetController(
			$this->createMock(IRequest::class),
			$this->createMock(BudgetMapper::class),
			$this->overview,
			$this->createMock(BudgetSnapshotService::class),
			$this->createMock(PeriodService::class),
			$l10n,
		);
	}

	private function period(): Period {
		$p = new Period();
		$p->setId(3);
		$p->setLabel('2026');
		$p->setStartDate('2026-01-01');
		$p->setEndDate('2026-12-31');
		return $p;
	}

	/** @return array<string, mixed> */
	private function data(?array $source, ?array $unallocated): array {
		return [
			'period' => $this->period(),
			'accounts' => [],
			'nodes' => [],
			'notes' => [],
			'totals' => ['planIncome' => 0, 'actualIncome' => 0, 'planExpense' => 0, 'actualExpense' => 0, 'compareIncome' => 0, 'compareExpense' => 0],
			'conflictCount' => 0,
			'comparison' => null,
			'source' => $source,
			'unallocated' => $unallocated,
		];
	}

	public function testIndexOhneSourceHatNullFelder(): void {
		$this->overview->expects($this->once())->method('build')
			->with('__verein__', null, null, 'actual', null)
			->willReturn($this->data(null, null));
		$data = $this->controller()->index()->getData();
		$this->assertArrayHasKey('source', $data);
		$this->assertNull($data['source']);
		$this->assertArrayHasKey('unallocated', $data);
		$this->assertNull($data['unallocated']);
		$this->assertNull($data['comparison']);
	}

	public function testIndexMitSourceRechnetInEuro(): void {
		$this->overview->method('build')->willReturn($this->data(self::SOURCE, [
			'income' => 1234, 'expense' => 500,
			'accounts' => [['accountId' => 5, 'number' => '4000', 'name' => 'Spenden', 'type' => 'income', 'amount' => 1234]],
		]));
		$data = $this->controller()->index(3, null, 'actual', 7)->getData();
		$this->assertSame(self::SOURCE, $data['source']);
		$this->assertSame(12.34, $data['unallocated']['income']);
		$this->assertEquals(5, $data['unallocated']['expense']);
		$this->assertSame(12.34, $data['unallocated']['accounts'][0]['amount']);
		$this->assertSame('4000', $data['unallocated']['accounts'][0]['number']);
	}

	public function testIndexUnbekannterWert404(): void {
		$this->overview->method('build')->willThrowException(new DoesNotExistException(''));
		$response = $this->controller()->index(3, null, 'actual', 99);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Wert nicht gefunden', $response->getData()['message']);
	}

	public function testUnallocatedListe(): void {
		$this->overview->expects($this->once())->method('unallocatedLines')
			->with('__verein__', 3, 7)
			->willReturn([
				'period' => $this->period(),
				'source' => self::SOURCE,
				'lines' => [[
					'lineId' => 11, 'accountId' => 5, 'number' => '4000', 'name' => 'Spenden',
					'date' => '2026-03-01', 'entryNo' => 12, 'documentRef' => 'B-1', 'description' => 'Spende',
					'lineAmount' => 5000, 'rest' => 1234,
				]],
			]);
		$data = $this->controller()->unallocated(3, 7)->getData();
		$this->assertSame('2026', $data['periodLabel']);
		$this->assertSame(self::SOURCE, $data['source']);
		$this->assertSame([[
			'lineId' => 11, 'date' => '2026-03-01', 'entryNo' => 12, 'documentRef' => 'B-1', 'description' => 'Spende',
			'accountId' => 5, 'number' => '4000', 'name' => 'Spenden', 'lineAmount' => 50, 'rest' => 12.34,
		]], $data['lines']);
	}

	public function testUnallocatedOhneSource404(): void {
		$this->overview->expects($this->never())->method('unallocatedLines');
		$response = $this->controller()->unallocated(3, 0);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Wert nicht gefunden', $response->getData()['message']);
	}

	public function testUnallocatedUnbekannterWert404(): void {
		$this->overview->method('unallocatedLines')->willThrowException(new DoesNotExistException(''));
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->unallocated(3, 99)->getStatus());
	}
}
