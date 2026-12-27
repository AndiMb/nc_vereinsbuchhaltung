<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<ReductionProof>
 */
class ReductionProofMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_reduction_proofs', ReductionProof::class);
	}

	/** @return list<ReductionProof> älteste zuerst */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/** @throws \OCP\AppFramework\Db\DoesNotExistException */
	public function find(int $id): ReductionProof {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/** @return list<ReductionProof> älteste zuerst */
	public function findByAssignment(int $assignmentId): array {
		return $this->findBy('assignment_id', $assignmentId);
	}

	/** @return list<ReductionProof> älteste zuerst */
	public function findByMember(int $memberId): array {
		return $this->findBy('member_id', $memberId);
	}

	/** @return list<ReductionProof> */
	private function findBy(string $column, int $id): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}
}
