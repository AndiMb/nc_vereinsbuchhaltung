<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserManager;

/**
 * Die JSON-Gestalt eines Auslagenantrags - eine für das Mitglied, eine für die
 * Verwaltung (docs/specs/reimbursement-design.md §3 und §5). Die Einzelansicht trägt
 * zusätzlich die Kontoverbindung (Kontoinhaber) des Antrags.
 *
 * Das Mitglied sieht Status mit Fortschritt, Zeitstempel, Ablehnungsgrund und
 * Auszahlungstermin, aber nie die Namen der Freigeber und keine Dubletten-
 * hinweise. Die Verwaltung sieht die volle Historie mit Namen; die IBAN
 * erscheint dort voll nur für Buchhalter und Verwalter, für Revisoren maskiert.
 *
 * Für Listen vorher {@see preload()} aufrufen: die Freigeber aller Anträge
 * kommen dann in einer Abfrage statt einer je Zeile.
 */
class ReimbursementPresenter {

	/** @var array<string, string> Anzeigenamen, je Nutzerkennung einmal aufgelöst */
	private array $userNames = [];
	/** @var array<int, string> */
	private array $memberNames = [];
	/** @var list<string>|null der Kreis der Freigeber, einmal je Anfrage ermittelt */
	private ?array $approverPool = null;
	/** @var array<int, list<string>> Freigeber je Antrag, durch preload() gefüllt */
	private array $approversById = [];

	public function __construct(
		private ReimbursementService $service,
		private ReimbursementSettings $settings,
		private MemberMapper $members,
		private IUserManager $users,
	) {
	}

	/**
	 * Holt die Freigeber aller Anträge einer Liste auf einmal.
	 *
	 * @param list<Reimbursement> $reimbursements
	 */
	public function preload(array $reimbursements): void {
		$ids = array_map(static fn (Reimbursement $r): int => $r->getId(), $reimbursements);
		$found = $this->service->approverUidsFor($ids);
		foreach ($ids as $id) {
			$this->approversById[$id] = $found[$id] ?? [];
		}
	}

	/**
	 * @param bool $detail mit voller IBAN, Dateien und Historie (Einzelansicht)
	 * @return array<string,mixed>
	 */
	public function forMember(Reimbursement $reimbursement, bool $detail = false): array {
		$data = $this->base($reimbursement) + [
			'canWithdraw' => $reimbursement->getStatus() === Reimbursement::STATUS_SUBMITTED,
		];
		unset($data['submittedBy'], $data['openItemId'], $data['journalId']);

		if ($detail) {
			$data['iban'] = $reimbursement->getIban();
			$data += $this->account($reimbursement);
			$data['files'] = $this->files($reimbursement);
			$data['history'] = [];
			$history = $this->service->history($reimbursement->getId());
			foreach ($history as $event) {
				if ($event->getAction() !== ReimbursementEvent::ACTION_DUPLICATE_HINT) {
					$data['history'][] = $event->toArray(false);
				}
			}
			$data['originalAmountCents'] = self::originalAmount($history);
		}
		return $data;
	}

	/**
	 * Eine eingereichte Rechnung für das einreichende Konto (#498): Stand,
	 * Dokumente und Verlauf ohne Namen der Verwaltung, die IBAN nur maskiert.
	 *
	 * @param bool $detail mit Dateien und Historie (Einzelansicht)
	 * @return array<string,mixed>
	 */
	public function forSubmitter(Reimbursement $reimbursement, bool $detail = false): array {
		$data = $this->base($reimbursement) + [
			'canWithdraw' => $reimbursement->getStatus() === Reimbursement::STATUS_SUBMITTED,
		];
		unset($data['memberId'], $data['submittedBy'], $data['openItemId'], $data['journalId'], $data['travel']);
		if ($detail) {
			$data['files'] = $this->files($reimbursement);
			$data['history'] = [];
			foreach ($this->service->history($reimbursement->getId()) as $event) {
				if ($event->getAction() !== ReimbursementEvent::ACTION_DUPLICATE_HINT) {
					$data['history'][] = $event->toArray(false);
				}
			}
		}
		return $data;
	}

	/**
	 * @param string $actorUid der angemeldete Nutzer, für „kann ich freigeben?“
	 * @param bool $fullIban Buchhalter und Verwalter sehen die ganze IBAN, Revisoren nur maskiert
	 * @param bool $detail mit Dateien und Historie (Einzelansicht)
	 * @return array<string,mixed>
	 */
	public function forStaff(Reimbursement $reimbursement, string $actorUid, bool $fullIban, bool $detail = false): array {
		$approvers = $this->approversOf($reimbursement);
		$openForDecision = $reimbursement->isOpenForDecision();
		$ownRequest = $actorUid === $this->service->submitterOf($reimbursement);
		$mayDecide = $openForDecision
			&& !$ownRequest
			&& in_array($actorUid, $this->approverPool ??= $this->settings->approverUids(), true);

		$data = $this->base($reimbursement) + [
			// Bei Rechnungen das einreichende Konto; nach dessen Löschung leer.
			'memberName' => $reimbursement->isInvoice()
				? ($reimbursement->getSubmittedBy() !== '' ? $this->userName($reimbursement->getSubmittedBy()) : '')
				: $this->memberName($reimbursement->getMemberId()),
			'ownRequest' => $ownRequest,
			'openForDecision' => $openForDecision,
			'alreadyApproved' => in_array($actorUid, $approvers, true),
			'canApprove' => $mayDecide && !in_array($actorUid, $approvers, true) && $reimbursement->missingDetails() === [],
			'canReject' => $mayDecide,
			// Bei Rechnungen ändert „Angaben bearbeiten“ auch den Betrag.
			'canCorrect' => $mayDecide && !$reimbursement->isInvoice(),
			'canEditDetails' => $reimbursement->detailsEditable(),
			'canPay' => $reimbursement->getStatus() === Reimbursement::STATUS_APPROVED,
		];
		if ($fullIban) {
			$data['iban'] = $reimbursement->getIban();
		}

		if ($detail) {
			$data += $this->account($reimbursement);
			$data['files'] = $this->files($reimbursement);
			$data['history'] = [];
			$data['duplicateHint'] = false;
			$history = $this->service->history($reimbursement->getId());
			// Der Stand, auf den sich eine Freigabe bezieht, siehe ReimbursementService::approve().
			$data['revision'] = $history === [] ? 0 : $history[count($history) - 1]->getSeq();
			$data['originalAmountCents'] = self::originalAmount($history);
			foreach ($history as $event) {
				$entry = $event->toArray(true);
				$entry['actorName'] = $this->userName($event->getActorUid());
				$data['history'][] = $entry;
				if ($event->getAction() === ReimbursementEvent::ACTION_DUPLICATE_HINT) {
					$data['duplicateHint'] = true;
				}
			}
		}
		return $data;
	}

	/**
	 * Der ursprünglich beantragte Betrag, falls ihn ein Verwalter korrigiert hat (#353), sonst null.
	 *
	 * @param ReimbursementEvent[] $history
	 */
	private static function originalAmount(array $history): ?int {
		foreach ($history as $event) {
			if ($event->getAction() === ReimbursementEvent::ACTION_AMOUNT_CORRECTED) {
				$from = $event->decodedData()['from'] ?? null;
				return is_int($from) ? $from : null;
			}
		}
		return null;
	}

	/** @return array<string,mixed> */
	private function base(Reimbursement $reimbursement): array {
		return $reimbursement->jsonSerialize() + [
			'progress' => $this->service->progress($reimbursement, $this->approversOf($reimbursement)),
			'ibanMasked' => Mandate::maskIban($reimbursement->getIban()),
			'missing' => $reimbursement->missingDetails(),
		];
	}

	/**
	 * Kontoinhaber der Kontoverbindung; bei Anträgen aus der Zeit vor dem
	 * Formular fehlen sie (null).
	 *
	 * @return array{accountHolder: ?string}
	 */
	private function account(Reimbursement $reimbursement): array {
		return ['accountHolder' => $reimbursement->getAccountHolder()];
	}

	/** @return list<array<string,mixed>> */
	private function files(Reimbursement $reimbursement): array {
		return array_map(static fn ($file) => $file->jsonSerialize(), $this->service->files($reimbursement->getId()));
	}

	/** @return list<string> */
	private function approversOf(Reimbursement $reimbursement): array {
		return $this->approversById[$reimbursement->getId()] ??= $this->service->approverUids($reimbursement->getId());
	}

	private function userName(string $uid): string {
		return $this->userNames[$uid] ??= ($this->users->get($uid)?->getDisplayName() ?? $uid);
	}

	private function memberName(int $memberId): string {
		if (!isset($this->memberNames[$memberId])) {
			try {
				$this->memberNames[$memberId] = $this->members->find($memberId)->displayName();
			} catch (DoesNotExistException) {
				$this->memberNames[$memberId] = '';
			}
		}
		return $this->memberNames[$memberId];
	}
}
