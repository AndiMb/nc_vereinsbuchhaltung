<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Beitragspausen (`vbh_member_pauses`) und ermäßigte Beitragsgruppen: die
 * Gruppe nennt ihre normale Gruppe (`fallback_group_id`) und die Art des
 * Nachweises, die Zuweisung die laufende Frist (`proof_due`), die Nachweise
 * selbst stehen in `vbh_reduction_proofs`.
 */
class Version000202Date20261228090000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('vbh_member_pauses')) {
			$table = $schema->createTable('vbh_member_pauses');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('member_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('start_month', Types::STRING, ['notnull' => true, 'length' => 7]);
			$table->addColumn('end_month', Types::STRING, ['notnull' => false, 'length' => 7]);
			$table->addColumn('end_notified_at', Types::STRING, ['notnull' => false, 'length' => 32]);
			$table->addColumn('created_at', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['member_id'], 'vbh_pause_member');
		}

		if (!$schema->hasTable('vbh_reduction_proofs')) {
			$table = $schema->createTable('vbh_reduction_proofs');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('assignment_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('group_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('member_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('file_name', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('mime_type', Types::STRING, ['notnull' => false, 'length' => 128]);
			$table->addColumn('valid_until', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('reject_reason', Types::TEXT, ['notnull' => false]);
			$table->addColumn('uploaded_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('uploaded_at', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('reviewed_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('reviewed_at', Types::STRING, ['notnull' => false, 'length' => 32]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['assignment_id'], 'vbh_redproof_assign');
			$table->addIndex(['member_id'], 'vbh_redproof_member');
		}

		if ($schema->hasTable('vbh_contribution_groups')) {
			$groups = $schema->getTable('vbh_contribution_groups');
			if (!$groups->hasColumn('fallback_group_id')) {
				$groups->addColumn('fallback_group_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
			}
			if (!$groups->hasColumn('proof_hint')) {
				$groups->addColumn('proof_hint', Types::STRING, ['notnull' => false, 'length' => 128]);
			}
		}

		if ($schema->hasTable('vbh_assignments')) {
			$assignments = $schema->getTable('vbh_assignments');
			if (!$assignments->hasColumn('proof_due')) {
				$assignments->addColumn('proof_due', Types::STRING, ['notnull' => false, 'length' => 10]);
			}
		}

		return $schema;
	}
}
