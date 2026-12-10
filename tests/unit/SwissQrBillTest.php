<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\Invoice\SwissQrBill;
use PHPUnit\Framework\TestCase;

/**
 * Schweizer QR-Rechnung (Issue #425): Inhalt des Swiss QR Code und die Regeln,
 * wann eine Rechnung einen Zahlteil bekommt. Maßgeblich sind die „Swiss
 * Implementation Guidelines QR-bill“ von SIX (v2.4, gültig ab 14.11.2026;
 * inhaltsgleich mit v2.3 bis auf QR-IBAN nur in CHF).
 */
class SwissQrBillTest extends TestCase {

	private const IBAN = 'CH5800791123000889012';
	private const QR_IBAN = 'CH4431999123000889012';

	/** @return array<string, string> */
	private function issuer(array $override = []): array {
		return $override + ['name' => 'Turnverein Muster', 'street' => 'Bahnhofstrasse 7', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => 'CH'];
	}

	/** @return array<string, mixed> */
	private function debtor(array $override = []): array {
		return $override + ['name' => 'Pia Rutschmann', 'street' => 'Marktgasse 28', 'postalCode' => '9400', 'city' => 'Rorschach', 'country' => 'CH'];
	}

	private function bill(array $args = []): ?SwissQrBill {
		$args += [
			'issuer' => $this->issuer(),
			'bank' => ['iban' => self::IBAN, 'bic' => '', 'holder' => 'Turnverein Muster'],
			'debtor' => $this->debtor(),
			'currency' => 'CHF',
			'amountCents' => 159000,
			'number' => 'RE-2026-0042',
			'reference' => 'RF97RE20260042',
		];
		return SwissQrBill::forInvoice($args['issuer'], $args['bank'], $args['debtor'], $args['currency'], $args['amountCents'], $args['number'], $args['reference']);
	}

	public function testInhaltDesCodesMitScorReferenz(): void {
		$this->assertSame(implode("\n", [
			'SPC', '0200', '1',
			'CH5800791123000889012',
			'S', 'Turnverein Muster', 'Bahnhofstrasse 7', '', '8001', 'Zürich', 'CH',
			'', '', '', '', '', '', '',
			'1590.00', 'CHF',
			'S', 'Pia Rutschmann', 'Marktgasse 28', '', '9400', 'Rorschach', 'CH',
			'SCOR', 'RF97RE20260042', 'RE-2026-0042',
			'EPD',
		]), $this->bill()?->payload());
	}

	public function testOhneReferenzGiltNonUndDieRechnungsnummerStehtInDerMitteilung(): void {
		$bill = $this->bill(['reference' => null]);
		$lines = explode("\n", (string)$bill?->payload());
		$this->assertSame(['NON', '', 'RE-2026-0042', 'EPD'], array_slice($lines, 27));
		$this->assertCount(31, $lines);
		$this->assertSame('', $bill?->printedReference());
	}

	public function testQrIbanVerlangtQrReferenzAusDenZiffernDerRechnungsnummer(): void {
		$bill = $this->bill(['bank' => ['iban' => 'CH44 3199 9123 0008 8901 2', 'bic' => '', 'holder' => 'Turnverein Muster']]);
		$lines = explode("\n", (string)$bill?->payload());
		$this->assertSame(self::QR_IBAN, $lines[3]);
		$this->assertSame('QRR', $lines[27]);
		$this->assertSame('000000000000000000202600427', $lines[28]);
		$this->assertSame('00 00000 00000 00000 02026 00427', $bill?->printedReference());
	}

	public function testPruefzifferModulo10RekursivNachSixBeispiel(): void {
		// IG QR-bill, Annex B: 21 00000 00003 13947 14300 0901 → Prüfziffer 7.
		$this->assertSame('210000000003139471430009017', SwissQrBill::qrReference('21000000000313947143000901'));
		$this->assertSame('000000000000000000202600427', SwissQrBill::qrReference('RE-2026-0042'));
		$this->assertNull(SwissQrBill::qrReference('RE-A'));
		$this->assertNull(SwissQrBill::qrReference('0000'));
		$this->assertNull(SwissQrBill::qrReference(str_repeat('1', 27)));
	}

	public function testQrIbanErkennung(): void {
		$this->assertTrue(SwissQrBill::isQrIban(self::QR_IBAN));
		$this->assertTrue(SwissQrBill::isQrIban('LI2130000123000889012'));
		$this->assertFalse(SwissQrBill::isQrIban(self::IBAN));
		$this->assertFalse(SwissQrBill::isQrIban('CH9332000123000889012'));
	}

	public function testKeinZahlteilAusserhalbDerSchweizOderOhneNoetigeAngaben(): void {
		$this->assertNull($this->bill(['issuer' => $this->issuer(['country' => 'DE'])]), 'Verein nicht in CH/LI');
		$this->assertNull($this->bill(['bank' => ['iban' => 'DE02120300000000202051', 'bic' => '', 'holder' => 'X']]), 'IBAN nicht CH/LI');
		$this->assertNull($this->bill(['bank' => ['iban' => 'CH58007911230008890', 'bic' => '', 'holder' => 'X']]), 'IBAN zu kurz');
		$this->assertNull($this->bill(['currency' => 'GBP']), 'nur CHF und EUR');
		$this->assertNull($this->bill(['amountCents' => 0]), 'kein Betrag');
		$this->assertNull($this->bill(['amountCents' => -500]), 'Gutschrift');
		$this->assertNull($this->bill(['issuer' => $this->issuer(['city' => ''])]), 'Anschrift des Vereins unvollständig');
		$this->assertNull($this->bill(['bank' => ['iban' => self::QR_IBAN, 'bic' => '', 'holder' => 'X'], 'currency' => 'EUR']), 'QR-IBAN nur in CHF');
		$this->assertNull($this->bill(['bank' => ['iban' => self::QR_IBAN, 'bic' => '', 'holder' => 'X'], 'number' => null]), 'QR-IBAN ohne Rechnungsnummer');
		$this->assertNotNull($this->bill(['issuer' => $this->issuer(['country' => 'li']), 'currency' => 'eur']));
	}

	public function testEntwurfOhneNummerUndUnvollstaendigerEmpfaenger(): void {
		$bill = $this->bill(['number' => null, 'reference' => null, 'debtor' => ['name' => 'Pia Rutschmann', 'street' => '', 'postalCode' => '', 'city' => '']]);
		$lines = explode("\n", (string)$bill?->payload());
		// Ohne vollständige Anschrift bleibt der Zahler leer (Feld zum Ausfüllen auf dem Zahlteil).
		$this->assertSame(['', '', '', '', '', '', ''], array_slice($lines, 20, 7));
		$this->assertSame(['NON', '', '', 'EPD'], array_slice($lines, 27));
		$this->assertNull($bill?->debtor);
	}

	public function testEmpfaengerOhneLandGiltAlsImLandDesVereins(): void {
		$lines = explode("\n", (string)$this->bill(['debtor' => $this->debtor(['country' => null])])?->payload());
		$this->assertSame('CH', $lines[26]);
		$lines = explode("\n", (string)$this->bill(['debtor' => $this->debtor(['country' => 'de', 'postalCode' => '78462', 'city' => 'Konstanz'])])?->payload());
		$this->assertSame('DE', $lines[26]);
	}

	public function testTexteWerdenAufDenZeichensatzUndDieFeldlaengeGebracht(): void {
		$bill = $this->bill([
			'bank' => ['iban' => self::IBAN, 'bic' => '', 'holder' => "Turnverein\n»Muster« 体操 " . str_repeat('x', 80)],
			'debtor' => $this->debtor(['name' => 'Dvořák  Ștefan €', 'city' => str_repeat('Ort', 20)]),
		]);
		$lines = explode("\n", (string)$bill?->payload());
		$this->assertSame(70, mb_strlen($lines[5]));
		$this->assertStringStartsWith('Turnverein »Muster« xxx', $lines[5]);
		$this->assertSame('Dvořák Ștefan €', $lines[21]);
		$this->assertSame(35, mb_strlen($lines[25]));
		$this->assertCount(31, $lines);
	}

	public function testDarstellungVonIbanBetragUndReferenz(): void {
		$bill = $this->bill(['amountCents' => 123456789]);
		$this->assertSame('CH58 0079 1123 0008 8901 2', $bill?->printedIban());
		$this->assertSame('1 234 567.89', $bill->printedAmount());
		$this->assertSame('RF97 RE20 2600 42', $bill->printedReference());
		$this->assertSame('1234567.89', explode("\n", (string)$bill->payload())[18]);
		$this->assertSame('1.05', explode("\n", (string)$this->bill(['amountCents' => 105])?->payload())[18]);
	}

	public function testAdresszeilenFuerDenDruck(): void {
		$bill = $this->bill(['debtor' => $this->debtor(['country' => 'DE', 'postalCode' => '78462', 'city' => 'Konstanz'])]);
		$this->assertSame(['Turnverein Muster', 'Bahnhofstrasse 7', '8001 Zürich'], SwissQrBill::addressLines($bill->creditor));
		$this->assertSame(['Pia Rutschmann', 'Marktgasse 28', 'DE-78462 Konstanz'], SwissQrBill::addressLines((array)$bill->debtor));
	}
}
