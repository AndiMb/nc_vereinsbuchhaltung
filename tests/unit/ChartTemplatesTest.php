<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Service\ChartTemplates;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Kontenrahmen-Vorlagen je Vereinsart (Issue #4): jede Vorlage ist der schlanke
 * Standardrahmen plus Konten für die Vereinsart. Die Listen stehen hier
 * wörtlich, damit eine versehentliche Änderung auffällt – an den Vorlagen und
 * am Standardrahmen, auf dessen Nummern sich Beispieldaten, Handbuch und
 * E2E-Specs verlassen.
 */
class ChartTemplatesTest extends TestCase {

	/** Der Standardrahmen, wie er vor den Vorlagen fest in AccountService::DEFAULTS stand. */
	private const STANDARD = [
		['number' => '1200', 'name' => 'Bankkonto', 'type' => 'asset', 'category' => 'Geldkonten', 'isBank' => true],
		['number' => '1000', 'name' => 'Kasse', 'type' => 'asset', 'category' => 'Geldkonten', 'isBank' => true],
		['number' => '0800', 'name' => 'Vereinsvermögen', 'type' => 'equity', 'category' => 'Eigenkapital'],
		['number' => '4000', 'name' => 'Mitgliedsbeiträge', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4100', 'name' => 'Spenden', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4200', 'name' => 'Zuschüsse / Fördermittel', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4300', 'name' => 'Veranstaltungseinnahmen', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'zweckbetrieb'],
		['number' => '4900', 'name' => 'Sonstige Einnahmen', 'type' => 'income', 'category' => 'Einnahmen'],
		['number' => '5000', 'name' => 'Raum- / Mietkosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5100', 'name' => 'Versicherungen / Beiträge', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5200', 'name' => 'Veranstaltungskosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'zweckbetrieb'],
		['number' => '5300', 'name' => 'Büro- / Verwaltungskosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5400', 'name' => 'Bankgebühren', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5900', 'name' => 'Sonstige Ausgaben', 'type' => 'expense', 'category' => 'Ausgaben'],
	];

	/** Was jede Vorlage zum Standardrahmen hinzufügt: [Nummer, Name, Typ, Sphäre]. */
	private const ADDITIONS = [
		'standard' => [],
		'choir' => [
			['4310', 'Konzerteinnahmen / Eintrittsgelder', 'income', 'zweckbetrieb'],
			['4320', 'Auftrittshonorare', 'income', 'zweckbetrieb'],
			['4400', 'Bewirtungserlöse', 'income', 'wirtschaftlich'],
			['5110', 'Verbandsbeiträge', 'expense', 'ideell'],
			['5210', 'Chorfahrten / Reisekosten', 'expense', 'ideell'],
			['5500', 'Chorleitung / Honorare', 'expense', 'ideell'],
			['5510', 'Stimmbildung / Fortbildung', 'expense', 'ideell'],
			['5600', 'Noten / Notenmaterial', 'expense', 'ideell'],
			['5610', 'GEMA / Lizenzen', 'expense', 'zweckbetrieb'],
			['5700', 'Chorkleidung', 'expense', 'ideell'],
			['5800', 'Wareneinkauf Bewirtung', 'expense', 'wirtschaftlich'],
		],
		'orchestra' => [
			['4310', 'Konzerteinnahmen / Eintrittsgelder', 'income', 'zweckbetrieb'],
			['4320', 'Auftrittshonorare', 'income', 'zweckbetrieb'],
			['4400', 'Bewirtungserlöse', 'income', 'wirtschaftlich'],
			['4500', 'Ausbildungsbeiträge / Unterricht', 'income', 'zweckbetrieb'],
			['5110', 'Verbandsbeiträge', 'expense', 'ideell'],
			['5210', 'Konzertreisen / Fahrtkosten', 'expense', 'ideell'],
			['5500', 'Dirigent / Honorare', 'expense', 'ideell'],
			['5510', 'Ausbilder / Jugendausbildung', 'expense', 'zweckbetrieb'],
			['5600', 'Noten / Notenmaterial', 'expense', 'ideell'],
			['5610', 'GEMA / Lizenzen', 'expense', 'zweckbetrieb'],
			['5620', 'Instrumente: Anschaffung', 'expense', 'ideell'],
			['5630', 'Instrumente: Reparatur und Pflege', 'expense', 'ideell'],
			['5700', 'Uniformen / Trachten', 'expense', 'ideell'],
			['5800', 'Wareneinkauf Bewirtung', 'expense', 'wirtschaftlich'],
		],
		'sports' => [
			['4010', 'Aufnahmegebühren', 'income', 'ideell'],
			['4020', 'Abteilungs- / Kursbeiträge', 'income', 'ideell'],
			['4310', 'Eintrittsgelder Sportveranstaltungen', 'income', 'zweckbetrieb'],
			['4330', 'Start- / Meldegelder (Einnahmen)', 'income', 'zweckbetrieb'],
			['4400', 'Bewirtungserlöse', 'income', 'wirtschaftlich'],
			['4410', 'Werbung / Sponsoring', 'income', 'wirtschaftlich'],
			['5020', 'Platz- / Hallenkosten', 'expense', 'zweckbetrieb'],
			['5030', 'Pflege der Sportanlage', 'expense', 'zweckbetrieb'],
			['5110', 'Verbandsabgaben', 'expense', 'ideell'],
			['5210', 'Fahrtkosten Wettkämpfe', 'expense', 'zweckbetrieb'],
			['5220', 'Start- / Meldegelder', 'expense', 'zweckbetrieb'],
			['5500', 'Übungsleiter / Trainer', 'expense', 'zweckbetrieb'],
			['5510', 'Aus- und Fortbildung / Lizenzen', 'expense', 'ideell'],
			['5520', 'Schiedsrichter', 'expense', 'zweckbetrieb'],
			['5600', 'Sportgeräte / Material', 'expense', 'zweckbetrieb'],
			['5610', 'Sportkleidung / Trikots', 'expense', 'zweckbetrieb'],
			['5800', 'Wareneinkauf Bewirtung', 'expense', 'wirtschaftlich'],
		],
	];

	/** Die Kontotypen, die AccountService::validateType() annimmt. */
	private const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

	/** @return array<string, array{string}> */
	public static function templates(): array {
		return ['standard' => ['standard'], 'choir' => ['choir'], 'orchestra' => ['orchestra'], 'sports' => ['sports']];
	}

	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []) => '[' . vsprintf($text, (array)$params) . ']');
		return $l10n;
	}

	public function testGenauDieVierVorlagenStandardZuerst(): void {
		$this->assertSame(['standard', 'choir', 'orchestra', 'sports'], ChartTemplates::KEYS);
		$this->assertSame('standard', ChartTemplates::STANDARD);
	}

	public function testDerStandardrahmenIstUnveraendert(): void {
		$this->assertSame(self::STANDARD, ChartTemplates::accounts('standard'));
		$this->assertSame([], ChartTemplates::additions('standard'));
	}

	/** @dataProvider templates */
	public function testJedeVorlageEnthaeltJedesStandardkontoUnveraendert(string $key): void {
		$accounts = ChartTemplates::accounts($key);
		foreach (self::STANDARD as $standard) {
			$this->assertContains($standard, $accounts, $key . ': Standardkonto ' . $standard['number'] . ' fehlt oder ist verändert');
		}
		$this->assertSame(array_merge(self::STANDARD, ChartTemplates::additions($key)), $accounts);
	}

	/** @dataProvider templates */
	public function testDieZusatzkontenSindGenauDieVereinbarten(string $key): void {
		$actual = array_map(
			static fn (array $a): array => [$a['number'], $a['name'], $a['type'], $a['sphere'] ?? null],
			ChartTemplates::additions($key),
		);
		$this->assertSame(self::ADDITIONS[$key], $actual);
	}

	/** @dataProvider templates */
	public function testKontonummernSindJeVorlageEindeutig(string $key): void {
		$numbers = array_column(ChartTemplates::accounts($key), 'number');
		$this->assertSame(array_values(array_unique($numbers)), $numbers);
	}

	/** @dataProvider templates */
	public function testJederWertIstEinerDenDieAppAnnimmt(string $key): void {
		foreach (ChartTemplates::accounts($key) as $account) {
			$label = $key . ' ' . $account['number'];
			$this->assertMatchesRegularExpression('/^\d{4}$/', $account['number'], $label);
			$this->assertNotSame('', trim($account['name']), $label);
			$this->assertLessThanOrEqual(255, mb_strlen($account['name']), $label);
			$this->assertContains($account['type'], self::TYPES, $label);
			if (isset($account['sphere'])) {
				$this->assertContains($account['sphere'], Account::SPHERES, $label);
			}
		}
		foreach (ChartTemplates::additions($key) as $account) {
			$label = $key . ' ' . $account['number'];
			// Zusatzkonten sind Erfolgskonten mit Sphäre und der Kategorie des Standardrahmens.
			$this->assertSame($account['type'] === 'income' ? 'Einnahmen' : 'Ausgaben', $account['category'], $label);
			$this->assertArrayHasKey('sphere', $account, $label);
			$this->assertArrayNotHasKey('isBank', $account, $label);
		}
	}

	public function testUnbekannteVorlage(): void {
		$this->assertFalse(ChartTemplates::exists('verein'));
		$this->assertFalse(ChartTemplates::exists(''));
		$this->assertTrue(ChartTemplates::exists('sports'));

		$this->expectException(\InvalidArgumentException::class);
		ChartTemplates::accounts('verein');
	}

	public function testDieAuswahlNenntBeschriftungUndDieZusatzkonten(): void {
		$list = ChartTemplates::describe($this->l10n());

		$this->assertSame(ChartTemplates::KEYS, array_column($list, 'key'));
		$this->assertSame(['[Allgemein (schlank)]', '[Chor]', '[Orchester / Musikverein]', '[Sportverein]'], array_column($list, 'label'));
		$this->assertSame('[Die wichtigsten Konten für jeden Verein – frei erweiterbar.]', $list[0]['description']);
		$this->assertSame('[Zusätzlich Konten für Konzerte, Chorleitung, Noten, GEMA und Bewirtung.]', $list[1]['description']);
		$this->assertSame('[Zusätzlich Konten für Konzerte, Dirigent, Ausbildung, Instrumente, Noten und Bewirtung.]', $list[2]['description']);
		$this->assertSame('[Zusätzlich Konten für Abteilungen, Übungsleiter, Sportstätten, Wettkämpfe und Sponsoring.]', $list[3]['description']);

		$this->assertSame([], $list[0]['accounts']);
		$this->assertSame(
			['number' => '4010', 'name' => 'Aufnahmegebühren', 'type' => 'income', 'sphere' => 'ideell'],
			$list[3]['accounts'][0],
		);
		foreach ($list as $i => $entry) {
			$expected = array_map(
				static fn (array $a): array => ['number' => $a[0], 'name' => $a[1], 'type' => $a[2], 'sphere' => $a[3]],
				self::ADDITIONS[ChartTemplates::KEYS[$i]],
			);
			$this->assertSame($expected, $entry['accounts']);
		}
	}
}
