<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\DebitItemMapper;
use OCA\Vereinsbuchhaltung\Db\DunningNotice;
use OCA\Vereinsbuchhaltung\Db\DunningNoticeMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPause;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\ClaimGenerationService;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleSettings;
use OCA\Vereinsbuchhaltung\Service\ContributionYearService;
use OCA\Vereinsbuchhaltung\Service\DirectDebitEligibilityResolver;
use OCA\Vereinsbuchhaltung\Service\DueDateScheduleService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Periodische Forderungserzeugung (Spec §2.2/§3.3/§3.5, Issue #70) – siehe
 * Klassendoc von {@see ClaimGenerationService}: Generierungshorizont
 * (Vorwarnfenster), Prorata an beiden Enden, Mandatsprüfung nur bei
 * `direct_debit`, Nachzügler-Regel, Idempotenz.
 *
 * {@see DirectDebitEligibilityResolver} ist `final` und deshalb nicht direkt
 * doppelbar - hier stattdessen echt instanziiert, gegen dieselbe gemockte
 * {@see AssignmentMapper} plus eine gemockte {@see MandateMapper}
 * ({@see setMandateActive()} steuert, ob das Mitglied ein einzugsfähiges
 * Mandat hat).
 */
class ClaimGenerationServiceTest extends TestCase {

	private AssignmentMapper&MockObject $assignments;
	private OpenItemMapper&MockObject $openItems;
	private ContributionGroupMapper&MockObject $groups;
	private MemberMapper&MockObject $members;
	private MandateMapper&MockObject $mandates;
	private DebitItemMapper&MockObject $debitItems;
	private DunningNoticeMapper&MockObject $dunningNotices;
	/** @var OpenItem[] */
	private array $store = [];
	/** @var list<MemberPause> */
	private array $pauses = [];
	/** @var array<string,string> simulierter appconfig-Speicher, fuer Terminplan/Lead-Days */
	private array $configStore = [];

	protected function setUp(): void {
		$this->store = [];
		$this->configStore = [];
		$this->assignments = $this->createMock(AssignmentMapper::class);
		$this->openItems = $this->createMock(OpenItemMapper::class);
		$this->groups = $this->createMock(ContributionGroupMapper::class);
		$this->members = $this->createMock(MemberMapper::class);
		$this->mandates = $this->createMock(MandateMapper::class);
		$this->debitItems = $this->createMock(DebitItemMapper::class);
		$this->dunningNotices = $this->createMock(DunningNoticeMapper::class);
		$this->members->method('displayNameOr')->willReturn('Max Mustermann');

		$this->openItems->method('findByAssignment')->willReturnCallback(
			fn (int $id) => array_values(array_filter($this->store, static fn (OpenItem $i) => $i->getAssignmentId() === $id)),
		);
		$this->openItems->method('insert')->willReturnCallback(function (OpenItem $item): OpenItem {
			$item->setId(count($this->store) + 1);
			$this->store[] = $item;
			return $item;
		});
		$this->openItems->method('update')->willReturnArgument(0);
		$this->openItems->method('delete')->willReturnCallback(function (OpenItem $item): OpenItem {
			$this->store = array_values(array_filter($this->store, static fn (OpenItem $i): bool => $i !== $item));
			return $item;
		});
	}

	/** Ob das Testmitglied ein einzugsfähiges (aktives) Mandat hat. */
	private function setMandateActive(bool $active): void {
		if (!$active) {
			$this->mandates->method('findLiveByMember')->willReturn([]);
			return;
		}
		$mandate = new Mandate();
		$mandate->setStatus(Mandate::STATUS_ACTIVE);
		$this->mandates->method('findLiveByMember')->willReturn([$mandate]);
	}

	private function config(): IAppConfig&MockObject {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => array_key_exists($key, $this->configStore) ? $this->configStore[$key] : $default,
		);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->configStore[$key] = $value;
			return true;
		});
		return $config;
	}

	private function service(string $today): ClaimGenerationService {
		$config = $this->config();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime($today));

		return new ClaimGenerationService(
			$this->assignments,
			$this->openItems,
			$this->groups,
			$this->members,
			new DirectDebitEligibilityResolver($this->assignments, $this->mandates),
			new ContributionYearService($config, ClubClockStub::system()),
			new DueDateScheduleService($config, new ContributionYearService($config, ClubClockStub::system()), $l10n),
			new ContributionCycleSettings($config),
			$this->debitItems,
			$this->dunningNotices,
			$time,
			null,
			null,
			$this->pauseMapper(),
		);
	}

	private function pauseMapper(): MemberPauseMapper {
		$mapper = $this->createMock(MemberPauseMapper::class);
		$mapper->method('findAll')->willReturnCallback(fn (): array => $this->pauses);
		$mapper->method('findByMember')->willReturnCallback(fn (int $id): array => array_values(array_filter($this->pauses, static fn (MemberPause $p): bool => $p->getMemberId() === $id)));
		return $mapper;
	}

	private function pause(string $start, ?string $end): MemberPause {
		$pause = new MemberPause();
		$pause->setMemberId(7);
		$pause->setStartMonth($start);
		$pause->setEndMonth($end);
		return $this->pauses[] = $pause;
	}

	/** @return list<array{string, string, int}> Zeitraum und Betrag der erzeugten Forderungen */
	private function periods(): array {
		return array_map(static fn (OpenItem $i): array => [$i->getPeriodStart(), $i->getPeriodEnd(), $i->getAmountCents()], $this->store);
	}

	private function generateDaily(string $from, string $to): void {
		for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
			$this->service($day->format('Y-m-d'))->generateDue();
		}
	}

	public function testPauseTeiltDasJahrUndBerechnetNurDieZahlendenMonate(): void {
		$this->pause('2026-04', '2026-06');
		$this->stubSelection($this->assignment());
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->generateDaily('2025-12-01', '2026-12-31');

		$this->assertSame([
			['2026-01-01', '2026-03-31', 3000],
			['2026-07-01', '2026-12-31', 6000],
			['2027-01-01', '2027-12-31', 12000],
		], $this->periods());
	}

	public function testOffenePauseErzeugtNichtsUndLaeuftNachDemEndeWeiter(): void {
		$pause = $this->pause('2026-04', null);
		$this->stubSelection($this->assignment(intervalMonths: 1));
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->generateDaily('2026-01-01', '2026-08-10');
		$this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01'], array_column($this->periods(), 0));

		$pause->setEndMonth('2026-08');
		$this->generateDaily('2026-08-11', '2026-09-30');
		$this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01', '2026-09-01', '2026-10-01'], array_column($this->periods(), 0));
	}

	public function testNachtraeglichePauseKuerztDieNochNichtAngekuendigteForderung(): void {
		$this->stubSelection($this->assignment(paymentMethod: Assignment::PAYMENT_METHOD_TRANSFER));
		$this->assignments->method('findByMember')->willReturn([$this->assignment(paymentMethod: Assignment::PAYMENT_METHOD_TRANSFER)]);
		$this->groups->method('find')->willReturn($this->group());
		$this->service('2025-12-14')->generateDue();
		$this->assertSame([['2026-01-01', '2026-12-31', 12000]], $this->periods());

		$this->pause('2026-05', null);
		$this->service('2025-12-15')->applyPauses(7);

		$this->assertSame([['2026-01-01', '2026-04-30', 4000]], $this->periods());
	}

	public function testAngekuendigteForderungBleibtTrotzPause(): void {
		$this->stubSelection($this->assignment());
		$this->assignments->method('findByMember')->willReturn([$this->assignment()]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);
		$this->service('2025-12-14')->generateDue();
		$this->store[0]->setPrenotifiedAt('2025-12-15T08:00:00+00:00');

		$this->pause('2026-05', null);
		$this->service('2025-12-16')->applyPauses(7);

		$this->assertSame([['2026-01-01', '2026-12-31', 12000]], $this->periods());
	}

	public function testZurueckgenommenePauseStelltDenVollenZeitraumWiederHer(): void {
		$assignment = $this->assignment(paymentMethod: Assignment::PAYMENT_METHOD_TRANSFER);
		$this->stubSelection($assignment);
		$this->assignments->method('findByMember')->willReturn([$assignment]);
		$this->groups->method('find')->willReturn($this->group());
		$pause = $this->pause('2026-05', null);
		$this->service('2025-12-14')->generateDue();
		$this->assertSame([['2026-01-01', '2026-04-30', 4000]], $this->periods());

		$pause->setEndMonth('2026-04');
		$this->service('2025-12-15')->applyPauses(7);

		$this->assertSame([['2026-01-01', '2026-12-31', 12000]], $this->periods());
	}

	private function assignment(
		int $id = 1,
		int $memberId = 7,
		int $intervalMonths = 12,
		int $monthlyAmountCents = 1000,
		string $paymentMethod = Assignment::PAYMENT_METHOD_DIRECT_DEBIT,
		string $validFrom = '2026-01-01',
		?string $validTo = null,
	): Assignment {
		$a = new Assignment();
		$a->setId($id);
		$a->setMemberId($memberId);
		$a->setGroupId(1);
		$a->setIntervalMonths($intervalMonths);
		$a->setMonthlyAmountCents($monthlyAmountCents);
		$a->setPaymentMethod($paymentMethod);
		$a->setValidFrom($validFrom);
		$a->setValidTo($validTo);
		return $a;
	}

	private function group(): ContributionGroup {
		$g = new ContributionGroup();
		$g->setId(1);
		$g->setName('Basisbeitrag');
		return $g;
	}

	/**
	 * Eine kaputte Zuweisung (hier: ein Betrag, der beim Rechnen überläuft)
	 * darf den Lauf nicht für alle Mitglieder danach beenden.
	 */
	public function testEineKaputteZuweisungHaeltDieAnderenNichtAuf(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([
			$this->assignment(1, 7, 12, PHP_INT_MAX),
			$this->assignment(2, 8),
		]);
		$this->groups->method('find')->with(1)->willReturn($this->group());
		$this->setMandateActive(true);

		$result = $this->service('2025-12-14')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 1], $result);
		$this->assertSame([2], array_map(static fn (OpenItem $i): int => $i->getAssignmentId(), $this->store));
		$this->assertSame('[1]', $this->configStore['contribution_cycle_failed_assignments']);
	}

	/** Läuft der nächste Tag wieder durch, verschwindet die Aufgabe von selbst. */
	public function testFehlerlisteLeertSichBeimNaechstenSauberenLauf(): void {
		$this->configStore['contribution_cycle_failed_assignments'] = '[1]';
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment()]);
		$this->groups->method('find')->with(1)->willReturn($this->group());
		$this->setMandateActive(true);

		$result = $this->service('2025-12-14')->generateDue();

		$this->assertSame(0, $result['failed']);
		$this->assertSame('[]', $this->configStore['contribution_cycle_failed_assignments']);
	}

	public function testErzeugtDieErstePeriodeInnerhalbDesVorwarnfensters(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment()]);
		$this->groups->method('find')->with(1)->willReturn($this->group());
		$this->setMandateActive(true);

		// heute + 21 Tage (Standard-Vorwarnfenster) >= 2026-01-01, UND genug
		// Puffer vor der 14-Tage-Vorlauffrist (sonst griffe die
		// Nachzuegler-Regel schon hier, siehe eigener Test dafuer).
		$result = $this->service('2025-12-14')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $result);
		$this->assertCount(1, $this->store);
		$claim = $this->store[0];
		$this->assertSame(12000, $claim->getAmountCents());
		$this->assertSame('2026-01-01', $claim->getDueDate());
		$this->assertSame('2026-01-01', $claim->getPeriodStart());
		$this->assertSame('2026-12-31', $claim->getPeriodEnd());
		$this->assertSame(OpenItem::TYPE_CONTRIBUTION, $claim->getType());
	}

	public function testBeitragsfreieZuweisungHaeltDiePeriodeAlsErledigtenNulleintragFestOhneMandat(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment(monthlyAmountCents: 0)]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(false); // beitragsfrei: nichts einzuziehen, also auch kein Mandat nötig

		$result = $this->service('2025-12-14')->generateDue();

		// Keine Forderung, kein Störfall – nur der Vermerk, wie weit der Lauf ist.
		$this->assertSame(['created' => 0, 'blocked' => 0, 'failed' => 0], $result);
		$this->assertCount(1, $this->store);
		$free = $this->store[0];
		$this->assertSame(0, $free->getAmountCents());
		$this->assertSame('waived', $free->getStatus());
		$this->assertNotNull($free->getSettledAt());
		$this->assertNull($free->getPrenotifiedAt());
		$this->assertSame('2026-01-01', $free->getPeriodStart());
		$this->assertSame('2026-12-31', $free->getPeriodEnd());
	}

	public function testEineSpaetereBetragserhoehungFordertBeitragsfreiePeriodenNichtRueckwirkendNach(): void {
		$assignment = $this->assignment(monthlyAmountCents: 0);
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$assignment]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->service('2025-12-14')->generateDue(); // 2026: beitragsfrei, nur vermerkt
		$assignment->setMonthlyAmountCents(1000);   // später auf 10 € je Monat angehoben
		$result = $this->service('2026-12-12')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $result);
		$this->assertCount(2, $this->store);
		// Berechnet wird erst die Periode NACH der beitragsfreien – 2026 bleibt 0 €.
		$this->assertSame(0, $this->store[0]->getAmountCents());
		$claim = $this->store[1];
		$this->assertSame('2027-01-01', $claim->getPeriodStart());
		$this->assertSame(12000, $claim->getAmountCents());
		$this->assertSame('open', $claim->getStatus());
	}

	public function testErzeugtNichtsAusserhalbDesVorwarnfensters(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment()]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$result = $this->service('2025-11-01')->generateDue();

		$this->assertSame(['created' => 0, 'blocked' => 0, 'failed' => 0], $result);
		$this->assertCount(0, $this->store);
	}

	public function testProrataAnBeidenEndenBeiBeitrittMittenInDerPeriode(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment(validFrom: '2026-03-15')]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		// Anker fuer den Termin ist jetzt der Beitritt (15.3.), nicht der 1.1.
		// Puffer wie im ersten Test: genug Abstand zur 14-Tage-Vorlauffrist.
		$result = $this->service('2026-02-25')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $result);
		$claim = $this->store[0];
		// Maerz bis Dezember = 10 volle Monate.
		$this->assertSame(10000, $claim->getAmountCents());
		$this->assertSame('2026-03-15', $claim->getPeriodStart());
		$this->assertSame('2026-12-31', $claim->getPeriodEnd());
		$this->assertSame('2026-03-15', $claim->getDueDate());
	}

	public function testProrataAmEndeWennDieZuweisungMittenInDerPeriodeEndet(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment(intervalMonths: 12, validFrom: '2026-01-01', validTo: '2026-06-30')]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$result = $this->service('2025-12-14')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $result);
		$claim = $this->store[0];
		// Januar bis Juni = 6 volle Monate, nicht die vollen 12.
		$this->assertSame(6000, $claim->getAmountCents());
		$this->assertSame('2026-06-30', $claim->getPeriodEnd());
	}

	/** Gruppe mit Jahresbetrag (Issue #270). */
	private function annualGroup(bool $prorate): ContributionGroup {
		$g = $this->group();
		$g->setAmountBasis(ContributionGroup::BASIS_YEAR);
		$g->setProrate($prorate);
		return $g;
	}

	/** Zuweisung über 50 €/Jahr; der Monatswert 417 ist nur der gerundete Hilfswert. */
	private function annualAssignment(string $validFrom = '2026-01-01', ?string $validTo = null): Assignment {
		$a = $this->assignment(monthlyAmountCents: 417, validFrom: $validFrom, validTo: $validTo);
		$a->setAnnualAmountCents(5000);
		return $a;
	}

	public function testJahresbetragErgibtImVollenJahrExaktDenJahresbetrag(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->annualAssignment()]);
		$this->groups->method('find')->willReturn($this->annualGroup(true));
		$this->setMandateActive(true);

		$this->service('2025-12-14')->generateDue();

		// Nicht 12 × 4,17 € = 50,04 €.
		$this->assertSame(5000, $this->store[0]->getAmountCents());
	}

	public function testJahresbetragWirdBeiBeitrittImJahrAnteiligGerundet(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->annualAssignment('2026-06-01')]);
		$this->groups->method('find')->willReturn($this->annualGroup(true));
		$this->setMandateActive(true);

		$this->service('2026-05-14')->generateDue();

		// Juni bis Dezember = 7 Monate: 50 € × 7 ÷ 12 = 29,17 €.
		$this->assertSame(2917, $this->store[0]->getAmountCents());
	}

	public function testJahresbetragOhneAnteiligeBerechnungBleibtBeiBeitrittImJahrVoll(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->annualAssignment('2026-06-01')]);
		$this->groups->method('find')->willReturn($this->annualGroup(false));
		$this->setMandateActive(true);

		$this->service('2026-05-14')->generateDue();

		$this->assertSame(5000, $this->store[0]->getAmountCents());
		$this->assertSame('2026-06-01', $this->store[0]->getPeriodStart());
	}

	public function testJahresbetragWirdBeiAustrittImJahrAnteiligBerechnet(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->annualAssignment('2026-01-01', '2026-06-30')]);
		$this->groups->method('find')->willReturn($this->annualGroup(true));
		$this->setMandateActive(true);

		$this->service('2025-12-14')->generateDue();

		$this->assertSame(2500, $this->store[0]->getAmountCents());
	}

	public function testKeineWeiterePeriodeNachEndeDerZuweisung(): void {
		// Turnus 1 (monatlich), Zuweisung endet nach der ersten Periode.
		$assignment = $this->assignment(intervalMonths: 1, validFrom: '2026-01-01', validTo: '2026-01-31');
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$assignment]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$service = $this->service('2026-01-05');
		$first = $service->generateDue();
		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $first);

		// Ein zweiter Lauf (z.B. naechster Tag) darf keine weitere Periode
		// erzeugen - die Zuweisung ist mit validTo=2026-01-31 vorbei.
		$second = $this->service('2026-01-06')->generateDue();
		$this->assertSame(['created' => 0, 'blocked' => 0, 'failed' => 0], $second);
		$this->assertCount(1, $this->store);
	}

	public function testFehlendesMandatBlockiertOhneForderungZuErzeugen(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment()]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(false);

		$result = $this->service('2025-12-20')->generateDue();

		$this->assertSame(['created' => 0, 'blocked' => 1, 'failed' => 0], $result);
		$this->assertCount(0, $this->store);
	}

	public function testUeberweiserZuweisungBrauchtKeinMandat(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment(paymentMethod: Assignment::PAYMENT_METHOD_TRANSFER)]);
		$this->groups->method('find')->willReturn($this->group());
		$this->mandates->expects($this->never())->method('findLiveByMember');

		$result = $this->service('2025-12-20')->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $result);
	}

	public function testNachzueglerFaehrtAmNaechstenTerminDesTurnusBeiGerissenerVorlauffrist(): void {
		// Turnus 1 (monatlich). Erster Lauf mit ausreichend Vorlauf (wie im
		// ersten Test): die Januar-Periode faehrt ganz normal am 1.1.
		$assignment = $this->assignment(intervalMonths: 1, validFrom: '2026-01-01');
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$assignment]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->service('2025-12-14')->generateDue();
		$this->assertCount(1, $this->store);
		$this->assertSame('2026-01-01', $this->store[0]->getDueDate());

		// Der Cron "verpasst" mehrere Tage (z.B. Wartung) und laeuft erst
		// wieder am 25.1.: die Februar-Periode liegt zwar noch im
		// Vorwarnfenster (1.2. <= 25.1.+21), aber ihre Vorlauffrist
		// (1.2. - 14 Tage = 18.1.) ist am 25.1. bereits angebrochen -
		// Nachzuegler-Regel greift, der Einzug faehrt stattdessen am naechsten
		// Termin des Turnus (1.3.). Die Periode selbst (Februar) bleibt
		// unveraendert - nur der Einzugstermin verschiebt sich.
		$this->service('2026-01-25')->generateDue();
		$this->assertCount(2, $this->store);
		$secondClaim = $this->store[1];
		$this->assertSame('2026-02-01', $secondClaim->getPeriodStart());
		$this->assertSame('2026-02-28', $secondClaim->getPeriodEnd());
		$this->assertSame('2026-03-01', $secondClaim->getDueDate());
	}

	/**
	 * Turnuswechsel-Sonderfall (Spec §3.4, Issue #76 "Self-Service
	 * Beitrag-Aktionen"): wechselt eine Zuweisung zwischen zwei Läufen den
	 * Turnus (per AssignmentService::update(), z.B. per Self-Service), kann
	 * das neue Perioden-Raster anders liegen als das alte. Ohne den Guard in
	 * nextPendingPeriod() würde das neue Raster hier "naiv" wieder ab dem
	 * 1.1.2026 beginnen - genau die schon erzeugte Januar-Periode
	 * überlappend. Der Guard muss stattdessen bis zur ersten Periode des
	 * neuen Turnus weiterspringen, die vollständig dahinter liegt (2027).
	 */
	public function testTurnuswechselUeberspringtUeberlappendePeriodeDesNeuenRasters(): void {
		$assignment = $this->assignment(intervalMonths: 1, validFrom: '2026-01-01');
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$assignment]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->service('2025-12-14')->generateDue();
		$this->assertCount(1, $this->store);
		$this->assertSame('2026-01-01', $this->store[0]->getPeriodStart());
		$this->assertSame('2026-01-31', $this->store[0]->getPeriodEnd());

		// Turnuswechsel auf Jahresturnus (Kalenderjahr-Raster) zwischen den
		// beiden Läufen.
		$assignment->setIntervalMonths(12);

		$this->service('2026-12-11')->generateDue();
		$this->assertCount(2, $this->store);
		$secondClaim = $this->store[1];
		$this->assertSame('2027-01-01', $secondClaim->getPeriodStart());
		$this->assertSame('2027-12-31', $secondClaim->getPeriodEnd());
		$this->assertSame('2027-01-01', $secondClaim->getDueDate());
	}

	/**
	 * Der Stand der Forderungserzeugung steckt in den Forderungen selbst
	 * (`latestGeneratedPeriodEnd()`), die Zuweisung trägt keinen Zähler. Sind
	 * die Forderungen weg – etwa nach „Alle Daten löschen" (Issue #123) –,
	 * beginnt der Tageslauf deshalb wieder bei dem Zeitraum, in dem die
	 * Zuweisung beginnt, und holt alle Zeiträume bis zum Vorwarnfenster nach;
	 * die Einzugstermine der nachgeholten Zeiträume fallen dabei auf den nächsten
	 * Termin mit ausreichendem Vorlauf (Nachzügler-Regel). Das Handbuch (12.1)
	 * nennt das so. Wer es ändern will (etwa ein Stichtag nach dem Reset),
	 * passt diesen Test und das Handbuch an.
	 */
	public function testNachGeloeschtenForderungenBeginntDieErzeugungWiederBeimZeitraumDerZuweisung(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment(intervalMonths: 1, validFrom: '2026-01-01')]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		// Die Zuweisung läuft seit Januar, der Bestand ist leer (Forderungen gelöscht), heute ist der 10.3.
		$result = $this->service('2026-03-10')->generateDue();

		$this->assertSame(['created' => 3, 'blocked' => 0, 'failed' => 0], $result);
		$this->assertSame(
			['2026-01-01', '2026-02-01', '2026-03-01'],
			array_map(static fn (OpenItem $claim): ?string => $claim->getPeriodStart(), $this->store),
		);
		// Alle drei fahren am nächsten Termin mit ausreichendem Vorlauf (1.4.): die der früheren Zeiträume sind längst vorbei.
		$this->assertSame(['2026-04-01', '2026-04-01', '2026-04-01'], array_map(static fn (OpenItem $claim): ?string => $claim->getDueDate(), $this->store));
	}

	public function testGenerateDueIstIdempotent(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->assignment()]);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$service = $this->service('2025-12-14');
		$first = $service->generateDue();
		$second = $service->generateDue();

		$this->assertSame(['created' => 1, 'blocked' => 0, 'failed' => 0], $first);
		$this->assertSame(['created' => 0, 'blocked' => 0, 'failed' => 0], $second);
		$this->assertCount(1, $this->store);
	}

	/** Wie die echte Abfrage {@see AssignmentMapper::findActiveOrStartingBy()}: aktiv an `$today` oder bis `$horizon` beginnend. */
	private function stubSelection(Assignment ...$assignments): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturnCallback(
			static fn (string $today, string $horizon): array => array_values(array_filter(
				$assignments,
				static fn (Assignment $a): bool => $a->getValidFrom() <= $horizon && ($a->getValidTo() === null || $a->getValidTo() >= $today),
			)),
		);
	}

	/** Quartalsturnus mit Einzug `$offsetDays` nach Periodenbeginn; Standard 14 = am 15., der Fall aus der Praxis. */
	private function quarterlySchedule(int $offsetDays = 14): void {
		$this->configStore['due_date_schedule'] = json_encode(['3' => ['defaultOffsetDays' => $offsetDays, 'overrides' => []]]);
	}

	/**
	 * Neues Mitglied zum 1.12., Quartalsturnus mit Einzug am 15.: Der erste
	 * Termin (Beitritt + 14 Tage = 15.12.) liegt ab dem 24.11. im
	 * Vorwarnfenster. Die Forderung muss dann entstehen, nicht erst am
	 * Beitrittstag – am 1.12. wäre die Vorabinfo-Frist für den 15.12. schon
	 * gerissen und der Dezember rutschte auf den Quartalstermin im Januar.
	 */
	public function testErsteForderungEinerKuenftigenZuweisungEntstehtImVorwarnfensterVorDemBeitritt(): void {
		$this->quarterlySchedule();
		$this->stubSelection($this->assignment(intervalMonths: 3, validFrom: '2026-12-01'));
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$this->service('2026-11-23')->generateDue();
		$this->assertCount(0, $this->store, 'Der 15.12. liegt am 23.11. noch hinter dem Vorwarnfenster.');

		$this->service('2026-11-24')->generateDue();
		$this->assertCount(1, $this->store);
		$this->assertSame('2026-12-15', $this->store[0]->getDueDate());
		$this->assertSame('2026-12-01', $this->store[0]->getPeriodStart());
		$this->assertSame('2026-12-31', $this->store[0]->getPeriodEnd());
		$this->assertSame(1000, $this->store[0]->getAmountCents());
	}

	/**
	 * Die Vorschau beim Anlegen ({@see ClaimGenerationService::firstClaimDueDate()})
	 * muss genau den Termin nennen, den der Tageslauf danach vergibt – für
	 * jeden Tag, an dem das Mitglied erfasst wird, und jede Lage des
	 * Einzugstags, auch wenn die Nachzügler-Regel greift.
	 */
	#[DataProvider('erfassungstage')]
	public function testVorschauDesErstenTerminsStimmtMitDemTageslaufUeberein(int $offsetDays, string $enteredOn): void {
		$this->quarterlySchedule($offsetDays);
		$assignment = $this->assignment(intervalMonths: 3, validFrom: '2026-12-01');
		$this->stubSelection($assignment);
		$this->groups->method('find')->willReturn($this->group());
		$this->setMandateActive(true);

		$predicted = $this->service($enteredOn)->firstClaimDueDate($assignment)['dueDate'];

		for ($day = new \DateTimeImmutable($enteredOn); $this->store === []; $day = $day->modify('+1 day')) {
			$this->service($day->format('Y-m-d'))->generateDue($day->format('Y-m-d'));
		}
		$this->assertSame($predicted, $this->store[0]->getDueDate());
	}

	/** @return iterable<string, array{int, string}> */
	public static function erfassungstage(): iterable {
		foreach ([0, 14, 20, -10] as $offsetDays) {
			foreach (['2026-10-15', '2026-11-10', '2026-11-16', '2026-11-17', '2026-11-30', '2026-12-01'] as $enteredOn) {
				yield sprintf('Versatz %d, erfasst %s', $offsetDays, $enteredOn) => [$offsetDays, $enteredOn];
			}
		}
	}

	public function testVorschauNenntDenVerschobenenTerminWennDieVorabinfoFristNichtMehrReicht(): void {
		$this->quarterlySchedule();
		$assignment = $this->assignment(intervalMonths: 3, validFrom: '2026-12-01');

		// Erfasst am 1.12.: Frist für den 15.12. ist der 1.12., schon angebrochen.
		$late = $this->service('2026-12-01')->firstClaimDueDate($assignment);
		$this->assertSame(['dueDate' => '2027-01-15', 'scheduledDueDate' => '2026-12-15'], $late);

		// Erfasst am 30.11.: reicht noch.
		$inTime = $this->service('2026-11-30')->firstClaimDueDate($assignment);
		$this->assertSame(['dueDate' => '2026-12-15', 'scheduledDueDate' => '2026-12-15'], $inTime);
	}

	public function testVorschauVerschiebtBeiUeberweisungNie(): void {
		$this->quarterlySchedule();
		$assignment = $this->assignment(intervalMonths: 3, paymentMethod: Assignment::PAYMENT_METHOD_TRANSFER, validFrom: '2026-12-01');

		$this->assertSame(
			['dueDate' => '2026-12-15', 'scheduledDueDate' => '2026-12-15'],
			$this->service('2026-12-10')->firstClaimDueDate($assignment),
		);
	}

	/**
	 * Erzeugt die Dezember-Forderung des Beitritts zum 1.12. (Quartalsturnus,
	 * Einzug am 15., 10 € im Monat) wie der Tageslauf am 24.11. und liefert
	 * Zuweisung und Forderung für die Nachzieh-Tests.
	 *
	 * @return array{Assignment, OpenItem}
	 */
	private function generatedDecemberClaim(string $paymentMethod = Assignment::PAYMENT_METHOD_DIRECT_DEBIT, int $monthlyAmountCents = 1000): array {
		$this->quarterlySchedule();
		$assignment = $this->assignment(intervalMonths: 3, monthlyAmountCents: $monthlyAmountCents, paymentMethod: $paymentMethod, validFrom: '2026-12-01');
		$this->stubSelection($assignment);
		$this->groups->method('find')->willReturnCallback(function (int $id): ContributionGroup {
			$group = $this->group();
			if ($id === 2) {
				$group->setId(2);
				$group->setName('Familienbeitrag');
			}
			return $group;
		});
		$this->setMandateActive(true);
		$this->service('2026-11-24')->generateDue();
		$this->assertCount(1, $this->store);
		return [$assignment, $this->store[0]];
	}

	/**
	 * Wirksamkeitsregel (Spec §3.3): Eine Änderung wirkt ab der ersten Periode
	 * ohne Vorabinfo – auch auf die Forderung, die der Tageslauf schon angelegt
	 * hat. Betrag und Bezeichnung folgen, Zeitraum und Termin bleiben.
	 */
	public function testAenderungZiehtDieNochNichtVorabinformierteForderungNach(): void {
		[$assignment, $claim] = $this->generatedDecemberClaim();
		$assignment->setMonthlyAmountCents(1500);
		$assignment->setGroupId(2);

		$this->assertSame(1, $this->service('2026-11-26')->refreshUnlockedClaims($assignment));

		$this->assertSame(1500, $claim->getAmountCents());
		$this->assertSame('Familienbeitrag', $claim->getDescription());
		$this->assertSame('2026-12-15', $claim->getDueDate());
		$this->assertSame('2026-12-01', $claim->getPeriodStart());
		$this->assertSame('2026-12-31', $claim->getPeriodEnd());
		$this->assertSame('open', $claim->getStatus());
	}

	/** @return iterable<string, array{string}> */
	public static function sperren(): iterable {
		foreach (['Vorabinfo verschickt', 'Zahlungsaufforderung verschickt', 'teilweise bezahlt', 'storniert', 'im freigegebenen Lauf'] as $lock) {
			yield $lock => [$lock];
		}
	}

	#[DataProvider('sperren')]
	public function testGesperrteForderungBleibtUnveraendert(string $lock): void {
		[$assignment, $claim] = $this->generatedDecemberClaim();
		match ($lock) {
			'Vorabinfo verschickt' => $claim->setPrenotifiedAt('2026-12-01T06:00:00+00:00'),
			'Zahlungsaufforderung verschickt' => $this->dunningNotices->method('findByOpenItem')->willReturn([new DunningNotice()]),
			'teilweise bezahlt' => $claim->setSettledCents(500),
			'storniert' => $claim->setCancelledAt('2026-11-25T10:00:00+00:00'),
			'im freigegebenen Lauf' => $this->debitItems->method('findLiveBatchStatusByOpenItem')->willReturn('released'),
			default => throw new \LogicException('Unbekannte Sperre: ' . $lock),
		};
		$assignment->setMonthlyAmountCents(1500);

		$this->assertSame(0, $this->service('2026-12-02')->refreshUnlockedClaims($assignment));
		$this->assertSame(1000, $claim->getAmountCents());
	}

	/** Überweiser bekommen nie eine Vorabinfo: Für sie ist der Termin die Grenze. */
	public function testFaelligeForderungEinesUeberweisersBleibtUnveraendert(): void {
		[$assignment, $claim] = $this->generatedDecemberClaim(Assignment::PAYMENT_METHOD_TRANSFER);
		$assignment->setMonthlyAmountCents(1500);

		$this->assertSame(0, $this->service('2026-12-15')->refreshUnlockedClaims($assignment));
		$this->assertSame(1000, $claim->getAmountCents());
	}

	public function testAufNullGesetztWirdDieForderungZumBeitragsfreienEintrag(): void {
		[$assignment, $claim] = $this->generatedDecemberClaim();
		$assignment->setMonthlyAmountCents(0);

		$this->service('2026-11-26')->refreshUnlockedClaims($assignment);

		$this->assertSame(0, $claim->getAmountCents());
		$this->assertSame('waived', $claim->getStatus());
		$this->assertNotNull($claim->getSettledAt());
	}

	/**
	 * Aus „Ruhend“ (0 €) zurück: Der schon festgehaltene beitragsfreie Eintrag
	 * wird zur Forderung, mit dem Termin, den der Lauf ihr heute gäbe – am
	 * 26.11. reicht die Zeit für den 15.12. noch, am 2.12. nicht mehr.
	 */
	public function testBeitragsfreierEintragWirdBeiBetragZurForderung(): void {
		[$assignment, $entry] = $this->generatedDecemberClaim(monthlyAmountCents: 0);
		$this->assertSame('waived', $entry->getStatus());
		$assignment->setMonthlyAmountCents(1000);

		$this->service('2026-12-02')->refreshUnlockedClaims($assignment);

		$this->assertSame('open', $entry->getStatus());
		$this->assertSame(1000, $entry->getAmountCents());
		$this->assertNull($entry->getSettledAt());
		$this->assertSame('2027-01-15', $entry->getDueDate());
	}

	public function testUnveraenderteForderungWirdNichtGeschrieben(): void {
		[$assignment] = $this->generatedDecemberClaim();

		$this->assertSame(0, $this->service('2026-11-26')->refreshUnlockedClaims($assignment));
	}

	// --- Regelmäßige Spenden (#406) ---

	private function donation(string $validFrom, int $intervalMonths, int $cents): Assignment {
		$a = $this->assignment(1, 7, $intervalMonths, 0, validFrom: $validFrom);
		$a->setIntervalAmountCents($cents);
		return $a;
	}

	private function donationGroup(?int $accountId = null): ContributionGroup {
		$g = $this->group();
		$g->setName('Spende');
		$g->setClaimType(OpenItem::TYPE_DONATION);
		$g->setAccountId($accountId);
		return $g;
	}

	/** Ein Beginn im Dezember ist kein angebrochenes Jahr: voller Betrag, nächster Einzug ein Jahr später. */
	public function testSpendeWirdNieAnteiligBerechnet(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->donation('2026-12-01', 12, 5000)]);
		$this->groups->method('find')->willReturn($this->donationGroup(77));
		$this->setMandateActive(true);

		$this->service('2026-11-10')->generateDue();
		$this->service('2027-01-10')->generateDue();

		$this->assertCount(1, $this->store, 'im neuen Kalenderjahr entsteht keine zweite Spende');
		$item = $this->store[0];
		$this->assertSame(OpenItem::TYPE_DONATION, $item->getType());
		$this->assertSame(5000, $item->getAmountCents());
		$this->assertSame(77, $item->getAccountId());
		$this->assertSame(['2026-12-01', '2027-11-30', '2026-12-01'], [$item->getPeriodStart(), $item->getPeriodEnd(), $item->getDueDate()]);
	}

	public function testBetragJeEinzugBleibtAufDenCent(): void {
		$this->assignments->method('findActiveOrStartingBy')->willReturn([$this->donation('2027-01-01', 3, 2500)]);
		$this->groups->method('find')->willReturn($this->donationGroup());
		$this->setMandateActive(true);

		$this->service('2026-12-14')->generateDue();

		$this->assertSame(2500, $this->store[0]->getAmountCents());
		$this->assertNull($this->store[0]->getAccountId(), 'ohne eigenes Konto gilt das Standardkonto für Spenden');
	}

	/** Zu knapp für die Vorabinfo: eine Jahresspende rückt um einen Monat, nicht um ein Jahr. */
	public function testKnapperBeginnVerschiebtUmEinenMonat(): void {
		$this->setMandateActive(true);

		$this->assertSame(
			['dueDate' => '2027-01-05', 'scheduledDueDate' => '2026-12-05'],
			$this->service('2026-12-01')->firstClaimDueDate($this->donation('2026-12-05', 12, 5000)),
		);
	}
}
