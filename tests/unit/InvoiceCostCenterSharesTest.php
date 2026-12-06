<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Invoice;
use OCA\Vereinsbuchhaltung\Db\InvoiceLine;
use OCA\Vereinsbuchhaltung\Db\InvoiceLineMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceMapper;
use OCA\Vereinsbuchhaltung\Db\InvoicePaymentMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\InvoicePaymentLedger;
use OCA\Vereinsbuchhaltung\Service\InvoiceSettings;
use PHPUnit\Framework\TestCase;

/**
 * Kostenstellen an Rechnungen (Issue #332).
 *
 * Die Aufteilung einer Zahlung auf die Erlöskonten bleibt, wie sie ist. Neu
 * ist nur der zweite Schritt: der Betrag je Erlöskonto verteilt sich anteilig
 * auf die Kostenstellen der Rechnungszeilen dieses Kontos. Dabei darf kein
 * Cent verloren gehen und keiner zu viel verteilt werden – sonst lehnte der
 * Schreiber die Buchung ab, und die Zahlung scheiterte an einer Kostenstelle.
 */
class InvoiceCostCenterSharesTest extends TestCase {

	private const ERLOES = 40;
	private const ERLOES2 = 41;
	private const UST = 90;
	private const SEN = 3;
	private const AJU = 5;
	private const ALT = 9;

	private const USABLE = [self::SEN, self::AJU];

	/** @return array{accountId:?int, lineNetCents:int, bookingCostCenterId:?int} */
	private function line(?int $accountId, int $net, ?int $costCenterId): array {
		return ['accountId' => $accountId, 'lineNetCents' => $net, 'bookingCostCenterId' => $costCenterId];
	}

	public function testEineZeileEineKostenstelleBekommtDenGanzenKontobetrag(): void {
		$this->assertSame(
			[self::ERLOES => [['costCenterId' => self::SEN, 'amountCents' => 10000]]],
			InvoicePaymentLedger::sharesByCostCenter([$this->line(self::ERLOES, 10000, self::SEN)], [self::ERLOES => 10000], self::USABLE),
		);
	}

	public function testZweiZeilenGleichesKontoVerschiedeneKostenstellenAnteilig(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 60000, self::SEN), $this->line(self::ERLOES, 40000, self::AJU)],
			[self::ERLOES => 100000],
			self::USABLE,
		);
		$this->assertSame([
			['costCenterId' => self::SEN, 'amountCents' => 60000],
			['costCenterId' => self::AJU, 'amountCents' => 40000],
		], $shares[self::ERLOES]);
	}

	public function testTeilzahlungMitKrummemBetragGehtRestlosAuf(): void {
		$lines = [
			$this->line(self::ERLOES, 33333, self::SEN),
			$this->line(self::ERLOES, 33333, self::AJU),
			$this->line(self::ERLOES, 33334, null),
		];
		$shares = InvoicePaymentLedger::sharesByCostCenter($lines, [self::ERLOES => 50001], self::USABLE)[self::ERLOES];

		$allocated = array_sum(array_column($shares, 'amountCents'));
		// Zwei Drittel des Betrags liegen auf Kostenstellen, ein Drittel bleibt ohne.
		$this->assertLessThanOrEqual(50001, $allocated);
		$this->assertEqualsWithDelta(33334, $allocated, 1);
		foreach ($shares as $share) {
			$this->assertEqualsWithDelta(16667, $share['amountCents'], 1);
		}
	}

	public function testVollstaendigVerteilteZeilenErgebenExaktDenKontobetrag(): void {
		$lines = [$this->line(self::ERLOES, 33333, self::SEN), $this->line(self::ERLOES, 66667, self::AJU)];
		foreach ([1, 7, 50001, 99999, 100000] as $paid) {
			$shares = InvoicePaymentLedger::sharesByCostCenter($lines, [self::ERLOES => $paid], self::USABLE)[self::ERLOES] ?? [];
			$this->assertSame($paid, array_sum(array_column($shares, 'amountCents')), "Zahlung von $paid Cent");
		}
	}

	public function testZeileOhneKostenstelleBleibtOhne(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 60000, self::SEN), $this->line(self::ERLOES, 40000, null)],
			[self::ERLOES => 100000],
			self::USABLE,
		);
		$this->assertSame([['costCenterId' => self::SEN, 'amountCents' => 60000]], $shares[self::ERLOES]);
	}

	public function testNichtNutzbareKostenstelleZaehltAlsOhne(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 60000, self::SEN), $this->line(self::ERLOES, 40000, self::ALT)],
			[self::ERLOES => 100000],
			self::USABLE,
		);
		$this->assertSame([['costCenterId' => self::SEN, 'amountCents' => 60000]], $shares[self::ERLOES]);
	}

	public function testUmsatzsteuerkontoBekommtNichts(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 10000, self::SEN)],
			[self::ERLOES => 10000, self::UST => 1900],
			self::USABLE,
		);
		$this->assertArrayNotHasKey(self::UST, $shares);
	}

	public function testZweiKontenWerdenGetrenntVerteilt(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 10000, self::SEN), $this->line(self::ERLOES2, 5000, self::AJU)],
			[self::ERLOES => 10000, self::ERLOES2 => 5000],
			self::USABLE,
		);
		$this->assertSame([['costCenterId' => self::SEN, 'amountCents' => 10000]], $shares[self::ERLOES]);
		$this->assertSame([['costCenterId' => self::AJU, 'amountCents' => 5000]], $shares[self::ERLOES2]);
	}

	public function testOhneJedeKostenstelleIstDasErgebnisLeer(): void {
		$this->assertSame([], InvoicePaymentLedger::sharesByCostCenter([$this->line(self::ERLOES, 10000, null)], [self::ERLOES => 10000], self::USABLE));
	}

	public function testOhneNutzbareKostenstellenIstDasErgebnisLeer(): void {
		// Modul ausgeschaltet: der Vorgabe-Helfer liefert keine nutzbaren Kostenstellen.
		$this->assertSame([], InvoicePaymentLedger::sharesByCostCenter([$this->line(self::ERLOES, 10000, self::SEN)], [self::ERLOES => 10000], []));
	}

	public function testZeilenOhneKontoUndOhneBetragWerdenUebergangen(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(null, 5000, self::AJU), $this->line(self::ERLOES, 0, self::AJU), $this->line(self::ERLOES, 10000, self::SEN)],
			[self::ERLOES => 10000],
			self::USABLE,
		);
		$this->assertSame([self::ERLOES => [['costCenterId' => self::SEN, 'amountCents' => 10000]]], $shares);
	}

	/** Eine Rabattzeile mindert den Anteil ihrer Kostenstelle – sonst bekäme sie Erlös, den es nicht gibt. */
	public function testNegativeZeileMindertDenAnteilIhrerKostenstelle(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 10000, null), $this->line(self::ERLOES, 5000, self::SEN), $this->line(self::ERLOES, -3000, self::SEN)],
			[self::ERLOES => 12000],
			self::USABLE,
		);
		$this->assertSame([self::ERLOES => [['costCenterId' => self::SEN, 'amountCents' => 2000]]], $shares);
	}

	/** Hebt der Rabatt die Kostenstelle ganz auf, bekommt sie nichts – und nichts wird negativ. */
	public function testKostenstelleMitNegativemSaldoBekommtNichts(): void {
		$shares = InvoicePaymentLedger::sharesByCostCenter(
			[$this->line(self::ERLOES, 10000, self::AJU), $this->line(self::ERLOES, 2000, self::SEN), $this->line(self::ERLOES, -3000, self::SEN)],
			[self::ERLOES => 9000],
			self::USABLE,
		);
		$this->assertSame([self::ERLOES => [['costCenterId' => self::AJU, 'amountCents' => 9000]]], $shares);
	}

	// ---- Ledger: nur Konten, die eine Kostenstelle tragen ----

	/**
	 * Wurde das Erlöskonto nach dem Schreiben der Rechnung zu einem Konto, das
	 * keine Kostenstelle trägt, lehnte der Schreiber die Verteilung ab – die
	 * Zahlung scheiterte. Solche Konten bleiben deshalb ohne.
	 */
	public function testKontoDasKeineKostenstelleTraegtBleibtOhne(): void {
		$lines = $this->createMock(InvoiceLineMapper::class);
		$lines->method('findByInvoice')->willReturn([$this->entity(self::ERLOES, 6000, self::SEN), $this->entity(self::ERLOES2, 4000, self::AJU)]);
		$defaults = $this->createMock(CostCenterDefaults::class);
		$defaults->method('usableIds')->willReturn(self::USABLE);
		$defaults->method('carries')->willReturnCallback(static fn (string $userId, int $accountId): bool => $accountId === self::ERLOES);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('valueDimensions')->willReturn([self::SEN => 1, self::AJU => 1]);
		$ledger = new InvoicePaymentLedger(
			$this->createMock(InvoicePaymentMapper::class),
			$this->createMock(InvoiceMapper::class),
			$this->createMock(OpenItemMapper::class),
			$lines,
			$this->createMock(InvoiceSettings::class),
			null,
			$defaults,
			$dimensions,
		);
		$invoice = new Invoice();
		$invoice->setId(1);

		$shares = $ledger->costCenterShares($invoice, [self::ERLOES => 6000, self::ERLOES2 => 4000]);

		$this->assertSame([self::ERLOES => [['costCenterId' => self::SEN, 'amountCents' => 6000]]], $shares);
	}

	private function entity(int $accountId, int $net, ?int $costCenterId): InvoiceLine {
		$line = new InvoiceLine();
		$line->setAccountId($accountId);
		$line->setLineNetCents($net);
		$line->setBookingCcId($costCenterId);
		$line->setDefaultsList($costCenterId === null ? [] : [$costCenterId]);
		return $line;
	}

	// ---- Je Dimension voll (#354) ----

	/** @return array{accountId:?int, lineNetCents:int, defaults:list<int>} */
	private function dimLine(?int $accountId, int $net, array $defaults): array {
		return ['accountId' => $accountId, 'lineNetCents' => $net, 'defaults' => $defaults];
	}

	public function testSharesByDimensionsJeDimensionVoll(): void {
		$shares = InvoicePaymentLedger::sharesByDimensions(
			[$this->dimLine(40, 6000, [11, 21]), $this->dimLine(40, 4000, [12, 21])],
			[40 => 10000],
			[11, 12, 21],
			[11 => 1, 12 => 1, 21 => 2],
		);
		$this->assertSame([40 => [
			['costCenterId' => 11, 'amountCents' => 6000],
			['costCenterId' => 12, 'amountCents' => 4000],
			['costCenterId' => 21, 'amountCents' => 10000],
		]], $shares);
	}

	public function testSharesByDimensionsOhneGruppeJeDimension(): void {
		$shares = InvoicePaymentLedger::sharesByDimensions(
			[$this->dimLine(40, 6000, [11]), $this->dimLine(40, 4000, [21])],
			[40 => 10000],
			[11, 21],
			[11 => 1, 21 => 2],
		);
		$this->assertSame([40 => [
			['costCenterId' => 11, 'amountCents' => 6000],
			['costCenterId' => 21, 'amountCents' => 4000],
		]], $shares);
	}

	public function testSharesByDimensionsFolgtDerDimensionsreihenfolge(): void {
		$shares = InvoicePaymentLedger::sharesByDimensions(
			[$this->dimLine(40, 1000, [11, 21])],
			[40 => 1000],
			[11, 21],
			[11 => 1, 21 => 2],
			[2, 1],
		);
		$this->assertSame([40 => [
			['costCenterId' => 21, 'amountCents' => 1000],
			['costCenterId' => 11, 'amountCents' => 1000],
		]], $shares);
	}

	public function testSharesByDimensionsIgnoriertUnbekannteUndNichtNutzbareWerte(): void {
		$shares = InvoicePaymentLedger::sharesByDimensions(
			[$this->dimLine(40, 1000, [99, 12])],
			[40 => 1000],
			[11],
			[11 => 1, 12 => 1],
		);
		$this->assertSame([], $shares);
	}

	public function testCostCenterSharesNutztDefaultsDerZeilenUndDimensionen(): void {
		$line = new InvoiceLine();
		$line->setAccountId(self::ERLOES);
		$line->setLineNetCents(10000);
		$line->setDefaultsList([11, 21]);
		$lines = $this->createMock(InvoiceLineMapper::class);
		$lines->method('findByInvoice')->willReturn([$line]);
		$defaults = $this->createMock(CostCenterDefaults::class);
		$defaults->method('usableIds')->willReturn([11, 21]);
		$defaults->method('carries')->willReturn(true);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('valueDimensions')->willReturn([11 => 1, 21 => 2]);
		$ledger = new InvoicePaymentLedger(
			$this->createMock(InvoicePaymentMapper::class),
			$this->createMock(InvoiceMapper::class),
			$this->createMock(OpenItemMapper::class),
			$lines,
			$this->createMock(InvoiceSettings::class),
			null,
			$defaults,
			$dimensions,
		);
		$invoice = new Invoice();
		$invoice->setId(1);

		$this->assertSame([self::ERLOES => [
			['costCenterId' => 11, 'amountCents' => 4000],
			['costCenterId' => 21, 'amountCents' => 4000],
		]], $ledger->costCenterShares($invoice, [self::ERLOES => 4000]));
	}
}
