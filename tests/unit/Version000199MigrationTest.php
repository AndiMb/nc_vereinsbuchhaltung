<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Migration\Version000199Date20261223120000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/** Spalten für Vorabinfo-Vorlage (#405) und Spenden (#406): nur, was fehlt, und nur in vorhandenen Tabellen. */
class Version000199MigrationTest extends TestCase {

	/**
	 * @param list<string> $tables
	 * @param list<string> $existing schon vorhandene Spalten
	 * @return array{0: bool, 1: list<string>} [Schema geändert, angelegte Spalten]
	 */
	private function run199(array $tables, array $existing = []): array {
		$table = new class($existing) {
			/** @var list<string> */
			public array $added = [];

			/** @param list<string> $existing */
			public function __construct(
				private array $existing,
			) {
			}

			public function hasColumn(string $name): bool {
				return in_array($name, $this->existing, true);
			}

			public function addColumn(string $name, string $type, array $options): void {
				$this->added[] = $name;
			}
		};
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => in_array($t, $tables, true));
		$schema->method('getTable')->willReturn($table);
		$result = (new Version000199Date20261223120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		return [$result !== null, $table->added];
	}

	public function testLegtFehlendeSpaltenAn(): void {
		[$changed, $added] = $this->run199(['vbh_contribution_groups', 'vbh_assignments', 'vbh_members', 'vbh_open_items'], ['claim_type']);

		$this->assertTrue($changed);
		$this->assertSame(['account_id', 'prenotify_address', 'prenotify_subject', 'prenotify_body', 'interval_amount_cents', 'donor_only', 'prenotified_by'], $added);
	}

	public function testZweiterLaufAendertNichts(): void {
		[$changed, $added] = $this->run199(['vbh_members', 'vbh_open_items'], ['donor_only', 'prenotified_by']);

		$this->assertFalse($changed);
		$this->assertSame([], $added);
	}
}
