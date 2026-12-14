<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\Sepa\MandateReferenceRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SEPA-Regeln für eine von Hand eingegebene Mandatsreferenz (Issue #451).
 */
class MandateReferenceRulesTest extends TestCase {

	/** @return array<string, array{string}> */
	public static function gueltig(): array {
		return [
			'erzeugt' => ['M-12'],
			'Sonderzeichen' => ["MAND/2026-(1)+A.B,C:D?E'F"],
			'35 Zeichen' => [str_repeat('A', 35)],
		];
	}

	#[DataProvider('gueltig')]
	public function testGueltig(string $reference): void {
		$this->assertTrue(MandateReferenceRules::isValid($reference));
	}

	/** @return array<string, array{string}> */
	public static function ungueltig(): array {
		return [
			'leer' => [''],
			'36 Zeichen' => [str_repeat('A', 36)],
			'Leerzeichen' => ['M 12'],
			'Umlaut' => ['Mueller-Ä'],
			'Unterstrich' => ['M_12'],
			'Backslash' => ['M\\12'],
			'Schrägstrich am Anfang' => ['/M-12'],
			'Schrägstrich am Ende' => ['M-12/'],
			'doppelter Schrägstrich' => ['M//12'],
			'Raute' => ['M#12'],
		];
	}

	#[DataProvider('ungueltig')]
	public function testUngueltig(string $reference): void {
		$this->assertFalse(MandateReferenceRules::isValid($reference));
	}

	public function testPraefix(): void {
		$this->assertTrue(MandateReferenceRules::isValidPrefix(''));
		$this->assertTrue(MandateReferenceRules::isValidPrefix('TSV-MAND'));
		$this->assertFalse(MandateReferenceRules::isValidPrefix('TSV Mand'));
		$this->assertFalse(MandateReferenceRules::isValidPrefix('Grün'));
		$this->assertFalse(MandateReferenceRules::isValidPrefix('/M'));
	}
}
