<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Rechnungen zur Zahlung durch den Verein (#498): eine weitere Antragsart in
 * `vbh_reimbursements`. Projekt, Fälligkeit und Kostenstelle sind nur bei ihr
 * gefüllt; bestehende Anträge bleiben unverändert.
 *
 * Der Index dient der Zugangsprüfung: sie fragt bei jedem Seitenaufruf, ob das
 * Konto eigene Einreichungen hat.
 */
class Version000205Date20270101120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('vbh_reimbursements')) {
			return null;
		}

		$table = $schema->getTable('vbh_reimbursements');
		$changed = false;
		if (!$table->hasColumn('project')) {
			$table->addColumn('project', Types::STRING, ['notnull' => false, 'length' => 255]);
			$changed = true;
		}
		if (!$table->hasColumn('due_date')) {
			$table->addColumn('due_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$changed = true;
		}
		if (!$table->hasColumn('cost_center_id')) {
			$table->addColumn('cost_center_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
			$changed = true;
		}
		if (!$table->hasIndex('vbh_reimb_submitter')) {
			$table->addIndex(['submitted_by'], 'vbh_reimb_submitter');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
