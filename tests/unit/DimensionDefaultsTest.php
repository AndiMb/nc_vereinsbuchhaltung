<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Vorgaben je Dimension aus einer Anfrage zusammenführen (#354): `defaults`
 * ersetzt alles, das alte Feld nur den Wert der Standarddimension.
 */
class DimensionDefaultsTest extends TestCase {

	private const DIM_STANDARD = 1;
	private const DIM_TRAEGER = 2;

	/** Werte: 11 JUG und 12 in der Standarddimension, 21 und 22 in „Kostenträger“ */
	private const VALUE_DIMENSION = [11 => 1, 12 => 1, 21 => 2, 22 => 2];

	private bool $traegerActive = true;
	private bool $standardNamed = false;

	/** @var list<int> */
	private array $assignableAsked = [];
	private ?string $assignableResult = null;

	private function defaults(): DimensionDefaults {
		$standard = new Dimension();
		$standard->setId(self::DIM_STANDARD);
		$standard->setActive(true);
		$standard->setIsDefault(true);
		$standard->setSortOrder(0);
		if ($this->standardNamed) {
			$standard->setName('Abteilungen');
			$standard->setSingular('Abteilung');
		}
		$traeger = new Dimension();
		$traeger->setId(self::DIM_TRAEGER);
		$traeger->setName('Kostenträger');
		$traeger->setSingular('Kostenträger');
		$traeger->setActive($this->traegerActive);
		$traeger->setIsDefault(false);
		$traeger->setSortOrder(1);

		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('ensureDefault')->willReturn($standard);
		$dimensions->method('all')->willReturn([$standard, $traeger]);
		$dimensions->method('valueDimensions')->willReturn(self::VALUE_DIMENSION);
		$dimensions->method('label')->willReturnCallback(static function (Dimension $d, bool $plural = true): string {
			$stored = $plural ? $d->getName() : $d->getSingular();
			return $stored !== null && $stored !== '' ? $stored : ($plural ? 'Kostenstellen' : 'Kostenstelle');
		});

		$costCenterDefaults = $this->createMock(CostCenterDefaults::class);
		$costCenterDefaults->method('assignableError')->willReturnCallback(function (string $userId, int $id): ?string {
			$this->assignableAsked[] = $id;
			if ($this->assignableResult !== null) {
				return $this->assignableResult;
			}
			return isset(self::VALUE_DIMENSION[$id]) ? null : 'unknown';
		});

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new DimensionDefaults($dimensions, $costCenterDefaults, $l10n);
	}

	public function testDefaultsErsetztAlles(): void {
		$this->assertSame([11, 21], $this->defaults()->fromRequest('u', ['defaults' => [21, 11]], 'costCenterId', [12, 22]));
	}

	public function testAltesFeldLaesstAndereDimensionUnberuehrt(): void {
		$this->assertSame([12, 21], $this->defaults()->fromRequest('u', ['costCenterId' => 12], 'costCenterId', [11, 21]));
	}

	public function testAltesFeldNullEntferntNurStandard(): void {
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['costCenterId' => null], 'costCenterId', [11, 21]));
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['costCenterId' => 0], 'costCenterId', [11, 21]));
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['costCenterId' => ''], 'costCenterId', [11, 21]));
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['costCenterId' => -3], 'costCenterId', [11, 21]));
	}

	public function testOhneAngabeBleibtAlles(): void {
		$this->assertSame([11, 21], $this->defaults()->fromRequest('u', [], 'costCenterId', [11, 21]));
		$this->assertSame([], $this->assignableAsked);
	}

	public function testBeidesDefaultsGewinnt(): void {
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['defaults' => [21], 'costCenterId' => 11], 'costCenterId', [12]));
	}

	public function testDefaultsKeineListeIstLeer(): void {
		$this->assertSame([], $this->defaults()->fromRequest('u', ['defaults' => 'x', 'costCenterId' => 11], 'costCenterId', [12, 21]));
		$this->assertSame([], $this->defaults()->fromRequest('u', ['defaults' => null], 'costCenterId', [12, 21]));
	}

	public function testZweiWerteEinerDimensionSindFehler(): void {
		try {
			$this->defaults()->fromRequest('u', ['defaults' => [21, 22]], 'costCenterId', []);
			$this->fail('Ausnahme erwartet');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Je Kostenträger ist nur eine Vorgabe möglich.', $e->getMessage());
		}
		try {
			$this->defaults()->fromRequest('u', ['defaults' => [11, 12]], 'costCenterId', []);
			$this->fail('Ausnahme erwartet');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Je Kostenstelle ist nur eine Vorgabe möglich.', $e->getMessage());
		}
	}

	public function testUnveraenderterInaktiverWertBleibt(): void {
		$this->traegerActive = false;
		$this->assignableResult = 'unknown';
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['defaults' => [21]], 'costCenterId', [21]));
		$this->assertSame([], $this->assignableAsked);
	}

	public function testNeuerUnbekannterWertIstFehler(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Kostenstelle nicht gefunden');
		$this->defaults()->fromRequest('u', ['defaults' => [77]], 'costCenterId', []);
	}

	public function testAusgeschaltetesModulMeldetDenHinweis(): void {
		$this->assignableResult = 'disabled';
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Kostenstellen sind in den Einstellungen ausgeschaltet.');
		$this->defaults()->fromRequest('u', ['defaults' => [11]], 'costCenterId', []);
	}

	public function testLenientLaesstUnbekanntenWertWeg(): void {
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['defaults' => [77, 21]], 'costCenterId', [], true));
		$this->assertSame([21], $this->defaults()->fromRequest('u', ['costCenterId' => 77], 'costCenterId', [21], true));
	}

	public function testErgebnisInDimensionsreihenfolge(): void {
		$this->assertSame([12, 22], $this->defaults()->fromRequest('u', ['defaults' => [22, 12]], 'costCenterId', []));
	}

	public function testMirror(): void {
		$this->assertSame(11, $this->defaults()->mirror('u', [21, 11]));
		$this->assertNull($this->defaults()->mirror('u', [21]));
		$this->assertNull($this->defaults()->mirror('u', []));
	}

	public function testSorted(): void {
		$this->assertSame([11, 12, 21, 22], $this->defaults()->sorted('u', [22, 21, 12, 11]));
	}
}
