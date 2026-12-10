<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

/**
 * Pflicht-Dimensionen eines Kontos als Sperre (Issue #429).
 *
 * Ein Konto kann Dimensionen verlangen (Issue #334/#354). Das war zunächst
 * nur eine Erinnerung; mit der Einstellung „Pflichtangaben erzwingen“ wird
 * daraus bei Handeingabe eine Sperre. Hier steht allein die Regel: eine
 * Zeile erfüllt die Pflicht, wenn jede Pflicht-Dimension ihres Kontos den
 * vollen Zeilenbetrag trägt. Ob überhaupt geprüft wird, entscheidet der
 * Aufrufer ({@see RequiredDimensionGuard}).
 */
class RequiredAllocationRules {

	/**
	 * Die erste Zeile, der eine Pflichtangabe fehlt.
	 *
	 * @param list<array<string, mixed>> $lines je Zeile `accountId`, `amountCents` und
	 *                                          optional `allocations` (`costCenterId`,
	 *                                          `amountCents`); ohne Schlüssel gilt die
	 *                                          Zeile als nicht zugeordnet
	 * @param array<int, list<int>> $requiredByAccount Konto-ID => Pflicht-Dimensionen
	 * @param array<int, int> $dimensionOf Wert-ID => Dimensions-ID
	 * @return array{accountId:int, dimensionId:int, missingCents:int}|null
	 */
	public static function firstGap(array $lines, array $requiredByAccount, array $dimensionOf): ?array {
		foreach ($lines as $line) {
			$accountId = (int)($line['accountId'] ?? 0);
			$amount = (int)($line['amountCents'] ?? 0);
			$required = $requiredByAccount[$accountId] ?? [];
			if ($amount <= 0 || $required === []) {
				continue;
			}
			$allocated = [];
			$allocations = $line['allocations'] ?? [];
			foreach (is_array($allocations) ? $allocations : [] as $allocation) {
				$dimensionId = $dimensionOf[(int)($allocation['costCenterId'] ?? 0)] ?? null;
				if ($dimensionId !== null) {
					$allocated[$dimensionId] = ($allocated[$dimensionId] ?? 0) + (int)($allocation['amountCents'] ?? 0);
				}
			}
			foreach ($required as $dimensionId) {
				$missing = $amount - ($allocated[$dimensionId] ?? 0);
				if ($missing > 0) {
					return ['accountId' => $accountId, 'dimensionId' => (int)$dimensionId, 'missingCents' => $missing];
				}
			}
		}
		return null;
	}
}
