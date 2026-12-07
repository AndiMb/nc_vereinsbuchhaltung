<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCP\IL10N;

/**
 * Vorgaben je Dimension (#354): aus einer Anfrage und dem gespeicherten Stand
 * die neue Liste von Werten bilden, je Dimension höchstens einer.
 *
 * Anfrage-Regel: `defaults` vorhanden ersetzt alles (das alte Einzelfeld wird
 * dann ignoriert); nur das alte Feld ersetzt allein den Wert der
 * Standarddimension, `null`/`0`/negativ entfernt ihn; keines von beiden lässt
 * alles unverändert.
 */
class DimensionDefaults {

	/** @var array<string, array<int, int>> je Bestand Wert => Dimension, für die Dauer des Requests */
	private array $valueDimensions = [];
	/** @var array<string, int> je Bestand die Standarddimension */
	private array $defaultIds = [];
	/** @var array<string, array<int, int>> je Bestand die Reihenfolge der Dimensionen (ID => Index) */
	private array $positions = [];

	public function __construct(
		private DimensionService $dimensions,
		private CostCenterDefaults $costCenterDefaults,
		private IL10N $l10n,
	) {
	}

	/**
	 * @param array<string, mixed> $payload Anfrageparameter bzw. Zeile
	 * @param string $legacyKey Name des alten Einzelfelds, etwa `costCenterId`
	 * @param list<int> $stored bisher gespeicherte Werte desselben Trägers
	 * @param bool $lenient unbekannte oder doppelte Werte fallen still weg (Planläufe)
	 * @return list<int> in Dimensionsreihenfolge
	 * @throws \InvalidArgumentException mit fertigem Text
	 */
	public function fromRequest(string $userId, array $payload, string $legacyKey, array $stored, bool $lenient = false): array {
		if (array_key_exists('defaults', $payload)) {
			$wanted = $this->ids($payload['defaults']);
		} elseif (array_key_exists($legacyKey, $payload)) {
			$wanted = $this->replaceDefaultDimensionValue($userId, $stored, $payload[$legacyKey]);
		} else {
			$wanted = $stored;
		}
		$wanted = array_values(array_unique($wanted));

		$dimensionOf = $this->valueDimensions($userId);
		$kept = [];
		$seen = [];
		foreach ($this->sortedWith($userId, $wanted, $dimensionOf) as $valueId) {
			if (!in_array($valueId, $stored, true)) {
				$error = $this->costCenterDefaults->assignableError($userId, $valueId);
				if ($error !== null) {
					if ($lenient) {
						continue;
					}
					throw new \InvalidArgumentException($this->errorText($error));
				}
			}
			$dimensionId = $dimensionOf[$valueId] ?? null;
			if ($dimensionId !== null) {
				if (isset($seen[$dimensionId])) {
					if ($lenient) {
						continue;
					}
					throw new \InvalidArgumentException($this->l10n->t('Je %1$s ist nur eine Vorgabe möglich.', [$this->dimensionLabel($userId, $dimensionId)]));
				}
				$seen[$dimensionId] = true;
			}
			$kept[] = $valueId;
		}
		return $kept;
	}

	/**
	 * Der Wert der Standarddimension in der Liste oder null.
	 *
	 * @param list<int> $valueIds
	 */
	public function mirror(string $userId, array $valueIds): ?int {
		$defaultId = $this->defaultId($userId);
		$dimensionOf = $this->valueDimensions($userId);
		foreach ($valueIds as $valueId) {
			if (($dimensionOf[$valueId] ?? null) === $defaultId) {
				return (int)$valueId;
			}
		}
		return null;
	}

	/**
	 * @param list<int> $valueIds
	 * @return list<int> nach Reihenfolge der Dimension, dann ID
	 */
	public function sorted(string $userId, array $valueIds): array {
		return $this->sortedWith($userId, $valueIds, $this->valueDimensions($userId));
	}

	/**
	 * @param list<int> $valueIds
	 * @param array<int, int> $dimensionOf
	 * @return list<int>
	 */
	private function sortedWith(string $userId, array $valueIds, array $dimensionOf): array {
		if (!isset($this->positions[$userId])) {
			$this->positions[$userId] = [];
			foreach ($this->dimensions->all($userId) as $index => $dimension) {
				$this->positions[$userId][$dimension->getId()] = $index;
			}
		}
		$position = $this->positions[$userId];
		$rank = static fn (int $valueId): int => $position[$dimensionOf[$valueId] ?? 0] ?? PHP_INT_MAX;
		usort($valueIds, static fn (int $a, int $b): int => [$rank($a), $a] <=> [$rank($b), $b]);
		return $valueIds;
	}

	/**
	 * @param list<int> $stored
	 * @return list<int>
	 */
	private function replaceDefaultDimensionValue(string $userId, array $stored, mixed $legacy): array {
		$defaultId = $this->defaultId($userId);
		$dimensionOf = $this->valueDimensions($userId);
		$rest = array_values(array_filter($stored, static fn (int $valueId): bool => ($dimensionOf[$valueId] ?? null) !== $defaultId));
		if (is_numeric($legacy) && (int)$legacy > 0) {
			$rest[] = (int)$legacy;
		}
		return $rest;
	}

	/** @return array<int, int> Wert-ID => Dimensions-ID */
	private function valueDimensions(string $userId): array {
		return $this->valueDimensions[$userId] ??= $this->dimensions->valueDimensions($userId);
	}

	private function defaultId(string $userId): int {
		return $this->defaultIds[$userId] ??= $this->dimensions->ensureDefault($userId)->getId();
	}

	/** @return list<int> */
	private function ids(mixed $list): array {
		if (!is_array($list)) {
			return [];
		}
		$ids = [];
		foreach ($list as $item) {
			if (is_numeric($item) && (int)$item > 0) {
				$ids[] = (int)$item;
			}
		}
		return $ids;
	}

	private function errorText(string $code): string {
		return match ($code) {
			'disabled' => $this->l10n->t('Kostenstellen sind in den Einstellungen ausgeschaltet.'),
			'unknown' => $this->l10n->t('Kostenstelle nicht gefunden'),
			default => $code,
		};
	}

	private function dimensionLabel(string $userId, int $dimensionId): string {
		foreach ($this->dimensions->all($userId) as $dimension) {
			if ($dimension->getId() === $dimensionId) {
				return $this->dimensions->label($dimension, false);
			}
		}
		return $this->l10n->t('Kostenstelle');
	}
}
