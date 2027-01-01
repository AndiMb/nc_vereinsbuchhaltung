<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\Service\FieldCipher;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends EncryptingMapper<Reimbursement>
 */
class ReimbursementMapper extends EncryptingMapper {
	public function __construct(IDBConnection $db, FieldCipher $cipher) {
		parent::__construct($db, 'vbh_reimbursements', Reimbursement::class, $cipher);
	}

	protected function encryptedProperties(): array {
		return ['iban'];
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException wenn es den Antrag nicht gibt
	 */
	public function find(int $id): Reimbursement {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/** @return Reimbursement[] neueste zuerst */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/** @return Reimbursement[] neueste zuerst */
	public function findByMember(int $memberId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/** @return Reimbursement[] die von diesem Konto eingereichten Rechnungen (#498), neueste zuerst */
	public function findInvoicesBySubmitter(string $uid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('submitted_by', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Reimbursement::KIND_INVOICE)))
			->orderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	public function countInvoicesBySubmitter(string $uid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('submitted_by', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Reimbursement::KIND_INVOICE)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Löst die Rechnungen eines gelöschten Kontos von dessen Kennung: ein später
	 * angelegtes Konto mit derselben Kennung darf sie nicht sehen. Wer
	 * eingereicht hat, steht weiter in der Historie.
	 */
	public function detachInvoiceSubmitter(string $uid): int {
		$qb = $this->db->getQueryBuilder();
		return $qb->update($this->getTableName())
			->set('submitted_by', $qb->createNamedParameter(''))
			->where($qb->expr()->eq('submitted_by', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Reimbursement::KIND_INVOICE)))
			->executeStatement();
	}

	/**
	 * Summe der freigegebenen, noch nicht überwiesenen Anträge und wie viele davon vor `$today` fällig waren.
	 *
	 * @return array{cents: int, overdue: int}
	 */
	public function transferTotals(string $today): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('amount_cents', 'due_date')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(Reimbursement::STATUS_APPROVED)))
			->andWhere($qb->expr()->isNull('transferred_at'));
		$result = $qb->executeQuery();
		$totals = ['cents' => 0, 'overdue' => 0];
		while (($row = $result->fetch()) !== false) {
			$totals['cents'] += (int)$row['amount_cents'];
			$due = (string)($row['due_date'] ?? '');
			$totals['overdue'] += $due !== '' && $due < $today ? 1 : 0;
		}
		$result->closeCursor();
		return $totals;
	}

	/**
	 * Anträge des Mitglieds, die noch nicht abgeschlossen sind. Sie blockieren die
	 * Anonymisierung (Design §11).
	 */
	public function countPendingByMember(int $memberId): int {
		return $this->count($memberId, Reimbursement::STATUSES_PENDING);
	}

	/**
	 * Anzahl und Summe der noch nicht abgeschlossenen Anträge je Status
	 * (Übersichtskachel), ohne die Anträge selbst zu laden.
	 *
	 * @return array<string, array{count: int, cents: int}>
	 */
	public function pendingTotals(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('status')
			->selectAlias($qb->func()->count('*'), 'cnt')
			->selectAlias($qb->func()->sum('amount_cents'), 'cents')
			->from($this->getTableName())
			->where($qb->expr()->in('status', $qb->createNamedParameter(Reimbursement::STATUSES_PENDING, IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('status');
		$result = $qb->executeQuery();
		$totals = [];
		while ($row = $result->fetch()) {
			$totals[(string)$row['status']] = ['count' => (int)$row['cnt'], 'cents' => (int)$row['cents']];
		}
		$result->closeCursor();
		return $totals;
	}

	/** Freigegeben und schon als überwiesen vorgemerkt: wartet nur noch auf den Kontoumsatz. */
	public function countTransferredApproved(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(Reimbursement::STATUS_APPROVED)))
			->andWhere($qb->expr()->isNotNull('transferred_at'));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** Die ausgezahlte Auslage, deren Auszahlung über diesen Buchungssatz lief; null, wenn es keine gibt. */
	public function findPaidByJournal(int $journalId): ?Reimbursement {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('journal_id', $qb->createNamedParameter($journalId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(Reimbursement::STATUS_PAID)));
		try {
			return $this->findEntity($qb);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return null;
		}
	}

	/** @return Reimbursement[] freigegeben, also zur Auszahlung bereit; neueste zuerst */
	public function findApproved(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(Reimbursement::STATUS_APPROVED)))
			->orderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	public function countByMember(int $memberId): int {
		return $this->count($memberId);
	}

	public function countAll(): int {
		return $this->count();
	}

	/**
	 * @param list<string>|null $statuses nur Anträge in diesen Status
	 */
	private function count(?int $memberId = null, ?array $statuses = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($this->getTableName());
		if ($memberId !== null) {
			$qb->andWhere($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)));
		}
		if ($statuses !== null) {
			$qb->andWhere($qb->expr()->in('status', $qb->createNamedParameter($statuses, IQueryBuilder::PARAM_STR_ARRAY)));
		}
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Löscht alle Zeilen. Nur für den Reset der Buchhaltung; im Normalbetrieb
	 * gibt es keinen Weg, die Historie eines Antrags zu entfernen.
	 */
	public function deleteAll(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())->executeStatement();
	}
}
