<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\BookingCostCenterService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Stammdaten der Kostenstellen an der Buchungszeile (Issue #7): Kürzel und
 * Name werden geprüft, eine verwendete Kostenstelle lässt sich nicht löschen
 * (nur deaktivieren), und bei ausgeschaltetem Modul wird nichts geschrieben.
 */
class BookingCostCenterServiceTest extends TestCase {

	private BookingCostCenterMapper&MockObject $mapper;
	private LineAllocationMapper&MockObject $allocations;
	private bool $enabled = true;
	/** @var array<string, int> Verweise aus Vorgaben (Regeln, …), siehe CostCenterDefaults::usage() */
	private array $usage = [];
	/** @var array<int, Dimension> bekannte Dimensionen, Schlüssel = ID */
	private array $dimensions = [];

	protected function setUp(): void {
		$this->enabled = true;
		$this->usage = [];
		$this->dimensions = [
			7 => $this->dimension(7, null, true),
			8 => $this->dimension(8, 'Kostenträger', false),
			9 => $this->dimension(9, 'Projekte', false, false),
		];
		$this->mapper = $this->createMock(BookingCostCenterMapper::class);
		$this->allocations = $this->createMock(LineAllocationMapper::class);
		$this->mapper->method('insert')->willReturnCallback(static function (BookingCostCenter $cc): BookingCostCenter {
			$cc->setId(11);
			return $cc;
		});
		$this->mapper->method('update')->willReturnArgument(0);
	}

	private function dimension(int $id, ?string $name, bool $default, bool $active = true): Dimension {
		$d = new Dimension();
		$d->setId($id);
		$d->setUserId('u');
		$d->setName($name);
		$d->setSingular($name);
		$d->setIsDefault($default);
		$d->setActive($active);
		return $d;
	}

	private function service(): BookingCostCenterService {
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$defaults = $this->createMock(CostCenterDefaults::class);
		$defaults->method('usage')->willReturnCallback(fn (): array => $this->usage);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('ensureDefault')->willReturn($this->dimensions[7]);
		$dimensions->method('dimensionsOf')->willReturnCallback(function (string $userId, iterable $values): array {
			$map = [];
			foreach ($values as $value) {
				$id = $value->dimensionIdOr(7);
				$map[$value->getId()] = isset($this->dimensions[$id]) ? $id : 7;
			}
			return $map;
		});
		$dimensions->method('resolve')->willReturnCallback(function (string $userId, ?int $id): Dimension {
			if ($id === null) {
				return $this->dimensions[7];
			}
			return $this->dimensions[$id] ?? throw new DoesNotExistException('weg');
		});
		$dimensions->method('label')->willReturnCallback(static fn (Dimension $d): string => $d->getName() ?? 'Kostenstellen');
		return new BookingCostCenterService(
			$this->mapper,
			$this->allocations,
			$settings,
			$this->createMock(AuditService::class),
			$l10n,
			$dimensions,
			$defaults,
		);
	}

	private function existing(int $id, string $code, string $name = 'Senioren', bool $active = true): BookingCostCenter {
		$cc = new BookingCostCenter();
		$cc->setId($id);
		$cc->setUserId('u');
		$cc->setCode($code);
		$cc->setName($name);
		$cc->setActive($active);
		return $cc;
	}

	public function testKuerzelWirdGetrimmt(): void {
		$cc = $this->service()->create('u', ' SEN ', ' Senioren ');
		$this->assertSame('SEN', $cc->getCode());
		$this->assertSame('Senioren', $cc->getName());
		$this->assertTrue($cc->isActive());
	}

	public function testKuerzelMitNeunZeichenWirdAbgelehnt(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', 'SENIOREN1', 'Senioren');
	}

	public function testKuerzelMitAchtZeichenIstErlaubt(): void {
		$this->assertSame('SENIOREN', $this->service()->create('u', 'SENIOREN', 'Senioren')->getCode());
	}

	public function testLeeresKuerzelWirdAbgelehnt(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', '   ', 'Senioren');
	}

	public function testLeererNameWirdAbgelehnt(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', 'SEN', '  ');
	}

	public function testDoppeltesKuerzelWirdAbgelehnt(): void {
		$this->mapper->method('findByCode')->willReturn($this->existing(3, 'SEN'));
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', 'SEN', 'Senioren zwei');
	}

	public function testDoppeltesKuerzelBeimAendernWirdAbgelehnt(): void {
		$this->mapper->method('find')->willReturn($this->existing(5, 'AJU', 'A-Junioren'));
		$this->mapper->method('findByCode')->willReturn($this->existing(3, 'SEN'));
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->update(5, 'u', 'SEN', 'A-Junioren', true);
	}

	public function testEigenesKuerzelBeimAendernIstErlaubt(): void {
		$own = $this->existing(3, 'SEN');
		$this->mapper->method('find')->willReturn($own);
		$this->mapper->method('findByCode')->willReturn($own);
		$cc = $this->service()->update(3, 'u', 'SEN', 'Erste Mannschaft', false);
		$this->assertSame('Erste Mannschaft', $cc->getName());
		$this->assertFalse($cc->isActive());
	}

	public function testLoeschenMitVerwendungWirdAbgelehnt(): void {
		$this->mapper->method('find')->willReturn($this->existing(3, 'SEN'));
		$this->allocations->method('countByCostCenter')->with(3)->willReturn(1);
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->delete(3, 'u');
	}

	public function testLoeschenWirdAbgelehntWennEineRegelDaraufZeigt(): void {
		$this->mapper->method('find')->willReturn($this->existing(3, 'SEN'));
		$this->allocations->method('countByCostCenter')->willReturn(0);
		$this->usage = ['rules' => 2];
		$this->mapper->expects($this->never())->method('delete');
		try {
			$this->service()->delete(3, 'u');
			$this->fail('Kostenstelle mit Regel-Verweis wurde gelöscht.');
		} catch (\InvalidArgumentException $e) {
			$this->assertStringContainsString('Importregel', $e->getMessage());
		}
	}

	public function testLoeschenOhneVerwendungLoescht(): void {
		$cc = $this->existing(3, 'SEN');
		$this->mapper->method('find')->willReturn($cc);
		$this->allocations->method('countByCostCenter')->willReturn(0);
		$this->mapper->expects($this->once())->method('delete')->with($cc);
		$this->service()->delete(3, 'u');
	}

	public function testAnlegenBeiAusgeschaltetemModulWirdAbgelehnt(): void {
		$this->enabled = false;
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', 'SEN', 'Senioren');
	}

	public function testAendernBeiAusgeschaltetemModulWirdAbgelehnt(): void {
		$this->enabled = false;
		$this->mapper->method('find')->willReturn($this->existing(3, 'SEN'));
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->update(3, 'u', 'SEN', 'Senioren', true);
	}

	public function testLoeschenBeiAusgeschaltetemModulWirdAbgelehnt(): void {
		$this->enabled = false;
		$this->mapper->method('find')->willReturn($this->existing(3, 'SEN'));
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->delete(3, 'u');
	}

	public function testLesenBleibtBeiAusgeschaltetemModulMoeglich(): void {
		$this->enabled = false;
		$this->mapper->method('findAll')->willReturn([$this->existing(3, 'SEN')]);
		$this->assertCount(1, $this->service()->all('u'));
	}

	public function testCreateOhneDimensionNimmtDieStandarddimension(): void {
		$cc = $this->service()->create('u', 'SEN', 'Senioren');
		$this->assertSame(7, $cc->getDimensionId());
	}

	public function testCreateInDimension(): void {
		$cc = $this->service()->create('u', 'KT1', 'Kurs', 8);
		$this->assertSame(8, $cc->getDimensionId());
	}

	public function testCreateInUnbekannterDimension(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Dimension nicht gefunden');
		$this->service()->create('u', 'KT1', 'Kurs', 99);
	}

	public function testCreateInInaktiverDimension(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('„Projekte“ ist deaktiviert.');
		$this->service()->create('u', 'P1', 'Projekt', 9);
	}

	public function testAllNenntDimensionIdAuchBeiNull(): void {
		$ohne = $this->existing(3, 'SEN');
		$mit = $this->existing(4, 'KT1');
		$mit->setDimensionId(8);
		$this->mapper->method('findAll')->willReturn([$ohne, $mit]);
		$rows = $this->service()->all('u');
		$this->assertSame(7, $rows[0]['dimensionId']);
		$this->assertSame(8, $rows[1]['dimensionId']);
		$this->assertSame('SEN', $rows[0]['code']);
	}

	/** Ein Wert, dessen Dimension es nicht mehr gibt, erscheint unter der Standarddimension. */
	public function testAllZeigtVerwaisteWerteUnterDerStandarddimension(): void {
		$verwaist = $this->existing(5, 'ALT');
		$verwaist->setDimensionId(99);
		$this->mapper->method('findAll')->willReturn([$verwaist]);

		$this->assertSame(7, $this->service()->all('u')[0]['dimensionId']);
		$this->assertSame(7, $this->service()->present('u', $verwaist)['dimensionId']);
	}

	public function testUpdateAendertDieDimensionNicht(): void {
		$own = $this->existing(4, 'KT1');
		$own->setDimensionId(8);
		$this->mapper->method('find')->willReturn($own);
		$this->mapper->method('findByCode')->willReturn($own);
		$cc = $this->service()->update(4, 'u', 'KT1', 'Kurs', true);
		$this->assertSame(8, $cc->getDimensionId());
	}

	public function testKuerzelBleibtUeberDimensionenEindeutig(): void {
		$vorhanden = $this->existing(3, 'SEN');
		$vorhanden->setDimensionId(7);
		$this->mapper->method('findByCode')->willReturn($vorhanden);
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('u', 'SEN', 'Senioren', 8);
	}
}
