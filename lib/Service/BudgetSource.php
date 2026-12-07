<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Account;

/**
 * Rechnung für das Finanzplan-Ist aus einem Dimensionswert (#381).
 *
 * Der Finanzplan kann sein Ist statt aus den Buchungen des Zeitraums aus den
 * Zuordnungen zu einem Dimensionswert (z. B. "Budgetjahr 2028") über alle
 * Buchungsperioden nehmen. Zeilen des Zeitraums, die in der Dimension des
 * Werts nicht (voll) zugeordnet sind, erscheinen gesondert als "nicht
 * zugeordnet" (Lesart A: Zeilenbetrag minus Summe der Zuordnungen an Werte
 * dieser Dimension, nie negativ).
 *
 * Bewusst statisch und ohne Datenbankzugriff wie {@see LedgerAggregator}: die
 * Rohdaten liefert {@see \OCA\Vereinsbuchhaltung\Db\LineAllocationMapper}.
 */
final class BudgetSource {
	/**
	 * Anzeigename des Werts: „2028 Budget 2028“, ohne Kürzel nur der Name.
	 *
	 * @param array{valueCode:string, valueName:string} $source
	 */
	public static function valueLabel(array $source): string {
		return $source['valueCode'] !== '' ? $source['valueCode'] . ' ' . $source['valueName'] : $source['valueName'];
	}

	/**
	 * Ist je budgetierbarem Konto aus den Zuordnungssummen eines Werts.
	 * Nicht budgetierbare Konten fehlen im Ergebnis.
	 *
	 * @param iterable<Account> $accounts
	 * @param array<int, array{debit:int, credit:int}> $sums
	 * @return array<int, int> Konto-ID => Ist in Cent
	 */
	public static function actual(iterable $accounts, array $sums): array {
		$out = [];
		foreach ($accounts as $account) {
			if (!$account->isBudgetable()) {
				continue;
			}
			$out[$account->getId()] = LedgerAggregator::net($account, $sums);
		}
		return $out;
	}

	/**
	 * Den Teil der Zeilen, den die Dimension nicht abdeckt, je Konto und je
	 * Zeile. Je Konto netto nach Kontonatur: der Rest auf der eigenen Seite
	 * (Ertrag: Haben, Aufwand: Soll) zählt positiv, auf der Gegenseite negativ.
	 *
	 * @param iterable<Account> $accounts
	 * @param list<array{lineId:int, accountId:int, date:string, entryNo:?int, documentRef:?string, description:string, debit:int, credit:int, allocated:int}> $lines
	 * @return array{income:int, expense:int, accounts: list<array{accountId:int, number:string, name:string, type:string, amount:int}>, lines: list<array{lineId:int, accountId:int, number:string, name:string, date:string, entryNo:?int, documentRef:?string, description:string, lineAmount:int, rest:int}>}
	 */
	public static function unallocated(iterable $accounts, array $lines): array {
		$byId = [];
		foreach ($accounts as $account) {
			if ($account->isBudgetable()) {
				$byId[$account->getId()] = $account;
			}
		}

		$amounts = [];
		$rows = [];
		foreach ($lines as $line) {
			$account = $byId[$line['accountId']] ?? null;
			if ($account === null) {
				continue;
			}
			$lineAmount = $line['debit'] + $line['credit'];
			$rest = max(0, $lineAmount - $line['allocated']);
			if ($rest <= 0) {
				continue;
			}
			$ownSide = $account->isCreditNature() ? $line['credit'] > 0 : $line['debit'] > 0;
			$amounts[$account->getId()] = ($amounts[$account->getId()] ?? 0) + ($ownSide ? $rest : -$rest);
			$rows[] = [
				'lineId' => $line['lineId'],
				'accountId' => $account->getId(),
				'number' => $account->getNumber(),
				'name' => $account->getName(),
				'date' => $line['date'],
				'entryNo' => $line['entryNo'],
				'documentRef' => $line['documentRef'],
				'description' => $line['description'],
				'lineAmount' => $lineAmount,
				'rest' => $rest,
			];
		}

		$accountRows = [];
		$income = 0;
		$expense = 0;
		foreach ($amounts as $accountId => $amount) {
			$account = $byId[$accountId];
			$accountRows[] = [
				'accountId' => $accountId,
				'number' => $account->getNumber(),
				'name' => $account->getName(),
				'type' => $account->getType(),
				'amount' => $amount,
			];
			if ($account->getType() === 'income') {
				$income += $amount;
			} else {
				$expense += $amount;
			}
		}
		usort($accountRows, static fn (array $a, array $b): int => strnatcmp($a['number'], $b['number']));
		usort($rows, static fn (array $a, array $b): int => strnatcmp($a['number'], $b['number'])
			?: strcmp($a['date'], $b['date'])
			?: $a['lineId'] <=> $b['lineId']);

		return ['income' => $income, 'expense' => $expense, 'accounts' => $accountRows, 'lines' => $rows];
	}
}
