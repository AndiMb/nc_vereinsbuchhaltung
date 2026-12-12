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
	private const DATE_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungsdatum|belegdatum|datum|invoice\s+date|date)(?![\p{L}\p{N}])/iu';
	private const INVOICE_NO_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungsnummer|rechnungs-?\s?nr|rechnung\s+nr|belegnummer|invoice\s+(?:no|number))(?![\p{L}\p{N}])/iu';

	private const LEGAL_FORMS = [
		'/&\s*co(?![\p{L}\p{N}])\.?/u',
		'/(?<![\p{L}\p{N}])e\.?\s*v(?![\p{L}\p{N}])\.?/u',
		'/(?<![\p{L}\p{N}])(?:gmbh|ag|ug|kg|ohg|gbr|mbh|ltd|inc)(?![\p{L}\p{N}])\.?/u',
	];

	/**
	 * Gesamtbetrag in Cent: der Betrag hinter einem Summen-Schlüsselwort. Bei
	 * mehreren Schlüsselwörtern gilt das letzte im Text (Summenblock steht unten).
	 */
	public static function total(string $text): ?int {
		$result = null;
		foreach (self::tailsAfter(self::TOTAL_KEYWORDS, $text) as $tail) {
			if (preg_match(ReceiptFeatures::AMOUNT, $tail, $m) !== 1) {
				continue;
			}
			$cents = (int)preg_replace('/\D/', '', $m[0]);
			if ($cents > 0 && $cents <= self::MAX_AMOUNT_CENTS) {
				$result = $cents;
			}
		}
		return $result;
	}

	/**
	 * Belegdatum (ISO): hinter einem Datums-Schlüsselwort, sonst das einzige Datum
	 * im Text. Nicht in der Zukunft, nicht älter als 10 Jahre.
	 */
	public static function date(string $text, \DateTimeImmutable $today): ?string {
		$latest = $today->format('Y-m-d');
		$notFuture = static fn (array $dates): array => array_values(array_filter($dates, static fn (string $d): bool => $d <= $latest));
		foreach (self::tailsAfter(self::DATE_KEYWORDS, $text) as $tail) {
			$dates = $notFuture(ReceiptFeatures::dates($tail, $today));
			if ($dates !== []) {
				return $dates[0];
			}
		}
		$all = $notFuture(ReceiptFeatures::dates($text, $today));
		return count($all) === 1 ? $all[0] : null;
	}

	/**
	 * Rechnungsnummer hinter einem Schlüsselwort, bis zum nächsten Leerraum.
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
			if ($token !== '' && preg_match('/[\p{L}\p{N}]/u', $token) === 1) {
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
	 * @return list<string> je Schlüsselwort-Treffer der Rest der Zeile, auf WINDOW Zeichen gekürzt
	 */
	private static function tailsAfter(string $keywordPattern, string $text): array {
		if (preg_match_all($keywordPattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			return [];
		}
		$tails = [];
		foreach ($matches[0] as [$keyword, $offset]) {
			$rest = substr($text, $offset + strlen($keyword));
			$line = preg_split('/\R/u', $rest, 2)[0] ?? '';
			$tails[] = mb_substr($line, 0, self::WINDOW);
		}
		return $tails;
	}
}
