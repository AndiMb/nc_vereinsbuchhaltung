<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Invoice;

use OCP\IL10N;

/**
 * Zeichnet Zahlteil und Empfangsschein der Schweizer QR-Rechnung (Issue #425)
 * an den unteren Rand der aktuellen Seite: 210 × 105 mm, links der
 * Empfangsschein (62 mm), rechts der Zahlteil (148 mm).
 *
 * Maße, Schriftgrössen und Beschriftungen folgen den „Swiss Implementation
 * Guidelines QR-bill“ (v2.4) und dem „Style Guide QR-bill“ (v1.1) von SIX:
 * 5 mm Rand, Titel 11 pt fett; Empfangsschein Überschriften 6 pt fett und
 * Werte 8 pt (Zeilenabstand 9 pt); Zahlteil 8 pt fett und 10 pt
 * (Zeilenabstand 11 pt); Swiss QR Code 46 × 46 mm, Fehlerkorrektur M, mit dem
 * Schweizer Kreuz (7 × 7 mm) in der Mitte. Der Code ist wie der GiroCode eine
 * Vektorgrafik und damit PDF/A-tauglich.
 *
 * Als Schrift lässt SIX nur Arial, Frutiger, Helvetica und Liberation Sans zu.
 * Die App liefert Liberation Sans mit (resources/fonts/liberation, SIL Open
 * Font License) – eingebettet, wie PDF/A es verlangt. TCPDF braucht die
 * Schrift in seinem eigenen Format; das entsteht beim ersten Gebrauch einmal
 * im Temp-Verzeichnis. Gelingt das nicht, steht der Zahlteil in der Schrift
 * der Rechnung: der Code bleibt derselbe und lässt sich scannen.
 */
final class SwissQrBillSlip {

	/** Höhe von Zahlteil und Empfangsschein in mm. */
	public const HEIGHT = 105.0;

	private const FONT = 'liberationsans';
	private const FALLBACK_FONT = 'dejavusans';
	private const RECEIPT_WIDTH = 62.0;
	private const MARGIN = 5.0;
	private const PT = 25.4 / 72;

	/** @var array{'': string, B: string}|null|false Schriftdateien; false = noch nicht ermittelt */
	private static array|null|false $fontFiles = false;

	public function __construct(
		private ?IL10N $l10n = null,
	) {
	}

	/** Zeichnet an den unteren Seitenrand; Schrift, Farben und Umbruch des Dokuments stehen danach wie zuvor. */
	public function draw(\TCPDF $pdf, SwissQrBill $bill): void {
		$paddings = $pdf->getCellPaddings();
		$ratio = $pdf->getCellHeightRatio();
		$breakMargin = $pdf->getBreakMargin();
		$autoBreak = $pdf->getAutoPageBreak();
		$family = $pdf->getFontFamily();
		$style = $pdf->getFontStyle();
		$size = $pdf->getFontSizePt();
		$y = $pdf->GetY();

		$pdf->SetAutoPageBreak(false);
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetDrawColor(0, 0, 0);

		$top = $pdf->getPageHeight() - self::HEIGHT;
		$this->separation($pdf, $top);
		$this->receipt($pdf, $bill, $top);
		$this->paymentPart($pdf, $bill, $top);

		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		$pdf->setCellHeightRatio($ratio);
		$pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);
		$pdf->SetFont($family, $style, $size, '', true);
		$pdf->SetAutoPageBreak($autoBreak, $breakMargin);
		$pdf->SetY($y);
	}

	/** Trennlinien mit der Aufforderung zum Abtrennen: im PDF ersetzt sie die Perforation. */
	private function separation(\TCPDF $pdf, float $top): void {
		$pdf->SetLineStyle(['width' => 0.15, 'dash' => '1,1', 'color' => [0, 0, 0]]);
		$pdf->Line(0, $top, $pdf->getPageWidth(), $top);
		$pdf->Line(self::RECEIPT_WIDTH, $top, self::RECEIPT_WIDTH, $top + self::HEIGHT);
		$pdf->SetLineStyle(['width' => 0.15, 'dash' => 0, 'color' => [0, 0, 0]]);
		$this->text($pdf, 0, $top - 4, $pdf->getPageWidth(), $this->msg('Vor der Einzahlung abzutrennen'), '', 7, 8, 'C');
	}

	private function receipt(\TCPDF $pdf, SwissQrBill $bill, float $top): void {
		$x = self::MARGIN;
		$width = self::RECEIPT_WIDTH - 2 * self::MARGIN;
		$this->text($pdf, $x, $top + 5, $width, $this->msg('Empfangsschein'), 'B', 11, 11);

		$y = $top + 12;
		$y = $this->block($pdf, $x, $y, $width, $this->msg('Konto / Zahlbar an'), [$bill->printedIban(), ...SwissQrBill::addressLines($bill->creditor)], 6, 8, 9);
		if ($bill->printedReference() !== '') {
			$y = $this->block($pdf, $x, $y, $width, $this->msg('Referenz'), [$bill->printedReference()], 6, 8, 9);
		}
		if ($bill->debtor !== null) {
			$this->block($pdf, $x, $y, $width, $this->msg('Zahlbar durch'), SwissQrBill::addressLines($bill->debtor), 6, 8, 9);
		} else {
			$y = $this->text($pdf, $x, $y, $width, $this->msg('Zahlbar durch (Name/Adresse)'), 'B', 6, 9);
			$this->corners($pdf, $x, $y + 0.5, 52, 20);
		}

		$this->text($pdf, $x, $top + 68, 12, $this->msg('Währung'), 'B', 6, 9);
		$this->text($pdf, $x + 12, $top + 68, $width - 12, $this->msg('Betrag'), 'B', 6, 9);
		$this->text($pdf, $x, $top + 68 + 9 * self::PT, 12, $bill->currency, '', 8, 11);
		$this->text($pdf, $x + 12, $top + 68 + 9 * self::PT, $width - 12, $bill->printedAmount(), '', 8, 11);

		$this->text($pdf, $x, $top + 82, $width, $this->msg('Annahmestelle'), 'B', 6, 9, 'R');
	}

	private function paymentPart(\TCPDF $pdf, SwissQrBill $bill, float $top): void {
		$x = self::RECEIPT_WIDTH + self::MARGIN;
		$this->text($pdf, $x, $top + 5, 46, $this->msg('Zahlteil'), 'B', 11, 11);
		$this->qrCode($pdf, $bill, $x, $top + 17);

		$this->text($pdf, $x, $top + 68, 14, $this->msg('Währung'), 'B', 8, 11);
		$this->text($pdf, $x + 14, $top + 68, 32, $this->msg('Betrag'), 'B', 8, 11);
		$this->text($pdf, $x, $top + 68 + 11 * self::PT, 14, $bill->currency, '', 10, 13);
		$this->text($pdf, $x + 14, $top + 68 + 11 * self::PT, 37, $bill->printedAmount(), '', 10, 13);

		$x = 118.0;
		$width = 87.0;
		$y = $top + 5;
		$y = $this->block($pdf, $x, $y, $width, $this->msg('Konto / Zahlbar an'), [$bill->printedIban(), ...SwissQrBill::addressLines($bill->creditor)], 8, 10, 11);
		if ($bill->printedReference() !== '') {
			$y = $this->block($pdf, $x, $y, $width, $this->msg('Referenz'), [$bill->printedReference()], 8, 10, 11);
		}
		if ($bill->message !== '') {
			$y = $this->block($pdf, $x, $y, $width, $this->msg('Zusätzliche Informationen'), [$bill->message], 8, 10, 11);
		}
		if ($bill->debtor !== null) {
			$this->block($pdf, $x, $y, $width, $this->msg('Zahlbar durch'), SwissQrBill::addressLines($bill->debtor), 8, 10, 11);
		} else {
			$y = $this->text($pdf, $x, $y, $width, $this->msg('Zahlbar durch (Name/Adresse)'), 'B', 8, 11);
			$this->corners($pdf, $x, $y + 0.5, 65, 25);
		}
	}

	/** Swiss QR Code, 46 × 46 mm, mit dem Schweizer Kreuz darüber. */
	private function qrCode(\TCPDF $pdf, SwissQrBill $bill, float $x, float $y): void {
		$size = 46.0;
		$pdf->write2DBarcode($bill->payload(), 'QRCODE,M', $x, $y, $size, $size, ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false], 'N');

		// Weisses Feld 7 × 7 mm, darin ein schwarzes Quadrat mit 0,5 mm Rand und
		// das weisse Kreuz (Balken 7/6 mm breit, 35/9 mm lang) – Maße der SIX-Vorlage.
		$cx = $x + $size / 2;
		$cy = $y + $size / 2;
		$bar = 7 / 6;
		$length = 35 / 9;
		$pdf->Rect($cx - 3.5, $cy - 3.5, 7, 7, 'F', [], [255, 255, 255]);
		$pdf->Rect($cx - 3, $cy - 3, 6, 6, 'F', [], [0, 0, 0]);
		$pdf->Rect($cx - $bar / 2, $cy - $length / 2, $bar, $length, 'F', [], [255, 255, 255]);
		$pdf->Rect($cx - $length / 2, $cy - $bar / 2, $length, $bar, 'F', [], [255, 255, 255]);
	}

	/**
	 * Überschrift mit ihren Werten und einer Leerzeile danach.
	 *
	 * @param list<string> $values
	 * @return float y unter dem Block
	 */
	private function block(\TCPDF $pdf, float $x, float $y, float $width, string $heading, array $values, float $headingPt, float $valuePt, float $leadPt): float {
		$y = $this->text($pdf, $x, $y, $width, $heading, 'B', $headingPt, $leadPt);
		foreach ($values as $value) {
			$y = $this->text($pdf, $x, $y, $width, $value, '', $valuePt, $leadPt);
		}
		return $y + $leadPt * self::PT;
	}

	/** @return float y unter dem Text */
	private function text(\TCPDF $pdf, float $x, float $y, float $width, string $text, string $style, float $sizePt, float $leadPt, string $align = 'L'): float {
		$files = self::fontFiles();
		if ($files !== null) {
			$pdf->SetFont(self::FONT, $style, $sizePt, $files[$style], true);
		} else {
			$pdf->SetFont(self::FALLBACK_FONT, $style, $sizePt, '', true);
		}
		$pdf->setCellHeightRatio($leadPt / $sizePt);
		$pdf->MultiCell($width, 0, $text, 0, $align, false, 1, $x, $y, true, 0, false, true, 0, 'T', false);
		return $pdf->GetY();
	}

	/** Eckmarken eines Feldes zum Ausfüllen: Winkel von 3 mm, Linie 0,75 pt. */
	private function corners(\TCPDF $pdf, float $x, float $y, float $width, float $height): void {
		$pdf->SetLineStyle(['width' => 0.75 * self::PT, 'dash' => 0, 'color' => [0, 0, 0]]);
		$mark = 3.0;
		foreach ([[$x, $y, 1, 1], [$x + $width, $y, -1, 1], [$x, $y + $height, 1, -1], [$x + $width, $y + $height, -1, -1]] as [$cx, $cy, $dx, $dy]) {
			$pdf->Line($cx, $cy, $cx + $dx * $mark, $cy);
			$pdf->Line($cx, $cy, $cx, $cy + $dy * $mark);
		}
	}

	/**
	 * Liberation Sans im TCPDF-Format: Pfade der Schriftdefinitionen für normal
	 * und fett, oder null, wenn sie sich nicht erzeugen lassen.
	 *
	 * @return array{'': string, B: string}|null
	 */
	public static function fontFiles(): ?array {
		if (self::$fontFiles !== false) {
			return self::$fontFiles;
		}
		$source = dirname(__DIR__, 3) . '/resources/fonts/liberation';
		$regular = $source . '/LiberationSans-Regular.ttf';
		$bold = $source . '/LiberationSans-Bold.ttf';
		if (!is_file($regular) || !is_file($bold) || !class_exists(\TCPDF_FONTS::class)) {
			return self::$fontFiles = null;
		}
		// Je Quelldatei-Stand ein Verzeichnis: eine neue App-Version mit anderer Schrift nimmt nicht die alte.
		$dir = rtrim(sys_get_temp_dir(), '/\\') . '/vbh-qrbill-fonts-' . substr(sha1($regular . filesize($regular) . filesize($bold)), 0, 12);
		$files = ['' => $dir . '/liberationsans.php', 'B' => $dir . '/liberationsansb.php'];
		if (!is_file($files['']) || !is_file($files['B'])) {
			// Erst in ein eigenes Verzeichnis, dann umbenennen: ein zweiter Request sieht nie halbe Dateien.
			$work = $dir . '-' . bin2hex(random_bytes(4));
			if (!@mkdir($work, 0700, true)) {
				return self::$fontFiles = null;
			}
			$ok = \TCPDF_FONTS::addTTFfont($regular, 'TrueTypeUnicode', '', 32, $work . '/') !== false
				&& \TCPDF_FONTS::addTTFfont($bold, 'TrueTypeUnicode', '', 32, $work . '/') !== false;
			if (!$ok || (!@rename($work, $dir) && !is_file($files['']))) {
				self::removeDir($work);
				return self::$fontFiles = null;
			}
			self::removeDir($work);
		}
		return self::$fontFiles = is_file($files['']) && is_file($files['B']) ? $files : null;
	}

	private static function removeDir(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}
		foreach (glob($dir . '/*') ?: [] as $file) {
			@unlink($file);
		}
		@rmdir($dir);
	}

	private function msg(string $text): string {
		return $this->l10n !== null ? $this->l10n->t($text) : $text;
	}
}
