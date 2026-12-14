<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Migration\Version000198Date20261214120000;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Nachträgliche Übernahme jährlicher Alt-Beiträge als Jahresbeträge (Issue #447): hier die
 * Bedingungen, unter denen der Schritt nichts anfasst. Die Planung prüft
 * LegacyContributionPlannerTest, den Datenteil ein Lauf gegen eine Instanz mit Alt-Tabelle.
 */
class Version000198MigrationTest extends TestCase {

	/** @param list<string> $tables Tabellen im Schema */
	private function run198(array $tables, bool $physical): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn($physical);
		$db->expects($this->never())->method('getQueryBuilder');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => in_array($t, $tables, true));

		$step = new Version000198Date20261214120000($db);
		$this->assertNull($step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []), 'kein Schema-Eingriff');
		$step->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testOhneAltTabelleTutDerSchrittNichts(): void {
		$this->run198(['vbh_members', 'vbh_mandates', 'vbh_mandate_events', 'vbh_assignments', 'vbh_assignment_events', 'vbh_contribution_groups', 'vbh_tasks'], false);
	}

	public function testOhneNeuesModellTutDerSchrittNichts(): void {
		$this->run198(['vbh_membership_fees'], true);
	}
}
