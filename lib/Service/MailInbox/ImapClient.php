<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

/**
 * Kleiner IMAP-Client (RFC 3501) für den Abruf des Rechnungspostfachs (#402).
 *
 * Warum eigener Code: Die PHP-Erweiterung `imap` gehört seit PHP 8.4 nicht
 * mehr zum Lieferumfang, und die gängigen Bibliotheken ziehen halbe
 * Frameworks nach, die sich mit den Paketen der Nextcloud beißen (siehe
 * composer.json zu `replace`). Gebraucht werden nur sechs Befehle.
 *
 * Nur lesend: Der Ordner wird mit EXAMINE geöffnet und Nachrichten mit
 * BODY.PEEK geholt, das Postfach bleibt samt „ungelesen“ unverändert.
 * Nur verschlüsselt: TLS von Anfang an oder STARTTLS, das Zertifikat wird
 * immer geprüft.
 */
class ImapClient {

	public const SECURITY_TLS = 'tls';
	public const SECURITY_STARTTLS = 'starttls';

	private const CONNECT_TIMEOUT = 15;
	private const READ_TIMEOUT = 30;
	/** Längste Antwortzeile ohne Literale. */
	private const MAX_LINE = 1024 * 1024;
	/** So viele Antwortzeilen darf ein Befehl höchstens liefern. */
	private const MAX_RESPONSES = 20000;
	/** So viel darf eine Antwort neben der größten erlaubten Nachricht enthalten. */
	private const MAX_OVERHEAD = 4 * self::MAX_LINE;

	/** @var resource|null */
	private $stream = null;
	private int $tag = 0;
	/** Bytes der Antwort auf den laufenden Befehl. */
	private int $received = 0;

	/** @param int $maxLiteral größtes Literal (Nachricht) in Bytes, das angenommen wird */
	public function __construct(
		private int $maxLiteral,
	) {
	}

	/**
	 * @param list<string> $addresses geprüfte IP-Adressen von $host, der Reihe nach versucht
	 * @throws MailInboxException
	 */
	public function connect(string $host, array $addresses, int $port, string $security, ?string $caFile = null): void {
		$ssl = [
			'verify_peer' => true,
			'verify_peer_name' => true,
			'allow_self_signed' => false,
			'peer_name' => $host,
			'SNI_enabled' => true,
			'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
		];
		if ($caFile !== null && is_file($caFile)) {
			$ssl['cafile'] = $caFile;
		}
		$errno = 0;
		$error = '';
		$stream = false;
		foreach ($addresses as $address) {
			// @: die Warnung landete sonst zusätzlich zur Ausnahme im Log.
			$stream = @stream_socket_client(
				($security === self::SECURITY_TLS ? 'ssl' : 'tcp') . '://' . (str_contains($address, ':') ? '[' . $address . ']' : $address) . ':' . $port,
				$errno,
				$error,
				self::CONNECT_TIMEOUT,
				STREAM_CLIENT_CONNECT,
				stream_context_create(['ssl' => $ssl]),
			);
			if ($stream !== false) {
				break;
			}
		}
		if ($stream === false) {
			throw new MailInboxException(MailInboxException::CONNECT, 'IMAP-Verbindung fehlgeschlagen: ' . ($error !== '' ? $error : 'TLS'));
		}
		stream_set_timeout($stream, self::READ_TIMEOUT);
		$this->stream = $stream;

		if (!str_starts_with(strtoupper($this->readLine()), '* OK')) {
			throw new MailInboxException(MailInboxException::CONNECT, 'Keine IMAP-Begrüßung');
		}
		if ($security === self::SECURITY_STARTTLS) {
			$this->command('STARTTLS', MailInboxException::CONNECT);
			// Was der Server vor dem Handschlag schon nachgeschoben hat, käme
			// unverschlüsselt und gälte danach als verschlüsselte Antwort.
			if (stream_get_meta_data($stream)['unread_bytes'] > 0) {
				throw new MailInboxException(MailInboxException::CONNECT, 'Unverschlüsselte Daten nach STARTTLS');
			}
			if (@stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
				throw new MailInboxException(MailInboxException::CONNECT, 'STARTTLS-Handschlag fehlgeschlagen');
			}
		}
	}

	/** @throws MailInboxException */
	public function login(string $user, #[\SensitiveParameter] string $password): void {
		$capabilities = '';
		foreach ($this->command('CAPABILITY') as $response) {
			$capabilities .= ' ' . strtoupper($response['text']);
		}
		if (preg_match('/\sAUTH=PLAIN(\s|$)/', $capabilities) === 1) {
			// Bevorzugt: überträgt auch Umlaute im Passwort eindeutig als UTF-8.
			$this->command('AUTHENTICATE PLAIN', MailInboxException::LOGIN, base64_encode("\0" . $user . "\0" . $password));
			return;
		}
		$this->command('LOGIN ' . self::quote($user) . ' ' . self::quote($password), MailInboxException::LOGIN);
	}

	/**
	 * Öffnet einen Ordner zum Lesen.
	 *
	 * @return array{uidValidity: int, uidNext: int|null}
	 * @throws MailInboxException
	 */
	public function examine(string $mailbox): array {
		$encoded = mb_convert_encoding($mailbox, 'UTF7-IMAP', 'UTF-8');
		$uidValidity = 0;
		$uidNext = null;
		foreach ($this->command('EXAMINE ' . self::quote($encoded), MailInboxException::MAILBOX) as $response) {
			if (preg_match('/\[UIDVALIDITY (\d+)\]/i', $response['text'], $m) === 1) {
				$uidValidity = (int)$m[1];
			}
			if (preg_match('/\[UIDNEXT (\d+)\]/i', $response['text'], $m) === 1) {
				$uidNext = (int)$m[1];
			}
		}
		return ['uidValidity' => $uidValidity, 'uidNext' => $uidNext];
	}

	/**
	 * UIDs aller Nachrichten nach $lastUid, aufsteigend.
	 *
	 * @return list<int>
	 * @throws MailInboxException
	 */
	public function uidsAfter(int $lastUid): array {
		$uids = [];
		foreach ($this->command('UID SEARCH UID ' . ($lastUid + 1) . ':*') as $response) {
			// Kein regulärer Ausdruck über die ganze Zeile: bei Tausenden Nummern gibt PCRE auf.
			if (stripos($response['text'], '* SEARCH') === 0) {
				foreach (explode(' ', substr($response['text'], 8)) as $uid) {
					// „n:*“ trifft nach RFC 3501 immer auch die letzte Nachricht,
					// selbst wenn deren UID kleiner als n ist.
					if ((int)$uid > $lastUid) {
						$uids[(int)$uid] = true;
					}
				}
			}
		}
		$uids = array_keys($uids);
		sort($uids);
		return $uids;
	}

	/**
	 * Größe einer Nachricht in Bytes; null, wenn es sie nicht mehr gibt.
	 *
	 * @throws MailInboxException
	 */
	public function size(int $uid): ?int {
		foreach ($this->command('UID FETCH ' . $uid . ' (UID RFC822.SIZE)') as $response) {
			if (self::isFetchOf($response['text'], $uid) && preg_match('/RFC822\.SIZE (\d+)/i', $response['text'], $m) === 1) {
				return (int)$m[1];
			}
		}
		return null;
	}

	/**
	 * Die vollständige Nachricht; null, wenn es sie nicht mehr gibt.
	 *
	 * @throws MailInboxException
	 */
	public function message(int $uid): ?string {
		foreach ($this->command('UID FETCH ' . $uid . ' (UID BODY.PEEK[])') as $response) {
			if (self::isFetchOf($response['text'], $uid) && $response['literals'] !== []) {
				return $response['literals'][0];
			}
		}
		return null;
	}

	public function close(): void {
		if ($this->stream === null) {
			return;
		}
		try {
			$this->command('LOGOUT');
		} catch (MailInboxException) {
			// Die Verbindung endet ohnehin.
		}
		if (is_resource($this->stream)) {
			fclose($this->stream);
		}
		$this->stream = null;
	}

	private static function isFetchOf(string $text, int $uid): bool {
		return preg_match('/^\* \d+ FETCH \(.*\bUID ' . $uid . '\b/is', $text) === 1;
	}

	/**
	 * Zeichenkette in Anführungszeichen. Zeilenumbrüche und NUL könnten einen
	 * zweiten Befehl einschleusen und sind deshalb verboten.
	 *
	 * @throws MailInboxException
	 */
	public static function quote(#[\SensitiveParameter] string $value): string {
		if (preg_match('/[\r\n\0]/', $value) === 1) {
			throw new MailInboxException(MailInboxException::PROTOCOL, 'Unzulässiges Zeichen im IMAP-Befehl');
		}
		return '"' . addcslashes($value, '"\\') . '"';
	}

	/**
	 * Schickt einen Befehl und liest bis zu seiner Abschlusszeile.
	 *
	 * @param string $failure Grund der Ausnahme, wenn der Server ablehnt
	 * @param string|null $continuation Antwort auf die Aufforderung „+“
	 * @return list<array{text: string, literals: list<string>}>
	 * @throws MailInboxException
	 */
	private function command(#[\SensitiveParameter] string $command, string $failure = MailInboxException::PROTOCOL, #[\SensitiveParameter] ?string $continuation = null): array {
		$tag = 'V' . (++$this->tag);
		$this->received = 0;
		$this->write($tag . ' ' . $command . "\r\n");
		$responses = [];
		while (true) {
			$response = $this->readResponse();
			$text = $response['text'];
			if (str_starts_with($text, '+')) {
				if ($continuation === null) {
					throw new MailInboxException(MailInboxException::PROTOCOL, 'Unerwartete Rückfrage des IMAP-Servers');
				}
				$this->write($continuation . "\r\n");
				$continuation = null;
				continue;
			}
			if (str_starts_with($text, $tag . ' ')) {
				if (preg_match('/^' . $tag . ' OK\b/i', $text) !== 1) {
					// Ohne den Befehl: er kann das Passwort enthalten.
					throw new MailInboxException($failure, 'IMAP-Server lehnt ab: ' . mb_strcut($text, strlen($tag) + 1, 200));
				}
				return $responses;
			}
			$responses[] = $response;
			if (count($responses) > self::MAX_RESPONSES) {
				throw new MailInboxException(MailInboxException::PROTOCOL, 'Zu viele Antwortzeilen des IMAP-Servers');
			}
		}
	}

	/**
	 * Eine Antwort samt Literalen („{123}“ und danach 123 Bytes).
	 *
	 * @return array{text: string, literals: list<string>}
	 * @throws MailInboxException
	 */
	private function readResponse(): array {
		$text = '';
		$literals = [];
		while (true) {
			$line = $this->readLine();
			$text .= $line;
			if (preg_match('/\{(\d+)\}$/', $line, $m) !== 1) {
				return ['text' => $text, 'literals' => $literals];
			}
			$literals[] = $this->readBytes((int)$m[1]);
		}
	}

	/**
	 * Begrenzt die Antwort als Ganzes, nicht nur jede Zeile und jedes Literal.
	 *
	 * @throws MailInboxException
	 */
	private function count(int $bytes): void {
		$this->received += $bytes;
		if ($this->received > $this->maxLiteral + self::MAX_OVERHEAD) {
			throw new MailInboxException(MailInboxException::PROTOCOL, 'Antwort des IMAP-Servers zu groß');
		}
	}

	/** @throws MailInboxException */
	private function readLine(): string {
		$line = $this->stream === null ? false : fgets($this->stream, self::MAX_LINE);
		if ($line === false || !str_ends_with($line, "\n")) {
			throw new MailInboxException(MailInboxException::PROTOCOL, 'Verbindung zum IMAP-Server abgebrochen');
		}
		$this->count(strlen($line));
		return rtrim($line, "\r\n");
	}

	/** @throws MailInboxException */
	private function readBytes(int $length): string {
		if ($length > $this->maxLiteral) {
			throw new MailInboxException(MailInboxException::PROTOCOL, 'Antwort des IMAP-Servers zu groß');
		}
		$this->count($length);
		$data = '';
		while (($missing = $length - strlen($data)) > 0) {
			$chunk = $this->stream === null ? false : fread($this->stream, min($missing, 65536));
			if ($chunk === false || $chunk === '') {
				throw new MailInboxException(MailInboxException::PROTOCOL, 'Verbindung zum IMAP-Server abgebrochen');
			}
			$data .= $chunk;
		}
		return $data;
	}

	/** @throws MailInboxException */
	private function write(#[\SensitiveParameter] string $data): void {
		while ($data !== '') {
			$written = $this->stream === null ? false : @fwrite($this->stream, $data);
			if ($written === false || $written === 0) {
				throw new MailInboxException(MailInboxException::PROTOCOL, 'Verbindung zum IMAP-Server abgebrochen');
			}
			$data = substr($data, $written);
		}
	}
}
