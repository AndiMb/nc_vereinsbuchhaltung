<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Sperre für fehlende Pflichtangaben (Issue #429): nur mit eingeschalteter
 * Einstellung, nur für Konten, die eine Verteilung tragen können, und nie
 * für eine deaktivierte Dimension.
 *
 * Bestand: Aufwandskonto 10 „5000 Miete“ verlangt Dimension 1, Bankkonto 20
 * trägt (fälschlich) ebenfalls einen Pflichteintrag. Wert 100 gehört zu
 * Dimension 1.
 */
class RequiredDimensionGuardTest extends TestCase {

	private bool $enforced = true;
	/** @var list<int> */
	private array $inactive = [];

	private function account(int $id, string $number, string $name, string $type): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber($number);
		$account->setName($name);
		$account->setType($type);
		return $account;
	}

	private function guard(): RequiredDimensionGuard {
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('enforcesRequired')->willReturnCallback(fn (): bool => $this->enforced);
		$required = $this->createMock(AccountRequiredDimensionMapper::class);
		$required->method('findByAccounts')->willReturnCallback(
			static fn (string $userId, ?array $ids = null): array => array_intersect_key([10 => [1], 20 => [1]], array_flip($ids ?? [10, 20])),
		);
		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('findAll')->willReturn([
			$this->account(10, '5000', 'Miete', 'expense'),
			$this->account(20, '1200', 'Bank', 'asset'),
		]);
		$dimension = new Dimension();
		$dimension->setId(1);
		$dimensions = $this->createMock(DimensionService::class);
		$dimensions->method('inactiveIds')->willReturnCallback(fn (): array => $this->inactive);
		$dimensions->method('valueDimensions')->willReturn([100 => 1]);
		$dimensions->method('resolve')->willReturn($dimension);
		$dimensions->method('label')->willReturn('Kostenstelle');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$currency = $this->createMock(ClubCurrency::class);
		$currency->method('format')->willReturnCallback(static fn (int $cents): string => number_format($cents / 100, 2, ',', '.') . ' €');
		return new RequiredDimensionGuard($settings, $required, $accounts, $dimensions, $l10n, $currency);
	}

	public function testSchalterAusPrueftNichts(): void {
		$this->enforced = false;
		$this->guard()->assert('u', [['accountId' => 10, 'amountCents' => 5000]]);
		$this->addToAssertionCount(1);
	}

	public function testWirftMitKontoDimensionUndRestbetrag(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Für das Konto „5000 Miete“ ist die Angabe „Kostenstelle“ verpflichtend; 70,00 € sind noch nicht zugeordnet.');
		$this->guard()->assert('u', [
			['accountId' => 10, 'amountCents' => 10000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 3000]]],
		]);
	}

	public function testVolleAngabeGehtDurch(): void {
		$this->guard()->assert('u', [
			['accountId' => 10, 'amountCents' => 10000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 10000]]],
		]);
		$this->addToAssertionCount(1);
	}

	public function testBestandskontoKannKeineVerteilungTragen(): void {
		$this->guard()->assert('u', [['accountId' => 20, 'amountCents' => 5000]]);
		$this->addToAssertionCount(1);
	}

	public function testDeaktivierteDimensionWirdNichtVerlangt(): void {
		$this->inactive = [1];
		$this->guard()->assert('u', [['accountId' => 10, 'amountCents' => 5000]]);
		$this->addToAssertionCount(1);
	}

	public function testOhneZeilenGeschiehtNichts(): void {
		$this->guard()->assert('u', []);
		$this->addToAssertionCount(1);
	}

	// --- Zeilen eines Buchungssatzes ---------------------------------------

	public function testBuchungszeilenTragenDenBetragIhrerSeite(): void {
		$this->assertSame(
			[
				['accountId' => 10, 'amountCents' => 5000, 'allocations' => [['costCenterId' => 100, 'amountCents' => 5000]]],
				['accountId' => 20, 'amountCents' => 5000, 'allocations' => []],
			],
			RequiredDimensionGuard::journalLines([
				['accountId' => 10, 'debitCents' => 5000, 'creditCents' => 0, 'allocations' => [['costCenterId' => 100, 'amountCents' => 5000]]],
				['accountId' => 20, 'debitCents' => 0, 'creditCents' => 5000],
			], false),
		);
	}

	public function testBeimAendernZaehlenNurZeilenMitAngabe(): void {
		// Ohne den Schlüssel hat der Aufrufer nichts gesagt; die gespeicherte
		// Verteilung bleibt dann stehen und ist nicht zu beanstanden.
		$this->assertSame(
			[['accountId' => 10, 'amountCents' => 5000, 'allocations' => []]],
			RequiredDimensionGuard::journalLines([
				['accountId' => 10, 'debitCents' => 5000, 'creditCents' => 0, 'allocations' => []],
				['accountId' => 11, 'debitCents' => 0, 'creditCents' => 5000],
			], true),
		);
	}
}
