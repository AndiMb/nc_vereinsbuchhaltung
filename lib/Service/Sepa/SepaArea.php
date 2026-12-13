<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Sepa;

/**
 * Ob ein Zahlerkonto in einem SEPA-Land außerhalb des Europäischen
 * Wirtschaftsraums liegt (Issue #407). Für solche Konten (Schweiz,
 * Vereinigtes Königreich, Monaco, San Marino, …) verlangt das SEPA-Regelwerk
 * in der Lastschrift die BIC und die Anschrift des Zahlers; „NOTPROVIDED"
 * und eine Datei ohne Anschrift weist die Bank dort voraussichtlich zurück.
 *
 * Entschieden wird allein am Länderkürzel der IBAN, und zwar über die
 * EWR-Liste statt über eine Liste der SEPA-Länder außerhalb des EWR: alles,
 * was nicht im EWR liegt, gilt als „außerhalb". So muss die Liste nicht
 * nachgezogen werden, wenn der SEPA-Raum wächst – der EWR ändert sich
 * seltener, und ein neues SEPA-Land außerhalb wird ohne Codeänderung richtig
 * behandelt.
 *
 * Die einzige Stelle mit dieser Liste; das Frontend fragt nicht selbst nach.
 */
final class SepaArea {

	/** Die 27 EU-Mitgliedstaaten plus Island, Liechtenstein und Norwegen (ISO 3166-1 alpha-2). */
	public const EEA_COUNTRIES = [
		'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI',
		'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT',
		'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
		'IS', 'LI', 'NO',
	];

	/**
	 * Liegt das Konto außerhalb des EWR? Groß-/Kleinschreibung und Leerzeichen
	 * spielen keine Rolle. Ohne erkennbares Länderkürzel (leer, Ziffern) ist
	 * die Antwort „nein": dann lässt sich nichts entscheiden, und es gilt
	 * keine zusätzliche Pflicht – die Form der IBAN prüft der IbanValidator.
	 */
	public static function isOutsideEea(?string $iban): bool {
		$country = substr(strtoupper((string)preg_replace('/\s+/', '', (string)$iban)), 0, 2);
		if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
			return false;
		}
		return !in_array($country, self::EEA_COUNTRIES, true);
	}
}
