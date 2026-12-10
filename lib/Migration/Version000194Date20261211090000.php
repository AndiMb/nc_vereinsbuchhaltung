<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Rabattkonto (#403): additiv an `vbh_invoice_payments` die Begleitbuchung
 * „Rabattkonto an Erlöskonto" einer Zahlung (`discount_journal_id`) und ihre
 * Aufteilung auf die Erlöskonten (`discount_parts`, JSON wie `parts`).
 */
class Version000194Date20261211090000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_invoice_payments')) {
			$t = $schema->getTable('vbh_invoice_payments');
			if (!$t->hasColumn('discount_journal_id')) {
				$t->addColumn('discount_journal_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
				$t->addIndex(['discount_journal_id'], 'vbh_invpay_discj');
			}
			if (!$t->hasColumn('discount_parts')) {
				$t->addColumn('discount_parts', Types::TEXT, ['notnull' => false]);
			}
		}

		return $schema;
	}
}
