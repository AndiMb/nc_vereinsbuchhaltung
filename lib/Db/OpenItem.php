<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCP\AppFramework\Db\Entity;

/**
 * Offener Posten (unbezahlte Forderung, z. B. Mitgliedsbeitrag/Rechnung) mit
 * Fälligkeit. debtor ist Freitext – keine Mitgliederverwaltung in dieser App.
 *
 * mandateId stammt aus dem entfernten flachen Alt-Modul (Mitgliedsbeitrag
 * mit SEPA-Mandat, `vbh_sepa_mandates`) und wird von nichts mehr geschrieben.
 * Die Spalte bleibt bewusst stehen: `vbh_open_items` ist eine geteilte Tabelle
 * der Kern-Buchhaltung und wird laut Spec §1.2 nur additiv migriert; der Wert
 * ist für neue Posten immer NULL und verweist bei alten auf eine nicht mehr
 * vorhandene Tabelle. Mandate des neuen Modells hängen am Einzugsposten
 * (`vbh_debit_items`), nicht am offenen Posten.
 *
 * Seit Migration 000138 (Issue #68) bildet dieselbe Tabelle zusätzlich die
 * „Forderung (Claim)" aus Spec §2.2 ab: die Felder ab {@see getMemberId()}
 * sind additiv und für Alt-Posten (Rechnungen etc.) durchgehend NULL. Eine
 * Forderung erkennt man an gesetztem `memberId` + `type`. Der Zustand einer
 * Forderung ist laut Spec „vollständig abgeleitet, kein Statusfeld" –
 * {@see \OCA\Vereinsbuchhaltung\Service\ClaimStateResolver} leitet ihn aus
 * `status` + den neuen Feldern ab; die bestehende `status`-Spalte bleibt
 * trotzdem die technische Grundlage (Rückwärtskompatibilität mit dem
 * OpenItemService der freien Posten, der weiterhin direkt darauf filtert).
 *
 * @method string getDebtor()
 * @method void setDebtor(string $debtor)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string|null getDueDate()
 * @method void setDueDate(?string $dueDate)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int|null getAccountId()
 * @method void setAccountId(?int $accountId)
 * @method int|null getPaidJournalId()
 * @method void setPaidJournalId(?int $paidJournalId)
 * @method int|null getMandateId()
 * @method void setMandateId(?int $mandateId)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method int|null getMemberId()
 * @method void setMemberId(?int $memberId)
 * @method string|null getType()
 * @method void setType(?string $type)
 * @method int|null getAssignmentId()
 * @method void setAssignmentId(?int $assignmentId)
 * @method string|null getPeriodStart()
 * @method void setPeriodStart(?string $periodStart)
 * @method string|null getPeriodEnd()
 * @method void setPeriodEnd(?string $periodEnd)
 * @method string|null getPrenotifiedAt()
 * @method void setPrenotifiedAt(?string $prenotifiedAt)
 * @method string|null getPrenotifiedBy()
 * @method void setPrenotifiedBy(?string $prenotifiedBy)
 * @method string|null getDeferredUntil()
 * @method void setDeferredUntil(?string $deferredUntil)
 * @method string|null getDeferredReason()
 * @method void setDeferredReason(?string $deferredReason)
 * @method string|null getDeferredBy()
 * @method void setDeferredBy(?string $deferredBy)
 * @method string|null getDeferredAt()
 * @method void setDeferredAt(?string $deferredAt)
 * @method string|null getSettledAt()
 * @method void setSettledAt(?string $settledAt)
 * @method string|null getSettledBy()
 * @method void setSettledBy(?string $settledBy)
 * @method string|null getSettlementNote()
 * @method void setSettlementNote(?string $settlementNote)
 * @method string|null getCancelledAt()
 * @method void setCancelledAt(?string $cancelledAt)
 * @method string|null getCancelledReason()
 * @method void setCancelledReason(?string $cancelledReason)
 * @method int|null getInvoiceId()
 * @method void setInvoiceId(?int $invoiceId)
 * @method string|null getReference()
 * @method void setReference(?string $reference)
 * @method int getSettledCents()
 * @method void setSettledCents(int $settledCents)
 * @method int|null getReimbursementId()
 * @method void setReimbursementId(?int $reimbursementId)
 */
class OpenItem extends Entity implements \JsonSerializable {
	protected $debtor;
	protected $description;
	protected $amountCents = 0;
	protected $dueDate;
	protected $status = 'open';
	protected $accountId;
	protected $paidJournalId;
	protected $mandateId;
	protected $createdAt;

	// Additiv seit Migration 000138 (Claim-Modell, Issue #68) – siehe Klassen-Docblock.
	protected $memberId;
	protected $type;
	protected $assignmentId;
	protected $periodStart;
	protected $periodEnd;
	protected $prenotifiedAt;
	// Wer vermerkt hat, dass der Verein das Mitglied selbst informiert hat (#405); leer bei einer Mail der App.
	protected $prenotifiedBy;
	protected $deferredUntil;
	protected $deferredReason;
	protected $deferredBy;
	protected $deferredAt;
	protected $settledAt;
	protected $settledBy;
	protected $settlementNote;
	protected $cancelledAt;
	protected $cancelledReason;

	// Additiv seit Migration 000164 (Rechnungsmodul, Epic #168).
	protected $invoiceId;
	protected $reference;
	protected $settledCents = 0;

	// Additiv seit Migration 000168 (Auslagenerstattung, docs/specs/reimbursement-design.md).
	protected $reimbursementId;

	/**
	 * Vierter Wert `waived` seit Issue #68 – bewusst weiterhin englisch: die
	 * drei Bestandswerte stammen aus der Zeit vor der Eindeutschungsregel
	 * (Spec §13.1) und werden nicht rückwirkend geändert, der neue Wert bleibt
	 * innerhalb derselben Spalte konsistent dazu.
	 */
	public const STATUSES = ['open', 'paid', 'cancelled', 'waived'];

	/** Claim-Typ (Spec §2.2 „Forderung"): Beitrag vs. sonstige Gebühr. */
	public const TYPE_CONTRIBUTION = 'beitrag';
	public const TYPE_FEE = 'gebuehr';
	/** Regelmäßige oder einzelne Spende (#406): freiwillig, daher ohne Mahnwesen. */
	public const TYPE_DONATION = 'spende';
	public const TYPES = [self::TYPE_CONTRIBUTION, self::TYPE_FEE, self::TYPE_DONATION];

	public function __construct() {
		// Pflichtspalte ohne Datenbank-Vorgabe: auch der Vorgabewert muss im INSERT stehen
		// (der Setter merkt nur geänderte Werte vor, siehe EntityDefaultValueInsertTest).
		$this->markFieldUpdated('amountCents');
		$this->addType('amountCents', 'integer');
		$this->addType('accountId', 'integer');
		$this->addType('paidJournalId', 'integer');
		$this->addType('mandateId', 'integer');
		$this->addType('memberId', 'integer');
		$this->addType('assignmentId', 'integer');
		$this->addType('invoiceId', 'integer');
		$this->addType('settledCents', 'integer');
		$this->addType('reimbursementId', 'integer');
	}

	/**
	 * Gehört der Posten zu einem Auslagenantrag? Dann verwaltet der
	 * ReimbursementService Status und Auszahlung; die generischen Wege des
	 * OpenItemService lehnen ihn ab.
	 */
	public function belongsToReimbursement(): bool {
		return $this->reimbursementId !== null;
	}

	/** @param string|null $today Stichtag JJJJ-MM-TT, sonst der Kalendertag des Vereins (#263) */
	public function isOverdue(?string $today = null): bool {
		return $this->status === 'open' && $this->dueDate !== null && $this->dueDate < ($today ?? ClubClock::todayFromSystemClock());
	}

	/** Ob diese Zeile eine Forderung im Sinne von Issue #68 ist (statt eines freien Alt-Postens). */
	public function isClaim(): bool {
		return $this->memberId !== null && $this->type !== null;
	}

	/**
	 * Ob diese Zeile dem Beitragsmodul gehört, also `memberId` ODER `type` trägt
	 * (Issue #121). Strenger als {@see isClaim()}: das Modul legt beide immer
	 * zusammen an, eine Zeile mit nur einem von beiden gäbe es nur nach einem
	 * Eingriff von außen – sie soll über die generischen Wege trotzdem nicht
	 * bearbeitbar sein, denn ein freier Posten ist sie nicht.
	 */
	public function belongsToClaimModule(): bool {
		return $this->memberId !== null || $this->type !== null;
	}

	/**
	 * Gehört der Posten zu einer Rechnung des Rechnungsmoduls? Dann verwaltet
	 * der InvoiceService Status und Zahlungen; die generischen Wege des
	 * OpenItemService lehnen ihn ab, wie bei Forderungen des Beitragsmoduls.
	 */
	public function belongsToInvoice(): bool {
		return $this->invoiceId !== null;
	}

	public function isDonation(): bool {
		return $this->type === self::TYPE_DONATION;
	}

	/** Noch nicht ausgeglichener Betrag in Cent (nie negativ). */
	public function remainingCents(): int {
		return max(0, $this->amountCents - $this->settledCents);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'debtor' => $this->debtor,
			'description' => $this->description,
			'amountCents' => $this->amountCents,
			'amount' => $this->amountCents / 100,
			'dueDate' => $this->dueDate,
			'status' => $this->status,
			'accountId' => $this->accountId,
			'paidJournalId' => $this->paidJournalId,
			'mandateId' => $this->mandateId,
			'createdAt' => $this->createdAt,
			'overdue' => $this->isOverdue(),
			'memberId' => $this->memberId,
			'type' => $this->type,
			'assignmentId' => $this->assignmentId,
			'periodStart' => $this->periodStart,
			'periodEnd' => $this->periodEnd,
			'prenotifiedAt' => $this->prenotifiedAt,
			'prenotifiedBy' => $this->prenotifiedBy,
			'deferredUntil' => $this->deferredUntil,
			'deferredReason' => $this->deferredReason,
			'deferredBy' => $this->deferredBy,
			'deferredAt' => $this->deferredAt,
			'settledAt' => $this->settledAt,
			'settledBy' => $this->settledBy,
			'settlementNote' => $this->settlementNote,
			'cancelledAt' => $this->cancelledAt,
			'cancelledReason' => $this->cancelledReason,
			'invoiceId' => $this->invoiceId,
			'reference' => $this->reference,
			'settledCents' => $this->settledCents,
			'reimbursementId' => $this->reimbursementId,
			'remainingCents' => $this->remainingCents(),
		];
	}
}
