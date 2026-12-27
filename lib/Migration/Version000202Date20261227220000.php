<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Bereich eines Zusatzfelds (#320): Überschrift, unter der es in der Akte steht. */
class Version000202Date20261227220000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_member_fields')) {
			$fields = $schema->getTable('vbh_member_fields');
			if (!$fields->hasColumn('section')) {
				$fields->addColumn('section', Types::STRING, ['notnull' => false, 'length' => 64]);
			}
		}

		return $schema;
	}
}
