<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Migration\Version000190Date20261201120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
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

	/**
	 * Der Nachlauf legt je Bestand die Standarddimension an und ordnet ihr alle
	 * Werte ohne Dimension fest zu – unabhängig davon, ob später ein Abruf
	 * vorbeikommt (der ordnet seit #354 nur noch zu, wenn er selbst anlegt).
	 */
	public function testNachlaufOrdnetAlteWerteDerNeuenStandarddimensionZu(): void {
		$log = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, $value): string => $column . '=' . $value);
		$expr->method('isNull')->willReturnCallback(static fn (string $column): string => $column . ' IS NULL');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => var_export($value, true));
		foreach (['select', 'selectDistinct', 'from', 'orderBy', 'setMaxResults', 'values'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('insert')->willReturnCallback(function (string $table) use ($qb, &$log) {
			$log[] = 'INSERT ' . $table;
			return $qb;
		});
		$qb->method('update')->willReturnCallback(function (string $table) use ($qb, &$log) {
			$log[] = 'UPDATE ' . $table;
			return $qb;
		});
		$qb->method('set')->willReturnCallback(function (string $column, string $value) use ($qb, &$log) {
			$log[] = 'SET ' . $column . '=' . $value;
			return $qb;
		});
		$qb->method('where')->willReturnCallback(function (string $condition) use ($qb, &$log) {
			$log[] = 'WHERE ' . $condition;
			return $qb;
		});
		$qb->method('andWhere')->willReturnCallback(function (string $condition) use ($qb, &$log) {
			$log[] = 'AND ' . $condition;
			return $qb;
		});
		$qb->method('executeQuery')->willReturnCallback(function () {
			$result = $this->createMock(IResult::class);
			// Ein Bestand mit alten Werten (erste Abfrage), noch ohne Standarddimension (zweite).
			$result->method('fetch')->willReturnOnConsecutiveCalls(['user_id' => Application::BOOK], false);
			$result->method('fetchOne')->willReturn(false);
			return $result;
		});
		$qb->method('executeStatement')->willReturn(1);
		$qb->method('getLastInsertId')->willReturn(7);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);

		(new Version000190Date20261201120000($db))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(1, count(array_keys($log, 'INSERT vbh_dimensions', true)), 'Je Bestand genau eine Standarddimension.');
		$update = array_search('UPDATE vbh_booking_cc', $log, true);
		$this->assertNotFalse($update, 'Die alten Werte werden fest zugeordnet. Log: ' . implode(', ', $log));
		$this->assertSame([
			'UPDATE vbh_booking_cc',
			'SET dimension_id=7',
			'WHERE user_id=' . var_export(Application::BOOK, true),
			'AND dimension_id IS NULL',
		], array_slice($log, (int)$update, 4));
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
