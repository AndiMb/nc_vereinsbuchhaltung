<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<ContributionGroup>
 */
class ContributionGroupMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
		// Vorgaben je Dimension (#354); ohne den Mapper bleiben die Listen leer.
		private ?DimensionDefaultMapper $links = null,
	) {
		parent::__construct($db, 'vbh_contribution_groups', ContributionGroup::class);
	}

	/**
	 * @param ContributionGroup[] $groups
	 * @return ContributionGroup[]
	 */
	private function withDefaults(array $groups): array {
		$ids = array_map(static fn (ContributionGroup $g): int => (int)$g->getId(), $groups);
		$defaults = $this->links?->findByOwners(DimensionDefaultMapper::CONTRIBUTION_GROUP, array_values($ids)) ?? [];
		foreach ($groups as $group) {
			$group->setDefaultsList($defaults[(int)$group->getId()] ?? []);
		}
		return $groups;
	}

	/** @return ContributionGroup[] */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('name', 'ASC');
		return $this->withDefaults($this->findEntities($qb));
	}

	public function find(int $id): ContributionGroup {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->withDefaults([$this->findEntity($qb)])[0];
	}

	/**
	 * Löst das Erlöskonto von Spendengruppen (#406): eines, wenn das Konto
	 * gelöscht wird, alle beim Zurücksetzen des Buchungsbestands. Danach gilt
	 * wieder das Standardkonto für Spenden.
	 */
	public function clearAccount(?int $accountId = null): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('account_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
		if ($accountId !== null) {
			$qb->where($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)));
		}
		$qb->executeStatement();
	}

	/**
	 * Löst die Vorgabe-Kostenstelle aller Gruppen. Gedacht für den Reset des
	 * Buchungsbestands: die Gruppen bleiben, die Kostenstellen verschwinden.
	 */
	public function clearBookingCostCenters(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('booking_cc_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
		$qb->executeStatement();
	}
}
