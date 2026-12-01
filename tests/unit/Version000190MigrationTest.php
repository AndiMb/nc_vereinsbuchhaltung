<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Migration\Version000190Date20261201120000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Buchungsdimensionen (#354): Tabelle `vbh_dimensions` und Spalte
 * `vbh_booking_cc.dimension_id` mit den vereinbarten Typen; ein zweiter Lauf
 * ändert nichts. Gegen einen gemockten Schema-Wrapper geprüft.
 */
class Version000190MigrationTest extends TestCase {

	/**
	 * @param bool $existing Tabelle, Spalte und Index sind schon da (zweiter Lauf)
	 * @param array<string, array{string, array<string, mixed>}> $columns hier landen die neuen Spalten je Tabelle.Spalte
	 * @param list<array{string, list<string>}> $indexes hier landen (Indexname, Spalten)
	 * @param list<string> $created hier landen neu angelegte Tabellen
	 */
	private function migrate(bool $existing, array &$columns, array &$indexes, array &$created): ?ISchemaWrapper {
		$recorder = function (string $tableName) use (&$columns, &$indexes, $existing) {
			$table = $this->createMock(\Doctrine\DBAL\Schema\Table::class);
			$table->method('hasColumn')->willReturn($existing);
			$table->method('hasIndex')->willReturn($existing);
			$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns, $tableName) {
				$columns[$tableName . '.' . $name] = [$type, $options];
				return new \Doctrine\DBAL\Schema\Column();
			});
			$table->method('addIndex')->willReturnCallback(function (array $cols, ?string $name = null) use (&$indexes, $table) {
				$indexes[] = [(string)$name, $cols];
				return $table;
			});
			$table->method('setPrimaryKey')->willReturnSelf();
			return $table;
		};

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $existing || $t === 'vbh_booking_cc');
		$schema->method('createTable')->willReturnCallback(static function (string $t) use (&$created, $recorder) {
			$created[] = $t;
			return $recorder($t);
		});
		$schema->method('getTable')->willReturnCallback(static fn (string $t) => $recorder($t));

		$migration = new Version000190Date20261201120000($this->createMock(IDBConnection::class));
		return $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testLegtTabelleSpalteUndIndizesAn(): void {
		$columns = $indexes = $created = [];
		$result = $this->migrate(false, $columns, $indexes, $created);

		$this->assertNotNull($result);
		$this->assertSame(['vbh_dimensions'], $created);
		$this->assertSame([
			'vbh_dimensions.id' => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
			'vbh_dimensions.user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'vbh_dimensions.name' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'vbh_dimensions.singular' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'vbh_dimensions.sort_order' => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
			'vbh_dimensions.active' => [Types::BOOLEAN, ['notnull' => false, 'default' => true]],
			'vbh_dimensions.is_default' => [Types::BOOLEAN, ['notnull' => false, 'default' => false]],
			'vbh_booking_cc.dimension_id' => [Types::BIGINT, ['notnull' => false, 'length' => 20]],
		], $columns);
		$this->assertSame([
			['vbh_dim_user', ['user_id']],
			['vbh_bcc_dim', ['dimension_id']],
		], $indexes);
	}

	public function testZweiterLaufAendertNichts(): void {
		$columns = $indexes = $created = [];
		$result = $this->migrate(true, $columns, $indexes, $created);

		$this->assertNull($result);
		$this->assertSame([], $created);
		$this->assertSame([], $columns);
		$this->assertSame([], $indexes);
	}
}
