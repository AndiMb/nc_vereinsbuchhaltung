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
 * Schrift in seinem eigenen Format; das entsteht je Request in einem eigenen,
 * frisch angelegten Temp-Ordner (rund 0,1 s). Bewusst kein dauerhafter
 * Zwischenspeicher: TCPDF bindet die Schriftdefinition per include ein, und
 * ein Ordner mit vorhersagbarem Namen im gemeinsamen Temp-Verzeichnis liesse
 * sich von einem anderen Nutzer des Rechners unterschieben. Gelingt die
 * Umwandlung nicht, steht der Zahlteil in der Schrift der Rechnung (mit einer
 * Warnung im Protokoll): der Code bleibt derselbe und lässt sich scannen.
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

	/**
	 * Zeichnet an den unteren Seitenrand; Schrift, Farben und Umbruch des Dokuments stehen danach wie zuvor.
	 *
	 * @return array{receipt: float, payment: float} bis wohin die Angaben reichen, in mm ab Oberkante des
	 *                                               Zahlteils: im Empfangsschein höchstens 68 (dort beginnt
	 *                                               der Betrag), im Zahlteil höchstens 90
	 */
	public function draw(\TCPDF $pdf, SwissQrBill $bill): array {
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
		$extent = [
			'receipt' => $this->receipt($pdf, $bill, $top) - $top,
			'payment' => $this->paymentPart($pdf, $bill, $top) - $top,
		];

		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		$pdf->setCellHeightRatio($ratio);
		$pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);
		$pdf->SetFont($family, $style, $size, '', true);
		$pdf->SetAutoPageBreak($autoBreak, $breakMargin);
		$pdf->SetY($y);
		return $extent;
	}

	/** Trennlinien mit der Aufforderung zum Abtrennen: im PDF ersetzt sie die Perforation. */
	private function separation(\TCPDF $pdf, float $top): void {
		$pdf->SetLineStyle(['width' => 0.15, 'dash' => '1,1', 'color' => [0, 0, 0]]);
		$pdf->Line(0, $top, $pdf->getPageWidth(), $top);
		$pdf->Line(self::RECEIPT_WIDTH, $top, self::RECEIPT_WIDTH, $top + self::HEIGHT);
		$pdf->SetLineStyle(['width' => 0.15, 'dash' => 0, 'color' => [0, 0, 0]]);
		$this->text($pdf, 0, $top - 4, $pdf->getPageWidth(), $this->msg('Vor der Einzahlung abzutrennen'), '', 7, 8, 'C');
	}

	/** @return float y, bis zu dem die Angaben reichen */
	private function receipt(\TCPDF $pdf, SwissQrBill $bill, float $top): float {
		$x = self::MARGIN;
		$width = self::RECEIPT_WIDTH - 2 * self::MARGIN;
		$this->text($pdf, $x, $top + 5, $width, $this->msg('Empfangsschein'), 'B', 11, 11);

		// Der Empfangsschein ist schmal (52 mm) und sein Angabenfeld 56 mm hoch: jede Angabe
		// steht auf einer Zeile, ein zu langer Name endet mit „...“. Umbrochen liefen lange
		// Namen in Währung und Betrag. Der Code und der Zahlteil tragen den vollen Text.
		$y = $top + 12;
		$y = $this->block($pdf, $x, $y, $width, $this->msg('Konto / Zahlbar an'), [$bill->printedIban(), ...SwissQrBill::addressLines($bill->creditor)], 6, 8, 9, true);
		if ($bill->printedReference() !== '') {
			$y = $this->block($pdf, $x, $y, $width, $this->msg('Referenz'), [$bill->printedReference()], 6, 8, 9, true);
		}
		if ($bill->debtor !== null) {
			$y = $this->block($pdf, $x, $y, $width, $this->msg('Zahlbar durch'), SwissQrBill::addressLines($bill->debtor), 6, 8, 9, true) - 9 * self::PT;
		} else {
			$y = $this->text($pdf, $x, $y, $width, $this->msg('Zahlbar durch (Name/Adresse)'), 'B', 6, 9);
			$this->corners($pdf, $x, $y + 0.5, 52, 20);
			$y += 20.5;
		}
		$bottom = $y;

		$this->text($pdf, $x, $top + 68, 12, $this->msg('Währung'), 'B', 6, 9);
		$this->text($pdf, $x + 12, $top + 68, $width - 12, $this->msg('Betrag'), 'B', 6, 9);
		$this->text($pdf, $x, $top + 68 + 9 * self::PT, 12, $bill->currency, '', 8, 11);
		$this->text($pdf, $x + 12, $top + 68 + 9 * self::PT, $width - 12, $bill->printedAmount(), '', 8, 11);

		$this->text($pdf, $x, $top + 82, $width, $this->msg('Annahmestelle'), 'B', 6, 9, 'R');
		return $bottom;
	}

	/** @return float y, bis zu dem die Angaben reichen */
	private function paymentPart(\TCPDF $pdf, SwissQrBill $bill, float $top): float {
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
			return $this->block($pdf, $x, $y, $width, $this->msg('Zahlbar durch'), SwissQrBill::addressLines($bill->debtor), 8, 10, 11) - 11 * self::PT;
		}
		$y = $this->text($pdf, $x, $y, $width, $this->msg('Zahlbar durch (Name/Adresse)'), 'B', 8, 11);
		$this->corners($pdf, $x, $y + 0.5, 65, 25);
		return $y + 25.5;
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
	 * @param bool $singleLine jeder Wert auf genau einer Zeile, notfalls mit „...“ gekürzt
	 * @return float y unter dem Block
	 */
	private function block(\TCPDF $pdf, float $x, float $y, float $width, string $heading, array $values, float $headingPt, float $valuePt, float $leadPt, bool $singleLine = false): float {
		$y = $this->text($pdf, $x, $y, $width, $heading, 'B', $headingPt, $leadPt);
		foreach ($values as $value) {
			if ($singleLine) {
				$this->font($pdf, '', $valuePt);
				$value = $this->fit($pdf, $value, $width);
			}
			$y = $this->text($pdf, $x, $y, $width, $value, '', $valuePt, $leadPt);
		}
		return $y + $leadPt * self::PT;
	}

	/** @return float y unter dem Text */
	private function text(\TCPDF $pdf, float $x, float $y, float $width, string $text, string $style, float $sizePt, float $leadPt, string $align = 'L'): float {
		$this->font($pdf, $style, $sizePt);
		$pdf->setCellHeightRatio($leadPt / $sizePt);
		$pdf->MultiCell($width, 0, $text, 0, $align, false, 1, $x, $y, true, 0, false, true, 0, 'T', false);
		return $pdf->GetY();
	}

	private function font(\TCPDF $pdf, string $style, float $sizePt): void {
		$files = self::fontFiles();
		if ($files !== null) {
			$pdf->SetFont(self::FONT, $style, $sizePt, $files[$style], true);
		} else {
			$pdf->SetFont(self::FALLBACK_FONT, $style, $sizePt, '', true);
		}
	}

	/** Kürzt den Text in der gesetzten Schrift auf die Breite; was fehlt, zeigt „...“ an (wie SIX es für gekürzte Angaben vorsieht). */
	private function fit(\TCPDF $pdf, string $text, float $width): string {
		if ($pdf->GetStringWidth($text) <= $width) {
			return $text;
		}
		for ($length = mb_strlen($text) - 1; $length > 0; $length--) {
			$candidate = rtrim(mb_substr($text, 0, $length)) . '...';
			if ($pdf->GetStringWidth($candidate) <= $width) {
				return $candidate;
			}
		}
		return '...';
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
	 * und fett, oder null, wenn sie sich nicht erzeugen lassen. Je PHP-Prozess
	 * einmal umgewandelt, in einen eigenen Ordner mit zufälligem Namen, der am
	 * Ende des Requests wieder verschwindet.
	 *
	 * @return array{'': string, B: string}|null
	 */
	public static function fontFiles(): ?array {
		if (self::$fontFiles !== false && (self::$fontFiles === null || is_file(self::$fontFiles['']))) {
			return self::$fontFiles;
		}
		$source = dirname(__DIR__, 3) . '/resources/fonts/liberation';
		$regular = $source . '/LiberationSans-Regular.ttf';
		$bold = $source . '/LiberationSans-Bold.ttf';
		if (!is_file($regular) || !is_file($bold) || !class_exists(\TCPDF_FONTS::class)) {
			return self::$fontFiles = self::unavailable('Schriftdateien oder TCPDF fehlen');
		}
		$dir = self::privateTempDir();
		if ($dir === null) {
			return self::$fontFiles = self::unavailable('kein beschreibbares Temp-Verzeichnis');
		}
		if (\TCPDF_FONTS::addTTFfont($regular, 'TrueTypeUnicode', '', 32, $dir . '/') === false
			|| \TCPDF_FONTS::addTTFfont($bold, 'TrueTypeUnicode', '', 32, $dir . '/') === false) {
			return self::$fontFiles = self::unavailable('Umwandlung der Schrift gescheitert');
		}
		$files = ['' => $dir . '/liberationsans.php', 'B' => $dir . '/liberationsansb.php'];
		return self::$fontFiles = is_file($files['']) && is_file($files['B']) ? $files : self::unavailable('Schriftdefinition nicht geschrieben');
	}

	/**
	 * Eigener, leerer Ordner nur für diesen Request. Über Nextclouds
	 * ITempManager (beachtet die Einstellung `tempdirectory`, räumt selbst
	 * auf); ohne Nextcloud (Unit-Tests) im Temp-Verzeichnis des Systems.
	 * mkdir() scheitert an einem vorhandenen Namen: ein fremder Ordner wird nie benutzt.
	 */
	private static function privateTempDir(): ?string {
		if (class_exists(\OCP\Server::class)) {
			try {
				$dir = \OCP\Server::get(\OCP\ITempManager::class)->getTemporaryFolder('vbh-qrbill');
				if (is_string($dir) && is_dir($dir)) {
					return rtrim($dir, '/\\');
				}
			} catch (\Throwable) {
				// weiter mit dem Temp-Verzeichnis des Systems
			}
		}
		$dir = rtrim(sys_get_temp_dir(), '/\\') . '/vbh-qrbill-' . bin2hex(random_bytes(8));
		if (!@mkdir($dir, 0700)) {
			return null;
		}
		register_shutdown_function(static function () use ($dir): void {
			foreach (glob($dir . '/*') ?: [] as $file) {
				@unlink($file);
			}
			@rmdir($dir);
		});
		return $dir;
	}

	/** Vermerkt im Protokoll, warum der Zahlteil nicht in Liberation Sans steht. */
	private static function unavailable(string $reason): null {
		if (class_exists(\OCP\Server::class)) {
			try {
				\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning('Schweizer QR-Rechnung: Liberation Sans nicht verfügbar (' . $reason . '); der Zahlteil steht in der Schrift der Rechnung.', ['app' => 'vereinsbuchhaltung']);
			} catch (\Throwable) {
				// ohne Protokoll weiter
			}
		}
		return null;
	}

	private function msg(string $text): string {
		return $this->l10n !== null ? $this->l10n->t($text) : $text;
	}
}
