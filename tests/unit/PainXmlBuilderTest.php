<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\Sepa\PainXmlBuilder;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaCreditor;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die erzeugte Einreichungsdatei gegen das Schema, gegen das auch die
 * Bank prüft: `tests/schema/pain.008.001.02.xsd`, das Kunde-Bank-Schema der
 * Deutschen Kreditwirtschaft (DFÜ-Abkommen Anlage 3, Version 3.0).
 *
 * Bis hierher war ausgerechnet der XML-Erzeuger ungetestet – ein Formatfehler
 * wäre erst aufgefallen, wenn die Bank die fertige Datei zurückweist, also
 * frühestens am Einreichungstag. Das Schema prüft mehr, als sich von Hand
 * nachbilden ließe: Reihenfolge der Elemente, Feldlängen, erlaubte Zeichen,
 * Betragsformate.
 */
class PainXmlBuilderTest extends TestCase {

	private const SCHEMA = __DIR__ . '/../schema/pain.008.001.02.xsd';

	private function creditor(): SepaCreditor {
		return new SepaCreditor(
			'MSG-20260812-101500-A1B2C3D4',
			'2026-09-01',
			'DE98ZZZ09999999999',
			'TSV Waldbach e. V.',
			'DE12500105170648489890',
		);
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function row(array $overrides = []): array {
		return array_merge([
			'endToEndId' => 'E2E-20260812-101500-AABBCCDD',
			'amountCents' => 4250,
			'sequenceType' => 'RCUR',
			'mandateReference' => 'M20260812-A1B2C3',
			'signedDate' => '2026-01-15',
			'debtorIban' => 'DE02120300000000202051',
			'debtorBic' => null,
			'debtorName' => 'Katrin Brunner',
			'remittanceInfo' => 'Mitgliedsbeitrag (monatlich)',
		], $overrides);
	}

	/** Validiert gegen das amtliche Schema und gibt die Fehler lesbar aus. */
	private function assertSchemaValid(string $xml): void {
		$doc = new \DOMDocument();
		$this->assertTrue($doc->loadXML($xml), 'Die Ausgabe ist kein wohlgeformtes XML.');

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid = $doc->schemaValidate(self::SCHEMA);
		$fehler = array_map(static fn (\LibXMLError $e): string => trim($e->message), libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertTrue($valid, "Verstoß gegen pain.008.001.02:\n" . implode("\n", $fehler));
	}

	private function xpath(string $xml): \DOMXPath {
		$doc = new \DOMDocument();
		$doc->loadXML($xml);
		$xpath = new \DOMXPath($doc);
		$xpath->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02');
		return $xpath;
	}

	public function testEinfacherEinzugIstSchemakonform(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row()]);
		$this->assertSchemaValid($xml);
	}

	/**
	 * Der Grund für die Gruppierung: SeqTp ist laut Schema nur auf PmtInf-Ebene
	 * erlaubt. Eine Datei mit gemischten Sequenztypen muss deshalb mehrere
	 * PmtInf-Blöcke haben – täte sie es nicht, fiele es genau hier auf.
	 */
	public function testGemischteSequenztypenErgebenMehrereBloecke(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['sequenceType' => 'RCUR']),
			$this->row(['sequenceType' => 'FRST', 'endToEndId' => 'E2E-20260812-101500-11223344']),
			$this->row(['sequenceType' => 'OOFF', 'endToEndId' => 'E2E-20260812-101500-55667788']),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$sequenzen = [];
		foreach ($xpath->query('//p:PmtInf/p:PmtTpInf/p:SeqTp') as $node) {
			$sequenzen[] = $node->textContent;
		}
		$this->assertSame(['FRST', 'RCUR', 'OOFF'], $sequenzen);
	}

	/** Kopfsumme und Blocksumme müssen zur Summe der Zeilen passen. */
	public function testSummenUndAnzahlenStimmen(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['amountCents' => 4250]),
			$this->row(['amountCents' => 1075, 'endToEndId' => 'E2E-20260812-101500-99AABBCC']),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('2', $xpath->query('//p:GrpHdr/p:NbOfTxs')->item(0)->textContent);
		$this->assertSame('53.25', $xpath->query('//p:GrpHdr/p:CtrlSum')->item(0)->textContent);
		$this->assertSame('53.25', $xpath->query('//p:PmtInf/p:CtrlSum')->item(0)->textContent);
	}

	/**
	 * Umlaute im Vereins- und im Zahlernamen sind der Regelfall, nicht die
	 * Ausnahme – und der EPC-Zeichensatz kennt sie nicht.
	 */
	public function testUmlauteUndSonderzeichenBleibenSchemakonform(): void {
		$creditor = new SepaCreditor(
			'MSG-20260812-101500-A1B2C3D4',
			'2026-09-01',
			'DE98ZZZ09999999999',
			'Grün-Weiß Förderverein & Co. e. V.',
			'DE12500105170648489890',
		);
		$xml = (new PainXmlBuilder())->build($creditor, [
			$this->row([
				'debtorName' => 'Jürgen Groß-Öllers',
				'remittanceInfo' => 'Beitrag „1/2026" – Übungsleiterpauschale € 42,50',
			]),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('Gruen-Weiss Foerderverein + Co. e. V.', $xpath->query('//p:GrpHdr/p:InitgPty/p:Nm')->item(0)->textContent);
		$this->assertSame('Juergen Gross-Oellers', $xpath->query('//p:DrctDbtTxInf/p:Dbtr/p:Nm')->item(0)->textContent);
		$this->assertSame(
			'Beitrag 1/2026 - Uebungsleiterpauschale EUR 42,50',
			$xpath->query('//p:DrctDbtTxInf/p:RmtInf/p:Ustrd')->item(0)->textContent,
		);
	}

	/** Ohne BIC muss „NOTPROVIDED" stehen, sonst ist der Block unvollständig. */
	public function testOhneBicStehtNotprovided(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row(['debtorBic' => null])]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('NOTPROVIDED', $xpath->query('//p:DrctDbtTxInf/p:DbtrAgt/p:FinInstnId/p:Othr/p:Id')->item(0)->textContent);
		$this->assertSame('NOTPROVIDED', $xpath->query('//p:PmtInf/p:CdtrAgt/p:FinInstnId/p:Othr/p:Id')->item(0)->textContent);
	}

	public function testMitBicStehtDieBic(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row(['debtorBic' => 'BYLADEM1001'])]);
		$this->assertSchemaValid($xml);
		$this->assertSame('BYLADEM1001', $this->xpath($xml)->query('//p:DrctDbtTxInf/p:DbtrAgt/p:FinInstnId/p:BIC')->item(0)->textContent);
	}

	/**
	 * Eine gespeicherte BIC, die dem Schema nicht entspricht, darf die Datei
	 * nicht für alle Zahler ungültig machen: sie fällt weg wie eine fehlende.
	 */
	public function testUngueltigeBicBrichtDieDateiNicht(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['debtorBic' => 'NOT-A-BIC']),
			$this->row(['endToEndId' => 'E2E-20260812-101500-11223344', 'debtorBic' => 'coba de ff']),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('NOTPROVIDED', $xpath->query('//p:DrctDbtTxInf[1]/p:DbtrAgt/p:FinInstnId/p:Othr/p:Id')->item(0)->textContent);
		$this->assertSame('COBADEFF', $xpath->query('//p:DrctDbtTxInf[2]/p:DbtrAgt/p:FinInstnId/p:BIC')->item(0)->textContent);
	}

	/**
	 * Ein „&" im Namen ist der klassische Weg, sich eine kaputte XML-Datei zu
	 * bauen. SepaText macht daraus ein „+"; entscheidend ist, dass die Datei
	 * in jedem Fall wohlgeformt bleibt und keine fremden Elemente enthält.
	 */
	public function testMarkupImNamenWirdNichtInterpretiert(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['debtorName' => 'Müller <script>alert(1)</script> & Sohn']),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame(0, $xpath->query('//script')->length);
		$this->assertStringNotContainsString('<script', $xml);
		// Spitze Klammern sind im EPC-Zeichensatz nicht erlaubt und werden zu
		// Leerzeichen – der Rest bleibt als harmloser Text stehen.
		$this->assertSame('Mueller script alert(1) /script + Sohn', $xpath->query('//p:DrctDbtTxInf/p:Dbtr/p:Nm')->item(0)->textContent);
	}

	/**
	 * Der Verwendungszweck darf 140 Zeichen haben, der Name 70. Längere Werte
	 * kommen aus echten Eingaben und müssen gekürzt werden, statt die Datei
	 * unbrauchbar zu machen.
	 */
	public function testUeberlangeFelderWerdenGekuerzt(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row([
				'debtorName' => str_repeat('Mustermann ', 20),
				'remittanceInfo' => str_repeat('Beitrag 2026 ', 30),
			]),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertLessThanOrEqual(70, mb_strlen($xpath->query('//p:DrctDbtTxInf/p:Dbtr/p:Nm')->item(0)->textContent));
		$this->assertLessThanOrEqual(140, mb_strlen($xpath->query('//p:DrctDbtTxInf/p:RmtInf/p:Ustrd')->item(0)->textContent));
	}

	/**
	 * Die Mandatsreferenz darf höchstens 35 Zeichen lang sein – und die
	 * PmtInfId, die sich aus der MsgId plus Sequenztyp zusammensetzt, ebenso.
	 * Das ist die Stelle, an der eine längere MsgId unbemerkt überliefe.
	 */
	public function testPmtInfIdBleibtInnerhalbDerLaengengrenze(): void {
		$creditor = new SepaCreditor(
			str_repeat('X', 35),
			'2026-09-01',
			'DE98ZZZ09999999999',
			'TSV Waldbach e. V.',
			'DE12500105170648489890',
		);
		$xml = (new PainXmlBuilder())->build($creditor, [$this->row()]);
		$this->assertSchemaValid($xml);
		$this->assertLessThanOrEqual(35, mb_strlen($this->xpath($xml)->query('//p:PmtInf/p:PmtInfId')->item(0)->textContent));
	}

	/**
	 * Gebührenregelung und Gläubigerkennung stehen an fest vorgeschriebener
	 * Stelle; das Schema erzwingt die Reihenfolge, dieser Test hält fest,
	 * dass die Felder überhaupt vorkommen.
	 */
	public function testGebuehrenregelungUndGlaeubigerIdStehenDrin(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row()]);
		$xpath = $this->xpath($xml);
		$this->assertSame('SLEV', $xpath->query('//p:PmtInf/p:ChrgBr')->item(0)->textContent);
		$this->assertSame('DE98ZZZ09999999999', $xpath->query('//p:PmtInf/p:CdtrSchmeId/p:Id/p:PrvtId/p:Othr/p:Id')->item(0)->textContent);
		$this->assertSame('CORE', $xpath->query('//p:PmtInf/p:PmtTpInf/p:LclInstrm/p:Cd')->item(0)->textContent);
		$this->assertSame('2026-09-01', $xpath->query('//p:PmtInf/p:ReqdColltnDt')->item(0)->textContent);
	}

	/**
	 * Ein bei der Freigabe eingefrorener Zeitpunkt (Issue #71, Spec §3.5
	 * „byte-identisch nachrenderbar") landet unverändert in GrpHdr/CreDtTm –
	 * ohne Angabe bliebe das alte Verhalten (aktueller Zeitpunkt) erhalten,
	 * siehe {@see testOhneEingefrorenenZeitpunktWirdDerAktuelleGenommen()}.
	 */
	public function testEingefrorenerZeitpunktLandetUnveraendertImXml(): void {
		$creditor = new SepaCreditor(
			'MSG-20260812-101500-A1B2C3D4',
			'2026-09-01',
			'DE98ZZZ09999999999',
			'TSV Waldbach e. V.',
			'DE12500105170648489890',
			null,
			'2026-08-12T10:15:00',
		);
		$xml = (new PainXmlBuilder())->build($creditor, [$this->row()]);
		$this->assertSchemaValid($xml);
		$this->assertSame('2026-08-12T10:15:00', $this->xpath($xml)->query('//p:GrpHdr/p:CreDtTm')->item(0)->textContent);
	}

	public function testOhneEingefrorenenZeitpunktWirdDerAktuelleGenommen(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row()]);
		$creDtTm = $this->xpath($xml)->query('//p:GrpHdr/p:CreDtTm')->item(0)->textContent;
		// CreDtTm ist Vereinszeit (#263) – „heute“ also in der Vereinszone, nicht UTC.
		$this->assertStringStartsWith((new \DateTimeImmutable('now', ClubClock::zone()))->format('Y-m-d'), $creDtTm);
	}

	/**
	 * Kontowechsel-Amendment (Issue #71, Compliance-Anhang Spec §8:
	 * „AmdmntInd=true + OrgnlDbtrAcct=SMNDA, OrgnlDbtrAgt leer") – schema-
	 * konform und mit fest verdrahtetem SMNDA statt der tatsächlichen alten IBAN.
	 */
	public function testAmendmentErzeugtSmndaUndBleibtSchemakonform(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['amendmentIndicator' => true, 'originalDebtorAccount' => 'SMNDA']),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('true', $xpath->query('//p:DrctDbtTxInf/p:DrctDbtTx/p:MndtRltdInf/p:AmdmntInd')->item(0)->textContent);
		$this->assertSame('SMNDA', $xpath->query('//p:DrctDbtTxInf/p:DrctDbtTx/p:MndtRltdInf/p:AmdmntInfDtls/p:OrgnlDbtrAcct/p:Id/p:Othr/p:Id')->item(0)->textContent);
		// "OrgnlDbtrAgt leer" (Spec §8): das Element darf gar nicht auftauchen.
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf/p:DrctDbtTx/p:MndtRltdInf/p:AmdmntInfDtls/p:OrgnlDbtrAgt')->length);
	}

	// --- Konten außerhalb des EWR (Issue #407) ---------------------------------------

	/**
	 * Die Zeilen, aus denen `tests/fixtures/pain008-ewr.xml` mit dem Erzeuger
	 * VOR Issue #407 entstanden ist: drei EWR-Konten (Deutschland ohne BIC,
	 * Österreich mit BIC und Kontowechsel, Norwegen als EWR-Land außerhalb der EU).
	 *
	 * @return list<array<string, mixed>>
	 */
	private function eeaFixtureRows(): array {
		return [
			$this->row(['debtorName' => 'Katrin Brunner']),
			$this->row([
				'endToEndId' => 'E2E-20260812-101500-11223344', 'amountCents' => 1075, 'mandateReference' => 'M20260812-D4E5F6',
				'signedDate' => '2025-03-01', 'debtorIban' => 'AT611904300234573201', 'debtorBic' => 'BKAUATWW', 'debtorName' => 'Jürgen Groß',
				'remittanceInfo' => 'Beitrag 2026', 'amendmentIndicator' => true, 'originalDebtorAccount' => 'SMNDA',
			]),
			$this->row([
				'endToEndId' => 'E2E-20260812-101500-55667788', 'amountCents' => 900, 'mandateReference' => 'M20260812-G7H8I9',
				'signedDate' => '2024-06-30', 'debtorIban' => 'NO9386011117947', 'debtorName' => 'Ola Nordmann', 'remittanceInfo' => 'Beitrag 2026',
			]),
		];
	}

	private function fixtureCreditor(): SepaCreditor {
		return new SepaCreditor('MSG-20260812-101500-A1B2C3D4', '2026-09-01', 'DE98ZZZ09999999999', 'Grün-Weiß Waldbach e. V.', 'DE12500105170648489890', null, '2026-08-12T10:15:00');
	}

	/** Die Vorlage, unabhängig davon, ob git sie mit CRLF ausgecheckt hat. */
	private function eeaFixture(): string {
		return str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../fixtures/pain008-ewr.xml'));
	}

	/** Für Konten im EWR ändert Issue #407 kein einziges Byte der Datei. */
	public function testEwrDateiIstByteGleichZurVorlage(): void {
		$xml = (new PainXmlBuilder())->build($this->fixtureCreditor(), $this->eeaFixtureRows());
		$this->assertSame($this->eeaFixture(), $xml);
	}

	/** Auch eine mitgegebene Anschrift bleibt bei EWR-Konten draußen. */
	public function testEwrDateiBleibtMitAnschriftByteGleich(): void {
		$rows = array_map(fn (array $row): array => $row + ['debtorAddress' => $this->address()], $this->eeaFixtureRows());
		$xml = (new PainXmlBuilder())->build($this->fixtureCreditor(), $rows);
		$this->assertSame($this->eeaFixture(), $xml);
	}

	/**
	 * @param array<string, ?string> $overrides
	 * @return array{street: ?string, postalCode: ?string, city: ?string, country: ?string}
	 */
	private function address(array $overrides = []): array {
		/** @var array{street: ?string, postalCode: ?string, city: ?string, country: ?string} */
		return array_merge(['street' => 'Bahnhofstrasse 12', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => 'CH'], $overrides);
	}

	public function testAusserhalbDesEwrStehenAnschriftUndBicInDerDatei(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row([
			'debtorIban' => 'CH9300762011623852957',
			'debtorBic' => 'UBSWCHZH80A',
			'debtorAddress' => $this->address(),
		])]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame('UBSWCHZH80A', $xpath->query('//p:DrctDbtTxInf/p:DbtrAgt/p:FinInstnId/p:BIC')->item(0)->textContent);
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf/p:DbtrAgt/p:FinInstnId/p:Othr')->length);
		// Schema-Reihenfolge: Nm vor PstlAdr, darin Ctry vor den AdrLines.
		$dbtr = array_map(static fn (\DOMNode $n): string => $n->localName, iterator_to_array($xpath->query('//p:DrctDbtTxInf/p:Dbtr/*')));
		$this->assertSame(['Nm', 'PstlAdr'], $dbtr);
		$address = array_map(static fn (\DOMNode $n): string => $n->localName . '=' . $n->textContent, iterator_to_array($xpath->query('//p:DrctDbtTxInf/p:Dbtr/p:PstlAdr/*')));
		$this->assertSame(['Ctry=CH', 'AdrLine=Bahnhofstrasse 12', 'AdrLine=8001 Zuerich'], $address);
	}

	/** Die Datei erfindet keine BIC: ohne BIC bleibt NOTPROVIDED, den Störfall meldet der Lauf. */
	public function testAusserhalbDesEwrOhneBicBleibtNotprovided(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row([
			'debtorIban' => 'GB29NWBK60161331926819',
			'debtorAddress' => $this->address(['country' => 'GB', 'street' => '1 High Street', 'postalCode' => 'SW1A 1AA', 'city' => 'London']),
		])]);
		$this->assertSchemaValid($xml);
		$xpath = $this->xpath($xml);
		$this->assertSame('NOTPROVIDED', $xpath->query('//p:DrctDbtTxInf/p:DbtrAgt/p:FinInstnId/p:Othr/p:Id')->item(0)->textContent);
		$this->assertSame('GB', $xpath->query('//p:Dbtr/p:PstlAdr/p:Ctry')->item(0)->textContent);
	}

	/** Max70Text und SEPA-Zeichensatz gelten auch für die Anschrift. */
	public function testUeberlangeAnschriftWirdBereinigtUndGekuerzt(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row([
			'debtorIban' => 'CH9300762011623852957',
			'debtorBic' => 'UBSWCHZH80A',
			'debtorAddress' => $this->address([
				'street' => 'Ölmühle <b>&</b> ' . str_repeat('Lange Strasse ', 10) . '7',
				'city' => str_repeat('Zürich-Höngg ', 10),
			]),
		])]);
		$this->assertSchemaValid($xml);

		$lines = array_map(static fn (\DOMNode $n): string => $n->textContent, iterator_to_array($this->xpath($xml)->query('//p:Dbtr/p:PstlAdr/p:AdrLine')));
		$this->assertCount(2, $lines);
		$this->assertStringStartsWith('Oelmuehle b + /b Lange Strasse', $lines[0]);
		$this->assertSame(70, mb_strlen($lines[0]));
		$this->assertStringStartsWith('8001 Zuerich-Hoengg', $lines[1]);
		$this->assertLessThanOrEqual(70, mb_strlen($lines[1]));
	}

	/**
	 * Eine unvollständige Anschrift wird geschrieben, soweit sie da ist – ein
	 * Land wird nie geraten (auch nicht aus der IBAN), ein unbrauchbarer
	 * Ländereintrag bleibt weg. Ganz ohne Angaben entfällt PstlAdr.
	 */
	public function testUnvollstaendigeAnschriftOhneGeratenesLand(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['debtorIban' => 'CH9300762011623852957', 'debtorAddress' => $this->address(['country' => null])]),
			$this->row(['endToEndId' => 'E2E-2', 'debtorIban' => 'CH9300762011623852957', 'debtorAddress' => $this->address(['country' => 'Schweiz', 'street' => null])]),
			$this->row(['endToEndId' => 'E2E-3', 'debtorIban' => 'CH9300762011623852957', 'debtorAddress' => ['street' => ' ', 'postalCode' => null, 'city' => '', 'country' => null]]),
			$this->row(['endToEndId' => 'E2E-4', 'debtorIban' => 'CH9300762011623852957', 'debtorAddress' => null]),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$addressOf = static fn (int $tx): array => array_map(
			static fn (\DOMNode $n): string => $n->localName . '=' . $n->textContent,
			iterator_to_array($xpath->query("//p:DrctDbtTxInf[$tx]/p:Dbtr/p:PstlAdr/*")),
		);
		$this->assertSame(['AdrLine=Bahnhofstrasse 12', 'AdrLine=8001 Zuerich'], $addressOf(1));
		$this->assertSame(['AdrLine=8001 Zuerich'], $addressOf(2));
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf[3]/p:Dbtr/p:PstlAdr')->length);
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf[4]/p:Dbtr/p:PstlAdr')->length);
	}

	/** Nur das Land, keine Zeile: PstlAdr mit Ctry allein ist schemakonform (AdrLine 0..2). */
	public function testNurLandOhneZeilen(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['debtorIban' => 'CH9300762011623852957', 'debtorAddress' => ['street' => null, 'postalCode' => null, 'city' => ' ', 'country' => 'ch']]),
		]);
		$this->assertSchemaValid($xml);

		$nodes = $this->xpath($xml)->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/*');
		$this->assertSame(1, $nodes->length);
		$this->assertSame('Ctry', $nodes->item(0)->localName);
		$this->assertSame('CH', $nodes->item(0)->textContent);
	}

	/** Nur Zeilen, kein Land: PstlAdr ohne Ctry ist schemakonform (Ctry minOccurs 0). */
	public function testNurZeilenOhneLand(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [
			$this->row(['debtorIban' => 'GB29NWBK60161331926819', 'debtorAddress' => ['street' => '1 High Street', 'postalCode' => null, 'city' => 'London', 'country' => null]]),
		]);
		$this->assertSchemaValid($xml);

		$xpath = $this->xpath($xml);
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/p:Ctry')->length);
		$lines = $xpath->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/p:AdrLine');
		$this->assertSame(2, $lines->length);
		$this->assertSame('1 High Street', $lines->item(0)->textContent);
		$this->assertSame('London', $lines->item(1)->textContent);
	}

	/** Ohne Amendment-Kennzeichen darf AmdmntInd/AmdmntInfDtls gar nicht erst auftauchen (minOccurs="0" im Schema). */
	public function testOhneAmendmentFehltAmdmntIndVollstaendig(): void {
		$xml = (new PainXmlBuilder())->build($this->creditor(), [$this->row()]);
		$this->assertSchemaValid($xml);
		$xpath = $this->xpath($xml);
		$this->assertSame(0, $xpath->query('//p:AmdmntInd')->length);
		$this->assertSame(0, $xpath->query('//p:AmdmntInfDtls')->length);
	}
}
