<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEventMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/** Wer einen Auslagenantrag freigegeben hat – Grundlage dafür, dass niemand zweimal freigibt. */
class ReimbursementEventMapperTest extends TestCase {

	/** @param list<array<string, mixed>> $rows */
	private function mapper(array $rows): ReimbursementEventMapper {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnCallback(static function () use (&$rows) {
			return array_shift($rows) ?? false;
		});
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'addOrderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return new ReimbursementEventMapper($db);
	}

	/** PHP macht aus der Kennung „1001" als Array-Schlüssel eine Zahl; der strenge Vergleich fände sie dann nicht. */
	public function testKennungenAusZiffernBleibenZeichenketten(): void {
		$approved = static fn (string $uid): array => ['reimbursement_id' => '7', 'actor_uid' => $uid, 'action' => ReimbursementEvent::ACTION_APPROVED];

		$this->assertSame(['1001', 'alice'], $this->mapper([$approved('1001'), $approved('alice'), $approved('1001')])->approverUids(7));
	}
}
