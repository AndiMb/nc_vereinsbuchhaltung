<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredAllocationRules;
use PHPUnit\Framework\TestCase;

/**
 * Pflicht-Dimensionen eines Kontos (Issue #429): eine Zeile erfüllt die
 * Pflicht erst, wenn jede Pflicht-Dimension ihren vollen Betrag trägt.
 *
 * Konto 10 verlangt Dimension 1, Konto 11 die Dimensionen 1 und 2. Die Werte
 * 100/101 gehören zu Dimension 1, 200 zu Dimension 2.
 */
class RequiredAllocationRulesTest extends TestCase {

	private const REQUIRED = [10 => [1], 11 => [1, 2]];
	private const DIMENSION_OF = [100 => 1, 101 => 1, 200 => 2];

	/**
	 * @param list<array<string, mixed>> $lines
	 * @return array{accountId:int, dimensionId:int, missingCents:int}|null
	 */
	private function gap(array $lines): ?array {
		return RequiredAllocationRules::firstGap($lines, self::REQUIRED, self::DIMENSION_OF);
	}

	public function testVolleAbdeckungIstKeineLuecke(): void {
		$this->assertNull($this->gap([
			['accountId' => 10, 'amountCents' => 10000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 4000], ['costCenterId' => 101, 'amountCents' => 6000]]],
		]));
	}

	public function testFehlenderSchluesselZaehltAlsLeer(): void {
		$this->assertSame(
			['accountId' => 10, 'dimensionId' => 1, 'missingCents' => 10000],
			$this->gap([['accountId' => 10, 'amountCents' => 10000]]),
		);
	}

	public function testTeilweiseVerteilungNenntDenRest(): void {
		$this->assertSame(
			['accountId' => 10, 'dimensionId' => 1, 'missingCents' => 7000],
			$this->gap([['accountId' => 10, 'amountCents' => 10000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 3000]]]]),
		);
	}

	public function testZweitePflichtDimensionFehlt(): void {
		$this->assertSame(
			['accountId' => 11, 'dimensionId' => 2, 'missingCents' => 5000],
			$this->gap([['accountId' => 11, 'amountCents' => 5000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 5000]]]]),
		);
	}

	public function testWerteAndererDimensionZaehlenNicht(): void {
		$this->assertSame(
			['accountId' => 10, 'dimensionId' => 1, 'missingCents' => 5000],
			$this->gap([['accountId' => 10, 'amountCents' => 5000, 'allocations' => [['costCenterId' => 200, 'amountCents' => 5000]]]]),
		);
	}

	public function testKontoOhnePflichtWirdUebergangen(): void {
		$this->assertNull($this->gap([['accountId' => 99, 'amountCents' => 5000]]));
	}

	public function testNullbetragWirdUebergangen(): void {
		$this->assertNull($this->gap([['accountId' => 10, 'amountCents' => 0]]));
	}

	public function testDieErsteLueckeGewinnt(): void {
		$this->assertSame(
			['accountId' => 10, 'dimensionId' => 1, 'missingCents' => 100],
			$this->gap([
				['accountId' => 99, 'amountCents' => 5000],
				['accountId' => 10, 'amountCents' => 100, 'allocations' => []],
				['accountId' => 11, 'amountCents' => 200, 'allocations' => []],
			]),
		);
	}
}
