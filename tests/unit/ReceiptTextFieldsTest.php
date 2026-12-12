<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptTextFields;
use PHPUnit\Framework\Attributes\DataProvider;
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

	public function testVerschiedeneSummenBleibenLeer(): void {
		$this->assertNull(ReceiptTextFields::total("Summe brutto 59,50\n...\nZu zahlen 119,00"));
	}

	public function testBetragNimmtNichtDenWertDerNaechstenZeile(): void {
		$this->assertNull(ReceiptTextFields::total("Gesamtbetrag\n119,00"));
	}

	/** @return array<string, array{string, ?int, ?string}> Text, Betrag in Cent, Währung */
	public static function summenProvider(): array {
		return [
			// Was weiter gelten muss
			'Gesamtbetrag mit EUR' => ["Netto 100,00\nMwSt 19,00\nGesamtbetrag 119,00 EUR", 11900, 'EUR'],
			'EUR vor dem Betrag' => ['Gesamtbetrag: EUR 1.234,56', 123456, 'EUR'],
			'Summe brutto mit €' => ['Summe brutto 1.234,56 €', 123456, 'EUR'],
			'Amount due ohne Währung' => ['Amount due: 42.50', 4250, null],
			'Wert der nächsten Zeile zählt nicht' => ["Gesamtbetrag\n119,00", null, null],
			'gleiche Summe zweimal' => ["Gesamtbetrag 119,00 EUR\nZahlbetrag 119,00 EUR", 11900, 'EUR'],
			// Tausendergruppen mit Leerraum oder Hochkomma: nie nur der hintere Teil
			'Leerzeichen als Tausendertrenner' => ['Gesamtbetrag 1 234,56 EUR', null, null],
			'geschütztes Leerzeichen als Tausendertrenner' => ["Gesamtbetrag 1\u{00A0}234,56 EUR", null, null],
			'schmales geschütztes Leerzeichen als Tausendertrenner' => ["Gesamtbetrag 1\u{202F}234,56 EUR", null, null],
			'Hochkomma als Tausendertrenner' => ["Total CHF 1'234.50", null, null],
			// Mehrere Beträge hinter einem Schlüsselwort
			'Tabellenzeile netto, Steuer, brutto' => ['Gesamtsumme 100,00 19,00 119,00', null, null],
			'netto und brutto in einer Zeile' => ['Gesamtbetrag netto 100,00 brutto 119,00', null, null],
			'zwei Währungen nebeneinander' => ['Gesamtbetrag 119,00 EUR (USD 130,00)', null, null],
			// Prozentsätze sind keine Beträge
			'Steuersatz vor dem Betrag' => ['Gesamtbetrag (inkl. 19,00 % MwSt.) 119,00 EUR', 11900, 'EUR'],
			'Steuersatz ohne Leerzeichen' => ['Gesamtbetrag inkl. 19,00% MwSt. 119,00', 11900, null],
			// Eingeschränkte Schlüsselwörter zählen nicht
			'Total VAT nach Total' => ["Total 119.00\nTotal VAT 19.00", 11900, null],
			'Summe allein und Total-Rabatt' => ["Summe 12,00\nTotal-Rabatt 2,00", null, null],
			'Sub-total, VAT, Balance due' => ["Sub-total 100.00\nVAT 19.00\nBalance due 119.00", null, null],
			'Sub total' => ['Sub total 100.00', null, null],
			'Zwischen-Gesamtsumme' => ['Zwischen-Gesamtsumme 100,00', null, null],
			'Total tax' => ['Total tax 19.00', null, null],
			'Total net' => ['Total net: 100.00', null, null],
			'Gesamtbetrag (netto)' => ['Gesamtbetrag (netto) 100,00', null, null],
			'Gesamtbetrag Skonto' => ['Gesamtbetrag Skonto 2,38', null, null],
			'Total excl. VAT' => ['Total excl. VAT 100.00', null, null],
			'Gesamtbetrag zzgl. MwSt.' => ['Gesamtbetrag zzgl. MwSt. 100,00', null, null],
			// Verschiedene Summen: Skonto, Anzahlung – leer statt der letzten
			'Zahlbetrag nach Skonto' => ["Gesamtbetrag 119,00 EUR\nZahlbetrag 116,62 EUR", null, null],
			'Restbetrag nach Anzahlung' => ["Gesamtbetrag 119,00\nNoch zu zahlen 50,00", null, null],
			// Fremdwährung wird gemeldet, nicht als Vereinswährung ausgegeben
			'Dollarzeichen und USD' => ['Total: $20.00 USD', 2000, 'USD'],
			'USD vor dem Betrag' => ['Amount due: USD 119.00', 11900, 'USD'],
			'Pfund' => ['Total £19.99', 1999, 'GBP'],
			'Franken als Fr.' => ['Total Fr. 50.00', 5000, 'CHF'],
			'CHF' => ['Total CHF 50.00', 5000, 'CHF'],
			'kanadische Dollar als Code' => ['Total CAD 119.00', 11900, 'CAD'],
			'kanadische Dollar als C$' => ['Total C$ 119.00', 11900, 'CAD'],
			'US$' => ['Total US$ 119.00', 11900, 'USD'],
			'Dollarzeichen direkt hinter dem Betrag' => ['Total 20.00$', 2000, 'USD'],
			'EUR direkt hinter dem Betrag' => ['Summe brutto 119,00EUR', 11900, 'EUR'],
			'schwedische Kronen' => ['Summe brutto 119,00 SEK', 11900, 'SEK'],
			'widersprüchliche Währungszeichen' => ['Total € 50,00 USD', null, null],
			'Summen in verschiedenen Währungen' => ["Total 50.00 EUR\nAmount due 50.00 USD", null, null],
			// Negative Beträge: Gutschrift oder Erstattung, nie positiv ausgeben
			'Minuszeichen' => ['Gesamtbetrag: -119,00 EUR', null, null],
			'typografisches Minus' => ["Gesamtbetrag: \u{2212}119,00 EUR", null, null],
			'Minus hinter dem Betrag' => ['Gesamtbetrag 119,00- EUR', null, null],
			'Betrag in Klammern' => ['Gesamtbetrag (119,00) EUR', null, null],
			'negative Summe neben positiver' => ["Gesamtbetrag -119,00\nZahlbetrag 119,00", null, null],
		];
	}

	#[DataProvider('summenProvider')]
	public function testSumme(string $text, ?int $cents, ?string $currency): void {
		$this->assertSame($cents, ReceiptTextFields::total($text));
		$expected = $cents === null ? null : ['cents' => $cents, 'currency' => $currency];
		$this->assertSame($expected, ReceiptTextFields::totalWithCurrency($text));
	}

	/** @return array<string, array{string, ?string}> */
	public static function datumProvider(): array {
		return [
			'Bestelldatum vor Rechnungsdatum' => ["Order date: 01.10.2026\nInvoice date: 20.10.2026", '2026-10-20'],
			'Fälligkeit vor Rechnungsdatum' => ["Due date: 20.11.2026\nInvoice date: 20.10.2026", '2026-10-20'],
			'Datum der Bestellung vor Rechnungsdatum' => ["Datum der Bestellung: 01.10.2026\nRechnungsdatum: 20.10.2026", '2026-10-20'],
			'Liefer-Datum vor Rechnungsdatum' => ["Liefer-Datum 01.10.2026\nRechnungsdatum 20.10.2026", '2026-10-20'],
			'Rechnungsdatum in der Zukunft, Lieferdatum davor' => ["Rechnungsdatum: 15.01.2027\nLieferdatum 01.12.2026", null],
			'Versionsnummer ist kein Datum' => ['Version 1.12.25 der Software', null],
			'nur ein Lieferdatum' => ['Liefer-Datum 01.10.2026', null],
			'nur Datum der Bestellung' => ['Datum der Bestellung: 01.10.2026', null],
			'nur ein Bestelldatum' => ['Order date: 01.10.2026', null],
			'nur ein Fälligkeitsdatum' => ['Fälligkeitsdatum 20.11.2026', null],
			'zahlbar bis zum' => ['Datum: bis zum 20.11.2026', null],
			'schlichtes Datum' => ['Datum: 20.10.2026', '2026-10-20'],
			'schlichtes Date' => ['Date 2026-10-20', '2026-10-20'],
			'Belegdatum' => ['Belegdatum 20.10.2026', '2026-10-20'],
			'zwei verschiedene Rechnungsdaten' => ["Rechnungsdatum 20.10.2026\nRechnungsdatum 21.10.2026", null],
			'Rechnungsdatum älter als 10 Jahre, einziges Datum daneben' => ["Rechnungsdatum 20.10.2015\nKassenbon 20.10.2026", null],
			'einziges Datum mit zweistelligem Jahr' => ['Kassenbon 20.10.26 14:31', null],
			'einziges gültiges Datum neben einem verworfenen' => ['Kassenbon 20.10.2026, Garantie bis 20.10.2040', null],
		];
	}

	#[DataProvider('datumProvider')]
	public function testDatumTabelle(string $text, ?string $expected): void {
		$this->assertSame($expected, ReceiptTextFields::date($text, new \DateTimeImmutable('2026-12-12')));
	}

	/** @return array<string, array{string, ?string}> */
	public static function rechnungsnummerProvider(): array {
		return [
			'Tabellenkopf' => ['Rechnungsnummer Datum Kundennummer', null],
			'Satz mit „an“' => ['Bitte geben Sie bei Zahlung die Rechnungsnummer an.', null],
			'Satz mit „bitte“' => ['Ihre Rechnungsnummer bitte angeben', null],
			'Präfix mit Leerzeichen' => ['Rechnungsnr.: RE 2026 4711', null],
			'Datum statt Nummer' => ['Rechnungsnummer: 20.10.2026', null],
			'erster Treffer leer, zweiter gültig' => ["Rechnungsnummer Datum Kundennummer\nRechnungsnummer: R-2026-4711", 'R-2026-4711'],
		];
	}

	#[DataProvider('rechnungsnummerProvider')]
	public function testRechnungsnummerTabelle(string $text, ?string $expected): void {
		$this->assertSame($expected, ReceiptTextFields::invoiceNo($text));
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
		$this->assertSame(60, strlen((string)ReceiptTextFields::invoiceNo('Rechnungsnummer: ' . str_repeat('A1', 40))));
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
