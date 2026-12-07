<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Service\BudgetSourceResolver;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Gemeinsame Quellen-Logik von Finanzplan und Gliederungsbericht (#381).
 */
class BudgetSourceResolverTest extends TestCase {

	private const USER = 'anna';

	private LineAllocationMapper&MockObject $allocations;
	private BookingCostCenterMapper&MockObject $values;
	private DimensionService&MockObject $dimensions;

	protected function setUp(): void {
		$this->allocations = $this->createMock(LineAllocationMapper::class);
		$this->values = $this->createMock(BookingCostCenterMapper::class);
		$this->dimensions = $this->createMock(DimensionService::class);
	}

	private function resolver(): BudgetSourceResolver {
		return new BudgetSourceResolver($this->allocations, $this->values, $this->dimensions);
	}

	private function value(int $id, string $code, string $name): BookingCostCenter {
		$value = new BookingCostCenter();
		$value->setId($id);
		$value->setCode($code);
		$value->setName($name);
		return $value;
	}

	private function dimension(int $id, string $name, string $singular, bool $default = false): Dimension {
		$dimension = new Dimension();
		$dimension->setId($id);
		$dimension->setName($name);
		$dimension->setSingular($singular);
		$dimension->setIsDefault($default);
		return $dimension;
	}

	private function account(int $id, string $type, bool $bank = false): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber((string)$id);
		$account->setName('Konto ' . $id);
		$account->setType($type);
		$account->setIsBank($bank);
		return $account;
	}

	public function testResolveLiefertQuelleUndAlleWerteDerDimension(): void {
		$budgetjahr = $this->dimension(2, 'Budgetjahr', 'Jahr');
		$standard = $this->dimension(1, '', '', true);
		$this->values->method('find')->willReturn($this->value(7, '2028', 'Budget 2028'));
		$this->values->method('findAll')->willReturn([
			$this->value(7, '2028', 'Budget 2028'),
			$this->value(8, '2027', 'Budget 2027'),
			$this->value(9, 'JUG', 'Jugend'),
		]);
		$this->dimensions->method('valueDimensions')->willReturn([7 => 2, 8 => 2]);
		$this->dimensions->method('ensureDefault')->willReturn($standard);
		$this->dimensions->method('resolve')->willReturn($budgetjahr);
		$this->dimensions->method('label')->willReturn('Budgetjahr');
		$this->dimensions->method('csvLabel')->willReturn('Budgetjahr');

		$r = $this->resolver()->resolve(self::USER, 7);

		$this->assertSame([7, 8], $r['valueIds']);
		$this->assertSame('Budgetjahr', $r['source']['dimensionName']);
		$this->assertSame('2028', $r['source']['valueCode']);
		$this->assertSame(2, $r['source']['dimensionId']);
		$this->assertSame('Budgetjahr', $r['source']['dimensionLabel']);
	}

	public function testWertOhneZuordnungLiegtInDerStandarddimension(): void {
		$standard = $this->dimension(1, '', '', true);
		$this->values->method('find')->willReturn($this->value(9, 'JUG', 'Jugend'));
		$this->values->method('findAll')->willReturn([
			$this->value(7, '2028', 'Budget 2028'),
			$this->value(9, 'JUG', 'Jugend'),
		]);
		$this->dimensions->method('valueDimensions')->willReturn([7 => 2]);
		$this->dimensions->method('ensureDefault')->willReturn($standard);
		$this->dimensions->method('resolve')->willReturn($standard);
		$this->dimensions->method('label')->willReturn('Kostenstellen');
		$this->dimensions->method('csvLabel')->willReturn('Kostenstellen');

		$r = $this->resolver()->resolve(self::USER, 9);

		$this->assertSame([9], $r['valueIds']);
		$this->assertSame(1, $r['source']['dimensionId']);
		$this->assertSame('Kostenstellen', $r['source']['dimensionLabel']);
	}

	public function testUnbekannterWertWirftDoesNotExist(): void {
		$this->values->method('find')->willThrowException(new DoesNotExistException('nope'));

		$this->expectException(DoesNotExistException::class);
		$this->resolver()->resolve(self::USER, 99);
	}

	public function testActualCentsNettoNurErfolgskonten(): void {
		$income = $this->account(40, 'income');
		$bank = $this->account(12, 'asset', true);
		$this->allocations->method('sumByAccountForValue')->with(self::USER, 7)->willReturn([
			40 => ['debit' => 3000, 'credit' => 48000],
			12 => ['debit' => 45000, 'credit' => 0],
		]);

		$this->assertSame([40 => 45000], $this->resolver()->actualCents(self::USER, 7, [$income, $bank]));
	}
}
