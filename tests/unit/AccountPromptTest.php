<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AccountPrompt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** KI-Kontovorschläge (#5): was an die KI geht und was von ihrer Antwort gilt. */
class AccountPromptTest extends TestCase {

	private static function tx(string $partner, string $purpose, int $cents = -4200): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(4711);
		$tx->setCounterparty($partner);
		$tx->setCounterpartyIban('DE89370400440532013000');
		$tx->setPurpose($purpose);
		$tx->setAmountCents($cents);
		$tx->setCurrency('EUR');
		return $tx;
	}

	/** @return array<array-key, Account> */
	private static function accounts(): array {
		$accounts = [];
		foreach ([['5100', 'Miete', 'expense', 7], ['4000', 'Beiträge', 'income', 8]] as [$number, $name, $type, $id]) {
			$account = new Account();
			$account->setId($id);
			$account->setNumber($number);
			$account->setName($name);
			$account->setType($type);
			$accounts[$number] = $account;
		}
		return $accounts;
	}

	public function testNenntUmsatzUndKontenAberKeineIds(): void {
		$prompt = AccountPrompt::build([self::tx('Hausverwaltung "Süd"', "Miete\nJanuar")], self::accounts());

		$this->assertStringContainsString('{"number":"5100","name":"Miete","type":"expense"}', $prompt);
		$this->assertStringContainsString('{"ref":1,"direction":"outgoing","amount":"42.00 EUR","partner":"Hausverwaltung \"Süd\"","purpose":"Miete Januar"}', $prompt);
		$this->assertStringNotContainsString('4711', $prompt);
		$this->assertStringNotContainsString('DE89', $prompt);
	}

	/** @return array<string, array{string, string}> */
	public static function ibans(): array {
		return [
			'am Stück' => ['Miete DE89370400440532013000 Januar', 'Miete [IBAN] Januar'],
			'in Gruppen' => ['DE89 3704 0044 0532 0130 00 Miete Januar', '[IBAN] Miete Januar'],
			'am Wort' => ['IBANDE89370400440532013000', 'IBAN[IBAN]'],
			'klein' => ['de89370400440532013000', '[IBAN]'],
			'Niederlande' => ['NL91 ABNA 0417 1643 00 Miete', '[IBAN] Miete'],
			'Österreich' => ['AT611904300234573201', '[IBAN]'],
			'keine IBAN' => ['Rechnung RE2026 0815 vom 12.12.', 'Rechnung RE2026 0815 vom 12.12.'],
		];
	}

	#[DataProvider('ibans')]
	public function testEntferntIbans(string $purpose, string $expected): void {
		$prompt = AccountPrompt::build([self::tx('A', $purpose)], self::accounts());
		$this->assertStringContainsString('"purpose":"' . $expected . '"', $prompt);
	}

	public function testUngueltigesUtf8GehtNichtUngeprueftMit(): void {
		$prompt = AccountPrompt::build([self::tx('A', "\xFF DE89370400440532013000")], self::accounts());
		$this->assertStringContainsString('"purpose":""', $prompt);
	}

	/** @return array<string, array{string, array<int, int>|null}> */
	public static function answers(): array {
		return [
			'sauber' => ['{"suggestions":[{"ref":1,"account":"5100"},{"ref":2,"account":"4000"}]}', [11 => 7, 12 => 8]],
			'mit Codezaun und Text' => ["Here {you} go:\n```json\n{\"suggestions\":[{\"ref\":1,\"account\":\"5100\"}]}\n```", [11 => 7]],
			'Zahlen statt Text' => ['{"suggestions":[{"ref":"1","account":5100}]}', [11 => 7]],
			'kein Konto' => ['{"suggestions":[{"ref":1,"account":null}]}', []],
			'erfundenes Konto' => ['{"suggestions":[{"ref":1,"account":"9999"}]}', []],
			'unbekannter Umsatz' => ['{"suggestions":[{"ref":3,"account":"5100"},{"ref":0,"account":"5100"}]}', []],
			'widersprüchlich' => ['{"suggestions":[{"ref":1,"account":"5100"},{"ref":1,"account":"4000"}]}', []],
			'falsche Form' => ['{"suggestions":["5100",{"ref":[1],"account":"5100"}]}', []],
			'kein JSON' => ['Ich weiß es nicht.', null],
			'leer' => ['', null],
		];
	}

	/** @param array<int, int>|null $expected */
	#[DataProvider('answers')]
	public function testLiestAntwort(string $answer, ?array $expected): void {
		$this->assertSame($expected, AccountPrompt::parse($answer, [11, 12], self::accounts()));
	}
}
