<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\AiSuggestion;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\TaskProcessing\Exception\Exception as TaskException;
use OCP\TaskProcessing\Exception\NotFoundException;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use Psr\Log\LoggerInterface;

/**
 * Kontovorschläge der KI für offene Bankumsätze (Issue #5), ausschließlich über
 * Nextclouds TaskProcessing: welcher Anbieter die Daten sieht, legt der
 * Nextcloud-Administrator fest.
 *
 * Eine eigene Tabelle gibt es nicht: Zustand und Antwort stehen in den Aufgaben
 * des Nutzers, `customId` nennt die Umsätze. Weil Nextcloud Aufgaben samt
 * Eingabe monatelang aufhebt und darin Namen stehen, löscht die App sie selbst:
 * sobald keiner ihrer Umsätze mehr offen ist, spätestens nach
 * {@see KEEP_SECONDS}, und beim Ausschalten sofort alle. Die Anfragen anderer
 * Nutzer räumt {@see \OCA\Vereinsbuchhaltung\BackgroundJob\AiSuggestionCleanupJob} auf.
 */
class AiSuggestionService {

	public const TASK_TYPE = 'core:text2text';
	/** Umsätze je Aufgabe. Alle Kennungen müssen in die 255 Zeichen der customId passen. */
	public const BATCH = 20;
	/** Umsätze je Anfrage. */
	public const MAX_PER_REQUEST = 200;
	private const KEEP_SECONDS = 14 * 86400;
	private const CUSTOM_ID_PREFIX = 'accounts:';

	public function __construct(
		private AiSuggestionSettings $settings,
		private IManager $tasks,
		private BankTransactionMapper $transactions,
		private AccountMapper $accounts,
		private AuditService $audit,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** Hat der Nextcloud-Administrator einen Anbieter für Textaufgaben eingerichtet? */
	public function isAvailable(): bool {
		return in_array(self::TASK_TYPE, $this->tasks->getAvailableTaskTypeIds(), true);
	}

	/** @return array{enabled: bool, available: bool, consent: array{by: string, at: string}|null} */
	public function settingsView(): array {
		return [
			'enabled' => $this->settings->isEnabled(),
			'available' => $this->isAvailable(),
			'consent' => $this->settings->consent(),
		];
	}

	public function enable(string $uid): void {
		if ($this->settings->isEnabled()) {
			return;
		}
		$this->settings->enable($uid, $this->time->getDateTime());
		$this->audit->log('KI-Kontovorschläge eingeschaltet', 'settings', null, ['Datenschutzhinweis' => 'bestätigt']);
	}

	/** Schaltet aus, bricht laufende Aufgaben aller Nutzer ab und löscht sie. */
	public function disable(): void {
		if ($this->settings->isEnabled()) {
			$this->settings->disable();
			$this->audit->log('KI-Kontovorschläge ausgeschaltet', 'settings');
		}
		// Auch beim wiederholten Ausschalten, falls das Aufräumen beim ersten Mal scheiterte.
		// Leerer Nutzer heißt beim TaskProcessing „alle Nutzer“, null dagegen „ohne Nutzer“.
		foreach ($this->tasks->getTasks('', self::TASK_TYPE, Application::APP_ID) as $task) {
			$this->discard($task);
		}
	}

	/**
	 * Stand für die Oberfläche. `unanswered` sind Umsätze, zu denen die KI kein
	 * Konto fand, `failed` solche, deren Aufgabe scheiterte.
	 *
	 * @return array{active: bool, suggestions: array<int, int>, pending: list<int>, unanswered: list<int>, failed: list<int>}
	 */
	public function overview(string $book, string $uid): array {
		$result = ['active' => false, 'suggestions' => [], 'pending' => [], 'unanswered' => [], 'failed' => []];
		if (!$this->settings->isEnabled()) {
			return $result;
		}
		$result['active'] = $this->isAvailable();

		$tasks = $this->ownTasks($uid);
		$ids = [];
		foreach ($tasks as $task) {
			array_push($ids, ...self::transactionIds($task));
		}
		$open = $this->openTransactions($book, $ids);
		$accounts = null;

		// Von der neuesten zur ältesten: je Umsatz zählt nur die letzte Aufgabe.
		usort($tasks, static fn (Task $a, Task $b): int => (int)$b->getId() <=> (int)$a->getId());
		$seen = [];
		foreach ($tasks as $task) {
			$taskIds = self::transactionIds($task);
			$current = array_values(array_filter($taskIds, static fn (int $id): bool => isset($open[$id]) && !isset($seen[$id])));
			if ($current === [] || $this->isOutdated($task)) {
				$this->discard($task);
				continue;
			}
			foreach ($current as $id) {
				$seen[$id] = true;
			}
			if (self::isWaiting($task)) {
				array_push($result['pending'], ...$current);
				continue;
			}
			$found = null;
			if ($task->getStatus() === Task::STATUS_SUCCESSFUL) {
				$accounts ??= $this->selectableAccounts($book);
				$answer = $task->getOutput()['output'] ?? null;
				$found = AccountPrompt::parse(is_string($answer) ? $answer : '', $taskIds, $accounts);
			}
			foreach ($current as $id) {
				if ($found === null) {
					$result['failed'][] = $id;
				} elseif (isset($found[$id])) {
					$result['suggestions'][$id] = $found[$id];
				} else {
					$result['unanswered'][] = $id;
				}
			}
		}
		return $result;
	}

	/** Löscht alte Anfragen aller Nutzer und solche ohne offenen Umsatz. */
	public function cleanUp(string $book): void {
		$tasks = array_filter($this->tasks->getTasks('', self::TASK_TYPE, Application::APP_ID), self::isOwn(...));
		$ids = [];
		foreach ($tasks as $task) {
			array_push($ids, ...self::transactionIds($task));
		}
		$open = $this->openTransactions($book, $ids);
		foreach ($tasks as $task) {
			if ($this->isOutdated($task) || array_intersect_key(array_flip(self::transactionIds($task)), $open) === []) {
				$this->discard($task);
			}
		}
	}

	/**
	 * Fragt die KI nach Konten. Übersprungen wird, was nicht mehr offen ist oder
	 * schon auf eine Antwort wartet.
	 *
	 * @param list<int> $transactionIds
	 * @return int Zahl der Umsätze, die an die KI gingen
	 * @throws AiUnavailableException ausgeschaltet oder kein Anbieter
	 * @throws TaskException
	 */
	public function request(string $book, string $uid, array $transactionIds): int {
		if (!$this->settings->isEnabled() || !$this->isAvailable()) {
			throw new AiUnavailableException();
		}
		$waiting = [];
		foreach ($this->ownTasks($uid) as $task) {
			if (self::isWaiting($task)) {
				$waiting += array_flip(self::transactionIds($task));
			}
		}
		$ids = array_slice(array_values(array_unique($transactionIds)), 0, self::MAX_PER_REQUEST);
		$open = array_values(array_diff_key($this->openTransactions($book, $ids), $waiting));
		$accounts = $this->selectableAccounts($book);
		if ($open === [] || $accounts === []) {
			return 0;
		}
		$sent = 0;
		foreach (array_chunk($open, self::BATCH) as $batch) {
			$customId = self::CUSTOM_ID_PREFIX . implode(',', array_map(static fn ($tx): int => (int)$tx->getId(), $batch));
			$this->tasks->scheduleTask(new Task(
				self::TASK_TYPE,
				['input' => AccountPrompt::build($batch, $accounts)],
				Application::APP_ID,
				$uid,
				$customId,
			));
			$sent += count($batch);
		}
		return $sent;
	}

	/** @return list<Task> */
	private function ownTasks(string $uid): array {
		return array_values(array_filter(
			$this->tasks->getUserTasksByApp($uid, Application::APP_ID),
			self::isOwn(...),
		));
	}

	private static function isOwn(Task $task): bool {
		return str_starts_with((string)$task->getCustomId(), self::CUSTOM_ID_PREFIX);
	}

	private function isOutdated(Task $task): bool {
		return $task->getLastUpdated() < $this->time->getTime() - self::KEEP_SECONDS;
	}

	/** @return list<int> */
	private static function transactionIds(Task $task): array {
		return array_map('intval', explode(',', substr((string)$task->getCustomId(), strlen(self::CUSTOM_ID_PREFIX))));
	}

	private static function isWaiting(Task $task): bool {
		return in_array($task->getStatus(), [Task::STATUS_SCHEDULED, Task::STATUS_RUNNING], true);
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, \OCA\Vereinsbuchhaltung\Db\BankTransaction>
	 */
	private function openTransactions(string $book, array $ids): array {
		if ($ids === []) {
			return [];
		}
		return array_filter(
			$this->transactions->findByIds($book, $ids),
			static fn ($tx): bool => $tx->getStatus() === 'unassigned',
		);
	}

	/**
	 * Aktive Konten außer Geldkonten, nach Nummer. Doppelte Nummern aus Altdaten
	 * sind nicht eindeutig zuzuordnen und fehlen.
	 *
	 * @return array<array-key, Account>
	 */
	private function selectableAccounts(string $book): array {
		$accounts = [];
		$duplicates = [];
		foreach ($this->accounts->findAll($book) as $account) {
			$number = trim((string)$account->getNumber());
			if (!$account->getActive() || $account->getIsBank() || $number === '') {
				continue;
			}
			if (isset($accounts[$number])) {
				$duplicates[$number] = true;
			}
			$accounts[$number] = $account;
		}
		return array_diff_key($accounts, $duplicates);
	}

	/** Aufräumen darf die Anfrage nicht scheitern lassen. */
	private function discard(Task $task): void {
		try {
			if (self::isWaiting($task)) {
				$this->tasks->cancelTask((int)$task->getId());
			}
			$this->tasks->deleteTask($task);
		} catch (NotFoundException) {
			// schon weg
		} catch (TaskException $e) {
			$this->logger->warning('KI-Aufgabe {id} ließ sich nicht löschen', [
				'app' => Application::APP_ID,
				'id' => $task->getId(),
				'exception' => $e,
			]);
		}
	}
}
