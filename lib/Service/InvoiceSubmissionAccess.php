<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCP\IUserSession;

/**
 * Wer „Rechnungen einreichen“ sieht (#498). Maßgeblich ist das angemeldete
 * Nextcloud-Konto, weder Rolle noch Mitgliedschaft.
 *
 * Wer nicht mehr einreichen darf (Berechtigung entzogen, Funktion aus), behält
 * den Lesezugriff auf die eigenen Einreichungen: sonst ließe sich nicht mehr
 * nachsehen, ob sie bezahlt sind.
 *
 * Zentrale Stelle wie {@see ReimbursementAccess}: PermissionMiddleware und
 * „me“-Auskunft nutzen beide diese Klasse.
 */
class InvoiceSubmissionAccess {

	public function __construct(
		private InvoiceSubmissionSettings $settings,
		private ReimbursementMapper $mapper,
		private IUserSession $userSession,
	) {
	}

	/** Das angemeldete Konto, wenn es den Bereich sehen darf – sonst null. */
	public function currentUid(): ?string {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return null;
		}
		return $this->settings->maySubmit($uid) || $this->mapper->countInvoicesBySubmitter($uid) > 0 ? $uid : null;
	}

	/** Ob das angemeldete Konto Neues einreichen oder Dokumente nachreichen darf. */
	public function canSubmit(): bool {
		return $this->settings->maySubmit($this->userSession->getUser()?->getUID() ?? '');
	}

	/** @return array{available: bool} */
	public function describeCurrent(): array {
		return ['available' => $this->currentUid() !== null];
	}
}
