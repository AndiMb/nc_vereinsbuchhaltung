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
		$this->mapper->method('findDefaults')->willReturnOnConsecutiveCalls([], [$this->dimension(5, null, true)]);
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

	/**
	 * Eine vorhandene Standarddimension wird nur gelesen: kein Anlegen und kein
	 * UPDATE auf die Werte – auch nicht bei jedem lesenden Abruf (Werte ohne
	 * Dimension zählen beim Lesen ohnehin zu ihr).
	 */
	public function testEnsureDefaultIstIdempotentUndSchreibtNicht(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(9, null, true)]);
		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->never())->method('update');
		$this->mapper->expects($this->never())->method('delete');
		$this->values->expects($this->never())->method('attachOrphans');
		$this->values->expects($this->never())->method('moveValues');

		$this->assertSame(9, $this->service()->ensureDefault('buchhaltung')->getId());
	}

	public function testEnsureDefaultIstJeRequestZwischengespeichert(): void {
		$this->mapper->expects($this->once())->method('findDefaults')->willReturn([$this->dimension(9, null, true)]);
		$service = $this->service();

		$service->ensureDefault('buchhaltung');
		$service->ensureDefault('buchhaltung');
	}

	/**
	 * Zwei Abrufe legen gleichzeitig an (Einstellungen laden Werte und
	 * Dimensionen parallel): wer nach dem Anlegen nicht die kleinste ID hat,
	 * gibt seine Zeile auf – samt Werten, die schon an ihr hängen.
	 */
	public function testVerlorenerWettlaufGibtDieEigeneZeileAuf(): void {
		$other = $this->dimension(4, null, true);
		$this->mapper->method('findDefaults')->willReturnOnConsecutiveCalls(
			[],
			[$other, $this->dimension(5, null, true)],
		);
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(function (Dimension $d): Dimension {
			$d->setId(5);
			return $d;
		});
		$this->values->expects($this->once())->method('moveValues')->with('buchhaltung', 5, 4)->willReturn(0);
		$this->mapper->expects($this->once())->method('delete')
			->with($this->callback(static fn (Dimension $d): bool => $d->getId() === 5))
			->willReturnArgument(0);
		$this->mapper->expects($this->never())->method('update');
		$this->values->expects($this->once())->method('attachOrphans')->with('buchhaltung', 4)->willReturn(0);

		$this->assertSame(4, $this->service()->ensureDefault('buchhaltung')->getId());
	}

	/** Gewonnen: die eigene Zeile hat die kleinste ID und bleibt; die spätere fällt weg. */
	public function testGewonnenerWettlaufBehaeltDieEigeneZeile(): void {
		$this->mapper->method('findDefaults')->willReturnOnConsecutiveCalls(
			[],
			[$this->dimension(5, null, true), $this->dimension(6, null, true)],
		);
		$this->mapper->method('insert')->willReturnCallback(function (Dimension $d): Dimension {
			$d->setId(5);
			return $d;
		});
		$this->values->expects($this->once())->method('moveValues')->with('buchhaltung', 6, 5);
		$this->mapper->expects($this->once())->method('delete')
			->with($this->callback(static fn (Dimension $d): bool => $d->getId() === 6))
			->willReturnArgument(0);

		$this->assertSame(5, $this->service()->ensureDefault('buchhaltung')->getId());
	}

	/**
	 * Schon beschädigter Bestand: mehrere unbenannte Standarddimensionen. Die
	 * mit der kleinsten ID bleibt, die übrigen geben ihre Werte an sie ab und
	 * verschwinden.
	 */
	public function testSelbstheilungFuehrtUnbenannteStandarddimensionenZusammen(): void {
		$this->mapper->method('findDefaults')->willReturn([
			$this->dimension(3, null, true),
			$this->dimension(7, null, true),
			$this->dimension(8, null, true),
		]);
		$this->mapper->expects($this->never())->method('insert');
		$moved = [];
		$this->values->expects($this->exactly(2))->method('moveValues')
			->willReturnCallback(function (string $userId, int $from, int $to) use (&$moved): int {
				$moved[] = [$userId, $from, $to];
				return 1;
			});
		$deleted = [];
		$this->mapper->expects($this->exactly(2))->method('delete')
			->willReturnCallback(function (Dimension $d) use (&$deleted): Dimension {
				$deleted[] = $d->getId();
				return $d;
			});
		$this->values->expects($this->once())->method('attachOrphans')->with('buchhaltung', 3)->willReturn(0);

		$this->assertSame(3, $this->service()->ensureDefault('buchhaltung')->getId());
		$this->assertSame([['buchhaltung', 7, 3], ['buchhaltung', 8, 3]], $moved);
		$this->assertSame([7, 8], $deleted);
	}

	/**
	 * Eine überzählige Standarddimension, die schon umbenannt wurde, trägt
	 * Nutzerdaten: sie bleibt als normale Dimension stehen, mit ihren Werten.
	 */
	public function testSelbstheilungStuftUmbenannteZurNormalenDimensionZurueck(): void {
		$renamed = $this->dimension(7, 'Projekte', true);
		$renamed->setSingular('Projekt');
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(3, null, true), $renamed]);
		$this->mapper->expects($this->never())->method('delete');
		$this->values->expects($this->never())->method('moveValues');
		$this->mapper->expects($this->once())->method('update')
			->with($this->callback(function (Dimension $d): bool {
				$this->assertSame(7, $d->getId());
				$this->assertFalse($d->isDefault());
				$this->assertSame('Projekte', $d->getName());
				$this->assertSame('Projekt', $d->getSingular());
				return true;
			}))
			->willReturnArgument(0);

		$this->assertSame(3, $this->service()->ensureDefault('buchhaltung')->getId());
	}

	public function testResolveOhneIdLiefertDieStandarddimension(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);

		$this->assertSame(1, $this->service()->resolve('buchhaltung', null)->getId());
	}

	public function testResolveUnbekannteIdWirftDoesNotExist(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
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
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$this->mapper->method('findAll')->willReturn([$this->dimension(1, null, true), $this->dimension(7, 'Projekte')]);
		$this->values->method('findAll')->willReturn([$this->value(3, 7), $this->value(4, null)]);
		$this->values->expects($this->never())->method('moveValues');

		$this->assertSame([3 => 7, 4 => 1], $this->service()->valueDimensions('buchhaltung'));
	}

	/**
	 * Ein Wert, dessen Dimension es nicht mehr gibt (Wettlauf beim ersten
	 * Zugriff, während eine überzählige Standarddimension verschwand), stünde
	 * sonst in keinem Stammdatenblock. Er zählt zur Standarddimension und wird
	 * ihr bei der Gelegenheit fest zugeordnet – je verwaister Dimension einmal.
	 */
	public function testValueDimensionsHolenVerwaisteWerteZurStandarddimension(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$this->mapper->method('findAll')->willReturn([$this->dimension(1, null, true), $this->dimension(7, 'Projekte')]);
		$this->values->method('findAll')->willReturn([
			$this->value(3, 7),
			$this->value(4, null),
			$this->value(5, 99),
			$this->value(6, 99),
			$this->value(8, 42),
		]);
		$moved = [];
		$this->values->expects($this->exactly(2))->method('moveValues')
			->willReturnCallback(function (string $userId, int $from, int $to) use (&$moved): int {
				$moved[] = [$userId, $from, $to];
				return 1;
			});

		$this->assertSame(
			[3 => 7, 4 => 1, 5 => 1, 6 => 1, 8 => 1],
			$this->service()->valueDimensions('buchhaltung'),
		);
		$this->assertSame([['buchhaltung', 99, 1], ['buchhaltung', 42, 1]], $moved);
	}

	/**
	 * Erst die Werte lesen, dann die Dimensionen: ein Wert in einer gerade erst
	 * angelegten Dimension darf nicht als verwaist gelten.
	 */
	public function testValueDimensionsLesenWerteVorDenDimensionen(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$order = [];
		$this->values->method('findAll')->willReturnCallback(function () use (&$order): array {
			$order[] = 'werte';
			return [];
		});
		$this->mapper->method('findAll')->willReturnCallback(function () use (&$order): array {
			$order[] = 'dimensionen';
			return [$this->dimension(1, null, true)];
		});

		$this->service()->valueDimensions('buchhaltung');

		$this->assertSame(['werte', 'dimensionen'], $order);
	}

	/**
	 * Die im Request gemerkte Standarddimension wurde inzwischen von einem
	 * anderen Abruf zusammengeführt und gelöscht: neu bestimmen, statt Werte
	 * an eine Zeile zu hängen, die es nicht mehr gibt.
	 */
	public function testValueDimensionsVerwerfenEineVeralteteStandarddimension(): void {
		$this->mapper->method('findDefaults')->willReturnOnConsecutiveCalls(
			[$this->dimension(6, null, true)],
			[$this->dimension(5, null, true)],
		);
		$this->mapper->method('findAll')->willReturn([$this->dimension(5, null, true)]);
		$this->values->method('findAll')->willReturn([$this->value(3, 6), $this->value(4, null)]);
		$this->values->expects($this->once())->method('moveValues')->with('buchhaltung', 6, 5)->willReturn(1);
		$service = $this->service();
		$this->assertSame(6, $service->ensureDefault('buchhaltung')->getId());

		$this->assertSame([3 => 5, 4 => 5], $service->valueDimensions('buchhaltung'));
		$this->assertSame(5, $service->ensureDefault('buchhaltung')->getId());
	}

	public function testDimensionsOfLoestEinzelneWerteAuf(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$this->mapper->method('findAll')->willReturn([$this->dimension(1, null, true), $this->dimension(7, 'Projekte')]);
		$this->values->expects($this->never())->method('findAll');

		$this->assertSame([3 => 7], $this->service()->dimensionsOf('buchhaltung', [$this->value(3, 7)]));
		$this->assertSame([], $this->service()->dimensionsOf('buchhaltung', []));
	}

	public function testMultiple(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$this->mapper->method('findAll')->willReturnOnConsecutiveCalls(
			[$this->dimension(1, null, true)],
			[$this->dimension(1, null, true), $this->dimension(2, 'Projekte', false, false)],
		);
		$service = $this->service();

		$this->assertFalse($service->multiple('buchhaltung'));
		$this->assertTrue($service->multiple('buchhaltung'), 'Auch eine inaktive zweite Dimension zählt.');
	}

	public function testInactiveIds(): void {
		$this->mapper->method('findDefaults')->willReturn([$this->dimension(1, null, true)]);
		$this->mapper->method('findAll')->willReturn([
			$this->dimension(1, null, true),
			$this->dimension(2, 'A', false, false),
			$this->dimension(3, 'B'),
			$this->dimension(4, 'C', false, false),
		]);

		$this->assertSame([2, 4], $this->service()->inactiveIds('buchhaltung'));
	}
}
