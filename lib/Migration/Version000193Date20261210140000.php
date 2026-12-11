<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Zähler je Zeitraum (#392): additiv `vbh_number_ranges.period_counters`, die
 * Zählerstände der Jahre (Monate), die gerade nicht der laufende Zeitraum des
 * Kreises sind, als JSON (`{"2026": 18}`). So laufen die Nummern zweier Jahre
 * nebeneinander, etwa wenn die Rechnungsnummer dem Leistungsjahr folgt.
 */
class Version000193Date20261210140000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_number_ranges')) {
			$t = $schema->getTable('vbh_number_ranges');
			if (!$t->hasColumn('period_counters')) {
				$t->addColumn('period_counters', Types::TEXT, ['notnull' => false]);
			}
		}

		return $schema;
	}
}
