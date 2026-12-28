<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\MandateService;
use OCA\Vereinsbuchhaltung\Service\MemberFieldService;
use OCA\Vereinsbuchhaltung\Service\MemberService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Stammdaten-CRUD und Störfall-Regeln der Mitglied-Entity (Spec §2.2/§3.1).
 * DB-Zugriffe sind gemockt (MemberMapper/MandateMapper/AssignmentMapper/OpenItemMapper) –
 * echte Datenbankfragen bleiben wie im übrigen Bestand den E2E-Tests
 * vorbehalten (siehe tests/e2e/11-contributions.spec.mjs).
 */
class MemberServiceTest extends TestCase {

	private MemberMapper&MockObject $mapper;
	private MandateMapper&MockObject $mandateMapper;
	private AssignmentMapper&MockObject $assignmentMapper;
	private OpenItemMapper&MockObject $openItemMapper;
	private IUserManager&MockObject $userManager;
	private MandateService&MockObject $mandateService;
	private AuditService&MockObject $audit;

	protected function setUp(): void {
		$this->mapper = $this->createMock(MemberMapper::class);
		$this->mandateMapper = $this->createMock(MandateMapper::class);
		// Kein Standard-Stub hier, analog zu mandateMapper: ein
		// nicht konfigurierter Mock-Aufruf liefert für einen als `array`
		// typisierten Rückgabewert bereits [] - jeder Test stubt explizit,
		// was er braucht (siehe restliche Tests in dieser Klasse).
		$this->assignmentMapper = $this->createMock(AssignmentMapper::class);
		$this->openItemMapper = $this->createMock(OpenItemMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mandateService = $this->createMock(MandateService::class);
		$this->audit = $this->createMock(AuditService::class);
	}

	private function service(?ClubClock $clock = null, ?MemberFieldService $memberFields = null): MemberService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf(str_replace('%s', '%1$s', $text), $parameters),
		);
		return new MemberService($this->mapper, $this->mandateMapper, $this->assignmentMapper, $this->openItemMapper, $this->userManager, $l10n, $clock ?? ClubClockStub::system(), $this->mandateService, $this->audit, $memberFields ?? $this->createMock(MemberFieldService::class));
	}

	// --- splitLabel(): reine Split-Heuristik (Spec §3.1 "Umbaupfad") ---

	public function testSplitLabelMitLeerzeichenIstPerson(): void {
		$split = MemberService::splitLabel('Katrin Brunner');

		$this->assertSame(Member::TYPE_PERSON, $split['type']);
		$this->assertSame('Katrin', $split['firstName']);
		$this->assertSame('Brunner', $split['lastName']);
		$this->assertNull($split['organizationName']);
	}

	public function testSplitLabelSplittetAmErstenLeerzeichen(): void {
		// "Anna Maria Muster" -> Vorname "Anna", Nachname "Maria Muster":
		// Split am *ersten* Leerzeichen, nicht am letzten (Spec §3.1).
		$split = MemberService::splitLabel('Anna Maria Muster');

		$this->assertSame('Anna', $split['firstName']);
		$this->assertSame('Maria Muster', $split['lastName']);
	}

	public function testSplitLabelOhneLeerzeichenIstOrganisation(): void {
		$split = MemberService::splitLabel('Musikverein');

		$this->assertSame(Member::TYPE_ORGANIZATION, $split['type']);
		$this->assertSame('Musikverein', $split['organizationName']);
		$this->assertNull($split['firstName']);
		$this->assertNull($split['lastName']);
	}

	/**
	 * Rechtsformen machen aus einem Namen mit Leerzeichen eine Organisation –
	 * als eigenes Wort oder am Ende, Groß-/Kleinschreibung egal.
	 *
	 * @return array<string, array{0:string}>
	 */
	public static function organisationsNamen(): array {
		return [
			'GmbH' => ['Musikhaus Beispiel GmbH'],
			'gGmbH' => ['Chorhaus gGmbH'],
			'mbH' => ['Beispiel Verwaltung mbH'],
			'UG' => ['Beispiel UG (haftungsbeschränkt)'],
			'AG' => ['Beispiel Versicherungen AG'],
			'KG' => ['Müller & Söhne KG'],
			'GmbH & Co. KG' => ['Beispiel GmbH & Co. KG'],
			'OHG' => ['Schmidt OHG'],
			'GbR' => ['Beispiel Dienste GbR'],
			'e.V.' => ['Chorgemeinschaft Beispiel e.V.'],
			'e. V.' => ['Chorgemeinschaft Beispiel e. V.'],
			'eV' => ['Chorgemeinschaft Beispiel eV'],
			'E.V. großgeschrieben' => ['SANGESFREUNDE E.V.'],
			'e.V. in der Mitte' => ['Musikverein e.V. Beispielstadt'],
			'eG' => ['Volksbank Beispiel eG'],
			'Stiftung' => ['Stiftung Beispiel'],
			'Stiftung am Ende' => ['Beispiel Stiftung'],
			'Bürgerstiftung' => ['Bürgerstiftung Beispielstadt'],
			'Genossenschaft' => ['Beispiel Genossenschaft'],
			'Baugenossenschaft' => ['Baugenossenschaft Nord'],
			'kleingeschrieben' => ['musikhaus beispiel gmbh'],
			'ohne Leerzeichen' => ['Musikverein'],
		];
	}

	/**
	 * @dataProvider organisationsNamen
	 */
	public function testSplitLabelErkenntRechtsformenAlsOrganisation(string $name): void {
		$split = MemberService::splitLabel($name);

		$this->assertSame(Member::TYPE_ORGANIZATION, $split['type'], $name);
		$this->assertSame($name, $split['organizationName']);
		$this->assertNull($split['firstName']);
		$this->assertNull($split['lastName']);
	}

	/**
	 * Wörter, die eine Rechtsform nur *enthalten*, machen keine Organisation:
	 * „Wagner" hat kein „AG", „Egon" kein „eG", „Hugo" kein „UG".
	 *
	 * @return array<string, array{0:string}>
	 */
	public static function personenNamen(): array {
		return [
			'Wagner' => ['Anna Wagner'],
			'Egon' => ['Egon Müller'],
			'Hugo' => ['Hugo Beispiel'],
			'Agnes' => ['Agnes Beispiel'],
			'Kgalagadi' => ['Thabo Kgalagadi'],
			'Stiftungsrat' => ['Peter Stiftungsrat'],
			'mehrere Vornamen' => ['Anna Maria Beispiel'],
			'Doppelname' => ['Anna Beispiel-Müller'],
			'Initialen ohne Punkt' => ['Karl E V Müller'],
			'Gomez' => ['Eva Gomez'],
		];
	}

	/**
	 * @dataProvider personenNamen
	 */
	public function testSplitLabelHaeltNamenOhneEigenstaendigeRechtsformFuerPersonen(string $name): void {
		$split = MemberService::splitLabel($name);

		$this->assertSame(Member::TYPE_PERSON, $split['type'], $name);
		$this->assertNull($split['organizationName']);
		$this->assertNotNull($split['lastName']);
	}

	public function testLooksLikeOrganizationPrueftNurDieRechtsform(): void {
		$this->assertTrue(MemberService::looksLikeOrganization('Beispiel GmbH'));
		$this->assertFalse(MemberService::looksLikeOrganization('Musikverein'), 'Ein einzelnes Wort ist keine Rechtsform – das entscheidet splitLabel().');
		$this->assertFalse(MemberService::looksLikeOrganization('Anna Beispiel'));
	}

	// --- create(): Validierung ---

	public function testCreatePersonOhneNachnameSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => Member::TYPE_PERSON, 'firstName' => 'Katrin']);
	}

	public function testCreateOrganisationOhneNamenSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => Member::TYPE_ORGANIZATION]);
	}

	public function testCreateUngueltigerTypSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => 'verein']);
	}

	public function testCreateUngueltigeEmailSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'email' => 'keine-email']);
	}

	public function testCreateDoppelteMitgliedsnummerSchlaegtFehl(): void {
		$other = new Member();
		$other->setId(9);
		$this->mapper->method('findByMemberNumber')->with('M-1')->willReturn($other);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'memberNumber' => 'M-1']);
	}

	public function testGeburtsdatumInDerZukunftSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('nicht in der Zukunft');
		$this->service(ClubClockStub::at('2026-06-30 12:00:00'))->create(['lastName' => 'Brunner', 'birthDate' => '2026-07-01']);
	}

	public function testGeburtsdatumNurBeiPersonen(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$person = $this->service()->create(['lastName' => 'Brunner', 'birthDate' => '1980-02-29']);
		$this->assertSame('1980-02-29', $person->getBirthDate());
		$organization = $this->service()->create(['memberType' => Member::TYPE_ORGANIZATION, 'organizationName' => 'Verein', 'birthDate' => '1980-02-29']);
		$this->assertNull($organization->getBirthDate());
	}

	/** Pflichtfelder (#320) sperren Aufnahme und Stammdaten, nicht die Kontaktdaten im Self-Service. */
	public function testFehlendePflichtangabeSperrtDieStammdaten(): void {
		$fields = $this->createMock(MemberFieldService::class);
		$fields->method('assertMandatory')->willThrowException(new \InvalidArgumentException('Es fehlen Pflichtangaben: Status'));
		$member = new Member();
		$member->setId(1);
		$member->setLastName('Brunner');
		$this->mapper->method('find')->willReturn($member);
		$this->mapper->expects($this->never())->method('insert');
		// Nur der Self-Service schreibt.
		$this->mapper->expects($this->once())->method('update')->willReturnArgument(0);
		$service = $this->service(memberFields: $fields);

		$refused = 0;
		foreach ([static fn () => $service->create(['lastName' => 'Brunner']), static fn () => $service->update(1, ['lastName' => 'Brunner'])] as $save) {
			try {
				$save();
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString('Status', $e->getMessage());
				$refused++;
			}
		}
		$this->assertSame(2, $refused);
		$service->updateOwnContactData(1, ['phone' => '0123']);
	}

	// --- create(): Erfolgsfall ---

	public function testCreatePersonSetztFelderUndDefaultJoinedAt(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		// 22:30 UTC ist in der Vereinszone (Europe/Berlin) schon der nächste Tag.
		$member = $this->service(ClubClockStub::at('2026-06-30 22:30:00'))->create([
			'memberType' => Member::TYPE_PERSON,
			'firstName' => 'Katrin',
			'lastName' => ' Brunner ',
			'email' => 'k.brunner@example.org',
		]);

		$this->assertSame(Member::TYPE_PERSON, $member->getMemberType());
		$this->assertSame('Katrin', $member->getFirstName());
		$this->assertSame('Brunner', $member->getLastName());
		$this->assertSame('k.brunner@example.org', $member->getEmail());
		$this->assertSame('2026-07-01', $member->getJoinedAt());
		$this->assertNotNull($member->getCreatedAt());
	}

	public function testCreateOrganisationSetztOrganisationsnamen(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$member = $this->service()->create([
			'memberType' => Member::TYPE_ORGANIZATION,
			'organizationName' => 'Musikverein Talheim e.V.',
		]);

		$this->assertSame(Member::TYPE_ORGANIZATION, $member->getMemberType());
		$this->assertSame('Musikverein Talheim e.V.', $member->getOrganizationName());
		$this->assertNull($member->getFirstName());
		$this->assertNull($member->getLastName());
	}

	public function testCreateOhneAngabeIstPersonPerDefault(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$member = $this->service()->create(['lastName' => 'Brunner']);

		$this->assertSame(Member::TYPE_PERSON, $member->getMemberType());
	}

	public function testUpdateAendertNichtDieId(): void {
		$existing = new Member();
		$existing->setId(5);
		$existing->setMemberType(Member::TYPE_PERSON);
		$existing->setLastName('Alt');
		$this->mapper->method('find')->with(5)->willReturn($existing);
		$this->mapper->method('update')->willReturnArgument(0);

		$member = $this->service()->update(5, ['memberType' => Member::TYPE_PERSON, 'lastName' => 'Neu']);

		$this->assertSame(5, $member->getId());
		$this->assertSame('Neu', $member->getLastName());
	}

	// --- updateOwnContactData(): Self-Service-Kontaktdatenpflege (Spec §2.2/§3.4, Issue #76) ---

	private function fullPerson(): Member {
		$member = new Member();
		$member->setId(5);
		$member->setMemberType(Member::TYPE_PERSON);
		$member->setFirstName('Katrin');
		$member->setLastName('Brunner');
		$member->setEmail('katrin@example.org');
		$member->setPhone('+49 30 1234567');
		$member->setStreet('Musterstraße 1');
		$member->setPostalCode('12345');
		$member->setCity('Berlin');
		$member->setCountry('DE');
		$member->setMemberNumber('M-042');
		$member->setJoinedAt('2020-01-01');
		$member->setNcUserId('katrin.b');
		$member->setInternalNote('Zahlt oft zu spät.');
		return $member;
	}

	public function testUpdateOwnContactDataAendertNurKontaktfelder(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->updateOwnContactData(5, [
			'phone' => '+49 30 999',
			'street' => 'Neue Straße 2',
		]);

		$member = $result['member'];
		// Kontaktfelder wie angefordert geändert ...
		$this->assertSame('+49 30 999', $member->getPhone());
		$this->assertSame('Neue Straße 2', $member->getStreet());
		// ... Vereinshoheit-Felder bleiben unberührt, obwohl $data sie nicht nennt.
		$this->assertSame('M-042', $member->getMemberNumber());
		$this->assertSame('2020-01-01', $member->getJoinedAt());
		$this->assertSame('katrin.b', $member->getNcUserId());
		$this->assertSame('Zahlt oft zu spät.', $member->getInternalNote());
		$this->assertSame(Member::TYPE_PERSON, $member->getMemberType());
		// Nicht in $data genannte, aber Mitglied-hoheitliche Felder bleiben ebenfalls unverändert.
		$this->assertSame('Katrin', $member->getFirstName());
		$this->assertSame('katrin@example.org', $member->getEmail());
	}

	public function testLandWirdAlsGrossgeschriebenerZweibuchstabenCodeGespeichert(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$member = $this->service()->create(['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'country' => ' at ']);

		$this->assertSame('AT', $member->getCountry());
	}

	public function testLeeresLandBedeutetKeinLand(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$member = $this->service()->create(['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'country' => '']);

		$this->assertNull($member->getCountry());
	}

	public function testLandAlsKlartextSchlaegtFehl(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'country' => 'Deutschland']);
	}

	public function testUpdateOwnContactDataLehntLandAlsKlartextAb(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->updateOwnContactData(5, ['country' => 'Österreich']);
	}

	public function testUpdateOwnContactDataKannDasLandLeeren(): void {
		$person = $this->fullPerson();
		$person->setCountry('DE');
		$this->mapper->method('find')->with(5)->willReturn($person);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->updateOwnContactData(5, ['country' => '']);

		$this->assertNull($result['member']->getCountry());
	}

	public function testUpdateOwnContactDataMeldetEmailWechselMitAlterAdresse(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->updateOwnContactData(5, ['email' => 'neu@example.org']);

		$this->assertTrue($result['emailChanged']);
		$this->assertSame('katrin@example.org', $result['oldEmail']);
		$this->assertSame('neu@example.org', $result['member']->getEmail());
	}

	/**
	 * Die offenen Zustimmungslinks gingen an die alte Adresse. Ändert das Mitglied
	 * sie, werden sie ungültig – sonst könnte, wer dort mitliest, ein Mandat erteilen.
	 */
	public function testEmailWechselImSelfServiceMachtOffeneZustimmungslinksUngueltig(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mandateService->expects($this->once())->method('invalidateActivationLinksOfMember')->with(5)->willReturn(1);
		$this->audit->expects($this->once())->method('log')->with('Zustimmungslinks nach Adressänderung ungültig', 'member', 5, ['links' => 1]);

		$this->service()->updateOwnContactData(5, ['email' => 'neu@example.org']);
	}

	public function testEmailWechselDurchDieVerwaltungMachtOffeneZustimmungslinksUngueltig(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mandateService->expects($this->once())->method('invalidateActivationLinksOfMember')->with(5)->willReturn(0);
		// Kein offener Link, kein Protokolleintrag.
		$this->audit->expects($this->never())->method('log');

		$this->service()->update(5, ['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'email' => 'neu@example.org']);
	}

	/** Auch der Bestätigungslink der Kontoverknüpfung ging an die alte Adresse. */
	public function testEmailWechselMachtDenOffenenBestaetigungslinkUngueltig(): void {
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mapper->method('find')->willReturnCallback(fn (): Member => $this->withLinkToken());

		$byMember = $this->service()->updateOwnContactData(5, ['email' => 'neu@example.org'])['member'];
		$byStaff = $this->service()->update(5, ['memberType' => Member::TYPE_PERSON, 'lastName' => 'Brunner', 'email' => 'neu@example.org']);

		foreach ([$byMember, $byStaff] as $member) {
			$this->assertNull($member->getNcLinkTokenHash());
			$this->assertNull($member->getNcLinkTokenExpiresAt());
			$this->assertSame('katrin', $member->getNcUserId(), 'Die Verknüpfung bleibt ausstehend.');
		}
	}

	public function testBestaetigteVerknuepfungUeberstehtDenEmailWechsel(): void {
		$person = $this->fullPerson();
		$person->setNcUserId('katrin');
		$person->setNcLinkConfirmedAt('2026-01-01 10:00:00');
		$this->mapper->method('find')->willReturn($person);
		$this->mapper->method('update')->willReturnArgument(0);

		$this->assertTrue($this->service()->updateOwnContactData(5, ['email' => 'neu@example.org'])['member']->isNcLinkConfirmed());
	}

	private function withLinkToken(): Member {
		$person = $this->fullPerson();
		$person->setNcUserId('katrin');
		$person->setNcLinkConfirmedAt(null);
		$person->setNcLinkTokenHash(hash('sha256', 'alt'));
		$person->setNcLinkTokenExpiresAt('2099-01-01 10:00:00');
		return $person;
	}

	/** Ohne neue Adresse bleiben die Links, wie sie sind. */
	public function testAndereAenderungLaesstZustimmungslinksStehen(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mandateService->expects($this->never())->method('invalidateActivationLinksOfMember');

		$this->service()->updateOwnContactData(5, ['phone' => '0351 000']);
	}

	/** #305: unverändert gesendete Daten schreiben nichts und melden keine Änderung. */
	public function testUpdateOwnContactDataOhneAenderungSchreibtNichts(): void {
		$person = $this->fullPerson();
		$this->mapper->method('find')->with(5)->willReturn($person);
		$this->mapper->expects($this->never())->method('update');

		$result = $this->service()->updateOwnContactData(5, [
			'lastName' => $person->getLastName(),
			'email' => '  ' . $person->getEmail() . ' ',
			'phone' => $person->getPhone(),
		]);

		$this->assertFalse($result['changed']);
		$this->assertFalse($result['emailChanged']);
	}

	public function testUpdateOwnContactDataOhneEmailAenderungMeldetKeinenWechsel(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->updateOwnContactData(5, ['phone' => '+49 30 000']);

		$this->assertTrue($result['changed']);
		$this->assertFalse($result['emailChanged']);
		$this->assertSame($result['oldEmail'], $result['member']->getEmail());
	}

	public function testUpdateOwnContactDataLehntLeerenNachnamenAb(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->updateOwnContactData(5, ['lastName' => '   ']);
	}

	public function testUpdateOwnContactDataLehntUngueltigeEmailAb(): void {
		$this->mapper->method('find')->with(5)->willReturn($this->fullPerson());

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->updateOwnContactData(5, ['email' => 'keine-email']);
	}

	public function testUpdateOwnContactDataBeiOrganisationAendertNurOrganisationsnamen(): void {
		$org = new Member();
		$org->setId(6);
		$org->setMemberType(Member::TYPE_ORGANIZATION);
		$org->setOrganizationName('Turnverein Alt');
		$this->mapper->method('find')->with(6)->willReturn($org);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->updateOwnContactData(6, ['organizationName' => 'Turnverein Neu']);

		$this->assertSame('Turnverein Neu', $result['member']->getOrganizationName());
		$this->assertSame(Member::TYPE_ORGANIZATION, $result['member']->getMemberType());
	}

	// --- blockingReasons()/delete(): Löschsperre (Spec §3.1) ---

	/**
	 * Stubbt memberIdsWithMandate: aktive Mandate zählen für beide Aufrufe,
	 * nicht aktive nur für "irgendein Mandat".
	 *
	 * @param array<int, string> $statusByMember member_id => Mandatsstatus
	 */
	private function stubMandates(array $statusByMember): void {
		$this->mandateMapper->method('memberIdsWithMandate')->willReturnCallback(
			static function (array $ids, bool $activeOnly) use ($statusByMember): array {
				$found = [];
				foreach ($statusByMember as $memberId => $status) {
					if (in_array($memberId, $ids, true) && (!$activeOnly || $status === Mandate::STATUS_ACTIVE)) {
						$found[] = $memberId;
					}
				}
				return $found;
			}
		);
	}

	public function testBlockingReasonsLeerWennNichtsVerweist(): void {
		$this->stubMandates([]);

		$this->assertSame([], $this->service()->blockingReasons(1));
	}

	public function testBlockingReasonsAktivesMandatBlockiert(): void {
		$this->stubMandates([1 => Mandate::STATUS_ACTIVE]);

		$reasons = $this->service()->blockingReasons(1);

		$this->assertCount(1, $reasons);
		$this->assertStringContainsString('aktives SEPA-Mandat', $reasons[0]);
	}

	/**
	 * Auch Entwurf, ausgesetztes und beendetes Mandat (Widerruf, Verfall, verworfener
	 * Entwurf) sperren: die Zeile bliebe sonst mit einer toten member_id zurück.
	 *
	 * @dataProvider nichtAktiveMandatszustaende
	 */
	public function testBlockingReasonsNichtAktivesMandatBlockiertAuch(string $status): void {
		$this->stubMandates([1 => $status]);

		$reasons = $this->service()->blockingReasons(1);

		$this->assertCount(1, $reasons);
		$this->assertStringNotContainsString('aktives SEPA-Mandat', $reasons[0]);
		$this->assertStringContainsString('SEPA-Mandat', $reasons[0]);
	}

	/** @return array<string, array{string}> */
	public static function nichtAktiveMandatszustaende(): array {
		return [
			'Entwurf' => [Mandate::STATUS_DRAFT],
			'ausgesetzt' => [Mandate::STATUS_SUSPENDED],
			'erloschen' => [Mandate::STATUS_ENDED],
		];
	}

	public function testBlockingReasonsMandatEinesAnderenMitgliedsBlockiertNicht(): void {
		$this->stubMandates([2 => Mandate::STATUS_ACTIVE]);

		$this->assertSame([], $this->service()->blockingReasons(1));
	}

	/** Issue #68: eine Zuweisung zu einer Beitragsgruppe blockiert die Löschung ebenso. */
	public function testBlockingReasonsZuweisungBlockiert(): void {
		$this->assignmentMapper->method('memberIdsWithAssignment')->willReturn([1]);

		$reasons = $this->service()->blockingReasons(1);

		$this->assertNotEmpty($reasons);
		$this->assertStringContainsString('Zuweisung', $reasons[0]);
	}

	/** Issue #68: eine Forderung (Claim, auf vbh_open_items abgebildet) blockiert die Löschung ebenso. */
	public function testBlockingReasonsForderungBlockiert(): void {
		$this->openItemMapper->method('memberIdsWithClaims')->willReturn([1]);

		$reasons = $this->service()->blockingReasons(1);

		$this->assertNotEmpty($reasons);
		$this->assertStringContainsString('Forderung', $reasons[0]);
	}

	public function testBlockingReasonsForIdsFragtJeTabelleEinmalDistinct(): void {
		// Batch-Fall (MemberController::index()): je Tabelle eine DISTINCT-Abfrage
		// mit allen IDs bedient beliebig viele Mitglieder, und nichts wird ganz geladen.
		$this->mandateMapper->expects($this->never())->method('findAll');
		$this->assignmentMapper->expects($this->never())->method('findAll');
		$this->openItemMapper->expects($this->never())->method('findClaims');
		$mandateCalls = [];
		$this->mandateMapper->expects($this->exactly(2))->method('memberIdsWithMandate')
			->willReturnCallback(static function (array $ids, bool $activeOnly) use (&$mandateCalls): array {
				$mandateCalls[] = [$ids, $activeOnly];
				return $activeOnly ? [1] : [1, 4];
			});
		$this->assignmentMapper->expects($this->once())->method('memberIdsWithAssignment')->with([1, 2, 3, 4])->willReturn([2]);
		$this->openItemMapper->expects($this->once())->method('memberIdsWithClaims')->with([1, 2, 3, 4])->willReturn([3]);

		$reasons = $this->service()->blockingReasonsForIds([1, 2, 3, 4]);

		$this->assertSame([[[1, 2, 3, 4], true], [[1, 2, 3, 4], false]], $mandateCalls);
		$this->assertStringContainsString('aktives SEPA-Mandat', $reasons[1][0]);
		$this->assertCount(1, $reasons[1]);
		$this->assertStringContainsString('Zuweisung', $reasons[2][0]);
		$this->assertStringContainsString('Forderung', $reasons[3][0]);
		$this->assertCount(1, $reasons[4]);
		$this->assertStringNotContainsString('aktives SEPA-Mandat', $reasons[4][0]);
	}

	public function testBlockingReasonsForIdsOhneIdsFragtNichts(): void {
		$this->mandateMapper->expects($this->never())->method('memberIdsWithMandate');
		$this->assignmentMapper->expects($this->never())->method('memberIdsWithAssignment');
		$this->openItemMapper->expects($this->never())->method('memberIdsWithClaims');

		$this->assertSame([], $this->service()->blockingReasonsForIds([]));
	}

	public function testDeleteWirftBeiBlockierendemGrund(): void {
		$member = new Member();
		$member->setId(3);
		$this->mapper->method('find')->with(3)->willReturn($member);
		$this->stubMandates([3 => Mandate::STATUS_ACTIVE]);
		$this->mapper->expects($this->never())->method('delete');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->delete(3);
	}

	public function testDeleteLoeschtWennNichtsBlockiert(): void {
		$member = new Member();
		$member->setId(3);
		$this->mapper->method('find')->with(3)->willReturn($member);
		$this->stubMandates([]);
		$this->mapper->expects($this->once())->method('delete')->with($member);

		$this->service()->delete(3);
	}

	// --- Austritt (Spec §2.2/§3.1) ---

	public function testLeaveSetztLeftAtAuchInDerZukunft(): void {
		$member = new Member();
		$member->setId(4);
		$this->mapper->method('find')->with(4)->willReturn($member);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->leave(4, '2030-01-01');

		$this->assertSame('2030-01-01', $result->getLeftAt());
	}

	/**
	 * Der Austritt beendet später Mandat und Zuweisungen im Namen des Systems.
	 * Wer ihn erklärt oder zurückgenommen hat, steht deshalb im Protokoll.
	 */
	public function testAustrittUndRuecknahmeStehenImProtokoll(): void {
		$member = new Member();
		$member->setId(4);
		$this->mapper->method('find')->willReturn($member);
		$this->mapper->method('update')->willReturnArgument(0);
		$logged = [];
		$this->audit->method('log')->willReturnCallback(static function (string $action, ?string $type, ?int $id, array $details) use (&$logged): void {
			$logged[] = [$action, $type, $id, $details];
		});
		$service = $this->service();

		$service->leave(4, '2030-01-01');
		$service->reactivate(4);
		$service->reactivate(4); // schon zurückgenommen: kein zweiter Eintrag

		$this->assertSame([
			['Austritt erklärt', 'member', 4, ['von' => null, 'nach' => '2030-01-01']],
			['Austritt zurückgenommen', 'member', 4, ['von' => '2030-01-01']],
		], $logged);
	}

	public function testLeaveMitUngueltigemDatumSchlaegtFehl(): void {
		$member = new Member();
		$this->mapper->method('find')->willReturn($member);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->leave(4, 'nicht-datum');
	}

	public function testReactivateLeertLeftAt(): void {
		$member = new Member();
		$member->setLeftAt('2026-01-01');
		$this->mapper->method('find')->willReturn($member);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->reactivate(4);

		$this->assertNull($result->getLeftAt());
	}

	// --- NC-Kontoverknüpfung (Spec §3.1: Vorschlag, nie Vollzug) ---

	public function testFindLinkSuggestionsOhneEmailIstLeer(): void {
		$member = new Member();
		$this->mapper->method('find')->willReturn($member);

		$this->assertSame([], $this->service()->findLinkSuggestions(1));
	}

	public function testFindLinkSuggestionsZeigtAlleTrefferOhneAuswahl(): void {
		$member = new Member();
		$member->setEmail('familie@example.org');
		$this->mapper->method('find')->willReturn($member);
		$this->userManager->method('getByEmail')->with('familie@example.org')->willReturn([
			$this->user('vater', 'Vater Muster', 'familie@example.org'),
			$this->user('mutter', 'Mutter Muster', 'familie@example.org'),
		]);

		$suggestions = $this->service()->findLinkSuggestions(1);

		$this->assertCount(2, $suggestions);
		$this->assertSame(['vater', 'mutter'], array_column($suggestions, 'uid'));
	}

	public function testLinkSuggestionsForListetNurFreieKontenDerUnverknuepftenMitgliederMitMail(): void {
		$linked = new Member();
		$linked->setId(1);
		$linked->setEmail('anna@example.org');
		$linked->setNcUserId('anna');
		$open = new Member();
		$open->setId(2);
		$open->setEmail('ben@example.org');
		$noMail = new Member();
		$noMail->setId(3);
		$twin = new Member();
		$twin->setId(4);
		$twin->setEmail('anna@example.org');
		$this->userManager->method('getByEmail')->willReturnCallback(fn (string $email): array => match ($email) {
			'ben@example.org' => [$this->user('ben', 'Ben Beispiel', 'ben@example.org')],
			'anna@example.org' => [$this->user('anna', 'Anna Koch', 'anna@example.org')],
			default => [],
		});

		$result = $this->service()->linkSuggestionsFor([$linked, $open, $noMail, $twin]);

		// Anna ist verknüpft (kein Vorschlag mehr, auch nicht für das Mitglied mit gleicher Adresse),
		// ohne Mailadresse gibt es keinen Vorschlag.
		$this->assertSame([2], array_keys($result));
		$this->assertSame('ben', $result[2][0]['uid']);
	}

	public function testLinkSuggestionsForFragtJedeMailadresseNurEinmal(): void {
		$members = [];
		foreach ([1, 2, 3] as $id) {
			$member = new Member();
			$member->setId($id);
			$member->setEmail($id === 3 ? 'Familie@Example.org' : 'familie@example.org');
			$members[] = $member;
		}
		$this->userManager->expects($this->once())->method('getByEmail')->willReturn([
			$this->user('papa', 'Papa Muster', 'familie@example.org'),
		]);

		$result = $this->service()->linkSuggestionsFor($members);

		$this->assertSame([1, 2, 3], array_keys($result), 'Alle drei Mitglieder bekommen denselben Vorschlag.');
	}

	/** Ein Mitglied mit Mailadresse – ohne sie gibt es keine Verknüpfung (#295). */
	private function memberWithEmail(int $id = 1): Member {
		$member = new Member();
		$member->setId($id);
		$member->setEmail('katrin@example.org');
		return $member;
	}

	public function testLinkOhneExistierendesKontoSchlaegtFehl(): void {
		$this->mapper->method('find')->willReturn($this->memberWithEmail());
		$this->userManager->method('userExists')->willReturn(false);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->link(1, 'unbekannt');
	}

	public function testLinkAnderesMitgliedSchonVerknuepftSchlaegtFehl(): void {
		$this->mapper->method('find')->willReturn($this->memberWithEmail());
		$this->userManager->method('userExists')->willReturn(true);
		$other = new Member();
		$other->setId(2);
		$this->mapper->method('findByNcUserId')->willReturn($other);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->link(1, 'katrin');
	}

	public function testLinkSetztNcUserIdNachBestaetigung(): void {
		$this->mapper->method('find')->willReturn($this->memberWithEmail());
		$this->userManager->method('userExists')->willReturn(true);
		$this->mapper->method('findByNcUserId')->willReturn(null);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->link(1, 'katrin');

		$this->assertSame('katrin', $result->getNcUserId());
		// #295: erst die Bestätigung durch das Mitglied macht die Verknüpfung wirksam.
		$this->assertFalse($result->isNcLinkConfirmed());
		$this->assertNull($result->confirmedNcUserId());
	}

	/**
	 * Ein Konto, das die Verwaltung gerade für das Mitglied angelegt hat
	 * (AccountHandoverService), gilt sofort – ohne Bestätigungslink und damit
	 * auch ohne Mailadresse in der Akte.
	 */
	public function testLinkEinesNeuAngelegtenKontosGiltSofort(): void {
		$member = $this->memberWithEmail();
		$member->setEmail(null);
		$this->mapper->method('find')->willReturn($member);
		$this->userManager->method('userExists')->willReturn(true);
		$this->mapper->method('findByNcUserId')->willReturn(null);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->link(1, 'neu', true);

		$this->assertTrue($result->isNcLinkConfirmed());
		$this->assertSame('neu', $result->confirmedNcUserId());
		$this->assertNull($result->getNcLinkTokenHash());
	}

	public function testLinkAufAnderesKontoSetztDieBestaetigungZurueck(): void {
		$member = $this->memberWithEmail();
		$member->setNcUserId('alt');
		$member->setNcLinkConfirmedAt('2026-01-01 00:00:00');
		$this->mapper->method('find')->willReturn($member);
		$this->userManager->method('userExists')->willReturn(true);
		$this->mapper->method('findByNcUserId')->willReturn(null);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->link(1, 'neu');

		$this->assertSame('neu', $result->getNcUserId());
		$this->assertNull($result->getNcLinkConfirmedAt());
	}

	public function testLinkOhneMailadresseSchlaegtFehl(): void {
		$member = new Member();
		$member->setId(1);
		$this->mapper->method('find')->willReturn($member);
		$this->userManager->method('userExists')->willReturn(true);
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->link(1, 'katrin');
	}

	public function testLinkAnonymisiertesMitgliedSchlaegtFehl(): void {
		$member = $this->memberWithEmail();
		$member->setRedactedAt('2026-01-01 00:00:00');
		$this->mapper->method('find')->willReturn($member);
		$this->userManager->method('userExists')->willReturn(true);
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->link(1, 'katrin');
	}

	public function testUnlinkLeertNcUserId(): void {
		$member = new Member();
		$member->setNcUserId('katrin');
		$member->setNcLinkConfirmedAt('2026-01-01 00:00:00');
		$member->setNcLinkTokenHash(str_repeat('a', 64));
		$this->mapper->method('find')->willReturn($member);
		$this->mapper->method('update')->willReturnArgument(0);

		$result = $this->service()->unlink(1);

		$this->assertNull($result->getNcUserId());
		$this->assertNull($result->getNcLinkConfirmedAt());
		$this->assertNull($result->getNcLinkTokenHash());
	}

	// --- findOrCreateByNcUserId()/createFromLabel(): Migration & CSV-Import ---

	public function testFindOrCreateByNcUserIdFindetVorhandenes(): void {
		$existing = new Member();
		$existing->setId(7);
		$this->mapper->method('findByNcUserId')->with('katrin')->willReturn($existing);
		$this->mapper->expects($this->never())->method('insert');

		$this->assertSame($existing, $this->service()->findOrCreateByNcUserId('katrin'));
	}

	public function testFindOrCreateByNcUserIdLegtNeuAnAusDisplayname(): void {
		$this->mapper->method('findByNcUserId')->willReturn(null);
		$this->userManager->method('get')->with('katrin')->willReturn($this->user('katrin', 'Katrin Brunner', 'k@example.org'));
		$this->mapper->method('insert')->willReturnArgument(0);

		$member = $this->service()->findOrCreateByNcUserId('katrin');

		$this->assertSame(Member::TYPE_PERSON, $member->getMemberType());
		$this->assertSame('Katrin', $member->getFirstName());
		$this->assertSame('Brunner', $member->getLastName());
		$this->assertSame('k@example.org', $member->getEmail());
		$this->assertSame('katrin', $member->getNcUserId());
	}

	public function testCreateFromLabelLegtImmerNeuAn(): void {
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->expects($this->never())->method('findByNcUserId');

		$member = $this->service()->createFromLabel('Musikverein');

		$this->assertSame(Member::TYPE_ORGANIZATION, $member->getMemberType());
		$this->assertSame('Musikverein', $member->getOrganizationName());
	}

	private function user(string $uid, string $displayName, ?string $email): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($displayName);
		$user->method('getEMailAddress')->willReturn($email);
		return $user;
	}

	/** #296: auch über den Self-Service-Weg bleibt ein anonymisierter Datensatz leer. */
	public function testUpdateOwnContactDataLehntAnonymisiertesMitgliedAb(): void {
		$member = new Member();
		$member->setId(1);
		$member->setRedactedAt('2026-01-01 00:00:00');
		$this->mapper->method('find')->willReturn($member);
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->updateOwnContactData(1, ['firstName' => 'Neu', 'lastName' => 'Name', 'street' => 'Weg 1']);
	}

	// --- Externe Spender (#406) ---

	private function person(int $id): Member {
		$member = new Member();
		$member->setId($id);
		$member->setMemberType(Member::TYPE_PERSON);
		$member->setLastName('Spender');
		return $member;
	}

	public function testExternenSpenderAnlegen(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$this->assertTrue($this->service()->create(['memberType' => 'person', 'lastName' => 'Spender', 'donorOnly' => true])->isDonorOnly());
		$this->assertFalse($this->service()->create(['memberType' => 'person', 'lastName' => 'Mitglied'])->isDonorOnly());
	}

	public function testMitLaufendemBeitragKeinExternerSpender(): void {
		$this->mapper->method('find')->willReturn($this->person(3));
		$fee = new Assignment();
		$fee->setValidFrom('2020-01-01');
		$this->assignmentMapper->method('findByMember')->willReturn([$fee]);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Beitragszuweisung');
		$this->service()->update(3, ['memberType' => 'person', 'lastName' => 'Spender', 'donorOnly' => true]);
	}

	public function testMitLaufenderSpendeWirdDasMitgliedZumExternenSpender(): void {
		$this->mapper->method('find')->willReturn($this->person(3));
		$this->mapper->method('update')->willReturnArgument(0);
		$plan = new Assignment();
		$plan->setValidFrom('2020-01-01');
		$plan->setIntervalAmountCents(2500);
		$this->assignmentMapper->method('findByMember')->willReturn([$plan]);

		$this->assertTrue($this->service()->update(3, ['memberType' => 'person', 'lastName' => 'Spender', 'donorOnly' => true])->isDonorOnly());
	}

	public function testExternerSpenderBekommtKeinKonto(): void {
		$donor = $this->person(3);
		$donor->setDonorOnly(1);
		$this->mapper->method('find')->willReturn($donor);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->link(3, 'anna');
	}
}
