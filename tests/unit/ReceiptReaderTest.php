<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\EInvoice\EInvoiceData;
use OCA\Vereinsbuchhaltung\Service\EInvoice\EInvoiceFormat;
use OCA\Vereinsbuchhaltung\Service\EInvoice\InvoiceSuiteEInvoiceWriter;
use OCA\Vereinsbuchhaltung\Service\EpcQrCodeGenerator;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfData;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfRenderer;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptFacts;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptReader;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\EInvoiceFixture;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Belegdatei lesen: Dateiname, PDF-Textebene und eingebettete E-Rechnung.
 */
class ReceiptReaderTest extends TestCase {
	use EInvoiceFixture;

	private function reader(): ReceiptReader {
		return new ReceiptReader(null, static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-10-31'));
	}

	private function textPdf(?string ...$lines): string {
		if (!class_exists(\TCPDF::class)) {
			$this->markTestSkipped('TCPDF fehlt');
		}
		$pdf = new \TCPDF();
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->AddPage();
		$pdf->setCompression(false);
		$pdf->SetFont('helvetica', '', 12);
		foreach ($lines as $line) {
			if ($line !== null) {
				$pdf->Cell(0, 8, $line, 0, 1);
			}
		}
		// TCPDF schreibt je Seite unsichtbar "Powered by TCPDF"; gleich lang durch Leerzeichen ersetzen (Offsets bleiben gültig).
		$marker = '(Powered by TCPDF \(www.tcpdf.org\))';
		return str_replace($marker, '(' . str_repeat(' ', strlen($marker) - 2) . ')', $pdf->Output('', 'S'));
	}

	public function testBildZaehltNurDenDateinamen(): void {
		$facts = $this->reader()->read('RG-28-26.jpg', 'image/jpeg', 1000, static fn () => throw new \LogicException('nicht lesen'));

		$this->assertSame(ReceiptFacts::STATUS_SKIPPED, $facts->status);
		$this->assertSame(ReceiptFacts::SOURCE_NAME, $facts->source);
		$this->assertSame(['2826'], $facts->refs);
		$this->assertSame(['2826'], $facts->nameRefs);
	}

	public function testGrossesPdfWirdNichtGelesen(): void {
		$called = false;
		$facts = $this->reader()->read('RG-2026-4711.pdf', 'application/pdf', 16 * 1024 * 1024, function () use (&$called): string {
			$called = true;
			return '';
		});

		$this->assertFalse($called);
		$this->assertSame(ReceiptFacts::STATUS_SKIPPED, $facts->status);
		$this->assertSame(['20264711'], $facts->refs);
	}

	/** Die gemeldete Größe kann veraltet sein: was größer geliefert wird, wird nicht geparst. */
	public function testGroessererInhaltAlsGemeldetWirdNichtGeparst(): void {
		$facts = $this->reader()->read('RG-2026-4711.pdf', 'application/pdf', 10, static fn (): string => str_repeat('x', ReceiptReader::MAX_PDF_BYTES + 1));

		$this->assertSame(ReceiptFacts::STATUS_SKIPPED, $facts->status);
		$this->assertSame(['20264711'], $facts->refs);
	}

	public function testTextPdfLiefertKerneBetraegeDaten(): void {
		$bytes = $this->textPdf('Rechnung Nr. R-2026-4711', 'Datum 15.10.2026', 'Gesamt 119,00 €');

		$facts = $this->reader()->read('scan.pdf', 'application/pdf', strlen($bytes), static fn () => $bytes);

		$this->assertSame(ReceiptFacts::SOURCE_TEXT, $facts->source);
		$this->assertSame(ReceiptFacts::STATUS_OK, $facts->status);
		$this->assertContains('20264711', $facts->refs);
		$this->assertSame([], $facts->nameRefs);
		$this->assertContains(11900, $facts->amounts);
		$this->assertContains('2026-10-15', $facts->dates);
	}

	public function testPdfOhneTextIstNoText(): void {
		$bytes = $this->textPdf();

		$facts = $this->reader()->read('RG-2026-4711.pdf', 'application/pdf', strlen($bytes), static fn () => $bytes);

		$this->assertSame(ReceiptFacts::STATUS_NO_TEXT, $facts->status);
		$this->assertSame(ReceiptFacts::SOURCE_NAME, $facts->source);
		$this->assertSame(['20264711'], $facts->refs);
	}

	public function testHybridPdfLiefertRechnungsfelder(): void {
		if (!class_exists(\TCPDF::class) || !class_exists(\horstoeko\invoicesuite\InvoiceSuiteDocumentBuilder::class)) {
			$this->markTestSkipped('TCPDF oder horstoeko/invoicesuite fehlt');
		}
		$data = $this->data();
		$writer = new InvoiceSuiteEInvoiceWriter();
		$xml = $writer->buildXml($data, EInvoiceFormat::ZUGFERD);
		$pdfData = new InvoicePdfData($data->invoice, $data->lines, $data->debtor, $data->issuer, $data->bank);
		$pdf = (new InvoicePdfRenderer(new EpcQrCodeGenerator(ClubCurrencyStub::of($this)), ClubClockStub::system(), ClubCurrencyStub::of($this)))->render($pdfData);
		$hybrid = $writer->embedIntoPdf($xml, $pdf, EInvoiceFormat::ZUGFERD);

		$facts = $this->reader()->read('beleg.pdf', 'application/pdf', strlen($hybrid), static fn () => $hybrid);

		$this->assertSame(ReceiptFacts::SOURCE_EINVOICE, $facts->source);
		$this->assertSame(ReceiptFacts::STATUS_OK, $facts->status);
		$this->assertSame('RE-2026-0042', $facts->invoiceNo);
		$this->assertSame($data->invoice->getGrossCents(), $facts->totalCents);
		$this->assertSame('2026-03-05', $facts->issueDate);
		$this->assertSame('TSV Beispiel e. V.', $facts->vendor);
		$this->assertContains('20260042', $facts->refs);
		$this->assertContains($data->invoice->getGrossCents(), $facts->amounts);
		$this->assertContains('2026-03-05', $facts->dates);
	}

	public function testDetailsAusERechnung(): void {
		if (!class_exists(\TCPDF::class) || !class_exists(\horstoeko\invoicesuite\InvoiceSuiteDocumentBuilder::class)) {
			$this->markTestSkipped('TCPDF oder horstoeko/invoicesuite fehlt');
		}
		// Verkäufer „Muster Sport GmbH“, Nr. R-2026-4711, 20.10.2026, brutto 119,00 EUR, 19 % = 19,00
		$base = $this->data(rows: [['name' => 'Kursgebühr', 'qty' => 10000, 'price' => 10000, 'category' => 'S', 'rate' => 1900]]);
		$base->invoice->setNumber('R-2026-4711');
		$base->invoice->setIssueDate('2026-10-20');
		$data = new EInvoiceData($base->invoice, $base->lines, $base->debtor, ['name' => 'Muster Sport GmbH'] + $base->issuer, $base->bank);
		$writer = new InvoiceSuiteEInvoiceWriter();
		$xml = $writer->buildXml($data, EInvoiceFormat::ZUGFERD);
		$pdfData = new InvoicePdfData($data->invoice, $data->lines, $data->debtor, $data->issuer, $data->bank);
		$pdf = (new InvoicePdfRenderer(new EpcQrCodeGenerator(ClubCurrencyStub::of($this)), ClubClockStub::system(), ClubCurrencyStub::of($this)))->render($pdfData);
		$hybrid = $writer->embedIntoPdf($xml, $pdf, EInvoiceFormat::ZUGFERD);

		$d = $this->reader()->readDetails('rechnung.pdf', 'application/pdf', $hybrid);

		$this->assertSame('einvoice', $d->source);
		$this->assertSame(11900, $d->amountCents);
		$this->assertSame('EUR', $d->currency);
		$this->assertSame('2026-10-20', $d->date);
		$this->assertSame('Muster Sport GmbH', $d->vendor);
		$this->assertSame('R-2026-4711', $d->invoiceNo);
		$this->assertSame([['ratePercent' => 19.0, 'cents' => 1900]], $d->vat);
		$this->assertSame('DE02120300000000202051', $d->iban);
		$this->assertSame('380', $d->typeCode);
	}

	public function testDetailsAusText(): void {
		$d = $this->reader()->readDetails('r.pdf', 'application/pdf', $this->textPdf('Rechnungsnummer: 4711', 'Rechnungsdatum: 20.10.2026', 'Gesamtbetrag 119,00 EUR'));

		$this->assertSame('text', $d->source);
		$this->assertSame(11900, $d->amountCents);
		$this->assertSame('EUR', $d->currency);
		$this->assertSame('2026-10-20', $d->date);
		$this->assertSame('4711', $d->invoiceNo);
		$this->assertNull($d->vendor);
		$this->assertSame([], $d->vat);
		$this->assertStringContainsString('Gesamtbetrag', $d->text);
	}

	public function testDetailsAusTextMitFremdwaehrung(): void {
		$d = $this->reader()->readDetails('r.pdf', 'application/pdf', $this->textPdf('Invoice no. INV-9', 'Invoice date: 2026-10-20', 'Amount due: USD 119.00'));

		$this->assertSame(11900, $d->amountCents);
		$this->assertSame('USD', $d->currency);
	}

	public function testDetailsAusTextOhneWaehrungsangabe(): void {
		$d = $this->reader()->readDetails('r.pdf', 'application/pdf', $this->textPdf('Rechnungsnummer: 4711', 'Rechnungsdatum: 20.10.2026', 'Amount due: 42.50'));

		$this->assertSame(4250, $d->amountCents);
		$this->assertNull($d->currency);
	}

	public function testDetailsBildUndKaputtesPdf(): void {
		$this->assertSame('none', $this->reader()->readDetails('foto.jpg', 'image/jpeg', 'x')->source);
		$this->assertSame('none', $this->reader()->readDetails('k.pdf', 'application/pdf', '%PDF-1.4 kaputt')->source);
	}

	public function testKaputteBytesSindUnreadable(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');
		$reader = new ReceiptReader(null, null, $logger);
		$facts = $reader->read('RG-2026-4711.pdf', 'application/pdf', 15, static fn () => '%PDF-1.4 kaputt');

		$this->assertSame(ReceiptFacts::STATUS_UNREADABLE, $facts->status);
		$this->assertSame(['20264711'], $facts->refs);
	}

	public function testFactsLassenSichUmwandeln(): void {
		$facts = new ReceiptFacts('einvoice', 'ok', ['1234'], ['1234'], [11900], ['2026-10-15'], 'R-1234', 11900, '2026-10-15', 'Firma');

		$this->assertEquals($facts, ReceiptFacts::fromArray($facts->toArray()));
	}
}
