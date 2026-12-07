<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<InvoiceLine>
 */
class InvoiceLineMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
		// Vorgaben je Dimension (#354); ohne den Mapper bleiben die Listen leer.
		private ?DimensionDefaultMapper $links = null,
	) {
		parent::__construct($db, 'vbh_invoice_lines', InvoiceLine::class);
	}

	/**
	 * Schreibt die Zeile und ihre Vorgaben. Der Aufrufer hält die Transaktion.
	 *
	 * @param InvoiceLine $entity
	 * @return InvoiceLine
	 */
	public function insert(Entity $entity): Entity {
		$list = $entity instanceof InvoiceLine ? $entity->getDefaultsList() : [];
		$saved = parent::insert($entity);
		if ($list !== [] && $this->links !== null) {
			$this->links->replace(Application::BOOK, DimensionDefaultMapper::INVOICE_LINE, (int)$saved->getId(), $list);
		}
		return $saved;
	}

	/** @return InvoiceLine[] in Positionsreihenfolge */
	public function findByInvoice(int $invoiceId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('invoice_id', $qb->createNamedParameter($invoiceId, IQueryBuilder::PARAM_INT)))
			->orderBy('position', 'ASC')
			->addOrderBy('id', 'ASC');
		$entities = $this->findEntities($qb);
		$ids = array_map(static fn (InvoiceLine $l): int => (int)$l->getId(), $entities);
		$defaults = $this->links?->findByOwners(DimensionDefaultMapper::INVOICE_LINE, $ids) ?? [];
		foreach ($entities as $line) {
			$line->setDefaultsList($defaults[(int)$line->getId()] ?? []);
		}
		return $entities;
	}

	public function deleteByInvoice(int $invoiceId): void {
		if ($this->links !== null) {
			$ids = $this->idsOfInvoice($invoiceId);
			if ($ids !== []) {
				$this->links->deleteByOwners(DimensionDefaultMapper::INVOICE_LINE, $ids);
			}
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('invoice_id', $qb->createNamedParameter($invoiceId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/** @return list<int> */
	private function idsOfInvoice(int $invoiceId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('invoice_id', $qb->createNamedParameter($invoiceId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$ids = [];
		while (($id = $result->fetchOne()) !== false) {
			$ids[] = (int)$id;
		}
		$result->closeCursor();
		return $ids;
	}

	/** Löscht alle Zeilen. Gedacht für den Reset des Buchungsbestands. */
	public function deleteAll(): void {
		// Die Verknüpfungen räumt der Reset mit allen Vorgaben des Nutzers ab.
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName());
		$qb->executeStatement();
	}
}
