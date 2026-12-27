<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Ermäßigte Beitragsgruppen: dürfen Mitglieder die Ermäßigung selbst beantragen? Vorgabe: ja. */
class Version000203Date20261229090000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('vbh_contribution_groups')) {
			return null;
		}
		$groups = $schema->getTable('vbh_contribution_groups');
		if ($groups->hasColumn('self_apply')) {
			return null;
		}
		$groups->addColumn('self_apply', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
		return $schema;
	}
}
