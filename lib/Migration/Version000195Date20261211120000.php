<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Zahlung aus dem Guthaben einer stornierten Rechnung (#398): additiv an
 * `vbh_invoice_payments` die Rechnung, von der die Zahlung übernommen wurde
 * (`source_invoice_id`), und wie viel dabei von welchem ihrer Konten kam
 * (`source_parts`, JSON wie `parts`).
 */
class Version000195Date20261211120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_invoice_payments')) {
			$t = $schema->getTable('vbh_invoice_payments');
			if (!$t->hasColumn('source_invoice_id')) {
				$t->addColumn('source_invoice_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
				$t->addIndex(['source_invoice_id'], 'vbh_invpay_source');
			}
			if (!$t->hasColumn('source_parts')) {
				$t->addColumn('source_parts', Types::TEXT, ['notnull' => false]);
			}
		}

		return $schema;
	}
}
