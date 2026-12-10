<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Bankkonto je Rechnung (#428): additiv `vbh_invoices.bank_account_id`, das
 * Geldkonto, dessen IBAN die Rechnung nennt. Leer heißt wie bisher: das Konto
 * aus den Einstellungen (InvoiceBankAccountService).
 */
class Version000192Date20261210120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_invoices')) {
			$t = $schema->getTable('vbh_invoices');
			if (!$t->hasColumn('bank_account_id')) {
				$t->addColumn('bank_account_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
			}
		}

		return $schema;
	}
}
