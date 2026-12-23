<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Assignment>
 */
class AssignmentMapper extends QBMapper {
	private ReadCache $readCache;

	public function __construct(IDBConnection $db, ?ReadCache $readCache = null) {
		parent::__construct($db, 'vbh_assignments', Assignment::class);
		$this->readCache = $readCache ?? new ReadCache();
	}

	/**
	 * Innerhalb eines {@see ReadCache::during()} nur einmal geladen.
	 *
	 * @return list<Assignment>
	 */
	public function findAll(): array {
		return $this->readCache->entities('assignments.all', function (): array {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->orderBy('valid_from', 'DESC')
				->addOrderBy('id', 'DESC');
			return array_values($this->findEntities($qb));
		});
	}

	public function find(int $id): Assignment {
		$cached = $this->readCache->byId('assignments.all', fn () => $this->findAll(), $id);
		if ($cached instanceof Assignment) {
			return $cached;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/** @return Assignment[] */
	public function findByMember(int $memberId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
			->orderBy('valid_from', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Zuweisungen desselben Mitglieds zur selben Gruppe – Grundlage für die
	 * Überlappungsprüfung (AssignmentService::assertNoOverlap()).
	 *
	 * @return Assignment[]
	 */
	public function findByMemberAndGroup(int $memberId, int $groupId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb);
	}

	/**
	 * Zuweisungen eines Mitglieds, die über $asOf hinaus laufen (validTo NULL
	 * oder erst danach) – für den Austritts-Hook
	 * (AssignmentService::onMemberLeft()): auch eine Zuweisung mit bereits
	 * gesetztem, aber späterem validTo muss auf das frühere Austrittsdatum
	 * vorgezogen werden.
	 *
	 * @return Assignment[]
	 */
	public function findOpenAsOf(int $memberId, string $asOf): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('valid_to'),
				$qb->expr()->gt('valid_to', $qb->createNamedParameter($asOf)),
			));
		return $this->findEntities($qb);
	}

	/**
	 * Welche der Mitglieder haben mindestens eine Zuweisung? Nur die
	 * Mitglieds-IDs per DISTINCT, ohne {@see ReadCache} – für die Löschsperre.
	 *
	 * @param int[] $memberIds
	 * @return list<int>
	 */
	public function memberIdsWithAssignment(array $memberIds): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('member_id')
				->from($this->getTableName())
				->where($qb->expr()->in('member_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while (($memberId = $result->fetchOne()) !== false) {
				$found[] = (int)$memberId;
			}
			$result->closeCursor();
		}
		return $found;
	}

	/**
	 * Lastschrift-Zuweisungen, die an `$date` laufen oder erst später beginnen –
	 * Sperre für die Umstellung der Vereinswährung weg von Euro (#202).
	 */
	public function countDirectDebitNotEndedAsOf(string $date): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('payment_method', $qb->createNamedParameter(Assignment::PAYMENT_METHOD_DIRECT_DEBIT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('valid_to'),
				$qb->expr()->gte('valid_to', $qb->createNamedParameter($date)),
			));
		$res = $qb->executeQuery();
		$count = (int)$res->fetchOne();
		$res->closeCursor();
		return $count;
	}

	public function count(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName());
		$res = $qb->executeQuery();
		$count = (int)$res->fetchOne();
		$res->closeCursor();
		return $count;
	}

	/**
	 * Mitglieder je Turnus, deren Zuweisung an `$date` noch läuft oder erst
	 * später beginnt – damit der Terminplan nur die Turnusse in den
	 * Vordergrund stellt, die tatsächlich Einzüge auslösen.
	 *
	 * @return array<int,int> Turnusmonate => Anzahl Mitglieder
	 */
	public function countMembersByIntervalFrom(string $date): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('interval_months')
			->selectAlias($qb->createFunction('COUNT(DISTINCT ' . $qb->getColumnName('member_id') . ')'), 'members')
			->from($this->getTableName())
			->where($qb->expr()->orX(
				$qb->expr()->isNull('valid_to'),
				$qb->expr()->gte('valid_to', $qb->createNamedParameter($date)),
			))
			// Spenden (#406) richten sich nach ihrem Beginn, nicht nach dem Terminplan.
			->andWhere($qb->expr()->isNull('interval_amount_cents'))
			->groupBy('interval_months');
		$res = $qb->executeQuery();
		$counts = [];
		while ($row = $res->fetch()) {
			$counts[(int)$row['interval_months']] = (int)$row['members'];
		}
		$res->closeCursor();
		return $counts;
	}

	/** Zuweisungen einer Gruppe, für die Untergrenzen-Vorschau/-Anhebung. @return Assignment[] */
	public function findByGroup(int $groupId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb);
	}

	/**
	 * Zuweisungen, für die der Tageslauf bis `$horizon` Forderungen anlegen
	 * kann: an `$today` aktiv oder spätestens an `$horizon` beginnend, ohne
	 * zurückgenommene (Ende vor dem Beginn). Grundlage der Forderungserzeugung
	 * ({@see \OCA\Vereinsbuchhaltung\Service\ClaimGenerationService}, dort warum
	 * auch künftig beginnende) und der Aufgaben, die sie begleiten.
	 *
	 * @return Assignment[]
	 */
	public function findActiveOrStartingBy(string $today, string $horizon): array {
		return $this->readCache->entities('assignments.activeOrStartingBy.' . $today . '.' . $horizon, function () use ($today, $horizon): array {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->lte('valid_from', $qb->createNamedParameter($horizon)))
				->andWhere($qb->expr()->orX(
					$qb->expr()->isNull('valid_to'),
					$qb->expr()->andX(
						$qb->expr()->gte('valid_to', $qb->createNamedParameter($today)),
						$qb->expr()->gte('valid_to', 'valid_from'),
					),
				))
				->orderBy('id', 'ASC');
			return array_values($this->findEntities($qb));
		});
	}
}
