<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<OpenItem>
 */
class OpenItemMapper extends QBMapper {
	private ReadCache $readCache;

	public function __construct(IDBConnection $db, ?ReadCache $readCache = null) {
		parent::__construct($db, 'vbh_open_items', OpenItem::class);
		$this->readCache = $readCache ?? new ReadCache();
	}

	/**
	 * @param ?string $status nur Posten mit diesem Status (null = alle)
	 * @return OpenItem[]
	 */
	public function findAll(?string $status = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			// Beitragsfreie Perioden (0 €, siehe ClaimGenerationService) sind nur Buchführung des
			// Tageslaufs, keine Forderung, die jemand sehen oder bearbeiten müsste.
			->where($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('due_date', 'ASC')
			->addOrderBy('id', 'DESC');
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		return $this->findEntities($qb);
	}

	/**
	 * Zähler für die Filter-Chips der Offene-Posten-Sicht, direkt aus der Datenbank
	 * (Issue #255). Wie {@see findAll} ohne beitragsfreie Posten (0 €).
	 *
	 * @param string $today Stichtag `Y-m-d`; überfällig = offen und Fälligkeit davor
	 * @return array{open:int, overdue:int, paid:int, waived:int, cancelled:int, all:int}
	 */
	public function countsByStatus(string $today): array {
		$counts = ['open' => 0, 'overdue' => 0, 'paid' => 0, 'waived' => 0, 'cancelled' => 0, 'all' => 0];

		$qb = $this->db->getQueryBuilder();
		$qb->select('status')
			->selectAlias($qb->func()->count('*'), 'c')
			->from($this->getTableName())
			->where($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->groupBy('status');
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$n = (int)$row['c'];
			if (array_key_exists((string)$row['status'], $counts) && $row['status'] !== 'overdue' && $row['status'] !== 'all') {
				$counts[(string)$row['status']] = $n;
			}
			$counts['all'] += $n;
		}
		$result->closeCursor();

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'c'))
			->from($this->getTableName())
			->where($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->isNotNull('due_date'))
			->andWhere($qb->expr()->lt('due_date', $qb->createNamedParameter($today)));
		$result = $qb->executeQuery();
		$counts['overdue'] = (int)$result->fetchOne();
		$result->closeCursor();

		return $counts;
	}

	public function find(int $id): OpenItem {
		// Im Lese-Puffer zuerst unter den offenen Forderungen nachsehen (Sprungziele der Aufgabenliste).
		$cached = $this->readCache->byId('openItems.openClaims', fn () => $this->findOpenClaims(), $id);
		if ($cached instanceof OpenItem) {
			return $cached;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Mehrere offene Posten in einer Abfrage (Bankabgleich, Issue #105).
	 *
	 * @param list<int> $ids
	 * @return array<int,OpenItem> Posten-ID => Posten (fehlende IDs fehlen auch hier)
	 */
	public function findByIds(array $ids): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $item) {
				$found[(int)$item->getId()] = $item;
			}
		}
		return $found;
	}

	/**
	 * Löscht alle offenen Posten. Anders als die übrigen Tabellen trägt
	 * `vbh_open_items` keine `user_id` – die Liste gehört wie der restliche
	 * Datenbestand dem gemeinsamen Vereins-Nutzer, daher ohne Filter.
	 */
	public function deleteAll(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName());
		$qb->executeStatement();
	}

	/**
	 * Alle Forderungen im Sinne von Issue #68 (memberId+type gesetzt), für die
	 * „Offene-Posten-Sicht" (Spec §3.9, revisor+). Bewusst getrennt von
	 * findAll(): die alten Freitext-Posten (OpenItemService) sollen dort nicht
	 * mit auftauchen, und umgekehrt.
	 *
	 * @return OpenItem[]
	 */
	public function findClaims(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('member_id'))
			->andWhere($qb->expr()->isNotNull('type'))
			// Ohne beitragsfreie Perioden (0 €), siehe findAll().
			->andWhere($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('due_date', 'ASC')
			->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Posten, die diesen Buchungssatz als Zahlungsnachweis tragen – für die
	 * Rücknahme, wenn die Buchung verschwindet
	 * ({@see \OCA\Vereinsbuchhaltung\Service\ClaimPaymentReverter}).
	 *
	 * @return OpenItem[]
	 */
	public function findByPaidJournal(int $journalId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('paid_journal_id', $qb->createNamedParameter($journalId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Wie {@see findClaims()}, aber nur, was ein Lastschriftlauf noch bündeln
	 * könnte: offen, nicht storniert, mit Termin – dieselbe Auswahl wie
	 * {@see findClaimsDueOn()}, für alle Termine auf einmal. Der Filter läuft in
	 * SQL, weil sich die erledigten Forderungen über die Jahre ansammeln.
	 *
	 * @return OpenItem[]
	 */
	public function findClaimsAwaitingCollection(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('member_id'))
			->andWhere($qb->expr()->isNotNull('type'))
			->andWhere($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->isNull('cancelled_at'))
			->andWhere($qb->expr()->isNotNull('due_date'))
			->orderBy('due_date', 'ASC')
			->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Die Fälligkeitstage aller nicht stornierten Forderungen im Sinn von
	 * {@see findClaims()} zwischen `$from` und `$to` (beide inklusive) – der
	 * Zeitstrahl braucht nur die Tage, nicht die Forderungen.
	 *
	 * @return list<string> aufsteigend, ohne Doppelte
	 */
	public function claimDueDatesBetween(string $from, string $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('due_date')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('member_id'))
			->andWhere($qb->expr()->isNotNull('type'))
			->andWhere($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('cancelled_at'))
			->andWhere($qb->expr()->gte('due_date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('due_date', $qb->createNamedParameter($to)))
			->orderBy('due_date', 'ASC');
		$result = $qb->executeQuery();
		$dates = [];
		while (($date = $result->fetchOne()) !== false) {
			$dates[] = (string)$date;
		}
		$result->closeCursor();
		return $dates;
	}

	/**
	 * Welche der Mitglieder haben mindestens eine Forderung im Sinn von
	 * {@see findClaims()} (member_id und type gesetzt, Betrag über 0)? Nur die
	 * Mitglieds-IDs per DISTINCT, ohne {@see ReadCache} – für die Löschsperre.
	 *
	 * @param int[] $memberIds
	 * @return list<int>
	 */
	public function memberIdsWithClaims(array $memberIds): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('member_id')
				->from($this->getTableName())
				->where($qb->expr()->in('member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->isNotNull('type'))
				->andWhere($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
			$result = $qb->executeQuery();
			while (($memberId = $result->fetchOne()) !== false) {
				$found[] = (int)$memberId;
			}
			$result->closeCursor();
		}
		return $found;
	}

	/**
	 * Wie {@see findClaims()}, aber nur Forderungen im Zustand „offen“ nach
	 * {@see \OCA\Vereinsbuchhaltung\Service\ClaimStateResolver::resolve()}: weder
	 * storniert noch erledigt. Der Filter läuft in SQL – die Aufgabenliste
	 * braucht nur diese, und die erledigten sammeln sich über die Jahre an.
	 *
	 * Innerhalb eines {@see ReadCache::during()} nur einmal geladen.
	 *
	 * @return list<OpenItem>
	 */
	public function findOpenClaims(): array {
		return $this->readCache->entities('openItems.openClaims', function (): array {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->isNotNull('member_id'))
				->andWhere($qb->expr()->isNotNull('type'))
				->andWhere($qb->expr()->gt('amount_cents', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
				// Dieselben Bedingungen wie ClaimStateResolver::resolve() für STATE_OPEN.
				->andWhere($qb->expr()->isNull('cancelled_at'))
				->andWhere($qb->expr()->isNull('settled_at'))
				->andWhere($qb->expr()->orX(
					$qb->expr()->isNull('status'),
					$qb->expr()->notIn('status', $qb->createNamedParameter(['cancelled', 'paid', 'waived'], IQueryBuilder::PARAM_STR_ARRAY)),
				))
				->orderBy('due_date', 'ASC')
				->addOrderBy('id', 'DESC');
			return array_values($this->findEntities($qb));
		});
	}

	/**
	 * Noch nicht (voll) ausgeglichene Posten von Rechnungen, älteste zuerst.
	 * Grundlage des Bankabgleichs für Rechnungen.
	 *
	 * @return OpenItem[]
	 */
	public function findOpenInvoiceItems(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('invoice_id'))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->orderBy('due_date', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return OpenItem[] */
	public function findByMember(int $memberId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
			->orderBy('due_date', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return OpenItem[] */
	public function findByAssignment(int $assignmentId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('assignment_id', $qb->createNamedParameter($assignmentId, IQueryBuilder::PARAM_INT)))
			->orderBy('period_start', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Forderungen, deren Vorabinfo noch aussteht: offen, nicht storniert, mit
	 * Fälligkeitsdatum, `prenotified_at` noch NULL, fällig bis spätestens
	 * `$until` (Issue #70, D−14-Vorlauf). Die Prüfung, ob die Forderung
	 * überhaupt lastschriftfähig ist (Zahlungsart, Mandat), macht bewusst
	 * nicht diese Abfrage, sondern
	 * {@see \OCA\Vereinsbuchhaltung\Service\DirectDebitEligibilityResolver} -
	 * das braucht Zuweisung/Mandat, die diese Tabelle nicht kennt.
	 *
	 * @return OpenItem[]
	 */
	public function findClaimsAwaitingPrenotification(string $until): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('member_id'))
			->andWhere($qb->expr()->isNotNull('type'))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->isNull('cancelled_at'))
			->andWhere($qb->expr()->isNull('prenotified_at'))
			->andWhere($qb->expr()->isNotNull('due_date'))
			->andWhere($qb->expr()->lte('due_date', $qb->createNamedParameter($until)))
			->orderBy('due_date', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Vermerkt die Vorabinfo, aber nur, wenn sie noch nicht vermerkt ist
	 * (Issue #449): der Vermerk steht vor dem Versand und ist zugleich die
	 * Sperre gegen einen parallelen Lauf.
	 *
	 * @return bool true: dieser Lauf hat die Forderung für sich
	 */
	public function claimPrenotification(int $id, string $prenotifiedAt): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('prenotified_at', $qb->createNamedParameter($prenotifiedAt))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('prenotified_at'));
		return $qb->executeStatement() === 1;
	}

	/**
	 * Nimmt den Vermerk zurück, wenn die Mail nicht rausging – nur den eigenen
	 * (gleicher Zeitstempel), nie einen fremden.
	 */
	public function releasePrenotification(int $id, string $prenotifiedAt): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('prenotified_at', $qb->createNamedParameter(null))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('prenotified_at', $qb->createNamedParameter($prenotifiedAt)));
		$qb->executeStatement();
	}

	/**
	 * Alle (noch offenen, nicht stornierten) Forderungen mit Fälligkeit genau
	 * `$dueDate` – die „rein als Abfrage" gebündelte Sicht auf einen Lauf
	 * (Issue #70/Spec §3.5: „Ein Lauf bündelt Forderungen aller Turnusse …
	 * plus manuelle Einzelforderungen und Prorata-Erstforderungen mit diesem
	 * Termin"). Weil {@see \OCA\Vereinsbuchhaltung\Service\ClaimGenerationService}
	 * jede Forderung – Turnus, manuell oder Prorata-Erstforderung – gleich als
	 * Zeile mit `due_date` anlegt, ist das Bündeln hier nichts weiter als
	 * dieser einfache Datumsfilter.
	 *
	 * @return OpenItem[]
	 */
	public function findClaimsDueOn(string $dueDate): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('member_id'))
			->andWhere($qb->expr()->isNotNull('type'))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->isNull('cancelled_at'))
			->andWhere($qb->expr()->eq('due_date', $qb->createNamedParameter($dueDate)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Anzahl überfälliger offener Posten (für die Dashboard-KPI).
	 *
	 * @param string|null $today Stichtag JJJJ-MM-TT, sonst der Kalendertag des Vereins (#263)
	 */
	public function countOverdue(?string $today = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'c'))
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->isNotNull('due_date'))
			->andWhere($qb->expr()->lt('due_date', $qb->createNamedParameter($today ?? ClubClock::todayFromSystemClock())));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}
}
