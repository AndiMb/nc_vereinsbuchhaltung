<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

/**
 * Holt die Belege aus einer E-Mail (#402).
 *
 * Die Nachricht stammt von beliebigen Absendern, deshalb zählen die Angaben
 * darin nichts: Ob ein Anhang ein PDF oder Bild ist, entscheidet sein Inhalt,
 * und Endung und Dateiname richten sich danach. Tiefe, Zahl der Teile,
 * Kopfzeilen und Anhänge sind begrenzt; was darüber hinausgeht, gilt als
 * unvollständig gelesen und wird gemeldet statt still übergangen.
 *
 * Gelesen wird mit Positionen in der einen Nachricht: Kopien je
 * Verschachtelung sprengten bei großen Mails den Speicher.
 */
final class MimeParser {

	public const MAX_DEPTH = 12;
	public const MAX_PARTS = 200;
	public const MAX_RECEIPTS = 25;
	/** Wie beim Hochladen eines Belegs (AttachmentController). */
	public const MAX_RECEIPT_BYTES = 20 * 1024 * 1024;
	/** Größere Bilder im Text sind Fotos, keine Logos. */
	public const MAX_LOGO_BYTES = 100 * 1024;

	/** Kleiner ist kein PDF mit einer Seite; so kurze Anhänge sind Müll. */
	public const MIN_PDF_BYTES = 200;

	private const MAX_HEADER_BYTES = 256 * 1024;
	private const MAX_HEADER_LINE = 16 * 1024;
	private const MAX_LOGOS = 50;
	private const MAX_HTML_BYTES = 2 * 1024 * 1024;
	/** In Bytes, nicht Zeichen: Dateisysteme erlauben 255 Bytes je Name. */
	private const MAX_NAME_BYTES = 150;
	/** Nur diese Kopfzeilen zählen. */
	private const HEADERS = ['from', 'content-type', 'content-transfer-encoding', 'content-disposition', 'content-id'];

	private const EXTENSIONS = [
		'pdf' => ['pdf'],
		'jpg' => ['jpg', 'jpeg'],
		'png' => ['png'],
		'gif' => ['gif'],
		'webp' => ['webp'],
	];

	private int $parts = 0;
	private bool $incomplete = false;
	/** @var list<array{name: string, content: string}> */
	private array $receipts = [];
	/** @var list<string> */
	private array $unusable = [];
	/** @var list<array{id: string, name: string, extension: string|null, content: string}> kleine Bilder, vielleicht Logos */
	private array $logos = [];
	/** HTML-Text der Nachricht, um die Logos zu erkennen. */
	private string $html = '';

	private function __construct() {
	}

	public static function parse(string $raw): MailMessage {
		$parser = new self();
		[$headers] = $parser->headers($raw, 0, strlen($raw));
		$parser->walk($raw, 0, strlen($raw), 0, false);
		$parser->sortLogos();
		return new MailMessage(self::sender($headers), $parser->receipts, $parser->unusable, $parser->incomplete);
	}

	/** @param bool $decoded $raw ist schon der entschlüsselte Inhalt eines Teils */
	private function walk(string $raw, int $start, int $end, int $depth, bool $decoded): void {
		if ($depth > self::MAX_DEPTH || ++$this->parts > self::MAX_PARTS) {
			$this->incomplete = true;
			return;
		}
		[$headers, $bodyStart] = $this->headers($raw, $start, $end);
		[$type, $typeParams] = $this->parameters($headers['content-type'][0] ?? 'text/plain');

		if (str_starts_with($type, 'multipart/')) {
			foreach (self::multipart($raw, $bodyStart, $end, $typeParams['boundary'] ?? '') as [$partStart, $partEnd]) {
				$this->walk($raw, $partStart, $partEnd, $depth + 1, $decoded);
				if ($this->parts > self::MAX_PARTS) {
					return;
				}
			}
			return;
		}
		$encoding = strtolower(trim($headers['content-transfer-encoding'][0] ?? ''));
		if ($type === 'message/rfc822') {
			// „Als Anhang weiterleiten“: die Rechnung hängt an der inneren Mail.
			if (!in_array($encoding, ['base64', 'quoted-printable'], true)) {
				$this->walk($raw, $bodyStart, $end, $depth + 1, $decoded);
			} elseif ($decoded) {
				// RFC 2046 verbietet die Kodierung hier ganz; einmal wird sie geduldet.
				$this->incomplete = true;
			} else {
				$inner = self::decodeBody(substr($raw, $bodyStart, $end - $bodyStart), $encoding);
				$this->walk($inner, 0, strlen($inner), $depth + 1, true);
			}
			return;
		}
		$this->leaf($headers, $type, $typeParams, static fn (): string => self::decodeBody(substr($raw, $bodyStart, $end - $bodyStart), $encoding));
	}

	/**
	 * @param array<string, list<string>> $headers
	 * @param array<string, string> $typeParams
	 * @param \Closure(): string $read
	 */
	private function leaf(array $headers, string $type, array $typeParams, \Closure $read): void {
		[$disposition, $dispositionParams] = $this->parameters($headers['content-disposition'][0] ?? '');
		$attached = $disposition === 'attachment';
		$name = trim(self::text($dispositionParams['filename'] ?? $typeParams['name'] ?? ''));
		if (!$attached && in_array($type, ['text/plain', 'text/html'], true)) {
			if ($type === 'text/html') {
				$this->html .= substr($read(), 0, max(0, self::MAX_HTML_BYTES - strlen($this->html)));
			}
			// Manche Programme benennen auch den Text; ein PDF steckt darin nur mit Namen.
			if ($name === '') {
				return;
			}
		}
		$content = $read();
		$extension = self::extensionOf($content);
		$id = trim($headers['content-id'][0] ?? '', " \t<>");
		if (!$attached && $id !== '' && $extension !== 'pdf' && str_starts_with($type, 'image/')
			&& strlen($content) <= self::MAX_LOGO_BYTES && count($this->logos) < self::MAX_LOGOS) {
			$this->logos[] = ['id' => $id, 'name' => $name, 'extension' => $extension, 'content' => $content];
			return;
		}
		if ($extension === null) {
			// Kein Hinweis auf den Mailtext selbst und auf Signaturen oder
			// Kalendereinträge, die Mailprogramme von sich aus mitschicken.
			$isText = !$attached && in_array($type, ['text/plain', 'text/html'], true);
			if (($attached || $name !== '') && !$isText && !self::isMailNoise($type)) {
				$this->reject($name !== '' ? $name : $type);
			}
			return;
		}
		$this->accept($name, $extension, $content);
	}

	/**
	 * Kleine Bilder, die der HTML-Text einbindet, sind Logos und Signaturen.
	 * Bindet er sie nicht ein, zählen sie wie jeder andere Anhang. Erst am
	 * Ende, weil der Text auch nach den Bildern stehen darf.
	 */
	private function sortLogos(): void {
		foreach ($this->logos as $logo) {
			if (str_contains($this->html, 'cid:' . $logo['id']) || str_contains($this->html, 'cid:' . rawurlencode($logo['id']))) {
				continue;
			}
			if ($logo['extension'] !== null) {
				$this->accept($logo['name'], $logo['extension'], $logo['content']);
			} elseif ($logo['name'] !== '') {
				$this->reject($logo['name']);
			}
		}
		$this->logos = [];
	}

	private function accept(string $name, string $extension, string $content): void {
		if (strlen($content) > self::MAX_RECEIPT_BYTES || count($this->receipts) >= self::MAX_RECEIPTS) {
			$this->reject($name !== '' ? $name : 'Beleg.' . $extension);
			return;
		}
		$this->receipts[] = ['name' => self::fileName($name, $extension), 'content' => $content];
	}

	private function reject(string $name): void {
		$this->unusable[] = mb_substr($name, 0, 120);
	}

	private static function isMailNoise(string $type): bool {
		return in_array($type, ['application/pgp-signature', 'application/pkcs7-signature', 'application/x-pkcs7-signature', 'text/calendar', 'text/vcard', 'text/x-vcard'], true);
	}

	/** Endung nach dem Inhalt; null, wenn der Eingangskorb die Datei nicht aufnimmt. */
	public static function extensionOf(string $content): ?string {
		return match (true) {
			strlen($content) >= self::MIN_PDF_BYTES && str_contains(substr($content, 0, 1024), '%PDF-') => 'pdf',
			str_starts_with($content, "\xFF\xD8\xFF") => 'jpg',
			str_starts_with($content, "\x89PNG\r\n\x1A\n") => 'png',
			str_starts_with($content, 'GIF87a'), str_starts_with($content, 'GIF89a') => 'gif',
			str_starts_with($content, 'RIFF') && substr($content, 8, 4) === 'WEBP' => 'webp',
			default => null,
		};
	}

	/** Behält den Namen, ergänzt aber die Endung, die zum Inhalt gehört. */
	private static function fileName(string $name, string $extension): string {
		if ($name === '') {
			return 'Beleg.' . $extension;
		}
		$given = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (in_array($given, self::EXTENSIONS[$extension], true)) {
			return mb_strcut(pathinfo($name, PATHINFO_FILENAME), 0, self::MAX_NAME_BYTES, 'UTF-8') . '.' . $given;
		}
		return mb_strcut($name, 0, self::MAX_NAME_BYTES, 'UTF-8') . '.' . $extension;
	}

	/**
	 * Die ausgewerteten Kopfzeilen eines Teils und der Beginn seines Rumpfs.
	 *
	 * @return array{0: array<string, list<string>>, 1: int}
	 */
	private function headers(string $raw, int $start, int $end): array {
		$window = substr($raw, $start, min(self::MAX_HEADER_BYTES, $end - $start));
		if (preg_match('/\A\r?\n/', $window, $m) === 1) {
			return [[], $start + strlen($m[0])];
		}
		if (preg_match('/\r?\n\r?\n/', $window, $m, PREG_OFFSET_CAPTURE) === 1) {
			$head = substr($window, 0, $m[0][1]);
			$body = $start + $m[0][1] + strlen($m[0][0]);
		} else {
			$head = $window;
			$body = $end;
			if ($end - $start > strlen($window)) {
				$this->incomplete = true;
			}
		}
		$headers = [];
		foreach (explode("\n", preg_replace('/\r?\n[ \t]+/', ' ', $head) ?? '') as $line) {
			$colon = strpos($line, ':');
			$name = $colon === false ? '' : strtolower(trim(substr($line, 0, $colon)));
			if ($colon === false || !in_array($name, self::HEADERS, true)) {
				continue;
			}
			if (strlen($line) > self::MAX_HEADER_LINE) {
				$this->incomplete = true;
				continue;
			}
			$headers[$name][] = trim(substr($line, $colon + 1));
		}
		return [$headers, $body];
	}

	/**
	 * Anfang und Ende der Teile zwischen den Grenzen.
	 *
	 * @return \Generator<int, array{0: int, 1: int}>
	 */
	private static function multipart(string $raw, int $bodyStart, int $end, string $boundary): \Generator {
		if ($boundary === '') {
			return;
		}
		$needle = "\n--" . $boundary;
		// Die Leerzeile vor dem Rumpf ist auch der Umbruch vor einer ersten Grenze.
		$offset = max(0, $bodyStart - 1);
		$start = null;
		while (($at = strpos($raw, $needle, $offset)) !== false && $at + strlen($needle) <= $end) {
			$offset = $at + strlen($needle);
			$closing = substr($raw, $offset, 2) === '--' && $offset + 2 <= $end;
			$after = $offset + ($closing ? 2 : 0);
			$after += strspn($raw, " \t", $after, max(0, $end - $after));
			$break = match (true) {
				$after >= $end => 0,
				$raw[$after] === "\n" => 1,
				substr($raw, $after, 2) === "\r\n" => 2,
				default => null,
			};
			if ($break === null) {
				// Nur der Anfang einer längeren Grenze, etwa der eines inneren Teils.
				continue;
			}
			if ($start !== null) {
				$partEnd = $at > 0 && $raw[$at - 1] === "\r" ? $at - 1 : $at;
				// Zwei Grenzen direkt hintereinander: dazwischen ist nichts.
				if ($partEnd > $start) {
					yield [$start, $partEnd];
				}
			}
			if ($closing) {
				return;
			}
			$start = $after + $break;
			// Der Umbruch dieser Grenze kann schon der vor der nächsten sein.
			$offset = max($offset, $start - 1);
		}
		// Ohne Schlussgrenze (abgeschnittene Nachricht) zählt der Rest als Teil.
		if ($start !== null && $start < $end) {
			yield [$start, $end];
		}
	}

	private static function decodeBody(string $body, string $encoding): string {
		return match ($encoding) {
			'base64' => (string)base64_decode($body),
			'quoted-printable' => quoted_printable_decode($body),
			default => $body,
		};
	}

	/**
	 * „typ/subtyp; name=wert“ mit den Schreibweisen aus RFC 2231
	 * (`name*=UTF-8''…`, `name*0=…`).
	 *
	 * @return array{0: string, 1: array<string, string>}
	 */
	private function parameters(string $header): array {
		$value = strtolower(trim(explode(';', $header, 2)[0]));
		$plain = [];
		$pieces = [];
		$charsets = [];
		if (preg_match_all('/;\s*([^\s=;*]++)(?:\*(\d+))?(\*)?\s*=\s*("(?:[^"\\\\]++|\\\\.)*+"|[^;]*+)/', $header, $matches, PREG_SET_ORDER) === false) {
			$this->incomplete = true;
			return [$value, []];
		}
		foreach ($matches as $m) {
			$name = strtolower($m[1]);
			$text = trim($m[4]);
			if (str_starts_with($text, '"')) {
				$text = stripslashes(substr($text, 1, -1));
			}
			$extended = $m[3] === '*';
			if ($m[2] === '' && !$extended) {
				$plain[$name] ??= $text;
				continue;
			}
			$index = (int)$m[2];
			if ($extended) {
				if ($index === 0 && preg_match("/^([^']*)'[^']*'(.*)$/s", $text, $c) === 1) {
					$charsets[$name] = $c[1];
					$text = $c[2];
				}
				$text = rawurldecode($text);
			}
			$pieces[$name][$index] = $text;
		}
		foreach ($pieces as $name => $list) {
			ksort($list);
			$plain[$name] = self::utf8(implode('', $list), $charsets[$name] ?? '');
		}
		return [$value, $plain];
	}

	/** Löst „=?UTF-8?Q?…?=“ auf und liefert immer gültiges UTF-8. */
	private static function text(string $value): string {
		if (str_contains($value, '=?')) {
			$decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
			if ($decoded !== false && $decoded !== '') {
				$value = $decoded;
			}
		}
		return self::utf8($value, '');
	}

	private static function utf8(string $value, string $charset): string {
		if ($charset !== '' && strcasecmp($charset, 'UTF-8') !== 0) {
			$converted = @iconv($charset, 'UTF-8//IGNORE', $value);
			if ($converted !== false) {
				return $converted;
			}
		}
		return mb_check_encoding($value, 'UTF-8') ? $value : (string)mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
	}

	/**
	 * Adresse aus „From“. Leer bei mehreren Absendern oder mehreren
	 * From-Zeilen: Mailprogramme zeigen dann je nach Programm einen anderen,
	 * für die Liste erlaubter Absender ist das kein Treffer.
	 *
	 * @param array<string, list<string>> $headers
	 */
	private static function sender(array $headers): string {
		$from = $headers['from'] ?? [];
		if (count($from) !== 1) {
			return '';
		}
		// Anzeigenamen in Anführungszeichen und Kommentare können selbst wie eine Adresse aussehen.
		$bare = preg_replace(['/"(?:[^"\\\\]++|\\\\.)*+"/', '/\([^()]*\)/'], '', $from[0]) ?? '';
		if (preg_match_all('/<([^<>]*)>/', $bare, $m) > 0) {
			$candidates = $m[1];
			if (str_contains((string)preg_replace('/<[^<>]*>/', '', $bare), ',')) {
				return '';
			}
		} else {
			$candidates = explode(',', $bare);
		}
		$address = strtolower(trim($candidates[0]));
		return count($candidates) === 1 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : '';
	}
}
