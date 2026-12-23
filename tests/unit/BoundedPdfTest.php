<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\Pdf\BoundedPdf;
use OCA\Vereinsbuchhaltung\Service\Pdf\PdfLimitException;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptFacts;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Präparierte PDFs enden in einer Ausnahme, nicht mit dem Prozess. */
class BoundedPdfTest extends TestCase {

	private const PAGE = '/Type /Page /Parent 2 0 R /MediaBox [0 0 200 200]';
	private const FONT = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

	/** @param list<string> $objects ab Objekt 2; Objekt 1 ist der Katalog */
	private static function pdf(array $objects, string $catalog = ''): string {
		$pdf = "%PDF-1.7\n";
		$offsets = '';
		foreach (['<< /Type /Catalog /Pages 2 0 R ' . $catalog . ' >>', ...$objects] as $i => $body) {
			$offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
			$pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$size = count($objects) + 2;
		return $pdf . "xref\n0 $size\n0000000000 65535 f \n" . $offsets . "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
	}

	private static function stream(string $content, string $entries = ''): string {
		$packed = (string)gzcompress($content, 9);
		return "<< $entries /Filter /FlateDecode /Length " . strlen($packed) . " >>\nstream\n" . $packed . "\nendstream";
	}

	public function testSeitenInReihenfolgeAuchUeberZweiEbenen(): void {
		$page = static fn (int $content): string => '<< ' . self::PAGE . " /Resources << /Font << /F1 5 0 R >> >> /Contents $content 0 R >>";
		$text = static fn (string $s): string => self::stream("BT /F1 12 Tf 10 100 Td ($s) Tj ET");
		$pdf = self::pdf([
			'<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
			'<< /Type /Pages /Parent 2 0 R /Kids [6 0 R] /Count 1 >>',
			$page(8),
			self::FONT,
			$page(7),
			$text('Seite eins'),
			$text('Seite zwei'),
		]);
		$this->assertSame("Seite eins\nSeite zwei", (new BoundedPdf($pdf))->text(1000));
		$this->assertSame('Seite', (new BoundedPdf($pdf))->text(5));
	}

	/** @return array<string, array{0: \Closure(): string}> */
	public static function hostile(): array {
		$onePage = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
		return [
			'mehrfach verwiesener Seitenbaum' => [static function (): string {
				$objects = ['<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>'];
				for ($i = 0; $i < 28; $i++) {
					$kids = $i === 27 ? '59 0 R' : (5 + 2 * $i) . ' 0 R ' . (6 + 2 * $i) . ' 0 R';
					array_push($objects, "<< /Type /Pages /Kids [$kids] /Count 2 >>", "<< /Type /Pages /Kids [$kids] /Count 2 >>");
				}
				return self::pdf([...$objects, '<< ' . self::PAGE . ' >>']);
			}],
			'ineinander verschachtelte Formulare' => [static function () use ($onePage): string {
				$forms = [];
				for ($i = 0; $i < 12; $i++) {
					$forms[] = self::stream("BT ET\n" . str_repeat("/Fm0 Do\n", 20), '/Type /XObject /Subtype /Form /BBox [0 0 9 9] /Resources << /XObject << /Fm0 ' . (6 + $i) . ' 0 R >> >>');
				}
				$last = self::stream('BT ET', '/Type /XObject /Subtype /Form /BBox [0 0 9 9]');
				return self::pdf([$onePage, '<< ' . self::PAGE . ' /Resources << /XObject << /Fm0 5 0 R >> >> /Contents 4 0 R >>', self::stream("/Fm0 Do\n"), ...$forms, $last]);
			}],
			'Inhalt entpackt riesig' => [static fn (): string => self::pdf([$onePage, '<< ' . self::PAGE . ' /Contents 4 0 R >>', self::stream(str_repeat(' ', 100 * 1024 * 1024))])],
		];
	}

	/** @param \Closure(): string $build */
	#[DataProvider('hostile')]
	public function testPraeparierteDateiWirdAbgebrochen(\Closure $build): void {
		$pdf = $build();
		memory_reset_peak_usage();
		$before = memory_get_usage();
		try {
			(new BoundedPdf($pdf, 1.0))->text(1000);
			$this->fail('Grenze erwartet');
		} catch (PdfLimitException) {
			$this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
		}
	}

	/** Der Inhalt mit den meisten Befehlen je Byte, so groß wie erlaubt: er muss noch in den Speicher passen. */
	public function testGroessterErlaubterInhaltPasstInDenSpeicher(): void {
		$pdf = self::pdf(['<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< ' . self::PAGE . ' /Contents 4 0 R >>', self::stream(str_repeat("q\nQ\n", intdiv(BoundedPdf::MAX_STREAM_BYTES, 4)))]);
		memory_reset_peak_usage();
		$before = memory_get_usage();
		$start = microtime(true);
		$this->assertSame('', trim((new BoundedPdf($pdf))->text(1000)));
		$this->assertLessThan(400 * 1024 * 1024, memory_get_peak_usage() - $before);
		$this->assertLessThan(ReceiptReader::MAX_READ_SECONDS, microtime(true) - $start);
	}

	public function testGrosseEingebetteteRechnungWirdNurEinmalUndNichtDoppeltGelesen(): void {
		$objects = [
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< ' . self::PAGE . ' >>',
			'<< /Type /Filespec /F (factur-x.xml) /UF (factur-x.xml) /EF << /F 5 0 R >> >>',
			self::stream(str_repeat(' ', 100 * 1024 * 1024), '/Type /EmbeddedFile'),
		];
		$pdf = self::pdf($objects, '/AF [4 0 R 4 0 R]');
		$start = microtime(true);
		$facts = (new ReceiptReader())->read('r.pdf', 'application/pdf', strlen($pdf), static fn (): string => $pdf);
		$this->assertSame(ReceiptFacts::STATUS_UNREADABLE, $facts->status);
		$this->assertLessThan(5, microtime(true) - $start);

		$objects[3] = self::stream('<x/>', '/Type /EmbeddedFile');
		$this->assertSame(['<x/>'], iterator_to_array((new BoundedPdf(self::pdf($objects, '/AF [4 0 R 4 0 R]')))->attachments(['factur-x.xml'])));
	}
}
