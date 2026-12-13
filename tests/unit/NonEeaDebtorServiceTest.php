<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\DebitItem;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\Task;
use OCA\Vereinsbuchhaltung\Service\NonEeaDebtorService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Issue #407: Lastschriften von Konten in SEPA-Ländern außerhalb des EWR
 * brauchen BIC und Anschrift des Zahlers. Der Dienst friert die Anschrift für
 * die Datei ein und liefert die Störfälle für Lauf-Vorschau und freigegebenen Lauf.
 */
class NonEeaDebtorServiceTest extends TestCase {

	private MandateMapper&MockObject $mandates;
	private MemberMapper&MockObject $members;
	/** @var array<int, Member> */
	private array $memberById = [];
	/** @var array<int, Mandate> */
	private array $mandateById = [];

	protected function setUp(): void {
		$this->mandates = $this->createMock(MandateMapper::class);
		$this->members = $this->createMock(MemberMapper::class);
		$this->members->method('findOrNull')->willReturnCallback(fn (int $id): ?Member => $this->memberById[$id] ?? null);
		$this->members->method('displayNameOr')->willReturnCallback(fn (?int $id, string $fallback): string => isset($this->memberById[(int)$id]) ? $this->memberById[(int)$id]->displayName() : $fallback);
		$this->mandates->method('findOrNull')->willReturnCallback(fn (int $id): ?Mandate => $this->mandateById[$id] ?? null);
		$this->mandates->method('findAll')->willReturnCallback(fn (): array => array_values($this->mandateById));
	}

	private function service(): NonEeaDebtorService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		return new NonEeaDebtorService($this->mandates, $this->members, $l10n);
	}

	/** @param array<string, ?string> $address */
	private function member(int $id, array $address = []): Member {
		$m = new Member();
		$m->setId($id);
		$m->setMemberType(Member::TYPE_PERSON);
		$m->setFirstName('Heidi');
		$m->setLastName('Muster');
		$address += ['street' => 'Bahnhofstrasse 12', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => 'CH'];
		$m->setStreet($address['street']);
		$m->setPostalCode($address['postalCode']);
		$m->setCity($address['city']);
		$m->setCountry($address['country']);
		$this->memberById[$id] = $m;
		return $m;
	}

	private function mandate(int $id, int $memberId, string $iban = 'CH9300762011623852957', ?string $bic = null): Mandate {
		$m = new Mandate();
		$m->setId($id);
		$m->setMemberId($memberId);
		$m->setIban($iban);
		$m->setBic($bic);
		$m->setAccountHolder('Heidi Muster');
		$m->setStatus(Mandate::STATUS_ACTIVE);
		$this->mandateById[$id] = $m;
		return $m;
	}

	private function claim(int $id, int $memberId): OpenItem {
		$c = new OpenItem();
		$c->setId($id);
		$c->setMemberId($memberId);
		$c->setAmountCents(1000);
		return $c;
	}

	/** Posten mit eingefrorener Anschrift (`$address` = Felder, die vom vollständigen Schnappschuss abweichen) oder ohne (`null`). */
	private function item(int $id, int $mandateId, string $iban = 'CH9300762011623852957', ?string $bic = null, ?array $address = []): DebitItem {
		$i = new DebitItem();
		$i->setId($id);
		$i->setMandateId($mandateId);
		$i->setIban($iban);
		$i->setBic($bic);
		if ($address !== null) {
			$address += ['street' => 'Bahnhofstrasse 12', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => 'CH'];
			$i->setDebtorAddress(json_encode($address, JSON_THROW_ON_ERROR));
		}
		return $i;
	}

	/** @param array<string, ?string> $address */
	private function address(array $address = []): ?array {
		return NonEeaDebtorService::addressOf($this->member(1, $address));
	}

	// --- Was fehlt ---------------------------------------------------------------

	public function testEwrKontoBrauchtNichts(): void {
		$this->assertSame([], NonEeaDebtorService::missing('DE02120300000000202051', null, null));
		$this->assertSame([], NonEeaDebtorService::missing('NO9386011117947', null, $this->address(['country' => null])));
	}

	public function testVollstaendigeAngabenSindKeinStoerfall(): void {
		$this->assertSame([], NonEeaDebtorService::missing('CH9300762011623852957', 'UBSWCHZH80A', $this->address()));
	}

	public function testFehlendeBic(): void {
		$this->assertSame(['bic'], NonEeaDebtorService::missing('CH9300762011623852957', null, $this->address()));
		// Eine gespeicherte BIC, die die Datei nicht annimmt, fehlt dort genauso (NOTPROVIDED).
		$this->assertSame(['bic'], NonEeaDebtorService::missing('GB29NWBK60161331926819', 'kaputt', $this->address()));
	}

	/** @return array<string, array{string, string}> */
	public static function addressParts(): array {
		return [
			'Straße' => ['street', 'street'],
			'PLZ' => ['postalCode', 'postalCode'],
			'Ort' => ['city', 'city'],
			'Land' => ['country', 'country'],
		];
	}

	/** @dataProvider addressParts */
	public function testJederFehlendeAnschriftsteilZaehlt(string $field, string $expected): void {
		$this->assertSame([$expected], NonEeaDebtorService::missing('CH9300762011623852957', 'UBSWCHZH80A', $this->address([$field => '  '])));
		$this->assertSame([$expected], NonEeaDebtorService::missing('CH9300762011623852957', 'UBSWCHZH80A', $this->address([$field => null])));
	}

	/** Ein Land, das kein ISO-Code ist, landet nicht in der Datei – es fehlt also. */
	public function testUnbrauchbaresLandFehlt(): void {
		$this->assertSame(['country'], NonEeaDebtorService::missing('CH9300762011623852957', 'UBSWCHZH80A', $this->address(['country' => 'Schweiz'])));
	}

	public function testOhneMitgliedFehltDieGanzeAnschrift(): void {
		$this->assertSame(['bic', 'street', 'postalCode', 'city', 'country'], NonEeaDebtorService::missing('CH9300762011623852957', null, null));
	}

	// --- Schnappschuss für die Datei ------------------------------------------------

	/** Das Datenmodell kennt keine eigene Anschrift des Kontoinhabers: es gilt die des Mitglieds. */
	public function testSchnappschussKommtAusDerMitgliederAkte(): void {
		$this->member(7, ['street' => ' Bahnhofstrasse 12 ', 'city' => 'Zürich']);
		$snapshot = $this->service()->addressSnapshot($this->mandate(3, 7));

		$this->assertSame('{"street":"Bahnhofstrasse 12","postalCode":"8001","city":"Zürich","country":"CH"}', $snapshot);
		$item = new DebitItem();
		$item->setDebtorAddress($snapshot);
		$this->assertSame(['street' => 'Bahnhofstrasse 12', 'postalCode' => '8001', 'city' => 'Zürich', 'country' => 'CH'], $item->debtorAddressParts());
	}

	/** Im EWR wird nichts eingefroren und nichts nachgeladen. */
	public function testKeinSchnappschussImEwrOderOhneMitglied(): void {
		$this->member(7);
		$this->members->expects($this->once())->method('findOrNull');

		$this->assertNull($this->service()->addressSnapshot($this->mandate(3, 7, 'DE02120300000000202051')));
		$this->assertNull($this->service()->addressSnapshot($this->mandate(4, 99)));
	}

	public function testUnlesbarerSchnappschussIstKeineAnschrift(): void {
		$item = new DebitItem();
		$this->assertNull($item->debtorAddressParts());
		$item->setDebtorAddress('kein json');
		$this->assertNull($item->debtorAddressParts());
	}

	// --- Störfälle der Lauf-Vorschau -------------------------------------------------

	public function testVorschauNenntMitgliedUndWasFehlt(): void {
		$this->member(7, ['city' => null]);
		$this->mandate(3, 7);

		$issues = $this->service()->issuesForClaims([$this->claim(10, 7), $this->claim(11, 7)]);

		$this->assertCount(1, $issues, 'ein Störfall je Mandat, auch bei zwei Forderungen');
		$this->assertSame(Task::SEVERITY_ACTION_REQUIRED, $issues[0]['severity']);
		$this->assertSame('mandate', $issues[0]['objectType']);
		$this->assertSame(3, $issues[0]['objectId']);
		$this->assertStringStartsWith('Heidi Muster: Konto in einem SEPA-Land außerhalb des EWR, fehlende Angaben: BIC, Ort.', $issues[0]['message']);
		$this->assertStringContainsString('Tragen Sie die BIC im Mandat ein.', $issues[0]['message']);
		$this->assertStringContainsString('Vervollständigen Sie die Anschrift in der Mitglieder-Akte.', $issues[0]['message']);
		$this->assertStringContainsString('sperren Sie das Mandat', $issues[0]['message']);
	}

	/** Ein Verein nur mit EWR-Konten lädt kein einziges Mitglied nach. */
	public function testVorschauLaedtImEwrKeinMitglied(): void {
		$this->member(8, ['country' => null, 'street' => null]);
		$this->mandate(4, 8, 'DE02120300000000202051');
		$this->mandate(5, 9, 'NO9386011117947');
		$this->mandates->expects($this->once())->method('findAll');
		$this->members->expects($this->never())->method('findOrNull');

		$this->assertSame([], $this->service()->issuesForClaims([$this->claim(10, 8), $this->claim(11, 9), $this->claim(12, 8)]));
	}

	public function testVorschauOhneProblemeOderImEwrIstLeer(): void {
		$this->member(7);
		$this->mandate(3, 7, 'CH9300762011623852957', 'UBSWCHZH80A');
		$this->member(8, ['country' => null, 'street' => null]);
		$this->mandate(4, 8, 'DE02120300000000202051');

		$this->assertSame([], $this->service()->issuesForClaims([$this->claim(10, 7), $this->claim(11, 8)]));
	}

	public function testVorschauNenntNurDieAnschriftWennNurSieFehlt(): void {
		$this->member(7, ['country' => null]);
		$this->mandate(3, 7, 'GB29NWBK60161331926819', 'NWBKGB2L');

		$message = $this->service()->issuesForClaims([$this->claim(10, 7)])[0]['message'];

		$this->assertStringContainsString('fehlende Angaben: Land.', $message);
		$this->assertStringNotContainsString('BIC', $message);
	}

	// --- Störfälle eines freigegebenen Laufs -------------------------------------------

	/**
	 * Im Lauf zählt die BIC, die eingefroren in der Datei steht – eine inzwischen
	 * im Mandat nachgetragene hilft erst nach Verwerfen und Neufreigeben.
	 */
	public function testFreigegebenerLaufPrueftDieEingefroreneBic(): void {
		$this->member(7);
		$this->mandate(3, 7, 'CH9300762011623852957', 'UBSWCHZH80A');

		$issues = $this->service()->issuesForItems([$this->item(20, 3, 'CH9300762011623852957', null)]);

		$this->assertCount(1, $issues);
		$this->assertStringContainsString('fehlende Angaben: BIC.', $issues[0]['message']);
		$this->assertStringContainsString('Tragen Sie die BIC im Mandat ein.', $issues[0]['message']);
		$this->assertStringContainsString('Verwerfen Sie danach den Lauf und geben Sie den Termin neu frei', $issues[0]['message']);
	}

	/**
	 * Ebenso die eingefrorene Anschrift: eine inzwischen vervollständigte Akte
	 * ändert am Störfall nichts, und die Akte wird gar nicht gelesen.
	 */
	public function testFreigegebenerLaufPrueftDieEingefroreneAnschrift(): void {
		$this->member(7);
		$this->mandate(3, 7);

		$issues = $this->service()->issuesForItems([
			$this->item(20, 3, 'CH9300762011623852957', 'UBSWCHZH80A', ['postalCode' => '']),
			$this->item(21, 3, 'CH9300762011623852957', 'UBSWCHZH80A', ['postalCode' => '']),
		]);

		$this->assertCount(1, $issues);
		$this->assertStringContainsString('fehlende Angaben: PLZ.', $issues[0]['message']);
		$this->assertStringContainsString('Vervollständigen Sie die Anschrift in der Mitglieder-Akte.', $issues[0]['message']);
		$this->assertStringContainsString('Verwerfen Sie danach den Lauf und geben Sie den Termin neu frei', $issues[0]['message']);
	}

	/** Posten aus der Zeit vor #407 haben keinen Schnappschuss – die Datei hat dann keine Anschrift. */
	public function testFreigegebenerLaufOhneSchnappschussFehltDieAnschrift(): void {
		$this->member(7);
		$this->mandate(3, 7);

		$issues = $this->service()->issuesForItems([$this->item(20, 3, 'CH9300762011623852957', 'UBSWCHZH80A', null)]);

		$this->assertCount(1, $issues);
		$this->assertStringContainsString('fehlende Angaben: Straße, PLZ, Ort, Land.', $issues[0]['message']);
	}

	public function testFreigegebenerLaufImEwrOderVollstaendigIstLeer(): void {
		$this->member(7);
		$this->mandate(3, 7);
		$this->mandate(4, 8, 'DE02120300000000202051');

		$this->assertSame([], $this->service()->issuesForItems([
			$this->item(20, 3, 'CH9300762011623852957', 'UBSWCHZH80A'),
			$this->item(21, 4, 'DE02120300000000202051', null, null),
		]));
	}
}
