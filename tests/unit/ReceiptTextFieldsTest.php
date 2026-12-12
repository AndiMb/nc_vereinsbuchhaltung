<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptTextFields;
use PHPUnit\Framework\TestCase;

/**
 * Felder aus PDF-Text für die Belegvorbelegung: Betrag, Datum, Rechnungsnummer,
 * IBAN und bekannte Firmennamen.
 */
class ReceiptTextFieldsTest extends TestCase {

	public function testBetragHinterSchluesselwort(): void {
		$this->assertSame(11900, ReceiptTextFields::total("Netto 100,00\nMwSt 19,00\nGesamtbetrag 119,00 EUR"));
		$this->assertSame(123456, ReceiptTextFields::total('Gesamtbetrag: EUR 1.234,56'));
		$this->assertSame(123456, ReceiptTextFields::total('Summe brutto 1.234,56 €'));
		$this->assertSame(4250, ReceiptTextFields::total('Amount due: 42.50'));
	}

	public function testBetragOhneSchluesselwortBleibtLeer(): void {
		$this->assertNull(ReceiptTextFields::total("Artikel 12,00\nArtikel 30,50"));
	}

	public function testVerschiedeneSummenDerLetzteGilt(): void {
		$this->assertSame(11900, ReceiptTextFields::total("Summe brutto 59,50\n...\nZu zahlen 119,00"));
	}

	public function testBetragNimmtNichtDenWertDerNaechstenZeile(): void {
		$this->assertNull(ReceiptTextFields::total("Gesamtbetrag\n119,00"));
	}

	public function testDatum(): void {
		$today = new \DateTimeImmutable('2026-12-12');
		$this->assertSame('2026-10-20', ReceiptTextFields::date("Lieferdatum 01.10.2026\nRechnungsdatum: 20.10.2026", $today));
		$this->assertSame('2026-10-20', ReceiptTextFields::date('Kassenbon 20.10.2026 14:31', $today));   // einziges Datum
		$this->assertNull(ReceiptTextFields::date('01.10.2026 bis 31.10.2026', $today));                  // zwei, kein Schlüsselwort
		$this->assertNull(ReceiptTextFields::date('Rechnungsdatum: 20.10.2027', $today));                 // Zukunft
		$this->assertNull(ReceiptTextFields::date('Rechnungsdatum: 20.10.2015', $today));                 // älter als 10 Jahre
	}

	public function testRechnungsnummer(): void {
		$this->assertSame('R-2026-4711', ReceiptTextFields::invoiceNo("Rechnungsnummer: R-2026-4711\nKundennummer 99"));
		$this->assertSame('4711', ReceiptTextFields::invoiceNo('Rechnungs-Nr. 4711 vom 20.10.2026'));
		$this->assertSame('INV-9', ReceiptTextFields::invoiceNo('Invoice no. INV-9'));
		$this->assertNull(ReceiptTextFields::invoiceNo('Kundennummer 99'));
	}

	public function testRechnungsnummerHoechstens60Zeichen(): void {
		$this->assertSame(60, strlen((string)ReceiptTextFields::invoiceNo('Rechnungsnummer: ' . str_repeat('A', 80))));
	}

	public function testIbanKandidaten(): void {
		$this->assertSame(['DE02120300000000202051'], ReceiptTextFields::ibanCandidates("IBAN DE02 1203 0000 0000 2020 51\nIBAN: DE02120300000000202051"));
	}

	public function testNameImText(): void {
		$this->assertTrue(ReceiptTextFields::containsName('Ihre MÜLLER (Bau) GmbH, Hauptstr. 1', 'Müller (Bau) GmbH'));
		$this->assertTrue(ReceiptTextFields::containsName('Danke für Ihren Einkauf bei C&A Mode', 'C&A Mode'));
		$this->assertFalse(ReceiptTextFields::containsName('Telekommunikation', 'Telekom'));   // kein ganzes Wort
		$this->assertFalse(ReceiptTextFields::containsName('Rewe Markt', 'Rew'));              // unter 4 Zeichen
	}

	public function testFirmaNormalisieren(): void {
		$this->assertSame('muster sport', ReceiptTextFields::normalizeVendor('Muster  Sport GmbH'));
		$this->assertSame('turnverein', ReceiptTextFields::normalizeVendor('Turnverein e. V.'));
		$this->assertSame(ReceiptTextFields::normalizeVendor('MUSTER-SPORT AG'), ReceiptTextFields::normalizeVendor('Muster Sport'));
	}
}
