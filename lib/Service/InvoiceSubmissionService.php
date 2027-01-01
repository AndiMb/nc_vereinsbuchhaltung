<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\NumberRange;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\Text\Utf8;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Rechnungen, die der Verein direkt an den Rechnungssteller zahlt (#498):
 * einreichen und die Angaben ergänzen. Freigabe, Überweisung, Buchung und
 * Historie teilen sie sich mit den Auslagen ({@see ReimbursementService}).
 *
 * Einreichen verlangt nur Dokumente und das Projekt. Betrag, Rechnungssteller
 * und Datum trägt spätestens vor der Freigabe ein Buchhalter oder Verwalter
 * aus dem Dokument ein, die IBAN spätestens vor der Überweisung.
 */
class InvoiceSubmissionService {

	public const MAX_PROJECT_LENGTH = 255;
	// Längen wie die Spalten der Migrationen 169 und 171.
	private const MAX_TEXT_LENGTH = 255;
	private const MAX_INVOICE_NUMBER_LENGTH = 100;

	/** Wer zahlt an wen wie viel: eine Änderung daran macht erteilte Freigaben ungültig. */
	private const APPROVAL_RELEVANT = ['amountCents', 'supplier', 'expenseDate'];

	private ClubClock $clock;

	public function __construct(
		private ReimbursementMapper $mapper,
		private OpenItemMapper $openItems,
		private ReimbursementEventLog $log,
		private ReimbursementFileService $files,
		private ReimbursementMailService $mail,
		private ReimbursementSettings $approvers,
		private InvoiceSubmissionSettings $settings,
		private NumberRangeService $numbers,
		private CostCenterDefaults $costCenterDefaults,
		private BookingCostCenterMapper $costCenters,
		private IbanValidator $ibanValidator,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private ITimeFactory $time,
		private IL10N $l10n,
		?ClubClock $clock = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	/**
	 * Die Kostenstellen zur Auswahl beim Einreichen, nur Kürzel und Name.
	 *
	 * @return list<array{id: int, code: string, name: string}> leer, wenn das Modul aus ist
	 */
	public function costCenterOptions(): array {
		$usable = $this->costCenterDefaults->usableIds(Application::BOOK);
		if ($usable === []) {
			return [];
		}
		$options = [];
		foreach ($this->costCenters->findAll(Application::BOOK) as $costCenter) {
			if (in_array($costCenter->getId(), $usable, true)) {
				$options[] = ['id' => $costCenter->getId(), 'code' => (string)$costCenter->getCode(), 'name' => (string)$costCenter->getName()];
			}
		}
		return $options;
	}

	/**
	 * @param array<string, mixed> $details `project` ist Pflicht, alles andere freiwillig, siehe {@see normalize()}
	 * @param list<array{name: string, content: string}> $uploads mindestens ein Dokument
	 * @throws \InvalidArgumentException bei ungültigen Angaben oder wenn das Konto nicht einreichen darf
	 */
	public function submit(string $actorUid, array $details, array $uploads): Reimbursement {
		if (!$this->settings->maySubmit($actorUid)) {
			throw new \InvalidArgumentException($this->l10n->t('Das Einreichen von Rechnungen ist für dieses Konto nicht freigeschaltet.'));
		}
		$details = $this->normalize($details + ['project' => '']);
		if ($uploads === []) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte mindestens ein Dokument hochladen.'));
		}
		if (count($uploads) > ReimbursementService::MAX_FILES) {
			throw new \InvalidArgumentException($this->l10n->t('Zu viele Dateien (höchstens %d je Antrag).', [ReimbursementService::MAX_FILES]));
		}
		$required = $this->settings->requiredApprovals();
		if (count($this->approvers->approversFor($actorUid)) < $required) {
			throw new \InvalidArgumentException($this->l10n->t('Der Antrag kann derzeit nicht eingereicht werden: Es gibt nicht genug Verwalter, die ihn freigeben könnten. Bitte wenden Sie sich an den Vorstand.'));
		}

		return $this->transaction->run(function () use ($actorUid, $details, $uploads, $required): Reimbursement {
			$invoice = new Reimbursement();
			$invoice->setNumber($this->numbers->issue(NumberRange::KIND_REIMBURSEMENT, new \DateTimeImmutable($this->clock->today()))['number']);
			$invoice->setKind(Reimbursement::KIND_INVOICE);
			$invoice->setMemberId(Reimbursement::NO_MEMBER);
			$invoice->setAmountCents(0);
			$invoice->setExpenseDate('');
			$invoice->setPurpose('');
			$invoice->setIban('');
			$invoice->setStatus(Reimbursement::STATUS_SUBMITTED);
			$invoice->setRequiredApprovals($required);
			$invoice->setSubmittedBy($actorUid);
			$invoice->setSubmittedAt($this->now());
			$this->apply($invoice, $details);
			$invoice = $this->mapper->insert($invoice);

			$names = [];
			$duplicates = [];
			foreach ($uploads as $upload) {
				$file = $this->files->add($invoice, $upload['name'], $upload['content']);
				$names[] = $file->getFileName();
				foreach ($this->files->duplicatesOf($file) as $other) {
					$duplicates[] = ['file' => $file->getFileName(), 'reimbursementId' => $other->getReimbursementId()];
				}
			}

			$this->log->append($invoice->getId(), ReimbursementEvent::ACTION_SUBMITTED, $actorUid, ReimbursementEvent::ROLE_SUBMITTER, null, [
				'kind' => Reimbursement::KIND_INVOICE,
				'project' => $invoice->getProject(),
				'amountCents' => $invoice->getAmountCents(),
				'supplier' => $invoice->getSupplier(),
				// In der Hash-Kette nur maskiert: dort ließe sie sich nie wieder entfernen.
				'iban' => Mandate::maskIban($invoice->getIban()),
				'requiredApprovals' => $required,
				'receipts' => $names,
			]);
			if ($duplicates !== []) {
				$this->log->append($invoice->getId(), ReimbursementEvent::ACTION_DUPLICATE_HINT, $actorUid, ReimbursementEvent::ROLE_SUBMITTER, null, ['matches' => $duplicates]);
			}
			$this->audit->log('Rechnung eingereicht', 'reimbursement', $invoice->getId(), ['project' => $invoice->getProject()]);
			$this->transaction->afterCommit(fn () => $this->mail->submitted($invoice));
			return $invoice;
		});
	}

	/**
	 * Ergänzt oder ändert Angaben einer Rechnung, solange sie nicht überwiesen
	 * ist. Jede Änderung steht mit altem und neuem Wert in der Historie.
	 *
	 * Ändern sich Betrag, Rechnungssteller oder Datum nach einer Freigabe,
	 * verfallen die Freigaben, und ein schon entstandener offener Posten
	 * verschwindet wieder. IBAN, Empfängername und die übrigen Angaben lassen die
	 * Freigabe bestehen; die Überweisung weist auf eine nachträglich geänderte
	 * Bankverbindung hin ({@see ReimbursementTransferService}).
	 *
	 * @param array<string, mixed> $details nur die übergebenen Felder ändern sich, siehe {@see normalize()}
	 * @throws \InvalidArgumentException bei ungültigen Angaben oder wenn sich nichts mehr ändern lässt
	 * @throws DoesNotExistException
	 */
	public function updateDetails(int $id, string $actorUid, array $details): Reimbursement {
		$run = function () use ($id, $actorUid, $details): Reimbursement {
			$invoice = $this->mapper->find($id);
			if (!$invoice->isInvoice()) {
				throw new \InvalidArgumentException($this->l10n->t('Nur bei eingereichten Rechnungen lassen sich die Angaben bearbeiten.'));
			}
			if (!$invoice->detailsEditable()) {
				throw new \InvalidArgumentException($this->l10n->t('Die Angaben lassen sich nur bis zur Überweisung ändern.'));
			}
			$clean = $this->normalize($details, $invoice->getCostCenterId());
			$changes = [];
			foreach ($clean as $field => $value) {
				$before = $this->read($invoice, $field);
				if ($before !== $value) {
					$changes[$field] = $field === 'iban'
						? ['from' => Mandate::maskIban((string)$before), 'to' => Mandate::maskIban((string)$value)]
						: ['from' => $before, 'to' => $value];
				}
			}
			if ($changes === []) {
				return $invoice;
			}

			$resets = $invoice->getStatus() !== Reimbursement::STATUS_SUBMITTED
				&& array_intersect(array_keys($changes), self::APPROVAL_RELEVANT) !== [];
			$this->log->append(
				$id,
				$resets ? ReimbursementEvent::ACTION_DETAILS_RESET : ReimbursementEvent::ACTION_DETAILS_CHANGED,
				$actorUid,
				ReimbursementEvent::ROLE_STAFF,
				null,
				['changes' => $changes],
			);
			$this->apply($invoice, $clean);
			if ($resets) {
				$this->reopen($invoice);
			}
			$invoice = $this->mapper->update($invoice);
			$this->audit->log('Rechnung: Angaben geändert', 'reimbursement', $id, ['fields' => array_keys($changes), 'approvalsVoided' => $resets]);
			return $invoice;
		};
		return $this->transaction->isActive() ? $this->transaction->run($run) : $this->transaction->runWithRetry($run);
	}

	private function reopen(Reimbursement $invoice): void {
		$openItemId = $invoice->getOpenItemId();
		if ($openItemId !== null) {
			try {
				$this->openItems->delete($this->openItems->find($openItemId));
			} catch (DoesNotExistException) {
			}
			$invoice->setOpenItemId(null);
		}
		$invoice->setDecidedAt(null);
		$invoice->setStatus(Reimbursement::STATUS_SUBMITTED);
	}

	/**
	 * Prüft und vereinheitlicht die übergebenen Felder; unbekannte fallen weg.
	 *
	 * Felder: project, purpose (Bemerkung), costCenterId, amountCents, supplier,
	 * invoiceNumber, expenseDate (Rechnungsdatum), dueDate, iban, accountHolder.
	 * Leere Werte heißen „nicht angegeben“; nur das Projekt ist Pflicht.
	 *
	 * @param array<string, mixed> $details
	 * @param int|null $currentCostCenterId die schon gespeicherte Kostenstelle darf stehen bleiben, auch wenn sie inzwischen inaktiv ist
	 * @return array<string, int|string|null>
	 * @throws \InvalidArgumentException
	 */
	private function normalize(array $details, ?int $currentCostCenterId = null): array {
		$clean = [];
		if (array_key_exists('project', $details)) {
			$project = $this->text($details['project'], self::MAX_PROJECT_LENGTH, $this->l10n->t('Projekt'));
			if ($project === null) {
				throw new \InvalidArgumentException($this->l10n->t('Bitte das Projekt angeben.'));
			}
			$clean['project'] = $project;
		}
		if (array_key_exists('purpose', $details)) {
			$clean['purpose'] = $this->text($details['purpose'], ReimbursementService::MAX_PURPOSE_LENGTH, $this->l10n->t('Bemerkung')) ?? '';
		}
		if (array_key_exists('supplier', $details)) {
			$clean['supplier'] = $this->text($details['supplier'], self::MAX_TEXT_LENGTH, $this->l10n->t('Rechnungssteller'));
		}
		if (array_key_exists('invoiceNumber', $details)) {
			$clean['invoiceNumber'] = $this->text($details['invoiceNumber'], self::MAX_INVOICE_NUMBER_LENGTH, $this->l10n->t('Rechnungsnummer'));
		}
		if (array_key_exists('accountHolder', $details)) {
			$clean['accountHolder'] = $this->text($details['accountHolder'], self::MAX_TEXT_LENGTH, $this->l10n->t('Kontoinhaber'));
		}
		if (array_key_exists('amountCents', $details)) {
			$amount = (int)($details['amountCents'] ?? 0);
			if ($amount < 0) {
				throw new \InvalidArgumentException($this->l10n->t('Der Betrag muss größer als 0 sein.'));
			}
			$clean['amountCents'] = $amount;
		}
		if (array_key_exists('expenseDate', $details)) {
			$date = $this->date($details['expenseDate']);
			if ($date !== null && $date > $this->clock->today()) {
				throw new \InvalidArgumentException($this->l10n->t('Das Rechnungsdatum darf nicht in der Zukunft liegen.'));
			}
			$clean['expenseDate'] = $date ?? '';
		}
		if (array_key_exists('dueDate', $details)) {
			$clean['dueDate'] = $this->date($details['dueDate']);
		}
		if (array_key_exists('iban', $details)) {
			$iban = $this->ibanValidator->validate((string)$details['iban']);
			if ($iban !== null && !self::ibanChecksumValid($iban)) {
				throw new \InvalidArgumentException($this->l10n->t('Die Prüfziffer dieser IBAN stimmt nicht – bitte noch einmal prüfen.'));
			}
			$clean['iban'] = $iban ?? '';
		}
		if (array_key_exists('costCenterId', $details)) {
			$costCenterId = (int)($details['costCenterId'] ?? 0);
			if ($costCenterId > 0 && $costCenterId !== $currentCostCenterId
				&& !in_array($costCenterId, $this->costCenterDefaults->usableIds(Application::BOOK), true)) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Kostenstelle steht nicht zur Auswahl.'));
			}
			$clean['costCenterId'] = $costCenterId > 0 ? $costCenterId : null;
		}
		return $clean;
	}

	/** @param array<string, int|string|null> $clean geprüfte Werte aus {@see normalize()} */
	private function apply(Reimbursement $invoice, array $clean): void {
		foreach ($clean as $field => $value) {
			$invoice->{'set' . ucfirst($field)}($value);
		}
	}

	private function read(Reimbursement $invoice, string $field): int|string|null {
		return $invoice->{'get' . ucfirst($field)}();
	}

	/**
	 * Einzeiliger Text; null, wenn nichts angegeben ist. Steuerzeichen und
	 * Umbrüche sind verboten: Rechnungssteller, Kontoinhaber und
	 * Rechnungsnummer landen im zeilenweise aufgebauten GiroCode, wo ein Umbruch
	 * eine fremde IBAN unterschieben könnte.
	 */
	private function text(mixed $value, int $max, string $label): ?string {
		$text = Utf8::wellFormed(trim(is_scalar($value) ? (string)$value : ''), $this->l10n);
		if (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $text) === 1) {
			throw new \InvalidArgumentException($this->l10n->t('%s darf keine Zeilenumbrüche oder Steuerzeichen enthalten.', [$label]));
		}
		if (mb_strlen($text) > $max) {
			throw new \InvalidArgumentException($this->l10n->t('%1$s ist zu lang (höchstens %2$d Zeichen).', [$label, $max]));
		}
		return $text !== '' ? $text : null;
	}

	private function date(mixed $value): ?string {
		$date = trim(is_scalar($value) ? (string)$value : '');
		if ($date === '') {
			return null;
		}
		$parsed = \DateTime::createFromFormat('!Y-m-d', $date);
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte ein gültiges Datum angeben (JJJJ-MM-TT).'));
		}
		return $date;
	}

	/** Prüfziffer nach ISO 7064 (Modulo 97): fängt Tippfehler beim Abschreiben aus dem Dokument. */
	private static function ibanChecksumValid(string $iban): bool {
		$remainder = 0;
		foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
			$digits = ctype_digit($char) ? $char : (string)(ord($char) - 55);
			foreach (str_split($digits) as $digit) {
				$remainder = ($remainder * 10 + (int)$digit) % 97;
			}
		}
		return $remainder === 1;
	}

	private function now(): string {
		return $this->time->getDateTime()->format('Y-m-d H:i:s');
	}
}
