<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Export;

use OCP\IL10N;

/**
 * Abschnitt „Nicht zugeordnet“ (#381) für Finanzplan- und Gliederungsdruck.
 */
final class UnallocatedSection {

	/**
	 * Was der Zeitraum bucht, ohne dass es einem Wert der Dimension zugeordnet
	 * ist, je Konto und als Summen.
	 *
	 * @param array{income:int, expense:int, accounts: list<array{accountId:int, number:string, name:string, type:string, amount:int}>} $un
	 */
	public static function html(IL10N $l10n, string $currencySymbol, array $un, string $periodLabel, string $dimensionLabel): string {
		$h = '<section><h2>' . PrintableReportPage::escape($l10n->t('Nicht zugeordnet (gebucht in %s)', [$periodLabel])) . '</h2>';
		if ($un['accounts'] === []) {
			return $h . '<p>' . PrintableReportPage::escape($l10n->t('Alle Buchungen des Zeitraums haben eine Zuordnung in „%s“.', [$dimensionLabel])) . '</p></section>';
		}
		$h .= '<table><tr><th>' . $l10n->t('Konto') . '</th><th class="num">' . $l10n->t('Betrag') . '</th></tr>';
		foreach ($un['accounts'] as $a) {
			$h .= '<tr><td>' . PrintableReportPage::escape(trim($a['number'] . ' ' . $a['name'])) . '</td>'
				. '<td class="num">' . ReportFormat::cents($a['amount'], $currencySymbol) . '</td></tr>';
		}
		$h .= '<tr class="sum"><td>' . $l10n->t('Summe Einnahmen') . '</td><td class="num">' . ReportFormat::cents($un['income'], $currencySymbol) . '</td></tr>'
			. '<tr class="sum"><td>' . $l10n->t('Summe Ausgaben') . '</td><td class="num">' . ReportFormat::cents($un['expense'], $currencySymbol) . '</td></tr>';
		return $h . '</table></section>';
	}
}
