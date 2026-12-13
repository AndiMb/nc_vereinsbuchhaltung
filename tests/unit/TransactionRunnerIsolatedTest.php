<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Abgegrenzter Teilschritt einer laufenden Transaktion: scheitert er, rollt
 * nur er zurück. Ohne das schriebe ein „versuch es, sonst eben nicht“ (der
 * Kontoauszugsimport je Zeile) eine halbe Zuordnung mit dem Rest fest.
 */
class TransactionRunnerIsolatedTest extends TestCase {

	private IDBConnection&MockObject $db;
	/** @var list<string> */
	private array $log = [];

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('beginTransaction')->willReturnCallback(function (): void {
			$this->log[] = 'BEGIN';
		});
		$this->db->method('commit')->willReturnCallback(function (): void {
			$this->log[] = 'COMMIT';
		});
		$this->db->method('rollBack')->willReturnCallback(function (): void {
			$this->log[] = 'ROLLBACK';
		});
		$this->db->method('executeStatement')->willReturnCallback(function (string $sql): int {
			$this->log[] = $sql;
			return 0;
		});
	}

	public function testGescheiterterTeilschrittRolltNurSichSelbstZurueck(): void {
		$runner = new TransactionRunner($this->db);
		$ran = [];

		$runner->run(function () use ($runner, &$ran): void {
			$runner->afterCommit(function () use (&$ran): void {
				$ran[] = 'aussen';
			});
			$caught = null;
			try {
				$runner->runIsolated(function () use ($runner, &$ran): void {
					$runner->afterCommit(function () use (&$ran): void {
						$ran[] = 'innen';
					});
					$runner->afterRollback(function () use (&$ran): void {
						$ran[] = 'aufgeraeumt';
					});
					throw new \RuntimeException('mittendrin gescheitert');
				});
			} catch (\RuntimeException $e) {
				$caught = $e->getMessage();
			}
			// Die Exception kommt beim Aufrufer an, die äußere Transaktion läuft weiter.
			$this->assertSame('mittendrin gescheitert', $caught);
			$this->assertTrue($runner->isActive());
		});

		$this->assertSame(['BEGIN', 'SAVEPOINT vbh_sp_1', 'ROLLBACK TO SAVEPOINT vbh_sp_1', 'RELEASE SAVEPOINT vbh_sp_1', 'COMMIT'], $this->log);
		// Die Aufgabe des Teilschritts ist verfallen, seine Aufräumarbeit lief sofort.
		$this->assertSame(['aufgeraeumt', 'aussen'], $ran);
	}

	public function testGelungenerTeilschrittGehoertZurAeusserenTransaktion(): void {
		$runner = new TransactionRunner($this->db);
		$ran = [];

		$result = $runner->run(function () use ($runner, &$ran): string {
			return $runner->runIsolated(function () use ($runner, &$ran): string {
				$runner->afterCommit(function () use (&$ran): void {
					$ran[] = 'innen';
				});
				return 'ok';
			});
		});

		$this->assertSame('ok', $result);
		$this->assertSame(['BEGIN', 'SAVEPOINT vbh_sp_1', 'RELEASE SAVEPOINT vbh_sp_1', 'COMMIT'], $this->log);
		$this->assertSame(['innen'], $ran);
	}

	public function testOhneLaufendeTransaktionIstEsEineGewoehnliche(): void {
		$runner = new TransactionRunner($this->db);

		$this->assertSame(7, $runner->runIsolated(static fn (): int => 7));
		$this->assertSame(['BEGIN', 'COMMIT'], $this->log);
	}
}
