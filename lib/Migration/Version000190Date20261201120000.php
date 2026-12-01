<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Buchungsdimensionen (#354): freie Dimensionen neben den Kostenstellen.
 *
 * `vbh_dimensions` trägt die Dimensionen eines Bestands; `vbh_booking_cc`
 * bekommt die Spalte `dimension_id`, mit der jeder Wert zu genau einer
 * Dimension gehört. Die Boolean-Spalten sind nullable (Oracle).
 *
 * postSchemaChange() legt je Bestand die Standarddimension an und ordnet ihr
 * alle bisherigen Werte zu. Wiederholbar: eine vorhandene Standarddimension
 * bleibt, zugeordnet wird nur, was noch `NULL` trägt.
 */
class Version000190Date20261201120000 extends SimpleMigrationStep {

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('vbh_dimensions')) {
			$table = $schema->createTable('vbh_dimensions');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('singular', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$table->addColumn('is_default', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id'], 'vbh_dim_user');
			$changed = true;
		}

		if ($schema->hasTable('vbh_booking_cc')) {
			$table = $schema->getTable('vbh_booking_cc');
			if (!$table->hasColumn('dimension_id')) {
				$table->addColumn('dimension_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
				$changed = true;
			}
			if (!$table->hasIndex('vbh_bcc_dim')) {
				$table->addIndex(['dimension_id'], 'vbh_bcc_dim');
				$changed = true;
			}
		}

		return $changed ? $schema : null;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('vbh_dimensions') || !$schema->hasTable('vbh_booking_cc')) {
			return;
		}

		$userIds = [Application::BOOK => true];
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('user_id')->from('vbh_booking_cc');
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$userIds[(string)$row['user_id']] = true;
		}
		$result->closeCursor();

		foreach (array_keys($userIds) as $userId) {
			$userId = (string)$userId;
			$defaultId = $this->defaultId($userId) ?? $this->createDefault($userId);

			$update = $this->db->getQueryBuilder();
			$update->update('vbh_booking_cc')
				->set('dimension_id', $update->createNamedParameter($defaultId, IQueryBuilder::PARAM_INT))
				->where($update->expr()->eq('user_id', $update->createNamedParameter($userId)))
				->andWhere($update->expr()->isNull('dimension_id'));
			$update->executeStatement();
		}
	}

	private function defaultId(string $userId): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('vbh_dimensions')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('is_default', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('id')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$id = $result->fetchOne();
		$result->closeCursor();
		return $id === false ? null : (int)$id;
	}

	private function createDefault(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('vbh_dimensions')
			->values([
				'user_id' => $qb->createNamedParameter($userId),
				'name' => $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
				'singular' => $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
				'sort_order' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'active' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
				'is_default' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			]);
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}
}
