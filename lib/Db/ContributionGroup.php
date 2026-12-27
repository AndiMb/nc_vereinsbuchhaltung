<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Beitragsgruppe – trägt das Regelwerk (Betrag, Untergrenze, erlaubte
 * Turnusse), siehe Spec §2.2 „Beitragsgruppe (Contribution Group)" unter
 * docs/specs/beitraege-sepa-modul-spec.md. Bewusst **keine Historisierung**: was
 * ein Mitglied wann schuldete, steht in der Forderung (vbh_open_items), nicht
 * an der Gruppe. Löste das frühere, flache `vbh_membership_fees` fachlich ab
 * (siehe Migration 000138); die alte Tabelle fiel mit Migration 000157 weg.
 *
 * `allowedIntervals` speichert eine Teilmenge von {1,2,3,4,6,12} (Teiler von
 * 12, siehe auch {@see \OCA\Vereinsbuchhaltung\Service\PeriodRule::LENGTHS}
 * für dasselbe Muster bei Geschäftsjahren) als sortierte Komma-Liste in der
 * Datenbank – {@see getAllowedIntervalsArray()}/{@see setAllowedIntervalsArray()}
 * sind die eigentliche Schnittstelle dafür.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method int getMinMonthlyAmountCents()
 * @method void setMinMonthlyAmountCents(int $minMonthlyAmountCents)
 * @method int getDefaultMonthlyAmountCents()
 * @method void setDefaultMonthlyAmountCents(int $defaultMonthlyAmountCents)
 * @method string getAllowedIntervals()
 * @method void setAllowedIntervals(string $allowedIntervals)
 * @method int getDefaultInterval()
 * @method void setDefaultInterval(int $defaultInterval)
 * @method bool getIsActive()
 * @method void setIsActive(bool $isActive)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method int|null getBookingCcId()
 * @method void setBookingCcId(?int $bookingCcId)
 * @method string|null getAmountBasis()
 * @method void setAmountBasis(string $amountBasis)
 * @method bool|null getProrate()
 * @method void setProrate(bool $prorate)
 * @method string|null getClaimType()
 * @method void setClaimType(?string $claimType)
 * @method int|null getAccountId()
 * @method void setAccountId(?int $accountId)
 * @method string|null getPrenotifyAddress()
 * @method void setPrenotifyAddress(?string $prenotifyAddress)
 * @method string|null getPrenotifySubject()
 * @method void setPrenotifySubject(?string $prenotifySubject)
 * @method string|null getPrenotifyBody()
 * @method void setPrenotifyBody(?string $prenotifyBody)
 * @method int|null getFallbackGroupId()
 * @method void setFallbackGroupId(?int $fallbackGroupId)
 * @method string|null getProofHint()
 * @method void setProofHint(?string $proofHint)
 * @method bool|null getSelfApply()
 * @method void setSelfApply(bool $selfApply)
 * @method int|null getMinAnnualAmountCents()
 * @method void setMinAnnualAmountCents(?int $minAnnualAmountCents)
 * @method int|null getDefaultAnnualAmountCents()
 * @method void setDefaultAnnualAmountCents(?int $defaultAnnualAmountCents)
 */
class ContributionGroup extends Entity implements \JsonSerializable {
	// Bewusst ohne "realistische" Standardwerte (siehe Entity::setter():
	// `if ($args[0] === $this->$name) { return; }` markiert ein Feld nur als
	// geaendert, wenn sich der Wert vom aktuellen PHP-Property-Wert
	// unterscheidet). QBMapper::insert() schreibt nur als geaendert markierte
	// Felder in die INSERT-Anweisung - ein neu angelegtes Objekt, dessen
	// Setter zufaellig denselben Wert wie der Klassen-Default bekommt (z.B.
	// allowedIntervals='1,12', defaultInterval=12 - beides die verbreitetsten
	// Werte ueberhaupt), wuerde diese Spalte sonst stillschweigend aus dem
	// INSERT auslassen und an der NOT-NULL-Constraint scheitern (beobachtet:
	// SQLSTATE[23000] NOT NULL constraint failed: allowed_intervals). Alle
	// Felder hier werden von ContributionGroupService::applyFields() vor
	// jedem insert()/update() explizit gesetzt, ein Default von null ist
	// deshalb gefahrlos und schliesst die Kollision aus.
	protected $name;
	protected $minMonthlyAmountCents;
	protected $defaultMonthlyAmountCents;
	protected $allowedIntervals;
	protected $defaultInterval;
	protected $isActive;
	protected $createdAt;
	// bookingCcId setzt applyFields() nicht: die Spalte ist nullable, ein nicht
	// gesetzter Wert fehlt im INSERT und bleibt NULL.
	protected $bookingCcId;
	// Betragsangabe (Issue #270): 'month' (Vorgabe der Spalte) oder 'year'.
	// Die Jahresspalten sind genau bei Jahresgruppen gefüllt; die
	// Monatsspalten tragen dort den gerundeten Zwölftel-Wert.
	protected $amountBasis;
	protected $prorate;
	protected $minAnnualAmountCents;
	protected $defaultAnnualAmountCents;
	// Forderungstyp der Gruppe (#406): leer oder 'beitrag', sonst 'spende'.
	protected $claimType;
	// Erlöskonto der Spendengruppe; leer = Standardkonto für Spenden.
	protected $accountId;
	// Abweichende Vorabinfo (#405), leer = allgemeine Vorlage (PreNotificationTemplate).
	protected $prenotifyAddress;
	protected $prenotifySubject;
	protected $prenotifyBody;

	// Ermäßigter Beitrag: die normale Gruppe, in die ein Mitglied ohne gültigen Nachweis wechselt. Leer = nicht ermäßigt.
	protected $fallbackGroupId;
	// Was als Nachweis gilt, für Mails und „Mein Bereich“ (z. B. „Immatrikulationsbescheinigung“).
	protected $proofHint;
	// Dürfen Mitglieder diese Ermäßigung in „Mein Bereich“ beantragen? Ohne Angabe: ja.
	protected $selfApply;

	public const BASIS_MONTH = 'month';
	public const BASIS_YEAR = 'year';
	/** Betrag je Einzug – nur bei Spendengruppen (#406), nie anteilig. */
	public const BASIS_INTERVAL = 'interval';
	public const AMOUNT_BASES = [self::BASIS_MONTH, self::BASIS_YEAR];

	/** Erlaubte Turnuswerte – Teiler von 12 (siehe PeriodRule::LENGTHS). */
	public const VALID_INTERVALS = [1, 2, 3, 4, 6, 12];

	/**
	 * Vorgaben je Dimension (#354), vom Mapper angehängt: Werte-IDs aus
	 * vbh_dim_defaults. `bookingCcId` spiegelt den Wert der Standarddimension.
	 *
	 * @var list<int>
	 */
	private array $defaultsList = [];

	public function __construct() {
		$this->addType('minMonthlyAmountCents', 'integer');
		$this->addType('defaultMonthlyAmountCents', 'integer');
		$this->addType('defaultInterval', 'integer');
		$this->addType('isActive', 'boolean');
		$this->addType('bookingCcId', 'integer');
		$this->addType('prorate', 'boolean');
		$this->addType('minAnnualAmountCents', 'integer');
		$this->addType('defaultAnnualAmountCents', 'integer');
		$this->addType('accountId', 'integer');
		$this->addType('fallbackGroupId', 'integer');
		$this->addType('selfApply', 'boolean');
	}

	/** Ermäßigter Beitrag, für den ein Nachweis nötig ist ({@see \OCA\Vereinsbuchhaltung\Service\ReductionService})? */
	public function isReduced(): bool {
		return $this->fallbackGroupId !== null && !$this->isDonation();
	}

	/** Ist sie die Ermäßigung zu diesem normalen Beitrag? */
	public function isReductionOf(int $groupId): bool {
		return $this->isReduced() && $this->fallbackGroupId === $groupId;
	}

	/** Können Mitglieder die Ermäßigung selbst beantragen? */
	public function allowsApplication(): bool {
		return $this->isReduced() && $this->isActive && $this->selfApply !== false;
	}

	/** Spendengruppe (#406): freiwillige Beträge je Einzug, ohne Untergrenze und ohne Anteilsrechnung. */
	public function isDonation(): bool {
		return $this->claimType === OpenItem::TYPE_DONATION;
	}

	/** Betragsangabe der Gruppe, siehe {@see Assignment::amountBasis()}. */
	public function basis(): string {
		if ($this->isDonation()) {
			return self::BASIS_INTERVAL;
		}
		return $this->isAnnual() ? self::BASIS_YEAR : self::BASIS_MONTH;
	}

	/** Gibt die Gruppe ihre Beträge pro Jahr an (Issue #270)? Ohne Angabe: pro Monat. */
	public function isAnnual(): bool {
		return $this->amountBasis === self::BASIS_YEAR;
	}

	/** Wird ein angebrochenes Beitragsjahr anteilig berechnet? Nur bei Jahresgruppen von Belang; ohne Angabe: ja. */
	public function prorates(): bool {
		return $this->prorate !== false;
	}

	/** Untergrenze in der Betragsangabe der Gruppe: Jahresbetrag bei Jahresgruppen, sonst Monatsbetrag. */
	public function minAmountCents(): int {
		return $this->isAnnual() ? (int)$this->minAnnualAmountCents : (int)$this->minMonthlyAmountCents;
	}

	/** Standardbeitrag in der Betragsangabe der Gruppe. */
	public function defaultAmountCents(): int {
		return $this->isAnnual() ? (int)$this->defaultAnnualAmountCents : (int)$this->defaultMonthlyAmountCents;
	}

	/**
	 * Vorgabe-Kostenstelle (vbh_booking_cc.id, Issue #333): Beiträge dieser
	 * Gruppe werden beim Verbuchen des Einzugs ihr zugeordnet.
	 */
	public function getBookingCostCenterId(): ?int {
		return $this->bookingCcId !== null ? (int)$this->bookingCcId : null;
	}

	/** @param list<int> $valueIds */
	public function setDefaultsList(array $valueIds): void {
		$this->defaultsList = array_values($valueIds);
	}

	/** @return list<int> */
	public function getDefaultsList(): array {
		return $this->defaultsList;
	}

	/** @return int[] aufsteigend sortiert, ohne Duplikate */
	public function getAllowedIntervalsArray(): array {
		if ($this->allowedIntervals === null || $this->allowedIntervals === '') {
			return [];
		}
		$values = array_map('intval', explode(',', $this->allowedIntervals));
		sort($values);
		return array_values(array_unique($values));
	}

	/** @param int[] $intervals */
	public function setAllowedIntervalsArray(array $intervals): void {
		$values = array_values(array_unique(array_map('intval', $intervals)));
		sort($values);
		$this->setAllowedIntervals(implode(',', $values));
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'name' => $this->name,
			'minMonthlyAmountCents' => $this->minMonthlyAmountCents,
			'minMonthlyAmount' => $this->minMonthlyAmountCents / 100,
			'defaultMonthlyAmountCents' => $this->defaultMonthlyAmountCents,
			'defaultMonthlyAmount' => $this->defaultMonthlyAmountCents / 100,
			'allowedIntervals' => $this->getAllowedIntervalsArray(),
			'defaultInterval' => $this->defaultInterval,
			'isActive' => $this->isActive,
			'createdAt' => $this->createdAt,
			'bookingCostCenterId' => $this->getBookingCostCenterId(),
			'defaults' => $this->defaultsList,
			'claimType' => $this->isDonation() ? OpenItem::TYPE_DONATION : OpenItem::TYPE_CONTRIBUTION,
			'accountId' => $this->accountId,
			'fallbackGroupId' => $this->fallbackGroupId,
			'proofHint' => (string)$this->proofHint,
			'selfApply' => $this->selfApply !== false,
			'prenotification' => [
				'address' => (string)$this->prenotifyAddress,
				'subject' => (string)$this->prenotifySubject,
				'body' => (string)$this->prenotifyBody,
			],
			'amountBasis' => $this->basis(),
			'prorate' => $this->prorates(),
			'minAnnualAmountCents' => $this->isAnnual() ? (int)$this->minAnnualAmountCents : null,
			'minAnnualAmount' => $this->isAnnual() ? (int)$this->minAnnualAmountCents / 100 : null,
			'defaultAnnualAmountCents' => $this->isAnnual() ? (int)$this->defaultAnnualAmountCents : null,
			'defaultAnnualAmount' => $this->isAnnual() ? (int)$this->defaultAnnualAmountCents / 100 : null,
		];
	}
}
