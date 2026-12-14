<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLine;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\CostCenter\LineAllocationWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Übersetzt zugeordnete Bankbuchungen in doppelte Buchungssätze (Soll/Haben).
 *
 * Vorzeichenlogik (Betrag der Bankbuchung):
 *  - Geldeingang  (Betrag > 0): Soll Bankkonto   / Haben Gegenkonto (Ertrag)
 *  - Geldausgang  (Betrag < 0): Soll Gegenkonto  / Haben Bankkonto  (Aufwand)
 *
 * Zuordnen und Aufheben laufen jeweils in einer Transaktion: Buchungssatz,
 * Zeilen und der Status der Bankbuchung ändern sich nur gemeinsam.
 *
 * Ein Umsatz kann auch auf mehrere Gegenkonten aufgeteilt werden
 * ({@see self::assignParts()}); an der Vorzeichenlogik ändert das nichts, es
 * treten dann nur mehrere Gegenkontozeilen an die Stelle der einen.
 */
class BookingService {

	public function __construct(
		private JournalMapper $journalMapper,
		private JournalLineMapper $lineMapper,
		private BankTransactionMapper $txMapper,
		private AccountService $accountService,
		private AttachmentStorageService $attachmentStorage,
		private PeriodService $periods,
		private AuditService $audit,
		private EntryNumberService $entryNumbers,
		private TransactionRunner $transaction,
		private IL10N $l10n,
		private ClubCurrency $currency,
		private ?InvoicePaymentLedger $invoicePayments = null,
		private ?ReimbursementPaymentReverter $reimbursementPayments = null,
		// Kostenstellen an der Buchungszeile (Issue #7); ohne den Schreiber
		// verhält sich der Dienst wie vor der Funktion.
		private ?LineAllocationWriter $allocations = null,
		// Buchungsvorschläge anderer Apps (#321): gebucht markieren und wieder
		// öffnen in derselben Transaktion wie die Buchung.
		private ?ProposalService $proposals = null,
		// Forderungen, die ein Buchungssatz bezahlt hat, sind mit ihm wieder offen.
		private ?ClaimPaymentReverter $claimPayments = null,
	) {
	}

	/**
	 * Ordnet eine Bankbuchung einem Gegenkonto zu und erzeugt den Buchungssatz.
	 *
	 * @param list<array{costCenterId:int, amountCents:int}>|null $allocations Verteilung des
	 *                                                                         Betrags auf Kostenstellen (Issue #7); null = nichts gesagt, eine bei erneuter
	 *                                                                         Zuordnung vorhandene Verteilung bleibt dann bei gleichem Konto erhalten
	 * @param list<int> $proposalIds Buchungsvorschläge (#321), die diese Zuordnung erfüllt
	 * @param array<mixed>|null $proposalVersions Stand je Vorschlag, siehe {@see self::assignParts()}
	 */
	public function assign(BankTransaction $tx, int $contraAccountId, ?array $allocations = null, array $proposalIds = [], ?array $proposalVersions = null): BankTransaction {
		$part = ['accountId' => $contraAccountId, 'amountCents' => abs($tx->getAmountCents())];
		if ($allocations !== null) {
			$part['allocations'] = $allocations;
		}
		return $this->assignParts($tx, [$part], $proposalIds, $proposalVersions);
	}

	/**
	 * Teilt eine Bankbuchung auf mehrere Gegenkonten auf – der allgemeine Fall
	 * hinter {@see self::assign()}, der Einzelfall ist eine Liste der Länge 1.
	 *
	 * Gedacht für den Umsatz, der mehreres zugleich enthält: eine Überweisung
	 * über Beitrag und Spende, eine Rechnung über zwei Kostenstellen. Die
	 * Geldkontoseite bleibt dabei eine Zeile über den vollen Betrag – nur die
	 * Gegenseite wird aufgeteilt.
	 *
	 * Ein Teil darf negativ sein (Issue #442): 100 € Ausgang = 120 € Einkauf
	 * und −20 € Pfand. Er wird auf der anderen Seite gebucht, siehe
	 * {@see self::unsignedPart()}; die Teile ergeben zusammen den Umsatz.
	 *
	 * @param array<int, array{accountId:int, amountCents:int, allocations?: list<array{costCenterId:int, amountCents:int}>}> $parts `allocations` verteilt den Teil auf Kostenstellen (Issue #7)
	 * @param list<int> $proposalIds Buchungsvorschläge (#321), die diese Zuordnung
	 *                               erfüllt; sie werden in derselben Transaktion als gebucht markiert
	 * @param array<mixed>|null $proposalVersions Stand je Vorschlag, den der Buchhalter vor sich
	 *                                            hatte; null = ohne Prüfung ({@see ProposalService::markBooked()})
	 * @throws \InvalidArgumentException wenn die Teile nicht den Umsatz ergeben
	 * @throws \OCA\Vereinsbuchhaltung\Exception\ConflictException wenn ein Vorschlag nicht mehr offen ist
	 */
	public function assignParts(BankTransaction $tx, array $parts, array $proposalIds = [], ?array $proposalVersions = null): BankTransaction {
		$error = self::validateParts($parts, abs($tx->getAmountCents()));
		if ($error !== null) {
			throw new \InvalidArgumentException($this->translatePartsError($error));
		}
		if ($proposalIds !== [] && $this->proposals === null) {
			throw new \LogicException('BookingService ohne ProposalService kann keine Vorschläge markieren.');
		}
		$run = fn (): BankTransaction => $this->transaction->run(fn (): BankTransaction => $this->doAssign($tx, $parts, $proposalIds, $proposalVersions));
		if ($this->transaction->isActive()) {
			return $run();
		}
		return $this->transaction->runWithRetry($run);
	}

	/**
	 * Prüft die Aufteilung eines Umsatzes, ohne die Datenbank zu berühren –
	 * nach dem Vorbild von {@see JournalService::validateLines()}.
	 *
	 * Der Rückgabewert ist bewusst ein Fehlercode statt eines fertigen
	 * deutschen Satzes: die Methode ist static und wird in
	 * {@see \OCA\Vereinsbuchhaltung\Tests\Unit\JournalSplitTest} direkt ohne
	 * Nextcloud-Umgebung aufgerufen, eine IL10N-Übersetzung darin ist also
	 * nicht möglich. {@see translatePartsError()} übersetzt den Code in eine
	 * Nutzermeldung.
	 *
	 * @param array<int, array{accountId:int, amountCents:int}> $parts
	 * @param int $totalCents Betrag des Umsatzes (ohne Vorzeichen); die Teile
	 *                        tragen ihr Vorzeichen und ergeben zusammen diesen Betrag
	 * @return array{code:string, params?:array<string,int>}|null Fehlercode oder null, wenn die Aufteilung aufgeht
	 */
	public static function validateParts(array $parts, int $totalCents): ?array {
		if ($totalCents <= 0) {
			// Ohne diesen Fall liefe der Nutzer in die irreführende Meldung
			// „Teilbetrag muss größer als 0 sein" für einen Umsatz, an dem
			// nichts aufzuteilen ist.
			return ['code' => 'zero_total'];
		}
		if ($parts === []) {
			return ['code' => 'missing_contra'];
		}
		if (count($parts) > JournalService::MAX_LINES - 1) {
			return ['code' => 'too_many_parts', 'params' => ['max' => JournalService::MAX_LINES - 1]];
		}
		$sum = 0;
		$seen = [];
		foreach ($parts as $part) {
			$accountId = $part['accountId'] ?? 0;
			$amount = $part['amountCents'] ?? 0;
			if ($accountId <= 0) {
				return ['code' => 'missing_account'];
			}
			if ($amount === 0) {
				return ['code' => 'zero_amount'];
			}
			if (isset($seen[$accountId])) {
				return ['code' => 'duplicate_account'];
			}
			$seen[$accountId] = true;
			$sum += $amount;
		}
		if ($sum !== $totalCents) {
			return [
				'code' => $sum < $totalCents ? 'too_little' : 'too_much',
				'params' => ['sum' => $sum, 'total' => $totalCents, 'diff' => abs($totalCents - $sum)],
			];
		}
		return null;
	}

	/**
	 * Übersetzt einen Fehlercode aus {@see validateParts()} in eine Nutzermeldung.
	 *
	 * @param array{code:string, params?:array<string,int>} $error
	 */
	private function translatePartsError(array $error): string {
		$params = $error['params'] ?? [];
		return match ($error['code']) {
			'zero_total' => $this->l10n->t('Ein Umsatz über %s lässt sich nicht zuordnen.', [$this->currency->withSymbol('0')]),
			'missing_contra' => $this->l10n->t('Es fehlt das Gegenkonto.'),
			'too_many_parts' => $this->l10n->t('Ein Umsatz lässt sich auf höchstens %d Konten aufteilen.', [$params['max']]),
			'missing_account' => $this->l10n->t('Jeder Teilbetrag braucht ein Konto.'),
			'zero_amount' => $this->l10n->t('Kein Teilbetrag darf 0 sein.'),
			'duplicate_account' => $this->l10n->t('Jedes Konto darf in der Aufteilung nur einmal vorkommen.'),
			'too_little' => $this->l10n->t(
				'Die Aufteilung ergibt %1$s statt %2$s – es fehlen noch %3$s.',
				[
					$this->currency->format((int)$params['sum']),
					$this->currency->format((int)$params['total']),
					$this->currency->format((int)$params['diff']),
				],
			),
			'too_much' => $this->l10n->t(
				'Die Aufteilung ergibt %1$s statt %2$s – das sind %3$s zu viel.',
				[
					$this->currency->format((int)$params['sum']),
					$this->currency->format((int)$params['total']),
					$this->currency->format((int)$params['diff']),
				],
			),
			default => $error['code'],
		};
	}

	/**
	 * @param array<int, array{accountId:int, amountCents:int}> $parts bereits geprüft
	 * @param list<int> $proposalIds
	 * @param array<mixed>|null $proposalVersions
	 */
	private function doAssign(BankTransaction $tx, array $parts, array $proposalIds, ?array $proposalVersions): BankTransaction {
		$userId = $tx->getUserId();
		$this->periods->assertOpen($userId, (string)$tx->getBookingDate());
		// Gegenkonten validieren (gehören dem Nutzer)
		$contras = [];
		foreach ($parts as $part) {
			$unsigned = self::unsignedPart($part);
			$contras[] = [
				'account' => $this->accountService->find($part['accountId'], $userId),
				'amountCents' => $unsigned['amountCents'],
				'signedCents' => (int)$part['amountCents'],
				'reversed' => (int)$part['amountCents'] < 0,
				// null = der Aufrufer hat zu den Kostenstellen nichts gesagt.
				'allocations' => $unsigned['allocations'] ?? null,
			];
		}
		// Das Geldkonto folgt der IBAN aus dem Auszug, damit bei mehreren
		// Bankkonten auf dem richtigen gebucht wird. Ohne IBAN-Treffer bleibt es
		// beim ersten Bankkonto – siehe AccountService::resolveBankAccount().
		$bank = $this->accountService->resolveBankAccount($userId, $tx->getOwnAccount());

		// Bereits gebuchte Zuordnung zuerst zurücknehmen (Re-Assign). Die
		// Verteilung auf Kostenstellen des alten Buchungssatzes vorher
		// festhalten: bleibt das Gegenkonto, bleibt sie auch (Issue #7).
		$snapshot = [];
		$reopened = [];
		// Der Stand, auf dem diese Zuordnung beruht – siehe claimTransaction().
		$previousJournalId = $tx->getJournalId();
		if ($tx->getJournalId() !== null) {
			$snapshot = $this->allocations?->snapshot($tx->getJournalId()) ?? [];
			$reopened = $this->removeJournal($tx->getJournalId(), $userId);
		}
		// Neu-Zuordnung ohne eigene Vorschläge (#321): dieselbe Bankzeile, dasselbe
		// Geld - die Vorschläge der alten Buchung gehen an die neue über und
		// bleiben gebucht. Nennt der Aufrufer Vorschläge, ersetzen sie die alten.
		// Die übernommenen sind ohne Stand: der Buchhalter hat sie nicht vor sich gehabt.
		if ($proposalIds === []) {
			$proposalIds = $reopened;
			$proposalVersions = null;
		}

		$amount = $tx->getAmountCents();
		$abs = abs($amount);

		// Materialisiert den Zeitraum, falls es ihn noch nicht gibt – eine
		// Buchung ohne Geschäftsjahr darf es nicht geben.
		$period = $this->periods->forDateOrCreate($userId, (string)$tx->getBookingDate());

		$journal = new Journal();
		$journal->setUserId($userId);
		$journal->setDateWithPeriod((string)$tx->getBookingDate(), (int)$period->getId());
		$journal->setEntryNo($this->entryNumbers->next($userId, (int)$period->getId()));
		$journal->setDescription($this->buildDescription($tx));
		$journal->setBankTxId($tx->getId());
		$journal->setCreatedAt((new \DateTime())->format('Y-m-d H:i:s')); // UTC-Zeitstempel (#263)
		$journal = $this->journalMapper->insert($journal);
		$this->claimTransaction($tx, $previousJournalId, $journal->getId());

		// Geldeingang: Bank im Soll, die Gegenkonten im Haben – bei Ausgang
		// umgekehrt. Das Geldkonto bleibt eine Zeile über den vollen Betrag.
		// Ein negativer Teil (Issue #442) steht auf der Seite der Bank.
		$contraLines = [];
		foreach ($contras as $contra) {
			$onCredit = ($amount >= 0) !== $contra['reversed'];
			$contraLines[] = $onCredit
				? self::contraLine($contra, 0, $contra['amountCents'])
				: self::contraLine($contra, $contra['amountCents'], 0);
		}
		if ($amount >= 0) {
			$lines = [['accountId' => $bank->getId(), 'debitCents' => $abs, 'creditCents' => 0], ...$contraLines];
		} else {
			$lines = [...$contraLines, ['accountId' => $bank->getId(), 'debitCents' => 0, 'creditCents' => $abs]];
		}
		foreach ($lines as $line) {
			$this->addLine($journal->getId(), $line['accountId'], $line['debitCents'], $line['creditCents']);
		}
		$this->allocations?->apply($journal->getId(), $userId, $lines, $snapshot);

		// Bei einer Aufteilung bleibt contra_account_id leer: die Spalte fasst
		// nur ein Konto, und ein herausgegriffenes wäre irreführend. Maßgeblich
		// sind dann Status und journalId. Folge: ein aufgeteilter Umsatz liefert
		// keinen Lernwert für Vorschläge und Regeln – ein Vorschlag "Konto X"
		// wäre für ihn ja auch falsch.
		$isSplit = count($contras) > 1;
		$tx->setContraAccountId($isSplit ? null : $contras[0]['account']->getId());
		$tx->setJournalId($journal->getId());
		$tx->setStatus('assigned');
		$tx = $this->txMapper->update($tx);
		if ($proposalIds !== []) {
			// Erst jetzt: die Bankzeile zeigt auf die neue Buchung, und eine
			// Neu-Zuordnung hat die Vorschläge der alten in removeJournal()
			// schon wieder geöffnet. Scheitert das Markieren (auch die Prüfung
			// der Summe gegen die Bankzeile), rollt die ganze Zuordnung zurück.
			if ($this->proposals === null) {
				throw new \LogicException('BookingService ohne ProposalService kann keine Vorschläge markieren.');
			}
			$this->proposals->markBooked($userId, $proposalIds, $journal->getId(), $tx, $proposalVersions);
		}
		$this->audit->log($isSplit ? 'Umsatz aufgeteilt zugeordnet' : 'Umsatz zugeordnet', 'transaction', $tx->getId(), [
			'date' => $tx->getBookingDate(),
			'amount' => $tx->getAmountCents() / 100,
			'contra' => implode(', ', array_map(
				fn (array $c): string => $c['account']->getNumber() . ' ' . $c['account']->getName()
					. ($isSplit ? ' (' . $this->currency->format((int)$c['signedCents']) . ')' : ''),
				$contras,
			)),
		]);
		return $tx;
	}

	/**
	 * Hebt eine Zuordnung wieder auf und löscht den Buchungssatz.
	 */
	public function unassign(BankTransaction $tx): BankTransaction {
		return $this->unassignWithProposals($tx)['tx'];
	}

	/**
	 * Wie {@see self::unassign()}, nennt aber zusätzlich die Buchungsvorschläge
	 * (#321), die mit dem Buchungssatz wieder offen sind - damit „Rückgängig“
	 * sie bei der erneuten Zuordnung wieder mitschicken kann.
	 *
	 * @return array{tx: BankTransaction, reopenedProposalIds: list<int>}
	 */
	public function unassignWithProposals(BankTransaction $tx): array {
		return $this->transaction->run(function () use ($tx): array {
			$this->periods->assertOpen($tx->getUserId(), (string)$tx->getBookingDate());
			$reopened = [];
			if ($tx->getJournalId() !== null) {
				$previousJournalId = $tx->getJournalId();
				$reopened = $this->removeJournal($previousJournalId, $tx->getUserId());
				$this->claimTransaction($tx, $previousJournalId, null);
			}
			$tx->setContraAccountId(null);
			$tx->setJournalId(null);
			$tx->setStatus('unassigned');
			$tx = $this->txMapper->update($tx);
			$this->audit->log('Zuordnung entfernt', 'transaction', $tx->getId(), [
				'date' => $tx->getBookingDate(),
				'amount' => $tx->getAmountCents() / 100,
			]);
			return ['tx' => $tx, 'reopenedProposalIds' => $reopened];
		});
	}

	/**
	 * Löscht einen noch nicht zugeordneten Bankumsatz endgültig.
	 *
	 * Nur für 'unassigned' gedacht: eine bereits verbuchte Zuordnung hängt an
	 * einem Buchungssatz, der über {@see JournalService::deleteBooking()} oder
	 * {@see self::unassign()} verschwindet – der Umsatz selbst bleibt dabei
	 * bewusst erhalten (siehe dort). Gebraucht vor allem, um Dubletten aus
	 * einem sich überschneidenden Kontoauszugs-Import wieder loszuwerden, die
	 * der weiche Dublettenabgleich nicht erkannt hat.
	 */
	public function delete(BankTransaction $tx): void {
		$this->transaction->run(function () use ($tx): void {
			if ($tx->getStatus() !== 'unassigned' || $tx->getJournalId() !== null) {
				throw new \InvalidArgumentException($this->l10n->t('Ein bereits zugeordneter Umsatz kann nur über den Buchungssatz gelöscht werden.'));
			}
			$this->periods->assertOpen($tx->getUserId(), (string)$tx->getBookingDate());
			$this->txMapper->delete($tx);
			$this->audit->log('Umsatz gelöscht', 'transaction', $tx->getId(), [
				'date' => $tx->getBookingDate(),
				'amount' => $tx->getAmountCents() / 100,
				'counterparty' => $tx->getCounterparty(),
			]);
		});
	}

	/**
	 * Hängt den Umsatz in der Datenbank um – nur, wenn er dort noch an dem
	 * Buchungssatz hängt, den die (vor der Transaktion geladene) Entity zeigt.
	 * Hat inzwischen jemand anderes denselben Umsatz zugeordnet oder gelöst,
	 * bricht die Zuordnung ab und die Transaktion rollt die eben angelegte
	 * Buchung zurück – statt eine zweite Buchung für dieselbe Geldbewegung
	 * stehen zu lassen.
	 *
	 * @throws ConflictException wenn der Umsatz inzwischen anders zugeordnet ist
	 */
	private function claimTransaction(BankTransaction $tx, ?int $expectedJournalId, ?int $newJournalId): void {
		if (!$this->txMapper->switchJournal((int)$tx->getId(), (string)$tx->getUserId(), $expectedJournalId, $newJournalId)) {
			throw new ConflictException($this->l10n->t('Dieser Umsatz wurde inzwischen von jemand anderem zugeordnet oder geändert. Bitte laden Sie die Ansicht neu.'));
		}
	}

	/**
	 * Entfernt einen Buchungssatz samt Zeilen und Belegen und schließt die
	 * dadurch entstehende Lücke in der Buchungsnummerierung des Geschäftsjahres.
	 *
	 * @return list<int> Buchungsvorschläge (#321), die dadurch wieder offen sind
	 */
	private function removeJournal(int $journalId, string $userId): array {
		try {
			$journal = $this->journalMapper->find($journalId, $userId);
		} catch (DoesNotExistException) {
			// Schon gelöscht: es gibt nichts zurückzunehmen.
			return [];
		}
		// Jeder andere Fehler (Datenbank, Mehrfachtreffer) läuft weiter und rollt
		// die Transaktion des Aufrufers zurück. Als „gibt es nicht" verstanden,
		// stünde der Umsatz sonst als offen da, während die Buchung bliebe, oder
		// eine erneute Zuordnung buchte den Betrag doppelt (Review 2026-11-18).
		// Der Buchungssatz kann in einem anderen Geschäftsjahr liegen als der
		// Umsatz (das Datum lässt sich verschieben). Geprüft wird deshalb auch
		// sein eigenes Datum – sonst ließe sich über den Umsatz eine Buchung
		// in einem abgeschlossenen Jahr löschen und neu nummerieren (#297).
		$this->periods->assertOpen($userId, (string)$journal->getDate());
		$periodId = (int)$journal->getPeriodId();
		// Vorschläge, die diese Buchung erfüllt hat, sind wieder offen (#321).
		$reopened = $this->proposals?->reopenForJournal($userId, $journal->getId()) ?? [];
		// Lief eine Rechnungszahlung über diesen Buchungssatz, wird sie zurückgenommen.
		$companions = $this->invoicePayments?->revertForJournal($journal->getId()) ?? [];
		// Ebenso die Auszahlung einer Auslage; sie holt die Belege zurück, bevor sie mit der Buchung gehen.
		$this->reimbursementPayments?->revertForJournal($journal->getId());
		// Zuletzt die Forderungen, die dieser Buchungssatz bezahlt hat: sie sind wieder offen.
		$this->claimPayments?->revertForJournal($journal->getId());
		$this->attachmentStorage->deleteForJournal($journal->getId());
		$this->allocations?->deleteByJournal($journal->getId());
		$this->lineMapper->deleteByJournal($journal->getId());
		$this->journalMapper->delete($journal);
		$this->entryNumbers->renumberPeriod($userId, $periodId);
		// Die Rabatt-Begleitbuchung der Zahlung geht mit (#403).
		foreach ($companions as $companionId) {
			$reopened = [...$reopened, ...$this->removeJournal($companionId, $userId)];
		}
		return $reopened;
	}

	/**
	 * Ein Teil ohne Vorzeichen, wie er gebucht wird (Issue #442).
	 *
	 * Ein negativer Teil wird eine Zeile über den Betrag ohne Vorzeichen auf
	 * der anderen Seite. Seine Kostenstellen-Anteile kommen mit
	 * dem Vorzeichen des Teils und werden mit umgedreht – an der Buchungszeile
	 * sind sie wie überall positiv ({@see AllocationRules::validate()}). Auch
	 * die Pflichtprüfung ({@see RequiredDimensionGuard}) bekommt den Teil in
	 * dieser Form.
	 *
	 * @param array<string, mixed> $part `accountId`, `amountCents` mit Vorzeichen, optional `allocations`
	 * @return array<string, mixed> derselbe Teil, `amountCents` ohne Vorzeichen
	 */
	public static function unsignedPart(array $part): array {
		$amount = (int)($part['amountCents'] ?? 0);
		if ($amount >= 0) {
			return $part;
		}
		$part['amountCents'] = -$amount;
		if (is_array($part['allocations'] ?? null)) {
			$part['allocations'] = array_map(
				static fn (array $a): array => ['costCenterId' => (int)$a['costCenterId'], 'amountCents' => -(int)$a['amountCents']],
				$part['allocations'],
			);
		}
		return $part;
	}

	/**
	 * Gegenkontozeile in der Form, die {@see LineAllocationWriter::apply()}
	 * erwartet. Der Schlüssel `allocations` steht nur, wenn der Aufrufer eine
	 * Verteilung genannt hat – sein Fehlen heißt "nichts gesagt".
	 *
	 * @param array{account: \OCA\Vereinsbuchhaltung\Db\Account, amountCents:int, allocations: ?array} $contra
	 * @return array{accountId:int, debitCents:int, creditCents:int, allocations?: array}
	 */
	private static function contraLine(array $contra, int $debit, int $credit): array {
		$line = ['accountId' => $contra['account']->getId(), 'debitCents' => $debit, 'creditCents' => $credit];
		if ($contra['allocations'] !== null) {
			$line['allocations'] = $contra['allocations'];
		}
		return $line;
	}

	private function addLine(int $journalId, int $accountId, int $debit, int $credit): void {
		$line = new JournalLine();
		$line->setJournalId($journalId);
		$line->setAccountId($accountId);
		$line->setDebitCents($debit);
		$line->setCreditCents($credit);
		$this->lineMapper->insert($line);
	}

	private function buildDescription(BankTransaction $tx): string {
		$parts = array_filter([
			$tx->getCounterparty(),
			$tx->getPurpose(),
		]);
		$desc = implode(' – ', $parts);
		return mb_substr($desc !== '' ? $desc : 'Bankbuchung', 0, 255);
	}
}
