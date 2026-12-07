<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Die Quelle „Ist aus Dimensionswert“ (#381) für Finanzplan und
 * Gliederungsbericht: Wert samt Dimension auflösen, Zuordnungssummen laden,
 * den nicht zugeordneten Rest des Zeitraums bestimmen. Die Rechnung selbst
 * steht in {@see BudgetSource}.
 */
class BudgetSourceResolver {

	public function __construct(
		private LineAllocationMapper $allocations,
		private BookingCostCenterMapper $values,
		private DimensionService $dimensions,
	) {
	}

	/**
	 * Wert, Dimension und alle Werte dieser Dimension (auch inaktive). Die
	 * Dimension eines Werts ohne (gültige) Zuordnung ist die Standarddimension,
	 * wie im Bericht „Kostenstellen“.
	 *
	 * @return array{source: array{valueId:int, valueCode:string, valueName:string, dimensionId:int, dimensionName:string, dimensionSingular:string, dimensionLabel:string, dimensionCsvLabel:string}, valueIds: list<int>}
	 * @throws DoesNotExistException bei unbekanntem oder fremdem Wert
	 */
	public function resolve(string $userId, int $valueId): array {
		$value = $this->values->find($valueId, $userId);
		$ofValue = $this->dimensions->valueDimensions($userId);
		$defaultId = $this->dimensions->ensureDefault($userId)->getId();
		$dimensionId = $ofValue[$valueId] ?? $defaultId;
		$dimension = $this->dimensions->resolve($userId, $dimensionId);

		$valueIds = [];
		foreach ($this->values->findAll($userId) as $candidate) {
			if (($ofValue[$candidate->getId()] ?? $defaultId) === $dimensionId) {
				$valueIds[] = $candidate->getId();
			}
		}

		return [
			'source' => [
				'valueId' => $valueId,
				'valueCode' => (string)$value->getCode(),
				'valueName' => (string)$value->getName(),
				'dimensionId' => $dimensionId,
				'dimensionName' => (string)$dimension->getName(),
				'dimensionSingular' => (string)$dimension->getSingular(),
				// Anzeigename für Druck und CSV; die unbenannte Standarddimension heißt „Kostenstellen“
				'dimensionLabel' => $this->dimensions->label($dimension),
				'dimensionCsvLabel' => $this->dimensions->csvLabel($dimension),
			],
			'valueIds' => $valueIds,
		];
	}

	/**
	 * Soll-/Haben-Summen der Zuordnungen des Werts über alle Perioden.
	 *
	 * @return array<int, array{debit:int, credit:int}>
	 */
	public function sums(string $userId, int $valueId): array {
		return $this->allocations->sumByAccountForValue($userId, $valueId);
	}

	/**
	 * Ist je budgetierbarem Konto aus den Zuordnungen des Werts.
	 *
	 * @param iterable<Account> $accounts
	 * @return array<int, int> Konto-ID => Ist in Cent
	 */
	public function actualCents(string $userId, int $valueId, iterable $accounts): array {
		return BudgetSource::actual($accounts, $this->sums($userId, $valueId));
	}

	/**
	 * Die Zeilen des Zeitraums, die in der Dimension nicht (voll) zugeordnet sind.
	 *
	 * @param iterable<Account> $accounts
	 * @param list<int> $valueIds
	 * @return array{income:int, expense:int, accounts: list<array{accountId:int, number:string, name:string, type:string, amount:int}>, lines: list<array{lineId:int, accountId:int, number:string, name:string, date:string, entryNo:?int, documentRef:?string, description:string, lineAmount:int, rest:int}>}
	 */
	public function unallocated(string $userId, Period $period, iterable $accounts, array $valueIds): array {
		$lines = $this->allocations->linesWithDimensionShare($userId, $period->getStartDate(), $period->getEndDate(), $valueIds);
		return BudgetSource::unallocated($accounts, $lines);
	}
}
