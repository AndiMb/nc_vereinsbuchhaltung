<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Lastschrift von Konten außerhalb des EWR (#407): additiv an
 * `vbh_debit_items` die bei der Freigabe eingefrorene Anschrift des Zahlers
 * (`debtor_address`, JSON mit street/postalCode/city/country), damit die
 * pain.008 eines Laufs auch mit Anschrift byte-identisch nachrenderbar bleibt.
 * Nur für Konten außerhalb des EWR gefüllt, sonst NULL – ebenso für alle Posten
 * aus der Zeit vor dieser Migration.
 *
 * TEXT statt VARCHAR: die Länge hängt an vier Freitextfeldern des Mitglieds,
 * eine feste Grenze wäre auf MariaDB/PostgreSQL ein Abbruchgrund (Migration 191).
 */
class Version000197Date20261213120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vbh_debit_items')) {
			$t = $schema->getTable('vbh_debit_items');
			if (!$t->hasColumn('debtor_address')) {
				$t->addColumn('debtor_address', Types::TEXT, ['notnull' => false]);
			}
		}

		return $schema;
	}
}
