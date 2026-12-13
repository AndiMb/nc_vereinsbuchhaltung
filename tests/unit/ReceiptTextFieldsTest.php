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
			// Zwischen Schlüsselwort und Betrag nur bekannte Füllwörter
			'Total before tax' => ['Total before tax 100.00', null, null],
			'Total paid, dann Balance due' => ["Total paid 50.00\nBalance due 69.00", null, null],
			'Total weight mit Einheit' => ['Total weight 2.50 kg', null, null],
			'Gesamtbetrag inkl. MwSt.' => ['Gesamtbetrag inkl. MwSt. 119,00 €', 11900, 'EUR'],
			'Total incl. VAT' => ['Total incl. VAT 119.00', 11900, null],
			'TOTAL EUR' => ['TOTAL EUR 89,90', 8990, 'EUR'],
			'Total mit englischer Tausendertrennung' => ['Total 1,234.56 EUR', 123456, 'EUR'],
			'Total excl. tax' => ['Total excl. tax 100.00', null, null],
			'Zwischensumme vor Gesamtbetrag' => ["Zwischensumme 100,00\nGesamtbetrag 119,00 €", 11900, 'EUR'],
			'Total amount due' => ['Total amount due 119.00 EUR', 11900, 'EUR'],
			'Total due' => ['Total due 119.00', 11900, null],
			'Rechnungsbetrag zahlbar bis' => ['Rechnungsbetrag zahlbar bis 20.12.2026: 119,00 €', 11900, 'EUR'],
			'Gesamtbetrag mit Positionszahl' => ['Gesamtbetrag 3 Positionen 119,00', null, null],
			'Gesamtbetrag Versand' => ['Gesamtbetrag Versand 4,90', null, null],
			'Einheit direkt hinter dem Betrag' => ['Total 2.50 kg', null, null],
			'Stück hinter dem Betrag' => ['Gesamtsumme 12,00 Stück', null, null],
			'netto hinter dem Betrag' => ['Gesamtbetrag 119,00 NETTO', null, null],
			'Gesamtbetrag in Euro' => ['Gesamtbetrag 119,00 Euro', 11900, 'EUR'],
			// Währung nur direkt am Betrag; unbekannte Angabe dort → kein Betrag
			'Złoty' => ['Gesamtbetrag 119,00 zł', null, null],
			'Kronen als kr' => ['Gesamtbetrag 119,00 kr', null, null],
			'Real als R$' => ['Total R$ 119,00', null, null],
			'Yen-Zeichen' => ['Grand total ¥ 1200.00', null, null],
			'unbekannter Code' => ['Gesamtbetrag 119,00 XYZ', null, null],
			'Fr. als Wochentag vor dem Datum' => ['Zu zahlen bis Fr. 20.12.2026: 119,00', 11900, null],
			'Fr. als Anrede hinter dem Betrag' => ['Gesamtbetrag 119,00 (Fr. Müller)', 11900, null],
			'Fr. direkt vor dem Betrag' => ['Total Fr. 119.00', 11900, 'CHF'],
			'SFr. direkt vor dem Betrag' => ['Total SFr. 50.00', 5000, 'CHF'],
			'Fr. hinter dem Betrag ist mehrdeutig' => ['Total 119.00 Fr.', null, null],
			// Eine bekannte Währung zwischen Schlüsselwort und Betrag gilt auch mit Satzzeichen dazwischen
			'Code vom Betrag getrennt' => ['Gesamtbetrag in USD: 119,00', 11900, 'USD'],
			'Code in Klammern hinter dem Betrag' => ['Total 119.00 (USD)', 11900, 'USD'],
			'Code in Klammern vor dem Betrag' => ['Total (EUR) 119.00', 11900, 'EUR'],
			'EUR mit Doppelpunkt vor dem Betrag' => ['Gesamtbetrag in EUR: 119,00', 11900, 'EUR'],
			'Gesamtbetrag (EUR)' => ['Gesamtbetrag (EUR) 119,00', 11900, 'EUR'],
			'Total amount payable (EUR)' => ['Total amount payable (EUR): 119.00', 11900, 'EUR'],
			'Gesamtbetrag in Euro mit Doppelpunkt' => ['Gesamtbetrag in Euro: 119,00', 11900, 'EUR'],
			'zwei Codes um einen Betrag' => ['Total EUR 119.00 (USD 130.00)', null, null],
			'Code direkt und anderer Code in Klammern' => ['Gesamtbetrag 119,00 EUR (USD)', null, null],
			'Code abseits hinter dem Betrag' => ['Total 119.00 paid in USD', null, null],
			// Netto-Hinweis hinter der Währung
			'zzgl. MwSt. hinter €' => ['Gesamtbetrag 100,00 € zzgl. MwSt.', null, null],
			'zzgl. Steuersatz hinter EUR' => ['Gesamtbetrag 100,00 EUR zzgl. 19 % MwSt.', null, null],
			'excl. VAT hinter EUR' => ['Total 100.00 EUR excl. VAT', null, null],
			'net hinter USD' => ['Total 100.00 USD net', null, null],
			'inkl. Steuersatz hinter EUR' => ['Gesamtbetrag  119,00 EUR inkl. 19 % MwSt.', 11900, 'EUR'],
			// Zeilenfenster schneidet nie einen Betrag ab
			'Betrag am Fensterende, deutsch' => ['Gesamtbetrag' . str_repeat(' ', 36) . '1.234,56 EUR', null, null],
			'größerer Betrag am Fensterende' => ['Gesamtbetrag' . str_repeat(' ', 35) . '12.345,67 EUR', null, null],
			'Betrag am Fensterende, englisch' => ['Total' . str_repeat(' ', 36) . '1,234.56', null, null],
			'Währung hinter dem Fensterende' => ['Gesamtbetrag' . str_repeat(' ', 31) . '119,00 EUR', 11900, 'EUR'],
			// „Zu zahlender Betrag“
			'Zu zahlender Betrag' => ['Zu zahlender Betrag: 119,00 EUR', 11900, 'EUR'],
			'Zu zahlender Gesamtbetrag' => ['Zu zahlender Gesamtbetrag 119,00 €', 11900, 'EUR'],
			'net in Klammern hinter €' => ['Total 100.00 € (net)', null, null],
			'Code in Klammern hinter dem Betrag, deutsch' => ['Gesamtbetrag 119,00 (EUR)', 11900, 'EUR'],
			'zwei Codes in Klammern vor dem Betrag' => ['Gesamtbetrag (EUR) (USD) 119,00', null, null],
			'zzgl. Versand hinter Code in Klammern' => ['Total 119.00 (USD) zzgl. Versand', null, null],
			// Steuerwort hinter dem Betrag nur nach „inkl.“; „+“ und „plus“ heißen netto
			'+ MwSt. hinter €' => ['Gesamtbetrag 100,00 € + 19 % MwSt.', null, null],
			'plus MwSt. hinter €' => ['Gesamtbetrag 100,00 € plus MwSt.', null, null],
			'ohne MwSt. hinter EUR' => ['Gesamtbetrag 100,00 EUR ohne MwSt.', null, null],
			'exklusive MwSt. hinter €' => ['Gesamtbetrag 100,00 € exklusive MwSt.', null, null],
			'before VAT hinter EUR' => ['Total 100.00 EUR before VAT', null, null],
			'excluding VAT hinter €' => ['Total 100.00 € excluding VAT', null, null],
			'+ VAT hinter EUR' => ['Total 100.00 EUR + VAT', null, null],
			'zzgl. MwSt. hinter dem Zeilenfenster' => ['Gesamtbetrag' . str_repeat(' ', 25) . '100,00 € ab sofort zzgl. MwSt.', null, null],
			'zzgl. gesetzl. MwSt. hinter €' => ['Gesamtbetrag 100,00 € zzgl. gesetzl. MwSt.', null, null],
			'inkl. MwSt. hinter €' => ['Gesamtbetrag 100,00 € inkl. MwSt.', 10000, 'EUR'],
			'inkl. gesetzl. MwSt. hinter €' => ['Gesamtbetrag 119,00 € inkl. gesetzl. MwSt.', 11900, 'EUR'],
			'enthaltene MwSt. hinter EUR' => ['Gesamtbetrag 119,00 EUR enthält 19 % MwSt.', 11900, 'EUR'],
			'Zahlbar bis hinter EUR' => ['Gesamtbetrag 119,00 EUR Zahlbar bis 20.12.2026', 11900, 'EUR'],
			'davon MwSt. mit zweitem Betrag' => ['Gesamtbetrag 119,00 € (davon MwSt. 19,00 €)', null, null],
			'Total paid mit gleichem Betrag' => ['Total 119.00 USD Total paid 119.00 USD', 11900, 'USD'],
			'USt-IdNr. weiter hinten in der Zeile' => ['Gesamtbetrag 119,00 EUR    USt-IdNr. DE123456789', 11900, 'EUR'],
			'VAT ID weiter hinten in der Zeile' => ['Total 119.00 GBP   VAT ID GB123456789', 11900, 'GBP'],
			// Franken in Klammern vor dem Betrag
			'Fr. in Klammern vor dem Betrag' => ['Total (Fr.) 119.00', 11900, 'CHF'],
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
			// „Datum“/„Date“ nur allein stehend
			'Lieferschein-Datum' => ['Lieferschein-Datum: 01.10.2026', null],
			'Auftrags-Datum' => ['Auftrags-Datum 01.10.2026', null],
			'Datum Ihrer Bestellung' => ['Datum Ihrer Bestellung: 01.10.2026', null],
			'Rechnungsdatum ohne Wert, dazu Datum' => ["Rechnungsdatum\n20.10.2026\nDatum: 01.10.2026", null],
			'Rechnungsdatum ohne Wert, dazu Lieferdatum' => ["Rechnungsdatum\n20.10.2026\nLiefer-Datum 01.10.2026", null],
			'Invoice date ohne Wert, dazu Date' => ["Invoice date\n20.10.2026\nDate: 21.10.2026", null],
			'Rechnungs-Datum' => ['Rechnungs-Datum: 20.10.2026', '2026-10-20'],
			'Datum nach mehreren Leerzeichen' => ['Rechnung Nr. 5   Datum: 20.10.2026', '2026-10-20'],
			'Datum nach Komma' => ['Kunden-Nr. 4711, Datum: 20.10.2026', '2026-10-20'],
			'Datum nach Tabulator' => ["Rechnung\tDatum 20.10.2026", '2026-10-20'],
			'Delivery date' => ['Delivery date 01.10.2026', null],
			'Shipping Date' => ['Shipping Date: 01.10.2026', null],
			'Datum der Lieferung' => ['Datum der Lieferung 01.10.2026', null],
			'Date of order' => ['Date of order: 01.10.2026', null],
			'Bestellung Datum' => ['Bestellung Datum 01.10.2026', null],
			'Druckdatum' => ['Druckdatum 01.12.2026', null],
			'Invoice Date vor Due Date' => ["Invoice Date: 20.10.2026\nDue Date: 20.11.2026", '2026-10-20'],
			'Datum und Lieferdatum in einer Zeile' => ['Datum: 20.10.2026 Lieferdatum: 01.10.2026', '2026-10-20'],
			'Bestellnummer direkt vor Datum' => ['Bestell-Nr. 4711 Datum 01.10.2026', null],
			'Rechnungsdatum am Fensterende' => ['Rechnungsdatum' . str_repeat(' ', 32) . '20.10.2026', null],
			'Datum am Fensterende' => ['Datum:' . str_repeat(' ', 31) . '20.10.2026', null],
			'Seitenzahl direkt vor Datum' => ['Seite 1 Datum 20.10.2026', null],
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
			// Ein Wert, der selbst eine Beschriftung ist, zählt nicht
			'Kundennummer statt Rechnungsnummer' => ['Rechnungsnummer Kundennr.12345', null],
			'Rechnungsnummer mit Präfix' => ['Rechnungsnummer: RE-2026-0042', 'RE-2026-0042'],
			'Invoice No. mit Schrägstrichen' => ['Invoice No. INV/2026/0042', 'INV/2026/0042'],
			'Rechnungsnr.' => ['Rechnungsnr. 4711', '4711'],
			'USt-IdNr. statt Rechnungsnummer' => ['Rechnungsnummer USt-IdNr. DE123456789', null],
			'Customer# statt Invoice number' => ['Invoice number Customer#4711', null],
			'Order- statt Invoice no.' => ['Invoice no. Order-4711', null],
			'Seitenzahl statt Nummer' => ['Rechnung Nr. Seite1', null],
			'Art.Nr. statt Nummer' => ['Rechnungs-Nr. Art.Nr.123', null],
			'Telefon statt Belegnummer' => ['Belegnummer Tel.0301234', null],
			'Auftragsnr. zuerst, dann gültige Nummer' => ["Rechnungsnummer Auftragsnr:77\nRechnungsnummer: R-88", 'R-88'],
			'Invoice number nur Ziffern' => ['Invoice number 2026-0042', '2026-0042'],
			'Bestellnummer PO# statt Invoice no.' => ['Invoice no. PO#4711', null],
			'Ref: statt Invoice No.' => ['Invoice No. Ref:4711', null],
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
