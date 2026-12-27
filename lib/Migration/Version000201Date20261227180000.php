<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Geburtsdatum der Mitglieder (#320), Grundlage der Geburtstagsliste. */
class Version000201Date20261227180000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_members')) {
			$members = $schema->getTable('vbh_members');
			if (!$members->hasColumn('birth_date')) {
				$members->addColumn('birth_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			}
		}

		return $schema;
	}
}
