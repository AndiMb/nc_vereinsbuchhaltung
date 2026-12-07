<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\AccountStatementService;
use OCA\Vereinsbuchhaltung\Service\BudgetOverviewService;
use OCA\Vereinsbuchhaltung\Service\Export\CsvExportService;
use OCA\Vereinsbuchhaltung\Service\Export\FinanzplanRenderer;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ReportService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\AppConfigStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * CSV und Druck des Finanzplans mit Ist aus einem Dimensionswert (#381).
 */
class BudgetSourceExportTest extends TestCase {

	private const SOURCE = [
		'valueId' => 5, 'valueCode' => '', 'valueName' => 'Sommerfest',
		'dimensionId' => 2, 'dimensionName' => 'Projekte', 'dimensionSingular' => 'Projekt',
		'dimensionLabel' => 'Projekte', 'dimensionCsvLabel' => 'Projekte',
	];

	private function period(): Period {
		$period = new Period();
		$period->setId(7);
		$period->setLabel('2026');
		return $period;
	}

	/** @return array<string, mixed> */
	private function data(bool $withSource, int $income = 0, int $expense = 0): array {
		return [
			'period' => $this->period(),
			'accounts' => [],
			'nodes' => [],
			'notes' => [],
			'totals' => ['planIncome' => 0, 'actualIncome' => 0, 'planExpense' => 0, 'actualExpense' => 0, 'compareIncome' => 0, 'compareExpense' => 0],
			'conflictCount' => 0,
			'comparison' => null,
			'source' => $withSource ? self::SOURCE : null,
			'unallocated' => $withSource ? [
				'income' => $income,
				'expense' => $expense,
				'accounts' => $income + $expense === 0 ? [] : [
					['accountId' => 1, 'number' => '4000', 'name' => 'Spenden', 'type' => 'income', 'amount' => $income],
					['accountId' => 2, 'number' => '6000', 'name' => 'Material', 'type' => 'expense', 'amount' => $expense],
				],
			] : null,
		];
	}

	private function overview(array $data): BudgetOverviewService {
		$overview = $this->createMock(BudgetOverviewService::class);
		$overview->method('build')->willReturn($data);
		return $overview;
	}

	private function csv(BudgetOverviewService $overview): CsvExportService {
		return new CsvExportService(
			$this->createMock(AccountMapper::class),
			$this->createMock(JournalMapper::class),
			$this->createMock(JournalLineMapper::class),
			$this->createMock(ReportService::class),
			$this->createMock(PeriodService::class),
			$this->createMock(AccountStatementService::class),
			$overview,
			ClubCurrencyStub::of($this),
		);
	}

	private function renderer(BudgetOverviewService $overview): FinanzplanRenderer {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return new FinanzplanRenderer(
			$overview,
			AppConfigStub::create($this, []),
			$l10n,
			ClubClockStub::at('2026-06-30 10:00:00'),
			ClubCurrencyStub::of($this),
		);
	}

	/** CSV-Inhalt ohne BOM und ohne Anführungszeichen, Zeilenenden als \n. */
	private static function plain(string $content): string {
		return str_replace(['"', "\r\n"], ['', "\n"], substr($content, 3));
	}

	public function testCsvOhneQuelleUnveraendert(): void {
		$content = self::plain($this->csv($this->overview($this->data(false)))->budget('u', 7)->content);

		$this->assertStringStartsWith('Typ;', $content);
		$this->assertStringNotContainsString('Ist aus', $content);
		$this->assertStringNotContainsString('Nicht zugeordnet', $content);
	}

	public function testCsvMitQuelleKopfzeileUndNichtZugeordnet(): void {
		$csv = $this->csv($this->overview($this->data(true, 12_345, 600)))->budget('u', 7, 0, 'actual', 5);
		$lines = explode("\n", self::plain($csv->content));

		$this->assertSame('Ist aus;Projekte: Sommerfest, alle Buchungszeiträume', rtrim($lines[0]));
		$this->assertSame('', trim(str_replace(';', '', $lines[1])));
		$this->assertStringStartsWith('Typ;', $lines[2]);
		$this->assertStringContainsString('Nicht zugeordnet Einnahmen (gebucht in 2026);;;;;;;;123,45', self::plain($csv->content));
		$this->assertStringContainsString('Nicht zugeordnet Ausgaben (gebucht in 2026);;;;;;;;6,00', self::plain($csv->content));
	}

	public function testCsvQuelleMitCodeNenntCodeUndName(): void {
		$data = $this->data(true);
		$data['source']['valueCode'] = 'P-7';
		$csv = $this->csv($this->overview($data))->budget('u', 7, 0, 'actual', 5);

		$this->assertStringContainsString('Ist aus;Projekte: P-7 Sommerfest, alle Buchungszeiträume', self::plain($csv->content));
	}

	public function testCsvNichtZugeordnetListe(): void {
		$overview = $this->createMock(BudgetOverviewService::class);
		$overview->method('unallocatedLines')->willReturn([
			'period' => $this->period(),
			'source' => self::SOURCE,
			'lines' => [[
				'lineId' => 1, 'accountId' => 2, 'number' => '6000', 'name' => 'Material',
				'date' => '2026-03-05', 'entryNo' => 12, 'documentRef' => 'R-1', 'description' => 'Zelt',
				'lineAmount' => 10_000, 'rest' => 4_000,
			]],
		]);

		$csv = $this->csv($overview)->budgetUnallocated('u', 7, 5);
		$lines = explode("\n", rtrim(self::plain($csv->content)));

		$this->assertSame('Datum;Buchungsnr.;Beleg;Buchungstext;Konto-Nr.;Konto;Zeilenbetrag (EUR);davon ohne Zuordnung (EUR)', rtrim($lines[0]));
		$this->assertCount(2, $lines);
		$this->assertStringEndsWith(';6000;Material;100,00;40,00', rtrim($lines[1]));
		$this->assertStringContainsString('12;R-1;Zelt', $lines[1]);
		$this->assertSame('finanzplan_nicht-zugeordnet_2026.csv', $csv->fileName);
	}

	public function testDruckMitQuelleNenntQuelleUndAbschnitt(): void {
		$html = $this->renderer($this->overview($this->data(true, 12_345, 600)))->render('u', 7, 'plan', 0, 'actual', 5);

		$this->assertStringContainsString('Ist aus Projekte: Sommerfest, alle Buchungszeiträume', $html);
		$this->assertStringContainsString('Nicht zugeordnet (gebucht in 2026)', $html);
		$this->assertStringContainsString('4000 Spenden', $html);
		$this->assertStringNotContainsString('Alle Buchungen des Zeitraums sind', $html);
	}

	public function testDruckOhneNichtZugeordnetSatz(): void {
		$html = $this->renderer($this->overview($this->data(true)))->render('u', 7, 'plan', 0, 'actual', 5);

		$this->assertStringContainsString('Alle Buchungen des Zeitraums haben eine Zuordnung in „Projekte“.', $html);
	}

	public function testDruckReihenfolgeLegendeVorNichtZugeordnet(): void {
		$html = $this->renderer($this->overview($this->data(true, 100, 0)))->render('u', 7, 'plan', 0, 'actual', 5);

		$this->assertLessThan(strpos($html, 'Nicht zugeordnet (gebucht in'), strpos($html, 'Plan und Ist schließen alle Unterkonten ein.'));
	}

	public function testUnbenannteStandarddimensionHeisstKostenstellen(): void {
		$data = $this->data(true, 100, 0);
		$data['source']['dimensionName'] = '';
		$data['source']['dimensionLabel'] = 'Kostenstellen';
		$data['source']['dimensionCsvLabel'] = 'Kostenstellen';

		$csv = $this->csv($this->overview($data))->budget('u', 7, 0, 'actual', 5);
		$this->assertStringContainsString('Ist aus;Kostenstellen: Sommerfest, alle', self::plain($csv->content));
		$html = $this->renderer($this->overview($data))->render('u', 7, 'plan', 0, 'actual', 5);
		$this->assertStringContainsString('Ist aus Kostenstellen: Sommerfest, alle', $html);
	}

	public function testDruckOhneQuelleHatKeinenAbschnitt(): void {
		$html = $this->renderer($this->overview($this->data(false)))->render('u', 7);

		$this->assertStringNotContainsString('Nicht zugeordnet', $html);
		$this->assertStringNotContainsString('Ist aus', $html);
	}
}
