<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AccountEvaluationLock;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenterService;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;
use OCA\Vereinsbuchhaltung\Service\SepaDebtorAccountService;
use OCA\Vereinsbuchhaltung\Service\Statement\BankAccountMatcher;
use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Welches Geldkonto ein importierter Umsatz bebucht (Issue #154).
 *
 * Gemeldet wurde: ein MT940-Auszug nennt das eigene Konto als
 * "BLZ/Kontonummer", am Geldkonto steht aber nur die IBAN. Es gab keinen
 * Treffer, und die Zuordnung buchte still auf das erste Bankkonto – bei
 * mehreren Bankkonten womöglich das falsche. Die IBAN enthält BLZ und
 * Kontonummer; daran lässt sich das Konto auch ohne IBAN im Auszug erkennen.
 * Was sich nicht eindeutig erkennen lässt, scheitert jetzt mit Erklärung.
 */
class BankAccountResolutionTest extends TestCase {

	// BLZ 50010517, Kontonummer 0648489890
	private const GIRO_IBAN = 'DE12500105170648489890';
	// BLZ 12030000, Kontonummer 0000202051
	private const TAGESGELD_IBAN = 'DE02120300000000202051';

	public function testDieIbanEntscheidetWieBisher(): void {
		$service = $this->service($giro = $this->bank(1, self::GIRO_IBAN), $tagesgeld = $this->bank(2, self::TAGESGELD_IBAN));

		$this->assertSame($tagesgeld, $service->resolveBankAccount('book', 'DE02 1203 0000 0000 2020 51'));
		$this->assertSame($giro, $service->resolveBankAccount('book', self::GIRO_IBAN));
	}

	/** Der gemeldete Fall: MT940 :25: "50010517/0648489890", der Parser behält die Kontonummer. */
	public function testDieKontonummerFindetDasKontoUeberDessenIban(): void {
		$service = $this->service($this->bank(1, self::TAGESGELD_IBAN), $giro = $this->bank(2, self::GIRO_IBAN));

		$this->assertSame($giro, $service->resolveBankAccount('book', '0648489890'));
	}

	public function testKontonummerOhneFuehrendeNullenUndMitWaehrung(): void {
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $tagesgeld = $this->bank(2, self::TAGESGELD_IBAN));

		$this->assertSame($tagesgeld, $service->resolveBankAccount('book', '202051'));
		$this->assertSame($tagesgeld, $service->resolveBankAccount('book', '202051EUR'));
	}

	public function testNurDieBlzGenuegtWennSieEindeutigIst(): void {
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $tagesgeld = $this->bank(2, self::TAGESGELD_IBAN));

		$this->assertSame($tagesgeld, $service->resolveBankAccount('book', '12030000'));
	}

	public function testDieKontonummerGehtVorDerBlz(): void {
		// 12030000 ist die BLZ des Tagesgeldkontos und zugleich die Kontonummer des zweiten Kontos.
		$service = $this->service($this->bank(1, self::TAGESGELD_IBAN), $zweites = $this->bank(2, 'DE89500105170012030000'));

		$this->assertSame($zweites, $service->resolveBankAccount('book', '12030000'));
	}

	public function testUnbekanntesKontoBeiMehrerenBankkontenScheitertMitErklaerung(): void {
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $this->bank(2, self::TAGESGELD_IBAN));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('9999999999');
		$service->resolveBankAccount('book', '9999999999');
	}

	public function testZweiKontenMitDerselbenBlzSindNichtEindeutig(): void {
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $this->bank(2, 'DE89500105170012030000'));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('1200 Bank 1, 1200 Bank 2');
		$service->resolveBankAccount('book', '50010517');
	}

	public function testMitNurEinemBankkontoBleibtEsBeiDiesem(): void {
		$service = $this->service($this->other(5), $giro = $this->bank(1, self::TAGESGELD_IBAN));

		$this->assertSame($giro, $service->resolveBankAccount('book', '0648489890'));
	}

	/** Ohne Kontoangabe – oder mit bloßer Bezeichnung wie „Girokonto" – gibt es nichts zu verwechseln. */
	public function testOhneKontoangabeNimmtDieAppDasErsteBankkonto(): void {
		$service = $this->service($giro = $this->bank(1, self::GIRO_IBAN), $this->bank(2, self::TAGESGELD_IBAN));

		$this->assertSame($giro, $service->resolveBankAccount('book', null));
		$this->assertSame($giro, $service->resolveBankAccount('book', 'Girokonto'));
	}

	/**
	 * Der Standard-Kontenrahmen startet mit Bankkonto und Kasse, beide ohne
	 * IBAN. Dann gibt es nichts zu vergleichen – es bleibt beim ersten
	 * Bankkonto wie bisher, statt jede Zuordnung abzulehnen.
	 */
	public function testOhneIbanAnDenGeldkontenBleibtEsBeimErstenBankkonto(): void {
		$service = $this->service($bank = $this->bank(1, null), $this->bank(2, null));

		$this->assertSame($bank, $service->resolveBankAccount('book', 'DE12500105170648489890'));
		$this->assertSame($bank, $service->resolveBankAccount('book', '0648489890'));
	}

	/** Die Kasse (1000) steht nach Nummer vor dem Bankkonto (1200); ein Auszug kommt nie aus der Kasse. */
	public function testOhneIbanLandetNichtsInDerKasse(): void {
		$service = $this->service($this->named(1, 'Kasse'), $bank = $this->named(2, 'Bankkonto'));

		$this->assertSame($bank, $service->resolveBankAccount('book', self::GIRO_IBAN));
		$this->assertSame($bank, $service->resolveBankAccount('book', null));
	}

	#[DataProvider('names')]
	public function testKasseWirdAmNamenErkannt(string $name, bool $isCash): void {
		$service = $this->service($first = $this->named(1, $name), $second = $this->named(2, 'Zweites'));

		$this->assertSame($isCash ? $second : $first, $service->resolveBankAccount('book', null));
	}

	/** @return list<array{string, bool}> */
	public static function names(): array {
		return [['Barkasse', true], ['Handkasse Jugend', true], ['Kassen', true], ['Cash', true], ['Kreissparkasse', false], ['Sparkasse Girokonto', false], ['Volkskasse', false]];
	}

	public function testGibtEsNurKassenBleibtEsBeiDerErsten(): void {
		$service = $this->service($first = $this->named(1, 'Kasse'), $this->named(2, 'Barkasse'));

		$this->assertSame($first, $service->resolveBankAccount('book', null));
	}

	public function testPayPalKontoOhneIbanIstKeinRueckfall(): void {
		$service = $this->service($this->paypal(1, 'kasse@example.org'), $giro = $this->bank(2, null));

		$this->assertSame($giro, $service->resolveBankAccount('book', null));
	}

	public function testFragtNachDemGeldkontoSolangeKeinesEineIbanHat(): void {
		$service = $this->service($this->named(1, 'Kasse'), $this->named(2, 'Bankkonto'));

		$question = $service->moneyAccountQuestion('book', ['DE12 5001 0517 0648 4898 90', self::GIRO_IBAN, null, '0648489890', 'PAYPALKASSEEXAMPLEORG']);

		$this->assertSame([self::GIRO_IBAN], $question['ibans']);
		$this->assertSame([1, 2], array_column($question['accounts'], 'id'));
		$this->assertSame(2, $question['suggestedId']);
	}

	public function testFragtNichtWennEsNichtsZuKlaerenGibt(): void {
		$iban = [self::GIRO_IBAN];
		$this->assertNull($this->service($this->bank(1, null))->moneyAccountQuestion('book', $iban), 'nur ein Geldkonto');
		$this->assertNull($this->service($this->bank(1, null), $this->bank(2, self::TAGESGELD_IBAN))->moneyAccountQuestion('book', $iban), 'IBAN schon gepflegt');
		$this->assertNull($this->service($this->bank(1, null), $this->bank(2, null))->moneyAccountQuestion('book', ['0648489890', null]), 'keine IBAN im Auszug');
	}

	public function testEinKontoFuerZweiIbansWirdAbgelehnt(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service($this->bank(1, null), $this->bank(2, null))->saveMoneyAccountChoices('book', [self::GIRO_IBAN => 1, self::TAGESGELD_IBAN => 1]);
	}

	public function testGeldkontoOhneIbanIstKeinKandidat(): void {
		$service = $this->service($this->bank(1, null), $giro = $this->bank(2, self::GIRO_IBAN));

		$this->assertSame($giro, $service->resolveBankAccount('book', '648489890'));
	}

	public function testOhneBankkontoMeldetDieAppDasFehlende(): void {
		$service = $this->service($this->other(5));

		$this->expectException(DoesNotExistException::class);
		$service->resolveBankAccount('book', self::GIRO_IBAN);
	}

	public function testAuslaendischeIbanTrifftNurGenau(): void {
		$matcher = new BankAccountMatcher();
		$at = $this->bank(1, 'AT611904300234573201');

		$this->assertSame([$at], $matcher->candidates('AT611904300234573201', [$at]));
		$this->assertSame([], $matcher->candidates('00234573201', [$at]));
	}

	public function testPayPalKennungFindetDasPayPalKonto(): void {
		$paypal = $this->paypal(2, 'kasse@example.org,spender@example.com');
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $paypal);

		$this->assertSame($paypal, $service->resolveBankAccount('book', 'PAYPALSPENDEREXAMPLECOM'));
		$this->assertSame($paypal, $service->resolveBankAccount('book', 'PAYPALKASSEEXAMPLEORG'));
	}

	public function testPayPalKennungOhneTrefferFaelltNichtAufsGirokonto(): void {
		$service = $this->service($this->bank(1, self::GIRO_IBAN), $this->bank(2, null));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('PAYPALKASSEEXAMPLEORG');
		$service->resolveBankAccount('book', 'PAYPALKASSEEXAMPLEORG');
	}

	public function testPayPalKennungAuchBeiNurEinemGeldkonto(): void {
		$service = $this->service($this->bank(1, null));

		$this->expectException(\InvalidArgumentException::class);
		$service->resolveBankAccount('book', 'PAYPALKASSEEXAMPLEORG');
	}

	public function testPayPalKennungPasstZuZweiKonten(): void {
		$a = $this->paypal(1, 'kasse@example.org');
		$b = $this->paypal(2, 'kasse@example.org');
		$b->setNumber('1210');
		$service = $this->service($a, $b);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('1200 Bank 1, 1210 Bank 2');
		$service->resolveBankAccount('book', 'PAYPALKASSEEXAMPLEORG');
	}

	/** Review Focus 5: ein PayPal-Konto ohne IBAN darf die Zuordnung der Bankumsätze nicht verändern. */
	public function testGirokontoUnveraendertNebenPayPalKonto(): void {
		$service = $this->service($giro = $this->bank(1, self::GIRO_IBAN), $this->paypal(2, 'kasse@example.org'));

		$this->assertSame($giro, $service->resolveBankAccount('book', self::GIRO_IBAN));
		$this->assertSame($giro, $service->resolveBankAccount('book', null));
	}

	private function paypal(int $id, string $addresses): Account {
		$account = $this->bank($id, null);
		$account->setPaypalEmail($addresses);
		return $account;
	}

	private function bank(int $id, ?string $iban): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber('1200');
		$account->setName('Bank ' . $id);
		$account->setIsBank(true);
		$account->setIban($iban);
		return $account;
	}

	private function named(int $id, string $name): Account {
		$account = $this->bank($id, null);
		$account->setName($name);
		return $account;
	}

	private function other(int $id): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber('4000');
		$account->setName('Beiträge');
		$account->setIsBank(false);
		return $account;
	}

	private function service(Account ...$accounts): AccountService {
		$mapper = $this->createMock(AccountMapper::class);
		$mapper->method('findAll')->willReturn($accounts);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new AccountService(
			$mapper,
			$this->createMock(JournalLineMapper::class),
			$this->createMock(RuleMapper::class),
			$this->createMock(BudgetMapper::class),
			$this->transactionRunner(),
			new RowNormalizer(),
			$this->createMock(CostCenterService::class),
			$this->createMock(AccountEvaluationLock::class),
			$this->createMock(AuditService::class),
			$this->createMock(IbanValidator::class),
			$this->createMock(SepaDebtorAccountService::class),
			$this->createMock(SepaImportSettingsService::class),
			$l10n,
		);
	}

	private function transactionRunner(): TransactionRunner {
		$runner = $this->createMock(TransactionRunner::class);
		$runner->method('run')->willReturnCallback(static fn (callable $work) => $work());
		return $runner;
	}
}
