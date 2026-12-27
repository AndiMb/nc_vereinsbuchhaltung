<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCP\AppFramework\Db\Entity;
use OCP\IL10N;

/**
 * Zuweisung – zeitraumbehaftete n:m-Kante Mitglied↔Beitragsgruppe, siehe Spec
 * §2.2 „Zuweisung (Assignment)". Der Zeitraum (validFrom/validTo) *ist* der
 * Status: eine Zuweisung ohne validTo (oder mit validTo in der Zukunft) ist
 * aktiv. Mehrere Zuweisungen pro Mitglied sind erlaubt (Basis + Sparte +
 * Förderbeitrag); keine zeitlich überlappende Doppelzuweisung zur selben
 * Gruppe (siehe AssignmentService::assertNoOverlap()).
 *
 * `minMonthlyAmountOverrideCents` ersetzt die Gruppen-Untergrenze **in beide
 * Richtungen**, wenn gesetzt – nur `buchhalter` darf ihn setzen
 * (AssignmentService::setMinAmountOverride()).
 *
 * Enum-Sprachentscheidung `paymentMethod` (siehe Assignment::PAYMENT_METHODS
 * und PR-Beschreibung): `direct_debit`/`ueberweisung` – Spec §13.1 nennt
 * dieses Paar wörtlich als Beispiel für „englisch wo Technik (SEPA-Fachwort),
 * deutsch wo Fachbegriff (Überweisung ist ein ganz normales deutsches Wort)".
 *
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method int getGroupId()
 * @method void setGroupId(int $groupId)
 * @method int getIntervalMonths()
 * @method void setIntervalMonths(int $intervalMonths)
 * @method int getMonthlyAmountCents()
 * @method void setMonthlyAmountCents(int $monthlyAmountCents)
 * @method int|null getMinMonthlyAmountOverrideCents()
 * @method void setMinMonthlyAmountOverrideCents(?int $minMonthlyAmountOverrideCents)
 * @method int|null getAnnualAmountCents()
 * @method void setAnnualAmountCents(?int $annualAmountCents)
 * @method int|null getIntervalAmountCents()
 * @method void setIntervalAmountCents(?int $intervalAmountCents)
 * @method int|null getMinAnnualOverrideCents()
 * @method void setMinAnnualOverrideCents(?int $minAnnualOverrideCents)
 * @method string|null getOverrideReason()
 * @method void setOverrideReason(?string $overrideReason)
 * @method string getPaymentMethod()
 * @method void setPaymentMethod(string $paymentMethod)
 * @method string getValidFrom()
 * @method void setValidFrom(string $validFrom)
 * @method string|null getValidTo()
 * @method void setValidTo(?string $validTo)
 * @method string|null getProofDue()
 * @method void setProofDue(?string $proofDue)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 */
class Assignment extends Entity implements \JsonSerializable {
	// Bewusst ohne "realistische" Standardwerte fuer intervalMonths/
	// monthlyAmountCents/paymentMethod (siehe ausfuehrliche Begruendung in
	// ContributionGroup.php): Entity::setter() markiert ein Feld nur als
	// geaendert, wenn sich der neue Wert vom aktuellen PHP-Property-Wert
	// unterscheidet, und QBMapper::insert() schreibt nur geaenderte Felder.
	// intervalMonths=12 ist der mit Abstand haeufigste Turnus, ein frisch
	// angelegtes Assignment mit Turnus 12 wuerde die Spalte sonst
	// stillschweigend aus dem INSERT auslassen und an der
	// NOT-NULL-Constraint scheitern. AssignmentService::create() setzt alle
	// diese Felder ohnehin immer explizit, ein Default von null ist deshalb
	// gefahrlos.
	protected $memberId;
	protected $groupId;
	protected $intervalMonths;
	protected $monthlyAmountCents;
	protected $minMonthlyAmountOverrideCents;
	// Jahresbetrag und individuelle Jahres-Untergrenze (Issue #270): genau bei
	// Zuweisungen zu einer Gruppe mit Jahresbetrag gefüllt. monthlyAmountCents
	// trägt dort den gerundeten Zwölftel-Wert, gerechnet wird mit dem
	// Jahresbetrag (siehe ContributionAmount).
	protected $annualAmountCents;
	protected $minAnnualOverrideCents;
	// Betrag je Einzug einer regelmäßigen Spende (#406), genau bei Zuweisungen
	// zu einer Spendengruppe gefüllt. 25 € im Quartal lassen sich nicht ohne
	// Rest auf Monate verteilen; monthlyAmountCents trägt nur den gerundeten Wert.
	protected $intervalAmountCents;
	protected $overrideReason;
	protected $paymentMethod;
	protected $validFrom;
	protected $validTo;
	// Ermäßigter Beitrag: bis zu diesem Tag wartet der Verein auf einen (neuen) Nachweis; leer = keiner angefordert.
	protected $proofDue;
	protected $createdAt;

	public const PAYMENT_METHOD_DIRECT_DEBIT = 'direct_debit';
	public const PAYMENT_METHOD_TRANSFER = 'ueberweisung';
	public const PAYMENT_METHODS = [self::PAYMENT_METHOD_DIRECT_DEBIT, self::PAYMENT_METHOD_TRANSFER];

	/** Anzeigename einer Zahlungsart – eine Stelle für Datenübersicht, Activity-Feed und Co. */
	public static function paymentMethodName(string $method, IL10N $l10n): string {
		return match ($method) {
			self::PAYMENT_METHOD_DIRECT_DEBIT => $l10n->t('Lastschrift'),
			self::PAYMENT_METHOD_TRANSFER => $l10n->t('Überweisung'),
			default => $method,
		};
	}

	public function __construct() {
		$this->addType('memberId', 'integer');
		$this->addType('groupId', 'integer');
		$this->addType('intervalMonths', 'integer');
		$this->addType('monthlyAmountCents', 'integer');
		$this->addType('minMonthlyAmountOverrideCents', 'integer');
		$this->addType('annualAmountCents', 'integer');
		$this->addType('minAnnualOverrideCents', 'integer');
		$this->addType('intervalAmountCents', 'integer');
	}

	/** Regelmäßige Spende (#406)? */
	public function isDonation(): bool {
		return $this->intervalAmountCents !== null;
	}

	/** Worauf sich {@see amountCents()} bezieht, dieselben Werte wie {@see ContributionGroup::basis()}. */
	public function amountBasis(): string {
		if ($this->isDonation()) {
			return ContributionGroup::BASIS_INTERVAL;
		}
		return $this->isAnnual() ? ContributionGroup::BASIS_YEAR : ContributionGroup::BASIS_MONTH;
	}

	/** Trägt die Zuweisung einen Jahresbetrag (Gruppe mit Jahresbetrag, Issue #270)? */
	public function isAnnual(): bool {
		return $this->annualAmountCents !== null;
	}

	/** Beitrag in der Betragsangabe der Gruppe: Jahresbetrag bei Jahresgruppen, Betrag je Einzug bei Spenden, sonst Monatsbetrag. */
	public function amountCents(): int {
		return (int)($this->intervalAmountCents ?? $this->annualAmountCents ?? $this->monthlyAmountCents);
	}

	/** Die geltende Untergrenze in der Betragsangabe der Gruppe; die individuelle ersetzt die der Gruppe vollständig. */
	public function effectiveMinAmountCents(ContributionGroup $group): int {
		if ($group->isAnnual()) {
			return $this->minAnnualOverrideCents ?? $group->minAmountCents();
		}
		return $this->effectiveMinMonthlyAmountCents($group);
	}

	/** „der Zeitraum ist der Status" – analog zu Member::isActive(). */
	public function isActive(?string $today = null): bool {
		$today ??= ClubClock::todayFromSystemClock();
		if ($this->validFrom > $today) {
			return false;
		}
		return $this->validTo === null || $this->validTo >= $today;
	}

	/** Die für diese Zuweisung geltende Untergrenze: Override ersetzt die Gruppen-Untergrenze vollständig. */
	public function effectiveMinMonthlyAmountCents(ContributionGroup $group): int {
		return $this->minMonthlyAmountOverrideCents ?? $group->getMinMonthlyAmountCents();
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'memberId' => $this->memberId,
			'groupId' => $this->groupId,
			'intervalMonths' => $this->intervalMonths,
			'monthlyAmountCents' => $this->monthlyAmountCents,
			'monthlyAmount' => $this->monthlyAmountCents / 100,
			'minMonthlyAmountOverrideCents' => $this->minMonthlyAmountOverrideCents,
			'minMonthlyAmountOverride' => $this->minMonthlyAmountOverrideCents !== null ? $this->minMonthlyAmountOverrideCents / 100 : null,
			'annualAmountCents' => $this->annualAmountCents,
			'annualAmount' => $this->annualAmountCents !== null ? $this->annualAmountCents / 100 : null,
			'intervalAmountCents' => $this->intervalAmountCents,
			'intervalAmount' => $this->intervalAmountCents !== null ? $this->intervalAmountCents / 100 : null,
			'minAnnualAmountOverrideCents' => $this->minAnnualOverrideCents,
			'minAnnualAmountOverride' => $this->minAnnualOverrideCents !== null ? $this->minAnnualOverrideCents / 100 : null,
			'overrideReason' => $this->overrideReason,
			'paymentMethod' => $this->paymentMethod,
			'validFrom' => $this->validFrom,
			'validTo' => $this->validTo,
			'active' => $this->isActive(),
			'createdAt' => $this->createdAt,
		];
	}
}
