<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Proposal>
 */
class ProposalMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vbh_proposals', Proposal::class);
	}

	/** @throws DoesNotExistException */
	public function find(int $id, string $userId): Proposal {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	public function findByRef(string $userId, string $externalRef): ?Proposal {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('external_ref', $qb->createNamedParameter($externalRef)))
			->setMaxResults(1);
		$found = $this->findEntities($qb);
		return $found[0] ?? null;
	}

	/**
	 * @param list<int> $ids
	 * @return list<Proposal>
	 */
	public function findByIds(string $userId, array $ids): array {
		if ($ids === []) {
			return [];
		}
		$found = [];
		// Blockweise: Oracle verträgt höchstens 1000 Werte in einer IN-Liste.
		foreach (array_chunk(array_values($ids), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $proposal) {
				$found[] = $proposal;
			}
		}
		return $found;
	}

	/**
	 * Neueste zuerst: `proposal_date DESC, id DESC`.
	 *
	 * @return list<Proposal>
	 */
	public function findFiltered(string $userId, ?string $externalRef, ?string $status, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('proposal_date', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit);
		if ($externalRef !== null) {
			$qb->andWhere($qb->expr()->eq('external_ref', $qb->createNamedParameter($externalRef)));
		}
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		return array_values($this->findEntities($qb));
	}

	/** @return list<Proposal> Vorschläge, die diesen Buchungssatz erfüllen */
	public function findByJournal(string $userId, int $journalId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('journal_id', $qb->createNamedParameter($journalId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}

	public function countOpen(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(Proposal::STATUS_OPEN)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Schreibt die geänderten Felder, aber nur solange die Zeile noch offen
	 * ist (#321): ein veralteter Stand darf einen inzwischen gebuchten oder
	 * verworfenen Vorschlag nicht überschreiben.
	 *
	 * Mit $expectedUpdatedAt zusätzlich nur, solange die Zeile noch diesen
	 * Stand hat: ein Ersetzen zwischen Lesen und Schreiben lässt das
	 * Schreiben scheitern ({@see \OCA\Vereinsbuchhaltung\Service\ProposalService::markBooked()}).
	 *
	 * @return int betroffene Zeilen (0 = nicht mehr offen, gelöscht oder anderer Stand)
	 */
	public function updateIfOpen(Proposal $entity, ?\DateTime $expectedUpdatedAt = null): int {
		$properties = $entity->getUpdatedFields();
		unset($properties['id']);
		if ($properties === []) {
			return 1;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName());
		foreach (array_keys($properties) as $property) {
			$getter = 'get' . ucfirst($property);
			$qb->set(
				$entity->propertyToColumn($property),
				$qb->createNamedParameter($entity->$getter(), $this->getParameterTypeForProperty($entity, $property)),
			);
		}
		$this->whereOpen($qb, $entity);
		if ($expectedUpdatedAt !== null) {
			$qb->andWhere($qb->expr()->eq('updated_at', $qb->createNamedParameter(
				$expectedUpdatedAt,
				$this->getParameterTypeForProperty($entity, 'updatedAt'),
			)));
		}
		return $qb->executeStatement();
	}

	/** @return int betroffene Zeilen (0 = nicht mehr offen oder gelöscht) */
	public function deleteIfOpen(Proposal $entity): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName());
		$this->whereOpen($qb, $entity);
		return $qb->executeStatement();
	}

	private function whereOpen(IQueryBuilder $qb, Proposal $entity): void {
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$entity->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($entity->getUserId())))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(Proposal::STATUS_OPEN)));
	}

	public function deleteAllForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}
}
