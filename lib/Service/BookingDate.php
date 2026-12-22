<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCP\IL10N;

/**
 * Prüfung eines Buchungsdatums aus einer Anfrage.
 *
 * Die Schreibweise ist sicherheitsrelevant: Geschäftsjahre und ihre Sperre
 * vergleichen Daten als Zeichenketten ({@see \OCA\Vereinsbuchhaltung\Db\Period::contains()}),
 * die Datenbank nimmt aber auch andere Schreibweisen an. „2026/02/15" läge für
 * die Sperre in keinem Geschäftsjahr und würde doch als 15.02.2026 gebucht.
 */
final class BookingDate {

	/** @return string|null Fehlermeldung oder null */
	public static function error(string $date, IL10N $l10n): ?string {
		// D: ohne den Schalter ließe $ einen Zeilenumbruch am Ende durch.
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) !== 1) {
			return $l10n->t('Ungültiges Datum (erwartet wird JJJJ-MM-TT).');
		}
		if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return $l10n->t('Dieses Datum gibt es nicht.');
		}
		// Nicht nur Kosmetik: zu einem Datum weit außerhalb legt der
		// PeriodService die fehlenden Geschäftsjahre an. Ein Zahlendreher
		// (1025 statt 2025) erzeugte sonst reihenweise Zeiträume, bevor ihn
		// jemand bemerkt.
		if ((int)$m[1] < 2000 || (int)$m[1] > 2099) {
			return $l10n->t('Das Buchungsdatum muss zwischen 2000 und 2099 liegen.');
		}
		return null;
	}
}
