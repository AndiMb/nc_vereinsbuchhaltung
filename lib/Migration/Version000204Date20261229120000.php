<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Mitglieder, Ausbau (#320): Zusatzfelder als Pflichtfeld (`mandatory`) und in
 * der Statistik (`show_in_stats`), dazu die Dokumente der Mitglieder
 * (`vbh_member_documents`).
 */
class Version000204Date20261229120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_member_fields')) {
			$fields = $schema->getTable('vbh_member_fields');
			foreach (['mandatory', 'show_in_stats'] as $column) {
				if (!$fields->hasColumn($column)) {
					$fields->addColumn($column, Types::SMALLINT, ['notnull' => true, 'default' => 0]);
				}
			}
		}

		if (!$schema->hasTable('vbh_member_documents')) {
			$table = $schema->createTable('vbh_member_documents');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('member_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 128]);
			$table->addColumn('file_name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('mime_type', Types::STRING, ['notnull' => true, 'length' => 128]);
			$table->addColumn('uploaded_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('uploaded_at', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['member_id'], 'vbh_memdoc_member');
		}

		return $schema;
	}
}
