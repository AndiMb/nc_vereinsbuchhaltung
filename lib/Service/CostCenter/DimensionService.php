<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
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

	/** Länge der Spalten `name`/`singular` (Migration 000190), in Zeichen. */
	public const NAME_MAX_LENGTH = 64;

	/** Erlaubter Bereich für `sort_order` – weit innerhalb einer INTEGER-Spalte. */
	public const SORT_ORDER_LIMIT = 1000000;

	/** @var array<string, Dimension> Standarddimension je Benutzer, je Request */
	private array $defaults = [];

	public function __construct(
		private DimensionMapper $mapper,
		private BookingCostCenterMapper $values,
		private IL10N $l10n,
		private CostCenterSettings $settings,
		private AuditService $audit,
		private ?AccountRequiredDimensionMapper $required = null,
	) {
	}

	/**
	 * Legt eine Dimension am Ende der Reihenfolge an.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function create(string $userId, string $name, string $singular): Dimension {
		$this->assertEnabled();
		$name = $this->clean($name);
		$singular = $this->clean($singular);
		if ($name === '' || $singular === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte eine Bezeichnung in Mehrzahl und Einzahl angeben.'));
		}
		$existing = $this->all($userId);
		if (count($existing) >= self::MAX) {
			throw new \InvalidArgumentException($this->l10n->t('Mehr als %1$s Dimensionen sind nicht möglich.', [self::MAX]));
		}
		$this->assertNameFree($existing, $name, null);

		$sortOrder = 0;
		foreach ($existing as $other) {
			$sortOrder = max($sortOrder, $other->getSortOrder());
		}
		$dimension = new Dimension();
		$dimension->setUserId($userId);
		$dimension->setName($name);
		$dimension->setSingular($singular);
		$dimension->setSortOrder($sortOrder + 1);
		$dimension->setActive(true);
		$dimension->setIsDefault(false);
		$dimension = $this->mapper->insert($dimension);
		$this->audit->log('Dimension angelegt', 'dimension', $dimension->getId(), [
			'name' => $name,
			'singular' => $singular,
		]);
		return $dimension;
	}

	/**
	 * Benennt um, (de)aktiviert und ordnet neu. Nur die Standarddimension darf
	 * unbenannt bleiben (beide Bezeichnungen leer).
	 *
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es die Dimension nicht (mehr) gibt
	 */
	public function update(int $id, string $userId, ?string $name, ?string $singular, bool $active, ?int $sortOrder = null): Dimension {
		$this->assertEnabled();
		$this->ensureDefault($userId);
		$dimension = $this->mapper->find($id, $userId);
		$name = $this->clean($name ?? '');
		$singular = $this->clean($singular ?? '');
		if ($dimension->isDefault() && $name === '' && $singular === '') {
			$dimension->setName(null);
			$dimension->setSingular(null);
		} else {
			if ($name === '' || $singular === '') {
				throw new \InvalidArgumentException($this->l10n->t('Bitte eine Bezeichnung in Mehrzahl und Einzahl angeben.'));
			}
			$this->assertNameFree($this->mapper->findAll($userId), $name, $dimension->getId());
			$dimension->setName($name);
			$dimension->setSingular($singular);
		}
		if ($sortOrder !== null && abs($sortOrder) > self::SORT_ORDER_LIMIT) {
			throw new \InvalidArgumentException($this->l10n->t('Die Reihenfolge ist ungültig.'));
		}
		if ($dimension->isActive() && !$active) {
			$this->assertAnotherActive($userId, $dimension->getId());
		}
		$dimension->setActive($active);
		if ($sortOrder !== null) {
			$dimension->setSortOrder($sortOrder);
		}
		$dimension = $this->mapper->update($dimension);
		if ($dimension->isDefault()) {
			// Der Zwischenspeicher darf nach dem Schreiben keinen alten Stand liefern.
			$this->defaults[$userId] = $dimension;
		}
		$this->audit->log('Dimension geändert', 'dimension', $dimension->getId(), [
			'name' => $dimension->getName(),
			'singular' => $dimension->getSingular(),
			'aktiv' => $active,
			'reihenfolge' => $dimension->getSortOrder(),
		]);
		return $dimension;
	}

	/**
	 * Löscht eine Dimension ohne Einträge; die Standarddimension bleibt immer.
	 *
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es die Dimension nicht (mehr) gibt
	 */
	public function delete(int $id, string $userId): void {
		$this->assertEnabled();
		$this->ensureDefault($userId);
		$dimension = $this->mapper->find($id, $userId);
		if ($dimension->isDefault()) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Dimension lässt sich nicht löschen, nur umbenennen oder deaktivieren.'));
		}
		if ($this->values->countByDimension($dimension->getId(), $userId) > 0) {
			throw new \InvalidArgumentException($this->l10n->t('Die Dimension hat noch Einträge. Löschen Sie diese zuerst oder deaktivieren Sie die Dimension.'));
		}
		if ($dimension->isActive()) {
			$this->assertAnotherActive($userId, $dimension->getId());
		}
		$this->required?->deleteByDimension($dimension->getId());
		$this->mapper->delete($dimension);
		$this->audit->log('Dimension gelöscht', 'dimension', $id, [
			'name' => $dimension->getName(),
			'singular' => $dimension->getSingular(),
		]);
	}

	/**
	 * @return list<array{id:int,name:?string,singular:?string,sortOrder:int,active:bool,isDefault:bool,valueCount:int}>
	 */
	public function listWithCounts(string $userId): array {
		$rows = [];
		foreach ($this->all($userId) as $dimension) {
			$rows[] = [
				'id' => $dimension->getId(),
				'name' => $dimension->getName(),
				'singular' => $dimension->getSingular(),
				'sortOrder' => $dimension->getSortOrder(),
				'active' => $dimension->isActive(),
				'isDefault' => $dimension->isDefault(),
				// Werte ohne Dimension (NULL) gehören zur Standarddimension.
				'valueCount' => $this->values->countByDimension($dimension->getId(), $userId, $dimension->isDefault()),
			];
		}
		return $rows;
	}

	private function assertEnabled(): void {
		if (!$this->settings->isEnabled()) {
			throw new \InvalidArgumentException($this->l10n->t('Kostenstellen sind in den Einstellungen ausgeschaltet.'));
		}
	}

	/**
	 * Bezeichnung ohne Rand; zu lang wird abgelehnt statt still gekürzt.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function clean(string $text): string {
		$text = trim($text);
		if (mb_strlen($text, 'UTF-8') > self::NAME_MAX_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Eine Bezeichnung darf höchstens %1$s Zeichen lang sein.', [self::NAME_MAX_LENGTH]));
		}
		return $text;
	}

	/**
	 * Ohne aktive Dimension gäbe es nirgends mehr ein Feld für die Zuordnung,
	 * und die Vorgaben fielen still weg – deshalb bleibt mindestens eine aktiv.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function assertAnotherActive(string $userId, int $exceptId): void {
		foreach ($this->mapper->findAll($userId) as $other) {
			if ($other->getId() !== $exceptId && $other->isActive()) {
				return;
			}
		}
		throw new \InvalidArgumentException($this->l10n->t('Mindestens eine Dimension muss aktiv bleiben.'));
	}

	/**
	 * @param list<Dimension> $dimensions
	 */
	private function assertNameFree(array $dimensions, string $name, ?int $exceptId): void {
		$wanted = mb_strtolower($name);
		foreach ($dimensions as $other) {
			if ($other->getId() === $exceptId) {
				continue;
			}
			if (mb_strtolower(trim($this->label($other))) === $wanted) {
				throw new \InvalidArgumentException($this->l10n->t('Eine Dimension mit dieser Bezeichnung gibt es schon.'));
			}
		}
	}

	/**
	 * Die Standarddimension des Bestands; gibt es keine, wird sie angelegt.
	 *
	 * Ohne eindeutigen Index können zwei gleichzeitige Abrufe je eine anlegen.
	 * Deshalb wird nach dem Anlegen neu gelesen: die kleinste ID gilt, jede
	 * weitere wird zusammengeführt (siehe mergeSurplusDefaults()). Dasselbe
	 * heilt einen Bestand, in dem es schon mehrere gibt.
	 *
	 * Werte ohne Dimension (`NULL`) zählen beim Lesen ohnehin zu ihr; fest
	 * zugeordnet werden sie nur, wenn sich hier etwas geändert hat – nicht bei
	 * jedem Abruf.
	 */
	public function ensureDefault(string $userId): Dimension {
		if (isset($this->defaults[$userId])) {
			return $this->defaults[$userId];
		}
		$defaults = $this->mapper->findDefaults($userId);
		$changed = false;
		if ($defaults === []) {
			$created = $this->mapper->insert(Dimension::unnamedDefault($userId));
			$defaults = $this->mapper->findDefaults($userId) ?: [$created];
			$changed = true;
		}
		$default = $defaults[0];
		if (count($defaults) > 1) {
			$this->mergeSurplusDefaults($userId, $default, array_slice($defaults, 1));
			$changed = true;
		}
		if ($changed) {
			$this->values->attachOrphans($userId, $default->getId());
		}
		return $this->defaults[$userId] = $default;
	}

	/**
	 * Überzählige Standarddimensionen: eine unbenannte gibt ihre Werte an die
	 * gültige ab und verschwindet; eine schon umbenannte trägt Nutzerdaten und
	 * bleibt als normale Dimension stehen.
	 *
	 * @param list<Dimension> $surplus
	 */
	private function mergeSurplusDefaults(string $userId, Dimension $canonical, array $surplus): void {
		foreach ($surplus as $dimension) {
			if ($this->isUnnamed($dimension)) {
				$this->values->moveValues($userId, $dimension->getId(), $canonical->getId());
				$this->mapper->delete($dimension);
			} else {
				$dimension->setIsDefault(false);
				$this->mapper->update($dimension);
			}
		}
	}

	private function isUnnamed(Dimension $dimension): bool {
		return ($dimension->getName() ?? '') === '' && ($dimension->getSingular() ?? '') === '';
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
		// Erst die Werte, dann (in dimensionsOf) die Dimensionen: so kann ein
		// Wert in einer gerade erst angelegten Dimension nicht als verwaist gelten.
		return $this->dimensionsOf($userId, $this->values->findAll($userId));
	}

	/**
	 * Die Dimension jedes übergebenen Werts. Ohne Dimension (`NULL`) zählt ein
	 * Wert zur Standarddimension – ebenso, wenn es seine Dimension nicht mehr
	 * gibt. Das kann beim ersten Zugriff auf einen Bestand entstehen, wenn ein
	 * Abruf Werte an eine überzählige Standarddimension hängt, während ein
	 * anderer sie gerade zusammenführt und löscht. Solche Werte stünden sonst
	 * in keinem Stammdatenblock; sie werden hier auch fest neu zugeordnet.
	 *
	 * Die Werte müssen vor dem Aufruf gelesen sein (siehe valueDimensions()).
	 *
	 * @param iterable<BookingCostCenter> $values
	 * @return array<int, int> Wert-ID => Dimensions-ID
	 */
	public function dimensionsOf(string $userId, iterable $values): array {
		$defaultId = $this->ensureDefault($userId)->getId();
		$known = [];
		foreach ($this->mapper->findAll($userId) as $dimension) {
			$known[$dimension->getId()] = true;
		}
		if (!isset($known[$defaultId])) {
			// Die gemerkte Standarddimension ist inzwischen zusammengeführt worden.
			unset($this->defaults[$userId]);
			$defaultId = $this->ensureDefault($userId)->getId();
			$known[$defaultId] = true;
		}
		$map = [];
		$gone = [];
		foreach ($values as $value) {
			$dimensionId = $value->dimensionIdOr($defaultId);
			if (!isset($known[$dimensionId])) {
				$gone[$dimensionId] = true;
				$dimensionId = $defaultId;
			}
			$map[$value->getId()] = $dimensionId;
		}
		foreach (array_keys($gone) as $goneId) {
			$this->values->moveValues($userId, $goneId, $defaultId);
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
