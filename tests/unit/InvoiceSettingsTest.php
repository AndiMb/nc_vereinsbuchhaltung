<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Invoice;
use OCA\Vereinsbuchhaltung\Service\FolderPathValidator;
use OCA\Vereinsbuchhaltung\Service\InvoiceSettings;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Einstellungen des Rechnungsmoduls: Standardwerte, Prüfregeln und die
 * Pflichtangaben des Ausstellers (§ 14 Abs. 4 Nr. 1 und 2 UStG).
 */
class InvoiceSettingsTest extends TestCase {

	/** @var array<string, string> */
	private array $store = [];

	private function resetStore(): void {
		$this->store = [];
	}

	private function settings(): InvoiceSettings {
		$this->resetStore();
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = '') => $this->store[$key] ?? $default);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->store[$key]);
		});
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []) => vsprintf($text, (array)$params));
		return new InvoiceSettings($config, new FolderPathValidator($l10n), $l10n);
	}

	public function testStandardwerte(): void {
		$s = $this->settings();

		$this->assertFalse($s->isActive());
		$this->assertSame(Invoice::TAX_SMALL_BUSINESS, $s->taxMode());
		$this->assertSame(14, $s->defaultDueDays());
		$this->assertSame('Vereinsbuchhaltung/Rechnungen', $s->folder());
		$this->assertNull($s->accountId());
		$this->assertSame('DE', $s->issuer()['country']);
	}

	public function testFehlendeAusstellerangabenWerdenBenannt(): void {
		$s = $this->settings();

		$this->assertSame(
			['club_name', 'club_street', 'club_postal_code', 'club_city', 'club_tax_number'],
			array_keys($s->missingIssuerFields()),
		);

		$this->store['club_name'] = 'TSV Beispiel e. V.';
		$s->update([
			'club_street' => 'Hauptstr. 1',
			'club_postal_code' => '12345',
			'club_city' => 'Beispielstadt',
			'club_tax_number' => '12/345/67890',
		]);
		$this->assertSame([], $s->missingIssuerFields());
	}

	public function testUstIdErsetztSteuernummer(): void {
		$s = $this->settings();
		$this->store['club_name'] = 'Verein';
		$s->update(['club_street' => 'a', 'club_postal_code' => '1', 'club_city' => 'b', 'club_vat_id' => 'de 123456789']);

		$this->assertSame([], $s->missingIssuerFields());
		$this->assertSame('DE123456789', $s->issuer()['vatId']);
	}

	public function testGemeinnuetzigkeitsHinweisIstOptionalUndWirdGespeichert(): void {
		$s = $this->settings();
		$this->assertSame('', $s->issuer()['nonprofitNote']);

		$s->update(['club_nonprofit_note' => '  Als gemeinnützig anerkannt, Finanzamt Beispielstadt.  ']);

		$this->assertSame('Als gemeinnützig anerkannt, Finanzamt Beispielstadt.', $s->issuer()['nonprofitNote']);
	}

	// #238: Ein langer Vereinsname bekommt eine Fassung für Rechnungen, ein
	// eigener Kontoinhaber hält den GiroCode unter 70 Zeichen.

	public function testNameAufRechnungenErsetztDenVereinsnamen(): void {
		$s = $this->settings();
		$this->store['club_name'] = 'Förderverein';
		$this->assertSame('Förderverein', $s->issuer()['name']);

		$s->update(['club_invoice_name' => '  Förderverein der Freiwilligen Feuerwehr Musterstadt e. V.  ']);

		$this->assertSame('Förderverein der Freiwilligen Feuerwehr Musterstadt e. V.', $s->issuer()['name']);
		$this->assertSame('Förderverein der Freiwilligen Feuerwehr Musterstadt e. V.', $s->all()['club_invoice_name']);
	}

	public function testKontoinhaberFaelltAufDenNamenAufRechnungenZurueck(): void {
		$s = $this->settings();
		$this->store['club_name'] = 'TSV Beispiel e. V.';
		$this->assertSame('TSV Beispiel e. V.', $s->accountHolder());

		$s->update(['club_invoice_name' => 'Turn- und Sportverein Beispiel e. V.']);
		$this->assertSame('Turn- und Sportverein Beispiel e. V.', $s->accountHolder());

		$s->update(['club_account_holder' => 'TSV Beispiel']);
		$this->assertSame('TSV Beispiel', $s->accountHolder());
		$this->assertSame('TSV Beispiel', $s->all()['club_account_holder']);
	}

	public function testOhneNamenAufRechnungenFehltDerVereinsnameWeiterhin(): void {
		$s = $this->settings();
		$s->update(['club_invoice_name' => 'Verein auf Rechnungen']);

		$this->assertArrayNotHasKey('club_name', $s->missingIssuerFields());
	}

	public function testSteuerModusWirdGespeichertUndUnbekannteWerdenAbgelehnt(): void {
		$s = $this->settings();

		$this->assertNull($s->update(['invoice_tax_mode' => Invoice::TAX_REGULAR]));
		$this->assertSame(Invoice::TAX_REGULAR, $s->taxMode());
		$this->assertNull($s->update(['invoice_tax_mode' => Invoice::TAX_EXEMPT]));
		$this->assertSame(Invoice::TAX_EXEMPT, $s->taxMode());
		$this->assertNotNull($s->update(['invoice_tax_mode' => 'frei erfunden']));
		$this->assertSame(Invoice::TAX_EXEMPT, $s->taxMode());
	}

	public function testVorgabeSaetzeUndUmsatzsteuerkonten(): void {
		$s = $this->settings();

		$this->assertSame(['zweckbetrieb' => 700, 'wirtschaftlich' => 1900], $s->defaultRates());
		$this->assertNull($s->vatAccountId(1900));
		$s->setVatAccountId(InvoiceSettings::SETTING_VAT_ACCOUNT_19, 31);
		$s->setVatAccountId(InvoiceSettings::SETTING_VAT_ACCOUNT_7, 32);
		$this->assertSame(31, $s->vatAccountId(1900));
		$this->assertSame(32, $s->vatAccountId(700));
		$this->assertNull($s->vatAccountId(1600), 'Für andere Sätze gibt es kein Konto.');
		$s->setVatAccountId(InvoiceSettings::SETTING_VAT_ACCOUNT_19, null);
		$this->assertNull($s->vatAccountId(1900));

		$this->assertNull($s->update(['invoice_rate_zweckbetrieb' => 0, 'invoice_rate_wirtschaftlich' => 700]));
		$this->assertSame(['zweckbetrieb' => 0, 'wirtschaftlich' => 700], $s->defaultRates());
		$this->assertNotNull($s->update(['invoice_rate_wirtschaftlich' => 1600]));
	}

	public function testFehlerSchreibtNichts(): void {
		$s = $this->settings();

		$error = $s->update(['club_city' => 'Ort', 'invoice_default_due_days' => 9999]);

		$this->assertNotNull($error);
		$this->assertSame('', $s->issuer()['city'], 'Eine fehlerhafte Anfrage hinterlässt keine halbe Änderung.');
	}

	/** @dataProvider ungueltigeEingaben */
	public function testUngueltigeEingabenWerdenAbgelehnt(array $params): void {
		$this->assertNotNull($this->settings()->update($params));
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function ungueltigeEingaben(): array {
		return [
			'Land dreistellig' => [['club_country' => 'DEU']],
			'E-Mail kaputt' => [['club_email' => 'kein-mail']],
			'Vorstands-E-Mail kaputt' => [['invoice_board_email' => 'kein-mail']],
			'USt-IdNr. kaputt' => [['club_vat_id' => '12']],
			'BIC kaputt' => [['invoice_bic' => 'ABC']],
			'Zahlungsziel negativ' => [['invoice_default_due_days' => -1]],
			'Zahlungsziel negativ ab Rechnungsdatum' => [['invoice_default_due_days' => -3, 'invoice_due_basis' => 'issue']],
			'Zahlungsziel zu weit vor der Leistung' => [['invoice_default_due_days' => -366, 'invoice_due_basis' => 'delivery']],
			'Bezug des Zahlungsziels unbekannt' => [['invoice_due_basis' => 'irgendwann']],
			'Bezug der Rechnungsnummer unbekannt' => [['invoice_number_basis' => 'irgendwann']],
			'Pfad mit ..' => [['invoice_folder' => 'a/../b']],
			'Name auf Rechnungen zu lang' => [['club_invoice_name' => str_repeat('x', 201)]],
			'Kontoinhaber länger als im GiroCode erlaubt' => [['club_account_holder' => str_repeat('x', 71)]],
		];
	}

	public function testRechnungsnummerNachLeistungsdatum(): void {
		$s = $this->settings();

		$this->assertSame('issue', $s->numberBasis());
		$this->assertSame('issue', $s->all()['invoice_number_basis']);
		$this->assertNull($s->update(['invoice_number_basis' => 'delivery']));
		$this->assertSame('delivery', $s->numberBasis());
		$this->assertSame('delivery', $s->all()['invoice_number_basis']);
	}

	public function testZahlungszielAbLeistungsdatumDarfNegativSein(): void {
		$s = $this->settings();

		$this->assertSame('issue', $s->dueBasis());
		$this->assertNull($s->update(['invoice_default_due_days' => -3, 'invoice_due_basis' => 'delivery']));
		$this->assertSame('delivery', $s->dueBasis());
		$this->assertSame(-3, $s->defaultDueDays());
		$this->assertSame('delivery', $s->all()['invoice_due_basis']);

		// Zurück auf das Rechnungsdatum geht nur mit einer Frist, die dazu passt.
		$this->assertNotNull($s->update(['invoice_due_basis' => 'issue']));
		$this->assertSame('delivery', $s->dueBasis(), 'Ein abgelehnter Wechsel schreibt nichts.');
		$this->assertNull($s->update(['invoice_default_due_days' => 10, 'invoice_due_basis' => 'issue']));
		$this->assertSame(10, $s->defaultDueDays());
	}

	public function testKopieAnDenVorstandBrauchtEineGueltigeAdresse(): void {
		$s = $this->settings();

		$this->assertNull($s->boardEmail());
		$this->assertFalse($s->dunningCopyBoard(), 'Ab Werk bekommt der Vorstand keine Kopie.');

		$this->assertNull($s->update(['invoice_board_email' => ' vorstand@verein.example ', 'invoice_dunning_copy_board' => '1']));

		$this->assertSame('vorstand@verein.example', $s->boardEmail());
		$this->assertTrue($s->dunningCopyBoard());
		$all = $s->all();
		$this->assertSame('vorstand@verein.example', $all['invoice_board_email']);
		$this->assertTrue($all['invoice_dunning_copy_board']);

		$this->assertNull($s->update(['invoice_dunning_copy_board' => '0']));
		$this->assertFalse($s->dunningCopyBoard());
		$this->assertSame('vorstand@verein.example', $s->boardEmail(), 'Die Adresse gilt auch ohne Kopie der Mahnmails, für den Versand von Rechnungen.');

		$this->assertNull($s->update(['invoice_board_email' => '']));
		$this->assertNull($s->boardEmail(), 'Eine leere Adresse löscht die Kopie-Adresse.');
	}

	public function testBicUndLandWerdenNormalisiert(): void {
		$s = $this->settings();

		$this->assertNull($s->update(['invoice_bic' => 'genodef1 abc', 'club_country' => 'de']));

		$this->assertSame('GENODEF1ABC', $s->bic());
		$this->assertSame('DE', $s->issuer()['country']);
	}

	public function testAllEnthältFehlendeAngabenFürDieOberfläche(): void {
		$all = $this->settings()->all();

		$this->assertFalse($all['invoice_module_active']);
		$this->assertContains('club_tax_number', $all['invoice_missing_issuer_fields']);
	}
}
