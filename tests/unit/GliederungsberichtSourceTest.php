<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\ExportController;
use OCA\Vereinsbuchhaltung\Controller\ReportTemplateController;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\AccountStatementService;
use OCA\Vereinsbuchhaltung\Service\BudgetOverviewService;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\Export\AccountStatementRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\AttachmentArchive;
use OCA\Vereinsbuchhaltung\Service\Export\BeitragsbescheinigungRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\CsvExportService;
use OCA\Vereinsbuchhaltung\Service\Export\DatenuebersichtRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\FinanzplanRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\GliederungsberichtPdfRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\GliederungsberichtRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\GliederungsberichtVisuellRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\KassenberichtRenderer;
use OCA\Vereinsbuchhaltung\Service\Export\KurzberichtRenderer;
use OCA\Vereinsbuchhaltung\Service\Pdf\ReportPdfDocument;
use OCA\Vereinsbuchhaltung\Service\Pdf\ReportPdfFactory;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\Report\ReportTemplateService;
use OCA\Vereinsbuchhaltung\Service\Report\StructuredReportService;
use OCA\Vereinsbuchhaltung\Service\Report\VisualReportService;
use OCA\Vereinsbuchhaltung\Service\ReportService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\RecordingPdfDocument;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Gliederungsbericht mit Ist aus einem Dimensionswert (#381): Schnittstelle,
 * Druckseite, CSV und PDF nennen die Quelle, ausgeblendete Spalten und den
 * Abschnitt „Nicht zugeordnet“.
 */
class GliederungsberichtSourceTest extends TestCase {

	/** @return array<string, mixed> */
	private function source(string $dimensionName = 'Budgetjahr', string $label = 'Budgetjahr'): array {
		return [
			'valueId' => 7, 'valueCode' => '2028', 'valueName' => 'Budget 2028',
			'dimensionId' => 2, 'dimensionName' => $dimensionName, 'dimensionSingular' => 'Jahr',
			'dimensionLabel' => $label, 'dimensionCsvLabel' => $label,
		];
	}

	/** @return array<string, mixed> */
	private function report(?array $source = null, int $hidden = 1, bool $withAccounts = true): array {
		$period = new Period();
		$period->setId(7);
		$period->setLabel('2026');
		$source ??= $this->source();
		return [
			'template' => ['id' => '3', 'name' => 'Ergebnis je Bereich'],
			'period' => $period,
			'columns' => [
				['source' => 'plan', 'periodOffset' => 0, 'periodId' => 7, 'label' => 'Plan 2026'],
				['source' => 'actual', 'periodOffset' => 0, 'periodId' => 7, 'label' => 'Ist 2026'],
			],
			'rows' => [
				['kind' => 'heading', 'depth' => 0, 'label' => 'Ideeller Bereich'],
				['kind' => 'account', 'depth' => 1, 'accountId' => 3, 'number' => '111 01', 'label' => 'Mitgliedsbeiträge', 'nature' => 'income', 'values' => [100_000, 90_000], 'flags' => ['inactive']],
				['kind' => 'total', 'depth' => 0, 'label' => 'Saldo', 'nature' => 'result', 'values' => [100_000, 90_000]],
			],
			'warnings' => [],
			'hasSpheres' => false,
			'source' => $source,
			'unallocated' => [
				'income' => 51_600,
				'expense' => 12_000,
				'accounts' => $withAccounts ? [
					['accountId' => 5, 'number' => '4000', 'name' => 'Spenden', 'type' => 'income', 'amount' => 51_600],
					['accountId' => 6, 'number' => '6000', 'name' => 'Porto', 'type' => 'expense', 'amount' => 12_000],
				] : [],
			],
			'hiddenColumns' => $hidden,
		];
	}

	private function withoutSource(): array {
		$report = $this->report();
		$report['source'] = null;
		$report['unallocated'] = null;
		$report['hiddenColumns'] = 0;
		return $report;
	}

	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return $l10n;
	}

	private function html(array $report): string {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('Musterverein');
		return (new GliederungsberichtRenderer($config, $this->l10n(), ClubClockStub::system(), new ClubCurrency($config)))->render($report);
	}

	private function csv(array $report): string {
		$csv = new CsvExportService(
			$this->createMock(AccountMapper::class),
			$this->createMock(JournalMapper::class),
			$this->createMock(JournalLineMapper::class),
			$this->createMock(ReportService::class),
			$this->createMock(PeriodService::class),
			$this->createMock(AccountStatementService::class),
			$this->createMock(BudgetOverviewService::class),
			ClubCurrencyStub::of($this),
		);
		return $csv->gliederungsbericht($report)->content;
	}

	public function testDruckNenntQuelleUndAusgeblendeteSpalten(): void {
		$html = $this->html($this->report());

		$this->assertStringContainsString('Ist aus Budgetjahr: 2028 Budget 2028, alle Buchungszeiträume', $html);
		$this->assertStringContainsString('Spalten früherer Zeiträume ausgeblendet: 1', $html);
	}

	public function testDruckNichtZugeordnetNachLegende(): void {
		$html = $this->html($this->report());

		$this->assertStringContainsString('Nicht zugeordnet (gebucht in 2026)', $html);
		$this->assertGreaterThan(strpos($html, 'Konto nicht mehr aktiv'), strpos($html, 'Nicht zugeordnet (gebucht in 2026)'));
		$this->assertStringContainsString('516,00 €', $html);
	}

	public function testCsvMetaZeilenUndBlock(): void {
		$lines = array_map(
			static fn (string $l): array => str_getcsv($l, ';', '"', ''),
			preg_split('/\r?\n/', rtrim(substr($this->csv($this->report()), 3))) ?: [],
		);

		$this->assertSame(['Ist aus', 'Budgetjahr: 2028 Budget 2028, alle Buchungszeiträume'], $lines[0]);
		$this->assertSame(['Hinweis', 'Spalten früherer Zeiträume ausgeblendet: 1'], $lines[1]);
		$this->assertSame([null], $lines[2]);
		$this->assertSame('Ebene', $lines[3][0]);
		$this->assertContains(['Nicht zugeordnet (gebucht in 2026)'], $lines);
		$this->assertContains(['', 'Konto', '4000', 'Spenden', '516,00'], $lines);
		$this->assertContains(['', 'Summe', '', 'Summe Einnahmen', '516,00'], $lines);
		$this->assertContains(['', 'Summe', '', 'Summe Ausgaben', '120,00'], $lines);
		$this->assertSame([null], $lines[count($lines) - 6], 'Leerzeile vor dem Block');
	}

	public function testUnbenannteStandarddimensionHeisstKostenstellen(): void {
		$report = $this->report($this->source('', 'Kostenstellen'));

		$this->assertStringContainsString('Ist aus Kostenstellen: ', $this->html($report));
		$this->assertStringStartsWith('"Ist aus";"Kostenstellen: ', substr($this->csv($report), 3));
	}

	public function testOhneQuelleKeinZusatz(): void {
		$report = $this->withoutSource();
		$html = $this->html($report);
		$csv = $this->csv($report);

		foreach ([$html, $csv] as $out) {
			$this->assertStringNotContainsString('Ist aus', $out);
			$this->assertStringNotContainsString('Nicht zugeordnet', $out);
			$this->assertStringNotContainsString('ausgeblendet', $out);
		}
		$this->assertStringStartsWith('"Ebene";"Art";', substr($csv, 3));
	}

	public function testPdfMitQuelleErzeugtDokument(): void {
		\OCA\Vereinsbuchhaltung\AppInfo\Application::loadComposerAutoloader();
		if (!class_exists(\TCPDF::class)) {
			$this->markTestSkipped('TCPDF ist nicht installiert (composer install).');
		}
		require_once __DIR__ . '/Support/RecordingPdfDocument.php';

		$texts = new \ArrayObject();
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $key === 'club_name' ? 'Musterverein' : $default);
		$l10n = $this->l10n();
		$currency = ClubCurrencyStub::of($this);
		$factory = new class($config, $l10n, $texts) extends ReportPdfFactory {
			public function __construct(
				IAppConfig $config,
				IL10N $l10n,
				private \ArrayObject $log,
			) {
				parent::__construct($config, $l10n);
			}

			protected function newDocument(string $orientation): ReportPdfDocument {
				return new RecordingPdfDocument($this->log, $orientation, null, null);
			}
		};
		$clock = ClubClockStub::at('2026-11-17 10:00:00');
		$renderer = new GliederungsberichtPdfRenderer($factory, new GliederungsberichtRenderer($config, $l10n, $clock, $currency), $currency, $l10n, $clock);

		$bytes = $renderer->render($this->report(), false);

		$this->assertStringStartsWith('%PDF-', $bytes);
		$all = implode("\n", $texts->getArrayCopy());
		$this->assertStringContainsString('Nicht zugeordnet (gebucht in 2026)', $all);
		$this->assertStringContainsString('Ist aus Budgetjahr: 2028 Budget 2028, alle Buchungszeiträume', $all);
		$this->assertStringContainsString('Spalten früherer Zeiträume ausgeblendet: 1', $all);
		$this->assertStringContainsString('Summe Einnahmen', $all);
		$this->assertStringContainsString('516,00 €', $all);

		$texts->exchangeArray([]);
		$renderer->render($this->report(null, 0, false), false);
		$this->assertStringContainsString('Alle Buchungen des Zeitraums haben eine Zuordnung in „Budgetjahr“.', implode("\n", $texts->getArrayCopy()));
	}

	private function reportController(StructuredReportService $structured): ReportTemplateController {
		$templates = $this->createMock(ReportTemplateService::class);
		$templates->method('find')->willReturn(['id' => '1', 'name' => 'V']);
		$config = $this->createMock(IAppConfig::class);
		return new ReportTemplateController(
			$this->createMock(IRequest::class),
			$templates,
			$structured,
			$this->createMock(VisualReportService::class),
			new GliederungsberichtRenderer($config, $this->l10n(), ClubClockStub::system(), new ClubCurrency($config)),
			$this->l10n(),
		);
	}

	public function testEvaluateReichtQuelleDurchUndRechnetInEuro(): void {
		$structured = $this->createMock(StructuredReportService::class);
		$structured->expects($this->once())->method('build')
			->with('__verein__', $this->anything(), 3, null, null, 7)
			->willReturn($this->report());

		$data = $this->reportController($structured)->evaluate('1', 3, 7)->getData();

		$this->assertSame($this->source(), $data['source']);
		$this->assertEquals(516.0, $data['unallocated']['income']);
		$this->assertEquals(120.0, $data['unallocated']['expense']);
		$this->assertEquals(516.0, $data['unallocated']['accounts'][0]['amount']);
		$this->assertSame('4000', $data['unallocated']['accounts'][0]['number']);
		$this->assertSame(1, $data['hiddenColumns']);
	}

	public function testEvaluateOhneQuelleHatNullFelder(): void {
		$structured = $this->createMock(StructuredReportService::class);
		$structured->method('build')->willReturn($this->withoutSource());

		$data = $this->reportController($structured)->evaluate('1', 3)->getData();

		$this->assertNull($data['source']);
		$this->assertNull($data['unallocated']);
		$this->assertSame(0, $data['hiddenColumns']);
	}

	public function testEvaluateUnbekannterWert404(): void {
		$structured = $this->createMock(StructuredReportService::class);
		$structured->method('build')->willThrowException(new DoesNotExistException(''));

		$response = $this->reportController($structured)->evaluate('1', 3, 99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Wert nicht gefunden', $response->getData()['message']);
	}

	private function exportController(StructuredReportService $structured): ExportController {
		$templates = $this->createMock(ReportTemplateService::class);
		$templates->method('find')->willReturn(['id' => '1', 'name' => 'V']);
		return new ExportController(
			$this->createMock(IRequest::class),
			$this->createMock(CsvExportService::class),
			$this->createMock(AttachmentArchive::class),
			$this->createMock(KassenberichtRenderer::class),
			$this->createMock(KurzberichtRenderer::class),
			$this->createMock(BeitragsbescheinigungRenderer::class),
			$this->createMock(DatenuebersichtRenderer::class),
			$this->createMock(AccountStatementRenderer::class),
			$this->createMock(FinanzplanRenderer::class),
			$this->createMock(GliederungsberichtRenderer::class),
			$this->createMock(GliederungsberichtVisuellRenderer::class),
			$templates,
			$structured,
			$this->createMock(VisualReportService::class),
			$this->createMock(PeriodService::class),
			$this->l10n(),
			null,
			$this->createMock(GliederungsberichtPdfRenderer::class),
		);
	}

	public function testExportRoutenGebenUnbekannterWert404(): void {
		$structured = $this->createMock(StructuredReportService::class);
		$structured->method('build')->willThrowException(new DoesNotExistException(''));
		$controller = $this->exportController($structured);

		foreach ([$controller->gliederungsbericht('1', 3, 99), $controller->gliederungsberichtCsv('1', 3, 99), $controller->gliederungsberichtPdf('1', 3, 99)] as $response) {
			$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
			$this->assertSame('Wert nicht gefunden', $response->getData()['message']);
		}
	}
}
