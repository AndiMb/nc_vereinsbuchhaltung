<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberField;
use OCA\Vereinsbuchhaltung\Db\MemberFieldMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\MemberFieldService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/** Zusatzfelder der Mitglieder (#320): Festlegen, Prüfen, Einlesen, Löschen. */
class MemberFieldServiceTest extends TestCase {
	/** @var array<int, MemberField> */
	private array $fields = [];
	/** @var list<Member> */
	private array $members = [];
	/** @var list<Member> */
	private array $updatedMembers = [];

	private function service(): MemberFieldService {
		$mapper = $this->createMock(MemberFieldMapper::class);
		$mapper->method('findAll')->willReturnCallback(function (): array {
			$fields = array_values($this->fields);
			usort($fields, static fn (MemberField $a, MemberField $b): int => [$a->getSortOrder(), $a->getId()] <=> [$b->getSortOrder(), $b->getId()]);
			return $fields;
		});
		$mapper->method('find')->willReturnCallback(fn (int $id): MemberField => clone $this->fields[$id]);
		$mapper->method('insert')->willReturnCallback(function (MemberField $field): MemberField {
			$field->setId(count($this->fields) + 1);
			return $this->fields[$field->getId()] = $field;
		});
		$mapper->method('update')->willReturnCallback(fn (MemberField $field): MemberField => $this->fields[$field->getId()] = $field);
		$mapper->method('delete')->willReturnCallback(function (MemberField $field): MemberField {
			unset($this->fields[$field->getId()]);
			return $field;
		});
		$members = $this->createMock(MemberMapper::class);
		$members->method('findAll')->willReturnCallback(fn (): array => $this->members);
		$members->method('update')->willReturnCallback(function (Member $member): Member {
			$this->updatedMembers[] = $member;
			return $member;
		});
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $count, array $parameters = []): string => vsprintf(str_replace('%n', (string)$count, $count === 1 ? $one : $many), $parameters));
		return new MemberFieldService($mapper, $members, $transaction, $this->createMock(AuditService::class), $l10n);
	}

	/** @param list<string> $labels */
	private static function options(array $labels): array {
		return array_map(static fn (string $label): array => ['label' => $label], $labels);
	}

	private function memberWith(array $values): Member {
		$member = new Member();
		$member->setId(count($this->members) + 1);
		$member->setCustomFieldValues($values);
		return $this->members[] = $member;
	}

	public function testWerteWerdenJeTypGeprueftUndGespeichert(): void {
		$service = $this->service();
		$text = $service->create('Spitzname', 'text')->getId();
		$number = $service->create('Handicap', 'number')->getId();
		$date = $service->create('Prüfung', 'date')->getId();
		$bool = $service->create('Fotofreigabe', 'boolean')->getId();
		$select = $service->create('Status', 'select', self::options(['aktiv', 'passiv']))->getId();
		$multi = $service->create('Gruppe', 'multiselect', self::options(['Jugend', 'Senioren', 'Tanz']))->getId();

		$member = new Member();
		$service->applyValues($member, [$text => ' Kalle ', $number => '12,5', $date => '2026-02-28', $bool => false, $select => 2, $multi => [3, 1, 3], 999 => 'gelöschtes Feld']);

		$this->assertSame([$text => 'Kalle', $number => '12.5', $date => '2026-02-28', $bool => false, $select => 2, $multi => [1, 3]], $member->customFieldValues());
		$this->assertSame([
			['name' => 'Spitzname', 'section' => null, 'text' => 'Kalle'],
			['name' => 'Handicap', 'section' => null, 'text' => '12,5'],
			['name' => 'Prüfung', 'section' => null, 'text' => '28.02.2026'],
			['name' => 'Fotofreigabe', 'section' => null, 'text' => 'Nein'],
			['name' => 'Status', 'section' => null, 'text' => 'passiv'],
			['name' => 'Gruppe', 'section' => null, 'text' => 'Jugend, Tanz'],
		], $service->describeValues($member));

		// Nicht genannte Felder bleiben, leere entfallen.
		$service->applyValues($member, [$text => '', $number => null, $date => '', $bool => '', $multi => []]);
		$this->assertSame([$select => 2], $member->customFieldValues());
	}

	public function testMehrzeiligerTextBehaeltSeineZeilen(): void {
		$service = $this->service();
		$id = $service->create('Werdegang', 'textarea')->getId();
		$member = new Member();
		$service->applyValues($member, [$id => "  2019 Jugend\n2024 Vorstand\n"]);
		$this->assertSame([$id => "2019 Jugend\n2024 Vorstand"], $member->customFieldValues());
	}

	/** Ohne Werte muss ein Objekt ankommen, sonst schriebe die Oberfläche in eine Liste. */
	public function testJsonDerWerteIstImmerEinObjekt(): void {
		$member = new Member();
		$this->assertSame('{}', json_encode($member->jsonSerialize()['customFields']));
		$member->setCustomFieldValues([0 => 'a']);
		$this->assertSame('{"0":"a"}', $member->getCustomValues());
	}

	/** @return array<string, array{0: string, 1: mixed}> */
	public static function ungueltigeWerte(): array {
		return [
			'Text statt Zahl' => ['number', 'zwölf'],
			'unmögliches Datum' => ['date', '2026-02-30'],
			'Text statt Ja/Nein' => ['boolean', 'ja'],
			'unbekannte Auswahl' => ['select', 9],
			'Liste bei Einzelauswahl' => ['select', [1]],
			'Einzelwert bei Mehrfachauswahl' => ['multiselect', 1],
			'unbekannte Mehrfachauswahl' => ['multiselect', [1, 9]],
			'Liste statt Text' => ['text', ['a']],
			'zu langer Text' => ['text', str_repeat('ä', 501)],
			'zu langer mehrzeiliger Text' => ['textarea', str_repeat('ä', 5001)],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('ungueltigeWerte')]
	public function testUngueltigeWerteWerdenAbgelehnt(string $type, mixed $value): void {
		$service = $this->service();
		$id = $service->create('Feld', $type, self::options(['a', 'b']))->getId();
		$this->expectException(\InvalidArgumentException::class);
		$service->applyValues(new Member(), [$id => $value]);
	}

	public function testUmbenannteAuswahlBehaeltIhreId(): void {
		$service = $this->service();
		$id = $service->create('Status', 'select', self::options(['aktiv', 'passiv']))->getId();
		$this->memberWith([$id => 1]);

		$field = $service->update($id, 'Status', 'select', [['id' => 2, 'label' => 'ruhend'], ['id' => 1, 'label' => 'Aktiv'], ['label' => 'Ehrenmitglied']]);

		$this->assertSame([2 => 'ruhend', 1 => 'Aktiv', 3 => 'Ehrenmitglied'], $field->optionLabels());
	}

	public function testVerwendeteAuswahlLaesstSichNichtEntfernen(): void {
		$service = $this->service();
		$id = $service->create('Gruppe', 'multiselect', self::options(['Jugend', 'Tanz']))->getId();
		$this->memberWith([$id => [2]]);
		// Unbenutzt darf weg.
		$service->update($id, 'Gruppe', 'multiselect', [['id' => 2, 'label' => 'Tanz']]);

		$this->expectExceptionMessage('„Tanz“ ist noch bei 1 Mitglied ausgewählt');
		$service->update($id, 'Gruppe', 'multiselect', self::options(['Jugend']));
	}

	public function testTypNurOhneWerteAenderbar(): void {
		$service = $this->service();
		$id = $service->create('Lizenz', 'text')->getId();
		$this->assertSame('number', $service->update($id, 'Lizenz', 'number')->getType());

		$this->memberWith([$id => '5']);
		$this->expectExceptionMessage('Der Typ lässt sich nicht mehr ändern');
		$service->update($id, 'Lizenz', 'text');
	}

	/** @return array<string, array{0: string}> */
	public static function vergebeneNamen(): array {
		return ['leer' => [' '], 'festes Feld' => ['E-Mail'], 'festes Feld mit Umlaut' => ['straße'], 'doppelt' => ['STATUS']];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('vergebeneNamen')]
	public function testVergebeneNamenWerdenAbgelehnt(string $name): void {
		$service = $this->service();
		$service->create('Status', 'text');
		$this->expectException(\InvalidArgumentException::class);
		$service->create($name, 'text');
	}

	public function testMehrfachauswahlOhneTrennzeichenInDerBeschriftung(): void {
		$service = $this->service();
		$service->create('Rolle', 'select', self::options(['Trainer, Jugend']));
		$this->expectException(\InvalidArgumentException::class);
		$service->create('Rollen', 'multiselect', self::options(['Trainer, Jugend']));
	}

	public function testLoeschenEntferntDieWerteBeiDenMitgliedern(): void {
		$service = $this->service();
		$gone = $service->create('Alt', 'text')->getId();
		$kept = $service->create('Neu', 'text')->getId();
		$both = $this->memberWith([$gone => 'a', $kept => 'b']);
		$this->memberWith([$kept => 'c']);

		$service->delete($gone);

		$this->assertSame([$both], $this->updatedMembers);
		$this->assertSame([$kept => 'b'], $both->customFieldValues());
		$this->assertSame(['Neu'], array_column($service->listWithUsage(), 'name'));
		$this->assertSame(2, $service->listWithUsage()[0]['usageCount']);
	}

	public function testBereichUebernimmtDieSchreibweiseDerUebrigenFelder(): void {
		$service = $this->service();
		$judo = $service->create('Judo', 'text', [], false, ' Graduierungen ');
		$karate = $service->create('Karate', 'text', [], false, 'graduierungen');
		$this->assertSame(['Graduierungen', 'Graduierungen'], [$judo->getSection(), $karate->getSection()]);
		$this->assertNull($service->create('Hobby', 'text')->getSection());

		$member = new Member();
		$service->applyValues($member, [$judo->getId() => '1. Dan']);
		$this->assertSame([['name' => 'Judo', 'section' => 'Graduierungen', 'text' => '1. Dan']], $service->describeValues($member));

		// Das eigene Feld zählt nicht mit: sonst ließe sich die Schreibweise nie ändern.
		$service->update($karate->getId(), 'Karate', 'text');
		$this->assertSame('GRADUIERUNGEN', $service->update($judo->getId(), 'Judo', 'text', [], false, 'GRADUIERUNGEN')->getSection());
	}

	public function testZuLangerBereichWirdAbgelehnt(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create('Judo', 'text', [], false, str_repeat('x', 65));
	}

	public function testReihenfolge(): void {
		$service = $this->service();
		foreach (['A', 'B', 'C'] as $name) {
			$service->create($name, 'text');
		}
		$service->reorder([3, 1]);
		$this->assertSame(['C', 'A', 'B'], array_column($service->listWithUsage(), 'name'));
	}

	public function testPflichtfeldBrauchtEineAngabe(): void {
		$service = $this->service();
		$photo = $service->create('Fotofreigabe', 'boolean', mandatory: true)->getId();
		$service->create('Hobby', 'text');
		$member = $this->memberWith([]);
		// „Nein“ ist eine Angabe.
		$service->applyValues($member, [$photo => false]);
		$service->assertMandatory($member);

		$donor = $this->memberWith([]);
		$donor->setDonorOnly(1);
		$redacted = $this->memberWith([]);
		$redacted->setRedactedAt('2026-01-01 00:00:00');
		$service->assertMandatory($donor);
		$service->assertMandatory($redacted);

		$this->memberWith([]);
		$this->assertSame([1, 2], array_column($service->listWithUsage(), 'missingCount'));

		$this->expectExceptionMessage('Es fehlen Pflichtangaben: Fotofreigabe');
		$service->assertMandatory(new Member());
	}

	public function testStatistikNurBeiFestenWerten(): void {
		$service = $this->service();
		$this->assertSame(0, $service->create('Hobby', 'text', showInStats: true)->getShowInStats());
		$field = $service->create('Status', 'select', self::options(['aktiv']), showInStats: true);
		$this->assertTrue($field->jsonSerialize()['showInStats']);
		$this->assertSame(0, $service->update($field->getId(), 'Status', 'date', showInStats: true)->getShowInStats());
	}

	/** @return array<string, array{0: string, 1: string, 2: mixed}> */
	public static function csvTexte(): array {
		return [
			'leer' => ['number', ' ', null],
			'Dezimalkomma' => ['number', '12,5', '12.5'],
			'Tausenderpunkt' => ['number', '1.234', '1234'],
			'Tausenderpunkt und Komma' => ['number', '1.234,5', '1234.5'],
			'Dezimalpunkt' => ['number', '12.5', '12.5'],
			'deutsches Datum' => ['date', '1.3.2020', '2020-03-01'],
			'ISO-Datum' => ['date', '2020-03-01', '2020-03-01'],
			'Ja' => ['boolean', 'Ja', true],
			'nein' => ['boolean', 'nein', false],
			'Auswahl' => ['select', 'TANZ', 2],
			'Mehrfach' => ['multiselect', 'Tanz, Jugend', [1, 2]],
			'Mehrfach mit Strich' => ['multiselect', 'Tanz|Jugend', [1, 2]],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('csvTexte')]
	public function testTextAusDerListe(string $type, string $text, mixed $expected): void {
		$service = $this->service();
		$field = $service->create('Feld', $type, self::options(['Jugend', 'Tanz']));
		$this->assertSame($expected, $service->parseText($field, $text));
	}

	public function testUnbekannteAuswahlInDerListe(): void {
		$service = $this->service();
		$field = $service->create('Status', 'select', self::options(['aktiv']));
		$this->expectExceptionMessage('Unbekannte Auswahl für „Status“: aktv');
		$service->parseText($field, 'aktv');
	}
}
