<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\DonationPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Zeiträume einer regelmäßigen Spende (#406): ab ihrem Beginn, nicht ab dem Beitragsjahr. */
class DonationPeriodTest extends TestCase {

	/** @return array<string, array{0: string, 1: int, 2: string, 3: string}> */
	public static function zeitraeume(): array {
		return [
			'jährlich ab Dezember' => ['2026-12-01', 12, '2026-12-01', '2027-11-30'],
			'vierteljährlich über den Jahreswechsel' => ['2026-11-15', 3, '2026-11-15', '2027-02-14'],
			'monatlich' => ['2027-01-01', 1, '2027-01-01', '2027-01-31'],
			'Monatsende im kurzen Monat' => ['2027-01-31', 1, '2027-01-31', '2027-02-27'],
		];
	}

	#[DataProvider('zeitraeume')]
	public function testZeitraumBeginntMitDerSpende(string $start, int $months, string $from, string $to): void {
		$this->assertSame([$from, $to], DonationPeriod::from($start, $months));
	}

	public function testTagDesBeginnsGiltNachKurzemMonatWeiter(): void {
		$this->assertSame(['2027-02-28', '2027-03-30'], DonationPeriod::from('2027-02-28', 1, '2027-01-31'));
		$this->assertSame(['2027-03-31', '2027-04-29'], DonationPeriod::from('2027-03-31', 1, '2027-01-31'));
	}

	public function testMonatsendeBleibtImMonat(): void {
		$this->assertSame('2028-02-29', DonationPeriod::addMonths('2028-01-31', 1));
		$this->assertSame('2028-03-31', DonationPeriod::addMonths('2028-01-31', 2));
	}
}
