<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Invoice;

use OCA\Vereinsbuchhaltung\Db\Invoice;

/**
 * Das Datum, dessen Jahr und Monat in der Rechnungsnummer stehen und nach dem
 * der Zähler neu beginnt (Issue #392).
 *
 * Üblich ist das Rechnungsdatum. Wahlweise folgt die Nummer dem
 * Leistungszeitpunkt: ein Auftritt im Januar 2027, der im November 2026
 * berechnet wird, bekommt dann eine Nummer des Jahres 2027. Bei einem
 * Leistungszeitraum zählt sein Beginn.
 */
final class InvoiceNumberDate {

	public const BASIS_ISSUE = 'issue';
	public const BASIS_DELIVERY = 'delivery';
	public const BASES = [self::BASIS_ISSUE, self::BASIS_DELIVERY];

	/**
	 * @param string $issueDate Rechnungsdatum, JJJJ-MM-TT
	 * @return string JJJJ-MM-TT
	 */
	public static function forInvoice(Invoice $invoice, string $issueDate, string $basis): string {
		// Eine Stornorechnung hat ihren eigenen Kreis und folgt ihrem Datum.
		if ($basis === self::BASIS_DELIVERY && !$invoice->isCredit()) {
			foreach ([$invoice->getDeliveryDate(), $invoice->getPeriodStart(), $invoice->getPeriodEnd()] as $date) {
				if ($date !== null && $date !== '') {
					return substr($date, 0, 10);
				}
			}
		}
		return substr($issueDate, 0, 10);
	}
}
