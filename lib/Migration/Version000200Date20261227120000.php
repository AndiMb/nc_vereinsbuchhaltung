<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Zusatzfelder der Mitglieder (#320): die Felder, die der Verein selbst
 * festlegt (`vbh_member_fields`), und ihre Werte als JSON am Mitglied
 * (`custom_values`, Feld-ID → Wert).
 */
class Version000200Date20261227120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('vbh_member_fields')) {
			$table = $schema->createTable('vbh_member_fields');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('options', Types::TEXT, ['notnull' => false]);
			$table->addColumn('show_in_list', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
		}

		if ($schema->hasTable('vbh_members')) {
			$members = $schema->getTable('vbh_members');
			if (!$members->hasColumn('custom_values')) {
				$members->addColumn('custom_values', Types::TEXT, ['notnull' => false]);
			}
		}

		return $schema;
	}
}
