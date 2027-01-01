<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Einstellungen für „Rechnungen einreichen“ (#498): Schalter, nötige Freigaben
 * und die Nextcloud-Nutzer und -Gruppen, die einreichen dürfen.
 *
 * Die Berechtigung ist keine Rolle: Wer einreichen darf, sieht nur das
 * Formular und die eigenen Einreichungen, nichts aus der Buchhaltung. Ohne
 * Eintrag darf niemand einreichen, auch kein Verwalter.
 *
 * Der Kreis der Freigeber ist derselbe wie bei den Auslagen
 * ({@see ReimbursementSettings::approverUids()}).
 */
class InvoiceSubmissionSettings {

	public const SETTING_ENABLED = 'invoice_submission_enabled';
	public const SETTING_REQUIRED_APPROVALS = 'invoice_submission_required_approvals';
	public const SETTING_USERS = 'invoice_submission_users';
	public const SETTING_GROUPS = 'invoice_submission_groups';
	public const DEFAULT_REQUIRED_APPROVALS = 1;

	public function __construct(
		private IAppConfig $config,
		private ReimbursementSettings $reimbursements,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IL10N $l10n,
	) {
	}

	public function isEnabled(): bool {
		return $this->config->getValueString(Application::APP_ID, self::SETTING_ENABLED, '0') === '1';
	}

	public function requiredApprovals(): int {
		return max(1, (int)$this->config->getValueString(Application::APP_ID, self::SETTING_REQUIRED_APPROVALS, (string)self::DEFAULT_REQUIRED_APPROVALS));
	}

	/** @return list<string> Nutzerkennungen */
	public function users(): array {
		return $this->readList(self::SETTING_USERS);
	}

	/** @return list<string> Gruppenkennungen */
	public function groups(): array {
		return $this->readList(self::SETTING_GROUPS);
	}

	/** Ob dieses Konto jetzt neue Rechnungen einreichen darf. */
	public function maySubmit(string $uid): bool {
		if ($uid === '' || !$this->isEnabled()) {
			return false;
		}
		if (in_array($uid, $this->users(), true)) {
			return true;
		}
		foreach ($this->groups() as $gid) {
			if ($this->groupManager->isInGroup($uid, $gid)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array{enabled: bool, requiredApprovals: int, users: list<string>, groups: list<string>, approverCount: int}
	 */
	public function describe(): array {
		return [
			'enabled' => $this->isEnabled(),
			'requiredApprovals' => $this->requiredApprovals(),
			'users' => $this->users(),
			'groups' => $this->groups(),
			'approverCount' => count($this->reimbursements->approverUids()),
		];
	}

	/**
	 * @param list<string> $users
	 * @param list<string> $groups
	 * @throws \InvalidArgumentException bei einem ungültigen N, zu wenigen Verwaltern oder unbekannten Nutzern und Gruppen
	 */
	public function save(bool $enabled, int $requiredApprovals, array $users, array $groups): void {
		if ($requiredApprovals < 1) {
			throw new \InvalidArgumentException($this->l10n->t('Mindestens eine Freigabe ist erforderlich.'));
		}
		// Unbekannte Kennungen nicht speichern: ein später angelegtes Konto mit
		// dieser Kennung bekäme die Berechtigung, ohne dass sie jemand vergeben hat.
		foreach ($users as $uid) {
			if (!$this->userManager->userExists($uid)) {
				throw new \InvalidArgumentException($this->l10n->t('Diesen Nextcloud-Nutzer gibt es nicht: %s', [$uid]));
			}
		}
		foreach ($groups as $gid) {
			if (!$this->groupManager->groupExists($gid)) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Nextcloud-Gruppe gibt es nicht: %s', [$gid]));
			}
		}
		if ($enabled) {
			$available = count($this->reimbursements->approverUids());
			if ($available < $requiredApprovals + 1) {
				throw new \InvalidArgumentException($this->l10n->t(
					'Für %1$d Freigaben braucht es mindestens %2$d Verwalter (der Einreicher kann seinen eigenen Antrag nicht freigeben), vorhanden sind %3$d.',
					[$requiredApprovals, $requiredApprovals + 1, $available],
				));
			}
		}
		$this->config->setValueString(Application::APP_ID, self::SETTING_ENABLED, $enabled ? '1' : '0');
		$this->config->setValueString(Application::APP_ID, self::SETTING_REQUIRED_APPROVALS, (string)$requiredApprovals);
		$this->writeList(self::SETTING_USERS, $users);
		$this->writeList(self::SETTING_GROUPS, $groups);
	}

	/**
	 * Entzieht einem gelöschten Nutzer oder einer gelöschten Gruppe die
	 * Berechtigung (wie die Rollen, #298).
	 *
	 * @param 'user'|'group' $type
	 * @return bool ob es etwas zu entziehen gab
	 */
	public function forgetPrincipal(string $type, string $id): bool {
		$key = $type === 'user' ? self::SETTING_USERS : self::SETTING_GROUPS;
		$list = $this->readList($key);
		if (!in_array($id, $list, true)) {
			return false;
		}
		$this->writeList($key, array_values(array_filter($list, static fn (string $entry): bool => $entry !== $id)));
		return true;
	}

	/** @return list<string> */
	private function readList(string $key): array {
		$decoded = json_decode($this->config->getValueString(Application::APP_ID, $key, '[]'), true);
		return is_array($decoded) ? array_values(array_filter($decoded, static fn ($v): bool => is_string($v) && $v !== '')) : [];
	}

	/** @param list<string> $list */
	private function writeList(string $key, array $list): void {
		$this->config->setValueString(Application::APP_ID, $key, json_encode(array_values(array_unique($list)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
	}
}
