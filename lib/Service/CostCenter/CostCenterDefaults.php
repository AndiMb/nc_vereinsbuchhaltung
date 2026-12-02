<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceLineMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\IL10N;

/**
 * Vorgabe-Kostenstellen aus Stammdaten (Importregeln, später Rechnungszeilen
 * und Beitragsgruppen) in eine Verteilung übersetzen – oder eben nicht.
 *
 * Eine Vorgabe scheitert weich: ist das Modul aus, die Kostenstelle inaktiv
 * oder gelöscht, oder trägt das Konto der Zeile keine Kostenstelle, kommt
 * `null` heraus. Für den {@see LineAllocationWriter} heißt das "nichts
 * gesagt"; die Buchung entsteht ohne Kostenstelle. Kein Import, keine
 * Zahlung und kein Einzug soll an einer Kostenstelle scheitern.
 *
 * Vorgaben tragen vorerst genau einen Wert und gelten daher nur für Werte der
 * Standarddimension; ist diese inaktiv, ist nichts nutzbar.
 *
 * Außerdem die Gegenrichtung: wo eine Kostenstelle als Vorgabe eingetragen
 * ist ({@see usage()}), damit sie nicht gelöscht wird, solange etwas auf sie
 * zeigt.
 */
class CostCenterDefaults {

	/** @var array<string, list<int>> je Bestand die nutzbaren Kostenstellen, für die Dauer des Requests */
	private array $usable = [];

	public function __construct(
		private CostCenterSettings $settings,
		private BookingCostCenterMapper $costCenters,
		private AccountMapper $accounts,
		private RuleMapper $rules,
		private DimensionService $dimensions,
		private IL10N $l10n,
		private ?InvoiceLineMapper $invoiceLines = null,
		private ?ContributionGroupMapper $contributionGroups = null,
	) {
	}

	/**
	 * Der ganze Betrag auf eine Vorgabe-Kostenstelle.
	 *
	 * @return list<array{costCenterId:int, amountCents:int}>|null null, wenn die Vorgabe fehlt oder nicht anwendbar ist
	 */
	public function fullAllocation(string $userId, ?int $costCenterId, int $accountId, int $amountCents): ?array {
		if ($costCenterId === null || $amountCents <= 0) {
			return null;
		}
		if (!in_array($costCenterId, $this->usableIds($userId), true)) {
			return null;
		}
		if (!$this->carries($userId, $accountId)) {
			return null;
		}
		return [['costCenterId' => $costCenterId, 'amountCents' => $amountCents]];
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
	 * Kostenstellen, die sich neu zuordnen lassen: die aktiven Werte der
	 * Standarddimension, und nur bei eingeschaltetem Modul und aktiver
	 * Standarddimension.
	 *
	 * @return list<int>
	 */
	public function usableIds(string $userId): array {
		if (!$this->settings->isEnabled()) {
			return [];
		}
		if (!isset($this->usable[$userId])) {
			$ids = [];
			$defaultDimension = $this->dimensions->ensureDefault($userId);
			if ($defaultDimension->isActive()) {
				$dimensionOf = $this->dimensions->valueDimensions($userId);
				foreach ($this->costCenters->findAll($userId) as $costCenter) {
					if ($costCenter->isActive() && ($dimensionOf[$costCenter->getId()] ?? null) === $defaultDimension->getId()) {
						$ids[] = $costCenter->getId();
					}
				}
			}
			$this->usable[$userId] = $ids;
		}
		return $this->usable[$userId];
	}

	/**
	 * Alle vorhandenen Kostenstellen, auch inaktive – für Stammdaten, an denen
	 * eine einmal gewählte Kostenstelle stehen bleiben darf.
	 *
	 * @return list<int>
	 */
	public function knownIds(string $userId): array {
		return array_map(static fn ($costCenter): int => $costCenter->getId(), $this->costCenters->findAll($userId));
	}

	/**
	 * Ob sich die Kostenstelle als Vorgabe in Stammdaten eintragen lässt.
	 *
	 * @return string|null Fehlercode `disabled` (Modul aus) oder `unknown`; bei einem Wert einer
	 *                     anderen Dimension der fertige Hinweistext; sonst null
	 */
	public function assignableError(string $userId, int $costCenterId): ?string {
		if (!$this->settings->isEnabled()) {
			return 'disabled';
		}
		if (!in_array($costCenterId, $this->knownIds($userId), true)) {
			return 'unknown';
		}
		return $this->dimensionError($userId, $costCenterId);
	}

	/**
	 * Hinweistext, wenn der Wert nicht zur Standarddimension gehört, sonst null.
	 * Für Stammdaten, die den Wert selbst auf Bekanntheit prüfen.
	 */
	public function dimensionError(string $userId, int $costCenterId): ?string {
		$defaultDimension = $this->dimensions->ensureDefault($userId);
		if (($this->dimensions->valueDimensions($userId)[$costCenterId] ?? null) !== $defaultDimension->getId()) {
			return $this->l10n->t('Vorgaben sind vorerst nur für „%1$s“ möglich.', [$this->dimensions->label($defaultDimension)]);
		}
		return null;
	}

	/**
	 * Nachschlagetabelle für Importe: Kürzel oder Name (klein) => ID, nur
	 * nutzbare Kostenstellen der Standarddimension. Das Kürzel geht dem Namen vor. null bei
	 * ausgeschaltetem Modul – der Aufrufer verhält sich dann wie zuvor.
	 *
	 * @return array<string, int>|null
	 */
	public function lookup(string $userId): ?array {
		if (!$this->settings->isEnabled()) {
			return null;
		}
		$usable = $this->usableIds($userId);
		$active = array_filter($this->costCenters->findAll($userId), static fn ($costCenter): bool => in_array($costCenter->getId(), $usable, true));
		$map = [];
		foreach ($active as $costCenter) {
			$map[mb_strtolower(trim((string)$costCenter->getName()))] = $costCenter->getId();
		}
		foreach ($active as $costCenter) {
			$map[mb_strtolower(trim((string)$costCenter->getCode()))] = $costCenter->getId();
		}
		return $map;
	}

	/**
	 * Wo die Kostenstelle als Vorgabe eingetragen ist.
	 *
	 * @return array<string, int> Art => Anzahl
	 */
	public function usage(int $costCenterId): array {
		return [
			'rules' => $this->rules->countByCostCenter($costCenterId),
			'invoiceLines' => $this->invoiceLines?->countByBookingCostCenter($costCenterId) ?? 0,
			'contributionGroups' => $this->contributionGroups?->countByBookingCostCenter($costCenterId) ?? 0,
		];
	}
}
