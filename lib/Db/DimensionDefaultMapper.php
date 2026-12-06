<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Vorgaben je Dimension (#354).
 *
 * @extends QBMapper<DimensionDefault>
 */
class DimensionDefaultMapper extends QBMapper {
	public const RULE = 'rule';
	public const RULE_PART = 'rule_part';
	public const INVOICE_LINE = 'invoice_line';
	public const CONTRIBUTION_GROUP = 'contribution_group';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_dim_defaults', DimensionDefault::class);
	}

	/**
	 * @param list<int> $ownerIds
	 * @return array<int, list<int>> Träger-ID => Wert-IDs in der Reihenfolge, in der sie gespeichert wurden
	 */
	public function findByOwners(string $ownerType, array $ownerIds): array {
		if ($ownerIds === []) {
			return [];
		}
		$grouped = [];
		foreach (array_chunk($ownerIds, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('owner_id', 'value_id')
				->from($this->getTableName())
				->where($qb->expr()->eq('owner_type', $qb->createNamedParameter($ownerType)))
				->andWhere($qb->expr()->in('owner_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('id', 'ASC');
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$grouped[(int)$row['owner_id']][] = (int)$row['value_id'];
			}
			$result->closeCursor();
		}
		return $grouped;
	}

	/**
	 * Ersetzt die Vorgaben eines Trägers durch die Liste (in ihrer Reihenfolge).
	 * Der Aufrufer hält die Transaktion.
	 *
	 * @param list<int> $valueIds
	 */
	public function replace(string $userId, string $ownerType, int $ownerId, array $valueIds): void {
		$this->deleteByOwners($ownerType, [$ownerId]);
		foreach (array_values(array_unique($valueIds)) as $valueId) {
			$qb = $this->db->getQueryBuilder();
			$qb->insert($this->getTableName())
				->values([
					'user_id' => $qb->createNamedParameter($userId),
					'owner_type' => $qb->createNamedParameter($ownerType),
					'owner_id' => $qb->createNamedParameter($ownerId, IQueryBuilder::PARAM_INT),
					'value_id' => $qb->createNamedParameter($valueId, IQueryBuilder::PARAM_INT),
				]);
			$qb->executeStatement();
		}
	}

	/**
	 * @param list<int> $ownerIds
	 */
	public function deleteByOwners(string $ownerType, array $ownerIds): void {
		foreach (array_chunk($ownerIds, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->eq('owner_type', $qb->createNamedParameter($ownerType)))
				->andWhere($qb->expr()->in('owner_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$qb->executeStatement();
		}
	}

	/**
	 * Wie oft ein Wert als Vorgabe dient, je Trägerart (nur Arten mit Treffern).
	 *
	 * @return array<string, int>
	 */
	public function countByValue(int $valueId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('owner_type')
			->selectAlias($qb->func()->count('*'), 'cnt')
			->from($this->getTableName())
			->where($qb->expr()->eq('value_id', $qb->createNamedParameter($valueId, IQueryBuilder::PARAM_INT)))
			->groupBy('owner_type');
		$result = $qb->executeQuery();
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$counts[(string)$row['owner_type']] = (int)$row['cnt'];
		}
		$result->closeCursor();
		return $counts;
	}

	public function deleteAllForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}
}
