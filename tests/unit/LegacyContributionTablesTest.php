<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Migration\Version000157Date20261004130000;
use OCA\Vereinsbuchhaltung\Service\LegacyContributionTables;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Zurücksetzen und Anonymisierung erreichen die Alt-Tabellen des früheren
 * Beitragsmoduls (Issue #450).
 */
class LegacyContributionTablesTest extends TestCase {

	/** @var list<string> Tabellen, auf die ein DELETE lief */
	private array $deleted = [];

	/** @param list<string> $existing Tabellen, die es in der Datenbank gibt */
	private function tables(array $existing): LegacyContributionTables {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturnCallback(static fn (string $table): bool => in_array($table, $existing, true));
		$db->method('getQueryBuilder')->willReturnCallback(function (): IQueryBuilder {
			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('delete')->willReturnCallback(function (string $table) use ($qb): IQueryBuilder {
				$this->deleted[] = $table;
				return $qb;
			});
			$qb->method('where')->willReturnSelf();
			$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
			$qb->method('executeStatement')->willReturn(1);
			return $qb;
		});
		return new LegacyContributionTables($db);
	}

	public function testDieListenDeckenAlleAltTabellenAb(): void {
		$this->assertEqualsCanonicalizing(
			Version000157Date20261004130000::LEGACY_TABLES,
			array_merge(LegacyContributionTables::BATCH_TABLES, LegacyContributionTables::MEMBER_TABLES),
		);
	}

	public function testOhneAltTabellenPassiertNichts(): void {
		$tables = $this->tables([]);
		$tables->deleteBatches();
		$tables->deleteForMember(42);

		$this->assertSame([], $this->deleted);
	}

	public function testZuruecksetzenLeertDieAltenSammeleinzuegePostenZuerst(): void {
		$this->tables(Version000157Date20261004130000::LEGACY_TABLES)->deleteBatches();

		$this->assertSame(['vbh_sepa_batch_items', 'vbh_sepa_batches'], $this->deleted);
	}

	public function testAnonymisierungLoeschtAlteMandateUndBeitraegeDesMitglieds(): void {
		$this->tables(['vbh_sepa_mandates'])->deleteForMember(42);

		$this->assertSame(['vbh_sepa_mandates'], $this->deleted, 'nur vorhandene Tabellen');
	}
}
