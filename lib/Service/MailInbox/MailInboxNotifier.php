<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

use OCA\Vereinsbuchhaltung\Activity\MailInboxProvider;
use OCA\Vereinsbuchhaltung\Activity\MailInboxSetting;
use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\PermissionMapper;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\Activity\IManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Meldet neue Belege aus dem E-Mail-Eingang (#402) allen, die buchen dürfen.
 *
 * Über die Aktivitäten der Nextcloud: dort stellt jede Person selbst ein, ob
 * sie eine Push-Nachricht, eine E-Mail oder beides bekommt. Je Abruf entsteht
 * eine Meldung, auch bei mehreren Rechnungen, und nie mit Anhang.
 *
 * @phpstan-import-type Result from MailInboxService
 */
class MailInboxNotifier {

	private const MAX_NAMES = 5;

	public function __construct(
		private IManager $activity,
		private PermissionMapper $permissions,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** @param Result $result */
	public function received(array $result): void {
		$problems = array_merge($result['unusable'], $result['blocked']);
		if ($result['files'] === [] && $problems === [] && $result['skipped'] === 0) {
			return;
		}
		$this->publish(MailInboxProvider::SUBJECT_RECEIVED, [
			'count' => count($result['files']),
			'files' => array_slice($result['files'], 0, self::MAX_NAMES),
			'senders' => array_slice($result['senders'], 0, self::MAX_NAMES),
			'problems' => count($problems) + $result['skipped'],
			'problemFiles' => array_slice($problems, 0, self::MAX_NAMES),
		], [PermissionService::ROLE_WRITE, PermissionService::ROLE_ADMIN]);
	}

	/** Seit $since können Nachrichten eingetroffen sein, die der Abruf nicht kennt. */
	public function gap(int $since): void {
		$this->publish(MailInboxProvider::SUBJECT_GAP, ['since' => $since], [PermissionService::ROLE_WRITE, PermissionService::ROLE_ADMIN]);
	}

	/** Tagesgrenze erreicht: der Rest wartet im Postfach. */
	public function limited(): void {
		$this->publish(MailInboxProvider::SUBJECT_LIMITED, [], [PermissionService::ROLE_WRITE, PermissionService::ROLE_ADMIN]);
	}

	public function failing(int $since): void {
		$this->publish(MailInboxProvider::SUBJECT_FAILING, ['since' => $since], [PermissionService::ROLE_ADMIN]);
	}

	/**
	 * @param array<string, mixed> $params
	 * @param list<string> $roles
	 */
	private function publish(string $subject, array $params, array $roles): void {
		foreach ($this->recipients($roles) as $uid) {
			try {
				$event = $this->activity->generateEvent();
				$event->setApp(Application::APP_ID)
					->setType(MailInboxSetting::TYPE)
					->setAffectedUser($uid)
					->setTimestamp($this->time->getTime())
					->setSubject($subject, $params)
					->setObject('mail_inbox', 0);
				$this->activity->publish($event);
			} catch (\Throwable $e) {
				// Eine fehlgeschlagene Meldung darf den Abruf nicht scheitern lassen: die Datei liegt schon im Ordner.
				$this->logger->warning('E-Mail-Eingang: Meldung fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);
			}
		}
	}

	/**
	 * Wer eine der Rollen ausdrücklich hat. Nextcloud-Administratoren sind
	 * zwar immer Verwalter, haben mit der Buchhaltung aber oft nichts zu tun:
	 * sie bekommen die Meldung nur, wenn es sonst niemanden gibt.
	 *
	 * @param list<string> $roles
	 * @return list<string>
	 */
	public function recipients(array $roles): array {
		$uids = [];
		foreach ($this->permissions->findAll() as $permission) {
			if (!in_array($permission->getRole(), $roles, true)) {
				continue;
			}
			if ($permission->getPrincipalType() === 'user') {
				$uids[] = $permission->getPrincipalId();
			} elseif ($permission->getPrincipalType() === 'group') {
				array_push($uids, ...$this->members($permission->getPrincipalId()));
			}
		}
		return $this->active($uids) ?: $this->active($this->members('admin'));
	}

	/** @return list<string> */
	private function members(string $group): array {
		$uids = [];
		foreach ($this->groupManager->get($group)?->getUsers() ?? [] as $user) {
			$uids[] = $user->getUID();
		}
		return $uids;
	}

	/**
	 * @param list<string> $uids
	 * @return list<string>
	 */
	private function active(array $uids): array {
		return array_values(array_filter(
			array_unique($uids),
			fn (string $uid): bool => $this->userManager->get($uid)?->isEnabled() === true,
		));
	}
}
