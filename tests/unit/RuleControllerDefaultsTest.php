<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\RuleController;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenter;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\Rule;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\RulePart;
use OCA\Vereinsbuchhaltung\Db\RulePartMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Vorgaben je Dimension an Importregeln und Regelteilen (#354): Liste statt
 * Einzelfeld, Spiegelspalte, Übernahme der gespeicherten Teil-Vorgaben nach
 * Position und Aufräumen der Verknüpfungen.
 */
class RuleControllerDefaultsTest extends TestCase {

	/** Werte der Standarddimension (1) */
	private const SEN_A = 11;
	private const SEN_B = 12;
	/** Werte der zweiten Dimension (2) */
	private const TRAEGER_A = 21;
	private const TRAEGER_B = 22;

	/** @var list<int> */
	private array $storedRule = [];
	/** @var list<list<int>> gespeicherte Teil-Vorgaben nach Position */
	private array $storedParts = [];
	/** @var list<array{0:string, 1:int, 2:list<int>}> */
	private array $linkWrites = [];
	/** @var list<array{0:string, 1:list<int>}> */
	private array $linkDeletes = [];
	/** @var list<list<array{defaults:list<int>, mirror:?int}>> */
	private array $replaced = [];

	protected function setUp(): void {
		$this->storedRule = [];
		$this->storedParts = [];
		$this->linkWrites = [];
		$this->linkDeletes = [];
		$this->replaced = [];
	}

	private function storedRule(): Rule {
		$rule = new Rule();
		$rule->setId(8);
		$rule->setMatchField('purpose');
		$rule->setMatchValue('Miete');
		$rule->setContraAccountId(5);
		$rule->setDefaultsList($this->storedRule);
		$rule->setCostCenterId($this->storedRule === [] ? null : $this->storedRule[0]);
		$parts = [];
		foreach ($this->storedParts as $i => $defaults) {
			$part = new RulePart();
			$part->setId(100 + $i);
			$part->setAccountId(10 + $i);
			$part->setAmountCents(100);
			$part->setDefaultsList($defaults);
			$parts[] = $part;
		}
		$rule->setPartsList($parts);
		return $rule;
	}

	/** @param array<string, mixed> $params */
	private function controller(array $params): RuleController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$mapper = $this->createMock(RuleMapper::class);
		$mapper->method('insert')->willReturnCallback(static function (Rule $r): Rule {
			$r->setId(9);
			return $r;
		});
		$mapper->method('update')->willReturnArgument(0);
		$mapper->method('find')->willReturnCallback(fn (): Rule => $this->storedRule());
		$costCenters = $this->createMock(BookingCostCenterMapper::class);
		$costCenters->method('findAll')->willReturnCallback(static function (): array {
			$values = [];
			foreach ([self::SEN_A, self::SEN_B, self::TRAEGER_A, self::TRAEGER_B] as $id) {
				$cc = new BookingCostCenter();
				$cc->setId($id);
				$values[] = $cc;
			}
			return $values;
		});
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturn(true);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => $p === [] ? $text : vsprintf($text, $p));
		$standard = new Dimension();
		$standard->setId(1);
		$standard->setActive(true);
		$standard->setIsDefault(true);
		$standard->setSortOrder(0);
		$second = new Dimension();
		$second->setId(2);
		$second->setActive(true);
		$second->setIsDefault(false);
		$second->setSortOrder(1);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('ensureDefault')->willReturn($standard);
		$dimensions->method('all')->willReturn([$standard, $second]);
		$dimensions->method('valueDimensions')->willReturn([
			self::SEN_A => 1, self::SEN_B => 1, self::TRAEGER_A => 2, self::TRAEGER_B => 2,
		]);
		$dimensions->method('label')->willReturn('Kostenstelle');
		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('find')->willReturn(new Account());
		$costCenterDefaults = new CostCenterDefaults($settings, $costCenters, $accounts, $this->createMock(RuleMapper::class), $dimensions, $l10n);
		$dimensionDefaults = new DimensionDefaults($dimensions, $costCenterDefaults, $l10n);

		$parts = $this->createMock(RulePartMapper::class);
		$parts->method('replaceForRule')->willReturnCallback(function (string $userId, int $ruleId, array $list): array {
			$this->replaced[] = array_map(static fn (RulePart $p): array => [
				'defaults' => $p->getDefaultsList(),
				'mirror' => $p->getCostCenterId(),
			], $list);
			foreach ($list as $i => $part) {
				$part->setId(200 + $i);
			}
			return $list;
		});
		$links = $this->createMock(DimensionDefaultMapper::class);
		$links->method('replace')->willReturnCallback(function (string $userId, string $type, int $id, array $values): void {
			$this->linkWrites[] = [$type, $id, $values];
		});
		$links->method('deleteByOwners')->willReturnCallback(function (string $type, array $ids): void {
			$this->linkDeletes[] = [$type, $ids];
		});
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $work) => $work());
		return new RuleController($request, $mapper, $l10n, $parts, $accounts, $transaction, $dimensionDefaults, $links);
	}

	private function rule(DataResponse $response): Rule {
		$data = $response->getData();
		$this->assertInstanceOf(Rule::class, $data, json_encode($data) ?: '');
		return $data;
	}

	public function testCreateMitDefaultsSpeichertUndSpiegelt(): void {
		$response = $this->controller(['defaults' => [self::SEN_A, self::TRAEGER_A]])
			->create('purpose', 'Miete', 5, 0, null, null);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame([['rule', 9, [self::SEN_A, self::TRAEGER_A]]], $this->linkWrites);
		$this->assertSame(self::SEN_A, $this->rule($response)->getCostCenterId());
		$this->assertSame([self::SEN_A, self::TRAEGER_A], $this->rule($response)->jsonSerialize()['defaults']);
	}

	public function testRegelDarWertEinerAndarenDimensionTragen(): void {
		$response = $this->controller(['defaults' => [self::TRAEGER_B]])
			->create('purpose', 'Miete', 5, 0, null, null);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame([['rule', 9, [self::TRAEGER_B]]], $this->linkWrites);
		$this->assertNull($this->rule($response)->getCostCenterId());
	}

	public function testUpdateNurCostCenterIdBehaeltKostentraeger(): void {
		$this->storedRule = [self::SEN_A, self::TRAEGER_A];
		$response = $this->controller(['costCenterId' => self::SEN_B])
			->update(8, 'purpose', 'Miete', 5, 0, self::SEN_B);

		$this->assertSame([['rule', 8, [self::SEN_B, self::TRAEGER_A]]], $this->linkWrites);
		$this->assertSame(self::SEN_B, $this->rule($response)->getCostCenterId());
	}

	/** Alter Aufrufer mit nur costCenterId: andere Dimensionen bleiben unberührt. */
	public function testAltesFeldLaesstAndereDimensionUnberuehrt(): void {
		$this->storedRule = [self::SEN_A, self::TRAEGER_A];
		$this->controller(['costCenterId' => null])->update(8, 'purpose', 'Miete', 5, 0, null);

		$this->assertSame([['rule', 8, [self::TRAEGER_A]]], $this->linkWrites);
	}

	public function testUpdateDefaultsLeerEntferntAlleUndSpiegeltNull(): void {
		$this->storedRule = [self::SEN_A, self::TRAEGER_A];
		$response = $this->controller(['defaults' => []])->update(8, 'purpose', 'Miete', 5);

		$this->assertSame([['rule', 8, []]], $this->linkWrites);
		$this->assertNull($this->rule($response)->getCostCenterId());
	}

	public function testUpdateOhneAngabeBehaeltVorgaben(): void {
		$this->storedRule = [self::SEN_A, self::TRAEGER_A];
		$response = $this->controller([])->update(8, 'purpose', 'Nebenkosten', 5);

		$this->assertSame([['rule', 8, [self::SEN_A, self::TRAEGER_A]]], $this->linkWrites);
		$this->assertSame(self::SEN_A, $this->rule($response)->getCostCenterId());
	}

	public function testTeilOhneDefaultsUebernimmtPerIndex(): void {
		$this->storedParts = [[self::SEN_A, self::TRAEGER_A], [self::TRAEGER_B]];
		$parts = [
			['accountId' => 10, 'amount' => 1, 'costCenterId' => self::SEN_B],
			['accountId' => 11, 'amount' => 2],
		];
		$this->controller(['parts' => $parts])->update(8, 'purpose', 'Miete', 5, 0, null, $parts);

		$this->assertSame([
			['rule', 8, []],
			['rule_part', 200, [self::SEN_B, self::TRAEGER_A]],
			['rule_part', 201, [self::TRAEGER_B]],
		], $this->linkWrites);
		$this->assertSame(self::SEN_B, $this->replaced[0][0]['mirror']);
		$this->assertNull($this->replaced[0][1]['mirror']);
	}

	public function testErneutesSpeichernBehaeltTeilVorgaben(): void {
		$this->storedParts = [[self::SEN_A, self::TRAEGER_A], [self::TRAEGER_B]];
		$parts = [
			['accountId' => 10, 'amount' => 1, 'costCenterId' => self::SEN_A, 'defaults' => [self::SEN_A, self::TRAEGER_A]],
			['accountId' => 11, 'amount' => 2, 'costCenterId' => null, 'defaults' => [self::TRAEGER_B]],
		];
		$this->controller(['parts' => $parts])->update(8, 'purpose', 'Miete', 5, 0, null, $parts);

		$this->assertSame([
			['rule', 8, []],
			['rule_part', 200, [self::SEN_A, self::TRAEGER_A]],
			['rule_part', 201, [self::TRAEGER_B]],
		], $this->linkWrites);
	}

	public function testZweiWerteEinerDimensionImTeil(): void {
		$parts = [['accountId' => 10, 'amount' => 1, 'defaults' => [self::SEN_A, self::SEN_B]]];
		$response = $this->controller(['parts' => $parts])->create('purpose', 'Miete', 5, 0, null, $parts);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Je Kostenstelle ist nur eine Vorgabe möglich.'], $response->getData());
		$this->assertSame([], $this->linkWrites);
	}

	public function testUpdateOhnePartsLaesstTeilVerknuepfungenUnberuehrt(): void {
		$this->storedParts = [[self::SEN_A]];
		$this->controller([])->update(8, 'purpose', 'Miete', 5);

		$this->assertSame([], $this->replaced);
		$this->assertSame([['rule', 8, []]], $this->linkWrites);
	}

	public function testDestroyLoeschtVerknuepfungen(): void {
		$this->storedParts = [[self::SEN_A]];
		$this->controller([])->destroy(8);

		$this->assertSame([['rule', [8]]], $this->linkDeletes);
	}
}
