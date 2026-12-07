<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Service\BudgetSource;
use PHPUnit\Framework\TestCase;

/**
 * Finanzplan: Ist aus einem Dimensionswert und "nicht zugeordnet" (#381).
 */
class BudgetSourceTest extends TestCase {

	private const ERTRAG = 4000;
	private const AUFWAND = 6000;
	private const BANK = 1200;

	private function account(int $id, string $type, string $name, bool $isBank = false): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber((string)$id);
		$account->setName($name);
		$account->setType($type);
		$account->setIsBank($isBank);
		return $account;
	}

	/** @return list<Account> */
	private function accounts(): array {
		return [
			$this->account(self::ERTRAG, 'income', 'Beiträge'),
			$this->account(self::AUFWAND, 'expense', 'Miete'),
			$this->account(self::BANK, 'asset', 'Bank', true),
		];
	}

	/** @return array{lineId:int, accountId:int, date:string, entryNo:?int, documentRef:?string, description:string, debit:int, credit:int, allocated:int} */
	private function line(int $id, int $accountId, string $date, int $debit, int $credit, int $allocated = 0): array {
		return [
			'lineId' => $id,
			'accountId' => $accountId,
			'date' => $date,
			'entryNo' => $id,
			'documentRef' => null,
			'description' => 'Zeile ' . $id,
			'debit' => $debit,
			'credit' => $credit,
			'allocated' => $allocated,
		];
	}

	public function testActualNettoNachKontonatur(): void {
		$actual = BudgetSource::actual($this->accounts(), [self::ERTRAG => ['debit' => 0, 'credit' => 9600000]]);
		$this->assertSame(9600000, $actual[self::ERTRAG]);
	}

	public function testGegenseiteMindertIst(): void {
		$actual = BudgetSource::actual($this->accounts(), [self::ERTRAG => ['debit' => 500000, 'credit' => 4800000]]);
		$this->assertSame(4300000, $actual[self::ERTRAG]);
	}

	public function testNichtBudgetierbareKontenFehlen(): void {
		$actual = BudgetSource::actual($this->accounts(), [self::BANK => ['debit' => 100, 'credit' => 0]]);
		$this->assertArrayNotHasKey(self::BANK, $actual);
	}

	public function testUnzugeordneteZeileZaehltVoll(): void {
		$r = BudgetSource::unallocated($this->accounts(), [$this->line(1, self::ERTRAG, '2027-01-05', 0, 10000)]);
		$this->assertSame(10000, $r['accounts'][0]['amount']);
		$this->assertSame(10000, $r['income']);
		$this->assertSame(0, $r['expense']);
		$this->assertCount(1, $r['lines']);
		$this->assertSame(10000, $r['lines'][0]['rest']);
		$this->assertSame(10000, $r['lines'][0]['lineAmount']);
	}

	public function testTeilzuordnungZaehltNurDenRest(): void {
		$r = BudgetSource::unallocated($this->accounts(), [$this->line(1, self::ERTRAG, '2027-01-05', 0, 10000, 6000)]);
		$this->assertSame(4000, $r['lines'][0]['rest']);
		$this->assertSame(4000, $r['accounts'][0]['amount']);
	}

	public function testVollZugeordnetFehlt(): void {
		$r = BudgetSource::unallocated($this->accounts(), [$this->line(1, self::ERTRAG, '2027-01-05', 0, 10000, 10000)]);
		$this->assertSame([], $r['accounts']);
		$this->assertSame([], $r['lines']);
	}

	public function testUeberzuordnungWirdGekappt(): void {
		$r = BudgetSource::unallocated($this->accounts(), [$this->line(1, self::ERTRAG, '2027-01-05', 0, 10000, 12000)]);
		$this->assertSame([], $r['accounts']);
		$this->assertSame([], $r['lines']);
	}

	public function testGegenbuchungImSollMindertNichtZugeordnet(): void {
		$r = BudgetSource::unallocated($this->accounts(), [
			$this->line(1, self::ERTRAG, '2027-01-05', 0, 10000),
			$this->line(2, self::ERTRAG, '2027-01-06', 3000, 0),
		]);
		$this->assertSame(7000, $r['accounts'][0]['amount']);
		$this->assertSame(7000, $r['income']);
		$this->assertCount(2, $r['lines']);
	}

	public function testBankzeilenFehlen(): void {
		$r = BudgetSource::unallocated($this->accounts(), [$this->line(1, self::BANK, '2027-01-05', 10000, 0)]);
		$this->assertSame([], $r['accounts']);
		$this->assertSame([], $r['lines']);
		$this->assertSame(0, $r['income']);
		$this->assertSame(0, $r['expense']);
	}

	public function testSortierung(): void {
		$r = BudgetSource::unallocated($this->accounts(), [
			$this->line(1, self::AUFWAND, '2027-03-01', 100, 0),
			$this->line(2, self::ERTRAG, '2027-05-01', 0, 100),
			$this->line(3, self::ERTRAG, '2027-01-01', 0, 100),
		]);
		$this->assertSame(
			[[self::ERTRAG, '2027-01-01'], [self::ERTRAG, '2027-05-01'], [self::AUFWAND, '2027-03-01']],
			array_map(static fn (array $l): array => [$l['accountId'], $l['date']], $r['lines']),
		);
		$this->assertSame([self::ERTRAG, self::AUFWAND], array_column($r['accounts'], 'accountId'));
		$this->assertSame(200, $r['income']);
		$this->assertSame(100, $r['expense']);
	}
}
