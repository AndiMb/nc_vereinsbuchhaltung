<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<BookingCostCenter>
 */
class BookingCostCenterMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_booking_cc', BookingCostCenter::class);
	}

	/**
	 * @return BookingCostCenter[]
	 */
	public function findAll(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('code', 'ASC');
		return $this->findEntities($qb);
	}

	public function find(int $id, string $userId): BookingCostCenter {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	public function findByCode(string $userId, string $code): ?BookingCostCenter {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('code', $qb->createNamedParameter($code)))
			->setMaxResults(1);
		$rows = $this->findEntities($qb);
		return $rows[0] ?? null;
	}

	/**
	 * Ordnet alle Werte ohne Dimension der angegebenen zu (#354).
	 *
	 * @return int Zahl der geänderten Zeilen
	 */
	public function attachOrphans(string $userId, int $dimensionId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('dimension_id', $qb->createNamedParameter($dimensionId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNull('dimension_id'));
		return $qb->executeStatement();
	}

	/**
	 * Hängt alle Werte einer Dimension an eine andere (Zusammenführen doppelter
	 * Standarddimensionen, #354).
	 *
	 * @return int Zahl der geänderten Zeilen
	 */
	public function moveValues(string $userId, int $fromDimensionId, int $toDimensionId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('dimension_id', $qb->createNamedParameter($toDimensionId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('dimension_id', $qb->createNamedParameter($fromDimensionId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * @param bool $withUnassigned auch Werte ohne Dimension (`NULL`) mitzählen –
	 *                             für die Standarddimension, zu der sie gehören
	 */
	public function countByDimension(int $dimensionId, string $userId, bool $withUnassigned = false): int {
		$qb = $this->db->getQueryBuilder();
		$ofDimension = $qb->expr()->eq('dimension_id', $qb->createNamedParameter($dimensionId, IQueryBuilder::PARAM_INT));
		$qb->select($qb->func()->count('*', 'n'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($withUnassigned ? $qb->expr()->orX($ofDimension, $qb->expr()->isNull('dimension_id')) : $ofDimension);
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function deleteAllForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}
}
