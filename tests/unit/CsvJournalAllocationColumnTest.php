<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLine;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Service\AccountStatementService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BudgetOverviewService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\LineAllocationWriter;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCA\Vereinsbuchhaltung\Service\Export\CsvExportService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ReportService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * CSV-Journalexport und Kostenstellen (Issue #7).
 *
 * Ausgeschaltet bleibt die Datei zeichengleich zum Stand davor – wer sie in
 * einer Tabelle weiterverarbeitet, merkt nichts. Eingeschaltet kommt genau
 * eine Spalte dazu, und zwar am Ende, damit die bisherigen Spalten ihre
 * Position behalten.
 */
class CsvJournalAllocationColumnTest extends TestCase {

	private const HEAD = ['Nr.', 'Datum', 'Beschreibung', 'Belegnr.', 'Soll-Nr.', 'Soll-Konto', 'Haben-Nr.', 'Haben-Konto', 'Betrag (EUR)'];

	private function account(int $id, string $name): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber((string)$id);
		$account->setName($name);
		return $account;
	}

	private function journal(int $id, int $entryNo, string $description): Journal {
		$journal = new Journal();
		$journal->setId($id);
		$journal->setEntryNo($entryNo);
		$journal->setDate('2026-03-0' . $entryNo);
		$journal->setDescription($description);
		return $journal;
	}

	private function line(int $id, int $journalId, int $accountId, int $debit, int $credit): JournalLine {
		$line = new JournalLine();
		$line->setId($id);
		$line->setJournalId($journalId);
		$line->setAccountId($accountId);
		$line->setDebitCents($debit);
		$line->setCreditCents($credit);
		return $line;
	}

	private function costCenter(int $id, string $code): BookingCostCenter {
		$cc = new BookingCostCenter();
		$cc->setId($id);
		$cc->setCode($code);
		return $cc;
	}

	private function dimension(int $id, ?string $name, int $sort, bool $active = true, bool $default = false): Dimension {
		$d = new Dimension();
		$d->setId($id);
		$d->setName($name);
		$d->setSortOrder($sort);
		$d->setActive($active);
		$d->setIsDefault($default);
		return $d;
	}

	/**
	 * Export mit Dimensionen: Werte 3 (JUG) und 5 (SOFE); Buchungszeile 77 wird
	 * auf beide verteilt, Zeile 82 nur auf Wert 5.
	 *
	 * @param list<Dimension> $dimensions
	 * @param array<int, int> $valueDimensions Wert-ID => Dimensions-ID
	 * @return list<string>
	 */
	private function exportWithDimensions(array $dimensions, array $valueDimensions): array {
		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('findAll')->willReturn([
			$this->account(5300, 'Ausrüstung'),
			$this->account(5400, 'Miete'),
			$this->account(1200, 'Bank'),
		]);
		$journals = $this->createMock(JournalMapper::class);
		$journals->method('findAll')->willReturn([
			$this->journal(40, 1, 'Trikots'),
			$this->journal(41, 2, 'Miete'),
		]);
		$lines = $this->createMock(JournalLineMapper::class);
		$lines->method('findByJournals')->willReturn([
			40 => [$this->line(77, 40, 5300, 100000, 0), $this->line(78, 40, 1200, 0, 100000)],
			41 => [$this->line(79, 41, 5400, 50000, 0), $this->line(80, 41, 1200, 0, 50000)],
		]);
		$periods = $this->createMock(PeriodService::class);
		$periods->method('range')->willReturn([null, null]);

		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturn(true);
		$writer = $this->createMock(LineAllocationWriter::class);
		$writer->method('costCentersById')->willReturn([3 => $this->costCenter(3, 'JUG'), 5 => $this->costCenter(5, 'SOFE')]);
		$writer->method('forJournals')->willReturn([
			77 => [['costCenterId' => 3, 'amount' => 100.0], ['costCenterId' => 5, 'amount' => 100.0]],
			79 => [['costCenterId' => 5, 'amount' => 50.0]],
		]);
		$service = $this->createMock(DimensionService::class);
		$service->method('all')->willReturn($dimensions);
		$service->method('valueDimensions')->willReturn($valueDimensions);
		$service->method('csvLabel')->willReturnCallback(
			static fn (Dimension $d): string => $d->getName() !== null && $d->getName() !== '' ? $d->getName() : 'Kostenstellen',
		);

		$csv = new CsvExportService(
			$accounts,
			$journals,
			$lines,
			$this->createMock(ReportService::class),
			$periods,
			$this->createMock(AccountStatementService::class),
			$this->createMock(BudgetOverviewService::class),
			ClubCurrencyStub::of($this),
			$settings,
			$writer,
			$service,
		);
		$content = substr($csv->journal('u')->content, 3);
		return array_values(array_filter(preg_split('/\r?\n/', $content) ?: [], static fn (string $l): bool => $l !== ''));
	}

	/**
	 * @param DimensionService|null $dimensions Dimensionsdienst wie im Betrieb; ohne ihn gilt der Bestand als eine Dimension
	 * @return list<string> die Zeilen der Datei ohne BOM
	 */
	private function export(?bool $enabled, ?DimensionService $dimensions = null): array {
		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('findAll')->willReturn([
			$this->account(5300, 'Ausrüstung'),
			$this->account(5400, 'Miete'),
			$this->account(1200, 'Bank'),
		]);
		$journals = $this->createMock(JournalMapper::class);
		$journals->method('findAll')->willReturn([
			$this->journal(40, 1, 'Trikots'),
			$this->journal(41, 2, 'Miete'),
			$this->journal(42, 3, 'Sammelrechnung'),
		]);
		$lines = $this->createMock(JournalLineMapper::class);
		$lines->method('findByJournals')->willReturn([
			40 => [$this->line(77, 40, 5300, 100000, 0), $this->line(78, 40, 1200, 0, 100000)],
			41 => [$this->line(79, 41, 5400, 50000, 0), $this->line(80, 41, 1200, 0, 50000)],
			// Splittbuchung: die Bankzeile verteilt sich auf zwei Ausgabezeilen.
			42 => [$this->line(81, 42, 5300, 30000, 0), $this->line(82, 42, 5400, 20000, 0), $this->line(83, 42, 1200, 0, 50000)],
		]);
		$periods = $this->createMock(PeriodService::class);
		$periods->method('range')->willReturn([null, null]);

		$extra = [];
		if ($enabled !== null) {
			$settings = $this->createMock(CostCenterSettings::class);
			$settings->method('isEnabled')->willReturn($enabled);
			$writer = $this->createMock(LineAllocationWriter::class);
			$writer->method('costCentersById')->willReturn([3 => $this->costCenter(3, 'SEN'), 5 => $this->costCenter(5, 'AJU')]);
			$writer->method('forJournals')->willReturn([
				77 => [['costCenterId' => 3, 'amount' => 600.0], ['costCenterId' => 5, 'amount' => 400.0]],
				82 => [['costCenterId' => 5, 'amount' => 150.5]],
			]);
			if (!$enabled) {
				$writer->expects($this->never())->method('forJournals');
			}
			$extra = [$settings, $writer];
			if ($dimensions !== null) {
				$extra[] = $dimensions;
			}
		}

		$csv = new CsvExportService(
			$accounts,
			$journals,
			$lines,
			$this->createMock(ReportService::class),
			$periods,
			$this->createMock(AccountStatementService::class),
			$this->createMock(BudgetOverviewService::class),
			ClubCurrencyStub::of($this),
			...$extra,
		);
		$content = substr($csv->journal('u')->content, 3);
		return array_values(array_filter(preg_split('/\r?\n/', $content) ?: [], static fn (string $l): bool => $l !== ''));
	}

	public function testModulAusIstDieDateiUnveraendert(): void {
		$off = $this->export(false);
		$this->assertSame(self::HEAD, str_getcsv($off[0], ';'));
		// Derselbe Inhalt wie ganz ohne die neuen Dienste – also wie vor der Funktion.
		$this->assertSame($this->export(null), $off);
		foreach ($off as $row) {
			$this->assertCount(9, str_getcsv($row, ';'));
		}
	}

	public function testModulEinHaengtDieSpalteAmEndeAn(): void {
		$on = $this->export(true);
		$this->assertSame([...self::HEAD, 'Kostenstellen'], str_getcsv($on[0], ';'));
		$this->assertSame('SEN 600,00 | AJU 400,00', str_getcsv($on[1], ';')[9]);
	}

	public function testDieBisherigenSpaltenBleibenAnIhrerStelle(): void {
		$off = $this->export(false);
		$on = $this->export(true);
		$this->assertCount(count($off), $on);
		foreach ($off as $i => $row) {
			$this->assertSame(str_getcsv($row, ';'), array_slice(str_getcsv($on[$i], ';'), 0, 9));
		}
	}

	public function testZeileOhneVerteilungHatLeereSpalte(): void {
		$on = $this->export(true);
		$miete = str_getcsv($on[2], ';');
		$this->assertCount(10, $miete);
		$this->assertSame('', $miete[9]);
	}

	/** In der Splittbuchung steht die Verteilung in der Zeile ihres Kontos, und nur dort. */
	public function testSplittbuchungZeigtDieVerteilungBeiIhremKonto(): void {
		$on = $this->export(true);
		$first = str_getcsv($on[3], ';');
		$second = str_getcsv($on[4], ';');
		$this->assertSame('5300', $first[4]);
		$this->assertSame('', $first[9]);
		$this->assertSame('5400', $second[4]);
		$this->assertSame('AJU 150,50', $second[9]);
	}

	public function testZweiDimensionenZweiSpaltenInReihenfolge(): void {
		$rows = $this->exportWithDimensions(
			[$this->dimension(1, null, 0, true, true), $this->dimension(2, 'Kostenträger', 1)],
			[3 => 1, 5 => 2],
		);
		$this->assertSame([...self::HEAD, 'Kostenstellen', 'Kostenträger'], str_getcsv($rows[0], ';'));
		$trikots = str_getcsv($rows[1], ';');
		$this->assertCount(11, $trikots);
		$this->assertSame('JUG 100,00', $trikots[9]);
		$this->assertSame('SOFE 100,00', $trikots[10]);
	}

	public function testInaktiveDimensionBehaeltIhreSpalte(): void {
		$rows = $this->exportWithDimensions(
			[$this->dimension(1, null, 0, true, true), $this->dimension(2, 'Kostenträger', 1, false)],
			[3 => 1, 5 => 2],
		);
		$this->assertSame([...self::HEAD, 'Kostenstellen', 'Kostenträger'], str_getcsv($rows[0], ';'));
		$this->assertSame('SOFE 100,00', str_getcsv($rows[1], ';')[10]);
	}

	public function testUmbenannteStandarddimensionNenntIhrenNamen(): void {
		$rows = $this->exportWithDimensions(
			[$this->dimension(1, 'Abteilungen', 0, true, true)],
			[3 => 1, 5 => 1],
		);
		$this->assertSame([...self::HEAD, 'Abteilungen'], str_getcsv($rows[0], ';'));
		$this->assertSame('JUG 100,00 | SOFE 100,00', str_getcsv($rows[1], ';')[9]);
	}

	public function testZeileNurInZweiterDimensionLaesstErsteSpalteLeer(): void {
		$rows = $this->exportWithDimensions(
			[$this->dimension(1, null, 0, true, true), $this->dimension(2, 'Kostenträger', 1)],
			[3 => 1, 5 => 2],
		);
		$miete = str_getcsv($rows[2], ';');
		$this->assertSame('', $miete[9]);
		$this->assertSame('SOFE 50,00', $miete[10]);
	}

	/** Ein Wert mit unbekannter Dimension verschwindet nicht, sondern steht in der Standardspalte. */
	public function testWertMitUnbekannterDimensionLandetInDerStandardspalte(): void {
		$rows = $this->exportWithDimensions(
			[$this->dimension(1, null, 0, true, true), $this->dimension(2, 'Kostenträger', 1)],
			[3 => 1, 5 => 99],
		);
		$trikots = str_getcsv($rows[1], ';');
		$this->assertSame('JUG 100,00 | SOFE 100,00', $trikots[9]);
		$this->assertSame('', $trikots[10]);
	}

	/**
	 * Der Weg, den der Betrieb nimmt: echter DimensionService, im Bestand genau
	 * die unbenannte Standarddimension (#354). Die Datei muss Zeichen für
	 * Zeichen dieselbe sein wie ohne Dimensionsdienst – Kopf „Kostenstellen“
	 * als letzte Spalte, gleiche Spaltenzahl, gleiche Zeilen.
	 */
	public function testEineUnbenannteStandarddimensionIstZeichengleichZumBisherigenJournal(): void {
		$default = $this->dimension(1, null, 0, true, true);
		$dimensionMapper = $this->createMock(DimensionMapper::class);
		$dimensionMapper->method('findDefaults')->willReturn([$default]);
		$dimensionMapper->method('findAll')->willReturn([$default]);
		$dimensionMapper->expects($this->never())->method('insert');
		// Ein Wert mit Dimension, einer noch ohne (NULL, etwa aus einer Sicherung).
		$sen = $this->costCenter(3, 'SEN');
		$sen->setDimensionId(1);
		$values = $this->createMock(BookingCostCenterMapper::class);
		$values->method('findAll')->willReturn([$sen, $this->costCenter(5, 'AJU')]);
		// Die Überschrift darf nicht durch die Übersetzung laufen.
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'übersetzt: ' . $text);
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturn(true);
		$service = new DimensionService($dimensionMapper, $values, $l10n, $settings, $this->createMock(AuditService::class));

		$withService = $this->export(true, $service);
		$legacy = $this->export(true);

		$this->assertSame([...self::HEAD, 'Kostenstellen'], str_getcsv($withService[0], ';'));
		$this->assertSame($legacy, $withService);
		foreach ($withService as $row) {
			$this->assertCount(10, str_getcsv($row, ';'));
		}
	}
}
