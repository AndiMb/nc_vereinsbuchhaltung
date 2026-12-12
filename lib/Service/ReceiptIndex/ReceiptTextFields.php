<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

/**
 * Felder aus dem Text eines PDFs mit Textebene: Gesamtbetrag, Belegdatum,
 * Rechnungsnummer, IBAN-Kandidaten und bekannte Firmennamen.
 *
 * Reine statische Funktionen ohne Zustand. Mehrdeutig heißt leer: ohne
 * Schlüsselwort wird nichts geraten.
 */
final class ReceiptTextFields {
	public const MAX_INVOICE_NO = 60;

	/** Höchstens so viele Zeichen zwischen Schlüsselwort und Wert (gleiche Zeile). */
	private const WINDOW = 40;
	private const MIN_NAME_LENGTH = 4;
	private const MAX_AMOUNT_CENTS = 999999999;

	private const TOTAL_KEYWORDS = '/(?<![\p{L}\p{N}])(?:gesamtbetrag|rechnungsbetrag|endbetrag|bruttobetrag|gesamtsumme|summe\s+brutto|zahlbetrag|zu\s+zahlen|total|amount\s+due|grand\s+total)(?![\p{L}\p{N}])/iu';
	/** Vor dem Summen-Schlüsselwort (gleiche Zeile): Zwischensumme statt Gesamtbetrag. */
	private const TOTAL_PREFIX_QUALIFIER = '/(?:(?<![\p{L}\p{N}])sub|zwischen)[\s\-]*$/iu';
	/** Direkt hinter dem Summen-Schlüsselwort: Steuer, Netto, Rabatt – keine Gesamtsumme. */
	private const TOTAL_SUFFIX_QUALIFIER = '/^[\s:(\-–]*(?:vat|mwst|ust|steuer|tax|netto|net|rabatt|discount|skonto|excl|exkl|zzgl|ohne)(?![\p{L}\p{N}])/iu';
	/**
	 * Währungszeichen oder -code neben dem Betrag; Zeichen siehe CURRENCY_CODES.
	 * Neben EUR, USD, GBP und CHF auch weitere gängige Codes und Dollarzeichen mit
	 * Länderkürzel: Ohne sie stünde ein Betrag in CAD oder SEK als Vereinswährung da.
	 */
	private const CURRENCY_MARKERS = '/€|£|(?:(?<![\p{L}\p{N}])(?:US|CA|C|AU|A|NZ|HK|S))?\$|(?<!\p{L})(?:EUR|USD|GBP|CHF|CAD|AUD|NZD|SEK|NOK|DKK|ISK|PLN|CZK|HUF|RON|BGN|TRY|JPY|CNY|HKD|SGD|INR|ZAR)(?!\p{L})|(?<!\p{L})Fr\./u';
	private const CURRENCY_CODES = [
		'€' => 'EUR', '£' => 'GBP', 'Fr.' => 'CHF',
		'$' => 'USD', 'US$' => 'USD', 'CA$' => 'CAD', 'C$' => 'CAD', 'AU$' => 'AUD', 'A$' => 'AUD',
		'NZ$' => 'NZD', 'HK$' => 'HKD', 'S$' => 'SGD',
	];

	/** Datum der Rechnung selbst: zählt vor jedem allgemeinen „Datum“. */
	private const INVOICE_DATE_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungsdatum|belegdatum|invoice\s+date)(?![\p{L}\p{N}])/iu';
	private const DATE_KEYWORDS = '/(?<![\p{L}\p{N}])(?:datum|date)(?![\p{L}\p{N}])/iu';
	/** Vor „Datum“/„Date“: Liefer-, Bestell-, Fälligkeitsdatum o. Ä. – nicht das Belegdatum. */
	private const DATE_PREFIX_QUALIFIER = '/(?:liefer|bestell|fälligkeits|faelligkeits|leistungs|versand|zahlungs|due|order|delivery|shipping|payment|bis\s+zum)[\s\-]*$/iu';
	/** Hinter „Datum“/„Date“: „Datum der Bestellung“, „Date of delivery“, „bis zum“. */
	private const DATE_SUFFIX_QUALIFIER = '/^[\s:]*(?:der|des|of|bis\s+zum)(?![\p{L}\p{N}])/iu';
	/** Irgendein Datums-Schlüsselwort, auch zusammengesetzt (Lieferdatum, Due date). */
	private const ANY_DATE_WORD = '/datum|(?<![\p{L}\p{N}])date(?![\p{L}\p{N}])/iu';

	private const INVOICE_NO_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungsnummer|rechnungs-?\s?nr|rechnung\s+nr|belegnummer|invoice\s+(?:no|number))(?![\p{L}\p{N}])/iu';

	private const LEGAL_FORMS = [
		'/&\s*co(?![\p{L}\p{N}])\.?/u',
		'/(?<![\p{L}\p{N}])e\.?\s*v(?![\p{L}\p{N}])\.?/u',
		'/(?<![\p{L}\p{N}])(?:gmbh|ag|ug|kg|ohg|gbr|mbh|ltd|inc)(?![\p{L}\p{N}])\.?/u',
	];

	/** Gesamtbetrag in Cent, siehe {@see totalWithCurrency()}. */
	public static function total(string $text): ?int {
		return self::totalWithCurrency($text)['cents'] ?? null;
	}

	/**
	 * Gesamtbetrag in Cent samt Währung: der Betrag hinter einem Summen-
	 * Schlüsselwort (gleiche Zeile). Leer, sobald etwas daran zweifelhaft ist:
	 *
	 * - eingeschränktes Schlüsselwort („Sub-total“, „Total VAT“, „Gesamtbetrag
	 *   netto“) zählt nicht;
	 * - Prozentsätze („19,00 %“) werden übersprungen;
	 * - mehrere verschiedene Beträge hinter einem Schlüsselwort, ein Betrag mit
	 *   Tausendertrennung durch Leerraum oder Hochkomma („1 234,56“) oder zwei
	 *   verschiedene Währungen machen diesen Treffer wertlos;
	 * - liefern die Treffer verschiedene Beträge (Skonto, Anzahlung) oder
	 *   Währungen, bleibt der Betrag leer – ebenso bei einem negativen Betrag.
	 *
	 * Die Währung ist der ISO-Code eines Zeichens oder Codes neben dem Betrag
	 * (€ → EUR, $ → USD, £ → GBP, Fr. → CHF), ohne Angabe null.
	 *
	 * @return array{cents:int, currency:?string}|null
	 */
	public static function totalWithCurrency(string $text): ?array {
		$amounts = [];
		$currencies = [];
		foreach (self::keywordHits(self::TOTAL_KEYWORDS, $text) as [$before, $tail]) {
			if (preg_match(self::TOTAL_PREFIX_QUALIFIER, $before) === 1 || preg_match(self::TOTAL_SUFFIX_QUALIFIER, $tail) === 1) {
				continue;
			}
			$hit = self::totalInTail($tail);
			if ($hit === false) {
				return null;
			}
			if ($hit === null) {
				continue;
			}
			$amounts[$hit['cents']] = true;
			if ($hit['currency'] !== null) {
				$currencies[$hit['currency']] = true;
			}
		}
		if (count($amounts) !== 1 || count($currencies) > 1) {
			return null;
		}
		return ['cents' => (int)array_key_first($amounts), 'currency' => $currencies === [] ? null : (string)array_key_first($currencies)];
	}

	/**
	 * Der eine Betrag hinter einem Summen-Schlüsselwort.
	 *
	 * @return array{cents:int, currency:?string}|false|null false bei einem negativen Betrag, null ohne eindeutigen Betrag
	 */
	private static function totalInTail(string $tail): array|false|null {
		if (preg_match_all(ReceiptFeatures::AMOUNT, $tail, $matches, PREG_OFFSET_CAPTURE) === false) {
			return null;
		}
		$found = [];
		foreach ($matches[0] as [$raw, $offset]) {
			$before = substr($tail, 0, $offset);
			$after = substr($tail, $offset + strlen($raw));
			if (preg_match('/^\s*%/u', $after) === 1) {
				continue;
			}
			if (preg_match('/[\-\x{2212}]\s*$/u', $before) === 1
				|| str_starts_with($after, '-')
				|| (preg_match('/\(\s*$/u', $before) === 1 && preg_match('/^\s*\)/u', $after) === 1)) {
				return false;
			}
			// Hinterer Teil einer Zahl mit Tausendertrennung durch Leerraum oder Hochkomma.
			if (preg_match("/\\d[ \\x{00A0}\\x{202F}'\\x{2019}]$/u", $before) === 1) {
				return null;
			}
			$cents = (int)preg_replace('/\D/', '', $raw);
			if ($cents <= 0 || $cents > self::MAX_AMOUNT_CENTS) {
				return null;
			}
			$found[$cents] = true;
		}
		if (count($found) !== 1) {
			return null;
		}

		$currencies = [];
		if (preg_match_all(self::CURRENCY_MARKERS, $tail, $markers) !== false) {
			foreach ($markers[0] as $marker) {
				$currencies[self::CURRENCY_CODES[$marker] ?? $marker] = true;
			}
		}
		if (count($currencies) > 1) {
			return null;
		}
		return ['cents' => (int)array_key_first($found), 'currency' => $currencies === [] ? null : (string)array_key_first($currencies)];
	}

	/**
	 * Belegdatum (ISO), nicht in der Zukunft, nicht älter als 10 Jahre.
	 *
	 * Zuerst hinter Rechnungsdatum/Belegdatum/Invoice date; gibt es dort kein
	 * Datum, hinter einem schlichten „Datum“/„Date“ (nicht Liefer-, Bestell-,
	 * Fälligkeitsdatum, „Datum der …“, „bis zum“). Ist ein solches Datum
	 * unplausibel oder widersprechen sich die Treffer, bleibt das Feld leer.
	 * Nur wenn der Text gar kein Datums-Schlüsselwort enthält, gilt das einzige
	 * datumsähnliche Zeichenfolge im Text – mit vierstelliger Jahreszahl.
	 */
	public static function date(string $text, \DateTimeImmutable $today): ?string {
		$tokens = self::dateTokensAfter(self::INVOICE_DATE_KEYWORDS, $text, false);
		if ($tokens === []) {
			$tokens = self::dateTokensAfter(self::DATE_KEYWORDS, $text, true);
		}
		if ($tokens !== []) {
			return self::agreedDate($tokens, $today);
		}
		if (preg_match(self::ANY_DATE_WORD, $text) === 1
			|| preg_match_all(ReceiptFeatures::DATE, $text, $matches) !== 1
			|| preg_match('/\d{4}/', $matches[0][0]) !== 1) {
			return null;
		}
		return self::agreedDate($matches[0], $today);
	}

	/**
	 * @return list<string> je Schlüsselwort-Treffer die erste datumsähnliche Zeichenfolge dahinter (ungeprüft)
	 */
	private static function dateTokensAfter(string $keywordPattern, string $text, bool $checkQualifiers): array {
		$tokens = [];
		foreach (self::keywordHits($keywordPattern, $text) as [$before, $tail]) {
			if ($checkQualifiers
				&& (preg_match(self::DATE_PREFIX_QUALIFIER, $before) === 1 || preg_match(self::DATE_SUFFIX_QUALIFIER, $tail) === 1)) {
				continue;
			}
			if (preg_match(ReceiptFeatures::DATE, $tail, $m) === 1) {
				$tokens[] = $m[0];
			}
		}
		return $tokens;
	}

	/**
	 * Das gemeinsame Datum aller Zeichenfolgen; null, wenn eine davon kein
	 * plausibles Datum ist oder sie sich widersprechen.
	 *
	 * @param list<string> $tokens
	 */
	private static function agreedDate(array $tokens, \DateTimeImmutable $today): ?string {
		$latest = $today->format('Y-m-d');
		$dates = [];
		foreach ($tokens as $token) {
			$parsed = ReceiptFeatures::dates($token, $today);
			if ($parsed === [] || $parsed[0] > $latest) {
				return null;
			}
			$dates[$parsed[0]] = true;
		}
		return count($dates) === 1 ? (string)array_key_first($dates) : null;
	}

	/**
	 * Rechnungsnummer hinter einem Schlüsselwort, bis zum nächsten Leerraum.
	 * Nur mit mindestens einer Ziffer und kein Datum; sonst der nächste Treffer.
	 */
	public static function invoiceNo(string $text): ?string {
		if (preg_match_all(self::INVOICE_NO_KEYWORDS, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			return null;
		}
		foreach ($matches[0] as [$keyword, $offset]) {
			$rest = substr($text, $offset + strlen($keyword));
			if (preg_match('/^\.?[ \t:#]*([^\s]+)/u', $rest, $m) !== 1) {
				continue;
			}
			$token = rtrim(mb_substr($m[1], 0, self::MAX_INVOICE_NO), '.,;:');
			if (preg_match('/\d/', $token) === 1 && preg_match(ReceiptFeatures::DATE, $token) !== 1) {
				return $token;
			}
		}
		return null;
	}

	/**
	 * @return list<string> IBANs ohne Leerzeichen in Großbuchstaben, ohne Dubletten
	 */
	public static function ibanCandidates(string $text): array {
		if (preg_match_all(ReceiptFeatures::IBAN, $text, $matches) === false) {
			return [];
		}
		$found = [];
		foreach ($matches[0] as $raw) {
			$found[strtoupper(str_replace(' ', '', $raw))] = true;
		}
		return array_map('strval', array_keys($found));
	}

	/**
	 * Kommt der Name ohne Groß-/Kleinschreibung als ganzes Wort im Text vor?
	 * Namen unter 4 Zeichen zählen nie.
	 */
	public static function containsName(string $text, string $name): bool {
		$name = trim($name);
		if (mb_strlen($name) < self::MIN_NAME_LENGTH) {
			return false;
		}
		$parts = preg_split('/\s+/u', $name) ?: [];
		$body = implode('\s+', array_map(static fn (string $p): string => preg_quote($p, '/'), $parts));
		return preg_match('/(?<![\p{L}\p{N}])' . $body . '(?![\p{L}\p{N}])/iu', $text) === 1;
	}

	/**
	 * Firmenname für den Vergleich: klein, ohne Rechtsformzusatz und Satzzeichen,
	 * Leerraum zusammengezogen.
	 */
	public static function normalizeVendor(string $name): string {
		$name = mb_strtolower($name);
		foreach (self::LEGAL_FORMS as $pattern) {
			$name = preg_replace($pattern, ' ', $name) ?? $name;
		}
		$name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name;
		return trim($name);
	}

	/**
	 * Je Schlüsselwort-Treffer der Zeilenanfang davor und der Rest der Zeile
	 * dahinter, beide auf WINDOW Zeichen gekürzt.
	 *
	 * @return list<array{string, string}>
	 */
	private static function keywordHits(string $keywordPattern, string $text): array {
		if (preg_match_all($keywordPattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			return [];
		}
		$hits = [];
		foreach ($matches[0] as [$keyword, $offset]) {
			$lines = preg_split('/\R/u', substr($text, 0, $offset)) ?: [''];
			$before = mb_substr((string)end($lines), -self::WINDOW);
			$rest = substr($text, $offset + strlen($keyword));
			$line = preg_split('/\R/u', $rest, 2)[0] ?? '';
			$hits[] = [$before, mb_substr($line, 0, self::WINDOW)];
		}
		return $hits;
	}
}
