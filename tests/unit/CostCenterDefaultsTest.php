<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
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

	private function defaults(int $rulesUsing = 0): CostCenterDefaults {
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);

		$cc = static function (int $id, bool $active): BookingCostCenter {
			$c = new BookingCostCenter();
			$c->setId($id);
			$c->setCode('C' . $id);
			$c->setActive($active);
			return $c;
		};
		$costCenters = $this->createMock(BookingCostCenterMapper::class);
		$costCenters->method('findAll')->willReturn([$cc(self::SEN, true), $cc(self::ALT, false), $cc(self::TRAEGER, true)]);

		$default = new Dimension();
		$default->setId(self::STANDARD);
		$default->setActive($this->defaultActive);
		$default->setIsDefault(true);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('ensureDefault')->willReturn($default);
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

		$rules = $this->createMock(RuleMapper::class);
		$rules->method('countByCostCenter')->willReturn($rulesUsing);

		return new CostCenterDefaults($settings, $costCenters, $accounts, $rules, $dimensions, $l10n);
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

	public function testUsableIdsNurAktive(): void {
		$this->assertSame([self::SEN], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsLeerBeiAusgeschaltetemModul(): void {
		$this->enabled = false;
		$this->assertSame([], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsNurStandarddimension(): void {
		// Der aktive Wert der zweiten Dimension gehört nicht dazu.
		$this->assertSame([self::SEN], $this->defaults()->usableIds('u'));
	}

	public function testUsableIdsLeerWennStandarddimensionInaktiv(): void {
		$this->defaultActive = false;
		$this->assertSame([], $this->defaults()->usableIds('u'));
	}

	public function testFullAllocationMitWertAndererDimensionIstNull(): void {
		$this->assertNull($this->defaults()->fullAllocation('u', self::TRAEGER, self::AUFWAND, 12345));
	}

	public function testLookupNurStandarddimension(): void {
		$map = $this->defaults()->lookup('u');
		$this->assertNotNull($map);
		$this->assertSame([self::SEN], array_values(array_unique($map)));
		$this->assertArrayNotHasKey('c' . self::TRAEGER, $map);
	}

	public function testAssignableErrorBeiAndererDimension(): void {
		$error = $this->defaults()->assignableError('u', self::TRAEGER);
		$this->assertIsString($error);
		$this->assertStringContainsString('„Kostenstellen“', $error);
		$this->assertNull($this->defaults()->assignableError('u', self::SEN));
		$this->assertNull($this->defaults()->assignableError('u', self::ALT));
		$this->assertSame('unknown', $this->defaults()->assignableError('u', 77));
	}

	public function testUsageZaehltRegeln(): void {
		$this->assertSame(2, $this->defaults(2)->usage(self::SEN)['rules']);
	}
}
