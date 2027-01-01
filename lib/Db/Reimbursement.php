<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Auslagenantrag eines Mitglieds (docs/specs/reimbursement-design.md).
 *
 * `requiredApprovals` ist das N zum Zeitpunkt der Einreichung: ändert ein
 * Admin die Einstellung später, entscheidet der Antrag nach den Regeln, die
 * beim Einreichen galten. Die Freigaben selbst stehen als Ereignisse in
 * `vbh_reimbursement_events`; hier steht nur der daraus folgende Status.
 *
 * `iban` liegt verschlüsselt (siehe {@see ReimbursementMapper}); die Entity
 * hält den Klartext.
 *
 * `number` ist die Auslagennummer (`AUSL-2026-0012`), vergeben beim Einreichen;
 * sie steht im Verwendungszweck der Überweisung und findet die Zahlung im
 * Kontoauszug wieder. `transferredAt` vermerkt, dass die Verwaltung die
 * Überweisung angewiesen hat; der Status bleibt `approved`, bis der Kontoumsatz
 * der Auslage zugeordnet (oder die Auszahlung anders gebucht) ist.
 *
 * `expenseDate` ist das Rechnungsdatum. Rechnungsnummer, Lieferant, Kontoinhaber
 * entsprechen den Feldern des Papierformulars; bei Anträgen aus der Zeit
 * davor sind sie leer. Mehrere Rechnungen sind mehrere Anträge.
 *
 * Die Kontoverbindung des Mitglieds sind IBAN und Kontoinhaber
 * ({@see hasBankDetails()}, {@see clearBankDetails()}).
 *
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string getExpenseDate()
 * @method void setExpenseDate(string $expenseDate)
 * @method string getPurpose()
 * @method void setPurpose(string $purpose)
 * @method string getIban()
 * @method void setIban(string $iban)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int getRequiredApprovals()
 * @method void setRequiredApprovals(int $requiredApprovals)
 * @method string getSubmittedBy()
 * @method void setSubmittedBy(string $submittedBy)
 * @method string getSubmittedAt()
 * @method void setSubmittedAt(string $submittedAt)
 * @method string|null getDecidedAt()
 * @method void setDecidedAt(?string $decidedAt)
 * @method string|null getPaidAt()
 * @method void setPaidAt(?string $paidAt)
 * @method string|null getRejectionReason()
 * @method void setRejectionReason(?string $rejectionReason)
 * @method int|null getOpenItemId()
 * @method void setOpenItemId(?int $openItemId)
 * @method int|null getJournalId()
 * @method void setJournalId(?int $journalId)
 * @method string|null getInvoiceNumber()
 * @method void setInvoiceNumber(?string $invoiceNumber)
 * @method string|null getSupplier()
 * @method void setSupplier(?string $supplier)
 * @method string|null getNumber()
 * @method void setNumber(?string $number)
 * @method string|null getTransferredAt()
 * @method void setTransferredAt(?string $transferredAt)
 * @method string|null getAccountHolder()
 * @method void setAccountHolder(?string $accountHolder)
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method string|null getTravelDetails()
 * @method void setTravelDetails(?string $travelDetails)
 * @method string|null getProject()
 * @method void setProject(?string $project)
 * @method string|null getDueDate()
 * @method void setDueDate(?string $dueDate)
 * @method int|null getCostCenterId()
 * @method void setCostCenterId(?int $costCenterId)
 */
class Reimbursement extends Entity implements \JsonSerializable {
	protected $memberId;
	protected $amountCents;
	protected $expenseDate;
	protected $purpose;
	protected $iban;
	// Bewusst ohne Vorgabewert: eine Entity schreibt nur Felder, die sich geändert haben. Mit
	// Vorgabe `submitted` bliebe der Status beim Anlegen unmarkiert und fehlte im INSERT.
	protected $status;
	protected $requiredApprovals;
	protected $submittedBy;
	protected $submittedAt;
	protected $decidedAt;
	protected $paidAt;
	protected $rejectionReason;
	protected $openItemId;
	protected $journalId;
	protected $invoiceNumber;
	protected $supplier;
	protected $accountHolder;
	protected $number;
	protected $transferredAt;
	/** `expense` oder `travel` (Reisekostenabrechnung, #353) */
	protected $kind;
	/** Nur bei {@see KIND_INVOICE}: Projektvermerk, Fälligkeit und gewünschte Kostenstelle (#498) */
	protected $project;
	protected $dueDate;
	protected $costCenterId;
	/** JSON der Reiseangaben, siehe {@see \OCA\Vereinsbuchhaltung\Service\TravelDetails} */
	protected $travelDetails;

	public const KIND_EXPENSE = 'expense';
	public const KIND_TRAVEL = 'travel';
	/**
	 * Unbezahlte Rechnung, die der Verein direkt an den Rechnungssteller zahlt (#498).
	 *
	 * Sie gehört dem einreichenden Konto (`submittedBy`), nicht einem Mitglied:
	 * `memberId` ist {@see NO_MEMBER}. Betrag 0 und leeres Rechnungsdatum oder
	 * leere IBAN heißen „noch nicht ergänzt“. `purpose` ist die freiwillige
	 * Bemerkung, das Projekt steht in `project`.
	 */
	public const KIND_INVOICE = 'invoice';

	/** `memberId` einer Rechnung ohne Mitglied; IDs beginnen bei 1. */
	public const NO_MEMBER = 0;

	public const STATUS_SUBMITTED = 'submitted';
	public const STATUS_PARTIALLY_APPROVED = 'partially_approved';
	public const STATUS_APPROVED = 'approved';
	public const STATUS_PAID = 'paid';
	public const STATUS_REJECTED = 'rejected';
	public const STATUS_WITHDRAWN = 'withdrawn';
	/** Noch nicht abgeschlossen: blockiert die Anonymisierung des Mitglieds. */
	public const STATUSES_PENDING = [
		self::STATUS_SUBMITTED,
		self::STATUS_PARTIALLY_APPROVED,
		self::STATUS_APPROVED,
	];

	/** Nur hier lassen sich Freigaben erteilen oder ein Antrag ablehnen. */
	public const STATUSES_OPEN_FOR_DECISION = [
		self::STATUS_SUBMITTED,
		self::STATUS_PARTIALLY_APPROVED,
	];

	public function __construct() {
		$this->addType('memberId', 'integer');
		$this->addType('amountCents', 'integer');
		$this->addType('requiredApprovals', 'integer');
		$this->addType('openItemId', 'integer');
		$this->addType('journalId', 'integer');
		$this->addType('costCenterId', 'integer');
	}

	public function hasBankDetails(): bool {
		return $this->iban !== '' || $this->accountHolder !== null;
	}

	/** Leert die Kontoverbindung (Anonymisierung); Betrag, Zweck und Historie bleiben als Beleg. */
	public function clearBankDetails(): void {
		$this->setIban('');
		$this->setAccountHolder(null);
	}

	public function isTravel(): bool {
		return $this->kind === self::KIND_TRAVEL;
	}

	public function isInvoice(): bool {
		return $this->kind === self::KIND_INVOICE;
	}

	/**
	 * Was einer Rechnung vor der Freigabe noch fehlt.
	 *
	 * @return list<'amount'|'supplier'|'expenseDate'> leer bei den anderen Antragsarten
	 */
	public function missingDetails(): array {
		if (!$this->isInvoice()) {
			return [];
		}
		return array_keys(array_filter([
			'amount' => (int)$this->amountCents <= 0,
			'supplier' => (string)$this->supplier === '',
			'expenseDate' => (string)$this->expenseDate === '',
		]));
	}

	/** Ob sich die Angaben einer Rechnung noch ergänzen oder ändern lassen: bis zur Überweisung. */
	public function detailsEditable(): bool {
		return $this->isInvoice()
			&& ($this->isOpenForDecision() || ($this->status === self::STATUS_APPROVED && $this->transferredAt === null));
	}

	/** Worum es geht, in einer Zeile: bei Rechnungen das Projekt, sonst der Zweck. */
	public function subjectLine(): string {
		if (!$this->isInvoice()) {
			return (string)$this->purpose;
		}
		$purpose = trim((string)$this->purpose);
		return $this->project . ($purpose !== '' ? ' – ' . $purpose : '');
	}

	/** Jahr für die Belegablage: das der Rechnung, sonst das der Einreichung. */
	public function receiptYear(): int {
		return (int)substr((string)$this->expenseDate !== '' ? $this->expenseDate : (string)$this->submittedAt, 0, 4);
	}

	public function isOpenForDecision(): bool {
		return in_array($this->status, self::STATUSES_OPEN_FOR_DECISION, true);
	}

	/**
	 * Ohne IBAN und Kontoinhaber: die Mitgliedersicht trägt sie nicht ungefragt in jede Liste, die
	 * Verwaltungssicht ergänzt sie (maskiert oder voll) je nach Rolle.
	 */
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'memberId' => $this->memberId,
			'amountCents' => $this->amountCents,
			'expenseDate' => $this->expenseDate,
			'purpose' => $this->purpose,
			'invoiceNumber' => $this->invoiceNumber,
			'supplier' => $this->supplier,
			'status' => $this->status,
			'requiredApprovals' => $this->requiredApprovals,
			'submittedBy' => $this->submittedBy,
			'submittedAt' => $this->submittedAt,
			'decidedAt' => $this->decidedAt,
			'number' => $this->number,
			'transferredAt' => $this->transferredAt,
			'paidAt' => $this->paidAt,
			'rejectionReason' => $this->rejectionReason,
			'openItemId' => $this->openItemId,
			'journalId' => $this->journalId,
			'kind' => $this->kind ?? self::KIND_EXPENSE,
			'project' => $this->project,
			'dueDate' => $this->dueDate,
			'costCenterId' => $this->costCenterId,
			'travel' => \OCA\Vereinsbuchhaltung\Service\TravelDetails::decode($this->travelDetails),
		];
	}
}
