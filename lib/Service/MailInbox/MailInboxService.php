<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\RevisionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\EntityTooLargeException;
use OCP\Files\File;
use OCP\Files\InvalidContentException;
use OCP\IL10N;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Rechnungseingang per E-Mail (#402): holt neue Nachrichten aus einem
 * IMAP-Postfach und legt ihre Belege in den Wächter-Ordner. Von dort übernimmt
 * der Eingangskorb wie bei jeder anderen Datei: erkennen, vorschlagen, von
 * einem Menschen buchen lassen.
 *
 * Welche Nachrichten schon geholt sind, merkt sich die App über deren UID. Das
 * Postfach bleibt unverändert, und wer dort mitliest, stört den Abruf nicht.
 *
 * @phpstan-import-type Account from MailInboxSettings
 * @phpstan-import-type State from MailInboxSettings
 * @phpstan-type Result array{files: list<string>, senders: list<string>, unusable: list<string>, blocked: list<string>, rejected: int, skipped: int, bytes: int, more: bool, limited: bool}
 */
class MailInboxService {

	/** Akteur im Änderungsprotokoll. */
	public const ACTOR = 'automatisch (E-Mail-Eingang)';
	/** Unterordner im Wächter-Ordner, darin je Jahr ein Ordner. */
	public const FOLDER = 'E-Mail-Eingang';

	/** Ein Beleg von 20 MB ist als Base64 rund 28 MB groß. */
	public const MAX_MESSAGE_BYTES = 35 * 1024 * 1024;
	public const MAX_MESSAGES = 50;
	public const MAX_SECONDS = 120;
	/**
	 * So viel holt die App an einem Tag ab, danach wartet der Rest im Postfach.
	 * Schreiben kann dorthin jeder: ohne Grenze füllte er den Speicher und den
	 * Eingangskorb, der nur eine begrenzte Zahl von Dateien zeigt
	 * ({@see \OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService::MAX_FILES}).
	 * Die letzte Nachricht wird noch ganz abgeholt.
	 */
	public const MAX_FILES_PER_DAY = 200;
	public const MAX_BYTES_PER_DAY = 500 * 1024 * 1024;
	/** So oft darf der Abruf an derselben Nachricht abbrechen, danach wird sie übersprungen. */
	public const MAX_TRIES = 3;
	/** Erst dann melden: ein Mailserver ist auch einmal eine Stunde nicht da. */
	public const NOTIFY_FAILURE_AFTER = 6 * 3600;

	private const LOCK = Application::APP_ID . '/mail-inbox';

	public function __construct(
		private MailInboxSettings $settings,
		private ImapConnector $connector,
		private AttachmentStorageService $storage,
		private MailInboxNotifier $notifier,
		private AuditService $audit,
		private RevisionService $revision,
		private ILockingProvider $locks,
		private ITimeFactory $time,
		private ClubClock $clock,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return $this->settings->account()['enabled'];
	}

	/**
	 * Speichert den Zugang. Eingeschaltet wird nur, was sich gerade anmelden
	 * konnte – ein Tippfehler fällt so sofort auf und nicht erst, wenn eine
	 * Rechnung fehlt.
	 *
	 * @param array<string, mixed> $input
	 * @param string $password leer heißt „unverändert“
	 * @throws \InvalidArgumentException|MailInboxException
	 */
	public function configure(array $input, #[\SensitiveParameter] string $password): void {
		$account = $this->settings->normalize($input);
		$this->locked(function () use ($account, $password): void {
			$state = $this->settings->freshState();
			$old = $this->settings->account();
			$sameLogin = MailInboxSettings::sameLogin($old, $account);
			$newPassword = $password !== '' ? $password : null;
			if ($newPassword === null && !$sameLogin) {
				// Das alte Passwort gehört zum alten Zugang und geht nie an einen anderen Server.
				if ($account['enabled']) {
					throw new \InvalidArgumentException($this->l10n->t('Bitte das Passwort eingeben. Es wird beim Ändern des Zugangs immer neu verlangt.'));
				}
				$newPassword = '';
			}
			if ($account['enabled']) {
				if ($newPassword === null && !$this->settings->hasPassword()) {
					throw new \InvalidArgumentException($this->l10n->t('Bitte das Passwort des Postfachs eingeben.'));
				}
				$this->requireFolder();
				$client = $this->connector->open($account, $newPassword ?? $this->settings->password());
				try {
					$mailbox = $client->examine($account['mailbox']);
					// Ein anderer Port oder eine andere Verschlüsselung ist noch
					// dasselbe Postfach: was seit dem letzten Abruf kam, folgt nach.
					$sameMailbox = $old['host'] === $account['host'] && $old['user'] === $account['user'] && $old['mailbox'] === $account['mailbox'];
					if (!$sameMailbox) {
						// Neues Postfach: nur, was ab jetzt eintrifft. Alles Vorhandene
						// zu holen, füllte den Eingangskorb mit längst gebuchten Belegen.
						$state = $this->startAtEnd($state, $client, $mailbox);
					} elseif ($mailbox['uidValidity'] !== $state['uidValidity']) {
						$state = $this->renumbered($state, $client, $mailbox);
					}
				} finally {
					$client->close();
				}
				$state['error'] = '';
				$state['failingSince'] = 0;
				$state['failureNotified'] = false;
				$this->settings->saveState($state);
			}
			$this->settings->save($account, $newPassword);
			$this->audit->log('E-Mail-Eingang eingestellt', 'settings', null, [
				'aktiv' => $account['enabled'] ? 'ja' : 'nein',
				'server' => $account['host'],
				'postfach' => $account['user'],
				'ordner' => $account['mailbox'],
			]);
		});
	}

	/**
	 * Holt neue Nachrichten. Fehler stehen danach im Stand und werden geworfen.
	 *
	 * @return Result
	 * @throws MailInboxException
	 */
	public function fetch(): array {
		return $this->locked(function (): array {
			$state = $this->settings->freshState();
			$account = $this->settings->account();
			$result = ['files' => [], 'senders' => [], 'unusable' => [], 'blocked' => [], 'rejected' => 0, 'skipped' => 0, 'bytes' => 0, 'more' => false, 'limited' => false];
			if (!$account['enabled']) {
				return $result;
			}
			$failure = null;
			try {
				$this->requireFolder();
				$client = $this->connector->open($account, $this->settings->password());
				try {
					$this->fetchFrom($client, $account, $state, $result);
				} finally {
					$client->close();
				}
			} catch (MailInboxException $e) {
				$failure = $e;
			}
			$this->finish($state, $result, $failure);
			if ($failure !== null) {
				throw $failure;
			}
			return $result;
		});
	}

	/**
	 * @param Account $account
	 * @param State $state
	 * @param Result $result
	 * @param-out State $state
	 * @param-out Result $result
	 * @throws MailInboxException
	 */
	private function fetchFrom(ImapClient $client, array $account, array &$state, array &$result): void {
		$mailbox = $client->examine($account['mailbox']);
		if ($mailbox['uidValidity'] !== $state['uidValidity']) {
			$state = $this->renumbered($state, $client, $mailbox);
			$this->settings->saveState($state);
			return;
		}
		$deadline = $this->time->getTime() + self::MAX_SECONDS;
		$uids = $client->uidsAfter($state['lastUid']);
		$today = $this->clock->now()->format('Y-m-d');
		if ($state['day'] !== $today) {
			$state['day'] = $today;
			$state['dayFiles'] = 0;
			$state['dayBytes'] = 0;
		}
		foreach ($uids as $n => $uid) {
			if ($state['dayFiles'] >= self::MAX_FILES_PER_DAY || $state['dayBytes'] >= self::MAX_BYTES_PER_DAY) {
				$result['limited'] = true;
				return;
			}
			if ($n >= self::MAX_MESSAGES || $this->time->getTime() >= $deadline) {
				$result['more'] = true;
				return;
			}
			if ($state['tryUid'] !== $uid) {
				$state['tryUid'] = $uid;
				$state['tries'] = 0;
			}
			$filesBefore = count($result['files']);
			$bytesBefore = $result['bytes'];
			// Vor dem Lesen gemerkt: bricht der Prozess an dieser Nachricht ab
			// (Speicher, Zeitlimit), hält sie die folgenden nicht für immer auf.
			if (++$state['tries'] > self::MAX_TRIES) {
				$this->skip($uid, 'wiederholt abgebrochen', $result);
			} else {
				// Ein Absturz zählt doppelt: Nextcloud startet den Hintergrundjob
				// danach erst nach Stunden wieder. Nach einem gewöhnlichen
				// Fehler speichert finish() die einfache Zählung.
				$this->settings->saveState(['tries' => $state['tries'] + 1] + $state);
				$this->handle($client, $uid, $account['senders'], $result);
			}
			$state['dayFiles'] += count($result['files']) - $filesBefore;
			$state['dayBytes'] += $result['bytes'] - $bytesBefore;
			$state['lastUid'] = $uid;
			$state['tryUid'] = 0;
			$state['tries'] = 0;
			$this->settings->saveState($state);
		}
	}

	/**
	 * @param list<string> $allowed
	 * @param Result $result
	 * @param-out Result $result
	 * @throws MailInboxException
	 */
	private function handle(ImapClient $client, int $uid, array $allowed, array &$result): void {
		$size = $client->size($uid);
		if ($size === null) {
			return;
		}
		if ($size > self::MAX_MESSAGE_BYTES) {
			$this->skip($uid, 'zu groß', $result);
			return;
		}
		$raw = $client->message($uid);
		if ($raw === null) {
			return;
		}
		$message = MimeParser::parse($raw);
		unset($raw);
		if (!self::isAllowed($message->sender, $allowed)) {
			$result['rejected']++;
			return;
		}
		if ($message->incomplete) {
			$this->skip($uid, 'nicht vollständig lesbar', $result);
		}
		if ($message->receipts === [] && $message->unusable === []) {
			return;
		}
		$stored = $this->store($message, $result);
		array_push($result['files'], ...$stored);
		array_push($result['unusable'], ...$message->unusable);
		if ($message->sender !== '' && !in_array($message->sender, $result['senders'], true)) {
			$result['senders'][] = $message->sender;
		}
	}

	/** @param list<string> $allowed */
	public static function isAllowed(string $sender, array $allowed): bool {
		if ($allowed === []) {
			return true;
		}
		return $sender !== '' && (in_array($sender, $allowed, true) || in_array(strstr($sender, '@'), $allowed, true));
	}

	/**
	 * Legt alle Belege einer Nachricht ab – ganz oder gar nicht, damit der
	 * nächste Versuch die schon abgelegten nicht verdoppelt.
	 *
	 * @param Result $result
	 * @param-out Result $result
	 * @return list<string> Dateinamen
	 * @throws MailInboxException
	 */
	private function store(MailMessage $message, array &$result): array {
		$year = (int)$this->clock->now()->format('Y');
		$files = [];
		$blocked = [];
		$bytes = 0;
		foreach ($message->receipts as $receipt) {
			try {
				$files[] = $this->put(self::FOLDER . '/' . $year, $receipt['name'], $receipt['content']);
				$bytes += strlen($receipt['content']);
			} catch (InvalidContentException|EntityTooLargeException $e) {
				// So lehnt der Virenscanner der Nextcloud (files_antivirus) eine
				// Datei ab. Ein neuer Versuch änderte daran nichts.
				$this->logger->warning('E-Mail-Eingang: Anhang abgelehnt: {error}', ['app' => Application::APP_ID, 'error' => $e->getMessage()]);
				$blocked[] = $receipt['name'];
			} catch (\Throwable $e) {
				foreach ($files as $file) {
					try {
						$file->delete();
					} catch (\Throwable $deleteError) {
						$this->logger->warning('E-Mail-Eingang: Datei blieb nach einem Abbruch liegen', ['app' => Application::APP_ID, 'exception' => $deleteError]);
					}
				}
				throw new MailInboxException(MailInboxException::STORAGE, 'Anhang nicht gespeichert: ' . $e->getMessage(), $e);
			}
		}
		$result['bytes'] += $bytes;
		array_push($result['blocked'], ...$blocked);
		return array_map(static fn ($file): string => $file->getName(), $files);
	}

	/**
	 * Den Namen bestimmt der Absender, und eine Instanz kann Namen verbieten.
	 * Deshalb ein zweiter Versuch mit einem harmlosen: sonst hielte eine
	 * einzige Datei alle folgenden Rechnungen auf.
	 *
	 * @throws InvalidContentException|EntityTooLargeException
	 */
	private function put(string $folder, string $name, #[\SensitiveParameter] string $content): File {
		try {
			return $this->storage->putInWatchFolder($folder, $name, $content);
		} catch (InvalidContentException|EntityTooLargeException $e) {
			throw $e;
		} catch (\Throwable) {
			return $this->storage->putInWatchFolder($folder, 'Beleg.' . pathinfo($name, PATHINFO_EXTENSION), $content);
		}
	}

	/**
	 * @param Result $result
	 * @param-out Result $result
	 */
	private function skip(int $uid, string $why, array &$result): void {
		$result['skipped']++;
		$this->logger->warning('E-Mail-Eingang: Nachricht {uid} übersprungen ({why})', ['app' => Application::APP_ID, 'uid' => $uid, 'why' => $why]);
	}

	/**
	 * @param State $state
	 * @param Result $result
	 */
	private function finish(array $state, array $result, ?MailInboxException $failure): void {
		$now = $this->time->getTime();
		$state['lastRun'] = $now;
		if ($failure === null) {
			$state['lastSuccess'] = $now;
			$state['error'] = '';
			$state['failingSince'] = 0;
			$state['failureNotified'] = false;
			$state['limited'] = $result['limited'];
			if ($result['limited'] && $state['limitNotifiedOn'] !== $state['day']) {
				$this->logger->warning('E-Mail-Eingang: Tagesgrenze erreicht, weiter am nächsten Tag', ['app' => Application::APP_ID]);
				$this->notifier->limited();
				$state['limitNotifiedOn'] = $state['day'];
			}
		} else {
			$state['error'] = $failure->reason;
			$state['failingSince'] = $state['failingSince'] > 0 ? $state['failingSince'] : $now;
			if ($failure->reason === MailInboxException::STORAGE) {
				// Voller Speicher ist kein Fehler der Nachricht: sie wartet, bis
				// wieder Platz ist. Bricht dagegen das Lesen derselben Nachricht
				// mehrmals ab, wird sie übersprungen und gemeldet.
				$state['tries'] = 0;
			}
			// Nur der Text: die Ausnahme selbst trüge Zugangsdaten und Rechnungen
			// als Aufrufargumente ins Log.
			$this->logger->warning('E-Mail-Eingang: Abruf fehlgeschlagen ({reason}): {error}', ['app' => Application::APP_ID, 'reason' => $failure->reason, 'error' => $failure->getMessage()]);
			if (!$state['failureNotified'] && $now - $state['failingSince'] >= self::NOTIFY_FAILURE_AFTER) {
				$this->notifier->failing($state['failingSince']);
				$state['failureNotified'] = true;
			}
		}
		if ($result['files'] !== []) {
			$state['received'] += count($result['files']);
			$state['lastReceived'] = $now;
		}
		$this->settings->saveState($state);

		if ($result['files'] === [] && $result['unusable'] === [] && $result['blocked'] === [] && $result['skipped'] === 0) {
			return;
		}
		$details = ['dateien' => count($result['files']), 'namen' => implode(', ', array_slice($result['files'], 0, 20))];
		foreach (['nicht verwertbar' => count($result['unusable']), 'abgelehnt' => count($result['blocked']), 'übersprungen' => $result['skipped']] as $label => $count) {
			if ($count > 0) {
				$details[$label] = $count;
			}
		}
		$this->audit->log('E-Mail-Eingang', 'import', null, $details, self::ACTOR);
		$this->notifier->received($result);
		if ($result['files'] !== []) {
			// Offene Browser fragen den Änderungsstand ab; im Hintergrundlauf
			// setzt ihn keine Middleware hoch (siehe WatchFolderService).
			$this->revision->bump();
		}
	}

	/**
	 * @param State $state
	 * @param array{uidValidity: int, uidNext: int|null} $mailbox
	 * @return State
	 * @throws MailInboxException
	 */
	private function startAtEnd(array $state, ImapClient $client, array $mailbox): array {
		$state['uidValidity'] = $mailbox['uidValidity'];
		if ($mailbox['uidNext'] !== null) {
			$state['lastUid'] = $mailbox['uidNext'] - 1;
		} else {
			$uids = $client->uidsAfter(0);
			$state['lastUid'] = $uids === [] ? 0 : max($uids);
		}
		$state['tryUid'] = 0;
		$state['tries'] = 0;
		return $state;
	}

	/**
	 * Der Server hat die Nummern neu vergeben, etwa nach einem Umzug. Welche
	 * Nachrichten neu sind, lässt sich dann nicht mehr feststellen: weiter
	 * ab jetzt, und die Lücke bekommen die Zuständigen gemeldet.
	 *
	 * @param State $state
	 * @param array{uidValidity: int, uidNext: int|null} $mailbox
	 * @return State
	 * @throws MailInboxException
	 */
	private function renumbered(array $state, ImapClient $client, array $mailbox): array {
		$this->logger->warning('E-Mail-Eingang: Das Postfach wurde neu nummeriert, abgerufen wird ab der nächsten Nachricht', ['app' => Application::APP_ID]);
		$new = $this->startAtEnd($state, $client, $mailbox);
		$this->notifier->gap($state['lastSuccess'] > 0 ? $state['lastSuccess'] : $this->time->getTime());
		return $new;
	}

	/** @throws MailInboxException */
	private function requireFolder(): void {
		if ($this->storage->watchFolder() === null) {
			throw new MailInboxException(MailInboxException::FOLDER, 'Kein Wächter-Ordner für Belege');
		}
	}

	/**
	 * Nur ein Abruf gleichzeitig: Hintergrundlauf und „Jetzt abrufen“ legten
	 * dieselbe Rechnung sonst doppelt ab.
	 *
	 * @template T
	 * @param \Closure(): T $work
	 * @return T
	 * @throws MailInboxException
	 */
	private function locked(\Closure $work): mixed {
		try {
			$this->locks->acquireLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException $e) {
			throw new MailInboxException(MailInboxException::BUSY, 'Abruf läuft bereits', $e);
		}
		try {
			return $work();
		} finally {
			$this->locks->releaseLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}
}
