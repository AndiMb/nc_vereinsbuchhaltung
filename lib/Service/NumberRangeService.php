<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\NumberRange;
use OCA\Vereinsbuchhaltung\Db\NumberRangeMapper;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IL10N;

/**
 * Fortlaufende Rechnungsnummern (§ 14 Abs. 4 Nr. 4 UStG: einmalig, aus einer
 * oder mehreren Zahlenreihen). Pro Art gibt es einen Kreis: `rechnung`
 * (`RE-{JJJJ}-{NNNN}`), `storno` (`ST-{JJJJ}-{NNNN}`) und `auslage`
 * (`AUSL-{JJJJ}-{NNNN}`, Auslagenanträge).
 *
 * Muster: `{JJJJ}` ist das Jahr des Rechnungsdatums, `{JJ}` die letzten zwei
 * Stellen, `{MM}` der Monat (zweistellig), `{NNNN}` der Zähler. Die Anzahl der N bestimmt die Mindestbreite
 * (mit führenden Nullen). Dazwischen nur Buchstaben, Ziffern und `-_/.`; so
 * bleibt die Nummer im Verwendungszweck der Überweisung wiederzufinden.
 *
 * Vergabe: {@see issue()} muss in der Transaktion der Festschreibung laufen.
 * Der Zähler wird dort mit Compare-and-Swap weitergesetzt. Rollt die
 * Festschreibung zurück, rollt der Zähler mit zurück, es entstehen keine
 * Lücken. Zusätzlich verhindert der eindeutige Index auf der Rechnungsnummer
 * jede doppelte Vergabe.
 *
 * Neubeginn: Steht der Zähler auf `yearly` (`monthly`), beginnt er mit dem
 * ersten Datum eines neuen Jahres (Monats) wieder bei 1. Der Zähler gehört zum
 * Zeitraum der zuletzt vergebenen Nummer. Wechselt der Zeitraum, merkt sich
 * der Kreis den Stand des bisherigen (`periodCounters`, #392) und setzt ihn
 * fort, sobald wieder ein Datum aus diesem Zeitraum kommt. So laufen die
 * Nummern zweier Jahre nebeneinander, etwa wenn die Rechnungsnummer dem
 * Leistungsjahr folgt ({@see Invoice\InvoiceNumberDate}). Ein Datum vor dem
 * Zeitraum des Zählers, zu dem kein Stand bekannt ist, lehnt {@see issue()}
 * ab: dort begänne der Zähler bei 1 und vergäbe alte Nummern noch einmal.
 */
class NumberRangeService {

	public const DEFAULT_PATTERNS = [
		NumberRange::KIND_INVOICE => 'RE-{JJJJ}-{NNNN}',
		NumberRange::KIND_CREDIT => 'ST-{JJJJ}-{NNNN}',
		NumberRange::KIND_REIMBURSEMENT => 'AUSL-{JJJJ}-{NNNN}',
		NumberRange::KIND_DONATION_RECEIPT => 'ZB-{JJJJ}-{NNNN}',
	];

	private const MAX_ATTEMPTS = 5;
	private const KEY_ALL = 'all';
	private const MAX_PATTERN_LENGTH = 40;

	public function __construct(
		private NumberRangeMapper $mapper,
		private ?IL10N $l10n = null,
	) {
	}

	/** @return NumberRange[] die Kreise der Rechnungsstellung, fehlende werden mit dem Standardmuster angelegt */
	public function all(): array {
		$ranges = [];
		foreach (NumberRange::INVOICE_KINDS as $kind) {
			$ranges[] = $this->ensure($kind);
		}
		return $ranges;
	}

	public function ensure(string $kind): NumberRange {
		if (!in_array($kind, NumberRange::KINDS, true)) {
			throw new \InvalidArgumentException($this->msg('Unbekannte Art des Nummernkreises.'));
		}
		try {
			return $this->mapper->findByKind($kind);
		} catch (DoesNotExistException) {
		}
		$range = new NumberRange();
		$range->setKind($kind);
		$range->setPrefixPattern(self::DEFAULT_PATTERNS[$kind]);
		$range->setPadding(4);
		$range->setResetMode(NumberRange::RESET_YEARLY);
		$range->setNextNo(1);
		try {
			return $this->mapper->insert($range);
		} catch (DbException $e) {
			// Ein gleichzeitiger Aufruf war schneller; der eindeutige Index
			// auf `kind` lässt nur eine Zeile zu.
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			return $this->mapper->findByKind($kind);
		}
	}

	/**
	 * Ändert Muster, Zählerverhalten und optional den nächsten Zählerstand.
	 *
	 * @throws \InvalidArgumentException bei ungültigem Muster oder Zählerstand
	 */
	public function update(string $kind, string $pattern, string $resetMode, ?int $nextNo): NumberRange {
		$range = $this->ensure($kind);
		$error = self::validatePattern($pattern);
		if ($error !== null) {
			throw new \InvalidArgumentException($this->msg($error));
		}
		if (!in_array($resetMode, NumberRange::RESET_MODES, true)) {
			throw new \InvalidArgumentException($this->msg('Unbekannte Zählerstand-Regel.'));
		}
		if ($resetMode === NumberRange::RESET_YEARLY && !str_contains($pattern, '{JJJJ}') && !str_contains($pattern, '{JJ}')) {
			// Ohne Jahr im Muster würde der Zähler jährlich neu beginnen und
			// Nummern doppelt vergeben.
			throw new \InvalidArgumentException($this->msg('Bei jährlichem Neubeginn muss das Muster das Jahr enthalten ({JJJJ} oder {JJ}).'));
		}
		if ($resetMode === NumberRange::RESET_MONTHLY && (!str_contains($pattern, '{MM}') || (!str_contains($pattern, '{JJJJ}') && !str_contains($pattern, '{JJ}')))) {
			// Ohne Jahr und Monat im Muster gäbe es dieselbe Nummer in jedem Monat.
			throw new \InvalidArgumentException($this->msg('Bei monatlichem Neubeginn muss das Muster Jahr und Monat enthalten ({JJJJ} oder {JJ} und {MM}).'));
		}
		if ($nextNo !== null && ($nextNo < 1 || $nextNo > 99999999)) {
			throw new \InvalidArgumentException($this->msg('Der nächste Zählerstand muss mindestens 1 sein.'));
		}
		$range->setPrefixPattern($pattern);
		$range->setPadding(self::counterWidth($pattern));
		$range->setResetMode($resetMode);
		if ($nextNo !== null) {
			$range->setNextNo($nextNo);
			// Eine ausdrückliche Vorgabe gilt für das nächste Jahr des Zählers.
		}
		return $this->mapper->update($range);
	}

	/**
	 * Vergibt die nächste Nummer. Muss in der Transaktion der Festschreibung
	 * laufen.
	 *
	 * @param bool $byServiceDate Ob `$date` das Leistungsdatum statt des Rechnungsdatums ist (nur für die Fehlermeldung)
	 * @return array{number: string, rangeId: int}
	 * @throws \InvalidArgumentException wenn das Datum vor dem Zeitraum der zuletzt vergebenen Nummer liegt und dazu kein Zählerstand bekannt ist
	 * @throws \RuntimeException wenn der Zähler trotz Wiederholungen nicht weiterkam
	 */
	public function issue(string $kind, \DateTimeInterface $date, bool $byServiceDate = false): array {
		for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
			$range = $this->ensure($kind);
			$key = self::periodKey($range->getResetMode(), $date);
			$counterKey = $range->getCounterKey();
			$next = self::resolve($range, $key);
			if ($next === null) {
				// Bei gewechselter Regel (Jahr ↔ Monat) zählt der gemeinsame Teil, also das Jahr.
				$monthly = min(strlen($key), strlen((string)$counterKey)) > 4;
				$period = $monthly ? substr((string)$counterKey, 5, 2) . '/' . substr((string)$counterKey, 0, 4) : substr((string)$counterKey, 0, 4);
				if ($byServiceDate) {
					throw new \InvalidArgumentException($this->msg('Das Leistungsdatum liegt vor dem Zeitraum der zuletzt vergebenen Rechnungsnummer (%s), und für die Zeit davor ist kein Zählerstand bekannt. Bitte die Rechnungsnummer in den Einstellungen vorübergehend nach dem Rechnungsdatum vergeben.', [$period]));
				}
				throw new \InvalidArgumentException($monthly
					? $this->msg('Das Rechnungsdatum liegt vor dem Monat der zuletzt vergebenen Rechnungsnummer (%s). Bitte ein Datum ab diesem Monat wählen.', [$period])
					: $this->msg('Das Rechnungsdatum liegt vor dem Jahr der zuletzt vergebenen Rechnungsnummer (%s). Bitte ein Datum ab diesem Jahr wählen.', [$period]));
			}
			$no = $next['no'];
			$issuedAt = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM); // UTC-Zeitstempel (#263)
			$counters = $next['counters'] === [] ? null : (json_encode($next['counters']) ?: null);
			if ($this->mapper->advance((int)$range->getId(), $range->getNextNo(), $counterKey, $no + 1, $key, $counters, $issuedAt)) {
				return [
					'number' => self::format($range->getPrefixPattern(), $date, $no),
					'rangeId' => (int)$range->getId(),
				];
			}
		}
		throw new UserFacingException($this->msg('Die Rechnungsnummer konnte nicht vergeben werden. Bitte noch einmal versuchen.'));
	}

	/** Die Nummer, die {@see issue()} jetzt vergäbe, ohne den Zähler zu verändern. */
	public function peek(string $kind, \DateTimeInterface $date): string {
		$range = $this->ensure($kind);
		$next = self::resolve($range, self::periodKey($range->getResetMode(), $date));
		return self::format($range->getPrefixPattern(), $date, $next['no'] ?? 1);
	}

	/** Zeitraum, zu dem der Zähler gehört: `2026`, `2026-11` oder `all`. */
	private static function periodKey(string $resetMode, \DateTimeInterface $date): string {
		return match ($resetMode) {
			NumberRange::RESET_YEARLY => $date->format('Y'),
			NumberRange::RESET_MONTHLY => $date->format('Y-m'),
			default => self::KEY_ALL,
		};
	}

	/**
	 * Zählerstand für eine Nummer im Zeitraum `$key` und die Stände der übrigen
	 * Zeiträume danach.
	 *
	 * - Derselbe Zeitraum wie der des Zählers, oder der Zähler ist noch
	 *   unbenutzt (dann gilt ein vom Verwalter gesetzter Startwert): der Zähler
	 *   läuft weiter.
	 * - Wurde die Regel zwischen jährlich und monatlich gewechselt, überlappen
	 *   sich altes und neues Format (`2026` und `2026-11`): auch dann läuft der
	 *   Zähler weiter, statt bei 1 zu beginnen. Sonst vergäbe ein Muster wie
	 *   `RE-{JJJJ}{MM}-{NNNN}` nach dem Wechsel eine schon ausgestellte Nummer
	 *   ein zweites Mal.
	 * - Ein anderer Zeitraum: der bisherige Stand wird gemerkt. Der neue setzt
	 *   seinen gemerkten Stand fort oder beginnt bei 1. Liegt er vor dem
	 *   Zeitraum des Zählers und ist kein Stand gemerkt, gibt es keine Nummer
	 *   (`null`).
	 *
	 * @return array{no: int, counters: array<string, int>}|null
	 */
	private static function resolve(NumberRange $range, string $key): ?array {
		$counterKey = $range->getCounterKey();
		$counters = $range->periodCountersMap();
		if ($counterKey === null || $counterKey === $key) {
			return ['no' => $range->getNextNo(), 'counters' => $counters];
		}
		if ($key === self::KEY_ALL || $counterKey === self::KEY_ALL) {
			return ['no' => 1, 'counters' => $counters];
		}
		if (str_starts_with($key, $counterKey) || str_starts_with($counterKey, $key)) {
			return ['no' => $range->getNextNo(), 'counters' => $counters];
		}
		$known = $counters[$key] ?? null;
		if ($known === null) {
			// Bei gewechselter Regel (Jahr ↔ Monat) zählt der gemeinsame Teil, also das Jahr.
			$len = min(strlen($key), strlen($counterKey));
			if (substr($key, 0, $len) < substr($counterKey, 0, $len)) {
				return null;
			}
		}
		unset($counters[$key]);
		$counters[$counterKey] = $range->getNextNo();
		ksort($counters);
		return ['no' => $known ?? 1, 'counters' => $counters];
	}

	public static function format(string $pattern, \DateTimeInterface $date, int $no): string {
		$width = self::counterWidth($pattern);
		$out = str_replace(['{JJJJ}', '{JJ}', '{MM}'], [$date->format('Y'), $date->format('y'), $date->format('m')], $pattern);
		return (string)preg_replace_callback('/\{N+\}/', static fn () => str_pad((string)$no, $width, '0', STR_PAD_LEFT), $out);
	}

	public static function counterWidth(string $pattern): int {
		return preg_match('/\{(N+)\}/', $pattern, $m) === 1 ? strlen($m[1]) : 4;
	}

	/**
	 * Regulärer Ausdruck für Nummern dieses Musters, ohne Begrenzer. Für den
	 * Bankabgleich, der die Nummer im Verwendungszweck sucht.
	 */
	public static function toRegex(string $pattern): string {
		$parts = preg_split('/(\{JJJJ\}|\{JJ\}|\{MM\}|\{N+\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
		$regex = '';
		foreach ($parts as $part) {
			$regex .= match (true) {
				$part === '{JJJJ}' => '\d{4}',
				$part === '{JJ}', $part === '{MM}' => '\d{2}',
				str_starts_with($part, '{N') => '\d{' . (strlen($part) - 2) . ',}',
				default => preg_quote($part, '/'),
			};
		}
		return $regex;
	}

	/**
	 * @return string|null Fehlermeldung (Quelltext, noch nicht übersetzt) oder null, wenn das Muster taugt
	 */
	public static function validatePattern(string $pattern): ?string {
		if ($pattern === '' || strlen($pattern) > self::MAX_PATTERN_LENGTH) {
			return 'Das Muster muss zwischen 1 und 40 Zeichen lang sein.';
		}
		if (preg_match_all('/\{N+\}/', $pattern) !== 1) {
			return 'Das Muster muss genau einen Zähler enthalten, z. B. {NNNN}.';
		}
		if (preg_match('/\{(N+)\}/', $pattern, $m) === 1 && strlen($m[1]) > 8) {
			return 'Der Zähler darf höchstens acht Stellen haben.';
		}
		$rest = (string)preg_replace('/\{(JJJJ|JJ|MM|N+)\}/', '', $pattern);
		if (preg_match('/^[A-Za-z0-9_\-\/.]*$/', $rest) !== 1) {
			return 'Erlaubt sind Buchstaben, Ziffern und - _ / . neben den Platzhaltern {JJJJ}, {JJ}, {MM} und {NNNN}.';
		}
		return null;
	}

	/** @param list<int|string> $params */
	private function msg(string $text, array $params = []): string {
		return $this->l10n !== null ? $this->l10n->t($text, $params) : vsprintf($text, $params);
	}
}
