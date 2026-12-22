<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Journal>
 */
class JournalMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_journal', Journal::class);
	}

	/**
	 * Datum der letzten Buchung, die zu einem Mitglied gehört – je Mitglied in
	 * wenigen Sammelabfragen statt mehrerer Abfragen je Forderung, Auslage und
	 * Lastschriftposten (Anonymisierungsfrist, siehe
	 * {@see \OCA\Vereinsbuchhaltung\Service\AnonymizationCandidateService}).
	 * Zugehörig sind: die Zahlung einer Forderung, die Auszahlung einer Auslage,
	 * die Buchung einer Rücklastschrift auf einem seiner Mandate und eine Spende
	 * – auch eine, die auf einen aus dem Mitglied angelegten Rechnungsempfänger
	 * lautet. Eine Zuwendungsbestätigung zählt mit dem Tag ihrer Ausstellung: ihr
	 * Doppel ist ab dann zehn Jahre aufzubewahren (§ 50 Abs. 7 EStDV), und die
	 * Anonymisierung löscht es.
	 *
	 * @param list<int> $memberIds
	 * @return array<int,string> Mitglieds-ID => Datum (Y-m-d); ohne Buchung fehlt das Mitglied
	 */
	public function lastMemberBookingDates(array $memberIds, string $userId): array {
		$latest = [];
		foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
			$queries = [];

			$qb = $this->db->getQueryBuilder();
			$qb->select('oi.member_id')->selectAlias($qb->func()->max('j.date'), 'last_date')
				->from('vbh_open_items', 'oi')
				->innerJoin('oi', $this->getTableName(), 'j', $qb->expr()->eq('j.id', 'oi.paid_journal_id'))
				->where($qb->expr()->in('oi.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->groupBy('oi.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('r.member_id')->selectAlias($qb->func()->max('j.date'), 'last_date')
				->from('vbh_reimbursements', 'r')
				->innerJoin('r', $this->getTableName(), 'j', $qb->expr()->eq('j.id', 'r.journal_id'))
				->where($qb->expr()->in('r.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->groupBy('r.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('m.member_id')->selectAlias($qb->func()->max('j.date'), 'last_date')
				->from('vbh_mandates', 'm')
				->innerJoin('m', 'vbh_debit_items', 'd', $qb->expr()->eq('d.mandate_id', 'm.id'))
				->innerJoin('d', 'vbh_returned_debits', 'rd', $qb->expr()->eq('rd.debit_item_id', 'd.id'))
				->innerJoin('rd', $this->getTableName(), 'j', $qb->expr()->eq('j.id', 'rd.journal_id'))
				->where($qb->expr()->in('m.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->groupBy('m.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('dn.member_id')->selectAlias($qb->func()->max('j.date'), 'last_date')
				->from('vbh_donations', 'dn')
				->innerJoin('dn', $this->getTableName(), 'j', $qb->expr()->eq('j.id', 'dn.journal_id'))
				->where($qb->expr()->in('dn.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->groupBy('dn.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('de.member_id')->selectAlias($qb->func()->max('j.date'), 'last_date')
				->from('vbh_debtors', 'de')
				->innerJoin('de', 'vbh_donations', 'dn', $qb->expr()->eq('dn.debtor_id', 'de.id'))
				->innerJoin('dn', $this->getTableName(), 'j', $qb->expr()->eq('j.id', 'dn.journal_id'))
				->where($qb->expr()->in('de.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->groupBy('de.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('dr.member_id')->selectAlias($qb->func()->max('dr.issued_at'), 'last_date')
				->from('vbh_donation_receipts', 'dr')
				->where($qb->expr()->in('dr.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->groupBy('dr.member_id');
			$queries[] = $qb;

			$qb = $this->db->getQueryBuilder();
			$qb->select('de.member_id')->selectAlias($qb->func()->max('dr.issued_at'), 'last_date')
				->from('vbh_debtors', 'de')
				->innerJoin('de', 'vbh_donation_receipts', 'dr', $qb->expr()->eq('dr.debtor_id', 'de.id'))
				->where($qb->expr()->in('de.member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->groupBy('de.member_id');
			$queries[] = $qb;

			foreach ($queries as $query) {
				$result = $query->executeQuery();
				while ($row = $result->fetch()) {
					$memberId = (int)$row['member_id'];
					// Der Ausstellungstag trägt eine Uhrzeit.
					$date = substr((string)$row['last_date'], 0, 10);
					if ($date !== '' && (!isset($latest[$memberId]) || $date > $latest[$memberId])) {
						$latest[$memberId] = $date;
					}
				}
				$result->closeCursor();
			}
		}
		return $latest;
	}

	public function find(int $id, string $userId): Journal {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	public const OPENING_REF = 'EB';

	public function deleteAllForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	/**
	 * Nächste fortlaufende Buchungsnummer für den Nutzer (global, für Migrationen).
	 */
	public function getNextEntryNo(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('entry_no'), 'm')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$res = $qb->executeQuery();
		$max = $res->fetchOne();
		$res->closeCursor();
		return (int)$max + 1;
	}

	/**
	 * Nächste fortlaufende Buchungsnummer innerhalb eines Geschäftsjahres.
	 * Buchungsnummern starten je Zeitraum bei 1.
	 */
	public function getNextEntryNoForPeriod(string $userId, int $periodId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('entry_no'), 'm')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		$res = $qb->executeQuery();
		$max = $res->fetchOne();
		$res->closeCursor();
		return (int)$max + 1;
	}

	/**
	 * ID und aktuelle Buchungsnummer aller Buchungen eines Geschäftsjahres,
	 * aufsteigend nach bisheriger Nummer (dann ID) sortiert – Grundlage der
	 * Nachnummerierung in {@see \OCA\Vereinsbuchhaltung\Service\EntryNumberService}.
	 *
	 * Sortiert wird in PHP: bei Alt-Daten kann entry_no NULL sein, und die
	 * Datenbanken ordnen NULL unterschiedlich ein (MySQL zuerst, PostgreSQL
	 * zuletzt).
	 *
	 * @return array<int, array{id:int, entryNo:int}>
	 */
	public function findEntryNosForPeriod(string $userId, int $periodId): array {
		$rows = $this->entryNoRows($userId, $periodId);
		usort($rows, static fn (array $a, array $b): int => [$a['entryNo'], $a['id']] <=> [$b['entryNo'], $b['id']]);
		return array_map(static fn (array $r): array => ['id' => $r['id'], 'entryNo' => $r['entryNo']], $rows);
	}

	/**
	 * Wie {@see findEntryNosForPeriod()}, aber nach Datum sortiert.
	 *
	 * Gebraucht, wenn zwei bisherige Zeiträume zu einem verschmelzen: dann
	 * treffen zwei Nummernkreise aufeinander, die beide bei 1 anfingen, und
	 * die bisherige Nummer taugt nicht mehr als Reihenfolge. Das Datum tut es.
	 *
	 * @return array<int, array{id:int, entryNo:int}>
	 */
	public function findEntryNosForPeriodByDate(string $userId, int $periodId): array {
		$rows = $this->entryNoRows($userId, $periodId);
		usort($rows, static fn (array $a, array $b): int => [$a['date'], $a['entryNo'], $a['id']] <=> [$b['date'], $b['entryNo'], $b['id']]);
		return array_map(static fn (array $r): array => ['id' => $r['id'], 'entryNo' => $r['entryNo']], $rows);
	}

	/**
	 * @return array<int, array{id:int, entryNo:int, date:string}>
	 */
	private function entryNoRows(string $userId, int $periodId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'entry_no', 'date')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		$res = $qb->executeQuery();
		$rows = [];
		while (($row = $res->fetch()) !== false) {
			$rows[] = ['id' => (int)$row['id'], 'entryNo' => (int)($row['entry_no'] ?? 0), 'date' => (string)$row['date']];
		}
		$res->closeCursor();
		return $rows;
	}

	/** Setzt die Buchungsnummer eines einzelnen Buchungssatzes. */
	public function setEntryNo(int $id, int $entryNo): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('entry_no', $qb->createNamedParameter($entryNo, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * Findet die Eröffnungsbuchung (document_ref = 'EB'), die das angegebene
	 * Konto berührt – falls vorhanden.
	 */
	public function findOpeningForAccount(string $userId, int $accountId): ?Journal {
		$qb = $this->db->getQueryBuilder();
		$qb->select('j.*')
			->from($this->getTableName(), 'j')
			->innerJoin('j', 'vbh_journal_line', 'l', $qb->expr()->eq('l.journal_id', 'j.id'))
			->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('j.document_ref', $qb->createNamedParameter(self::OPENING_REF)))
			->andWhere($qb->expr()->eq('l.account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$rows = $this->findEntities($qb);
		return $rows[0] ?? null;
	}

	/**
	 * Distinct Journal-IDs, die in einem Zeitraum mindestens eine Zeile auf
	 * einem der angegebenen Konten haben (z.B. Eigenkapital-/EB-Konten, um
	 * Eröffnungsbuchungen eines Geschäftsjahres zu finden).
	 *
	 * @param int[] $accountIds
	 * @return int[]
	 */
	public function findBookingIdsTouchingAccountsInRange(string $userId, array $accountIds, string $from, string $to): array {
		if (count($accountIds) === 0) {
			return [];
		}
		$ids = [];
		foreach (array_chunk($accountIds, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('j.id')
				->from($this->getTableName(), 'j')
				->innerJoin('j', 'vbh_journal_line', 'l', $qb->expr()->eq('l.journal_id', 'j.id'))
				->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->gte('j.date', $qb->createNamedParameter($from)))
				->andWhere($qb->expr()->lte('j.date', $qb->createNamedParameter($to)))
				->andWhere($qb->expr()->in('l.account_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$res = $qb->executeQuery();
			while (($row = $res->fetch()) !== false) {
				$ids[] = (int)$row['id'];
			}
			$res->closeCursor();
		}
		return $ids;
	}

	/**
	 * Mehrere Buchungssätze auf einmal – ersetzt das Nachladen je ID (N+1)
	 * im Kontoauszug.
	 *
	 * @param int[] $ids
	 * @return array<int, Journal> id => Buchungssatz
	 */
	public function findByIds(string $userId, array $ids): array {
		if ($ids === []) {
			return [];
		}
		$out = [];
		foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $journal) {
				$out[$journal->getId()] = $journal;
			}
		}
		return $out;
	}

	/**
	 * @return Journal[]
	 */
	public function findAll(string $userId, int $limit = 500, int $offset = 0, ?string $from = null, ?string $to = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('date', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		if ($from !== null) {
			$qb->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)));
		}
		if ($to !== null) {
			$qb->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)));
		}
		return $this->findEntities($qb);
	}

	/**
	 * Fingerprints aller Buchungen für die Duplikatprüfung beim Merge-Import.
	 * Fingerprint-Format: "datum|betragCents|sollKontoIds|habenKontoIds|belegnummer"
	 *
	 * @return array<string, true>
	 */
	public function findFingerprintsForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('j.id', 'j.date', 'j.document_ref', 'l.account_id', 'l.debit_cents', 'l.credit_cents')
			->from($this->getTableName(), 'j')
			->innerJoin('j', 'vbh_journal_line', 'l', $qb->expr()->eq('l.journal_id', 'j.id'))
			->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)));
		$res = $qb->executeQuery();

		$byId = [];
		while (($row = $res->fetch()) !== false) {
			$id = (int)$row['id'];
			if (!isset($byId[$id])) {
				$byId[$id] = ['date' => (string)$row['date'], 'doc' => (string)($row['document_ref'] ?? ''), 'debits' => [], 'credits' => [], 'amount' => 0];
			}
			$accountId = (int)$row['account_id'];
			if ((int)$row['debit_cents'] > 0) {
				$byId[$id]['debits'][] = $accountId;
				// Der Buchungsbetrag ist die Summe der Sollseite, nicht der
				// Betrag einer einzelnen Zeile (siehe fingerprint()).
				$byId[$id]['amount'] += (int)$row['debit_cents'];
			}
			if ((int)$row['credit_cents'] > 0) {
				$byId[$id]['credits'][] = $accountId;
			}
		}
		$res->closeCursor();

		$fps = [];
		foreach ($byId as $j) {
			// Dieselbe Formel wie auf der eingehenden Seite (XbucImportService),
			// siehe RowNormalizer::journalFingerprint().
			$fp = RowNormalizer::journalFingerprint($j['date'], $j['amount'], $j['debits'], $j['credits'], $j['doc']);
			if ($fp !== null) {
				$fps[$fp] = true;
			}
		}
		return $fps;
	}

	/**
	 * Buchungen eines Zeitraums, die ein Konto bewegen, mit ihrem Nettobetrag
	 * auf diesem Konto (Soll − Haben) – für ein Geldkonto also Zugang positiv,
	 * Abgang negativ (Kontoabstimmung, Issue #159). Buchungen, die das Konto
	 * unterm Strich nicht bewegen, entfallen. `opening` kennzeichnet die
	 * Eröffnungsbuchung ({@see OPENING_REF}): sie ist Anfangsbestand, kein Umsatz.
	 *
	 * @return list<array{journalId:int, date:string, description:string, bankTxId:?int, netCents:int, opening:bool}> nach Datum, dann ID
	 */
	public function findAccountMovements(string $userId, int $accountId, string $from, string $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('j.id', 'j.date', 'j.description', 'j.bank_tx_id', 'j.document_ref', 'l.debit_cents', 'l.credit_cents')
			->from($this->getTableName(), 'j')
			->innerJoin('j', 'vbh_journal_line', 'l', $qb->expr()->eq('l.journal_id', 'j.id'))
			->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('l.account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gte('j.date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('j.date', $qb->createNamedParameter($to)))
			->orderBy('j.date', 'ASC')
			->addOrderBy('j.id', 'ASC');
		$res = $qb->executeQuery();

		$byId = [];
		while (($row = $res->fetch()) !== false) {
			$id = (int)$row['id'];
			$byId[$id] ??= [
				'journalId' => $id,
				'date' => substr((string)$row['date'], 0, 10),
				'description' => (string)($row['description'] ?? ''),
				'bankTxId' => $row['bank_tx_id'] !== null ? (int)$row['bank_tx_id'] : null,
				'netCents' => 0,
				'opening' => ($row['document_ref'] ?? null) === self::OPENING_REF,
			];
			$byId[$id]['netCents'] += (int)$row['debit_cents'] - (int)$row['credit_cents'];
		}
		$res->closeCursor();

		return array_values(array_filter($byId, static fn (array $m): bool => $m['netCents'] !== 0));
	}

	/**
	 * Datum, Betrag (absolut, Cent) und Beschreibung aller Buchungen OHNE
	 * verknüpfte Bankbuchung (bank_tx_id IS NULL) – also XBUC-/manuell erfasste.
	 * Dient dem CSV-Import als zusätzliche Dublettenprüfung: eine CSV-Zeile, die
	 * bereits als solche Buchung existiert, wird beim Import übersprungen.
	 *
	 * @return array<int, array{date:string, amount:int, description:string}>
	 */
	public function findManualBookingKeys(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('j.id', 'j.date', 'j.description', 'l.debit_cents')
			->from($this->getTableName(), 'j')
			->innerJoin('j', 'vbh_journal_line', 'l', $qb->expr()->eq('l.journal_id', 'j.id'))
			->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNull('j.bank_tx_id'));
		$res = $qb->executeQuery();

		$byId = [];
		while (($row = $res->fetch()) !== false) {
			$id = (int)$row['id'];
			if (!isset($byId[$id])) {
				$byId[$id] = ['date' => (string)$row['date'], 'description' => (string)($row['description'] ?? ''), 'amount' => 0];
			}
			$byId[$id]['amount'] += (int)$row['debit_cents'];
		}
		$res->closeCursor();
		return array_values($byId);
	}

	/**
	 * Frühestes und spätestes Buchungsdatum – oder null, wenn nicht gebucht ist.
	 *
	 * Sagt dem PeriodService, welchen Zeitraum die Kette der Geschäftsjahre
	 * mindestens abdecken muss.
	 *
	 * @return array{0:string, 1:string}|null [von, bis]
	 */
	public function dateBounds(string $userId): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->min('date'), 'min_date')
			->selectAlias($qb->func()->max('date'), 'max_date')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$res = $qb->executeQuery();
		$row = $res->fetch();
		$res->closeCursor();

		if ($row === false || $row['min_date'] === null) {
			return null;
		}
		return [(string)$row['min_date'], (string)$row['max_date']];
	}

	/** Anzahl Buchungen in einem Geschäftsjahr. */
	public function countByPeriod(string $userId, int $periodId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'c')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		return $this->fetchCount($qb);
	}

	/**
	 * Anzahl Buchungen, die aktuell zu $periodId gehören und deren Datum in
	 * den angegebenen Bereich fällt – die Grundlage der Umstellungsvorschau
	 * („so viele Buchungen wechseln den Zeitraum").
	 */
	public function countByPeriodInRange(string $userId, int $periodId, string $from, string $to): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'c')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)));
		return $this->fetchCount($qb);
	}

	/**
	 * Anzahl Buchungen im Datumsbereich, die NICHT auf $periodId zeigen.
	 *
	 * Damit erkennt der PeriodService vor dem UPDATE, ob sich in einem
	 * Zeitraum überhaupt etwas ändert. Nur dann wird nachnummeriert – die
	 * Buchungsnummern eines unveränderten Zeitraums bleiben so, wie sie sind.
	 */
	public function countMismatchedInRange(string $userId, string $from, string $to, int $periodId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'c')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)))
			->andWhere($qb->expr()->neq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		return $this->fetchCount($qb);
	}

	/**
	 * Setzt die Buchungsnummern der Zeilen, die gleich den Zeitraum wechseln,
	 * auf einen eindeutigen negativen Zwischenwert.
	 *
	 * Ohne diesen Schritt scheitert {@see setPeriodForRange()} am Unique-Index
	 * (user_id, period_id, entry_no): jeder Zeitraum nummeriert ab 1, und
	 * sobald zwei bisher getrennte Zeiträume zusammenlaufen, treffen zwei
	 * Buchungen mit der Nummer 1 aufeinander. Neu nummeriert wird erst nach dem
	 * Umhängen – die Datenbank prüft aber schon währenddessen.
	 *
	 * Die negative ID ist als Zwischenwert gewählt, weil sie garantiert
	 * eindeutig ist und mit keiner echten Nummer kollidieren kann. Sie bleibt
	 * nicht stehen: {@see \OCA\Vereinsbuchhaltung\Service\EntryNumberService::renumberPeriodByDate()}
	 * ersetzt sie unmittelbar danach durch 1..N.
	 *
	 * @return int Anzahl geparkter Buchungen
	 */
	public function parkEntryNosForMove(string $userId, string $from, string $to, int $periodId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			// createFunction(), weil der Wert je Zeile aus deren eigener ID
			// entstehen soll. Ein schlichtes set('entry_no', '-id') geht hier
			// schief: Nextclouds QueryBuilder quotet auch den Wert als
			// Spaltennamen, und SQLite macht aus einem doppelt gequoteten
			// Namen, den es nicht kennt, klaglos die Zeichenkette '-id' –
			// also für eine Zahlenspalte die 0, und zwar für jede Zeile
			// dieselbe. Genau das, was hier vermieden werden soll.
			->set('entry_no', $qb->createFunction('-' . $qb->getColumnName('id')))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)))
			->andWhere($qb->expr()->neq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * Weist allen Buchungen eines Datumsbereichs ein Geschäftsjahr zu.
	 *
	 * Ein UPDATE je Zeitraum statt eines je Buchung: das Datum steht als
	 * ISO-String in der Datenbank, ein Bereichsvergleich ist damit identisch
	 * mit dem chronologischen und funktioniert auf allen drei Datenbanken
	 * gleich (dasselbe Vorgehen wie beim Befüllen der früheren Jahresspalte).
	 */
	public function setPeriodForRange(string $userId, string $from, string $to, int $periodId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)));
		return $qb->executeStatement();
	}

	private function fetchCount(IQueryBuilder $qb): int {
		$res = $qb->executeQuery();
		$count = (int)$res->fetchOne();
		$res->closeCursor();
		return $count;
	}

	/**
	 * Anzahl Buchungen je Geschäftsjahr, in einer Abfrage.
	 *
	 * Die Zeitraum-Liste braucht diese Zahlen für jede Periode; einzeln
	 * abgefragt wären das zwei Abfragen je Zeitraum bei jedem Seitenaufbau.
	 *
	 * @return array<int, int> periodId => Anzahl
	 */
	public function countsByPeriod(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('period_id')
			->selectAlias($qb->func()->count('id'), 'c')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->groupBy('period_id');
		$res = $qb->executeQuery();
		$out = [];
		while (($row = $res->fetch()) !== false) {
			$out[(int)$row['period_id']] = (int)$row['c'];
		}
		$res->closeCursor();
		return $out;
	}
}
