<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Standarddimension (#354): jeder Bestand hat genau eine, zunächst ohne
 * gespeicherten Namen; Werte ohne Dimension zählen zu ihr.
 */
class DimensionServiceDefaultTest extends TestCase {

	private DimensionMapper&MockObject $mapper;
	private BookingCostCenterMapper&MockObject $values;
	private IL10N&MockObject $l10n;

	protected function setUp(): void {
		$this->mapper = $this->createMock(DimensionMapper::class);
		$this->values = $this->createMock(BookingCostCenterMapper::class);
		$this->l10n = $this->createMock(IL10N::class);
	}

	private function service(): DimensionService {
		return new DimensionService(
			$this->mapper,
			$this->values,
			$this->l10n,
			$this->createMock(CostCenterSettings::class),
			$this->createMock(AuditService::class),
		);
	}

	private function dimension(int $id, ?string $name = null, bool $default = false, bool $active = true): Dimension {
		$d = new Dimension();
		$d->setId($id);
		$d->setUserId('buchhaltung');
		$d->setName($name);
		$d->setSingular(null);
		$d->setSortOrder(0);
		$d->setActive($active);
		$d->setIsDefault($default);
		return $d;
	}

	private function value(int $id, ?int $dimensionId): BookingCostCenter {
		$v = new BookingCostCenter();
		$v->setId($id);
		$v->setDimensionId($dimensionId);
		return $v;
	}

	public function testEnsureDefaultLegtGenauEineAn(): void {
		$this->mapper->method('findDefault')->willReturn(null);
		$this->mapper->expects($this->once())->method('insert')
			->with($this->callback(function (Dimension $d): bool {
				$this->assertTrue($d->isDefault());
				$this->assertNull($d->getName());
				$this->assertNull($d->getSingular());
				$this->assertSame(0, $d->getSortOrder());
				$this->assertTrue($d->isActive());
				$this->assertSame('buchhaltung', $d->getUserId());
				return true;
			}))
			->willReturnCallback(function (Dimension $d): Dimension {
				$d->setId(5);
				return $d;
			});
		$this->values->expects($this->once())->method('attachOrphans')->with('buchhaltung', 5)->willReturn(0);

		$result = $this->service()->ensureDefault('buchhaltung');

		$this->assertSame(5, $result->getId());
	}

	public function testEnsureDefaultIstIdempotent(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(9, null, true));
		$this->mapper->expects($this->never())->method('insert');
		$this->values->expects($this->once())->method('attachOrphans')->with('buchhaltung', 9)->willReturn(2);

		$this->assertSame(9, $this->service()->ensureDefault('buchhaltung')->getId());
	}

	public function testEnsureDefaultIstJeRequestZwischengespeichert(): void {
		$this->mapper->expects($this->once())->method('findDefault')->willReturn($this->dimension(9, null, true));
		$service = $this->service();

		$service->ensureDefault('buchhaltung');
		$service->ensureDefault('buchhaltung');
	}

	public function testResolveOhneIdLiefertDieStandarddimension(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(1, null, true));

		$this->assertSame(1, $this->service()->resolve('buchhaltung', null)->getId());
	}

	public function testResolveUnbekannteIdWirftDoesNotExist(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(1, null, true));
		$this->mapper->method('find')->with(99, 'buchhaltung')->willThrowException(new DoesNotExistException(''));

		$this->expectException(DoesNotExistException::class);
		$this->service()->resolve('buchhaltung', 99);
	}

	public function testLabelOhneNamenIstUebersetzt(): void {
		$this->l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);
		$d = $this->dimension(1, null, true);

		$this->assertSame('T:Kostenstellen', $this->service()->label($d));
		$this->assertSame('T:Kostenstelle', $this->service()->label($d, false));
	}

	public function testLabelMitNamenIstDerGespeicherteText(): void {
		$this->l10n->expects($this->never())->method('t');
		$d = $this->dimension(2, 'Kostenträger');
		$d->setSingular('Kostenträger');

		$this->assertSame('Kostenträger', $this->service()->label($d));
		$this->assertSame('Kostenträger', $this->service()->label($d, false));
	}

	public function testCsvLabelOhneNamenIstFestDeutsch(): void {
		$this->l10n->method('t')->willReturn('Cost centres');

		$this->assertSame('Kostenstellen', $this->service()->csvLabel($this->dimension(1, null, true)));
		$this->assertSame('Projekte', $this->service()->csvLabel($this->dimension(2, 'Projekte')));
	}

	public function testValueDimensionsRechnetNullZurStandarddimension(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(1, null, true));
		$this->values->method('findAll')->willReturn([$this->value(3, 7), $this->value(4, null)]);

		$this->assertSame([3 => 7, 4 => 1], $this->service()->valueDimensions('buchhaltung'));
	}

	public function testMultiple(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(1, null, true));
		$this->mapper->method('findAll')->willReturnOnConsecutiveCalls(
			[$this->dimension(1, null, true)],
			[$this->dimension(1, null, true), $this->dimension(2, 'Projekte', false, false)],
		);
		$service = $this->service();

		$this->assertFalse($service->multiple('buchhaltung'));
		$this->assertTrue($service->multiple('buchhaltung'), 'Auch eine inaktive zweite Dimension zählt.');
	}

	public function testInactiveIds(): void {
		$this->mapper->method('findDefault')->willReturn($this->dimension(1, null, true));
		$this->mapper->method('findAll')->willReturn([
			$this->dimension(1, null, true),
			$this->dimension(2, 'A', false, false),
			$this->dimension(3, 'B'),
			$this->dimension(4, 'C', false, false),
		]);

		$this->assertSame([2, 4], $this->service()->inactiveIds('buchhaltung'));
	}
}
