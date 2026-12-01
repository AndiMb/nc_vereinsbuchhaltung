<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

/**
 * Regeln für die Verteilung einer Buchungszeile auf Kostenstellen (Issue #7).
 *
 * Reine Funktionen ohne Nextcloud-Abhängigkeit, damit sie sich direkt testen
 * lassen; {@see LineAllocationWriter} wendet sie an.
 *
 * Zeilenform überall:
 *   ['accountId' => int, 'debitCents' => int, 'creditCents' => int,
 *    'allocations' => [['costCenterId' => int, 'amountCents' => int], …]]
 *
 * Der Schlüssel `allocations` ist optional, und der Unterschied trägt
 * Bedeutung: fehlt er, hat der Aufrufer zu den Kostenstellen nichts gesagt
 * (alter Client, Modul ausgeschaltet, automatische Buchung) – dann bleibt
 * eine vorhandene Verteilung erhalten, siehe {@see carryOver()}. Ist er
 * vorhanden, auch leer, ersetzt er die Verteilung der Zeile.
 *
 * @psalm-type Allocation = array{costCenterId:int, amountCents:int}
 * @psalm-type Line = array{accountId:int, debitCents:int, creditCents:int, allocations?: list<Allocation>}
 */
final class AllocationRules {

	/** Kontotypen, deren Zeilen eine Kostenstelle tragen dürfen (wie Account::canCarryCostCenter()). */
	private const CARRYING_TYPES = ['income', 'expense'];

	/**
	 * Liest die Verteilung einer Zeile aus einem Request (Beträge in Euro).
	 *
	 * Je Eintrag wird einzeln auf Cent gerundet; summierte man in Euro,
	 * gingen krumme Beträge (33,33 + 33,33 + 33,34) um einen Cent daneben.
	 *
	 * @param array<string, mixed> $entry Zeile oder Teil mit optionalem `allocations`
	 * @return list<array{costCenterId:int, amountCents:int}>|null null, wenn der
	 *                                                             Schlüssel fehlt – der Aufrufer hat dann nichts gesagt
	 */
	public static function parseEuro(array $entry): ?array {
		if (!isset($entry['allocations'])) {
			return null;
		}
		if (!is_array($entry['allocations'])) {
			return [];
		}
		$out = [];
		foreach ($entry['allocations'] as $allocation) {
			if (!is_array($allocation)) {
				continue;
			}
			$out[] = [
				'costCenterId' => (int)($allocation['costCenterId'] ?? 0),
				'amountCents' => (int)round(((float)($allocation['amount'] ?? 0)) * 100),
			];
		}
		return $out;
	}

	/**
	 * Prüft die Verteilungen aller Zeilen, die eine angeben.
	 *
	 * Die Summe der Anteile darf den Zeilenbetrag je Dimension nicht
	 * übersteigen: 100 € können zugleich vollständig auf eine Kostenstelle und
	 * vollständig auf einen Kostenträger gehen.
	 *
	 * @param list<array<string, mixed>> $lines
	 * @param array<int, string> $accountTypes Konto-ID => Kontotyp
	 * @param list<int> $knownIds alle Werte des Bestands
	 * @param list<int> $activeIds die davon aktiven
	 * @param list<int> $previousIds Werte, die vor der Änderung an irgendeiner Zeile
	 *                               des Buchungssatzes hingen; ein inzwischen deaktivierter bleibt gültig
	 * @param array<int, int> $dimensionOf Wert-ID => Dimensions-ID; fehlt ein Wert, gilt Dimension 0
	 * @param list<int> $inactiveDimensionIds deaktivierte Dimensionen
	 * @return array{code:string, line:int, params?:array<string, int>}|null
	 *                                                                       erster Fehler mit dem Index der Zeile, oder null
	 */
	public static function validate(array $lines, array $accountTypes, array $knownIds, array $activeIds, array $previousIds = [], array $dimensionOf = [], array $inactiveDimensionIds = []): ?array {
		foreach (array_values($lines) as $index => $line) {
			if (!array_key_exists('allocations', $line)) {
				continue;
			}
			$allocations = $line['allocations'];
			if ($allocations === []) {
				continue;
			}
			$accountId = (int)$line['accountId'];
			if (!in_array($accountTypes[$accountId] ?? '', self::CARRYING_TYPES, true)) {
				return ['code' => 'alloc_account_type', 'line' => $index];
			}
			$seen = [];
			/** @var array<int, int> $sums Summe je Dimension */
			$sums = [];
			foreach ($allocations as $allocation) {
				$costCenterId = (int)$allocation['costCenterId'];
				$amount = (int)$allocation['amountCents'];
				if ($amount <= 0) {
					return ['code' => 'alloc_amount', 'line' => $index];
				}
				if (!in_array($costCenterId, $knownIds, true)) {
					return ['code' => 'alloc_unknown', 'line' => $index];
				}
				if (isset($seen[$costCenterId])) {
					return ['code' => 'alloc_duplicate', 'line' => $index];
				}
				$seen[$costCenterId] = true;
				$wasAssigned = in_array($costCenterId, $previousIds, true);
				if (!in_array($costCenterId, $activeIds, true) && !$wasAssigned) {
					return ['code' => 'alloc_inactive', 'line' => $index];
				}
				$dimensionId = $dimensionOf[$costCenterId] ?? 0;
				if (in_array($dimensionId, $inactiveDimensionIds, true) && !$wasAssigned) {
					return ['code' => 'alloc_dimension_inactive', 'line' => $index, 'params' => ['dimension' => $dimensionId]];
				}
				$sums[$dimensionId] = ($sums[$dimensionId] ?? 0) + $amount;
			}
			$lineAmount = (int)$line['debitCents'] + (int)$line['creditCents'];
			foreach ($sums as $dimensionId => $sum) {
				if ($sum > $lineAmount) {
					return [
						'code' => 'alloc_exceeds_line',
						'line' => $index,
						'params' => ['allocated' => $sum, 'line' => $lineAmount, 'dimension' => $dimensionId],
					];
				}
			}
		}
		return null;
	}

	/**
	 * Legt für jede neue Zeile die Verteilung fest, die geschrieben wird.
	 *
	 * Beim Ändern einer Buchung werden alle Zeilen gelöscht und neu
	 * geschrieben. Sagt der Aufrufer zu einer Zeile nichts (Schlüssel fehlt),
	 * übernimmt sie die Verteilung der alten Zeile mit demselben Konto,
	 * demselben Betrag und derselben Seite. Die Zuordnung ist eindeutig, weil
	 * ein Konto je Buchung nur einmal vorkommt. Hat sich Konto, Betrag oder
	 * Seite geändert, ist nicht mehr gesagt, dass die Aufteilung noch passt –
	 * dann beginnt die Zeile ohne Kostenstelle.
	 *
	 * @param list<array<string, mixed>> $oldLines bisherige Zeilen, `allocations` gesetzt
	 * @param list<array<string, mixed>> $newLines
	 * @return list<array<string, mixed>> $newLines, `allocations` in jeder Zeile gesetzt
	 */
	public static function carryOver(array $oldLines, array $newLines): array {
		$byAccount = [];
		foreach ($oldLines as $old) {
			$byAccount[(int)$old['accountId']] = $old;
		}
		$out = [];
		foreach (array_values($newLines) as $line) {
			if (!array_key_exists('allocations', $line)) {
				$old = $byAccount[(int)$line['accountId']] ?? null;
				$same = $old !== null
					&& (int)$old['debitCents'] === (int)$line['debitCents']
					&& (int)$old['creditCents'] === (int)$line['creditCents'];
				$line['allocations'] = $same ? array_values($old['allocations'] ?? []) : [];
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Die Werte, die vor der Änderung an irgendeiner Zeile des Buchungssatzes
	 * hingen, für die Ausnahme bei deaktivierten Werten in {@see validate()}.
	 * Nicht je Konto: wer die Zeile auf ein anderes Konto umlegt, behält den
	 * Wert.
	 *
	 * @param list<array<string, mixed>> $oldLines
	 * @return list<int> eindeutig
	 */
	public static function previousOf(array $oldLines): array {
		$ids = [];
		foreach ($oldLines as $old) {
			foreach ($old['allocations'] ?? [] as $allocation) {
				$ids[(int)$allocation['costCenterId']] = true;
			}
		}
		return array_keys($ids);
	}
}
