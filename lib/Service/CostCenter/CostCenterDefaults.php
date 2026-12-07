<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\IL10N;

/**
 * Vorgabe-Werte aus Stammdaten (Importregeln, Rechnungszeilen und
 * Beitragsgruppen) in eine Verteilung übersetzen – oder eben nicht.
 *
 * Eine Vorgabe scheitert weich: ist das Modul aus, der Wert oder seine
 * Dimension inaktiv oder der Wert gelöscht, oder trägt das Konto der Zeile
 * keine Kostenstelle, kommt `null` heraus bzw. der Wert fällt einzeln weg. Für
 * den {@see LineAllocationWriter} heißt das "nichts gesagt"; die Buchung
 * entsteht ohne die Zuordnung. Kein Import, keine Zahlung und kein Einzug soll
 * an einer Vorgabe scheitern.
 *
 * Außerdem die Gegenrichtung: wo ein Wert als Vorgabe eingetragen ist
 * ({@see usage()}), damit er nicht gelöscht wird, solange etwas auf ihn zeigt.
 */
class CostCenterDefaults {

	/** @var array<string, list<int>> je Bestand die nutzbaren Werte, für die Dauer des Requests */
	private array $usable = [];

	/** @var array<string, list<int>> je Bestand alle Werte, für die Dauer des Requests */
	private array $known = [];

	// @phpstan-ignore constructor.unusedParameter, constructor.unusedParameter
	public function __construct(
		private CostCenterSettings $settings,
		private BookingCostCenterMapper $costCenters,
		private AccountMapper $accounts,
		// $rules und $l10n braucht die Klasse nicht mehr (die Nutzung zählt seit #354 in vbh_dim_defaults); sie bleiben für bestehende Aufrufer.
		RuleMapper $rules,
		private DimensionService $dimensions,
		IL10N $l10n,
		private ?DimensionDefaultMapper $links = null,
	) {
	}

	/**
	 * Der ganze Betrag auf eine Vorgabe-Kostenstelle.
	 *
	 * @return list<array{costCenterId:int, amountCents:int}>|null null, wenn die Vorgabe fehlt oder nicht anwendbar ist
	 */
	public function fullAllocation(string $userId, ?int $costCenterId, int $accountId, int $amountCents): ?array {
		return $this->fullAllocations($userId, $costCenterId === null ? [] : [$costCenterId], $accountId, $amountCents);
	}

	/**
	 * Der ganze Betrag je Vorgabe-Wert (je Dimension einer). Nicht nutzbare
	 * Werte – inaktiv, gelöscht oder in einer inaktiven Dimension – fallen
	 * einzeln weg.
	 *
	 * @param list<int> $valueIds
	 * @return list<array{costCenterId:int, amountCents:int}>|null null, wenn nichts übrig bleibt
	 */
	public function fullAllocations(string $userId, array $valueIds, int $accountId, int $amountCents): ?array {
		if ($valueIds === [] || $amountCents <= 0) {
			return null;
		}
		$usable = $this->usableIds($userId);
		$allocations = [];
		foreach ($valueIds as $valueId) {
			if (in_array($valueId, $usable, true)) {
				$allocations[] = ['costCenterId' => $valueId, 'amountCents' => $amountCents];
			}
		}
		if ($allocations === [] || !$this->carries($userId, $accountId)) {
			return null;
		}
		return $allocations;
	}

	/**
	 * Ob Zeilen dieses Kontos eine Kostenstelle tragen dürfen. Ein Konto, das
	 * es nicht (mehr) gibt, trägt keine – eine Vorgabe scheitert weich.
	 */
	public function carries(string $userId, int $accountId): bool {
		try {
			return $this->accounts->find($accountId, $userId)->canCarryCostCenter();
		} catch (\Throwable) {
			return false;
		}
	}

	/**
	 * Werte, die sich neu zuordnen lassen: die aktiven Werte aller aktiven
	 * Dimensionen, und nur bei eingeschaltetem Modul.
	 *
	 * @return list<int>
	 */
	public function usableIds(string $userId): array {
		if (!$this->settings->isEnabled()) {
			return [];
		}
		if (!isset($this->usable[$userId])) {
			$ids = [];
			$activeDimensions = [];
			foreach ($this->dimensions->all($userId) as $dimension) {
				if ($dimension->isActive()) {
					$activeDimensions[$dimension->getId()] = true;
				}
			}
			$dimensionOf = $this->dimensions->valueDimensions($userId);
			foreach ($this->costCenters->findAll($userId) as $costCenter) {
				if ($costCenter->isActive() && isset($activeDimensions[$dimensionOf[$costCenter->getId()] ?? 0])) {
					$ids[] = $costCenter->getId();
				}
			}
			$this->usable[$userId] = $ids;
		}
		return $this->usable[$userId];
	}

	/** Ob das Kostenstellen-Modul eingeschaltet ist. */
	public function isEnabled(): bool {
		return $this->settings->isEnabled();
	}

	/**
	 * Alle vorhandenen Werte, auch inaktive – für Stammdaten, an denen
	 * ein einmal gewählter Wert stehen bleiben darf.
	 *
	 * @return list<int>
	 */
	public function knownIds(string $userId): array {
		return $this->known[$userId] ??= array_map(static fn ($costCenter): int => $costCenter->getId(), $this->costCenters->findAll($userId));
	}

	/**
	 * Ob sich der Wert als Vorgabe in Stammdaten eintragen lässt.
	 *
	 * @return string|null Fehlercode `disabled` (Modul aus) oder `unknown`; sonst null
	 */
	public function assignableError(string $userId, int $costCenterId): ?string {
		if (!$this->settings->isEnabled()) {
			return 'disabled';
		}
		if (!in_array($costCenterId, $this->knownIds($userId), true)) {
			return 'unknown';
		}
		return null;
	}

	/**
	 * Die gespeicherten Vorgaben der Träger.
	 *
	 * @param list<int> $ownerIds
	 * @return array<int, list<int>> Träger-ID => Wert-IDs
	 */
	public function defaultsOf(string $ownerType, array $ownerIds): array {
		return $this->links?->findByOwners($ownerType, $ownerIds) ?? [];
	}

	/** ID der Standarddimension – der Schlüssel zu den Werten, die das alte Einzelfeld meint. */
	public function defaultDimensionId(string $userId): int {
		return $this->dimensions->ensureDefault($userId)->getId();
	}

	/**
	 * Nachschlagetabellen für Importe je Dimension: Kürzel oder Name (klein) =>
	 * ID, nur nutzbare Werte. Das Kürzel geht dem Namen vor, aber nur innerhalb
	 * derselben Dimension. null bei ausgeschaltetem Modul – der Aufrufer
	 * verhält sich dann wie zuvor.
	 *
	 * @return array<int, array<string, int>>|null Dimensions-ID => Tabelle
	 */
	public function lookupByDimension(string $userId): ?array {
		if (!$this->settings->isEnabled()) {
			return null;
		}
		$usable = $this->usableIds($userId);
		$dimensionOf = $this->dimensions->valueDimensions($userId);
		$byDimension = [];
		foreach ($this->costCenters->findAll($userId) as $costCenter) {
			if (in_array($costCenter->getId(), $usable, true)) {
				$byDimension[$dimensionOf[$costCenter->getId()] ?? 0][] = $costCenter;
			}
		}
		$maps = [];
		foreach ($this->dimensions->all($userId) as $dimension) {
			if (!$dimension->isActive()) {
				continue;
			}
			$map = [];
			$values = $byDimension[$dimension->getId()] ?? [];
			foreach ($values as $costCenter) {
				$key = mb_strtolower(trim((string)$costCenter->getName()));
				if ($key !== '') {
					$map[$key] = $costCenter->getId();
				}
			}
			foreach ($values as $costCenter) {
				$key = mb_strtolower(trim((string)$costCenter->getCode()));
				if ($key !== '') {
					$map[$key] = $costCenter->getId();
				}
			}
			$maps[$dimension->getId()] = $map;
		}
		return $maps;
	}

	/**
	 * Wo der Wert als Vorgabe eingetragen ist.
	 *
	 * @return array<string, int> Art => Anzahl
	 */
	public function usage(int $costCenterId): array {
		$counts = $this->links?->countByValue($costCenterId) ?? [];
		return [
			'rules' => ($counts[DimensionDefaultMapper::RULE] ?? 0) + ($counts[DimensionDefaultMapper::RULE_PART] ?? 0),
			'invoiceLines' => $counts[DimensionDefaultMapper::INVOICE_LINE] ?? 0,
			'contributionGroups' => $counts[DimensionDefaultMapper::CONTRIBUTION_GROUP] ?? 0,
		];
	}
}
