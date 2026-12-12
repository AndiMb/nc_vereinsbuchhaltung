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

	private const TOTAL_KEYWORDS = '/(?<![\p{L}\p{N}])(?:gesamtbetrag|rechnungsbetrag|endbetrag|bruttobetrag|gesamtsumme|summe\s+brutto|zahlbetrag|zu\s+zahlen(?:de[rnms]?)?|total|amount\s+due|grand\s+total)(?![\p{L}\p{N}])/iu';
	/** Vor dem Summen-Schlüsselwort (gleiche Zeile): Zwischensumme statt Gesamtbetrag. */
	private const TOTAL_PREFIX_QUALIFIER = '/(?:(?<![\p{L}\p{N}])sub|zwischen)[\s\-]*$/iu';
	/** Direkt hinter dem Summen-Schlüsselwort: Steuer, Netto, Rabatt – keine Gesamtsumme. */
	private const TOTAL_SUFFIX_QUALIFIER = '/^[\s:(\-–]*(?:vat|mwst|ust|steuer|tax|netto|net|rabatt|discount|skonto|excl|exkl|zzgl|ohne)(?![\p{L}\p{N}])/iu';
	/**
	 * Wörter, die zwischen Summen-Schlüsselwort und Betrag stehen dürfen (klein,
	 * ohne Punkt). Jedes andere Wort dort macht den Treffer wertlos („Total paid“,
	 * „Total weight“, „Total before tax“).
	 */
	private const TOTAL_FILLERS = [
		'brutto', 'gross', 'in', 'betrag', 'amount', 'due', 'zu', 'zahlen', 'zahlbar', 'bis',
		'fällig', 'faellig', 'payable', 'rechnungsbetrag', 'endbetrag',
	];
	/** „inkl.“ und Verwandte: Erst dahinter darf ein Steuerwort stehen („inkl. MwSt.“). */
	private const TOTAL_INCLUSIVE = ['inkl', 'incl', 'including', 'inklusive', 'einschl', 'einschließlich'];
	/** Zwischen „inkl.“ und dem Steuerwort erlaubt: „inkl. gesetzl. MwSt.“ */
	private const TOTAL_INCLUSIVE_ATTRIBUTES = ['gesetzl', 'gesetzlicher', 'gesetzlichen', 'der'];
	private const TOTAL_TAX_WORDS = ['mwst', 'ust', 'mehrwertsteuer', 'umsatzsteuer', 'vat', 'tax', 'steuer'];
	/** Nur hinter dem Betrag zusätzlich „inkl.“-artig: „119,00 EUR enthält 19 % MwSt.“, „(davon MwSt. …)“. */
	private const TOTAL_INCLUSIVE_AFTER = ['enthält', 'enthalten', 'davon'];
	/** Direkt hinter dem Betrag: eine Menge oder ein Nettobetrag, keine Summe. */
	private const TOTAL_REJECT_AFTER = [
		'kg', 'g', 'gr', 't', 'l', 'ml', 'm', 'cm', 'mm', 'km', 'qm', 'kwh', 'h', 'std', 'min',
		'stk', 'st', 'stück', 'pcs', 'pc', 'item', 'items', 'x',
		'netto', 'net', 'exkl', 'excl', 'zzgl', 'exklusive', 'excluding', 'ohne', 'before', 'plus',
	];

	/**
	 * Bekannte Währungszeichen und -codes. Neben EUR, USD, GBP und CHF auch weitere
	 * gängige Codes und Dollarzeichen mit Länderkürzel: Ohne sie stünde ein Betrag
	 * in CAD oder SEK als Vereinswährung da.
	 */
	private const CURRENCY_SYMBOLS = [
		'€' => 'EUR', '£' => 'GBP',
		'$' => 'USD', 'US$' => 'USD', 'CA$' => 'CAD', 'C$' => 'CAD', 'AU$' => 'AUD', 'A$' => 'AUD',
		'NZ$' => 'NZD', 'HK$' => 'HKD', 'S$' => 'SGD',
	];
	private const CURRENCY_CODES = [
		'EUR', 'USD', 'GBP', 'CHF', 'CAD', 'AUD', 'NZD', 'SEK', 'NOK', 'DKK', 'ISK', 'PLN', 'CZK',
		'HUF', 'RON', 'BGN', 'TRY', 'JPY', 'CNY', 'HKD', 'SGD', 'INR', 'ZAR',
	];
	/** Ausgeschriebene Währungen (klein). */
	private const CURRENCY_WORDS = ['euro' => 'EUR', 'eur' => 'EUR', 'franken' => 'CHF'];
	/** Kurzformen fremder Währungen (klein): direkt am Betrag → kein Betrag. */
	private const FOREIGN_CURRENCY_WORDS = ['zł', 'zl', 'kr', 'kn', 'kč', 'ft', 'lei', 'rs', 'rp', 'rm', 'dollar', 'dollars'];
	/** Ergebnis von currencyOf(): eine Währungsangabe, aber keine bekannte. */
	private const UNKNOWN_CURRENCY = '?';
	/** Ergebnis von currencyOf(): „Fr.“/„SFr.“ – Franken nur direkt vor dem Betrag. */
	private const FRANC = 'Fr.';

	/** Datum der Rechnung selbst: Steht es im Text, zählt nur dieses. */
	private const INVOICE_DATE_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungs-?\s?datum|beleg-?\s?datum|invoice[\s\-]+date)(?![\p{L}\p{N}])/iu';
	/** Schlichtes „Datum“/„Date“, nicht Teil eines zusammengesetzten Worts (auch nicht mit Bindestrich). */
	private const DATE_KEYWORDS = '/(?<![\p{L}\p{N}\-])(?:datum|date)(?![\p{L}\p{N}])/iu';
	/** Einzige Wörter, die mit einem Leerzeichen direkt vor „Datum“/„Date“ stehen dürfen. */
	private const DATE_PRECEDING_WORDS = ['vom', 'den', 'the'];
	/** Irgendein Datums-Schlüsselwort, auch zusammengesetzt (Lieferdatum, Due date). */
	private const ANY_DATE_WORD = '/datum|(?<![\p{L}\p{N}])date(?![\p{L}\p{N}])/iu';

	private const INVOICE_NO_KEYWORDS = '/(?<![\p{L}\p{N}])(?:rechnungsnummer|rechnungs-?\s?nr|rechnung\s+nr|belegnummer|invoice\s+(?:no|number))(?![\p{L}\p{N}])/iu';
	/** Ein Wert mit einem dieser Wortteile ist selbst eine Beschriftung (Kundennr., USt-IdNr., Tel.). */
	private const INVOICE_NO_LABEL_PARTS = '/kunde|customer|auftrag|order|bestell|liefer|delivery|steuer|ust|tax|vat|datum|date|seite|page|tel|fax|iban|bic/iu';
	/**
	 * Form „Buchstaben + Nr./No./Nummer + Ziffern“ oder „Buchstaben + : oder # +
	 * Ziffern“: eine andere Nummer mit Beschriftung (Art.Nr.123, PO#4711, Ref:4711).
	 */
	private const INVOICE_NO_LABEL_SHAPE = '/^\p{L}+(?:[.\-]?(?:nr|no|nummer|number)[.:#]?|[:#])\d/iu';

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
	 * - zwischen Schlüsselwort und Betrag nur bekannte Füllwörter (TOTAL_FILLERS,
	 *   Steuerwort nur hinter „inkl.“), Zahlen, Satzzeichen und Währungsangaben;
	 *   jedes andere Wort („Total paid“, „Total weight“) macht den Treffer wertlos,
	 *   ebenso eine Einheit oder „netto“ direkt hinter dem Betrag („2,50 kg“);
	 * - Prozentsätze („19,00 %“) werden übersprungen;
	 * - mehrere verschiedene Beträge hinter einem Schlüsselwort oder ein Betrag
	 *   mit Tausendertrennung durch Leerraum oder Hochkomma („1 234,56“) machen
	 *   diesen Treffer wertlos;
	 * - liefern die Treffer verschiedene Beträge (Skonto, Anzahlung) oder
	 *   Währungen, bleibt der Betrag leer – ebenso bei einem negativen Betrag und
	 *   bei jedem Zweifel an der Währung (siehe {@see currencyAt()}).
	 *
	 * Die Währung ist der ISO-Code eines Zeichens oder Codes direkt am Betrag
	 * (€ → EUR, $ → USD, £ → GBP, Fr. davor → CHF), ohne Angabe null.
	 *
	 * @return array{cents:int, currency:?string}|null
	 */
	public static function totalWithCurrency(string $text): ?array {
		$amounts = [];
		$currencies = [];
		foreach (self::keywordHits(self::TOTAL_KEYWORDS, $text) as [$before, $tail, $line]) {
			if (preg_match(self::TOTAL_PREFIX_QUALIFIER, $before) === 1 || preg_match(self::TOTAL_SUFFIX_QUALIFIER, $tail) === 1) {
				continue;
			}
			$hit = self::totalInTail($tail, $line);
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
	 * Der eine Betrag hinter einem Summen-Schlüsselwort. Beträge zählen nur im
	 * Fenster ($tail); was dem Betrag folgt (Währung, Netto- oder Steuerhinweis),
	 * wird im ganzen Rest der Zeile ($line, beginnt wie $tail) geprüft.
	 *
	 * @return array{cents:int, currency:?string}|false|null false bei einem negativen Betrag oder
	 *                                                       zweifelhafter Währung, null ohne eindeutigen Betrag
	 */
	private static function totalInTail(string $tail, string $line): array|false|null {
		if (preg_match_all(ReceiptFeatures::AMOUNT, $tail, $matches, PREG_OFFSET_CAPTURE) === false) {
			return null;
		}
		$found = [];
		$first = null;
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
			$first ??= [$before, substr($line, $offset + strlen($raw))];
		}
		if (count($found) !== 1 || $first === null) {
			return null;
		}
		[$before, $after] = $first;
		if (!self::onlyFillersBefore($before) || self::rejectedAfter($after) || self::untaxedAfter($after)) {
			return null;
		}
		$currency = self::currencyAt($before, $after);
		if ($currency === false) {
			return false;
		}
		return ['cents' => (int)array_key_first($found), 'currency' => $currency];
	}

	/**
	 * Stehen zwischen Schlüsselwort und Betrag nur Füllwörter? Zahlen,
	 * Satzzeichen und Prozentzeichen zählen nicht als Wort, Währungsangaben
	 * prüft {@see currencyAt()}.
	 */
	private static function onlyFillersBefore(string $before): bool {
		$inclusive = false;
		foreach (self::words($before) as [$word]) {
			if (self::currencyOf($word) !== null) {
				$inclusive = false;
				continue;
			}
			$lower = mb_strtolower(rtrim($word, '.'));
			if (in_array($lower, self::TOTAL_INCLUSIVE, true)) {
				$inclusive = true;
				continue;
			}
			if ($inclusive && (in_array($lower, self::TOTAL_TAX_WORDS, true) || in_array($lower, self::TOTAL_INCLUSIVE_ATTRIBUTES, true))) {
				continue;
			}
			if (!in_array($lower, self::TOTAL_FILLERS, true)) {
				return false;
			}
			$inclusive = false;
		}
		return true;
	}

	/**
	 * Steht direkt hinter dem Betrag – auch hinter einer Währungsangabe oder in
	 * Klammern – eine Einheit oder ein Netto-Hinweis („2,50 kg“, „119,00 NETTO“,
	 * „100,00 € zzgl. MwSt.“, „100.00 USD net“, „100.00 € (net)“), oder ein „+“
	 * („100,00 € + 19 % MwSt.“)?
	 */
	private static function rejectedAfter(string $after): bool {
		$words = self::words($after);
		$restStart = 0;
		$gap = '/^[\s(]*$/u';
		if ($words !== [] && preg_match($gap, substr($after, 0, $words[0][1])) === 1
			&& self::currencyOf($words[0][0]) !== null) {
			$restStart = $words[0][1] + strlen($words[0][0]);
			array_shift($words);
			$gap = '/^[^\p{L}\p{N}]*$/u';
		}
		if (preg_match('/^[\s()]*\+/u', substr($after, $restStart)) === 1) {
			return true;
		}
		if ($words === [] || preg_match($gap, substr($after, $restStart, $words[0][1] - $restStart)) !== 1) {
			return false;
		}
		return in_array(mb_strtolower(rtrim($words[0][0], '.')), self::TOTAL_REJECT_AFTER, true);
	}

	/**
	 * Steht irgendwo hinter dem Betrag (Rest der Zeile) ein Steuerwort ohne
	 * „inkl.“, „enthält“ oder „davon“ unmittelbar davor? Dann ist es eher ein
	 * Nettobetrag („100,00 EUR before VAT“, „100,00 € ab sofort zzgl. MwSt.“).
	 * Wie vor dem Betrag darf „gesetzl.“ zwischen „inkl.“ und Steuerwort stehen.
	 * Steuer-Kennungen zählen nicht („USt-IdNr.“, „VAT ID“, „Steuer-Nr.“).
	 */
	private static function untaxedAfter(string $after): bool {
		$inclusive = false;
		foreach (self::words($after) as [$word, $offset]) {
			$lower = mb_strtolower(rtrim($word, '.'));
			if (in_array($lower, self::TOTAL_INCLUSIVE, true) || in_array($lower, self::TOTAL_INCLUSIVE_AFTER, true)) {
				$inclusive = true;
				continue;
			}
			if (in_array($lower, self::TOTAL_TAX_WORDS, true)) {
				$following = substr($after, $offset + strlen($word));
				$isId = preg_match('/^(?:-|\s*(?:id|nr|no|number|reg)(?![\p{L}\p{N}]))/iu', $following) === 1;
				if (!$inclusive && !$isId) {
					return true;
				}
				$inclusive = false;
				continue;
			}
			if (!($inclusive && in_array($lower, self::TOTAL_INCLUSIVE_ATTRIBUTES, true))) {
				$inclusive = false;
			}
		}
		return false;
	}

	/**
	 * Die Währung des Betrags. Es zählt jede bekannte Angabe zwischen Schlüsselwort
	 * und Betrag, auch mit Satzzeichen oder Klammern dazwischen („Gesamtbetrag in
	 * EUR: 119,00“, „Total (EUR) 119.00“), und eine Angabe direkt hinter dem Betrag
	 * oder dort in Klammern („119.00 (USD)“). false – kein Betrag –, wenn direkt am
	 * Betrag eine unbekannte Währung steht (zł, R$, ¥, unbekannter Code aus drei
	 * Großbuchstaben), „Fr.“ hinter dem Betrag, zwei verschiedene Angaben, oder
	 * wenn eine Währung sonst abseits hinter dem Betrag steht („119.00 paid in
	 * USD“) und nicht dieselbe ist. „Fr.“ abseits des Betrags (Wochentag, Anrede)
	 * zählt nicht; „Fr.“/„SFr.“ direkt davor ist CHF.
	 */
	private static function currencyAt(string $before, string $after): string|false|null {
		$adjacent = [];
		$elsewhere = [];
		$beforeWords = self::words($before);
		foreach ($beforeWords as $i => [$word, $offset]) {
			$currency = self::currencyOf($word);
			if ($currency === null) {
				continue;
			}
			$directlyBefore = $i === count($beforeWords) - 1 && self::isBlank(substr($before, $offset + strlen($word)));
			// „Total (Fr.) 119.00“: Franken in Klammern als letzte Angabe vor dem Betrag.
			$francInBrackets = $currency === self::FRANC && $i === count($beforeWords) - 1
				&& preg_match('/\(\s*$/u', substr($before, 0, $offset)) === 1
				&& preg_match('/^\s*\)[\s:]*$/u', substr($before, $offset + strlen($word))) === 1;
			if ($directlyBefore || $francInBrackets) {
				$adjacent[] = $currency === self::FRANC ? 'CHF' : $currency;
			} elseif ($currency === self::UNKNOWN_CURRENCY) {
				$elsewhere[] = $currency;
			} elseif ($currency !== self::FRANC) {
				$adjacent[] = $currency;
			}
		}
		foreach (self::words($after) as [$word, $offset]) {
			$currency = self::currencyOf($word);
			if ($currency === null) {
				continue;
			}
			$inBrackets = preg_match('/^\s*\(\s*$/u', substr($after, 0, $offset)) === 1
				&& preg_match('/^\s*\)/u', substr($after, $offset + strlen($word))) === 1;
			if ($inBrackets || self::isBlank(substr($after, 0, $offset))) {
				$adjacent[] = $currency === self::FRANC ? self::UNKNOWN_CURRENCY : $currency;
			} elseif ($currency !== self::FRANC && ($currency !== self::UNKNOWN_CURRENCY || preg_match('/\p{Sc}/u', $word) === 1)) {
				// Abseits hinter dem Betrag zählen nur sichere Angaben: unbekannte Codes
				// aus drei Großbuchstaben oder Kurzformen sind dort oft andere Wörter (BIC).
				$elsewhere[] = $currency;
			}
		}
		$adjacent = array_values(array_unique($adjacent));
		$elsewhere = array_values(array_unique($elsewhere));
		if (in_array(self::UNKNOWN_CURRENCY, $adjacent, true) || count($adjacent) > 1) {
			return false;
		}
		if ($elsewhere !== [] && $elsewhere !== $adjacent) {
			return false;
		}
		return $adjacent[0] ?? null;
	}

	/**
	 * Was für eine Währungsangabe ist das Wort? ISO-Code einer bekannten, FRANC für
	 * „Fr.“/„SFr.“, UNKNOWN_CURRENCY für eine unbekannte, null für ein anderes Wort.
	 */
	private static function currencyOf(string $word): ?string {
		$bare = rtrim($word, '.');
		if (isset(self::CURRENCY_SYMBOLS[$bare])) {
			return self::CURRENCY_SYMBOLS[$bare];
		}
		if (preg_match('/\p{Sc}/u', $bare) === 1) {
			return self::UNKNOWN_CURRENCY;
		}
		if (preg_match('/^s?fr$/iu', $bare) === 1) {
			return self::FRANC;
		}
		if (in_array($bare, self::CURRENCY_CODES, true)) {
			return $bare;
		}
		$lower = mb_strtolower($bare);
		if (isset(self::CURRENCY_WORDS[$lower])) {
			return self::CURRENCY_WORDS[$lower];
		}
		if (in_array($lower, self::FOREIGN_CURRENCY_WORDS, true)) {
			return self::UNKNOWN_CURRENCY;
		}
		$knownWord = in_array($lower, self::TOTAL_FILLERS, true) || in_array($lower, self::TOTAL_TAX_WORDS, true);
		if (!$knownWord && preg_match('/^\p{Lu}{3}$/u', $bare) === 1) {
			return self::UNKNOWN_CURRENCY;
		}
		return null;
	}

	/** Nur Leerraum (auch geschützte Leerzeichen)? */
	private static function isBlank(string $text): bool {
		return preg_match('/^\s*$/u', $text) === 1;
	}

	/**
	 * Wörter aus Buchstaben und Währungszeichen samt einem folgenden Punkt
	 * („inkl.“, „Fr.“, „US$“, „€“) mit Byte-Versatz.
	 *
	 * @return list<array{string, int}>
	 */
	private static function words(string $text): array {
		if (preg_match_all('/[\p{L}\p{Sc}]+\.?/u', $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			return [];
		}
		return array_map(static fn (array $m): array => [(string)$m[0], (int)$m[1]], $matches[0]);
	}

	/**
	 * Belegdatum (ISO), nicht in der Zukunft, nicht älter als 10 Jahre.
	 *
	 * Steht Rechnungsdatum/Rechnungs-Datum/Belegdatum/Invoice date im Text, zählt
	 * nur das Datum dahinter (gleiche Zeile) – sonst bleibt das Feld leer, auch
	 * wenn anderswo ein Datum steht. Ohne ein solches Wort das Datum hinter einem
	 * allein stehenden „Datum“/„Date“ (siehe {@see standaloneDateKeyword()}).
	 * Ist ein solches Datum unplausibel oder widersprechen sich die Treffer, bleibt
	 * das Feld leer. Nur wenn der Text gar kein Datums-Schlüsselwort enthält, gilt
	 * die einzige datumsähnliche Zeichenfolge im Text – mit vierstelliger Jahreszahl.
	 */
	public static function date(string $text, \DateTimeImmutable $today): ?string {
		if (preg_match(self::INVOICE_DATE_KEYWORDS, $text) === 1) {
			$tokens = self::dateTokensAfter(self::INVOICE_DATE_KEYWORDS, $text, false);
			return $tokens === [] ? null : self::agreedDate($tokens, $today);
		}
		$tokens = self::dateTokensAfter(self::DATE_KEYWORDS, $text, true);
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
	private static function dateTokensAfter(string $keywordPattern, string $text, bool $standaloneOnly): array {
		$tokens = [];
		foreach (self::keywordHits($keywordPattern, $text) as [$before, $tail]) {
			if (preg_match(ReceiptFeatures::DATE, $tail, $m, PREG_OFFSET_CAPTURE) !== 1) {
				continue;
			}
			if ($standaloneOnly && !self::standaloneDateKeyword($before, substr($tail, 0, $m[0][1]))) {
				continue;
			}
			$tokens[] = $m[0][0];
		}
		return $tokens;
	}

	/**
	 * Steht das schlichte „Datum“/„Date“ allein? Davor höchstens ein Wort aus
	 * DATE_PRECEDING_WORDS, wenn es nur durch ein Leerzeichen getrennt ist („Order
	 * date“, „Bestellung Datum“, „Bestell-Nr. 4711 Datum“ zählen nicht; nach
	 * Satzzeichen, Tabulator oder mehreren Leerzeichen steht es allein). Zwischen
	 * Schlüsselwort und Datum nur
	 * Leerraum und Satzzeichen („Datum Ihrer Bestellung“, „Date of order“ zählen
	 * nicht). Zusammensetzungen („Lieferschein-Datum“) schließt DATE_KEYWORDS aus.
	 */
	private static function standaloneDateKeyword(string $before, string $between): bool {
		if (preg_match('/[\p{L}\p{N}]/u', $between) === 1) {
			return false;
		}
		if (preg_match('/(\S+) $/u', $before, $m) === 1 && preg_match('/[\p{L}\p{N}]$/u', $m[1]) === 1) {
			return in_array(mb_strtolower($m[1]), self::DATE_PRECEDING_WORDS, true);
		}
		return true;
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
	 * Nur mit mindestens einer Ziffer, kein Datum und keine andere Beschriftung
	 * („Kundennr.12345“, „USt-IdNr.“, „Tel.030…“); sonst der nächste Treffer.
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
			if (preg_match('/\d/', $token) === 1 && preg_match(ReceiptFeatures::DATE, $token) !== 1
				&& preg_match(self::INVOICE_NO_LABEL_PARTS, $token) !== 1 && preg_match(self::INVOICE_NO_LABEL_SHAPE, $token) !== 1) {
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
	 * dahinter, beide auf WINDOW Zeichen gekürzt, dazu der ungekürzte Rest der
	 * Zeile. Der Rest wird nur an Leerraum gekürzt: Ein Betrag oder Datum am
	 * Fensterende fällt ganz weg, statt abgeschnitten („1.23“ aus „1.234,56“,
	 * „20.10.20“ aus „20.10.2026“).
	 *
	 * @return list<array{string, string, string}>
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
			$tail = mb_substr($line, 0, self::WINDOW);
			if (mb_strlen($line) > self::WINDOW && preg_match('/^\S/u', mb_substr($line, self::WINDOW, 1)) === 1) {
				$tail = preg_replace('/\S+$/u', '', $tail) ?? '';
			}
			$hits[] = [$before, $tail, $line];
		}
		return $hits;
	}
}
