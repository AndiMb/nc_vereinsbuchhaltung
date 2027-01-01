<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCP\IL10N;

/** Ein Betrag aus einer Anfrage („12,50“ oder „12.50“) in Cent. */
final class AmountParam {

	/** @throws \InvalidArgumentException wenn es kein Betrag ist */
	public static function cents(mixed $amount, IL10N $l10n): int {
		$normalized = str_replace(',', '.', trim(is_scalar($amount) ? (string)$amount : ''));
		if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $normalized)) {
			throw new \InvalidArgumentException($l10n->t('Bitte einen gültigen Betrag angeben, z. B. 12,50.'));
		}
		return (int)round(((float)$normalized) * 100);
	}
}
