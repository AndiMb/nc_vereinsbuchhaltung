<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Vorabinfo mit eigener Vorlage je Beitragsgruppe und Vermerk „vom Verein
 * informiert“ (#405), regelmäßige Spenden per SEPA (#406).
 *
 * Alles additiv: bestehende Gruppen bleiben Beitragsgruppen (`claim_type`
 * leer), bestehende Akten Mitglieder (`donor_only` 0).
 */
class Version000199Date20261223120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$columns = [
			'vbh_contribution_groups' => [
				'claim_type' => [Types::STRING, ['notnull' => false, 'length' => 16]],
				'account_id' => [Types::BIGINT, ['notnull' => false, 'length' => 20]],
				'prenotify_address' => [Types::STRING, ['notnull' => false, 'length' => 8]],
				'prenotify_subject' => [Types::STRING, ['notnull' => false, 'length' => 200]],
				'prenotify_body' => [Types::TEXT, ['notnull' => false]],
			],
			'vbh_assignments' => [
				'interval_amount_cents' => [Types::BIGINT, ['notnull' => false]],
			],
			'vbh_members' => [
				'donor_only' => [Types::SMALLINT, ['notnull' => true, 'default' => 0]],
			],
			'vbh_open_items' => [
				'prenotified_by' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			],
		];

		$changed = false;
		foreach ($columns as $tableName => $definitions) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			foreach ($definitions as $name => [$type, $columnOptions]) {
				if (!$table->hasColumn($name)) {
					$table->addColumn($name, $type, $columnOptions);
					$changed = true;
				}
			}
		}
		return $changed ? $schema : null;
	}
}
