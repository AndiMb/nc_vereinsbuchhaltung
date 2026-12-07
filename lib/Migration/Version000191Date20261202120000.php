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
 * Vorgaben und Pflicht je Dimension (#354, Etappe 3).
 *
 * `vbh_dim_defaults` trägt die vorbelegten Werte von Regeln, Regelteilen,
 * Rechnungspositionen und Beitragsgruppen (mehrere je Träger, höchstens einer je
 * Dimension); `vbh_acc_req_dims` die Dimensionen, in denen ein Konto eine
 * Zuordnung verlangt.
 *
 * postSchemaChange() übernimmt die alten Spalten (`cost_center_id`,
 * `booking_cc_id`, `cost_center_required`) für die Standarddimension. Die alten
 * Spalten bleiben als Spiegel stehen. Wiederholbar: wer für die
 * Standarddimension schon einen Eintrag hat, bekommt keinen zweiten, und ein
 * `NULL` im Spiegel legt nichts an.
 */
class Version000191Date20261202120000 extends SimpleMigrationStep {

	/** Länge von `vbh_dim_defaults.owner_type`; jede Trägerart in DimensionDefaultMapper muss hineinpassen. */
	public const OWNER_TYPE_LENGTH = 32;

	/**
	 * Alte Spalten, die in die Vorgaben übergehen: Tabelle, Spalte, Trägerart, Besitzerspalte.
	 * Rechnungspositionen und Beitragsgruppen haben keine `user_id` und gehören `Application::BOOK`.
	 */
	private const DEFAULT_SOURCES = [
		['vbh_rules', 'cost_center_id', 'rule', 'user_id'],
		['vbh_rule_parts', 'cost_center_id', 'rule_part', 'user_id'],
		['vbh_invoice_lines', 'booking_cc_id', 'invoice_line', null],
		['vbh_contribution_groups', 'booking_cc_id', 'contribution_group', null],
	];

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('vbh_dim_defaults')) {
			$table = $schema->createTable('vbh_dim_defaults');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('owner_type', Types::STRING, ['notnull' => true, 'length' => self::OWNER_TYPE_LENGTH]);
			$table->addColumn('owner_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('value_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['owner_type', 'owner_id'], 'vbh_dd_owner');
			$table->addIndex(['value_id'], 'vbh_dd_value');
			$table->addIndex(['user_id'], 'vbh_dd_user');
			$changed = true;
		} else {
			// Erste Fassung hatte 16 Zeichen – zu kurz für „contribution_group“.
			// SQLite ignoriert das, MariaDB/PostgreSQL brechen ab; hier nachziehen.
			$table = $schema->getTable('vbh_dim_defaults');
			if ($table->hasColumn('owner_type') && (int)$table->getColumn('owner_type')->getLength() < self::OWNER_TYPE_LENGTH) {
				$table->changeColumn('owner_type', ['length' => self::OWNER_TYPE_LENGTH]);
				$changed = true;
			}
		}

		if (!$schema->hasTable('vbh_acc_req_dims')) {
			$table = $schema->createTable('vbh_acc_req_dims');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('account_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('dimension_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['account_id', 'dimension_id'], 'vbh_ard_acc_dim');
			$table->addIndex(['user_id'], 'vbh_ard_user');
			$changed = true;
		}

		return $changed ? $schema : null;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		foreach (['vbh_dim_defaults', 'vbh_acc_req_dims', 'vbh_dimensions', 'vbh_booking_cc'] as $required) {
			if (!$schema->hasTable($required)) {
				return;
			}
		}

		// Träger je Bestand: Trägerart => [Träger-ID => Wert-ID]; Konten getrennt.
		/** @var array<string, array<string, array<int, int>>> $carriers */
		$carriers = [];
		/** @var array<string, list<int>> $accounts */
		$accounts = [];

		foreach (self::DEFAULT_SOURCES as [$table, $column, $type, $userColumn]) {
			if (!$schema->hasTable($table) || !$schema->getTable($table)->hasColumn($column)) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$qb->select(...array_values(array_filter(['id', $userColumn, $column])))
				->from($table)
				->where($qb->expr()->isNotNull($column));
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				if ($row[$column] === null) {
					continue;
				}
				$userId = $userColumn === null ? Application::BOOK : (string)$row[$userColumn];
				$carriers[$userId][$type][(int)$row['id']] = (int)$row[$column];
			}
			$result->closeCursor();
		}

		if ($schema->hasTable('vbh_accounts') && $schema->getTable('vbh_accounts')->hasColumn('cost_center_required')) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'user_id', 'cost_center_required')
				->from('vbh_accounts')
				->where($qb->expr()->eq('cost_center_required', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				if (empty($row['cost_center_required'])) {
					continue;
				}
				$accounts[(string)$row['user_id']][] = (int)$row['id'];
			}
			$result->closeCursor();
		}

		foreach (array_unique(array_merge(array_keys($carriers), array_keys($accounts))) as $userId) {
			$userId = (string)$userId;
			$defaultId = $this->defaultId($userId) ?? $this->createDefault($userId);

			$this->takeOverDefaults($userId, $defaultId, $carriers[$userId] ?? []);
			$this->takeOverRequired($userId, $defaultId, $accounts[$userId] ?? []);
		}
	}

	/**
	 * @param array<string, array<int, int>> $byType Trägerart => [Träger-ID => Wert-ID]
	 */
	private function takeOverDefaults(string $userId, int $defaultId, array $byType): void {
		if ($byType === []) {
			return;
		}

		// Werte der Standarddimension (`dimension_id` NULL zählt dazu).
		$inDefault = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'dimension_id')
			->from('vbh_booking_cc')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			if ($row['dimension_id'] === null || (int)$row['dimension_id'] === $defaultId) {
				$inDefault[(int)$row['id']] = true;
			}
		}
		$result->closeCursor();

		// Träger, die schon einen Eintrag der Standarddimension haben.
		$covered = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('owner_type', 'owner_id', 'value_id')
			->from('vbh_dim_defaults')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			if (isset($inDefault[(int)$row['value_id']])) {
				$covered[(string)$row['owner_type']][(int)$row['owner_id']] = true;
			}
		}
		$result->closeCursor();

		foreach ($byType as $type => $owners) {
			foreach ($owners as $ownerId => $valueId) {
				if (isset($covered[$type][$ownerId]) || !isset($inDefault[$valueId])) {
					continue;
				}
				$insert = $this->db->getQueryBuilder();
				$insert->insert('vbh_dim_defaults')
					->values([
						'user_id' => $insert->createNamedParameter($userId),
						'owner_type' => $insert->createNamedParameter($type),
						'owner_id' => $insert->createNamedParameter($ownerId, IQueryBuilder::PARAM_INT),
						'value_id' => $insert->createNamedParameter($valueId, IQueryBuilder::PARAM_INT),
					]);
				$insert->executeStatement();
			}
		}
	}

	/**
	 * @param list<int> $accountIds
	 */
	private function takeOverRequired(string $userId, int $defaultId, array $accountIds): void {
		if ($accountIds === []) {
			return;
		}

		$known = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('account_id', 'dimension_id')
			->from('vbh_acc_req_dims')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			if ((int)$row['dimension_id'] === $defaultId) {
				$known[(int)$row['account_id']] = true;
			}
		}
		$result->closeCursor();

		foreach ($accountIds as $accountId) {
			if (isset($known[$accountId])) {
				continue;
			}
			$insert = $this->db->getQueryBuilder();
			$insert->insert('vbh_acc_req_dims')
				->values([
					'user_id' => $insert->createNamedParameter($userId),
					'account_id' => $insert->createNamedParameter($accountId, IQueryBuilder::PARAM_INT),
					'dimension_id' => $insert->createNamedParameter($defaultId, IQueryBuilder::PARAM_INT),
				]);
			$insert->executeStatement();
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
