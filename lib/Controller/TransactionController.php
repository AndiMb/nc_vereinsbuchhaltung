<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\AllocationRules;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

class TransactionController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private BankTransactionMapper $txMapper,
		private BookingService $bookingService,
		private PeriodService $periods,
		private IL10N $l10n,
		private RequiredDimensionGuard $requiredDimensions,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(?string $status = null, int $limit = 10000, int $offset = 0): DataResponse {
		$items = $this->txMapper->findFiltered($this->userId(), $status, $limit, $offset);
		return new DataResponse($items);
	}

	/**
	 * Kennzahlen zu den bereits zugeordneten Umsätzen (Issue #255).
	 *
	 * „Zuzuordnen" lädt nur noch offene Umsätze; was die Oberfläche von den
	 * zugeordneten braucht, kommt hier verdichtet:
	 *  - history: je Zahlungspartner und Gegenkonto die Zahl der bisherigen
	 *    Zuordnungen (Grundlage der Vorschläge),
	 *  - progress: zugeordnet von allen Umsätzen (Fortschrittsbalken),
	 *  - byJournal: die Umsätze, aus denen Buchungen des Zeitraums entstanden
	 *    sind, je Journal-ID (für „Regel anlegen" im Journal).
	 */
	#[NoAdminRequired]
	public function context(?int $period = null): DataResponse {
		$userId = $this->userId();
		[$from, $to] = $this->periods->range($userId, $period);
		$counts = $this->txMapper->statusCounts($userId);

		$byJournal = [];
		foreach ($this->txMapper->findAssignedInRange($userId, $from, $to) as $tx) {
			$journalId = $tx->getJournalId();
			if ($journalId && $tx->getCounterparty() && $tx->getContraAccountId()) {
				$byJournal[$journalId] = $tx;
			}
		}

		return new DataResponse([
			'history' => $this->txMapper->counterpartyHistory($userId),
			'progress' => ['total' => $counts['total'], 'assigned' => $counts['assigned']],
			// Leer wäre in JSON ein Array statt eines Objekts.
			'byJournal' => $byJournal === [] ? new \stdClass() : $byJournal,
		]);
	}

	/**
	 * Ordnet einen Umsatz einem Gegenkonto zu – oder, mit $parts, aufgeteilt
	 * mehreren.
	 *
	 * @param array $parts Aufteilung: [{accountId, amount}, …] mit Beträgen in
	 *                     Euro. Ist der Parameter gesetzt, wird $contraAccountId nicht
	 *                     ausgewertet; die Summe der Teile muss den Umsatz ergeben.
	 * @param mixed $proposalIds Buchungsvorschläge (#321), die diese Zuordnung
	 *                           erfüllt; sie werden in derselben Transaktion als gebucht markiert.
	 *                           Ungetypt, damit null „keine“ heißt und ein falscher Wert 400 statt 500 gibt.
	 * @param mixed $proposalVersions Stand je Vorschlag, den der Buchhalter vor sich hatte:
	 *                                Objekt `{"<id>": "<updatedAt aus GET /proposals>"}`, ein Eintrag je Kennung.
	 *                                Weicht einer ab, wurde der Vorschlag inzwischen ersetzt: 409, nichts
	 *                                gebucht. Ohne den Parameter wird der Stand nicht geprüft (etwa „Rückgängig“).
	 */
	#[NoAdminRequired]
	public function assign(int $id, int $contraAccountId = 0, array $parts = [], ?array $allocations = null, mixed $proposalIds = [], mixed $proposalVersions = null): DataResponse {
		try {
			$proposalIds = $this->proposalIds($proposalIds);
			$proposalVersions = $this->proposalVersions($proposalVersions, $proposalIds);
			$tx = $this->txMapper->find($id, $this->userId());
			// Zuordnen ist Handeingabe: mit „Pflichtangaben erzwingen“ (Issue #429)
			// muss jede Gegenzeile die Pflicht-Dimensionen ihres Kontos tragen.
			if ($parts === []) {
				$single = AllocationRules::parseEuro(['allocations' => $allocations]);
				$this->requiredDimensions->assert($this->userId(), [[
					'accountId' => $contraAccountId,
					'amountCents' => abs((int)$tx->getAmountCents()),
					'allocations' => $single ?? [],
				]]);
				$tx = $this->bookingService->assign($tx, $contraAccountId, $single, $proposalIds, $proposalVersions);
			} else {
				// Beträge kommen in Euro und werden je Teil einzeln auf Cent
				// gerundet – erst danach prüft validateParts() die Summe.
				$parsedParts = array_map(
					static function ($part): array {
						$parsed = [
							'accountId' => (int)($part['accountId'] ?? 0),
							'amountCents' => (int)round(((float)($part['amount'] ?? 0)) * 100),
						];
						// Verteilung des Teils auf Kostenstellen (Issue #7); fehlt der
						// Schlüssel, bleibt er weg.
						$partAllocations = AllocationRules::parseEuro($part);
						if ($partAllocations !== null) {
							$parsed['allocations'] = $partAllocations;
						}
						return $parsed;
					},
					array_values(array_filter($parts, 'is_array')),
				);
				// Negative Teile (Issue #442) prüft die Pflichtangabe mit ihrem Betrag ohne Vorzeichen.
				$this->requiredDimensions->assert($this->userId(), array_map(BookingService::unsignedPart(...), $parsedParts));
				$tx = $this->bookingService->assignParts($tx, $parsedParts, $proposalIds, $proposalVersions);
			}
			return new DataResponse($tx);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung oder Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Kennungen der Vorschläge: positive ganze Zahlen oder Ziffernfolgen (Formular-POST).
	 * Kein intval – das machte aus "5abc" eine 5 und aus true oder [9] eine 1.
	 *
	 * @return list<int>
	 * @throws \InvalidArgumentException bei allem anderen
	 */
	private function proposalIds(mixed $value): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value)) {
			throw new \InvalidArgumentException($this->l10n->t('Ungültige Vorschlagskennung.'));
		}
		$ids = [];
		foreach ($value as $id) {
			if (is_string($id) && preg_match('/^\d{1,18}\z/D', $id) === 1) {
				$id = (int)$id;
			}
			if (!is_int($id) || $id < 1) {
				throw new \InvalidArgumentException($this->l10n->t('Ungültige Vorschlagskennung.'));
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/**
	 * Stand je Vorschlag: Zuordnung Kennung → Zeichenkette. Ob jede Kennung
	 * genau einen Eintrag hat und das Format stimmt, prüft
	 * {@see \OCA\Vereinsbuchhaltung\Service\ProposalService::markBooked()}.
	 *
	 * @param list<int> $proposalIds
	 * @return array<int, string>|null
	 * @throws \InvalidArgumentException
	 */
	private function proposalVersions(mixed $value, array $proposalIds): ?array {
		if ($value === null) {
			return null;
		}
		$invalid = new \InvalidArgumentException($this->l10n->t('Ungültiger Stand eines Vorschlags.'));
		if ($proposalIds === [] || !is_array($value)) {
			throw $invalid;
		}
		$versions = [];
		foreach ($value as $id => $version) {
			if (!is_int($id) || !is_string($version)) {
				throw $invalid;
			}
			$versions[$id] = $version;
		}
		return $versions;
	}

	#[NoAdminRequired]
	public function unassign(int $id): DataResponse {
		try {
			$tx = $this->txMapper->find($id, $this->userId());
			$result = $this->bookingService->unassignWithProposals($tx);
			// reopenedProposalIds (#321): die Vorschläge, die mit der Buchung
			// wieder offen sind; „Rückgängig“ schickt sie bei der erneuten
			// Zuordnung mit. Die übrigen Schlüssel bleiben wie bisher.
			return new DataResponse([...$result['tx']->jsonSerialize(), 'reopenedProposalIds' => $result['reopenedProposalIds']]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
	}

	/**
	 * Löscht einen noch nicht zugeordneten Bankumsatz – etwa eine Dublette aus
	 * einem sich überschneidenden Kontoauszugs-Import, die der Dublettenabgleich
	 * nicht erkannt hat.
	 */
	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$tx = $this->txMapper->find($id, $this->userId());
			$this->bookingService->delete($tx);
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Buchung nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
