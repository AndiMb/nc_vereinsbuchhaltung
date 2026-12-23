<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Security\ICrypto;

/**
 * Zugang und Stand des Rechnungspostfachs (#402).
 *
 * Alle drei Werte hängen an dieser Instanz und stehen nicht in der Sicherung
 * (BackupSchema::excludedConfigKeys()): das Passwort ließe sich mit einem
 * anderen `secret` ohnehin nicht lesen, und zwei Instanzen am selben Postfach
 * legten jede Rechnung doppelt ab.
 *
 * @phpstan-type Account array{enabled: bool, host: string, port: int, security: string, user: string, mailbox: string, senders: list<string>}
 * @phpstan-type State array{uidValidity: int, lastUid: int, tryUid: int, tries: int, lastRun: int, lastSuccess: int, error: string, failingSince: int, failureNotified: bool, received: int, lastReceived: int, day: string, dayFiles: int, dayBytes: int, limited: bool, limitNotifiedOn: string}
 */
class MailInboxSettings {

	public const KEY_ACCOUNT = 'mail_inbox_account';
	public const KEY_PASSWORD = 'mail_inbox_password';
	public const KEY_STATE = 'mail_inbox_state';

	private const ACCOUNT_DEFAULTS = [
		'enabled' => false,
		'host' => '',
		'port' => 993,
		'security' => ImapClient::SECURITY_TLS,
		'user' => '',
		'mailbox' => 'INBOX',
		'senders' => [],
	];

	private const STATE_DEFAULTS = [
		'uidValidity' => 0,
		'lastUid' => 0,
		'tryUid' => 0,
		'tries' => 0,
		'lastRun' => 0,
		'lastSuccess' => 0,
		'error' => '',
		'failingSince' => 0,
		'failureNotified' => false,
		'received' => 0,
		'lastReceived' => 0,
		'day' => '',
		'dayFiles' => 0,
		'dayBytes' => 0,
		'limited' => false,
		'limitNotifiedOn' => '',
	];

	public function __construct(
		private IAppConfig $config,
		private ICrypto $crypto,
		private IL10N $l10n,
	) {
	}

	/** @return Account */
	public function account(): array {
		/** @var Account $account */
		$account = array_merge(self::ACCOUNT_DEFAULTS, array_intersect_key(
			$this->config->getValueArray(Application::APP_ID, self::KEY_ACCOUNT, []),
			self::ACCOUNT_DEFAULTS,
		));
		return $account;
	}

	public function hasPassword(): bool {
		return $this->config->getValueString(Application::APP_ID, self::KEY_PASSWORD, '') !== '';
	}

	/** @throws MailInboxException */
	public function password(): string {
		try {
			return $this->crypto->decrypt($this->config->getValueString(Application::APP_ID, self::KEY_PASSWORD, ''));
		} catch (\Throwable $e) {
			throw new MailInboxException(MailInboxException::PASSWORD, 'Passwort des Rechnungspostfachs nicht lesbar', $e);
		}
	}

	/**
	 * Prüft und vereinheitlicht eine Eingabe.
	 *
	 * @param array<string, mixed> $input
	 * @return Account
	 * @throws \InvalidArgumentException mit übersetzter Meldung
	 */
	public function normalize(array $input): array {
		$account = [
			'enabled' => (bool)($input['enabled'] ?? false),
			'host' => strtolower(trim((string)($input['host'] ?? ''))),
			'port' => (int)($input['port'] ?? 993),
			'security' => (string)($input['security'] ?? ImapClient::SECURITY_TLS),
			'user' => trim((string)($input['user'] ?? '')),
			'mailbox' => trim((string)($input['mailbox'] ?? '')),
			'senders' => $this->senders($input['senders'] ?? []),
		];
		if ($account['mailbox'] === '') {
			$account['mailbox'] = 'INBOX';
		}
		if (!in_array($account['security'], [ImapClient::SECURITY_TLS, ImapClient::SECURITY_STARTTLS], true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannte Art der Verschlüsselung.'));
		}
		if ($account['port'] < 1 || $account['port'] > 65535) {
			throw new \InvalidArgumentException($this->l10n->t('Der Port muss zwischen 1 und 65535 liegen.'));
		}
		// Nur ein Name oder eine IP-Adresse, keine URL: „/“, „@“ und „:“ gäben dem Aufbau eine andere Bedeutung.
		$isHost = preg_match('/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/', $account['host']) === 1
			|| filter_var($account['host'], FILTER_VALIDATE_IP) !== false;
		if (($account['host'] !== '' || $account['enabled']) && !$isHost) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte den IMAP-Server als Namen angeben, etwa imap.beispiel.de.'));
		}
		if ($account['enabled'] && $account['user'] === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte den Benutzernamen des Postfachs angeben.'));
		}
		foreach (['user', 'mailbox'] as $field) {
			if (mb_strlen($account[$field]) > 255 || preg_match('/[[:cntrl:]]/u', $account[$field]) !== 0) {
				throw new \InvalidArgumentException($this->l10n->t('Benutzername oder Ordner enthält unzulässige Zeichen.'));
			}
		}
		return $account;
	}

	/**
	 * Erlaubte Absender: ganze Adressen oder Domains („@beispiel.de“).
	 *
	 * @return list<string>
	 */
	private function senders(mixed $value): array {
		$entries = is_array($value) ? $value : (preg_split('/[\s,;]+/', (string)$value) ?: []);
		$senders = [];
		foreach ($entries as $entry) {
			$entry = strtolower(trim((string)$entry));
			if ($entry === '') {
				continue;
			}
			if (!str_contains($entry, '@')) {
				$entry = '@' . $entry;
			}
			$address = str_starts_with($entry, '@') ? 'x' . $entry : $entry;
			if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
				throw new \InvalidArgumentException($this->l10n->t('„%s“ ist keine E-Mail-Adresse und keine Domain.', [mb_substr($entry, 0, 100)]));
			}
			$senders[$entry] = true;
		}
		if (count($senders) > 200) {
			throw new \InvalidArgumentException($this->l10n->t('Höchstens 200 erlaubte Absender.'));
		}
		return array_map('strval', array_keys($senders));
	}

	/**
	 * Zeigt der Zugang auf ein anderes Konto? Dann muss das Passwort neu
	 * eingegeben werden: sonst ließe sich ein gespeichertes Passwort an einen
	 * beliebigen Server schicken und dort mitlesen.
	 *
	 * @param Account $a
	 * @param Account $b
	 */
	public static function sameLogin(array $a, array $b): bool {
		foreach (['host', 'port', 'security', 'user'] as $field) {
			if ($a[$field] !== $b[$field]) {
				return false;
			}
		}
		return true;
	}

	/** @param Account $account */
	public function save(array $account, #[\SensitiveParameter] ?string $password): void {
		$this->config->setValueArray(Application::APP_ID, self::KEY_ACCOUNT, $account);
		if ($password !== null) {
			$this->config->setValueString(Application::APP_ID, self::KEY_PASSWORD, $password === '' ? '' : $this->crypto->encrypt($password), false, true);
		}
	}

	/**
	 * Frisch aus der Datenbank: ein anderer Prozess kann inzwischen abgerufen haben.
	 *
	 * @return State
	 */
	public function freshState(): array {
		$this->config->clearCache(true);
		return $this->state();
	}

	/** @return State */
	public function state(): array {
		/** @var State $state */
		$state = array_merge(self::STATE_DEFAULTS, array_intersect_key(
			$this->config->getValueArray(Application::APP_ID, self::KEY_STATE, []),
			self::STATE_DEFAULTS,
		));
		return $state;
	}

	/** @param State $state */
	public function saveState(array $state): void {
		$this->config->setValueArray(Application::APP_ID, self::KEY_STATE, $state);
	}

	/**
	 * Für die Einstellungsseite; das Passwort selbst verlässt den Server nie.
	 *
	 * @return array<string, mixed>
	 */
	public function view(): array {
		$state = $this->state();
		return $this->account() + [
			'hasPassword' => $this->hasPassword(),
			'lastRun' => $state['lastRun'] > 0 ? $state['lastRun'] : null,
			'lastReceived' => $state['lastReceived'] > 0 ? $state['lastReceived'] : null,
			'received' => $state['received'],
			'limited' => $state['limited'],
			'error' => $state['error'] !== '' ? $this->errorText($state['error']) : null,
		];
	}

	public function errorText(string $reason): string {
		return match ($reason) {
			MailInboxException::HOST => $this->l10n->t('Dieser IMAP-Server ist nicht erlaubt. Adressen im internen Netz muss die Nextcloud-Administration freigeben (allow_local_remote_servers).'),
			MailInboxException::CONNECT => $this->l10n->t('Keine verschlüsselte Verbindung zum IMAP-Server. Bitte Server, Port und Verschlüsselung prüfen; auch ein ungültiges Zertifikat führt zu dieser Meldung.'),
			MailInboxException::LOGIN => $this->l10n->t('Der IMAP-Server lehnt die Anmeldung ab. Bitte Benutzername und Passwort prüfen; manche Anbieter verlangen ein App-Passwort.'),
			MailInboxException::MAILBOX => $this->l10n->t('Der Ordner im Postfach wurde nicht gefunden.'),
			MailInboxException::FOLDER => $this->l10n->t('Der Rechnungseingang per E-Mail braucht einen Wächter-Ordner für Belege. Bitte zuerst oben einrichten.'),
			MailInboxException::STORAGE => $this->l10n->t('Ein Anhang konnte nicht im Wächter-Ordner gespeichert werden. Bitte Speicherplatz und Rechte prüfen; der Abruf versucht es weiter.'),
			MailInboxException::PASSWORD => $this->l10n->t('Das gespeicherte Passwort ist nicht lesbar. Bitte neu eingeben.'),
			MailInboxException::BUSY => $this->l10n->t('Es läuft gerade schon ein Abruf. Bitte kurz warten.'),
			default => $this->l10n->t('Der IMAP-Server hat unerwartet geantwortet oder die Verbindung abgebrochen.'),
		};
	}
}
