<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberField;
use OCA\Vereinsbuchhaltung\Db\MemberFieldMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AssignmentService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\MandateService;
use OCA\Vereinsbuchhaltung\Service\MemberFieldService;
use OCA\Vereinsbuchhaltung\Service\MemberImportService;
use OCA\Vereinsbuchhaltung\Service\Sepa\MemberCsvParser;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Der volle CSV-Import (Spec §3.1, Issue #69): Zeile = ein Mitglied mit zwei
 * optionalen, atomaren Blöcken (Mandat, Zuweisung). Schwerpunkt hier sind die
 * Regeln, die NICHT schon {@see MemberCsvParserTest} abdeckt, weil sie
 * Datenbankzugriff brauchen: Dublettenregeln, Mandats-Aktivierungs-Gate,
 * Beitragsgruppen-Auflösung, Zahlungsart-Ableitung.
 *
 * {@see MandateService}/{@see AssignmentService} sind gemockt (dieselbe
 * bereits an anderer Stelle im Modul geprüfte Fachlogik soll hier nicht ein
 * zweites Mal getestet werden) – geprüft wird nur, *dass* und *wie* diese
 * Klasse sie aufruft.
 */
class MemberImportServiceTest extends TestCase {
	/** Vereinswährung des Dienstes (#202). */
	private string $currencyCode = 'EUR';

	private MemberMapper&MockObject $memberMapper;
	private MandateService&MockObject $mandates;
	private AssignmentService&MockObject $assignments;
	private ContributionGroupMapper&MockObject $groupMapper;
	private IUserManager&MockObject $userManager;
	/** @var list<Member> was der Import an Mitgliedern angelegt hat */
	private array $inserted = [];

	protected function setUp(): void {
		// Bewusst NICHT hier schon findAll()/findByNcUserId()/findByMemberNumber()
		// vorbelegen: ein zweites method()-Stubbing in einem einzelnen Test würde
		// gegen dieses generische zuerst konfigurierte konkurrieren, PHPUnit
		// nimmt dann das zuerst passende – nicht das speziellere. Unkonfiguriert
		// liefert der generierte Mock ohnehin den typgerechten Leerwert (`[]`
		// bzw. `null`), das reicht als Default für die Tests, die es nicht
		// brauchen.
		$this->memberMapper = $this->createMock(MemberMapper::class);
		$this->inserted = [];
		$this->memberMapper->method('insert')->willReturnCallback(function (Member $m): Member {
			$m->setId(random_int(1000, 9999));
			$this->inserted[] = $m;
			return $m;
		});

		$this->mandates = $this->createMock(MandateService::class);
		$this->assignments = $this->createMock(AssignmentService::class);
		$this->groupMapper = $this->createMock(ContributionGroupMapper::class);

		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('userExists')->willReturn(true);
	}

	/**
	 * @param string $today „Heute" für den Service – fest, damit die Beispiel-
	 *                      Startdaten der Tests nicht mit dem Kalender verfaulen
	 *                      (der Zuweisungsbeginn darf nicht in der Vergangenheit liegen).
	 */
	private function service(string $today = '2026-01-01', ?MemberFieldService $memberFields = null): MemberImportService {
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf(str_replace('%s', '%1$s', $text), $parameters));

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime($today));

		return new MemberImportService(
			new MemberCsvParser(),
			$this->memberMapper,
			$this->mandates,
			$this->assignments,
			$this->groupMapper,
			$this->userManager,
			$transaction,
			$this->createMock(AuditService::class),
			$this->createMock(IUserSession::class),
			$l10n,
			$time,
			new IbanValidator($l10n),
			ClubCurrencyStub::of($this, $this->currencyCode),
			$memberFields ?? $this->createMock(MemberFieldService::class),
		);
	}

	/**
	 * Eine Gruppe wie im echten Betrieb: alle Turnusse erlaubt, Standard-Turnus
	 * jährlich, Untergrenze und üblicher Monatsbeitrag nach Bedarf.
	 */
	private function group(int $id, string $name, int $minMonthlyAmountCents = 0, int $defaultMonthlyAmountCents = 0, int $defaultInterval = 12): ContributionGroup {
		$group = new ContributionGroup();
		$group->setId($id);
		$group->setName($name);
		$group->setMinMonthlyAmountCents($minMonthlyAmountCents);
		$group->setDefaultMonthlyAmountCents($defaultMonthlyAmountCents);
		$group->setAllowedIntervalsArray(ContributionGroup::VALID_INTERVALS);
		$group->setDefaultInterval($defaultInterval);
		return $group;
	}

	/** Ein Assignment-Rückgabewert für die Mocks von {@see AssignmentService::create()}. */
	private function createdAssignment(int $id): Assignment {
		$assignment = new Assignment();
		$assignment->setId($id);
		return $assignment;
	}

	public function testReineStammdatenzeileLegtNurEinMitgliedAn(): void {
		$csv = "Name;E-Mail\nKatrin Brunner;k.brunner@example.org\n";
		$result = $this->service()->import($csv, true);

		$this->assertNull($result['error']);
		$this->assertSame(['ok' => 1, 'skipped' => 0, 'failed' => 0, 'mandates' => 0, 'assignments' => 0, 'warnings' => 0, 'incomplete' => 0], $result['summary']);
		$this->assertNotNull($result['rows'][0]['memberId']);
		$this->assertNull($result['rows'][0]['mandateId']);
		$this->assertNull($result['rows'][0]['assignmentId']);
	}

	public function testHarteDubletteUeberMitgliedsnummerWirdUebersprungenNichtAngelegt(): void {
		$this->memberMapper->method('findByMemberNumber')->with('0815')->willReturn(new Member());
		$this->mandates->expects($this->never())->method('createPaper');

		$csv = "Name;Mitgliedsnummer\nKatrin Brunner;0815\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(1, $result['summary']['skipped']);
		$this->assertSame(0, $result['summary']['ok']);
		$this->assertTrue($result['rows'][0]['skipped']);
		$this->assertNull($result['rows'][0]['memberId']);
	}

	public function testHarteDubletteUeberNcKontoWirdUebersprungen(): void {
		$this->memberMapper->method('findByNcUserId')->with('k.brunner')->willReturn(new Member());

		$csv = "Konto\nk.brunner\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(1, $result['summary']['skipped']);
		$this->assertNotNull($result['rows'][0]['skipReason']);
	}

	public function testWeicheDubletteNamensgleichheitWirdNurGewarntUndTrotzdemAngelegt(): void {
		$existing = new Member();
		$existing->setMemberType(Member::TYPE_PERSON);
		$existing->setFirstName('Katrin');
		$existing->setLastName('Brunner');
		$this->memberMapper->method('findAll')->willReturn([$existing]);

		$csv = "Name\nKatrin Brunner\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['warnings']);
		$this->assertNotEmpty($result['rows'][0]['warnings']);
		$this->assertNotNull($result['rows'][0]['memberId'], 'trotz Warnung angelegt');
	}

	/** Mandatsdatum ist dank Parser-Regel bei einer IBAN immer gesetzt – jedes Import-Mandat aktiviert deshalb sofort. */
	public function testMandatWirdBeimImportSofortAktiviert(): void {
		$draft = new Mandate();
		$draft->setId(42);
		$draft->setStatus(Mandate::STATUS_DRAFT);
		$this->mandates->expects($this->once())->method('createPaper')
			->with($this->anything(), 'DE02120300000000202051', null, null, '2026-01-15', null)
			->willReturn($draft);

		$active = new Mandate();
		$active->setId(42);
		$active->setStatus(Mandate::STATUS_ACTIVE);
		$this->mandates->expects($this->once())->method('activatePaper')->with(42)->willReturn($active);

		$csv = "Name;IBAN;Mandat am\nKatrin Brunner;DE02120300000000202051;15.01.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(Mandate::STATUS_ACTIVE, $result['rows'][0]['mandateStatus']);
		$this->assertSame(1, $result['summary']['mandates']);
	}

	public function testImportOhneBestaetigteMandateWirdKomplettAbgelehnt(): void {
		$this->mandates->expects($this->never())->method('createPaper');

		$csv = "Name;IBAN;Mandat am\nKatrin Brunner;DE02120300000000202051;15.01.2026\n";
		$result = $this->service()->import($csv, false);

		$this->assertNotNull($result['error']);
		$this->assertSame([], $result['rows']);
	}

	/** Reine Stammdatenzeilen brauchen die Mandats-Bestätigung nicht. */
	public function testImportOhneMandatsspaltenBrauchtKeineBestaetigung(): void {
		$csv = "Name\nKatrin Brunner\n";
		$result = $this->service()->import($csv, false);

		$this->assertNull($result['error']);
		$this->assertSame(1, $result['summary']['ok']);
	}

	public function testZeileOhneMailLandetAufUeberweisung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 1, 4250, Assignment::PAYMENT_METHOD_TRANSFER, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn((function () {
				$a = new Assignment();
				$a->setId(7);
				return $a;
			})());

		$csv = "Name;Beitragsgruppe;Betrag;Frequenz;Start\nBarzahler;Chormitglieder;42,50;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(7, $result['rows'][0]['assignmentId']);
	}

	/** Beitragsfrei (0 €): weder IBAN noch Startdatum noch Frequenz nötig – Beginn ist der Importtag, Turnus der Standard der Gruppe. */
	public function testBeitragsfreieZeileBrauchtWederIbanNochStartNochFrequenz(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(4, 'Ruhend')]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 4, 12, 0, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-01-01', null, null, null, $this->anything(), $this->anything())
			->willReturn((function () {
				$a = new Assignment();
				$a->setId(21);
				return $a;
			})());

		$csv = "Name;E-Mail;Beitragsgruppe;Betrag\nTina Passiv;t@example.org;Ruhend;0,00\n";
		$result = $this->service('2026-01-01')->import($csv, true);

		$this->assertSame([], $result['rows'][0]['errors']);
		$this->assertSame(21, $result['rows'][0]['assignmentId']);
		$this->assertNull($result['rows'][0]['mandateId']);
		$this->assertSame(0.0, (float)$result['rows'][0]['amount']);
		$this->assertSame('2026-01-01', $result['rows'][0]['startDate']);
	}

	/** Ein eigener Start bleibt auch bei 0 € maßgeblich, und die Vergangenheit-Regel gilt weiter. */
	public function testBeitragsfreieZeileMitStartInDerVergangenheitBleibtEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(4, 'Ruhend')]);

		$csv = "Name;Betrag;Start\nTina Passiv;0;31.12.2025\n";
		$result = $this->service('2026-01-01')->preview($csv);

		$this->assertStringContainsString('Vergangenheit', $result['rows'][0]['errors'][0]);
	}

	/** 0 € in einer Gruppe mit Untergrenze: schon die Vorschau nennt es, nicht erst das Übernehmen. */
	public function testBetragUnterDerUntergrenzeDerGruppeIstSchonInDerVorschauEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 1000)]);

		$csv = "Name;Betrag\nTina Passiv;0\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('Untergrenze von 10,00 €', $result['rows'][0]['errors'][0]);
	}

	public function testBeitragsgruppeWirdUeberNamenGrossKleinschreibungsUnabhaengigAufgeloest(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(3, 'Chormitglieder')]);
		$this->assignments->method('create')->willReturnCallback(static function (...$args): Assignment {
			$a = new Assignment();
			$a->setId(9);
			return $a;
		});

		$csv = "Name;E-Mail;Beitragsgruppe;Betrag;Frequenz;Start\nKatrin Brunner;k.brunner@example.org;CHORMITGLIEDER;42,50;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(9, $result['rows'][0]['assignmentId']);
		$this->assertSame([], $result['rows'][0]['warnings']);
	}

	public function testGenauEineBeitragsgruppeIstDerFallbackOhneEigeneSpalte(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(5, 'Nur diese Gruppe')]);
		$this->assignments->method('create')->willReturnCallback(static function (...$args): Assignment {
			$a = new Assignment();
			$a->setId(11);
			return $a;
		});

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nKatrin Brunner;k.brunner@example.org;42,50;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(11, $result['rows'][0]['assignmentId']);
	}

	public function testUnbekannteBeitragsgruppeIstNurEineWarnungKeinZeilenfehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);
		$this->assignments->expects($this->never())->method('create');

		$csv = "Name;E-Mail;Beitragsgruppe;Betrag;Frequenz;Start\nKatrin Brunner;k.brunner@example.org;Nichtexistent;42,50;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertNotNull($result['rows'][0]['memberId'], 'Mitglied entsteht trotzdem');
		$this->assertNull($result['rows'][0]['assignmentId']);
		$this->assertNotEmpty($result['rows'][0]['warnings']);
	}

	// --- Betrag und Turnus aus der Beitragsgruppe (Zeile mit Start, aber ohne Betrag) ---

	/** Genau eine Gruppe: Betrag und Turnus kommen von ihr – die Datei muss weder Gruppe noch Betrag noch Frequenz nennen. */
	public function testStartOhneBetragNimmtBetragUndTurnusDerEinzigenGruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 1, 800, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn($this->createdAssignment(31));

		$csv = "Name;E-Mail;Start\nKatrin Brunner;k.brunner@example.org;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame([], $result['rows'][0]['errors']);
		$this->assertSame([], $result['rows'][0]['warnings']);
		$this->assertSame(31, $result['rows'][0]['assignmentId']);
		$this->assertSame(8.0, (float)$result['rows'][0]['amount']);
		$this->assertSame(1, $result['summary']['assignments']);
	}

	/** Die Vorschau sagt es schon voraus: Betrag der Gruppe in der Zeile, Zuweisung geplant, nichts angelegt. */
	public function testVorschauZeigtDenBetragDerGruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);
		$this->assignments->expects($this->never())->method('create');

		$result = $this->service()->preview("Name;Start\nKatrin Brunner;01.02.2026\n");

		$this->assertSame(8.0, (float)$result['rows'][0]['amount']);
		$this->assertTrue($result['rows'][0]['willCreateAssignment']);
		$this->assertSame(1, $result['summary']['assignments']);
		$this->assertSame([], $this->inserted, 'Vorschau legt nichts an');
	}

	/** Mit mehreren Gruppen entscheidet die Spalte „Beitragsgruppe“: deren Betrag und deren Turnus gelten. */
	public function testStartOhneBetragNimmtBetragDerBenanntenGruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([
			$this->group(1, 'Vollmitglied', 500, 1500, 1),
			$this->group(2, 'Ermäßigt', 300, 400, 3),
		]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 2, 3, 400, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn($this->createdAssignment(32));

		$csv = "Name;E-Mail;Beitragsgruppe;Start\nKatrin Brunner;k.brunner@example.org;ermäßigt;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(32, $result['rows'][0]['assignmentId']);
		$this->assertSame(4.0, (float)$result['rows'][0]['amount']);
	}

	/** Mehrere Gruppen, keine Spalte: keine Gruppe auflösbar – das Mitglied entsteht, der Beitrag nicht, die Warnung sagt warum. */
	public function testStartOhneBetragUndMehrereGruppenOhneSpalteLegtKeinenBeitragAn(): void {
		$this->groupMapper->method('findAll')->willReturn([
			$this->group(1, 'Vollmitglied', 500, 1500, 1),
			$this->group(2, 'Ermäßigt', 300, 400, 3),
		]);
		$this->assignments->expects($this->never())->method('create');

		$result = $this->service()->import("Name;E-Mail;Start\nKatrin Brunner;k.brunner@example.org;01.02.2026\n", true);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertNotNull($result['rows'][0]['memberId'], 'Mitglied entsteht trotzdem');
		$this->assertNull($result['rows'][0]['assignmentId']);
		$this->assertNull($result['rows'][0]['amount']);
		$this->assertFalse($result['rows'][0]['willCreateAssignment']);
		$this->assertCount(1, $result['rows'][0]['warnings']);
		$this->assertStringContainsString('Keine Beitragsgruppe angegeben', $result['rows'][0]['warnings'][0]);
	}

	/** Eine Gruppe, die es nicht gibt, bleibt eine Warnung – auch ohne eigenen Betrag wird nicht auf eine andere ausgewichen. */
	public function testStartOhneBetragMitUnbekannterGruppeIstNurEineWarnung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);
		$this->assignments->expects($this->never())->method('create');

		$result = $this->service()->import("Name;Beitragsgruppe;Start\nKatrin Brunner;Gibtsnicht;01.02.2026\n", true);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertNull($result['rows'][0]['assignmentId']);
		$this->assertStringContainsString('Unbekannte Beitragsgruppe', $result['rows'][0]['warnings'][0]);
	}

	/** Gar keine Beitragsgruppe angelegt: kein Beitrag, dieselbe Warnung. */
	public function testStartOhneBetragUndOhneBeitragsgruppenLegtKeinenBeitragAn(): void {
		$this->assignments->expects($this->never())->method('create');

		$result = $this->service()->preview("Name;Start\nKatrin Brunner;01.02.2026\n");

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(0, $result['summary']['assignments']);
		$this->assertNotEmpty($result['rows'][0]['warnings']);
	}

	/** Reine Mandatszeile („nur IBAN“, kein Start): nie ungefragt ein Beitrag, auch wenn es genau eine Gruppe gibt. */
	public function testOhneStartdatumBekommtNieEinenBeitragAusDerGruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);
		$this->assignments->expects($this->never())->method('create');

		$csv = "Name;IBAN;Mandat am\nÜberweiser;DE02120300000000202051;15.01.2026\n";
		$result = $this->service()->preview($csv);

		$this->assertSame([], $result['rows'][0]['errors']);
		$this->assertSame([], $result['rows'][0]['warnings']);
		$this->assertNull($result['rows'][0]['amount']);
		$this->assertFalse($result['rows'][0]['willCreateAssignment']);
		$this->assertSame(0, $result['summary']['assignments']);
	}

	/** Ein Betrag in der Zeile geht dem der Gruppe immer vor. */
	public function testEigenerBetragGehtDemBetragDerGruppeVor(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 300, 800, 1)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 1, 400, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn($this->createdAssignment(33));

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nSonderfall;s@example.org;4,00;monatlich;01.02.2026\n";
		$this->service()->import($csv, true);
	}

	/** Eine Frequenz in der Zeile gilt weiter: nur der Betrag kommt von der Gruppe, der Turnus ist der der Zeile. */
	public function testStartMitFrequenzOhneBetragNimmtNurDenBetragDerGruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 12)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 3, 800, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn($this->createdAssignment(34));

		$csv = "Name;E-Mail;Frequenz;Start\nKatrin Brunner;k.brunner@example.org;vierteljährlich;01.02.2026\n";
		$this->service()->import($csv, true);
	}

	/** Eine beitragsfreie Gruppe (üblicher Betrag 0 €) ergibt eine Zuweisung über 0 € – kein Fehler, kein „kein Betrag“. */
	public function testStartOhneBetragInBeitragsfreierGruppeErgibtNullEuro(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(4, 'Ruhend', 0, 0, 12)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 4, 12, 0, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn($this->createdAssignment(35));

		$result = $this->service()->import("Name;E-Mail;Start\nTina Passiv;t@example.org;01.02.2026\n", true);

		$this->assertSame([], $result['rows'][0]['errors']);
		$this->assertSame(0.0, (float)$result['rows'][0]['amount']);
	}

	/** Die Vergangenheit-Regel gilt für den Betrag aus der Gruppe genauso wie für einen eingetragenen. */
	public function testStartInDerVergangenheitOhneBetragIstEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);
		$this->assignments->expects($this->never())->method('create');

		$result = $this->service('2026-01-01')->import("Name;Start\nKatrin Brunner;31.12.2025\n", true);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('Vergangenheit', $result['rows'][0]['errors'][0]);
		$this->assertSame([], $this->inserted);
	}

	/** Betrag ohne Startdatum bleibt ein Parser-Fehler – daran ändert die Gruppe nichts. */
	public function testBetragOhneStartdatumBleibtEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Vollmitglied', 500, 800, 1)]);

		$result = $this->service()->preview("Name;Betrag\nKatrin Brunner;8,00\n");

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('Startdatum', $result['rows'][0]['errors'][0]);
	}

	// --- Namensspalten, Stammdaten, Eintritt ---

	public function testVornameNachnameLandenGenauSoImMitglied(): void {
		$csv = "Vorname;Nachname\nAnna Maria;Beispiel Müller\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(1, $result['summary']['ok']);
		$member = $this->inserted[0];
		$this->assertSame(Member::TYPE_PERSON, $member->getMemberType());
		$this->assertSame('Anna Maria', $member->getFirstName());
		$this->assertSame('Beispiel Müller', $member->getLastName());
		$this->assertNull($member->getOrganizationName());
		$this->assertSame('Anna Maria Beispiel Müller', $result['rows'][0]['name'], 'zusammengesetzter Anzeigename');
		$this->assertSame(Member::TYPE_PERSON, $result['rows'][0]['memberType']);
	}

	public function testOrganisationsspalteErgibtEineOrganisation(): void {
		$csv = "Organisation;E-Mail\nMusikhaus Beispiel;info@example.org\n";
		$result = $this->service()->import($csv, true);

		$member = $this->inserted[0];
		$this->assertSame(Member::TYPE_ORGANIZATION, $member->getMemberType());
		$this->assertSame('Musikhaus Beispiel', $member->getOrganizationName());
		$this->assertNull($member->getFirstName());
		$this->assertNull($member->getLastName());
		$this->assertSame('Musikhaus Beispiel', $result['rows'][0]['name']);
		$this->assertSame(Member::TYPE_ORGANIZATION, $result['rows'][0]['memberType']);
	}

	/** Nur „Name": die zentrale Heuristik greift – auch die Rechtsform. */
	public function testNurNameMitRechtsformWirdEineOrganisation(): void {
		$csv = "Name\nMusikhaus Beispiel GmbH\nAnna Maria Beispiel\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(Member::TYPE_ORGANIZATION, $this->inserted[0]->getMemberType());
		$this->assertSame('Musikhaus Beispiel GmbH', $this->inserted[0]->getOrganizationName());
		$this->assertSame(Member::TYPE_PERSON, $this->inserted[1]->getMemberType());
		$this->assertSame('Anna', $this->inserted[1]->getFirstName());
		$this->assertSame('Maria Beispiel', $this->inserted[1]->getLastName());
		// Die Vorschau zeigt, wie die Heuristik entschieden hat, und die Eingabe unverändert.
		$this->assertSame('Musikhaus Beispiel GmbH', $result['rows'][0]['name']);
		$this->assertSame(Member::TYPE_ORGANIZATION, $result['rows'][0]['memberType']);
		$this->assertSame(Member::TYPE_PERSON, $result['rows'][1]['memberType']);
	}

	public function testStammdatenUndEintrittInDerVergangenheitLandenImMitglied(): void {
		$csv = "Name;Eintritt;Straße;PLZ;Ort;Telefon\nKatrin Brunner;01.05.2019;Musterweg 12;12345;Musterstadt;0123 456789\n";
		$this->service('2026-10-09')->import($csv, true);

		$member = $this->inserted[0];
		$this->assertSame('2019-05-01', $member->getJoinedAt());
		$this->assertSame('Musterweg 12', $member->getStreet());
		$this->assertSame('12345', $member->getPostalCode());
		$this->assertSame('Musterstadt', $member->getCity());
		$this->assertSame('0123 456789', $member->getPhone());
	}

	public function testGeburtsdatumNurBeiPersonenUndNichtInDerZukunft(): void {
		$csv = "Vorname;Nachname;Organisation;Geburtsdatum\nAnna;Muster;;24.08.1987\n;;Musikhaus;24.08.1987\n";
		$this->service('2026-10-09')->import($csv, true);
		$this->assertSame('1987-08-24', $this->inserted[0]->getBirthDate());
		$this->assertNull($this->inserted[1]->getBirthDate());

		$rows = $this->service('2026-10-09')->preview("Name;Geburtstag\nAnna Muster;10.10.2026\nBen Muster;31.02.1990\n")['rows'];
		$this->assertStringContainsString('nicht in der Zukunft', implode(' ', $rows[0]['errors']));
		$this->assertStringContainsString('Unlesbares Geburtsdatum', implode(' ', $rows[1]['errors']));
	}

	public function testOhneEintrittGiltDerImporttag(): void {
		$this->service('2026-10-09')->import("Name\nKatrin Brunner\n", true);

		$this->assertSame('2026-10-09', $this->inserted[0]->getJoinedAt());
		$this->assertNull($this->inserted[0]->getStreet());
		$this->assertNull($this->inserted[0]->getPhone());
	}

	public function testUngueltigerEintrittLegtNichtsAnUndStehtInDerVorschau(): void {
		$result = $this->service()->preview("Name;Eintritt\nKatrin Brunner;31.02.2019\n");

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('Unlesbares Eintrittsdatum', implode(' ', $result['rows'][0]['errors']));
	}

	public function testStrukturierterNameSchlaegtNextcloudAnzeigenameBeiVerknuepftemKonto(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('Anna Maria Beispiel');
		$user->method('getEMailAddress')->willReturn('anna@example.org');
		$this->userManager->method('get')->willReturn($user);

		$this->service()->import("Konto;Vorname;Nachname\nanna;Anna Maria;Beispiel\n", true);

		$member = $this->inserted[0];
		$this->assertSame('Anna Maria', $member->getFirstName());
		$this->assertSame('Beispiel', $member->getLastName());
		$this->assertSame('anna', $member->getNcUserId());
		$this->assertSame('anna@example.org', $member->getEmail());
	}

	public function testNachnameMitRechtsformOhneVornameWarntVorFalscherPerson(): void {
		$result = $this->service()->preview("Vorname;Nachname\n;Musikhaus Beispiel GmbH\n");

		$row = $result['rows'][0];
		$this->assertSame([], $row['errors']);
		$this->assertSame(Member::TYPE_PERSON, $row['memberType']);
		$this->assertCount(1, $row['warnings']);
		$this->assertStringContainsString('Rechtsform', $row['warnings'][0]);
		$this->assertStringContainsString('Organisation', $row['warnings'][0]);
	}

	// --- Was der Prüflauf schon meldet ---

	public function testStartInDerVergangenheitIstSchonInDerVorschauEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nKatrin Brunner;k@example.org;5,00;monatlich;31.12.2025\n";
		$result = $this->service('2026-01-01')->preview($csv);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertSame(0, $result['summary']['ok']);
		$this->assertStringContainsString('31.12.2025', $result['rows'][0]['errors'][0]);
		$this->assertStringContainsString('Vergangenheit', $result['rows'][0]['errors'][0]);
	}

	/** Heute ist zulässig (wie bei AssignmentService::assertNotInPast) – die Grenze ist „vor heute". */
	public function testStartHeuteIstZulaessig(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nKatrin Brunner;k@example.org;5,00;monatlich;01.01.2026\n";
		$result = $this->service('2026-01-01')->preview($csv);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame([], $result['rows'][0]['errors']);
	}

	/** Dieselbe Zeile, die die Vorschau beanstandet, legt auch beim Anlegen nichts an (keine halbe Zeile). */
	public function testVergangenerStartLegtBeimImportNichtsAn(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);
		$this->assignments->expects($this->never())->method('create');

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nKatrin Brunner;k@example.org;5,00;monatlich;31.12.2025\n";
		$result = $this->service('2026-01-01')->import($csv, true);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertSame([], $this->inserted);
	}

	/** Ohne auflösbare Beitragsgruppe entsteht keine Zuweisung – dann beißt auch das Startdatum nicht (nur die bekannte Gruppen-Warnung). */
	public function testVergangenerStartOhneAufloesbareGruppeBleibtEineWarnung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'A'), $this->group(2, 'B')]);

		$csv = "Name;Beitragsgruppe;Betrag;Frequenz;Start\nKatrin Brunner;Unbekannt;5,00;monatlich;31.12.2025\n";
		$result = $this->service('2026-01-01')->preview($csv);

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertNotEmpty($result['rows'][0]['warnings']);
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function ungueltigeIbans(): array {
		return [
			'zu kurz' => ['DE12'],
			'ohne Länderkürzel' => ['0212030000000020205112'],
			'Sonderzeichen' => ['DE02-1203-0000-0000-2020-51!'],
			'Text' => ['keine iban'],
		];
	}

	/**
	 * @dataProvider ungueltigeIbans
	 */
	public function testUngueltigeIbanFormIstSchonInDerVorschauEinFehler(string $iban): void {
		$this->mandates->expects($this->never())->method('createPaper');

		$csv = "Name;IBAN;Mandat am\nKatrin Brunner;{$iban};15.01.2026\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertSame(0, $result['summary']['mandates']);
		$this->assertStringContainsString('nicht nach einer IBAN', $result['rows'][0]['errors'][0]);
	}

	/**
	 * Issue #407: ein Konto außerhalb des EWR braucht eine BIC. Das Anlegen
	 * (MandateService) lehnt die Zeile sonst ab – die Vorschau sagt es vorher.
	 */
	public function testSchweizerIbanOhneBicIstSchonInDerVorschauEinFehler(): void {
		$this->mandates->expects($this->never())->method('createPaper');

		$result = $this->service()->preview("Name;IBAN;Mandat am\nHeidi Muster;CH93 0076 2011 6238 5295 7;15.01.2026\n");

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertSame(0, $result['summary']['mandates']);
		$this->assertStringContainsString('außerhalb des EWR', $result['rows'][0]['errors'][0]);
	}

	public function testSchweizerIbanMitBicUndEwrIbanOhneBicSindZulaessig(): void {
		$result = $this->service()->preview("Name;IBAN;BIC;Mandat am\nHeidi Muster;CH9300762011623852957;UBSWCHZH80A;15.01.2026\nOla Nordmann;NO9386011117947;;15.01.2026\n");

		$this->assertSame(2, $result['summary']['ok']);
		$this->assertSame(2, $result['summary']['mandates']);
	}

	/** Die Prüfsumme wird nirgends geprüft, nur die Form – eine formal gültige IBAN passiert. */
	public function testFormalGueltigeIbanMitFalscherPruefsummeBleibtZulaessig(): void {
		$result = $this->service()->preview("Name;IBAN;Mandat am\nKatrin Brunner;DE00123456780000000000;15.01.2026\n");

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['mandates']);
	}

	/**
	 * Eine Datei, deren einzige IBAN-Zeile wegen der Form scheitert, legt kein
	 * Mandat an – dann darf der Import auch nicht die Bestätigung dafür
	 * verlangen (die Checkbox erscheint in der Vorschau nur bei Mandaten > 0).
	 */
	public function testBestaetigungWirdNurFuerTatsaechlichAngelegteMandateVerlangt(): void {
		$csv = "Name;IBAN;Mandat am\nKaputt;DE12;15.01.2026\nKatrin Brunner;;\n";
		$result = $this->service()->import($csv, false);

		$this->assertNull($result['error']);
		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['failed']);
	}

	public function testDoppelteMitgliedsnummerInDerDateiIstSchonInDerVorschauSichtbar(): void {
		$csv = "Name;Mitgliedsnummer\nAnna Beispiel;0815\nBen Muster;0816\nCara Test;0815\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(2, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['skipped']);
		$this->assertFalse($result['rows'][0]['skipped']);
		$this->assertTrue($result['rows'][2]['skipped']);
		$this->assertStringContainsString('Zeile 2', (string)$result['rows'][2]['skipReason']);
		$this->assertStringContainsString('Mitgliedsnummer', (string)$result['rows'][2]['skipReason']);
	}

	/** Beim Anlegen ergibt sich dasselbe: die erste Zeile entsteht, die doppelte wird übersprungen. */
	public function testDoppelteMitgliedsnummerInDerDateiLegtNurDieErsteZeileAn(): void {
		$csv = "Name;Mitgliedsnummer\nAnna Beispiel;0815\nCara Test;0815\n";
		$result = $this->service()->import($csv, true);

		$this->assertCount(1, $this->inserted);
		$this->assertSame('Anna', $this->inserted[0]->getFirstName());
		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['skipped']);
	}

	/** Eine fehlerhafte erste Zeile belegt ihre Nummer nicht – die zweite mit derselben Nummer wird angelegt. */
	public function testFehlerhafteZeileBelegtKeineMitgliedsnummer(): void {
		$csv = "Name;Mitgliedsnummer;E-Mail\nAnna Beispiel;0815;keine-adresse\nCara Test;0815;\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(0, $result['summary']['skipped']);
	}

	public function testDoppeltesNextcloudKontoInDerDateiWirdUebersprungen(): void {
		$result = $this->service()->preview("Konto\nanna\nben\nanna\n");

		$this->assertSame(2, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['skipped']);
		$this->assertStringContainsString('Zeile 2', (string)$result['rows'][2]['skipReason']);
	}

	public function testOhneMailAberMitIbanUndBeitragWarntDieVorschauVorUeberweisung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Name;IBAN;Mandat am;Betrag;Frequenz;Start\nKatrin Brunner;DE02120300000000202051;15.01.2026;5,00;monatlich;01.02.2026\n";
		$row = $this->service()->preview($csv)['rows'][0];

		$this->assertSame([], $row['errors'], 'nur eine Warnung, kein Fehler');
		$this->assertCount(1, $row['warnings']);
		$this->assertStringContainsString('Überweisung statt Lastschrift', $row['warnings'][0]);
	}

	public function testMitMailKeineUeberweisungsWarnung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Name;E-Mail;IBAN;Mandat am;Betrag;Frequenz;Start\nKatrin Brunner;k@example.org;DE02120300000000202051;15.01.2026;5,00;monatlich;01.02.2026\n";
		$this->assertSame([], $this->service()->preview($csv)['rows'][0]['warnings']);
	}

	/** Ohne Mail und ohne IBAN ist Überweisung der Normalfall (Barzahler) – dort wäre eine Warnung Rauschen. */
	public function testOhneMailUndOhneIbanKeineWarnung(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Name;Betrag;Frequenz;Start\nKatrin Brunner;5,00;monatlich;01.02.2026\n";
		$this->assertSame([], $this->service()->preview($csv)['rows'][0]['warnings']);
	}

	/** Ohne Beitrag entsteht keine Zuweisung und damit keine Zahlungsart. */
	public function testMandatOhneBeitragUndOhneMailKeineUeberweisungsWarnung(): void {
		$csv = "Name;IBAN;Mandat am\nKatrin Brunner;DE02120300000000202051;15.01.2026\n";
		$this->assertSame([], $this->service()->preview($csv)['rows'][0]['warnings']);
	}

	/** Bei einem verknüpften Konto zählt die Mailadresse aus dessen Kontodaten (siehe createRow()). */
	public function testMailAusDemNextcloudKontoVermeidetDieUeberweisungsWarnung(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('Katrin Brunner');
		$user->method('getEMailAddress')->willReturn('k@example.org');
		$this->userManager->method('get')->willReturn($user);
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);

		$csv = "Konto;IBAN;Mandat am;Betrag;Frequenz;Start\nk.brunner;DE02120300000000202051;15.01.2026;5,00;monatlich;01.02.2026\n";
		$this->assertSame([], $this->service()->preview($csv)['rows'][0]['warnings']);
	}

	/** Die Vorschau sagt voraus, was beim Anlegen passiert: ohne Mail landet die Zuweisung auf Überweisung. */
	public function testDieVorschauWarnungStimmtMitDerTatsaechlichenZahlungsartUeberein(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);
		$this->mandates->method('createPaper')->willReturn((function () {
			$m = new Mandate();
			$m->setId(1);
			return $m;
		})());
		$this->mandates->method('activatePaper')->willReturn((function () {
			$m = new Mandate();
			$m->setId(1);
			$m->setStatus(Mandate::STATUS_ACTIVE);
			return $m;
		})());
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 1, 500, Assignment::PAYMENT_METHOD_TRANSFER, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn((function () {
				$a = new Assignment();
				$a->setId(3);
				return $a;
			})());

		$csv = "Name;IBAN;Mandat am;Betrag;Frequenz;Start\nKatrin Brunner;DE02120300000000202051;15.01.2026;5,00;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(3, $result['rows'][0]['assignmentId']);
		$this->assertStringContainsString('Überweisung', $result['rows'][0]['warnings'][0]);
	}

	public function testOrganisationMitVornameNachnameZeigtDenHinweisDesParsers(): void {
		$result = $this->service()->preview("Organisation;Vorname;Nachname\nMusikhaus;Anna;Beispiel\n");

		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['warnings']);
	}

	/** Vereinswährung (#202): ohne Euro keine SEPA-Mandate – die Zeile mit IBAN scheitert schon in der Vorschau. */
	public function testOhneEuroIstEineIbanZeileEinFehler(): void {
		$this->currencyCode = 'CHF';
		$this->mandates->expects($this->never())->method('createPaper');

		$csv = "Name;IBAN;Mandat am\nKatrin Brunner;DE02120300000000202051;15.01.2026\n";
		$result = $this->service()->preview($csv);

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('nur in Euro', $result['rows'][0]['errors'][0]);
	}

	/** Ohne Euro landet auch eine Zeile mit Mail auf Überweisung. */
	public function testOhneEuroLandetDieZeileMitMailAufUeberweisung(): void {
		$this->currencyCode = 'CHF';
		$this->groupMapper->method('findAll')->willReturn([$this->group(1, 'Chormitglieder')]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 1, 500, Assignment::PAYMENT_METHOD_TRANSFER, '2026-02-01', null, null, null, $this->anything(), $this->anything())
			->willReturn((function () {
				$a = new Assignment();
				$a->setId(7);
				return $a;
			})());

		$csv = "Name;E-Mail;Betrag;Frequenz;Start\nKatrin Brunner;k@example.org;5,00;monatlich;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame(7, $result['rows'][0]['assignmentId']);
	}

	// --- Gruppen mit Jahresbetrag (Issue #270): die Spalte „Betrag“ ist dort der Jahresbetrag ---

	private function annualGroup(int $id, string $name, int $minAnnualCents, int $defaultAnnualCents): ContributionGroup {
		$group = $this->group($id, $name, (int)round($minAnnualCents / 12), (int)round($defaultAnnualCents / 12));
		$group->setAmountBasis(ContributionGroup::BASIS_YEAR);
		$group->setMinAnnualAmountCents($minAnnualCents);
		$group->setDefaultAnnualAmountCents($defaultAnnualCents);
		$group->setAllowedIntervalsArray([12]);
		return $group;
	}

	public function testBetragEinerJahresgruppeWirdAlsJahresbetragAngelegt(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->annualGroup(1, 'Fördermitglied', 2500, 5000)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 12, 0, Assignment::PAYMENT_METHOD_DIRECT_DEBIT, '2026-02-01', null, null, null, $this->anything(), $this->anything(), null, 7000, null)
			->willReturn($this->createdAssignment(41));

		$csv = "Name;E-Mail;Betrag;Start\nKatrin Brunner;k@example.org;70,00;01.02.2026\n";
		$result = $this->service()->import($csv, true);

		$this->assertSame([], $result['rows'][0]['errors']);
		$this->assertSame(41, $result['rows'][0]['assignmentId']);
	}

	public function testStartOhneBetragNimmtDenJahresbetragDerJahresgruppe(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->annualGroup(1, 'Fördermitglied', 2500, 5000)]);
		$this->assignments->expects($this->once())->method('create')
			->with($this->anything(), 1, 12, 0, $this->anything(), '2026-02-01', null, null, null, $this->anything(), $this->anything(), null, 5000, null)
			->willReturn($this->createdAssignment(42));

		$result = $this->service()->import("Name;E-Mail;Start\nKatrin Brunner;k@example.org;01.02.2026\n", true);

		$this->assertSame(50.0, (float)$result['rows'][0]['amount']);
	}

	public function testBetragUnterDerJahresUntergrenzeIstSchonInDerVorschauEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->annualGroup(1, 'Fördermitglied', 2500, 5000)]);

		// 20 € lägen als Monatsbetrag weit über der gerundeten Monats-Untergrenze von 2,08 €.
		$result = $this->service()->preview("Name;Betrag;Start\nKatrin Brunner;20,00;01.02.2026\n");

		$this->assertSame(1, $result['summary']['failed']);
		$this->assertStringContainsString('Jahresbeitrag darf die Untergrenze von 25,00 €', $result['rows'][0]['errors'][0]);
	}

	public function testMonatlicheFrequenzIstBeiEinerJahresgruppeEinFehler(): void {
		$this->groupMapper->method('findAll')->willReturn([$this->annualGroup(1, 'Fördermitglied', 2500, 5000)]);

		$result = $this->service()->preview("Name;Betrag;Frequenz;Start\nKatrin Brunner;70,00;monatlich;01.02.2026\n");

		$this->assertStringContainsString('Turnus', $result['rows'][0]['errors'][0]);
	}

	/** Zusatzfelder (#320): Werte landen am Mitglied, ein unpassender Wert ist ein Zeilenfehler. */
	public function testZusatzfelderWerdenEingelesen(): void {
		$field = new MemberField();
		$field->setId(4);
		$field->setName('Status');
		$field->setType(MemberField::TYPE_SELECT);
		$field->setOptionLabels([1 => 'aktiv', 2 => 'passiv']);
		$mapper = $this->createMock(MemberFieldMapper::class);
		$mapper->method('findAll')->willReturn([$field]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$fields = new MemberFieldService($mapper, $this->memberMapper, $this->createMock(TransactionRunner::class), $this->createMock(AuditService::class), $l10n);

		$service = $this->service(memberFields: $fields);
		$result = $service->import("Name;Status\nAnna Muster;Passiv\nBen Muster;\nCleo Muster;weg\n");

		$this->assertSame(2, $result['summary']['ok']);
		$this->assertSame(['Unbekannte Auswahl für „Status“: weg'], $result['rows'][2]['errors']);
		$this->assertSame([4 => 2], $this->inserted[0]->customFieldValues());
		$this->assertNull($this->inserted[1]->getCustomValues());

		// Pflichtfeld: eine Lücke ist nur ein Hinweis, auch wenn die ganze Spalte fehlt; ein falscher Wert bleibt ein Fehler.
		$field->setMandatory(1);
		$result = $service->import("Name;Status\nDora Muster;aktiv\nEmil Muster;\nFinn Muster;weg\n");
		$this->assertSame(['ok' => 2, 'failed' => 1, 'incomplete' => 1], array_intersect_key($result['summary'], ['ok' => 1, 'failed' => 1, 'incomplete' => 1]));
		$this->assertSame([], $result['rows'][0]['warnings']);
		$this->assertSame(['Angabe fehlt: Status'], $result['rows'][1]['warnings']);
		$result = $service->import("Name\nGerd Muster\n");
		$this->assertSame(1, $result['summary']['ok']);
		$this->assertSame(1, $result['summary']['incomplete']);
	}
}
