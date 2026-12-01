<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Buchungsdimensionen (#354): freie Achsen neben den Kostenstellen.
 *
 * Jeder Bestand hat genau eine Standarddimension, die zunächst „Kostenstellen“
 * heißt, ohne dass ein Name gespeichert wäre. Werte ohne Dimension
 * (`dimension_id IS NULL`) zählen überall zu ihr.
 */
class DimensionService {

	/** Höchstzahl der Dimensionen je Bestand. */
	public const MAX = 6;

	/** @var array<string, Dimension> Standarddimension je Benutzer, je Request */
	private array $defaults = [];

	public function __construct(
		private DimensionMapper $mapper,
		private BookingCostCenterMapper $values,
		private IL10N $l10n,
	) {
	}

	/**
	 * Legt die Standarddimension an, falls es keine gibt, und ordnet ihr alle
	 * Werte ohne Dimension zu. Wiederholbar ohne Wirkung.
	 */
	public function ensureDefault(string $userId): Dimension {
		if (isset($this->defaults[$userId])) {
			return $this->defaults[$userId];
		}
		$default = $this->mapper->findDefault($userId);
		if ($default === null) {
			$default = new Dimension();
			$default->setUserId($userId);
			$default->setName(null);
			$default->setSingular(null);
			$default->setSortOrder(0);
			$default->setActive(true);
			$default->setIsDefault(true);
			$default = $this->mapper->insert($default);
		}
		$this->values->attachOrphans($userId, $default->getId());
		return $this->defaults[$userId] = $default;
	}

	/**
	 * @return list<Dimension> nach Reihenfolge, dann ID
	 */
	public function all(string $userId): array {
		$this->ensureDefault($userId);
		return $this->mapper->findAll($userId);
	}

	/**
	 * @param int|null $dimensionId `null` = Standarddimension
	 * @throws DoesNotExistException
	 */
	public function resolve(string $userId, ?int $dimensionId): Dimension {
		if ($dimensionId === null) {
			return $this->ensureDefault($userId);
		}
		$this->ensureDefault($userId);
		return $this->mapper->find($dimensionId, $userId);
	}

	/** Mehr als eine Dimension im Bestand, aktiv oder nicht. */
	public function multiple(string $userId): bool {
		return count($this->all($userId)) > 1;
	}

	public function label(Dimension $dimension, bool $plural = true): string {
		$stored = $plural ? $dimension->getName() : $dimension->getSingular();
		if ($stored !== null && $stored !== '') {
			return $stored;
		}
		return $plural ? $this->l10n->t('Kostenstellen') : $this->l10n->t('Kostenstelle');
	}

	/** Spaltenüberschrift im CSV: nie übersetzt, damit die Datei stabil bleibt. */
	public function csvLabel(Dimension $dimension): string {
		$name = $dimension->getName();
		return $name !== null && $name !== '' ? $name : 'Kostenstellen';
	}

	/**
	 * @return array<int, int> Wert-ID => Dimensions-ID
	 */
	public function valueDimensions(string $userId): array {
		$defaultId = $this->ensureDefault($userId)->getId();
		$map = [];
		foreach ($this->values->findAll($userId) as $value) {
			$map[$value->getId()] = $value->dimensionIdOr($defaultId);
		}
		return $map;
	}

	/**
	 * @return list<int>
	 */
	public function inactiveIds(string $userId): array {
		$ids = [];
		foreach ($this->all($userId) as $dimension) {
			if (!$dimension->isActive()) {
				$ids[] = $dimension->getId();
			}
		}
		return $ids;
	}
}
