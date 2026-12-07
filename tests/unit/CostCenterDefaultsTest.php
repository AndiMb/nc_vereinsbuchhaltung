<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Vorgabe-Kostenstellen (Regeln, Rechnungen, Beitragsgruppen) scheitern
 * weich: lässt sich eine Vorgabe nicht anwenden, kommt "nichts gesagt"
 * heraus und die Buchung entsteht ohne Kostenstelle. Kein Import, keine
 * Zahlung und kein Einzug soll an einer Kostenstelle hängen bleiben.
 */
class CostCenterDefaultsTest extends TestCase {

	private const SEN = 3;
	private const ALT = 9;
	private const AUFWAND = 5300;
	private const BANK = 1200;

	/** Wert der zweiten Dimension (etwa Kostenträger) */
	private const TRAEGER = 4;
	private const STANDARD = 1;
	private const ANDERE = 2;

	private bool $enabled = true;
	private bool $defaultActive = true;
	private bool $otherActive = true;

	/** @var array<string, int> */
	private array $linkCounts = [];

	private function defaults(bool $namesClash = false): CostCenterDefaults {
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);

		$cc = static function (int $id, bool $active) use ($namesClash): BookingCostCenter {
			$c = new BookingCostCenter();
			$c->setId($id);
			$c->setCode('C' . $id);
			if ($namesClash && $id === self::SEN) {
				$c->setName('c4');
			}
			$c->setActive($active);
			return $c;
		};
		$costCenters = $this->createMock(BookingCostCenterMapper::class);
		$costCenters->method('findAll')->willReturn([$cc(self::SEN, true), $cc(self::ALT, false), $cc(self::TRAEGER, true)]);

		$default = new Dimension();
		$default->setId(self::STANDARD);
		$default->setActive($this->defaultActive);
		$default->setIsDefault(true);
		$other = new Dimension();
		$other->setId(self::ANDERE);
		$other->setActive($this->otherActive);
		$other->setIsDefault(false);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('ensureDefault')->willReturn($default);
		$dimensions->method('all')->willReturn([$default, $other]);
		$dimensions->method('valueDimensions')->willReturn([self::SEN => self::STANDARD, self::ALT => self::STANDARD, self::TRAEGER => self::ANDERE]);
		$dimensions->method('label')->willReturn('Kostenstellen');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('find')->willReturnCallback(static function (int $id): Account {
			if ($id !== self::AUFWAND && $id !== self::BANK) {
				throw new DoesNotExistException('kein Konto');
			}
			$a = new Account();
			$a->setId($id);
			$a->setType($id === self::AUFWAND ? 'expense' : 'asset');
			return $a;
		});

		$links = $this->createMock(DimensionDefaultMapper::class);
		$links->method('countByValue')->willReturnCallback(fn (): array => $this->linkCounts);
		$links->method('findByOwners')->willReturn([5 => [self::SEN, self::TRAEGER]]);

		return new CostCenterDefaults($settings, $costCenters, $accounts, $this->createMock(RuleMapper::class), $dimensions, $l10n, $links);
	}

	public function testVolleZuordnungBeiAktiverKostenstelleUndAufwandskonto(): void {
		$this->assertSame(
			[['costCenterId' => self::SEN, 'amountCents' => 12345]],
			$this->defaults()->fullAllocation('u', self::SEN, self::AUFWAND, 12345),
		);
	}

	public function testModulAusLiefertNull(): void {
		$this->enabled = false;
		$this->assertNull($this->defaults()->fullAllocation('u', self::SEN, self::AUFWAND, 12345));
	}

	public function testInaktiveKostenstelleLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', self::ALT, self::AUFWAND, 12345));
	}

	public function testUnbekannteKostenstelleLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', 77, self::AUFWAND, 12345));
	}

	public function testKontoOhneKostenstellenFaehigkeitLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', self::SEN, self::BANK, 12345));
	}

	public function testUnbekanntesKontoLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', self::SEN, 4711, 12345));
	}

	public function testOhneVorgabeLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', null, self::AUFWAND, 12345));
	}

	public function testBetragNullOderNegativLiefertNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', self::SEN, self::AUFWAND, 0));
		$this->assertNull($this->defaults()->fullAllocation('u', self::SEN, self::AUFWAND, -5));
	}

	public function testUsableIdsUeberAlleAktivenDimensionen(): void {
		$this->assertSame([self::SEN, self::TRAEGER], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsOhneInaktiveDimension(): void {
		$this->otherActive = false;
		$this->assertSame([self::SEN], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsLeerBeiAusgeschaltetemModul(): void {
		$this->enabled = false;
		$this->assertSame([], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsLeerWennStandarddimensionInaktiv(): void {
		$this->defaultActive = false;
		$this->assertSame([self::TRAEGER], $this->defaults()->usableIds('u'));
	}

	public function testFullAllocationsMitBeidenDimensionen(): void {
		$this->assertSame(
			[['costCenterId' => self::SEN, 'amountCents' => 5000], ['costCenterId' => self::TRAEGER, 'amountCents' => 5000]],
			$this->defaults()->fullAllocations('u', [self::SEN, self::TRAEGER], self::AUFWAND, 5000),
		);
	}

	public function testFullAllocationsLaesstInaktiveDimensionWeg(): void {
		$this->otherActive = false;
		$this->assertSame(
			[['costCenterId' => self::SEN, 'amountCents' => 5000]],
			$this->defaults()->fullAllocations('u', [self::SEN, self::TRAEGER], self::AUFWAND, 5000),
		);
	}

	public function testFullAllocationsNullOhneTragendesKonto(): void {
		$this->assertNull($this->defaults()->fullAllocations('u', [self::SEN, self::TRAEGER], self::BANK, 5000));
		$this->assertNull($this->defaults()->fullAllocations('u', [self::SEN], 4711, 5000));
	}

	public function testFullAllocationsNullWennKeinerBleibt(): void {
		$this->otherActive = false;
		$this->assertNull($this->defaults()->fullAllocations('u', [self::ALT, self::TRAEGER], self::AUFWAND, 5000));
		$this->assertNull($this->defaults()->fullAllocations('u', [], self::AUFWAND, 5000));
		$this->assertNull($this->defaults()->fullAllocations('u', [self::SEN], self::AUFWAND, 0));
	}

	public function testDefaultsOf(): void {
		$this->assertSame([5 => [self::SEN, self::TRAEGER]], $this->defaults()->defaultsOf('rule', [5]));
	}

	public function testLookupByDimension(): void {
		$map = $this->defaults()->lookupByDimension('u');
		$this->assertNotNull($map);
		$this->assertSame(['c' . self::SEN => self::SEN], $map[self::STANDARD]);
		$this->assertSame(['c' . self::TRAEGER => self::TRAEGER], $map[self::ANDERE]);
	}

	public function testLookupByDimensionKuerzelVorNameNurInnerhalbDerDimension(): void {
		// Der Name des Werts 3 gleicht dem Kürzel des Werts 4 – gilt aber nur in dessen eigener Dimension.
		$map = $this->defaults(namesClash: true)->lookupByDimension('u');
		$this->assertNotNull($map);
		$this->assertSame(self::SEN, $map[self::STANDARD]['c4']);
		$this->assertSame(self::TRAEGER, $map[self::ANDERE]['c4']);
	}

	public function testLookupByDimensionNullBeiAusgeschaltetemModul(): void {
		$this->enabled = false;
		$this->assertNull($this->defaults()->lookupByDimension('u'));
	}

	public function testAssignableError(): void {
		$this->assertNull($this->defaults()->assignableError('u', self::TRAEGER));
		$this->assertNull($this->defaults()->assignableError('u', self::SEN));
		$this->assertNull($this->defaults()->assignableError('u', self::ALT));
		$this->assertSame('unknown', $this->defaults()->assignableError('u', 77));
		$this->enabled = false;
		$this->assertSame('disabled', $this->defaults()->assignableError('u', self::SEN));
	}

	public function testUsageZaehltVerknuepfungen(): void {
		$this->linkCounts = ['rule' => 1, 'rule_part' => 2, 'contribution_group' => 1];
		$this->assertSame(
			['rules' => 3, 'invoiceLines' => 0, 'contributionGroups' => 1],
			$this->defaults()->usage(self::SEN),
		);
	}
}
