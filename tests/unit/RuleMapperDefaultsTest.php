<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\RulePartMapper;
use OCA\Vereinsbuchhaltung\Service\FieldCipher;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Vorgaben je Dimension (#354) leben und sterben mit ihren Regeln und Teilen:
 * wer Regeln oder Teile löscht, räumt die Verknüpfungen mit ab.
 */
class RuleMapperDefaultsTest extends TestCase {

	private IDBConnection&MockObject $db;
	private DimensionDefaultMapper&MockObject $links;
	/** @var array<string, list<int>> Tabelle => IDs, die ein select('id') liefert */
	private array $ids = [];
	/** @var list<string> Tabellen, aus denen gelöscht wurde */
	private array $deletedFrom = [];
	/** @var list<array{0:string, 1:list<int>}> */
	private array $linkDeletes = [];

	protected function setUp(): void {
		$this->ids = [];
		$this->deletedFrom = [];
		$this->linkDeletes = [];
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
		$this->links = $this->createMock(DimensionDefaultMapper::class);
		$this->links->method('deleteByOwners')->willReturnCallback(function (string $type, array $ids): void {
			$this->linkDeletes[] = [$type, $ids];
		});
	}

	private function queryBuilder(): IQueryBuilder {
		$state = ['table' => null, 'op' => null];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnArgument(0);
		foreach (['select', 'selectDistinct', 'where', 'andWhere', 'orderBy', 'addOrderBy'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb, &$state): IQueryBuilder {
			$state['table'] = $table;
			return $qb;
		});
		$qb->method('delete')->willReturnCallback(function (string $table) use ($qb, &$state): IQueryBuilder {
			$state['table'] = $table;
			$state['op'] = 'delete';
			return $qb;
		});
		$qb->method('executeStatement')->willReturnCallback(function () use (&$state): int {
			$this->deletedFrom[] = (string)$state['table'];
			return 1;
		});
		$qb->method('executeQuery')->willReturnCallback(function () use (&$state): IResult {
			$rows = $this->ids[(string)$state['table']] ?? [];
			$result = $this->createMock(IResult::class);
			$result->method('fetchOne')->willReturnCallback(static function () use (&$rows): int|false {
				return array_shift($rows) ?? false;
			});
			return $result;
		});
		return $qb;
	}

	private function cipher(): FieldCipher {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instanz-secret');
		return new FieldCipher($config);
	}

	public function testDeleteAllForUserLoeschtVerknuepfungenVonRegelnUndTeilen(): void {
		$this->ids = ['vbh_rules' => [1, 2], 'vbh_rule_parts' => [10, 11]];
		$parts = new RulePartMapper($this->db, $this->links);
		(new RuleMapper($this->db, $this->cipher(), $parts, $this->links))->deleteAllForUser('book');

		$this->assertContains([DimensionDefaultMapper::RULE_PART, [10, 11]], $this->linkDeletes);
		$this->assertContains([DimensionDefaultMapper::RULE, [1, 2]], $this->linkDeletes);
		$this->assertSame(['vbh_rule_parts', 'vbh_rules'], $this->deletedFrom);
	}

	public function testDeleteByAccountLoeschtVerknuepfungenDerBetroffenenRegeln(): void {
		$this->ids = ['vbh_rules' => [1]];
		$parts = $this->createMock(RulePartMapper::class);
		$parts->method('ruleIdsByAccount')->willReturn([2, 1]);
		$parts->expects($this->exactly(2))->method('deleteByRule');
		(new RuleMapper($this->db, $this->cipher(), $parts, $this->links))->deleteByAccount('book', 5);

		$this->assertSame([[DimensionDefaultMapper::RULE, [2, 1]]], $this->linkDeletes);
	}

	public function testDeleteByRuleLoeschtVerknuepfungenDerTeile(): void {
		$this->ids = ['vbh_rule_parts' => [10, 11]];
		(new RulePartMapper($this->db, $this->links))->deleteByRule('book', 8);

		$this->assertSame([[DimensionDefaultMapper::RULE_PART, [10, 11]]], $this->linkDeletes);
		$this->assertSame(['vbh_rule_parts'], $this->deletedFrom);
	}

	public function testDeleteByRuleOhneTeileRuehrtVerknuepfungenNichtAn(): void {
		(new RulePartMapper($this->db, $this->links))->deleteByRule('book', 8);

		$this->assertSame([], $this->linkDeletes);
	}

	public function testOhneVerknuepfungsMapperBleibenDieListenLeer(): void {
		$this->ids = ['vbh_rule_parts' => [10]];
		(new RulePartMapper($this->db))->deleteByRule('book', 8);

		$this->assertSame([], $this->linkDeletes);
		$this->assertSame(['vbh_rule_parts'], $this->deletedFrom);
	}
}
