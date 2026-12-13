<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\Sepa\SepaArea;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #407: Konten in SEPA-Ländern außerhalb des EWR brauchen BIC und
 * Anschrift. Entschieden wird allein am Länderkürzel der IBAN.
 */
class SepaAreaTest extends TestCase {

	/** @return array<string, array{string}> */
	public static function eeaIbans(): array {
		return [
			'Deutschland' => ['DE02120300000000202051'],
			'Österreich' => ['AT611904300234573201'],
			'Frankreich' => ['FR1420041010050500013M02606'],
			'Island (EWR, nicht EU)' => ['IS140159260076545510730339'],
			'Liechtenstein (EWR, nicht EU)' => ['LI21088100002324013AA'],
			'Norwegen (EWR, nicht EU)' => ['NO9386011117947'],
			'kleingeschrieben mit Leerzeichen' => ['de02 1203 0000 0000 2020 51'],
		];
	}

	#[DataProvider('eeaIbans')]
	public function testEwrKontenSindNichtAusserhalb(string $iban): void {
		$this->assertFalse(SepaArea::isOutsideEea($iban));
	}

	/** @return array<string, array{string}> */
	public static function nonEeaIbans(): array {
		return [
			'Schweiz' => ['CH9300762011623852957'],
			'Vereinigtes Königreich' => ['GB29NWBK60161331926819'],
			'Monaco' => ['MC5811222000010123456789030'],
			'San Marino' => ['SM86U0322509800000000270100'],
			'Andorra' => ['AD1200012030200359100100'],
			'Vatikan' => ['VA59001123000012345678'],
			'Gibraltar' => ['GI75NWBK000000007099453'],
			'Schweiz kleingeschrieben mit Leerzeichen' => ['ch93 0076 2011 6238 5295 7'],
			'Leerzeichen vor dem Länderkürzel' => ['  GB29 NWBK 6016 1331 9268 19'],
		];
	}

	#[DataProvider('nonEeaIbans')]
	public function testSepaLaenderAusserhalbDesEwrSindAusserhalb(string $iban): void {
		$this->assertTrue(SepaArea::isOutsideEea($iban));
	}

	/**
	 * Ohne erkennbares Länderkürzel lässt sich nichts entscheiden – dann gilt
	 * keine zusätzliche Pflicht (die Form der IBAN prüft der IbanValidator).
	 *
	 * @return array<string, array{?string}>
	 */
	public static function undecidable(): array {
		return [
			'null' => [null],
			'leer' => [''],
			'nur Leerzeichen' => ['   '],
			'ein Zeichen' => ['C'],
			'Ziffern statt Länderkürzel' => ['1234567890'],
			'Sonderzeichen' => ['-H93'],
		];
	}

	#[DataProvider('undecidable')]
	public function testOhneLaenderkuerzelKeinePflicht(?string $iban): void {
		$this->assertFalse(SepaArea::isOutsideEea($iban));
	}

	/** Die Liste: 27 EU-Staaten plus Island, Liechtenstein, Norwegen. */
	public function testDieEwrListeUmfasstGenauDreissigLaender(): void {
		$this->assertCount(30, SepaArea::EEA_COUNTRIES);
		$this->assertCount(30, array_unique(SepaArea::EEA_COUNTRIES));
		foreach (['IS', 'LI', 'NO', 'DE', 'HR', 'CY', 'MT'] as $country) {
			$this->assertContains($country, SepaArea::EEA_COUNTRIES);
		}
		foreach (['CH', 'GB', 'MC', 'SM'] as $country) {
			$this->assertNotContains($country, SepaArea::EEA_COUNTRIES);
		}
	}
}
