<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceLineMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Vorgaben je Dimension (#354) leben und sterben mit ihren Rechnungszeilen.
 */
class InvoiceLineMapperDefaultsTest extends TestCase {

	private IDBConnection&MockObject $db;
	private DimensionDefaultMapper&MockObject $links;
	/** @var list<int> IDs, die ein select('id') liefert */
	private array $ids = [];
	private int $deletes = 0;
	/** @var list<array{0:string, 1:list<int>}> */
	private array $linkDeletes = [];

	protected function setUp(): void {
		$this->ids = [];
		$this->deletes = 0;
		$this->linkDeletes = [];
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
		$this->links = $this->createMock(DimensionDefaultMapper::class);
		$this->links->method('deleteByOwners')->willReturnCallback(function (string $type, array $ids): void {
			$this->linkDeletes[] = [$type, $ids];
		});
	}

	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnArgument(0);
		foreach (['select', 'from', 'where', 'delete'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}
		$qb->method('executeStatement')->willReturnCallback(function (): int {
			$this->deletes++;
			return 1;
		});
		$qb->method('executeQuery')->willReturnCallback(function (): IResult {
			$rows = $this->ids;
			$result = $this->createMock(IResult::class);
			$result->method('fetchOne')->willReturnCallback(static function () use (&$rows): int|false {
				return array_shift($rows) ?? false;
			});
			return $result;
		});
		return $qb;
	}

	public function testDeleteByInvoiceLoeschtDieVerknuepfungenDerZeilen(): void {
		$this->ids = [10, 11];
		(new InvoiceLineMapper($this->db, $this->links))->deleteByInvoice(5);

		$this->assertSame([[DimensionDefaultMapper::INVOICE_LINE, [10, 11]]], $this->linkDeletes);
		$this->assertSame(1, $this->deletes);
	}

	public function testDeleteByInvoiceOhneZeilenRuehrtVerknuepfungenNichtAn(): void {
		(new InvoiceLineMapper($this->db, $this->links))->deleteByInvoice(5);

		$this->assertSame([], $this->linkDeletes);
		$this->assertSame(1, $this->deletes);
	}

	public function testOhneVerknuepfungsMapperWirdNurDieZeileGeloescht(): void {
		$this->ids = [10];
		(new InvoiceLineMapper($this->db))->deleteByInvoice(5);

		$this->assertSame([], $this->linkDeletes);
		$this->assertSame(1, $this->deletes);
	}
}
