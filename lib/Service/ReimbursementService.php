<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\NumberRange;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFile;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFileMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ForbiddenException;
use OCA\Vereinsbuchhaltung\Service\Text\Utf8;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Auslagenerstattung (docs/specs/reimbursement-design.md): ein Mitglied reicht eine
 * privat verauslagte Ausgabe mit Beleg ein, mindestens N verschiedene Verwalter
 * geben sie frei, erst dann entsteht ein offener Posten zur Überweisung.
 *
 * ```
 * submitted ─► partially_approved ─► approved ─► paid
 *     │               │
 *     ├─► rejected ◄──┘   (jeder Verwalter, mit Begründung, sofort endgültig)
 *     └─► withdrawn       (Mitglied, solange noch keine Freigabe vorliegt)
 * ```
 *
 * Jeder Schritt steht in der Historie ({@see ReimbursementEventLog}) und im
 * allgemeinen Änderungsprotokoll. Zustandswechsel laufen in einer Transaktion
 * mit Wiederholung bei Unique-Konflikt: zwei gleichzeitige Freigaben
 * ermitteln dieselbe Folgenummer, eine gewinnt, die andere liest den neuen
 * Stand und zählt korrekt weiter – eine Schwelle wird so nie überfahren und
 * kein Verwalter doppelt gezählt.
 */
class ReimbursementService {

	public const MAX_PURPOSE_LENGTH = 500;
	/** Mehr Belege je Antrag sind kein Anwendungsfall und würden nur den Speicher belasten. */
	public const MAX_FILES = 10;
	// Längen wie die Spalten der Migration 171.
	private const MAX_INVOICE_NUMBER_LENGTH = 100;
	private const MAX_SUPPLIER_LENGTH = 255;
	private const MAX_ACCOUNT_HOLDER_LENGTH = 255;

	private ClubClock $clock;

	public function __construct(
		private ReimbursementMapper $mapper,
		private ReimbursementFileMapper $fileMapper,
		private OpenItemMapper $openItemMapper,
		private MemberMapper $memberMapper,
		private JournalMapper $journalMapper,
		private ReimbursementEventLog $log,
		private ReimbursementSettings $settings,
		private ReimbursementFileService $files,
		private ReimbursementMailService $mail,
		private IbanValidator $ibanValidator,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private ITimeFactory $time,
		private IL10N $l10n,
		private NumberRangeService $numbers,
		private BookingService $booking,
		private JournalService $journalService,
		private ReimbursementPaymentReverter $reverter,
		private PeriodService $periods,
		?ClubClock $clock = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	// --- Lesen ------------------------------------------------------------

	/**
	 * @throws DoesNotExistException wenn es den Antrag nicht gibt
	 */
	public function find(int $id): Reimbursement {
		return $this->mapper->find($id);
	}

	/**
	 * Der Antrag eines bestimmten Mitglieds. Ein fremder Antrag verhält sich
	 * wie ein nicht vorhandener (IDOR-Schutz: keine Auskunft, dass es ihn gibt).
	 *
	 * @throws DoesNotExistException
	 */
	public function findForMember(int $id, int $memberId): Reimbursement {
		$reimbursement = $this->mapper->find($id);
		if ($reimbursement->getMemberId() !== $memberId) {
			throw new DoesNotExistException('Reimbursement not found');
		}
		return $reimbursement;
	}

	/**
	 * Die von diesem Konto eingereichte Rechnung (#498). Alles andere – fremde
	 * Rechnungen, auch eigene Auslagen – verhält sich wie nicht vorhanden.
	 *
	 * @throws DoesNotExistException
	 */
	public function findInvoiceForSubmitter(int $id, string $uid): Reimbursement {
		$reimbursement = $this->mapper->find($id);
		if ($uid === '' || !$reimbursement->isInvoice() || $reimbursement->getSubmittedBy() !== $uid) {
			throw new DoesNotExistException('Reimbursement not found');
		}
		return $reimbursement;
	}

	/**
	 * Freigeber für eine ganze Liste von Anträgen in einer Abfrage.
	 *
	 * @param list<int> $ids
	 * @return array<int, list<string>> Antrags-ID => Nutzerkennungen
	 */
	public function approverUidsFor(array $ids): array {
		return $this->log->approverUidsFor($ids);
	}

	/** @return ReimbursementEvent[] */
	public function history(int $id): array {
		return $this->log->history($id);
	}

	/**
	 * Der Wortlaut der Erklärung, die das Mitglied beim Einreichen bestätigt (wie im
	 * Papierformular). Er wird dem Mitglied so angezeigt und mit dem Antrag in der
	 * manipulationssicheren Historie festgehalten.
	 */
	public function declarationText(): string {
		return $this->l10n->t('Ich versichere, dass die Auslagen im Auftrag des Vereins entstanden sind, von mir bezahlt wurden und nicht anderweitig erstattet wurden.');
	}

	/** @return ReimbursementFile[] */
	public function files(int $id): array {
		return $this->fileMapper->findActive($id);
	}

	/**
	 * Fortschritt der Freigaben als Zahlenpaar, z. B. 1 von 2.
	 *
	 * @param list<string>|null $approvers die schon bekannten Freigeber (Listenansicht); ohne Angabe wird nachgeschlagen
	 * @return array{approved: int, required: int}
	 */
	public function progress(Reimbursement $reimbursement, ?array $approvers = null): array {
		$approved = count($approvers ?? $this->approverUids($reimbursement->getId()));
		return [
			'approved' => min($approved, $reimbursement->getRequiredApprovals()),
			'required' => $reimbursement->getRequiredApprovals(),
		];
	}

	/**
	 * Die noch nicht abgeschlossenen Anträge für die Übersichtskachel.
	 *
	 * `toTransfer` wartet auf die Überweisung, `awaitingBooking` ist überwiesen
	 * und wartet auf den Kontoumsatz (oder eine andere Buchung).
	 *
	 * @return array{count: int, totalCents: int, awaitingApproval: int, toTransfer: int, toTransferCents: int, overdue: int, awaitingBooking: int}
	 */
	public function openSummary(): array {
		$totals = $this->mapper->pendingTotals();
		$approved = $totals[Reimbursement::STATUS_APPROVED]['count'] ?? 0;
		$awaitingBooking = $this->mapper->countTransferredApproved();
		$count = array_sum(array_column($totals, 'count'));
		$transfer = $this->mapper->transferTotals($this->clock->today());
		return [
			'count' => $count,
			'totalCents' => array_sum(array_column($totals, 'cents')),
			'awaitingApproval' => $count - $approved,
			'toTransfer' => $approved - $awaitingBooking,
			'toTransferCents' => $transfer['cents'],
			'overdue' => $transfer['overdue'],
			'awaitingBooking' => $awaitingBooking,
		];
	}

	// --- Einreichen -------------------------------------------------------

	/**
	 * Reicht einen Antrag nach dem Vorbild des Papierformulars ein: Rechnung,
	 * Kontoverbindung, Erklärung und mindestens ein Beleg. Mehrere Rechnungen
	 * sind mehrere Anträge.
	 *
	 * @param string $expenseDate Rechnungsdatum (JJJJ-MM-TT), nicht in der Zukunft
	 * @param string|null $invoiceNumber optional
	 * @param string|null $supplier Lieferant / Shop, optional
	 * @param string|null $accountHolder Kontoinhaber; ohne Angabe der Name des Mitglieds
	 * @param bool $declarationAccepted das Mitglied hat die Erklärung bestätigt ({@see declarationText()})
	 * @param list<array{name: string, content: string}> $uploads die Belegdateien, mindestens eine
	 *                                                            (bei einer Reisekostenabrechnung optional)
	 * @param TravelDetails|null $travel Reisekostenabrechnung (#353): dann ist `$amountCents` die Summe
	 *                                   der Positionen und `$expenseDate` der Tag des Reisebeginns;
	 *                                   Rechnungsnummer und Lieferant entfallen
	 * @throws \InvalidArgumentException bei ungültigen Angaben oder wenn die Funktion aus ist
	 */
	public function submit(
		Member $member,
		int $amountCents,
		string $expenseDate,
		string $purpose,
		?string $invoiceNumber,
		?string $supplier,
		string $iban,
		?string $accountHolder,
		bool $declarationAccepted,
		array $uploads,
		string $actorUid,
		?TravelDetails $travel = null,
	): Reimbursement {
		if ($travel !== null) {
			// Dieselbe strenge Prüfung wie im Formular – der Dienst verlässt sich nicht auf den Aufrufer.
			$travel = TravelDetails::fromInput($travel->toArray(), $this->l10n, true, $this->clock->today());
			if ($amountCents !== $travel->totalCents() || $expenseDate !== $travel->startDate()) {
				throw new \InvalidArgumentException($this->l10n->t('Betrag und Datum müssen zu den Reiseangaben passen.'));
			}
			$invoiceNumber = null;
			$supplier = null;
		}
		if (!$this->settings->isEnabled()) {
			throw new \InvalidArgumentException($this->l10n->t('Die Auslagenerstattung ist nicht aktiv.'));
		}
		if ($amountCents <= 0) {
			throw new \InvalidArgumentException($this->l10n->t('Der Betrag muss größer als 0 sein.'));
		}
		$expenseDate = $this->validDate($expenseDate);
		$purpose = Utf8::wellFormed(trim($purpose), $this->l10n);
		if ($purpose === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte einen Verwendungszweck angeben.'));
		}
		if (mb_strlen($purpose) > self::MAX_PURPOSE_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Der Verwendungszweck ist zu lang (höchstens %d Zeichen).', [self::MAX_PURPOSE_LENGTH]));
		}
		$invoiceNumber = $this->bounded($invoiceNumber, self::MAX_INVOICE_NUMBER_LENGTH, 'Rechnungsnummer');
		$supplier = $this->bounded($supplier, self::MAX_SUPPLIER_LENGTH, 'Lieferant / Shop');
		$normalizedIban = $this->ibanValidator->validate($iban);
		if ($normalizedIban === null) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte eine IBAN für die Erstattung angeben.'));
		}
		// Ohne Angabe überweist der Verein an das Mitglied selbst.
		$accountHolder = $this->bounded($accountHolder, self::MAX_ACCOUNT_HOLDER_LENGTH, 'Kontoinhaber');
		// Der Kontoinhaber landet als Empfängername im GiroCode, dessen Felder
		// zeilenweise stehen. Ein Zeilenumbruch könnte dort eine fremde IBAN und
		// einen höheren Betrag an die Stelle der echten setzen (Review 2026-11-18,
		// Sicherheit I-1). Der Generator entschärft das ebenfalls; hier wird es
		// gar nicht erst gespeichert, damit auch die Anzeige zum Abtippen stimmt.
		if ($accountHolder !== null && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $accountHolder) === 1) {
			throw new \InvalidArgumentException($this->l10n->t('Der Kontoinhaber darf keine Zeilenumbrüche oder Steuerzeichen enthalten.'));
		}
		$accountHolder ??= $member->displayName();
		if (!$declarationAccepted) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte bestätigen Sie die Erklärung.'));
		}
		// Für eine Fahrt mit dem eigenen Auto gibt es keinen Beleg; bei Reisekosten sind Belege freiwillig.
		if ($uploads === [] && $travel === null) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte mindestens einen Beleg hochladen.'));
		}
		if (count($uploads) > self::MAX_FILES) {
			throw new \InvalidArgumentException($this->l10n->t('Zu viele Dateien (höchstens %d je Antrag).', [self::MAX_FILES]));
		}

		$required = $this->settings->requiredApprovals();
		if (count($this->settings->approversFor($actorUid)) < $required) {
			// Sonst bliebe der Antrag für immer hängen. Das ist ein Zustand der Vereinsführung,
			// nichts, was das Mitglied beheben kann - die Meldung sagt das.
			throw new \InvalidArgumentException($this->l10n->t('Der Antrag kann derzeit nicht eingereicht werden: Es gibt nicht genug Verwalter, die ihn freigeben könnten. Bitte wenden Sie sich an den Vorstand.'));
		}

		$declaration = $this->declarationText();

		return $this->transaction->run(function () use ($member, $amountCents, $expenseDate, $purpose, $invoiceNumber, $supplier, $normalizedIban, $accountHolder, $declaration, $uploads, $actorUid, $required, $travel): Reimbursement {
			$now = $this->now();
			$reimbursement = new Reimbursement();
			// In der Transaktion des Antrags: scheitert das Einreichen, rollt der Zähler mit zurück.
			$reimbursement->setNumber($this->numbers->issue(NumberRange::KIND_REIMBURSEMENT, new \DateTimeImmutable($this->clock->today()))['number']);
			$reimbursement->setMemberId($member->getId());
			$reimbursement->setAmountCents($amountCents);
			$reimbursement->setExpenseDate($expenseDate);
			$reimbursement->setPurpose($purpose);
			$reimbursement->setInvoiceNumber($invoiceNumber);
			$reimbursement->setSupplier($supplier);
			$reimbursement->setIban($normalizedIban);
			$reimbursement->setAccountHolder($accountHolder);
			$reimbursement->setStatus(Reimbursement::STATUS_SUBMITTED);
			$reimbursement->setRequiredApprovals($required);
			$reimbursement->setSubmittedBy($actorUid);
			$reimbursement->setSubmittedAt($now);
			$reimbursement->setKind($travel !== null ? Reimbursement::KIND_TRAVEL : Reimbursement::KIND_EXPENSE);
			$reimbursement->setTravelDetails($travel?->toJson());
			$reimbursement = $this->mapper->insert($reimbursement);

			$names = [];
			$duplicates = [];
			foreach ($uploads as $upload) {
				$file = $this->files->add($reimbursement, $upload['name'], $upload['content']);
				$names[] = $file->getFileName();
				foreach ($this->files->duplicatesOf($file) as $other) {
					$duplicates[] = ['file' => $file->getFileName(), 'reimbursementId' => $other->getReimbursementId()];
				}
			}

			$this->log->append($reimbursement->getId(), ReimbursementEvent::ACTION_SUBMITTED, $actorUid, ReimbursementEvent::ROLE_MEMBER, null, [
				'amountCents' => $amountCents,
				'requiredApprovals' => $required,
				'receipts' => $names,
				// Die Reiseangaben stehen bewusst nicht hier: Strecken können Adressen enthalten, und die
				// Hash-Kette ließe sie bei der Anonymisierung nicht mehr schwärzen. Sie bleiben in
				// travel_details, das nach dem Einreichen nur die Anonymisierung noch ändert.
				'kind' => $travel !== null ? Reimbursement::KIND_TRAVEL : Reimbursement::KIND_EXPENSE,
				// Der bestätigte Wortlaut steht in der Historie: wer ihn später ändert, bricht die Hash-Kette.
				'declaration' => $declaration,
			]);
			if ($duplicates !== []) {
				$this->log->append($reimbursement->getId(), ReimbursementEvent::ACTION_DUPLICATE_HINT, $actorUid, ReimbursementEvent::ROLE_MEMBER, null, ['matches' => $duplicates]);
			}
			$this->audit->log('Auslage eingereicht', 'reimbursement', $reimbursement->getId(), ['amountCents' => $amountCents]);
			// Mails erst, wenn der Antrag wirklich gespeichert ist.
			$this->transaction->afterCommit(fn () => $this->mail->submitted($reimbursement));
			return $reimbursement;
		});
	}

	// --- Entscheiden ------------------------------------------------------

	/**
	 * Eine Freigabe. Die letzte nötige Freigabe stellt den Antrag auf
	 * `approved` und legt den offenen Posten zur Überweisung an.
	 *
	 * @param int|null $revision der Stand, den der Freigebende gesehen hat (letzte Folgenummer der
	 *                           Historie). Hat sich seither etwas geändert, scheitert die Freigabe:
	 *                           niemand soll einen Betrag freigeben, den er nicht gesehen hat.
	 * @throws ForbiddenException wenn der Handelnde kein Freigeber ist, den eigenen Antrag freigeben will oder schon freigegeben hat
	 * @throws \InvalidArgumentException wenn der Antrag nicht (mehr) zur Entscheidung ansteht, Angaben fehlen oder der Stand veraltet ist
	 * @throws DoesNotExistException
	 */
	public function approve(int $id, string $actorUid, ?int $revision = null): Reimbursement {
		return $this->atomically(function () use ($id, $actorUid, $revision): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			$this->assertOpenForDecision($reimbursement);
			$this->assertMayDecide($reimbursement, $actorUid);

			$approvers = $this->approverUids($id);
			if (in_array($actorUid, $approvers, true)) {
				throw new ForbiddenException($this->l10n->t('Sie haben diesen Antrag bereits freigegeben.'));
			}
			if ($revision !== null && $revision !== $this->log->lastSeq($id)) {
				throw new \InvalidArgumentException($this->l10n->t('Der Antrag wurde inzwischen geändert. Bitte prüfen Sie ihn noch einmal.'));
			}
			if ($reimbursement->missingDetails() !== []) {
				throw new \InvalidArgumentException($this->l10n->t('Vor der Freigabe müssen Betrag, Rechnungssteller und Rechnungsdatum feststehen.'));
			}

			$count = count($approvers) + 1;
			$required = $reimbursement->getRequiredApprovals();
			$final = $count >= $required;

			$this->log->append($id, ReimbursementEvent::ACTION_APPROVED, $actorUid, ReimbursementEvent::ROLE_STAFF, null, [
				'count' => min($count, $required),
				'required' => $required,
				'final' => $final,
			]);

			if ($final) {
				$reimbursement->setStatus(Reimbursement::STATUS_APPROVED);
				$reimbursement->setDecidedAt($this->now());
				$reimbursement->setOpenItemId($this->createOpenItem($reimbursement)->getId());
			} else {
				$reimbursement->setStatus(Reimbursement::STATUS_PARTIALLY_APPROVED);
			}
			$reimbursement = $this->mapper->update($reimbursement);

			$this->audit->log($final ? 'Auslage freigegeben' : 'Auslage teilweise freigegeben', 'reimbursement', $id, ['count' => min($count, $required), 'required' => $required]);
			// Teilfreigaben stehen nur in der Historie, eine Mail gibt es erst bei der letzten.
			if ($final) {
				$this->transaction->afterCommit(fn () => $this->mail->approved($reimbursement));
			}
			return $reimbursement;
		});
	}

	/**
	 * Ablehnung durch einen Verwalter: sofort endgültig, ohne zweite Stimme.
	 *
	 * @throws \InvalidArgumentException ohne Begründung oder wenn der Antrag nicht zur Entscheidung ansteht
	 * @throws ForbiddenException
	 */
	public function reject(int $id, string $actorUid, string $reason): Reimbursement {
		$reason = trim($reason);
		if ($reason === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte eine Begründung für die Ablehnung angeben.'));
		}
		return $this->atomically(function () use ($id, $actorUid, $reason): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			$this->assertOpenForDecision($reimbursement);
			$this->assertMayDecide($reimbursement, $actorUid);

			$this->log->append($id, ReimbursementEvent::ACTION_REJECTED, $actorUid, ReimbursementEvent::ROLE_STAFF, $reason);
			$reimbursement->setStatus(Reimbursement::STATUS_REJECTED);
			$reimbursement->setRejectionReason($reason);
			$reimbursement->setDecidedAt($this->now());
			$reimbursement = $this->mapper->update($reimbursement);

			$this->audit->log('Auslage abgelehnt', 'reimbursement', $id, ['reason' => $reason]);
			$this->transaction->afterCommit(fn () => $this->mail->rejected($reimbursement));
			return $reimbursement;
		});
	}

	/**
	 * Ein Verwalter korrigiert den Betrag bei der Prüfung (#353), etwa wenn
	 * ein Beleg weniger ausweist als beantragt. Nur solange der Antrag zur
	 * Entscheidung ansteht; Begründung ist Pflicht. Der bisherige und der neue
	 * Betrag stehen in der Historie, das Mitglied wird benachrichtigt.
	 *
	 * Bereits erteilte Freigaben verfallen: sie galten dem alten Betrag. Der
	 * Antrag steht danach wieder auf `submitted` und braucht alle Freigaben neu
	 * (auch die des Korrigierenden selbst – die Korrektur ist keine Freigabe).
	 *
	 * @throws \InvalidArgumentException ohne Begründung, bei unverändertem oder ungültigem Betrag
	 *                                   oder wenn der Antrag nicht zur Entscheidung ansteht
	 * @throws ForbiddenException
	 * @throws DoesNotExistException
	 */
	public function correctAmount(int $id, string $actorUid, int $amountCents, string $reason): Reimbursement {
		$reason = Utf8::wellFormed(trim($reason), $this->l10n);
		if ($reason === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte eine Begründung für die Korrektur angeben.'));
		}
		if (mb_strlen($reason) > self::MAX_PURPOSE_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Die Begründung ist zu lang (höchstens %d Zeichen).', [self::MAX_PURPOSE_LENGTH]));
		}
		if ($amountCents <= 0) {
			throw new \InvalidArgumentException($this->l10n->t('Der Betrag muss größer als 0 sein.'));
		}
		return $this->atomically(function () use ($id, $actorUid, $amountCents, $reason): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			$this->assertOpenForDecision($reimbursement);
			$this->assertMayDecide($reimbursement, $actorUid);
			if ($reimbursement->isInvoice()) {
				throw new \InvalidArgumentException($this->l10n->t('Den Betrag einer Rechnung ändern Sie unter „Angaben bearbeiten“.'));
			}
			$from = $reimbursement->getAmountCents();
			if ($from === $amountCents) {
				throw new \InvalidArgumentException($this->l10n->t('Der Betrag ist unverändert.'));
			}

			$this->log->append($id, ReimbursementEvent::ACTION_AMOUNT_CORRECTED, $actorUid, ReimbursementEvent::ROLE_STAFF, $reason, [
				'from' => $from,
				'to' => $amountCents,
			]);
			$reimbursement->setAmountCents($amountCents);
			$reimbursement->setStatus(Reimbursement::STATUS_SUBMITTED);
			$reimbursement = $this->mapper->update($reimbursement);

			$this->audit->log('Auslage korrigiert', 'reimbursement', $id, ['from' => $from, 'to' => $amountCents, 'reason' => $reason]);
			$this->transaction->afterCommit(fn () => $this->mail->corrected($reimbursement, $from, $reason));
			return $reimbursement;
		});
	}

	/**
	 * Das Mitglied zieht seinen Antrag zurück - nur solange noch keine
	 * Freigabe vorliegt.
	 *
	 * @throws \InvalidArgumentException wenn schon eine Freigabe oder Entscheidung vorliegt
	 * @throws DoesNotExistException wenn der Antrag nicht dem Mitglied gehört
	 */
	public function withdraw(int $id, int $memberId, string $actorUid): Reimbursement {
		return $this->withdrawOwn(fn (): Reimbursement => $this->findForMember($id, $memberId), $actorUid, ReimbursementEvent::ROLE_MEMBER);
	}

	/**
	 * Das einreichende Konto zieht seine Rechnung zurück (#498), unter denselben Bedingungen.
	 *
	 * @throws \InvalidArgumentException wenn schon eine Freigabe oder Entscheidung vorliegt
	 * @throws DoesNotExistException wenn die Rechnung nicht von diesem Konto stammt
	 */
	public function withdrawInvoice(int $id, string $actorUid): Reimbursement {
		return $this->withdrawOwn(fn (): Reimbursement => $this->findInvoiceForSubmitter($id, $actorUid), $actorUid, ReimbursementEvent::ROLE_SUBMITTER);
	}

	/** @param callable(): Reimbursement $find prüft auch, wem der Antrag gehört */
	private function withdrawOwn(callable $find, string $actorUid, string $role): Reimbursement {
		return $this->atomically(function () use ($find, $actorUid, $role): Reimbursement {
			$reimbursement = $find();
			$id = $reimbursement->getId();
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_SUBMITTED) {
				throw new \InvalidArgumentException($this->l10n->t('Dieser Antrag lässt sich nicht mehr zurückziehen.'));
			}
			$this->log->append($id, ReimbursementEvent::ACTION_WITHDRAWN, $actorUid, $role);
			$reimbursement->setStatus(Reimbursement::STATUS_WITHDRAWN);
			$reimbursement->setDecidedAt($this->now());
			$reimbursement = $this->mapper->update($reimbursement);

			$this->audit->log('Auslage zurückgezogen', 'reimbursement', $id);
			return $reimbursement;
		});
	}

	// --- Belege nachreichen / entfernen -----------------------------------

	/**
	 * Eine weitere Belegdatei, solange keine Freigabe vorliegt und der Antrag
	 * weniger als {@see MAX_FILES} Belege hat. Mit ausgeschalteter
	 * Auslagenerstattung sehen Mitglieder ihre Anträge nur noch.
	 *
	 * @throws \InvalidArgumentException wenn schon freigegeben wurde, die Obergrenze erreicht ist oder die Funktion aus ist
	 * @throws DoesNotExistException wenn der Antrag nicht dem Mitglied gehört
	 */
	public function addReceipt(int $id, int $memberId, string $actorUid, string $name, string $content): ReimbursementFile {
		if (!$this->settings->isEnabled()) {
			throw new \InvalidArgumentException($this->l10n->t('Die Auslagenerstattung ist nicht aktiv.'));
		}
		return $this->addOwnReceipt(fn (): Reimbursement => $this->findForMember($id, $memberId), $actorUid, ReimbursementEvent::ROLE_MEMBER, $name, $content);
	}

	/**
	 * Ein weiteres Dokument zur eigenen Rechnung (#498), solange keine Freigabe
	 * vorliegt. Ob das Konto noch einreichen darf, prüft der Aufrufer.
	 *
	 * @throws \InvalidArgumentException wenn schon freigegeben wurde oder die Obergrenze erreicht ist
	 * @throws DoesNotExistException wenn die Rechnung nicht von diesem Konto stammt
	 */
	public function addInvoiceReceipt(int $id, string $actorUid, string $name, string $content): ReimbursementFile {
		return $this->addOwnReceipt(fn (): Reimbursement => $this->findInvoiceForSubmitter($id, $actorUid), $actorUid, ReimbursementEvent::ROLE_SUBMITTER, $name, $content);
	}

	/** @param callable(): Reimbursement $find prüft auch, wem der Antrag gehört */
	private function addOwnReceipt(callable $find, string $actorUid, string $role, string $name, string $content): ReimbursementFile {
		return $this->atomically(function () use ($find, $actorUid, $role, $name, $content): ReimbursementFile {
			$reimbursement = $find();
			$id = $reimbursement->getId();
			$this->assertReceiptsEditable($reimbursement);
			// In der Transaktion gezählt: zwei gleichzeitige Aufrufe stoßen beim
			// Verlaufseintrag auf denselben Index, einer wiederholt und zählt neu.
			if ($this->fileMapper->countActive($id) >= self::MAX_FILES) {
				throw new \InvalidArgumentException($this->l10n->t('Zu viele Dateien (höchstens %d je Antrag).', [self::MAX_FILES]));
			}
			$file = $this->files->add($reimbursement, $name, $content);
			$this->log->append($id, ReimbursementEvent::ACTION_RECEIPT_ADDED, $actorUid, $role, null, ['file' => $file->getFileName()]);
			foreach ($this->files->duplicatesOf($file) as $other) {
				$this->log->append($id, ReimbursementEvent::ACTION_DUPLICATE_HINT, $actorUid, $role, null, [
					'matches' => [['file' => $file->getFileName(), 'reimbursementId' => $other->getReimbursementId()]],
				]);
			}
			return $file;
		});
	}

	/**
	 * Entfernt eine Belegdatei; der letzte Beleg bleibt (ein Antrag ohne Beleg
	 * wäre nicht prüfbar).
	 *
	 * @throws \InvalidArgumentException wenn schon freigegeben wurde oder es der letzte Beleg ist
	 * @throws DoesNotExistException wenn Antrag oder Datei nicht zum Mitglied gehören
	 */
	public function removeReceipt(int $id, int $fileId, int $memberId, string $actorUid): void {
		$this->atomically(function () use ($id, $fileId, $memberId, $actorUid): void {
			$reimbursement = $this->findForMember($id, $memberId);
			$this->assertReceiptsEditable($reimbursement);
			$file = $this->files->findActiveFor($id, $fileId);
			if ($this->fileMapper->countActive($id) <= 1) {
				throw new \InvalidArgumentException($this->l10n->t('Der letzte Beleg lässt sich nicht entfernen. Ziehen Sie den Antrag zurück oder laden Sie zuerst einen anderen Beleg hoch.'));
			}
			$this->files->remove($file);
			$this->log->append($id, ReimbursementEvent::ACTION_RECEIPT_REMOVED, $actorUid, ReimbursementEvent::ROLE_MEMBER, null, ['file' => $file->getFileName()]);
		});
	}

	// --- Auszahlen ---------------------------------------------------------

	/**
	 * Vermerkt, dass die Überweisung angewiesen ist. Gebucht wird erst, wenn der
	 * Kontoumsatz da ist ({@see payFromBankTransaction()}); bis dahin bleibt der
	 * Antrag `approved` und zeigt „Überweisung angewiesen“.
	 *
	 * @throws \InvalidArgumentException wenn der Antrag nicht freigegeben ist
	 */
	public function markTransferred(int $id, string $actorUid): Reimbursement {
		return $this->atomically(function () use ($id, $actorUid): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_APPROVED) {
				throw new \InvalidArgumentException($this->l10n->t('Nur ein freigegebener Antrag lässt sich als überwiesen vormerken.'));
			}
			if ($reimbursement->getTransferredAt() !== null) {
				return $reimbursement;
			}
			$this->log->append($id, ReimbursementEvent::ACTION_TRANSFERRED, $actorUid, ReimbursementEvent::ROLE_STAFF, null, []);
			$reimbursement->setTransferredAt($this->now());
			$reimbursement = $this->mapper->update($reimbursement);
			$this->audit->log('Auslage überwiesen (vorgemerkt)', 'reimbursement', $id, []);
			return $reimbursement;
		});
	}

	/**
	 * Nimmt die Vormerkung „Überweisung angewiesen“ zurück (falsch angeklickt).
	 *
	 * @throws \InvalidArgumentException wenn der Antrag nicht freigegeben ist
	 */
	public function unmarkTransferred(int $id, string $actorUid): Reimbursement {
		return $this->atomically(function () use ($id, $actorUid): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_APPROVED) {
				throw new \InvalidArgumentException($this->l10n->t('Nur bei einem freigegebenen Antrag lässt sich die Vormerkung zurücknehmen.'));
			}
			if ($reimbursement->getTransferredAt() === null) {
				return $reimbursement;
			}
			$this->log->append($id, ReimbursementEvent::ACTION_TRANSFER_REVOKED, $actorUid, ReimbursementEvent::ROLE_STAFF, null, []);
			$reimbursement->setTransferredAt(null);
			$reimbursement = $this->mapper->update($reimbursement);
			$this->audit->log('Auslage: Vormerkung der Überweisung zurückgenommen', 'reimbursement', $id, []);
			return $reimbursement;
		});
	}

	/**
	 * Nimmt die Auszahlung zurück: löscht ihre Buchung. Ein zugeordneter Kontoumsatz
	 * erscheint wieder unter „Zuzuordnen“. Antrag, offener Posten und Belege stellt
	 * {@see ReimbursementPaymentReverter} wieder her, derselbe Haken, der auch greift,
	 * wenn jemand die Buchung selbst löscht.
	 *
	 * @throws \InvalidArgumentException wenn der Antrag nicht ausgezahlt ist
	 */
	public function revertPayment(int $id): Reimbursement {
		return $this->atomically(function () use ($id): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			$journalId = $reimbursement->getJournalId();
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_PAID || $journalId === null) {
				throw new \InvalidArgumentException($this->l10n->t('Nur eine ausgezahlte Auslage lässt sich zurücknehmen.'));
			}
			try {
				$this->journalService->deleteBooking($journalId, Application::BOOK);
			} catch (DoesNotExistException) {
				// Die Buchung ist schon weg (älterer Stand): dann nur den Antrag zurücksetzen.
				$this->reverter->revertForJournal($journalId);
			}
			return $this->mapper->find($id);
		});
	}

	/**
	 * Ordnet einen Kontoumsatz (Abgang) der freigegebenen Auslage zu: bucht ihn
	 * gegen das gewählte Aufwandskonto und vermerkt die Auszahlung am Antrag.
	 * Ohne diesen Weg stünde dieselbe Zahlung zweimal in den Büchern - einmal
	 * als Auszahlung der Auslage, einmal als Umsatz unter „Zuzuordnen“.
	 *
	 * @param list<array{costCenterId:int, amountCents:int}>|null $allocations Verteilung des
	 *                                                                         Aufwands auf Kostenstellen (Issue #333); null = nichts gesagt
	 * @throws \InvalidArgumentException wenn Antrag oder Umsatz nicht zusammenpassen oder die Verteilung ungültig ist
	 */
	public function payFromBankTransaction(int $id, BankTransaction $tx, int $contraAccountId, string $actorUid, ?array $allocations = null): Reimbursement {
		return $this->atomically(function () use ($id, $tx, $contraAccountId, $actorUid, $allocations): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_APPROVED) {
				throw new \InvalidArgumentException($this->l10n->t('Nur ein freigegebener Antrag lässt sich auszahlen.'));
			}
			if ($tx->getJournalId() !== null || $tx->getStatus() !== 'unassigned') {
				throw new \InvalidArgumentException($this->l10n->t('Dieser Umsatz ist schon zugeordnet.'));
			}
			if ($tx->getAmountCents() >= 0) {
				throw new \InvalidArgumentException($this->l10n->t('Einer Auslage lassen sich nur Abgänge zuordnen.'));
			}
			if (abs($tx->getAmountCents()) !== $reimbursement->getAmountCents()) {
				throw new \InvalidArgumentException($this->l10n->t('Der Betrag des Umsatzes passt nicht zur Auslage.'));
			}

			$tx = $this->booking->assign($tx, $contraAccountId, $allocations);
			$journalId = (int)$tx->getJournalId();
			$journal = $this->journalMapper->find($journalId, Application::BOOK);
			$journal->setDescription($this->bookingText($reimbursement));
			$journal->setDocumentRef($reimbursement->getNumber() !== null ? mb_substr($reimbursement->getNumber(), 0, 64) : null);
			$this->journalMapper->update($journal);

			return $this->markPaid($id, $journalId, (string)$tx->getBookingDate(), $actorUid);
		});
	}

	private function bookingText(Reimbursement $reimbursement): string {
		if ($reimbursement->isInvoice()) {
			// Der Buchungstext fasst 255 Zeichen; MariaDB und PostgreSQL lehnen längere ab.
			return mb_substr(($reimbursement->getNumber() ?? '#' . $reimbursement->getId()) . ' ' . $reimbursement->getSupplier() . ': ' . $reimbursement->subjectLine(), 0, 255);
		}
		try {
			$member = $this->memberMapper->find($reimbursement->getMemberId())->displayName();
		} catch (DoesNotExistException) {
			$member = '';
		}
		$text = ($reimbursement->getNumber() ?? '#' . $reimbursement->getId()) . ' ' . $reimbursement->getPurpose();
		return $member !== '' ? $text . ' (' . $member . ')' : $text;
	}

	/**
	 * Vermerkt die Überweisung: Der Antrag wird `paid`, der offene Posten
	 * erledigt, die Belege hängen danach an der Buchung. Die Buchung selbst
	 * legt der Buchungsdialog an (Konto, Kostenstelle und Bank wählt der
	 * Buchende); hier kommt ihre Nummer an.
	 *
	 * @param string $paidDate Überweisungsdatum (JJJJ-MM-TT)
	 * @throws \InvalidArgumentException wenn der Antrag nicht freigegeben ist oder das Datum ungültig
	 */
	public function markPaid(int $id, int $journalId, string $paidDate, string $actorUid): Reimbursement {
		$paidDate = $this->validDate($paidDate);
		return $this->atomically(function () use ($id, $journalId, $paidDate, $actorUid): Reimbursement {
			$reimbursement = $this->mapper->find($id);
			if ($reimbursement->getStatus() !== Reimbursement::STATUS_APPROVED) {
				throw new \InvalidArgumentException($this->l10n->t('Nur ein freigegebener Antrag lässt sich als ausgezahlt vermerken.'));
			}
			// Ohne Prüfung stünde am Antrag eine Buchungsnummer, die ins Leere zeigt, und die Belege
			// hingen an einer Buchung, die es nicht gibt.
			try {
				$journal = $this->journalMapper->find($journalId, Application::BOOK);
			} catch (DoesNotExistException) {
				throw new \InvalidArgumentException($this->l10n->t('Die angegebene Buchung existiert nicht.'));
			}
			// Die Belege landen an der Buchung: in einem abgeschlossenen Geschäftsjahr
			// darf sich daran nichts mehr ändern (#304).
			$this->periods->assertOpen(Application::BOOK, (string)$journal->getDate());
			// Eine Buchung belegt genau eine Auszahlung. Hinge ein zweiter Antrag an ihr,
			// löschte dessen Rücknahme die Buchung des ersten mit.
			$other = $this->mapper->findPaidByJournal($journalId);
			if ($other !== null && $other->getId() !== $reimbursement->getId()) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Buchung gehört schon zu einer anderen Auslage.'));
			}

			$this->log->append($id, ReimbursementEvent::ACTION_PAID, $actorUid, ReimbursementEvent::ROLE_STAFF, null, [
				'journalId' => $journalId,
				'paidDate' => $paidDate,
			]);

			$reimbursement->setStatus(Reimbursement::STATUS_PAID);
			$reimbursement->setPaidAt($paidDate);
			$reimbursement->setJournalId($journalId);
			$reimbursement = $this->mapper->update($reimbursement);

			if ($reimbursement->getOpenItemId() !== null) {
				$item = $this->openItemMapper->find($reimbursement->getOpenItemId());
				$item->setStatus('paid');
				$item->setPaidJournalId($journalId);
				$item->setSettledAt($this->now());
				$item->setSettledBy($actorUid);
				$item->setSettledCents($item->getAmountCents());
				$this->openItemMapper->update($item);
			}
			$this->files->linkToJournal($reimbursement, $journalId);

			$this->audit->log('Auslage ausgezahlt', 'reimbursement', $id, ['journalId' => $journalId]);
			$this->transaction->afterCommit(fn () => $this->mail->paid($reimbursement));
			return $reimbursement;
		});
	}

	// --- intern -----------------------------------------------------------

	/**
	 * @template T
	 * @param callable():T $fn
	 * @return T
	 */
	private function atomically(callable $fn) {
		// Innerhalb einer schon laufenden Transaktion wäre eine Wiederholung sinnlos (siehe
		// TransactionRunner::runWithRetry); dort läuft der Vorgang einfach mit.
		return $this->transaction->isActive()
			? $this->transaction->run($fn)
			: $this->transaction->runWithRetry($fn);
	}

	/**
	 * Wer den Antrag schon freigegeben hat.
	 *
	 * @return list<string> Nutzerkennungen
	 */
	public function approverUids(int $id): array {
		return $this->log->approverUids($id);
	}

	/**
	 * Wer eingereicht hat, für die Regel „nie den eigenen Antrag freigeben“. Ist
	 * die Kennung am Antrag gelöst (Konto gelöscht, Umzug auf eine andere
	 * Instanz), zählt der erste Eintrag der Historie.
	 */
	public function submitterOf(Reimbursement $reimbursement): string {
		return $reimbursement->getSubmittedBy() !== ''
			? $reimbursement->getSubmittedBy()
			: (string)(($this->log->history($reimbursement->getId())[0] ?? null)?->getActorUid());
	}

	private function assertOpenForDecision(Reimbursement $reimbursement): void {
		if (!$reimbursement->isOpenForDecision()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieser Antrag steht nicht mehr zur Entscheidung an.'));
		}
	}

	/**
	 * @throws ForbiddenException
	 */
	private function assertMayDecide(Reimbursement $reimbursement, string $actorUid): void {
		if ($actorUid === $this->submitterOf($reimbursement)) {
			throw new ForbiddenException($this->l10n->t('Den eigenen Antrag können Sie nicht freigeben oder ablehnen.'));
		}
		if (!in_array($actorUid, $this->settings->approverUids(), true)) {
			throw new ForbiddenException($this->l10n->t('Nur Verwalter dürfen Auslagen freigeben oder ablehnen.'));
		}
	}

	private function assertReceiptsEditable(Reimbursement $reimbursement): void {
		if ($reimbursement->getStatus() !== Reimbursement::STATUS_SUBMITTED) {
			throw new \InvalidArgumentException($this->l10n->t('Belege lassen sich nur ändern, solange noch keine Freigabe vorliegt.'));
		}
	}

	private function createOpenItem(Reimbursement $reimbursement): OpenItem {
		$item = new OpenItem();
		if ($reimbursement->isInvoice()) {
			$item->setDebtor((string)$reimbursement->getSupplier());
			$item->setDescription(mb_substr($this->l10n->t('Rechnung: %s', [$reimbursement->subjectLine()]), 0, 255));
		} else {
			$item->setDebtor($this->memberMapper->find($reimbursement->getMemberId())->displayName());
			$item->setDescription($this->l10n->t('Auslage: %s', [$reimbursement->getPurpose()]));
		}
		$item->setReference('AUSL-' . $reimbursement->getId());
		$item->setAmountCents($reimbursement->getAmountCents());
		$item->setStatus('open');
		$item->setReimbursementId($reimbursement->getId());
		$item->setCreatedAt($this->now());
		return $this->openItemMapper->insert($item);
	}

	/**
	 * Der getrimmte Text; null, wenn nichts angegeben wurde.
	 *
	 * @param string $label Name des Feldes für die Fehlermeldung (wird übersetzt)
	 * @throws \InvalidArgumentException wenn der Text über `$max` Zeichen hat oder kein gültiges UTF-8 ist
	 */
	private function bounded(?string $text, int $max, string $label): ?string {
		$text = Utf8::wellFormed(trim((string)$text), $this->l10n);
		if (mb_strlen($text) > $max) {
			throw new \InvalidArgumentException($this->l10n->t('%1$s ist zu lang (höchstens %2$d Zeichen).', [$this->l10n->t($label), $max]));
		}
		return $text !== '' ? $text : null;
	}

	private function validDate(string $date): string {
		$date = trim($date);
		$parsed = \DateTime::createFromFormat('!Y-m-d', $date);
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte ein gültiges Datum angeben (JJJJ-MM-TT).'));
		}
		$today = $this->clock->today();
		if ($date > $today) {
			throw new \InvalidArgumentException($this->l10n->t('Das Datum darf nicht in der Zukunft liegen.'));
		}
		return $date;
	}

	private function now(): string {
		return $this->time->getDateTime()->format('Y-m-d H:i:s');
	}
}
