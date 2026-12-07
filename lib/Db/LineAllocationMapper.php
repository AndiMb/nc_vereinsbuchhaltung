<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Verteilung von Buchungszeilen auf Kostenstellen (Issue #7).
 *
 * Die Tabelle hängt über `line_id` an `vbh_journal_line`. Fremdschlüssel
 * gibt es in dieser App nicht; wer Zeilen löscht, räumt die Verteilung
 * vorher ab (siehe LineAllocationWriter).
 *
 * @extends QBMapper<LineAllocation>
 */
class LineAllocationMapper extends QBMapper {
	private const CHUNK = 500;

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_line_alloc', LineAllocation::class);
	}

	/**
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>> Zeilen-ID => Anteile
	 */
	public function findByJournal(int $journalId): array {
		return $this->findByJournals([$journalId]);
	}

	/**
	 * Verteilungen vieler Buchungssätze in einem Rutsch (Journal-Liste, Export).
	 *
	 * @param int[] $journalIds
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>> Zeilen-ID => Anteile
	 */
	public function findByJournals(array $journalIds): array {
		$out = [];
		foreach (array_chunk(array_values(array_unique($journalIds)), self::CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('a.line_id', 'a.cost_center_id', 'a.amount_cents')
				->from($this->getTableName(), 'a')
				->innerJoin('a', 'vbh_journal_line', 'l', $qb->expr()->eq('a.line_id', 'l.id'))
				->where($qb->expr()->in('l.journal_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('a.id', 'ASC');
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$out[(int)$row['line_id']][] = [
					'costCenterId' => (int)$row['cost_center_id'],
					'amountCents' => (int)$row['amount_cents'],
				];
			}
			$result->closeCursor();
		}
		return $out;
	}

	public function insertFor(int $lineId, int $costCenterId, int $amountCents): void {
		$allocation = new LineAllocation();
		$allocation->setLineId($lineId);
		$allocation->setCostCenterId($costCenterId);
		$allocation->setAmountCents($amountCents);
		$this->insert($allocation);
	}

	/**
	 * Verteilung aller Zeilen eines Buchungssatzes löschen. Muss laufen,
	 * solange die Zeilen noch da sind – über sie wird die Verteilung gefunden.
	 */
	public function deleteByJournal(int $journalId): void {
		$sel = $this->db->getQueryBuilder();
		$sel->select('id')->from('vbh_journal_line')
			->where($sel->expr()->eq('journal_id', $sel->createNamedParameter($journalId, IQueryBuilder::PARAM_INT)));
		$result = $sel->executeQuery();
		$lineIds = [];
		while (($row = $result->fetch()) !== false) {
			$lineIds[] = (int)$row['id'];
		}
		$result->closeCursor();

		foreach (array_chunk($lineIds, self::CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->in('line_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$qb->executeStatement();
		}
	}

	public function deleteByLine(int $lineId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('line_id', $qb->createNamedParameter($lineId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function countByCostCenter(int $costCenterId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('cost_center_id', $qb->createNamedParameter($costCenterId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** Beim Zurücksetzen des Buchungsbestands (siehe ResetService): die Zeilen, zu denen sie gehören, sind weg. */
	public function deleteAll(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName());
		$qb->executeStatement();
	}

	/**
	 * Verteilte Beträge je Kostenstelle und Konto, getrennt nach der Seite
	 * der Buchungszeile.
	 *
	 * Zwei Abfragen (Soll-Zeilen, Haben-Zeilen) statt einer mit CASE: so
	 * bleibt es bei SUM und GROUP BY, die auf MySQL, PostgreSQL und SQLite
	 * dasselbe liefern.
	 *
	 * @param string|null $from inklusive untere Datumsgrenze (YYYY-MM-DD)
	 * @param string|null $to inklusive obere Datumsgrenze
	 * @return list<array{costCenterId:int, accountId:int, debit:int, credit:int}>
	 */
	public function sumByCostCenterAndAccount(string $userId, ?string $from = null, ?string $to = null): array {
		$sums = [];
		foreach (['debit' => 'l.debit_cents', 'credit' => 'l.credit_cents'] as $side => $column) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('a.cost_center_id', 'l.account_id')
				->selectAlias($qb->func()->sum('a.amount_cents'), 'amount')
				->from($this->getTableName(), 'a')
				->innerJoin('a', 'vbh_journal_line', 'l', $qb->expr()->eq('a.line_id', 'l.id'))
				->innerJoin('l', 'vbh_journal', 'j', $qb->expr()->eq('l.journal_id', 'j.id'))
				->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->gt($column, $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
				->groupBy('a.cost_center_id')
				->addGroupBy('l.account_id');
			if ($from !== null) {
				$qb->andWhere($qb->expr()->gte('j.date', $qb->createNamedParameter($from)));
			}
			if ($to !== null) {
				$qb->andWhere($qb->expr()->lte('j.date', $qb->createNamedParameter($to)));
			}
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$key = (int)$row['cost_center_id'] . ':' . (int)$row['account_id'];
				$sums[$key] ??= [
					'costCenterId' => (int)$row['cost_center_id'],
					'accountId' => (int)$row['account_id'],
					'debit' => 0,
					'credit' => 0,
				];
				$sums[$key][$side] = (int)$row['amount'];
			}
			$result->closeCursor();
		}
		return array_values($sums);
	}

	/**
	 * Verteilte Beträge eines Dimensionswerts je Konto, getrennt nach der
	 * Seite der Buchungszeile – über alle Buchungsperioden, ohne Eröffnungs-
	 * buchungen (#381). Das Format passt direkt zu {@see \OCA\Vereinsbuchhaltung\Service\LedgerAggregator::net()}.
	 *
	 * Zwei Abfragen (Soll-Zeilen, Haben-Zeilen) wie bei
	 * {@see sumByCostCenterAndAccount()}.
	 *
	 * @return array<int, array{debit:int, credit:int}> Konto-ID => Summen
	 */
	public function sumByAccountForValue(string $userId, int $valueId): array {
		$sums = [];
		foreach (['debit' => 'l.debit_cents', 'credit' => 'l.credit_cents'] as $side => $column) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('l.account_id')
				->selectAlias($qb->func()->sum('a.amount_cents'), 'amount')
				->from($this->getTableName(), 'a')
				->innerJoin('a', 'vbh_journal_line', 'l', $qb->expr()->eq('a.line_id', 'l.id'))
				->innerJoin('l', 'vbh_journal', 'j', $qb->expr()->eq('l.journal_id', 'j.id'))
				->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('a.cost_center_id', $qb->createNamedParameter($valueId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->gt($column, $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
				->groupBy('l.account_id');
			$this->excludeOpening($qb);
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$accountId = (int)$row['account_id'];
				$sums[$accountId] ??= ['debit' => 0, 'credit' => 0];
				$sums[$accountId][$side] = (int)$row['amount'];
			}
			$result->closeCursor();
		}
		return $sums;
	}

	/**
	 * Alle Buchungszeilen im Datumsbereich (ohne Eröffnungsbuchungen) mit dem
	 * Betrag, der davon den übergebenen Dimensionswerten zugeordnet ist (#381).
	 *
	 * Zeilenabfrage plus eine zweite Abfrage SUM … GROUP BY line_id mit IN;
	 * zusammengeführt wird in PHP. Ohne Werte ist `allocated` überall 0.
	 *
	 * @param list<int> $valueIds Werte einer Dimension
	 * @return list<array{lineId:int, accountId:int, date:string, entryNo:?int, documentRef:?string, description:string, debit:int, credit:int, allocated:int}>
	 */
	public function linesWithDimensionShare(string $userId, string $from, string $to, array $valueIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('l.id', 'l.account_id', 'l.debit_cents', 'l.credit_cents', 'j.date', 'j.entry_no', 'j.document_ref', 'j.description')
			->from('vbh_journal_line', 'l')
			->innerJoin('l', 'vbh_journal', 'j', $qb->expr()->eq('l.journal_id', 'j.id'))
			->where($qb->expr()->eq('j.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('j.date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('j.date', $qb->createNamedParameter($to)));
		$this->excludeOpening($qb);
		$result = $qb->executeQuery();
		$lines = [];
		while (($row = $result->fetch()) !== false) {
			$lines[(int)$row['id']] = [
				'lineId' => (int)$row['id'],
				'accountId' => (int)$row['account_id'],
				'date' => (string)$row['date'],
				'entryNo' => $row['entry_no'] === null ? null : (int)$row['entry_no'],
				'documentRef' => $row['document_ref'] === null ? null : (string)$row['document_ref'],
				'description' => (string)($row['description'] ?? ''),
				'debit' => (int)$row['debit_cents'],
				'credit' => (int)$row['credit_cents'],
				'allocated' => 0,
			];
		}
		$result->closeCursor();

		if ($lines !== [] && $valueIds !== []) {
			foreach (array_chunk(array_keys($lines), self::CHUNK) as $chunk) {
				$qb = $this->db->getQueryBuilder();
				$qb->select('a.line_id')
					->selectAlias($qb->func()->sum('a.amount_cents'), 'amount')
					->from($this->getTableName(), 'a')
					->where($qb->expr()->in('a.line_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
					->andWhere($qb->expr()->in('a.cost_center_id', $qb->createNamedParameter($valueIds, IQueryBuilder::PARAM_INT_ARRAY)))
					->groupBy('a.line_id');
				$result = $qb->executeQuery();
				while (($row = $result->fetch()) !== false) {
					$lines[(int)$row['line_id']]['allocated'] = (int)$row['amount'];
				}
				$result->closeCursor();
			}
		}
		return array_values($lines);
	}

	/** Eröffnungsbuchungen sind Anfangsbestand, kein Umsatz (wie JournalLineMapper). */
	private function excludeOpening(IQueryBuilder $qb): void {
		$qb->andWhere($qb->expr()->orX(
			$qb->expr()->isNull('j.document_ref'),
			$qb->expr()->neq('j.document_ref', $qb->createNamedParameter(JournalMapper::OPENING_REF)),
		));
	}
}
