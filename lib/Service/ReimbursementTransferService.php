<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Überweisungsdaten einer freigegebenen Auslage samt GiroCode: wer die
 * Erstattung in der Banking-App anweist, scannt den Code oder kopiert die
 * Felder. Gebucht wird erst mit dem Kontoumsatz ({@see ReimbursementMatchingService},
 * docs/specs/reimbursement-design.md §7).
 *
 * Der Verwendungszweck entsteht hier einmal und steht identisch im GiroCode und
 * in der Anzeige: „<Auslagennummer> - <Zweck>“, auf die 140 Zeichen gekürzt,
 * die eine SEPA-Überweisung zulässt.
 */
class ReimbursementTransferService {

	/** Länge des unstrukturierten Verwendungszwecks einer SEPA-Überweisung. */
	public const MAX_REMITTANCE_LENGTH = 140;

	public function __construct(
		private ReimbursementService $service,
		private MemberMapper $members,
		private EpcQrCodeGenerator $qrCode,
		private LoggerInterface $logger,
		private IL10N $l10n,
		private ClubCurrency $currency,
		private ?IUserManager $users = null,
	) {
	}

	/**
	 * @return array{
	 *     id: int,
	 *     number: ?string,
	 *     recipient: string,
	 *     iban: string,
	 *     amountCents: int,
	 *     remittance: string,
	 *     qrPng: ?string,
	 *     kind: string,
	 *     bankDetailsChanged: ?array{name: string, at: string}
	 * } `qrPng` ist ein PNG als Base64 (ohne Data-URI-Präfix); null, wenn sich der Code nicht erzeugen ließ
	 * @throws DoesNotExistException wenn es den Antrag nicht gibt
	 * @throws \InvalidArgumentException wenn der Antrag nicht (mehr) zu überweisen ist
	 */
	public function prepare(int $id): array {
		$reimbursement = $this->service->find($id);
		if ($reimbursement->getStatus() !== Reimbursement::STATUS_APPROVED) {
			throw new \InvalidArgumentException($this->l10n->t('Nur eine freigegebene Auslage lässt sich überweisen.'));
		}
		$iban = trim($reimbursement->getIban());
		if ($iban === '') {
			// Nach der Anonymisierung des Mitglieds ist die Kontoverbindung leer.
			throw new \InvalidArgumentException($reimbursement->isInvoice()
				? $this->l10n->t('Die IBAN des Rechnungsstellers fehlt noch. Tragen Sie sie unter „Angaben bearbeiten“ aus dem Dokument ein.')
				: $this->l10n->t('Zu diesem Antrag ist keine IBAN gespeichert.'));
		}

		$recipient = $this->recipientName($reimbursement);
		$remittance = $reimbursement->isInvoice()
			? self::invoiceRemittance($reimbursement)
			: self::remittance($reimbursement->getId(), $reimbursement->getNumber(), $reimbursement->getPurpose());

		return [
			'id' => $reimbursement->getId(),
			'number' => $reimbursement->getNumber(),
			'recipient' => $recipient,
			'iban' => $iban,
			'amountCents' => $reimbursement->getAmountCents(),
			'remittance' => $remittance,
			'qrPng' => $this->qrPng($reimbursement, $recipient, $iban, $remittance),
			'kind' => (string)($reimbursement->getKind() ?? Reimbursement::KIND_EXPENSE),
			'bankDetailsChanged' => $reimbursement->isInvoice() ? $this->bankDetailsChangedAfterApproval($reimbursement) : null,
		];
	}

	/**
	 * „Rechnung 4711 - AUSL-2026-0012“: der Rechnungssteller erkennt seine
	 * Rechnung, die App später den Kontoumsatz. Das Projekt bleibt draußen, es
	 * geht den Empfänger nichts an. Gekürzt wird die Rechnungsnummer, nie unsere.
	 */
	public static function invoiceRemittance(Reimbursement $invoice): string {
		$own = $invoice->getNumber() ?? 'Nr. ' . $invoice->getId();
		$theirs = trim((string)preg_replace('/\s+/u', ' ', (string)$invoice->getInvoiceNumber()));
		$text = 'Rechnung ' . ($theirs !== '' ? $theirs : 'vom ' . GermanDate::format((string)$invoice->getExpenseDate()));
		return rtrim(mb_substr($text, 0, max(0, self::MAX_REMITTANCE_LENGTH - mb_strlen($own) - 3))) . ' - ' . $own;
	}

	/**
	 * Wer IBAN oder Empfängername nach der letzten Freigabe geändert hat: die
	 * Freigebenden haben diese Bankverbindung dann nicht gesehen.
	 *
	 * @return array{name: string, at: string}|null
	 */
	private function bankDetailsChangedAfterApproval(Reimbursement $invoice): ?array {
		$changed = null;
		foreach ($this->service->history($invoice->getId()) as $event) {
			if ($event->getAction() === ReimbursementEvent::ACTION_APPROVED) {
				$changed = null;
			} elseif ($event->getAction() === ReimbursementEvent::ACTION_DETAILS_CHANGED
				&& array_intersect(['iban', 'accountHolder'], array_keys((array)($event->decodedData()['changes'] ?? []))) !== []) {
				$uid = $event->getActorUid();
				$changed = ['name' => $this->users?->get($uid)?->getDisplayName() ?? $uid, 'at' => $event->getCreatedAt()];
			}
		}
		return $changed;
	}

	/**
	 * „AUSL-2026-0012 - Material Sommerfest“; Zeilenumbrüche und Mehrfach-
	 * Leerzeichen im Zweck werden zu einem Leerzeichen (ein Umbruch im
	 * GiroCode-Text würde dessen Zeilenformat zerstören). Anträge ohne Nummer
	 * (sollte es nach der Migration nicht geben) fallen auf die Antragsnummer zurück.
	 */
	public static function remittance(int $id, ?string $number, string $purpose): string {
		$purpose = trim((string)preg_replace('/\s+/u', ' ', $purpose));
		$text = ($number ?? 'Auslage Nr. ' . $id) . ($purpose !== '' ? ' - ' . $purpose : '');
		return rtrim(mb_substr($text, 0, self::MAX_REMITTANCE_LENGTH));
	}

	/** Kontoinhaber des Antrags, ohne Angabe der Name des Mitglieds. */
	private function recipientName(Reimbursement $reimbursement): string {
		$holder = trim((string)$reimbursement->getAccountHolder());
		if ($holder !== '') {
			return $holder;
		}
		if ($reimbursement->isInvoice()) {
			return (string)$reimbursement->getSupplier();
		}
		try {
			return $this->members->find($reimbursement->getMemberId())->displayName();
		} catch (DoesNotExistException) {
			return '';
		}
	}

	private function qrPng(Reimbursement $reimbursement, string $recipient, string $iban, string $remittance): ?string {
		// Vereinswährung (#202): GiroCode nur in Euro; die Felder zum Abtippen bleiben.
		if (!$this->currency->isEuro()) {
			return null;
		}
		try {
			return base64_encode($this->qrCode->generatePng($recipient, $iban, null, $reimbursement->getAmountCents(), $remittance));
		} catch (\Throwable $e) {
			// Ohne gd oder Bibliothek bleiben die Felder zum Abtippen.
			$this->logger->warning('Auslage {id}: GiroCode konnte nicht erzeugt werden', [
				'app' => Application::APP_ID,
				'id' => $reimbursement->getId(),
				'exception' => $e,
			]);
			return null;
		}
	}
}
