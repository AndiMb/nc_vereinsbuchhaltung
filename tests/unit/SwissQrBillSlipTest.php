<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Invoice;
use OCA\Vereinsbuchhaltung\Db\InvoiceLine;
use OCA\Vereinsbuchhaltung\Service\EpcQrCodeGenerator;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfData;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfDocument;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfRenderer;
use OCA\Vereinsbuchhaltung\Service\Invoice\SwissQrBill;
use OCA\Vereinsbuchhaltung\Service\Invoice\SwissQrBillSlip;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use PHPUnit\Framework\TestCase;

/**
 * Zahlteil der Schweizer QR-Rechnung im PDF (Issue #425). Der Text liegt als
 * Glyphennummern vor und lässt sich im Rohstrom nicht suchen (siehe
 * InvoicePdfRendererTest); geprüft werden Schrift, Seitenzahl und
 * Archivkennzeichnung. Mit der Umgebungsvariable VBH_PDF_DUMP=<Ordner> legt
 * der Test die PDFs zur Sichtkontrolle ab.
 */
class SwissQrBillSlipTest extends TestCase {

	private const CH_IBAN = 'CH5800791123000889012';

	protected function setUp(): void {
		if (!class_exists(\TCPDF::class)) {
			$this->markTestSkipped('TCPDF ist nicht installiert (composer install).');
		}
	}

	/** @param array<string, mixed> $o */
	private function data(array $o = []): InvoicePdfData {
		$o += ['lines' => 3, 'country' => 'CH', 'iban' => self::CH_IBAN, 'currency' => 'CHF', 'preview' => false, 'kind' => Invoice::KIND_INVOICE, 'reference' => 'RF97RE20260042', 'debtor' => ['name' => 'Pia Rutschmann', 'street' => 'Marktgasse 28', 'postalCode' => '9400', 'city' => 'Rorschach', 'country' => 'CH'], 'noteFoot' => null];
		$lines = [];
		for ($i = 1; $i <= $o['lines']; $i++) {
			$l = new InvoiceLine();
			$l->setPosition($i);
			$l->setName('Hallenmiete ' . $i);
			$l->setQuantityE4(10000);
			$l->setUnitCode('LS');
			$l->setUnitPriceCents(8925);
			$l->setLineNetCents(8925);
			$lines[] = $l;
		}
		$sign = $o['kind'] === Invoice::KIND_CREDIT ? -1 : 1;
		$inv = new Invoice();
		$inv->setId(1);
		$inv->setKind($o['kind']);
		$inv->setNumber('RE-2026-0042');
		$inv->setIssueDate('2026-03-05');
		$inv->setDeliveryDate('2026-03-01');
		$inv->setDueDate('2026-03-19');
		$inv->setCurrency($o['currency']);
		$inv->setNoteFoot($o['noteFoot']);
		$inv->setNetCents($sign * 8925 * $o['lines']);
		$inv->setGrossCents($sign * 8925 * $o['lines']);
		return new InvoicePdfData(
			$inv,
			$lines,
			$o['debtor'],
			['name' => 'Turnverein Muster', 'street' => 'Bahnhofstrasse 7', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => $o['country'], 'taxNumber' => '', 'vatId' => 'CHE-123.456.789 MWST', 'registerCourt' => '', 'registerNo' => '', 'representatives' => '', 'phone' => '', 'email' => 'kasse@tv-muster.example'],
			['iban' => $o['iban'], 'bic' => '', 'holder' => 'Turnverein Muster'],
			null,
			null,
			$o['preview'],
			$o['reference'],
		);
	}

	private function renderer(string $currency = 'CHF'): InvoicePdfRenderer {
		return new InvoicePdfRenderer(new EpcQrCodeGenerator(ClubCurrencyStub::of($this, $currency)), ClubClockStub::system(), ClubCurrencyStub::of($this, $currency));
	}

	private function pages(string $pdf): int {
		return preg_match_all('#/Type /Page\b(?!s)#', $pdf);
	}

	private function dump(string $name, string $pdf): void {
		$dir = getenv('VBH_PDF_DUMP');
		if (is_string($dir) && $dir !== '' && is_dir($dir)) {
			file_put_contents($dir . '/' . $name . '.pdf', $pdf);
		}
	}

	public function testLiberationSansLiegtBeiUndLaesstSichEinbetten(): void {
		$files = SwissQrBillSlip::fontFiles();
		$this->assertNotNull($files, 'resources/fonts/liberation fehlt oder das Temp-Verzeichnis ist nicht beschreibbar');
		$this->assertFileExists($files['']);
		$this->assertFileExists($files['B']);
	}

	public function testSchweizerRechnungBekommtDenZahlteilAufDerselbenSeiteUndBleibtPdfA(): void {
		$pdf = $this->renderer()->render($this->data(), false);
		$this->dump('ch-rechnung', $pdf);

		$this->assertSame(1, $this->pages($pdf));
		$this->assertStringContainsString('LiberationSans', $pdf);
		$this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);
		$this->assertStringContainsString('<pdfaid:conformance>B</pdfaid:conformance>', $pdf);
		// Jede Schrift ist eingebettet: PDF/A lässt keine Standardschrift ohne Datei zu.
		$this->assertSame(preg_match_all('#/Type /FontDescriptor#', $pdf), preg_match_all('#/FontFile[23]? #', $pdf));
	}

	public function testOhneSchweizerAngabenBleibtDieRechnungWieBisher(): void {
		foreach ([['country' => 'DE'], ['iban' => 'DE02120300000000202051'], ['currency' => 'GBP'], ['kind' => Invoice::KIND_CREDIT]] as $case) {
			$pdf = $this->renderer((string)($case['currency'] ?? 'CHF'))->render($this->data($case), false);
			$this->assertStringNotContainsString('LiberationSans', $pdf, json_encode($case));
		}
	}

	public function testReichtDerPlatzNichtStehtDerZahlteilAufEinerNeuenSeite(): void {
		// 3 Positionen passen über den Zahlteil, 9 nicht mehr: er wandert geschlossen auf Seite 2.
		$pdf = $this->renderer()->render($this->data(['lines' => 9, 'noteFoot' => 'Vielen Dank für Ihre Unterstützung.']), false);
		$this->dump('ch-rechnung-zwei-seiten', $pdf);
		$this->assertSame(2, $this->pages($pdf));
		$this->assertStringContainsString('LiberationSans', $pdf);
	}

	public function testEntwurfMahnungUndEuroMitQrIban(): void {
		$draft = $this->renderer()->render($this->data(['preview' => true, 'debtor' => ['name' => 'Pia Rutschmann']]), false);
		$this->dump('ch-entwurf-ohne-anschrift', $draft);
		$this->assertStringContainsString('LiberationSans', $draft);

		$dunning = $this->renderer()->renderDunning($this->data(), 2, "Sehr geehrte Damen und Herren,\n\nunsere Rechnung ist noch offen.", 5000, '2026-04-20', false);
		$this->dump('ch-mahnung', $dunning);
		$this->assertStringContainsString('LiberationSans', $dunning);
		$this->assertSame(1, $this->pages($dunning));

		$qrIban = $this->renderer()->render($this->data(['iban' => 'CH4431999123000889012', 'reference' => null]), false);
		$this->dump('ch-qr-iban', $qrIban);
		$this->assertStringContainsString('LiberationSans', $qrIban);
		// Eine QR-IBAN gibt es nur in Franken: in Euro bleibt es beim schlichten Zahlungsblock.
		$this->assertStringNotContainsString('LiberationSans', $this->renderer('EUR')->render($this->data(['iban' => 'CH4431999123000889012', 'currency' => 'EUR']), false));
	}

	public function testLangeNamenLaufenNichtInBetragOderUeberDenRand(): void {
		// Namen und Strassen in voller Feldlänge (70 Zeichen), Ort 35, mit und ohne Zahler.
		$long = static fn (string $word, int $length): string => mb_substr(str_repeat($word . ' ', 20), 0, $length);
		$issuer = ['name' => 'x', 'street' => $long('Obere Bahnhofstrasse', 70), 'postalCode' => '8001', 'city' => $long('Zürich', 35), 'country' => 'CH'];
		$bank = ['iban' => 'CH4431999123000889012', 'bic' => '', 'holder' => $long('Turnverein Musterhausen', 70)];
		$debtor = ['name' => $long('Genossenschaft Sportstudio', 70), 'street' => $long('Untere Marktgasse', 70), 'postalCode' => '78462', 'city' => $long('Konstanz', 35), 'country' => 'DE'];

		foreach ([$debtor, ['name' => 'ohne Anschrift']] as $i => $payer) {
			$bill = SwissQrBill::forInvoice($issuer, $bank, $payer, 'CHF', 99999999999, 'RE-2026-0042', null);
			$this->assertNotNull($bill);
			$pdf = new InvoicePdfDocument('P', 'mm', 'A4', true, 'UTF-8', false, 3);
			$pdf->setPrintHeader(false);
			$pdf->setPrintFooter(false);
			$pdf->AddPage();
			$pdf->SetFont('dejavusans', '', 9, '', true);

			$extent = (new SwissQrBillSlip())->draw($pdf, $bill);
			$pages = $pdf->getNumPages();
			$family = $pdf->getFontFamily();
			$this->dump('ch-lange-namen-' . $i, $pdf->Output('', 'S'));

			$this->assertLessThanOrEqual(68.0, $extent['receipt'], 'Empfangsschein: die Angaben enden vor Währung und Betrag');
			$this->assertLessThanOrEqual(90.0, $extent['payment'], 'Zahlteil: die Angaben enden im Angabenfeld');
			$this->assertSame(1, $pages);
			$this->assertSame('dejavusans', $family, 'die Schrift des Dokuments steht danach wie zuvor');
		}
	}
}
