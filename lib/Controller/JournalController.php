<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\AccountStatementService;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\CostCenter\AllocationRules;
use OCA\Vereinsbuchhaltung\Service\CostCenter\LineAllocationWriter;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCA\Vereinsbuchhaltung\Service\LedgerAggregator;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

class JournalController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private JournalMapper $journalMapper,
		private JournalLineMapper $lineMapper,
		private AccountMapper $accountMapper,
		private BankTransactionMapper $txMapper,
		private PeriodService $periods,
		private JournalService $journalService,
		private AccountStatementService $statements,
		private IL10N $l10n,
		private ClubCurrency $currency,
		private CostCenterSettings $costCenterSettings,
		private LineAllocationWriter $allocations,
		private RequiredDimensionGuard $requiredDimensions,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(int $limit = 10000, int $offset = 0, ?int $period = null): DataResponse {
		$userId = $this->userId();
		[$from, $to] = $this->periods->range($userId, $period);
		$journals = $this->journalMapper->findAll($userId, $limit, $offset, $from, $to);
		// Zeilen aller Buchungen in einem Rutsch statt einer Abfrage je Buchung –
		// bei mehreren tausend Buchungen ist das der Unterschied zwischen zwei
		// und zweitausend Datenbankabfragen pro Aufruf.
		$linesByJournal = $this->lineMapper->findByJournals(array_map(
			static fn ($journal): int => $journal->getId(),
			$journals,
		));
		// Kostenstellen an der Buchungszeile (Issue #7): nur bei eingeschaltetem
		// Modul trägt jede Zeile `allocations`. Ausgeschaltet bleibt die Antwort
		// zeichengleich zum Stand davor, ohne zusätzliche Abfrage.
		$allocations = $this->costCenterSettings->isEnabled()
			? $this->allocations->forJournals(array_keys($linesByJournal))
			: null;
		$out = [];
		foreach ($journals as $journal) {
			$lines = $linesByJournal[$journal->getId()] ?? [];
			if ($allocations !== null) {
				$lines = array_map(
					static fn ($line): array => $line->jsonSerialize() + ['allocations' => $allocations[$line->getId()] ?? []],
					$lines,
				);
			}
			$out[] = [
				'journal' => $journal,
				'lines' => $lines,
			];
		}
		return new DataResponse($out);
	}

	/**
	 * Saldenliste je Konto, gruppierbar nach Kategorie.
	 */
	#[NoAdminRequired]
	public function balances(?int $period = null): DataResponse {
		$userId = $this->userId();
		[$from, $to] = $this->periods->range($userId, $period);
		$accounts = $this->accountMapper->findAll($userId);

		// Bewegungssummen (Erfolgskonten = Jahr; ohne Jahr = alles).
		$moveSums = $this->lineMapper->sumByAccount($userId, $from, $to);
		// Bestandssummen (Bestandskonten = kumulativ bis Jahresende = Kontostand).
		$balSums = $from !== null ? $this->lineMapper->sumByAccount($userId, null, $to) : $moveSums;

		$rows = [];
		foreach ($accounts as $account) {
			// Spalten Soll/Haben zeigen immer die Bewegung des Zeitraums; der
			// Saldo dagegen bei Geldkonten den Kontostand (siehe
			// LedgerAggregator::listBalance()).
			$movement = LedgerAggregator::movement($account, $moveSums);
			$rows[] = [
				'accountId' => $account->getId(),
				'number' => $account->getNumber(),
				'name' => $account->getName(),
				'type' => $account->getType(),
				'category' => $account->getCategory(),
				'debit' => $movement['debit'] / 100,
				'credit' => $movement['credit'] / 100,
				'balance' => LedgerAggregator::listBalance($account, $moveSums, $balSums) / 100,
			];
		}

		// Ergebnis aus den Bewegungen des Zeitraums. Damit gilt: Änderung des
		// Vermögens (Bank/Kasse) = Ergebnis. Ohne Eröffnungsbuchungen: die
		// Kontozeilen oben zeigen einen Anfangsbestand, ein Umsatz ist er
		// nicht (#393).
		$result = LedgerAggregator::incomeExpense($accounts, $this->lineMapper->sumResultByAccount($userId, $from, $to));

		// --- Bank-Abstimmung ---------------------------------------------
		// Kontostand = kumulativer Saldo (inkl. Eröffnung) bis Jahresende.
		// "Offen" = Summe noch nicht zugeordneter CSV-Bankumsätze (nur Standard-Bankkonto).
		$openUnassigned = $this->txMapper->sumAmount($userId, 'unassigned');
		$defaultBankId = null;
		foreach ($accounts as $account) {
			if ($account->getIsBank()) {
				$defaultBankId = $account->getId();
				break;
			}
		}

		$bankReconciliation = [];
		foreach ($accounts as $account) {
			if (!$account->getIsBank()) {
				continue;
			}
			$id = $account->getId();
			$open = ($id === $defaultBankId) ? $openUnassigned : 0;
			$bankReconciliation[] = [
				'accountId' => $id,
				'number' => $account->getNumber(),
				'name' => $account->getName(),
				'balance' => LedgerAggregator::stock($account, $balSums) / 100,
				'open' => $open / 100,
				'countInTotal' => $account->countsInCashTotal(),
			];
		}

		// Geldbestand für die Kopfzeile: eine Zahl über alle dafür angehakten
		// Geldkonten. Sie stand dort bis 0.30.0 nur für das erste Geldkonto
		// nach Kontonummer – bei Kasse (1000) und Bankkonto (1200) also
		// ausgerechnet für die Barkasse (Issue #31). `open` ist hier die
		// gesamte noch nicht zugeordnete Summe, nicht der Anteil eines
		// einzelnen Kontos: zugeordnet wird sie ohnehin über alle Konten
		// hinweg.
		$cash = LedgerAggregator::cashTotal($accounts, $balSums);

		return new DataResponse([
			'periodId' => $period,
			'accounts' => $rows,
			'totals' => [
				'income' => $result['incomeCents'] / 100,
				'expense' => $result['expenseCents'] / 100,
				'result' => $result['resultCents'] / 100,
			],
			'bankReconciliation' => $bankReconciliation,
			'bankTotal' => [
				'balance' => $cash['cents'] / 100,
				'count' => $cash['count'],
				// Summe über alle Geldkonten – die Zeile unter der
				// Geldkonten-Tabelle. Weicht sie vom Geldbestand ab, ist
				// mindestens ein Konto abgewählt.
				'allBalance' => $cash['allCents'] / 100,
				'allCount' => $cash['allCount'],
				'open' => $openUnassigned / 100,
			],
		]);
	}

	/**
	 * Prüft die gemeinsamen Eingaben von {@see create()} und {@see update()}.
	 *
	 * Wichtig sind vor allem Datum und Kontoexistenz: ohne diese Prüfung landen
	 * Buchungszeilen mit einer account_id, zu der es kein Konto gibt (die Zeile
	 * taucht dann in keiner Auswertung mehr auf), bzw. Buchungen mit einem
	 * Datum, aus dem sich kein Geschäftsjahr ableiten lässt – dann greift auch
	 * die Festschreibungsprüfung nicht mehr.
	 *
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function validateBooking(string $date, int $cents, int $debitAccountId, int $creditAccountId): ?string {
		$error = $this->validateDate($date);
		if ($error !== null) {
			return $error;
		}
		if ($cents <= 0) {
			return $this->l10n->t('Betrag muss größer als 0 sein');
		}
		if ($debitAccountId === $creditAccountId) {
			return $this->l10n->t('Soll- und Habenkonto müssen unterschiedlich sein');
		}
		$userId = $this->userId();
		foreach ([$this->l10n->t('Sollkonto') => $debitAccountId, $this->l10n->t('Habenkonto') => $creditAccountId] as $label => $accountId) {
			try {
				$this->accountMapper->find($accountId, $userId);
			} catch (DoesNotExistException) {
				return $this->l10n->t('%s nicht gefunden.', [$label]);
			}
		}
		return null;
	}

	/** @return string|null Fehlermeldung oder null */
	private function validateDate(string $date): ?string {
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			return $this->l10n->t('Ungültiges Datum (erwartet wird JJJJ-MM-TT).');
		}
		[$y, $m, $d] = array_map('intval', explode('-', $date));
		if (!checkdate($m, $d, $y)) {
			return $this->l10n->t('Dieses Datum gibt es nicht.');
		}
		// Nicht nur Kosmetik: zu einem Datum weit außerhalb legt der
		// PeriodService die fehlenden Geschäftsjahre an. Ein Zahlendreher
		// (1025 statt 2025) erzeugte sonst reihenweise Zeiträume, bevor ihn
		// jemand bemerkt.
		if ($y < 2000 || $y > 2099) {
			return $this->l10n->t('Das Buchungsdatum muss zwischen 2000 und 2099 liegen.');
		}
		return null;
	}

	/**
	 * Wandelt die Zeilen einer Splittbuchung aus der Anfrage in die interne
	 * Form um und prüft sie – das Gegenstück zu {@see validateBooking()} für
	 * den mehrzeiligen Fall.
	 *
	 * Die Kontoexistenz wird hier genauso geprüft wie dort und aus demselben
	 * Grund: eine Zeile mit unbekannter account_id taucht in keiner Auswertung
	 * mehr auf.
	 *
	 * @param array $raw Zeilen aus der Anfrage: [{accountId, debit, credit}, …], Beträge in Euro
	 * @param array<int, array{accountId:int, debitCents:int, creditCents:int}> $lines
	 *                                                                                 Ausgabe: die geprüften Zeilen in Cent (bei einem Fehler die bis
	 *                                                                                 dahin umgewandelten – der Aufrufer wertet sie dann nicht aus)
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function parseLines(array $raw, array &$lines, ?int $journalId = null): ?string {
		$lines = [];
		foreach ($raw as $entry) {
			if (!is_array($entry)) {
				return $this->l10n->t('Ungültige Buchungszeile.');
			}
			// Erst je Zeile auf Cent runden, dann summieren lassen: prüfte man
			// die Summen in Euro, gingen sie bei krummen Beträgen (z.B. 33,33 +
			// 33,33 + 33,34) um einen Cent auseinander.
			$line = [
				'accountId' => (int)($entry['accountId'] ?? 0),
				'debitCents' => (int)round(((float)($entry['debit'] ?? 0)) * 100),
				'creditCents' => (int)round(((float)($entry['credit'] ?? 0)) * 100),
			];
			// Verteilung auf Kostenstellen (Issue #7). Fehlt der Schlüssel, bleibt
			// er auch hier weg: das heißt "nichts gesagt", nicht "keine".
			$allocations = AllocationRules::parseEuro($entry);
			if ($allocations !== null) {
				$line['allocations'] = $allocations;
			}
			$lines[] = $line;
		}
		$error = JournalService::validateLines($lines);
		if ($error !== null) {
			return $this->translateLineError($error);
		}
		$userId = $this->userId();
		foreach ($lines as $line) {
			try {
				$this->accountMapper->find($line['accountId'], $userId);
			} catch (DoesNotExistException) {
				return $this->l10n->t('Ein Konto der Buchung wurde nicht gefunden.');
			}
		}
		// Beim Ändern zählt der bisherige Stand mit: eine inzwischen deaktivierte
		// Kostenstelle bleibt an ihrer Zeile gültig.
		$snapshot = $journalId !== null ? $this->allocations->snapshot($journalId) : [];
		return $this->allocations->check($userId, $lines, $snapshot);
	}

	/**
	 * Übersetzt einen Fehlercode aus {@see JournalService::validateLines()}
	 * in eine Nutzermeldung (Duplikat der gleichnamigen privaten Methode in
	 * JournalService - der Code ist dort ebenfalls static/testgebunden und
	 * kann nicht öffentlich gemacht werden, ohne die Kapselung aufzugeben).
	 *
	 * @param array{code:string, params?:array<string,int>} $error
	 */
	private function translateLineError(array $error): string {
		$params = $error['params'] ?? [];
		return match ($error['code']) {
			'too_few_lines' => $this->l10n->t('Eine Buchung braucht mindestens zwei Zeilen (Soll und Haben).'),
			'too_many_lines' => $this->l10n->t('Eine Buchung darf höchstens %d Zeilen haben.', [$params['max']]),
			'negative_amount' => $this->l10n->t('Beträge müssen positiv sein.'),
			'both_sides' => $this->l10n->t('Eine Buchungszeile steht entweder im Soll oder im Haben, nicht in beidem.'),
			'zero_amount' => $this->l10n->t('Jede Buchungszeile braucht einen Betrag größer als 0.'),
			'missing_account' => $this->l10n->t('Jede Buchungszeile braucht ein Konto.'),
			'duplicate_account' => $this->l10n->t('Jedes Konto darf in einer Buchung nur einmal vorkommen.'),
			'unbalanced' => $this->l10n->t(
				'Soll und Haben sind nicht ausgeglichen (%s gegen %s).',
				[
					$this->currency->format((int)$params['debit']),
					$this->currency->format((int)$params['credit']),
				],
			),
			'zero_total' => $this->l10n->t('Betrag muss größer als 0 sein'),
			default => $error['code'],
		};
	}

	/**
	 * Buchungssatz anlegen – "Soll an Haben" oder, mit $lines, als
	 * Splittbuchung über mehrere Konten.
	 *
	 * @param array $lines Zeilen einer Splittbuchung: [{accountId, debit, credit}, …]
	 *                     mit Beträgen in Euro. Ist der Parameter gesetzt, beschreiben die
	 *                     Zeilen die Buchung vollständig und $debitAccountId/$creditAccountId/
	 *                     $amount werden nicht ausgewertet.
	 * @param mixed $proposalId Buchungsvorschlag (#321), den diese Buchung
	 *                          erfüllt; er wird in derselben Transaktion als gebucht markiert.
	 *                          Ungetypt: als int castete Nextcloud "5abc" still zu 5 und true zu 1.
	 *                          Erlaubt ist eine positive ganze Zahl, auch als Ziffernfolge.
	 * @param mixed $proposalVersion Stand des Vorschlags, den der Buchhalter vor sich hatte
	 *                               (`updatedAt` aus GET /proposals). Weicht er ab, wurde der Vorschlag
	 *                               inzwischen ersetzt: 409, nichts gebucht. Ohne ihn wird der Stand nicht geprüft.
	 */
	#[NoAdminRequired]
	public function create(string $date, string $description, int $debitAccountId = 0, int $creditAccountId = 0, float $amount = 0, ?string $documentRef = null, array $lines = [], mixed $proposalId = null, mixed $proposalVersion = null): DataResponse {
		if (is_string($proposalId) && preg_match('/^\d{1,18}\z/D', $proposalId) === 1) {
			$proposalId = (int)$proposalId;
		}
		if ($proposalId !== null && (!is_int($proposalId) || $proposalId < 1)) {
			return new DataResponse(['message' => $this->l10n->t('Ungültige Vorschlagskennung.')], Http::STATUS_BAD_REQUEST);
		}
		if ($proposalVersion !== null && ($proposalId === null || !is_string($proposalVersion))) {
			return new DataResponse(['message' => $this->l10n->t('Ungültiger Stand eines Vorschlags.')], Http::STATUS_BAD_REQUEST);
		}
		[$error, $bookingLines] = $this->prepareLines($date, $debitAccountId, $creditAccountId, $amount, $lines);
		if ($error !== null) {
			return new DataResponse(['message' => $error], Http::STATUS_BAD_REQUEST);
		}
		// Der Buchungsdialog ist Handeingabe: mit „Pflichtangaben erzwingen“
		// (Issue #429) braucht jede Zeile die Pflicht-Dimensionen ihres Kontos.
		try {
			$this->requiredDimensions->assert($this->userId(), RequiredDimensionGuard::journalLines($bookingLines, false));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		try {
			$journal = $this->journalService->createBookingLines($this->userId(), $date, $description, $documentRef, $bookingLines, null, true, $proposalId, $proposalVersion);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			// Ungültiger Vorschlag (#321); die Zeilen hat prepareLines() schon geprüft.
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse($journal, Http::STATUS_CREATED);
	}

	/**
	 * @param array $lines siehe {@see create()}; aus einer zweizeiligen Buchung
	 *                     kann dabei eine Splittbuchung werden und umgekehrt.
	 */
	#[NoAdminRequired]
	public function update(int $id, string $date, string $description, int $debitAccountId = 0, int $creditAccountId = 0, float $amount = 0, ?string $documentRef = null, ?string $updatedAt = null, array $lines = []): DataResponse {
		[$error, $bookingLines] = $this->prepareLines($date, $debitAccountId, $creditAccountId, $amount, $lines, $id);
		if ($error !== null) {
			return new DataResponse(['message' => $error], Http::STATUS_BAD_REQUEST);
		}
		try {
			$this->requiredDimensions->assert($this->userId(), RequiredDimensionGuard::journalLines($bookingLines, true));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		try {
			$journal = $this->journalService->updateBookingLines($id, $this->userId(), $date, $description, $documentRef, $bookingLines, $updatedAt);
			return new DataResponse($journal);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
	}

	/**
	 * Gemeinsame Eingangsprüfung von {@see create()} und {@see update()}: der
	 * zweizeilige und der mehrzeilige Fall münden beide in eine geprüfte
	 * Zeilenliste.
	 *
	 * @return array{0: ?string, 1: array<int, array{accountId:int, debitCents:int, creditCents:int}>}
	 *                                                                                                 Fehlermeldung (oder null) und die Zeilen
	 */
	private function prepareLines(string $date, int $debitAccountId, int $creditAccountId, float $amount, array $rawLines, ?int $journalId = null): array {
		if ($rawLines !== []) {
			// Vorbelegt, weil parseLines() bei einem Datumsfehler gar nicht
			// erst aufgerufen wird (?? kürzt ab) und $lines dann ungesetzt bliebe.
			$lines = [];
			$error = $this->validateDate($date) ?? $this->parseLines($rawLines, $lines, $journalId);
			return [$error, $lines];
		}
		$cents = (int)round($amount * 100);
		$error = $this->validateBooking($date, $cents, $debitAccountId, $creditAccountId);
		return [$error, JournalService::simpleLines($debitAccountId, $creditAccountId, $cents)];
	}

	/**
	 * Eine Seite einer Buchung auf ein anderes Konto umbuchen.
	 *
	 * Der Weg dorthin ist der Kontoauszug (Tab Konten): eine dort als falsch
	 * zugeordnet erkannte Buchung lässt sich an Ort und Stelle korrigieren,
	 * statt sie im Journal zu suchen und komplett neu zu erfassen.
	 */
	#[NoAdminRequired]
	public function reassign(int $id, int $fromAccountId, int $toAccountId, ?string $updatedAt = null): DataResponse {
		try {
			$journal = $this->journalService->reassignLine($id, $this->userId(), $fromAccountId, $toAccountId, $updatedAt);
			return new DataResponse($journal);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung oder Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Nur den Kommentar einer Buchung ändern – auch im abgeschlossenen
	 * Geschäftsjahr, siehe {@see JournalService::updateComment()}. Schreibrecht
	 * verlangt die PermissionMiddleware wie bei jedem nicht lesenden Aufruf.
	 */
	#[NoAdminRequired]
	public function comment(int $id, ?string $comment = null, ?string $updatedAt = null): DataResponse {
		try {
			$journal = $this->journalService->updateComment($id, $this->userId(), $comment, $updatedAt);
			return new DataResponse($journal);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$this->journalService->deleteBooking($id, $this->userId());
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Kontoauszug eines Kontos – optional inklusive aller Unterkonten.
	 */
	#[NoAdminRequired]
	public function byAccount(int $id, int $includeChildren = 1, ?int $period = null): DataResponse {
		try {
			return new DataResponse($this->statements->build($this->userId(), $id, (bool)$includeChildren, $period));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
