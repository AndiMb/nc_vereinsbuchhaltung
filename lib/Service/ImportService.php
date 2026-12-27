<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Rule;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportExtractionService;
use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCA\Vereinsbuchhaltung\Service\Statement\StatementParserRegistry;
use OCP\AppFramework\Db\DoesNotExistException;

class ImportService {

	/**
	 * Obergrenze einer Importdatei. Kontoauszüge und xbuc-Exporte eines Vereins
	 * bleiben weit darunter; der XML-Parser legt je Knoten Speicher außerhalb
	 * von PHPs memory_limit an, deshalb begrenzt die App die Eingabe selbst.
	 */
	public const MAX_BYTES = 20 * 1024 * 1024;

	public function __construct(
		private StatementParserRegistry $parsers,
		private RowNormalizer $normalizer,
		private BankTransactionMapper $txMapper,
		private RuleMapper $ruleMapper,
		private BookingService $bookingService,
		private JournalMapper $journalMapper,
		private TransactionRunner $transaction,
		private SepaImportExtractionService $sepaDetails,
		private AccountService $accounts,
		private ClubCurrency $currency,
		private ?InvoiceMatchingService $invoiceMatching = null,
		private ?InvoicePaymentService $invoicePayments = null,
		private ?InvoiceSettings $invoiceSettings = null,
		// Vorgabe-Kostenstelle einer Regel (Issue #331); ohne den Helfer ordnet
		// der Import wie zuvor ohne Kostenstelle zu.
		private ?CostCenterDefaults $costCenterDefaults = null,
	) {
	}

	/**
	 * Analysiert die Datei, ohne etwas zu speichern.
	 *
	 * @return array{total:int, new:int, duplicate:int, format:string, skipped:int, sample:array<int, array<string,mixed>>, unresolvedAccounts:array<int, array{ownAccount:string, count:int, message:string}>, moneyAccountQuestion:array{ibans:list<string>, accounts:list<array{id:int, number:string, name:string}>, suggestedId:int}|null}
	 */
	public function preview(string $userId, string $content): array {
		[$rows, $format] = $this->parsers->parse($content);
		[$new, $duplicate, $existingBookings] = $this->splitNewAndDuplicate($userId, $rows);

		$sample = array_map(static function (array $r): array {
			return [
				'bookingDate' => $r['bookingDate'],
				'amount' => $r['amountCents'] / 100,
				'counterparty' => $r['counterparty'],
				'purpose' => $r['purpose'],
			];
		}, array_slice($new, 0, 20));

		return [
			'total' => count($rows),
			'new' => count($new),
			'duplicate' => count($duplicate),
			// davon: bereits als vorhandene Buchung erkannt (z. B. aus XBUC-Import)
			'existingBookings' => $existingBookings,
			'format' => $format,
			// Zeilen, die das Format bewusst nicht übernimmt (PayPal: Memo, Fremdwährung)
			'skipped' => $this->parsers->skipped($content),
			'sample' => $sample,
			'unresolvedAccounts' => $this->unresolvedAccounts($userId, $new),
			// Zu welchem Geldkonto gehört der Auszug? Nur solange an keinem eine IBAN steht.
			'moneyAccountQuestion' => $this->accounts->moneyAccountQuestion($userId, array_column($new, 'ownAccount')),
		];
	}

	/**
	 * Eigene Konten der neuen Umsätze, die zu keinem Geldkonto eindeutig
	 * passen. Die Vorschau nennt sie, bevor der Import sie in „Zuzuordnen"
	 * legt – zuordnen lassen sie sich erst, wenn die IBAN am richtigen
	 * Geldkonto steht (Issue #154, siehe AccountService::resolveBankAccount()).
	 *
	 * @param array<int, array<string,mixed>> $rows
	 * @return array<int, array{ownAccount:string, count:int, message:string}>
	 */
	private function unresolvedAccounts(string $userId, array $rows): array {
		$counts = [];
		$labels = [];
		foreach ($rows as $row) {
			$own = (string)($row['ownAccount'] ?? '');
			$counts[$own] = ($counts[$own] ?? 0) + 1;
			// PayPal: der Schlüssel (PAYPAL…) ist intern, der Nutzer kennt nur die Adresse.
			if (!empty($row['ownAccountLabel'])) {
				$labels[$own] = (string)$row['ownAccountLabel'];
			}
		}

		$out = [];
		foreach ($counts as $own => $count) {
			try {
				$this->accounts->resolveBankAccount($userId, $own === '' ? null : (string)$own);
			} catch (\InvalidArgumentException $e) {
				$label = $labels[$own] ?? null;
				$out[] = [
					'ownAccount' => $label ?? (string)$own,
					'count' => $count,
					'message' => $label !== null ? str_replace((string)$own, $label, $e->getMessage()) : $e->getMessage(),
				];
			} catch (DoesNotExistException) {
				// Ohne Bankkonto meldet schon die Zuordnung selbst, was fehlt.
			}
		}
		return $out;
	}

	/**
	 * Importiert die Datei: nur neue Buchungen werden gespeichert.
	 *
	 * @param array<string, int> $moneyAccounts Antworten auf die Frage der Vorschau
	 *                                          nach dem Geldkonto: IBAN => Konto. Sie werden vor den Regeln
	 *                                          eingetragen, damit diese schon auf das richtige Konto buchen.
	 * @return array{total:int, new:int, duplicate:int, autoAssigned:int, ruleFailed:int, sepaReturnsDetected:int}
	 */
	public function commit(string $userId, string $content, bool $applyRules = true, array $moneyAccounts = []): array {
		[$rows, $format] = $this->parsers->parse($content);
		return $this->transaction->run(function () use ($userId, $rows, $format, $applyRules, $moneyAccounts): array {
			if ($moneyAccounts !== []) {
				$this->accounts->saveMoneyAccountChoices($userId, $moneyAccounts);
			}
			return $this->commitRows($userId, $rows, $format, $applyRules);
		});
	}

	/**
	 * Importiert bereits gelesene Zeilen.
	 *
	 * Getrennt von {@see commit()}, damit auch Quellen ohne Datei diesen Weg
	 * nehmen können – der Wachordner reicht den Dateiinhalt durch, der geplante
	 * FinTS-Abruf später die Antwort der Bank. Dublettenerkennung und Regeln
	 * sind für alle Quellen dieselben; die eigentliche Protokollierung (Audit-
	 * Log) übernimmt der jeweilige Aufrufer, siehe ImportController::commit()
	 * und WatchFolderService::handle().
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @return array{total:int, new:int, duplicate:int, autoAssigned:int, ruleFailed:int, sepaReturnsDetected:int}
	 */
	public function commitRows(string $userId, array $rows, string $source, bool $applyRules = true): array {
		// Ganz oder gar nicht: bricht der Import in der Mitte ab (Timeout,
		// fehlerhafte Zeile), bleibt sonst ein halb eingelesener Kontoauszug
		// zurück, dessen Rest beim zweiten Versuch als Dublette gilt.
		return $this->transaction->run(fn (): array => $this->doCommit($userId, $rows, $source, $applyRules));
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array{total:int, new:int, duplicate:int, autoAssigned:int, ruleFailed:int, sepaReturnsDetected:int}
	 */
	private function doCommit(string $userId, array $rows, string $source, bool $applyRules): array {
		[$new, , $existingBookings] = $this->splitNewAndDuplicate($userId, $rows);

		$rules = $applyRules ? $this->ruleMapper->findAll($userId) : [];
		$autoAssigned = 0;
		$ruleFailed = 0;
		$sepaReturnsDetected = 0;

		foreach ($new as $row) {
			$tx = $this->buildEntity($userId, $row);
			$tx = $this->txMapper->insert($tx);

			// Strukturierte SEPA-Detail-Erkennung für das Mandats-/Einzugsposten-
			// Modell (Issue #72) - unabhängig von $applyRules, denn sie ist keine
			// nutzerdefinierte Regel, und additiv: erzeugt nur Vorschläge für den
			// Bankabgleich, bucht nichts automatisch (siehe
			// SepaImportExtractionService-Klassendoc). Was als Rücklastschrift
			// erkannt wurde, meldet der Import zurück, damit ein unbeaufsichtigter
			// Lauf (Wachordner) es im Protokoll vermerken kann.
			$returns = $this->sepaDetails->extract($tx, $row['sepaDetails'] ?? []);
			$sepaReturnsDetected += $returns;

			// Eine Rücklastschrift bucht keine Regel: sie gehört in den
			// Bankabgleich, wo jemand sie der zurückgegebenen Forderung
			// zuordnet. Eine Regel, die auf den Text passt, hätte sie sonst
			// als erledigt verbucht – die Forderung bliebe „bezahlt“, und in
			// der Liste der offenen Rückgaben tauchte sie nie auf.
			if ($applyRules && $returns === 0) {
				// Eine Rechnung, deren Nummer im Verwendungszweck steht und deren
				// Betrag genau stimmt, geht jeder Importregel vor.
				if ($this->assignToInvoice($tx)) {
					$autoAssigned++;
					continue;
				}
				$rule = $this->matchRule($tx, $rules);
				if ($rule !== null && $rule->getPartsList() !== []) {
					if ($this->assignSplit($userId, $tx, $rule)) {
						$autoAssigned++;
					} else {
						$ruleFailed++;
					}
				} elseif ($rule !== null) {
					$accountId = (int)$rule->getContraAccountId();
					// Gibt die Regel eine Kostenstelle vor, gehört ihr der ganze
					// Betrag. Ist die Vorgabe nicht anwendbar (Modul aus,
					// Kostenstelle inaktiv, Konto trägt keine), kommt null zurück
					// und der Umsatz wird wie bisher ohne Kostenstelle zugeordnet.
					// Die Ermittlung steht im try: auch ein Fehler dabei darf nur
					// diese eine Zuordnung kosten, nicht den ganzen Import.
					try {
						$allocations = $this->costCenterDefaults?->fullAllocations(
							$userId,
							$rule->getDefaultsList(),
							$accountId,
							abs((int)$tx->getAmountCents()),
						);
						// Als abgegrenzter Teilschritt: scheitert die Zuordnung mittendrin, bleibt
						// nichts von ihr stehen (kein Buchungssatz ohne zugeordneten Umsatz).
						$this->transaction->runIsolated(fn () => $this->bookingService->assign($tx, $accountId, $allocations));
						$autoAssigned++;
					} catch (\Throwable) {
						// Regel ins Leere (gelöschtes Gegenkonto) oder Jahr bereits
						// abgeschlossen – die Buchung bleibt unzugeordnet. Beim
						// Import per Hand fällt das in der Liste auf; ein
						// unbeaufsichtigter Lauf (Wachordner) muss es dagegen
						// melden, sonst bleibt es unbemerkt liegen.
						$ruleFailed++;
					}
				}
			}
		}

		return [
			'total' => count($rows),
			'new' => count($new),
			'duplicate' => count($rows) - count($new),
			'existingBookings' => $existingBookings,
			'autoAssigned' => $autoAssigned,
			'ruleFailed' => $ruleFailed,
			'sepaReturnsDetected' => $sepaReturnsDetected,
			'format' => $source,
		];
	}

	/**
	 * Teilt geparste Zeilen in neue und bereits vorhandene.
	 *
	 * Drei Dublettenquellen:
	 *  1. Hash gegen bereits importierte Bankbuchungen (und Dubletten in derselben Datei).
	 *  2. Datum (Buchungs- ODER Valutadatum) + Betrag + normalisierter Text gegen
	 *     bestehende Buchungen OHNE Bankbezug (XBUC-/manuell erfasst). So werden
	 *     Umsätze, die schon über einen XBUC-Import gebucht sind, nicht ein
	 *     zweites Mal angelegt (die Alt-Software nutzte teils das Valutadatum). Die
	 *     Normalisierung entfernt Trennzeichen/Groß-Kleinschreibung, sodass
	 *     "Empfänger: Verwendungszweck" (XBUC) und "Empfänger – Verwendungszweck"
	 *     (Bankzuordnung) als gleich gelten.
	 *  3. Derselbe weiche Schlüssel gegen bereits vorhandene BANKbuchungen. Nötig,
	 *     weil der Hash das eigene Konto enthält und die Quellen es unterschiedlich
	 *     schreiben: die CSV der Sparkasse führt dort oft nur eine Kontonummer,
	 *     CAMT.053 und FinTS immer die IBAN. Ohne diesen Schritt läge derselbe
	 *     Umsatz beim Wechsel des Exportformats doppelt in „Zuzuordnen".
	 *
	 * @param array<int, array<string,mixed>> $rows
	 * @return array{0: array<int, array<string,mixed>>, 1: array<int, array<string,mixed>>, 2: int}
	 *                                                                                               [neue Zeilen, Dubletten, davon bereits als Buchung vorhanden]
	 */
	private function splitNewAndDuplicate(string $userId, array $rows): array {
		$hashes = array_column($rows, 'hash');
		$existing = array_flip($this->txMapper->findExistingHashes($userId, $hashes));
		$bookingKeys = $this->existingBookingKeys($userId) + $this->existingBankKeys($userId);

		$new = [];
		$duplicate = [];
		$existingBookings = 0;
		$seen = [];
		foreach ($rows as $row) {
			$h = $row['hash'];
			if (isset($existing[$h]) || isset($seen[$h])) {
				$duplicate[] = $row;
				continue;
			}
			if ($this->matchesExistingBooking($row, $bookingKeys)) {
				$duplicate[] = $row;
				$existingBookings++;
				continue;
			}
			$seen[$h] = true;
			$new[] = $row;
		}
		return [$new, $duplicate, $existingBookings];
	}

	/**
	 * Dublettenschlüssel aller Buchungen ohne Bankbezug (XBUC/manuell):
	 * "datum|betragAbsCents|normalisierterText".
	 *
	 * @return array<string, true>
	 */
	private function existingBookingKeys(string $userId): array {
		$keys = [];
		foreach ($this->journalMapper->findManualBookingKeys($userId) as $k) {
			$key = $this->normalizer->softKey($k['date'], (int)$k['amount'], $k['description']);
			if ($key !== null) {
				$keys[$key] = true;
			}
		}
		return $keys;
	}

	/**
	 * Dieselben Schlüssel für bereits importierte Bankbuchungen – der
	 * quellenübergreifende Schutz aus Punkt 3 in {@see splitNewAndDuplicate()}.
	 *
	 * Buchungs- und Valutadatum werden beide eingetragen: welches von beiden ein
	 * Format als "Buchungstag" ausgibt, ist nicht einheitlich.
	 *
	 * @return array<string, true>
	 */
	private function existingBankKeys(string $userId): array {
		$keys = [];
		foreach ($this->txMapper->findDedupKeys($userId) as $k) {
			foreach ([$k['date'], $k['valueDate']] as $date) {
				if (!is_string($date) || $date === '') {
					continue;
				}
				$key = $this->normalizer->softKey($date, $k['amount'], $k['text']);
				if ($key !== null) {
					$keys[$key] = true;
				}
			}
		}
		return $keys;
	}

	/**
	 * Prüft, ob eine gelesene Zeile bereits als Buchung ohne Bankbezug oder als
	 * Bankbuchung existiert (Betrag + normalisierter Text gegen die Schlüssel
	 * aus {@see existingBookingKeys()} und {@see existingBankKeys()}).
	 *
	 * Datumsseitig wird sowohl das Buchungs- ALS AUCH das Valutadatum geprüft:
	 * die Alt-Software (xbuc-Export) hat teils das Valutadatum als Buchungsdatum
	 * gespeichert, sodass ein Abgleich nur über das Buchungsdatum fehlschlüge.
	 * Ohne aussagekräftigen Text findet kein Abgleich statt. Welche Texte
	 * geprüft werden, legt {@see RowNormalizer::matchTexts()} fest.
	 *
	 * @param array<string,mixed> $row
	 * @param array<string, true> $bookingKeys
	 */
	private function matchesExistingBooking(array $row, array $bookingKeys): bool {
		$amount = (int)$row['amountCents'];
		foreach ($this->normalizer->matchTexts($row) as $text) {
			foreach ([$row['bookingDate'] ?? null, $row['valueDate'] ?? null] as $date) {
				if (!is_string($date) || $date === '') {
					continue;
				}
				$key = $this->normalizer->softKey($date, $amount, $text);
				if ($key !== null && isset($bookingKeys[$key])) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function buildEntity(string $userId, array $row): BankTransaction {
		$tx = new BankTransaction();
		$tx->setUserId($userId);
		$tx->setBookingDate($row['bookingDate']);
		$tx->setValueDate($row['valueDate']);
		$tx->setAmountCents($row['amountCents']);
		// Liefert der Auszug keine Währung, gilt die Vereinswährung (#202).
		$tx->setCurrency($row['currency'] ?? $this->currency->code());
		$tx->setBookingText($row['bookingText']);
		$tx->setPurpose($row['purpose']);
		$tx->setCounterparty($row['counterparty']);
		$tx->setCounterpartyIban($row['counterpartyIban']);
		$tx->setCounterpartyBic($row['counterpartyBic']);
		$tx->setOwnAccount($row['ownAccount']);
		$tx->setHash($row['hash']);
		$tx->setStatus('unassigned');
		return $tx;
	}

	/**
	 * Bucht einen Zahlungseingang selbst auf die Rechnung, wenn der Treffer
	 * eindeutig ist (siehe {@see InvoiceMatchingService::autoMatch()}). Scheitert
	 * die Buchung, etwa in einem abgeschlossenen Geschäftsjahr, bleibt der Umsatz
	 * unzugeordnet und taucht mit dem Vorschlag in „Zuzuordnen" auf.
	 */
	private function assignToInvoice(BankTransaction $tx): bool {
		if ($this->invoiceMatching === null || $this->invoicePayments === null) {
			return false;
		}
		if ($this->invoiceSettings !== null && !$this->invoiceSettings->autoAssign()) {
			return false;
		}
		try {
			$match = $this->invoiceMatching->autoMatch($tx);
		} catch (\Throwable) {
			return false;
		}
		if ($match === null) {
			return false;
		}
		try {
			// Als abgegrenzter Teilschritt: die Zahlung besteht aus mehreren Schreibvorgängen
			// (Buchung, Umsatz, Rabattbuchung, Zahlungszeile). Scheitert einer, bleibt keiner
			// stehen – sonst wäre der Umsatz „zugeordnet“, die Rechnung aber weiter offen.
			// Auf einer Kopie: die Buchung schreibt ihren Stand in die Entity, und nach einem
			// zurückgerollten Versuch sollen die Regeln den Umsatz so sehen, wie er in der Datenbank steht.
			$attempt = clone $tx;
			$payments = $this->invoicePayments;
			$this->transaction->runIsolated(static fn () => $payments->payFromBankTransaction($attempt, $match['invoiceId']));
			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	/**
	 * Teilt einen Umsatz nach einer Regel mit festen Anteilen auf (Issue #163).
	 *
	 * false, wenn der Umsatz kleiner ist als die Anteile zusammen oder das
	 * Buchen scheitert – dann bleibt er unzugeordnet und zählt als
	 * gescheiterte Regel. Kostenstellen je Teil wie bei der einfachen Regel:
	 * nicht anwendbar heißt ohne.
	 */
	private function assignSplit(string $userId, BankTransaction $tx, Rule $rule): bool {
		$split = RuleSplit::parts($rule, (int)$tx->getAmountCents());
		if ($split === null) {
			return false;
		}
		try {
			$parts = [];
			foreach ($split as $p) {
				$part = ['accountId' => $p['accountId'], 'amountCents' => $p['amountCents']];
				$allocations = $this->costCenterDefaults?->fullAllocations($userId, $p['defaults'], $p['accountId'], $p['amountCents']);
				if ($allocations !== null) {
					$part['allocations'] = $allocations;
				}
				$parts[] = $part;
			}
			// Als abgegrenzter Teilschritt, siehe die einfache Regel in doCommit().
			$this->transaction->runIsolated(fn () => $this->bookingService->assignParts($tx, $parts));
			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	/**
	 * @param Rule[] $rules nach Priorität sortiert
	 */
	private function matchRule(BankTransaction $tx, array $rules): ?Rule {
		foreach ($rules as $rule) {
			$haystack = match ($rule->getMatchField()) {
				'counterparty' => $tx->getCounterparty(),
				'purpose' => $tx->getPurpose(),
				'iban' => $tx->getCounterpartyIban(),
				default => null,
			};
			if ($haystack === null || $haystack === '') {
				continue;
			}
			if (mb_stripos($haystack, $rule->getMatchValue()) !== false) {
				return $rule;
			}
		}
		return null;
	}
}
