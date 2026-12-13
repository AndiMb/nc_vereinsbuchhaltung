<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Buchungsvorschläge anderer Apps (#321).
 *
 * `vbh_proposals` hält, was andere Apps über die öffentliche Schnittstelle
 * liefern: je (Buch, `external_ref`) genau einen Vorschlag, der offen ist,
 * gebucht oder verworfen wurde. `journal_id` zeigt auf den Buchungssatz, der
 * einen gebuchten Vorschlag erfüllt. Die Tabelle berührt weder `vbh_bank_tx`
 * noch `vbh_journal`; Zeiger auf Buchungssätze und Belege sind lose.
 *
 * `source` ist nullbar: Oracle behandelt eine leere Zeichenkette als NULL.
 */
class Version000196Date20261212120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_proposals')) {
			return null;
		}

		$table = $schema->createTable('vbh_proposals');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('external_ref', Types::STRING, ['notnull' => true, 'length' => 190]);
		$table->addColumn('proposal_date', Types::DATE, ['notnull' => true]);
		$table->addColumn('amount_cents', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('description', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('account_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
		$table->addColumn('cost_center_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
		$table->addColumn('group_key', Types::STRING, ['notnull' => false, 'length' => 190]);
		$table->addColumn('source', Types::STRING, ['notnull' => false, 'length' => 64]);
		$table->addColumn('file_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('journal_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
		$table->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'external_ref'], 'vbh_prop_ref');
		$table->addIndex(['user_id', 'status'], 'vbh_prop_status');
		$table->addIndex(['user_id', 'journal_id'], 'vbh_prop_journal');

		return $schema;
	}
}
