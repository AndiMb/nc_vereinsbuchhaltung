<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Invoice;

/**
 * TCPDF-Dokument mit der Fußzeile der Rechnung: Angaben des Vereins in drei
 * Spalten und die Seitenzahl. Eigene Klasse, weil TCPDF die Fußzeile nur
 * über Vererbung anpassen lässt. Liegt in einer eigenen Datei, damit sie
 * nur geladen wird, wenn TCPDF auch da ist (der Renderer prüft das).
 */
class InvoicePdfDocument extends \TCPDF {

	/** @var list<string> */
	public array $footerLeft = [];
	/** @var list<string> */
	public array $footerMiddle = [];
	/** @var list<string> */
	public array $footerRight = [];
	public string $pageLabel = 'Seite {page} von {pages}';
	/**
	 * Seite, an deren unterem Rand der Zahlteil der Schweizer QR-Rechnung
	 * steht (#425); 0 = keine. Dort rückt die Fußzeile über den Zahlteil.
	 */
	public int $slipPage = 0;
	/** Um so viele mm steht die Fußzeile auf der Seite mit dem Zahlteil höher. */
	public const SLIP_SHIFT = 107.0;

	/**
	 * Schriften immer aus dem eigenen vendor/ laden (Issue #206). TCPDF sucht
	 * sie sonst über die Konstante K_PATH_FONTS, die pro PHP-Prozess einmal
	 * gesetzt wird – von der TCPDF-Kopie, die zuerst geladen wurde. Bringt eine
	 * andere App (z. B. Worktime) ihre eigene, anders gekürzte Kopie mit, zeigt
	 * die Konstante in deren Schriftordner, und dort fehlt DejaVu Sans.
	 *
	 * TCPDF nimmt das Verzeichnis einer übergebenen, aber nicht vorhandenen
	 * Schriftdatei als ersten Suchort und bildet den Dateinamen (Schnitt,
	 * „pdfa“-Präfix) selbst; findet es dort nichts, sucht es wie bisher in
	 * K_PATH_FONTS weiter.
	 */
	public function AddFont($family, $style = '', $fontfile = '', $subset = 'default') {
		if ($fontfile === '' || $fontfile === null) {
			$fontfile = self::fontDir() . '/vbh-font-lookup';
		}
		return parent::AddFont($family, $style, $fontfile, $subset);
	}

	public static function fontDir(): string {
		return dirname(__DIR__, 3) . '/vendor/tecnickcom/tcpdf/fonts';
	}

	public function Header(): void {
		// Der Briefkopf steht im Inhalt der ersten Seite, nicht in der Kopfzeile.
	}

	public function Footer(): void {
		$left = $this->lMargin;
		$width = $this->getPageWidth() - $this->lMargin - $this->rMargin;
		$shift = $this->slipPage === $this->getPage() ? self::SLIP_SHIFT : 0.0;
		$top = $this->getPageHeight() - 27 - $shift;
		// Die Spalten sind verschieden breit: die mittlere trägt die langen Registerangaben.
		// Zwischen ihnen bleibt Luft, und der Text steht auf der Linie des Fließtextes (1 mm Zellrand).
		$gap = 5;
		$inset = 1;
		$columns = [0.28, 0.38, 0.34];

		$this->SetDrawColor(180, 180, 180);
		$this->Line($left, $top - 2, $left + $width, $top - 2);
		$this->SetTextColor(100, 100, 100);

		$x = $left + $inset;
		foreach ([$this->footerLeft, $this->footerMiddle, $this->footerRight] as $i => $lines) {
			$columnWidth = $columns[$i] * ($width - $inset);
			$this->SetXY($x, $top);
			foreach (array_values($lines) as $n => $line) {
				// Die erste Zeile jeder Spalte (Vereinsname, „Bankverbindung“) ist die Überschrift.
				$this->SetFont('dejavusans', $n === 0 && $i !== 1 ? 'B' : '', 7, '', true);
				$this->SetX($x);
				// Ein langer Vereinsname nimmt höchstens zwei Zeilen ein, notfalls kleiner (#238).
				$cellWidth = $i === 2 ? $columnWidth : $columnWidth - $gap;
				$squeeze = $n === 0 && $i !== 1 && $this->getNumLines($line, $cellWidth) > 2;
				$this->MultiCell($cellWidth, 3.6, $line, 0, 'L', false, 1, null, null, true, 0, false, true, $squeeze ? 7.2 : 0, 'T', $squeeze);
			}
			$x += $columnWidth;
		}
		$this->SetFont('dejavusans', '', 7, '', true);
		// Die Seitenzahl steht mittig unten. TCPDF ersetzt die Platzhalter für „Seite x von y“ erst
		// nach dem Satz, daher zentriert „C“ nicht genau; wir messen den Text mit gleich vielen
		// Ziffern (alle Ziffern der Schrift sind gleich breit) und setzen ihn linksbündig an die Stelle.
		$page = $this->getPage();
		$measure = strtr($this->pageLabel, ['{page}' => (string)$page, '{pages}' => str_repeat('0', strlen((string)$page))]);
		$textWidth = $this->GetStringWidth($measure);
		$this->SetXY($this->getPageWidth() / 2 - $textWidth / 2 - $this->getCellPaddings()['L'], $this->getPageHeight() - 10 - $shift);
		$this->Cell($textWidth + 4, 3, strtr($this->pageLabel, ['{page}' => $this->getAliasNumPage(), '{pages}' => $this->getAliasNbPages()]), 0, 0, 'L');
		$this->SetTextColor(0, 0, 0);
	}
}
