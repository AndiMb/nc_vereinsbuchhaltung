<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Pflicht je Dimension (#354): in welchen Dimensionen ein Konto eine Zuordnung verlangt.
 *
 * @extends QBMapper<AccountRequiredDimension>
 */
class AccountRequiredDimensionMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_acc_req_dims', AccountRequiredDimension::class);
	}

	/**
	 * @param list<int>|null $accountIds null = alle Konten des Bestands
	 * @return array<int, list<int>> Konto-ID => Dimensions-IDs
	 */
	public function findByAccounts(string $userId, ?array $accountIds = null): array {
		if ($accountIds === []) {
			return [];
		}
		$grouped = [];
		foreach ($accountIds === null ? [null] : array_chunk($accountIds, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('account_id', 'dimension_id')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->orderBy('id', 'ASC');
			if ($chunk !== null) {
				$qb->andWhere($qb->expr()->in('account_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			}
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$grouped[(int)$row['account_id']][] = (int)$row['dimension_id'];
			}
			$result->closeCursor();
		}
		return $grouped;
	}

	/**
	 * Ersetzt die Pflicht-Dimensionen eines Kontos. Der Aufrufer hält die Transaktion.
	 *
	 * @param list<int> $dimensionIds
	 */
	public function replace(string $userId, int $accountId, array $dimensionIds): void {
		$this->deleteByAccount($userId, $accountId);
		foreach (array_values(array_unique($dimensionIds)) as $dimensionId) {
			$qb = $this->db->getQueryBuilder();
			$qb->insert($this->getTableName())
				->values([
					'user_id' => $qb->createNamedParameter($userId),
					'account_id' => $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT),
					'dimension_id' => $qb->createNamedParameter($dimensionId, IQueryBuilder::PARAM_INT),
				]);
			$qb->executeStatement();
		}
	}

	public function deleteByAccount(string $userId, int $accountId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByDimension(int $dimensionId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('dimension_id', $qb->createNamedParameter($dimensionId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteAllForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	/**
	 * Konten, die in dieser Dimension eine Zuordnung verlangen.
	 *
	 * @return list<int>
	 */
	public function accountIdsFor(string $userId, int $dimensionId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('account_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('dimension_id', $qb->createNamedParameter($dimensionId, IQueryBuilder::PARAM_INT)))
			->orderBy('account_id', 'ASC');
		$result = $qb->executeQuery();
		$ids = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (int)$row['account_id'];
		}
		$result->closeCursor();
		return $ids;
	}
}
