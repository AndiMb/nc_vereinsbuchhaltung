<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Invoice;

use OCA\Vereinsbuchhaltung\Db\InvoicePayment;

/**
 * Das Guthaben einer stornierten Rechnung (Issue #398): was zu ihr eingegangen
 * ist und noch nicht für eine andere Rechnung verwendet wurde. Dieser Betrag
 * ist zurückzuzahlen – oder er gleicht die Ersatzrechnung aus.
 *
 * Gerechnet wird je Konto, damit eine Übernahme genau das umbucht, was die
 * ursprüngliche Zahlung gebucht hat (Erlöskonten und Umsatzsteuer).
 */
final class InvoiceCredit {

	private function __construct() {
	}

	/**
	 * @param InvoicePayment[] $payments Zahlungen zu der stornierten Rechnung
	 * @param InvoicePayment[] $transfers Zahlungen anderer Rechnungen, die aus ihrem Guthaben stammen
	 * @return array<int, int> Konto-ID => noch verfügbare Cent, nur Konten mit Betrag
	 */
	public static function parts(array $payments, array $transfers): array {
		$available = [];
		foreach ($payments as $payment) {
			foreach ($payment->partsMap() as $accountId => $cents) {
				$available[$accountId] = ($available[$accountId] ?? 0) + $cents;
			}
		}
		foreach ($transfers as $transfer) {
			foreach ($transfer->sourcePartsMap() as $accountId => $cents) {
				if (isset($available[$accountId])) {
					$available[$accountId] -= $cents;
				}
			}
		}
		return array_filter($available, static fn (int $cents): bool => $cents > 0);
	}

	/**
	 * @param InvoicePayment[] $payments
	 * @param InvoicePayment[] $transfers
	 */
	public static function cents(array $payments, array $transfers): int {
		return array_sum(self::parts($payments, $transfers));
	}
}
