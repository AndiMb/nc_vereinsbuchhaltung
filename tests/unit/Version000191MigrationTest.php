<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use Doctrine\DBAL\Schema\Column;
use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Migration\Version000191Date20261202120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Vorgaben und Pflicht je Dimension (#354, Etappe 3): die Tabellen
 * `vbh_dim_defaults` und `vbh_acc_req_dims` und die Übernahme der alten
 * Spalten für die Standarddimension.
 */
class Version000191MigrationTest extends TestCase {

	private const DEFAULT_DIM = 7;

	/**
	 * @param array<string, array{string, array<string, mixed>}> $columns
	 * @param list<array{string, list<string>}> $indexes
	 * @param list<string> $unique
	 * @param list<string> $created
	 */
	private function migrate(bool $existing, array &$columns, array &$indexes, array &$unique, array &$created): ?ISchemaWrapper {
		$recorder = function (string $tableName) use (&$columns, &$indexes, &$unique) {
			$table = $this->createMock(\Doctrine\DBAL\Schema\Table::class);
			$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns, $tableName) {
				$columns[$tableName . '.' . $name] = [$type, $options];
				return new \Doctrine\DBAL\Schema\Column();
			});
			$table->method('addIndex')->willReturnCallback(function (array $cols, ?string $name = null) use (&$indexes, $table) {
				$indexes[] = [(string)$name, $cols];
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, ?string $name = null) use (&$unique, $table) {
				$unique[] = (string)$name . ':' . implode(',', $cols);
				return $table;
			});
			$table->method('setPrimaryKey')->willReturnSelf();
			return $table;
		};

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($existing);
		$wide = $this->createMock(Column::class);
		$wide->method('getLength')->willReturn(Version000191Date20261202120000::OWNER_TYPE_LENGTH);
		$existingTable = $this->createMock(\Doctrine\DBAL\Schema\Table::class);
		$existingTable->method('hasColumn')->willReturn(true);
		$existingTable->method('getColumn')->willReturn($wide);
		$existingTable->expects($this->never())->method('changeColumn');
		$schema->method('getTable')->willReturn($existingTable);
		$schema->method('createTable')->willReturnCallback(static function (string $t) use (&$created, $recorder) {
			$created[] = $t;
			return $recorder($t);
		});

		$migration = new Version000191Date20261202120000($this->createMock(IDBConnection::class));
		return $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testLegtBeideTabellenMitIndizesAn(): void {
		$columns = $indexes = $unique = $created = [];
		$result = $this->migrate(false, $columns, $indexes, $unique, $created);

		$this->assertNotNull($result);
		$this->assertSame(['vbh_dim_defaults', 'vbh_acc_req_dims'], $created);
		$this->assertSame([
			'vbh_dim_defaults.id' => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
			'vbh_dim_defaults.user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'vbh_dim_defaults.owner_type' => [Types::STRING, ['notnull' => true, 'length' => 32]],
			'vbh_dim_defaults.owner_id' => [Types::BIGINT, ['notnull' => true, 'length' => 20]],
			'vbh_dim_defaults.value_id' => [Types::BIGINT, ['notnull' => true, 'length' => 20]],
			'vbh_acc_req_dims.id' => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
			'vbh_acc_req_dims.user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'vbh_acc_req_dims.account_id' => [Types::BIGINT, ['notnull' => true, 'length' => 20]],
			'vbh_acc_req_dims.dimension_id' => [Types::BIGINT, ['notnull' => true, 'length' => 20]],
		], $columns);
		$this->assertSame([
			['vbh_dd_owner', ['owner_type', 'owner_id']],
			['vbh_dd_value', ['value_id']],
			['vbh_dd_user', ['user_id']],
			['vbh_ard_user', ['user_id']],
		], $indexes);
		$this->assertSame(['vbh_ard_acc_dim:account_id,dimension_id'], $unique);
	}

	public function testZweiterLaufAendertNichts(): void {
		$columns = $indexes = $unique = $created = [];
		$result = $this->migrate(true, $columns, $indexes, $unique, $created);

		$this->assertNull($result);
		$this->assertSame([], $created);
		$this->assertSame([], $columns);
		$this->assertSame([], $indexes);
		$this->assertSame([], $unique);
	}

	/**
	 * Jede Trägerart muss in `owner_type` passen. SQLite prüft die Länge nicht,
	 * MariaDB und PostgreSQL brechen ab („contribution_group“ hat 18 Zeichen).
	 */
	public function testJedeTraegerartPasstInDieSpalte(): void {
		$types = (new \ReflectionClass(DimensionDefaultMapper::class))->getConstants();
		$this->assertNotEmpty($types);
		foreach ($types as $name => $type) {
			$this->assertLessThanOrEqual(Version000191Date20261202120000::OWNER_TYPE_LENGTH, strlen((string)$type), $name);
		}
	}

	/**
	 * Wer die Migration mit der zu kurzen Spalte schon (teilweise) gelaufen hat,
	 * bekommt sie beim nächsten Lauf verbreitert.
	 */
	public function testVerbreitertZuKurzeTraegerartSpalte(): void {
		$column = $this->createMock(Column::class);
		$column->method('getLength')->willReturn(16);
		$changed = [];
		$table = $this->createMock(\Doctrine\DBAL\Schema\Table::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $c) => $c === 'owner_type');
		$table->method('getColumn')->willReturn($column);
		$table->method('changeColumn')->willReturnCallback(function (string $c, array $options) use (&$changed, $table) {
			$changed[$c] = $options;
			return $table;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$migration = new Version000191Date20261202120000($this->createMock(IDBConnection::class));
		$result = $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertNotNull($result);
		$this->assertSame(['owner_type' => ['length' => Version000191Date20261202120000::OWNER_TYPE_LENGTH]], $changed);
	}

	/**
	 * Eine Datenbank im Speicher: `executeQuery()` liefert die Zeilen, die der Test je
	 * Tabelle vorgibt (Filter der Abfrage gelten nicht – der Test gibt nur Passendes vor);
	 * jedes `INSERT` landet mit seinen Werten im Log.
	 *
	 * @param array<string, list<array<string, mixed>>> $data
	 * @param list<array{string, array<string, mixed>}> $inserts
	 */
	private function runPost(array $data, array &$inserts): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$state = new \stdClass();
		$state->table = null;
		$state->insert = null;
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value) => $value);
		foreach (['select', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb, $state) {
			$state->table = $table;
			return $qb;
		});
		$qb->method('insert')->willReturnCallback(function (string $table) use ($qb, $state) {
			$state->insert = $table;
			return $qb;
		});
		$qb->method('values')->willReturnCallback(function (array $values) use ($qb, $state, &$inserts) {
			$inserts[] = [(string)$state->insert, $values];
			return $qb;
		});
		$qb->method('executeQuery')->willReturnCallback(function () use ($state, $data) {
			$rows = $data[(string)$state->table] ?? [];
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturnCallback(static function () use (&$rows) {
				return array_shift($rows) ?? false;
			});
			$first = $rows[0] ?? null;
			$result->method('fetchOne')->willReturn($first === null ? false : reset($first));
			return $result;
		});
		$qb->method('executeStatement')->willReturn(1);
		$qb->method('getLastInsertId')->willReturn(self::DEFAULT_DIM);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$table = $this->createMock(\Doctrine\DBAL\Schema\Table::class);
		$table->method('hasColumn')->willReturn(true);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		(new Version000191Date20261202120000($db))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/** @return array<string, list<array<string, mixed>>> */
	private function oldData(): array {
		return [
			'vbh_dimensions' => [['id' => self::DEFAULT_DIM]],
			'vbh_booking_cc' => [
				['id' => 11, 'dimension_id' => self::DEFAULT_DIM],
				['id' => 12, 'dimension_id' => null],
				['id' => 13, 'dimension_id' => self::DEFAULT_DIM],
				['id' => 14, 'dimension_id' => self::DEFAULT_DIM],
			],
			'vbh_rules' => [['id' => 5, 'user_id' => 'admin', 'cost_center_id' => 11]],
			'vbh_rule_parts' => [['id' => 7, 'user_id' => 'admin', 'cost_center_id' => 12]],
			'vbh_invoice_lines' => [['id' => 9, 'booking_cc_id' => 13]],
			'vbh_contribution_groups' => [['id' => 3, 'booking_cc_id' => 14]],
			'vbh_accounts' => [['id' => 21, 'user_id' => 'admin', 'cost_center_required' => 1]],
		];
	}

	public function testUebernimmtAlteSpaltenFuerDieStandarddimension(): void {
		$inserts = [];
		$this->runPost($this->oldData(), $inserts);

		$this->assertSame([
			['vbh_dim_defaults', ['user_id' => 'admin', 'owner_type' => 'rule', 'owner_id' => 5, 'value_id' => 11]],
			['vbh_dim_defaults', ['user_id' => 'admin', 'owner_type' => 'rule_part', 'owner_id' => 7, 'value_id' => 12]],
			['vbh_acc_req_dims', ['user_id' => 'admin', 'account_id' => 21, 'dimension_id' => self::DEFAULT_DIM]],
			['vbh_dim_defaults', ['user_id' => Application::BOOK, 'owner_type' => 'invoice_line', 'owner_id' => 9, 'value_id' => 13]],
			['vbh_dim_defaults', ['user_id' => Application::BOOK, 'owner_type' => 'contribution_group', 'owner_id' => 3, 'value_id' => 14]],
		], $inserts);
	}

	public function testLegtNichtsDoppeltAn(): void {
		$data = $this->oldData();
		// Regel 5 hat schon einen Eintrag für einen Wert der Standarddimension (Wert 12 liegt ohne Dimension).
		$data['vbh_dim_defaults'] = [['owner_type' => 'rule', 'owner_id' => 5, 'value_id' => 12]];
		$data['vbh_acc_req_dims'] = [['account_id' => 21, 'dimension_id' => self::DEFAULT_DIM]];
		$inserts = [];
		$this->runPost($data, $inserts);

		$types = array_map(static fn (array $i): string => $i[0] . ':' . ($i[1]['owner_type'] ?? 'account'), $inserts);
		$this->assertNotContains('vbh_dim_defaults:rule', $types);
		$this->assertNotContains('vbh_acc_req_dims:account', $types);
		$this->assertContains('vbh_dim_defaults:rule_part', $types);
	}

	public function testNullImSpiegelBringtNichtsZurueck(): void {
		$data = $this->oldData();
		$data['vbh_rules'] = [['id' => 5, 'user_id' => 'admin', 'cost_center_id' => null]];
		$inserts = [];
		$this->runPost($data, $inserts);

		foreach ($inserts as [$table, $values]) {
			$this->assertFalse($table === 'vbh_dim_defaults' && $values['owner_type'] === 'rule', 'Für Regel 5 darf nichts entstehen.');
		}
	}

	public function testLegtFehlendeStandarddimensionAn(): void {
		$data = $this->oldData();
		$data['vbh_dimensions'] = [];
		$inserts = [];
		$this->runPost($data, $inserts);

		$dimensions = array_values(array_filter($inserts, static fn (array $i): bool => $i[0] === 'vbh_dimensions'));
		// Ein Bestand für `admin`, einer für `Application::BOOK` (Rechnungspositionen, Beitragsgruppen).
		$this->assertCount(2, $dimensions);
		$this->assertTrue($dimensions[0][1]['is_default']);
		$this->assertSame('admin', $dimensions[0][1]['user_id']);
	}
}
