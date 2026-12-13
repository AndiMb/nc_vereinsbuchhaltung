<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCP\IL10N;

/**
 * Kontenrahmen-Vorlagen je Vereinsart (Issue #4).
 *
 * Grundlage ist immer der schlanke Standardrahmen; eine Vorlage fügt nur Konten
 * hinzu und nimmt keinem Standardkonto Nummer, Namen oder Einstellungen –
 * Beispieldaten, Handbuch und Tests verlassen sich auf die Standardnummern.
 * Eine Vorlage lässt sich nur bei der allerersten Einrichtung wählen
 * ({@see AccountService::seedDefaults()} legt nichts an, sobald Konten da sind).
 *
 * Kontonamen und Kategorien sind Daten des Vereins wie jeder selbst angelegte
 * Name: Sie werden deutsch gespeichert und nicht übersetzt. Übersetzt werden nur
 * Beschriftung und Beschreibung der Vorlage in der Auswahl.
 *
 * Die Sphären sind sinnvolle Vorgaben, keine Steuerberatung – der Verein prüft
 * sie mit seiner Steuerberatung und ändert sie im Konto-Dialog.
 */
final class ChartTemplates {

	public const STANDARD = 'standard';

	/** Die wählbaren Vorlagen, in der Reihenfolge der Auswahl. */
	public const KEYS = [self::STANDARD, 'choir', 'orchestra', 'sports'];

	/**
	 * Schlanker Standard-Kontenrahmen für Vereine (doppelte Buchführung).
	 * Bewusst kompakt – frei erweiterbar.
	 *
	 * @var list<array{number:string, name:string, type:string, category:string, isBank?:bool, sphere?:string}>
	 */
	private const STANDARD_ACCOUNTS = [
		// Bestandskonten
		['number' => '1200', 'name' => 'Bankkonto', 'type' => 'asset', 'category' => 'Geldkonten', 'isBank' => true],
		['number' => '1000', 'name' => 'Kasse', 'type' => 'asset', 'category' => 'Geldkonten', 'isBank' => true],
		['number' => '0800', 'name' => 'Vereinsvermögen', 'type' => 'equity', 'category' => 'Eigenkapital'],
		// Erträge – Vorbelegung „ideell", da der schlanke Standardrahmen keine
		// wirtschaftliche Tätigkeit vorsieht; bei Bedarf im Konto-Dialog anpassen.
		['number' => '4000', 'name' => 'Mitgliedsbeiträge', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4100', 'name' => 'Spenden', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4200', 'name' => 'Zuschüsse / Fördermittel', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'ideell'],
		['number' => '4300', 'name' => 'Veranstaltungseinnahmen', 'type' => 'income', 'category' => 'Einnahmen', 'sphere' => 'zweckbetrieb'],
		['number' => '4900', 'name' => 'Sonstige Einnahmen', 'type' => 'income', 'category' => 'Einnahmen'],
		// Aufwendungen
		['number' => '5000', 'name' => 'Raum- / Mietkosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5100', 'name' => 'Versicherungen / Beiträge', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5200', 'name' => 'Veranstaltungskosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'zweckbetrieb'],
		['number' => '5300', 'name' => 'Büro- / Verwaltungskosten', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5400', 'name' => 'Bankgebühren', 'type' => 'expense', 'category' => 'Ausgaben', 'sphere' => 'ideell'],
		['number' => '5900', 'name' => 'Sonstige Ausgaben', 'type' => 'expense', 'category' => 'Ausgaben'],
	];

	/**
	 * Was jede Vorlage zum Standardrahmen hinzufügt: [Nummer, Name, Typ, Sphäre].
	 * Die Kategorie folgt dem Typ wie im Standardrahmen ({@see self::additions()}).
	 * Die Nummern liegen in den Hundertern der verwandten Standardkonten
	 * (4300 Veranstaltungseinnahmen → 4310 Konzerteinnahmen, 5100 Versicherungen /
	 * Beiträge → 5110 Verbandsbeiträge …), freie Hunderter (4400, 5500 …) für
	 * das, was es im Standardrahmen nicht gibt.
	 *
	 * @var array<string, list<array{string, string, string, string}>>
	 */
	private const ADDITIONS = [
		self::STANDARD => [],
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

	public static function exists(string $key): bool {
		return in_array($key, self::KEYS, true);
	}

	/**
	 * Alle Konten einer Vorlage: der Standardrahmen, dann die Zusatzkonten.
	 *
	 * @return list<array{number:string, name:string, type:string, category:string, isBank?:bool, sphere?:string}>
	 * @throws \InvalidArgumentException bei einer unbekannten Vorlage
	 */
	public static function accounts(string $key): array {
		return array_merge(self::STANDARD_ACCOUNTS, self::additions($key));
	}

	/**
	 * Nur die Konten, die die Vorlage zum Standardrahmen hinzufügt.
	 *
	 * @return list<array{number:string, name:string, type:string, category:string, sphere:string}>
	 * @throws \InvalidArgumentException bei einer unbekannten Vorlage
	 */
	public static function additions(string $key): array {
		if (!self::exists($key)) {
			throw new \InvalidArgumentException('Unknown chart template: ' . $key);
		}
		return array_map(static fn (array $a): array => [
			'number' => $a[0],
			'name' => $a[1],
			'type' => $a[2],
			'category' => $a[2] === 'income' ? 'Einnahmen' : 'Ausgaben',
			'sphere' => $a[3],
		], self::ADDITIONS[$key]);
	}

	/**
	 * Die Vorlagen für die Auswahl im Start-Assistenten.
	 *
	 * @return list<array{key:string, label:string, description:string, accounts:list<array{number:string, name:string, type:string, sphere:string}>}>
	 */
	public static function describe(IL10N $l10n): array {
		$texts = [
			self::STANDARD => [$l10n->t('Allgemein (schlank)'), $l10n->t('Die wichtigsten Konten für jeden Verein – frei erweiterbar.')],
			'choir' => [$l10n->t('Chor'), $l10n->t('Zusätzlich Konten für Konzerte, Chorleitung, Noten, GEMA und Bewirtung.')],
			'orchestra' => [$l10n->t('Orchester / Musikverein'), $l10n->t('Zusätzlich Konten für Konzerte, Dirigent, Ausbildung, Instrumente, Noten und Bewirtung.')],
			'sports' => [$l10n->t('Sportverein'), $l10n->t('Zusätzlich Konten für Abteilungen, Übungsleiter, Sportstätten, Wettkämpfe und Sponsoring.')],
		];
		$list = [];
		foreach (self::KEYS as $key) {
			$list[] = [
				'key' => $key,
				'label' => $texts[$key][0],
				'description' => $texts[$key][1],
				'accounts' => array_map(static fn (array $a): array => [
					'number' => $a['number'],
					'name' => $a['name'],
					'type' => $a['type'],
					'sphere' => $a['sphere'],
				], self::additions($key)),
			];
		}
		return $list;
	}
}
