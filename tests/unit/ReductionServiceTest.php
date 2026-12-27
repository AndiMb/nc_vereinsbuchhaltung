<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentEvent;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPause;
use OCA\Vereinsbuchhaltung\Db\ReductionProof;
use OCA\Vereinsbuchhaltung\Db\ReductionProofMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AssignmentService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\MemberNoticeMailer;
use OCA\Vereinsbuchhaltung\Service\MemberPauseService;
use OCA\Vereinsbuchhaltung\Service\ReductionProofStorage;
use OCA\Vereinsbuchhaltung\Service\ReductionService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** Der Weg eines Ermäßigungsnachweises von der Bitte bis zur Umstellung. */
class ReductionServiceTest extends TestCase {

	private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n";

	/** @var array<int, ReductionProof> */
	private array $proofs = [];
	/** @var array<int, string> */
	private array $files = [];
	/** @var list<array{kind: string, text: string}> */
	private array $mails = [];
	private string $mailResult = MemberNoticeMailer::SENT;
	private Assignment $assignment;
	private ContributionGroup $reduced;
	private ContributionGroup $normal;
	private ?MemberPause $pause = null;
	/** @var list<array{?int, ?int, string}> Betrag, Gruppe, Auslöser */
	private array $switches = [];
	private bool $switchFails = false;
	private int $lastId = 0;

	protected function setUp(): void {
		$this->normal = $this->group(1, 'Vollbeitrag', 2000);
		$this->reduced = $this->group(2, 'Studierende', 800);
		$this->reduced->setFallbackGroupId(1);
		$this->reduced->setProofHint('Immatrikulationsbescheinigung');
		$this->assignment = new Assignment();
		$this->assignment->setId(5);
		$this->assignment->setMemberId(7);
		$this->assignment->setGroupId(2);
		$this->assignment->setMonthlyAmountCents(800);
		$this->assignment->setIntervalMonths(1);
		$this->assignment->setValidFrom('2026-01-01');
	}

	private function group(int $id, string $name, int $cents): ContributionGroup {
		$group = new ContributionGroup();
		$group->setId($id);
		$group->setName($name);
		$group->setDefaultMonthlyAmountCents($cents);
		$group->setMinMonthlyAmountCents($cents);
		$group->setAllowedIntervalsArray([1, 12]);
		$group->setIsActive(true);
		return $group;
	}

	private function service(string $today): ReductionService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$proofs = $this->createMock(ReductionProofMapper::class);
		$proofs->method('findAll')->willReturnCallback(fn (): array => array_values($this->proofs));
		$proofs->method('findByAssignment')->willReturnCallback(fn (): array => array_values($this->proofs));
		$proofs->method('findByMember')->willReturnCallback(fn (): array => array_values($this->proofs));
		$proofs->method('find')->willReturnCallback(fn (int $id): ReductionProof => $this->proofs[$id]);
		$proofs->method('insert')->willReturnCallback(function (ReductionProof $proof): ReductionProof {
			$proof->setId(++$this->lastId); // wie die Datenbank: IDs werden nicht wiederverwendet
			return $this->proofs[$proof->getId()] = $proof;
		});
		$proofs->method('update')->willReturnArgument(0);
		$proofs->method('delete')->willReturnCallback(function (ReductionProof $proof): ReductionProof {
			unset($this->proofs[$proof->getId()]);
			return $proof;
		});
		$storage = $this->createMock(ReductionProofStorage::class);
		$storage->method('write')->willReturnCallback(function (ReductionProof $proof, string $content): void {
			$this->files[$proof->getId()] = $content;
		});
		$storage->method('delete')->willReturnCallback(function (int $id): void {
			unset($this->files[$id]);
		});

		$assignments = $this->createMock(AssignmentMapper::class);
		$assignments->method('findAll')->willReturnCallback(fn (): array => [$this->assignment]);
		$assignments->method('find')->willReturnCallback(fn (): Assignment => $this->assignment);
		$assignments->method('update')->willReturnArgument(0);
		$assignmentService = $this->createMock(AssignmentService::class);
		$assignmentService->method('previewChange')->willReturn(['effectiveFrom' => '2026-05-01']);
		$assignmentService->method('update')->willReturnCallback(function (int $id, ?int $monthly, ?int $interval, ?int $groupId, string $actor): Assignment {
			if ($this->switchFails) {
				throw new \InvalidArgumentException('geht nicht');
			}
			$this->switches[] = [$monthly, $groupId, $actor];
			$this->assignment->setGroupId((int)$groupId);
			$this->assignment->setMonthlyAmountCents((int)$monthly);
			$this->assignment->setProofDue(null);
			return $this->assignment;
		});

		$groups = $this->createMock(ContributionGroupMapper::class);
		$groups->method('findAll')->willReturnCallback(fn (): array => [$this->normal, $this->reduced]);
		$groups->method('find')->willReturnCallback(fn (int $id): ContributionGroup => $id === 1 ? $this->normal : $this->reduced);
		$member = new Member();
		$member->setId(7);
		$member->setFirstName('Max');
		$member->setLastName('Muster');
		$members = $this->createMock(MemberMapper::class);
		$members->method('find')->willReturn($member);
		$members->method('findOrNull')->willReturn($member);
		$members->method('displayNameOr')->willReturn('Max Muster');
		$pauses = $this->createMock(MemberPauseService::class);
		$pauses->method('currentFor')->willReturnCallback(fn (): ?MemberPause => $this->pause);

		$mailer = $this->createMock(MemberNoticeMailer::class);
		$mailer->method('send')->willReturnCallback(function (Member $member, string $kind, callable $text) use ($l10n): string {
			$content = $text($l10n);
			$this->mails[] = ['kind' => $kind, 'text' => $content['subject'] . "\n" . implode("\n", $content['paragraphs'])];
			return $this->mailResult;
		});
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime($today . ' 12:00:00'));

		return new ReductionService(
			$proofs, $storage, $assignments, $assignmentService, $groups, $members, $pauses, $mailer,
			new TransactionRunner($this->createMock(IDBConnection::class)), $this->createMock(AuditService::class),
			ClubCurrencyStub::of($this), $time, $l10n, new NullLogger(),
		);
	}

	private function state(string $today): string {
		return $this->service($today)->findAll()[0]['state'];
	}

	private function approvedUntil(?string $until, string $today = '2026-03-01'): int {
		$id = (int)$this->service($today)->upload(5, 'immatrikulation.pdf', self::PDF, 'max')->getId();
		$this->service($today)->approve($id, $until, 'admin');
		$this->mails = [];
		return $id;
	}

	public function testOhneNachweisWirdGebetenUndNachVierWochenUmgestellt(): void {
		$this->assertSame(['requested' => 1, 'switched' => 0, 'failed' => 0], $this->service('2026-03-01')->runDaily());
		$this->assertSame('2026-03-29', $this->assignment->getProofDue());
		$this->assertStringContainsString('Immatrikulationsbescheinigung', $this->mails[0]['text']);
		$this->assertStringContainsString('20,00 €', $this->mails[0]['text']);

		$this->assertSame(['requested' => 0, 'switched' => 0, 'failed' => 0], $this->service('2026-03-29')->runDaily());
		$this->assertCount(1, $this->mails, 'Am letzten Tag der Frist geschieht noch nichts');

		$this->assertSame(['requested' => 0, 'switched' => 1, 'failed' => 0], $this->service('2026-03-30')->runDaily());
		$this->assertSame([[2000, 1, AssignmentEvent::ACTOR_SYSTEM]], $this->switches);
		$this->assertSame('reductionEnded', $this->mails[1]['kind']);
		$this->assertStringContainsString('01.05.2026', $this->mails[1]['text']);
		$this->assertSame([], $this->service('2026-03-31')->findAll());
	}

	public function testAnerkannterNachweisLaeuftAbUndWirdRechtzeitigErneuert(): void {
		$this->approvedUntil('2026-09-30');
		$this->assertSame(ReductionService::STATE_APPROVED, $this->state('2026-03-02'));

		$this->service('2026-09-01')->runDaily();
		$this->assertSame([], $this->mails);

		$this->service('2026-09-02')->runDaily();
		$this->assertSame('2026-09-30', $this->assignment->getProofDue());
		$this->assertSame(ReductionService::STATE_EXPIRING, $this->state('2026-09-02'));

		$new = $this->service('2026-09-20')->upload(5, 'neu.pdf', self::PDF, 'max');
		$this->assertSame(ReductionService::STATE_REVIEW, $this->state('2026-10-15'));
		$this->service('2026-10-15')->runDaily();
		$this->assertSame([], $this->switches, 'Eine langsame Prüfung geht nicht zulasten des Mitglieds');

		$this->service('2026-10-16')->approve((int)$new->getId(), '2027-03-31', 'admin');
		$this->assertNull($this->assignment->getProofDue());
		$this->assertSame([(int)$new->getId()], array_keys($this->files), 'Nur der geltende Nachweis bleibt liegen');
	}

	public function testSpaetBemerkterAblaufLaesstZweiWochenZeit(): void {
		$this->approvedUntil('2026-09-30');
		$this->service('2026-10-10')->runDaily();
		$this->assertSame('2026-10-24', $this->assignment->getProofDue());
		$this->assertSame([], $this->switches);
	}

	public function testOhneAblaufWirdNieGefragt(): void {
		$this->approvedUntil(null);
		$this->assertSame(['requested' => 0, 'switched' => 0, 'failed' => 0], $this->service('2036-01-01')->runDaily());
	}

	public function testAblehnungNenntDenGrundLoeschtDieDateiUndSetztEineFrist(): void {
		$id = (int)$this->service('2026-03-01')->upload(5, 'falsch.pdf', self::PDF, 'max')->getId();
		$this->service('2026-03-02')->reject($id, 'Das Semester fehlt.', 'admin');

		$this->assertSame([], $this->files);
		$this->assertSame('2026-03-16', $this->assignment->getProofDue());
		$this->assertStringContainsString('Das Semester fehlt.', $this->mails[0]['text']);
		$this->assertSame(ReductionService::STATE_REJECTED, $this->state('2026-03-02'));

		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-02')->approve($id, '2026-09-30', 'admin');
	}

	public function testAblehnungBrauchtEinenGrund(): void {
		$id = (int)$this->service('2026-03-01')->upload(5, 'falsch.pdf', self::PDF, 'max')->getId();
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-02')->reject($id, '  ', 'admin');
	}

	public function testGescheiterteMailSetztKeineFrist(): void {
		$this->mailResult = MemberNoticeMailer::FAILED;
		$this->assertSame(['requested' => 0, 'switched' => 0, 'failed' => 1], $this->service('2026-03-01')->runDaily());
		$this->assertNull($this->assignment->getProofDue());
	}

	public function testInDerPauseRuhtDieFrist(): void {
		$this->service('2026-03-01')->runDaily();
		$this->pause = new MemberPause();
		$this->pause->setMemberId(7);
		$this->pause->setStartMonth('2026-03');
		$this->service('2026-04-15')->runDaily();
		$this->assertSame([], $this->switches);
		$this->assertNull($this->assignment->getProofDue());

		$this->pause = null;
		$this->service('2026-06-01')->runDaily();
		$this->assertSame('2026-06-29', $this->assignment->getProofDue());
	}

	public function testWerFreiwilligMehrZahltBehaeltSeinenBetrag(): void {
		$this->assignment->setMonthlyAmountCents(2500);
		$this->assignment->setProofDue('2026-03-01');
		$this->service('2026-03-02')->runDaily();
		$this->assertSame(2500, $this->switches[0][0]);
	}

	public function testGescheiterteUmstellungWirdZurAufgabe(): void {
		$this->assignment->setProofDue('2026-03-01');
		$this->switchFails = true;
		$this->assertSame(1, $this->service('2026-03-02')->runDaily()['failed']);
		$this->assertSame([], $this->service('2026-03-02')->findTasks());
		$this->assertSame(['reduction_switch_failed'], array_column($this->service('2026-03-03')->findTasks(), 'kind'));
	}

	public function testEingereichterNachweisIstEineAufgabe(): void {
		$this->service('2026-03-01')->upload(5, 'a.pdf', self::PDF, 'max');
		$this->assertSame(['reduction_review'], array_column($this->service('2026-03-01')->findTasks(), 'kind'));
	}

	public function testErneutesHochladenErsetztDenUngeprueften(): void {
		$this->service('2026-03-01')->upload(5, 'a.pdf', self::PDF, 'max');
		$this->service('2026-03-01')->upload(5, 'b.pdf', self::PDF, 'max');
		$this->assertSame(['b.pdf'], array_values(array_map(static fn (ReductionProof $p): ?string => $p->getFileName(), $this->proofs)));
		$this->assertCount(1, $this->files);
	}

	public function testNurBilderUndPdf(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-01')->upload(5, 'a.pdf', '<html><script>alert(1)</script></html>', 'max');
	}

	public function testNormalerBeitragBrauchtKeinenNachweis(): void {
		$this->assignment->setGroupId(1);
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-01')->upload(5, 'a.pdf', self::PDF, 'max');
	}

	public function testEndeInDerVergangenheitWirdAbgelehnt(): void {
		$id = (int)$this->service('2026-03-10')->upload(5, 'a.pdf', self::PDF, 'max')->getId();
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-10')->approve($id, '2026-03-09', 'admin');
	}

	public function testDateiVerschwindetNachEinemGruppenwechselVonHand(): void {
		$this->approvedUntil('2026-09-30');
		$this->assignment->setGroupId(1);
		$this->service('2026-04-01')->runDaily();
		$this->assertSame([], $this->files);
	}

	private function paysNormal(): void {
		$this->assignment->setGroupId(1);
		$this->assignment->setMonthlyAmountCents(2000);
	}

	public function testAntragAendertDenBeitragErstMitDerAnerkennung(): void {
		$this->paysNormal();
		$service = $this->service('2026-03-01');
		$offer = $service->offerFor($this->assignment, $this->normal);
		$this->assertSame([['groupId' => 2, 'groupName' => 'Studierende', 'proofHint' => 'Immatrikulationsbescheinigung', 'amountCents' => 800]], $offer['options']);
		$this->assertNull($offer['pending']);

		$id = (int)$service->apply(5, 2, 'a.pdf', self::PDF, 'max')->getId();
		$this->assertSame([], $this->switches);
		$this->assertSame('Studierende', $service->offerFor($this->assignment, $this->normal)['pending']['groupName']);
		$this->assertSame(ReductionService::STATE_APPLIED, $this->state('2026-03-01'));
		$this->assertSame(['reduction_review'], array_column($service->findTasks(), 'kind'));

		$this->service('2026-06-01')->runDaily();
		$this->assertCount(1, $this->files, 'Ein offener Antrag überlebt den Tageslauf');
		$this->assertCount(0, $this->mails);

		$this->service('2026-06-01')->approve($id, '2026-09-30', 'admin');
		$this->assertSame([[800, 2, AssignmentEvent::ACTOR_STAFF]], $this->switches);
		$this->assertStringContainsString('8,00 €', $this->mails[0]['text']);
		$this->assertStringContainsString('01.05.2026', $this->mails[0]['text']);
		$this->assertSame(ReductionService::STATE_APPROVED, $this->state('2026-06-01'));
		$this->assertNull($this->service('2026-06-01')->offerFor($this->assignment, $this->reduced));
	}

	public function testAbgelehnterAntragLaesstAllesBeimAlten(): void {
		$this->paysNormal();
		$id = (int)$this->service('2026-03-01')->apply(5, 2, 'a.pdf', self::PDF, 'max')->getId();
		$this->service('2026-03-02')->reject($id, 'Nicht lesbar.', 'admin');

		$this->assertSame([], $this->switches);
		$this->assertSame([], $this->files);
		$this->assertNull($this->assignment->getProofDue());
		$this->assertStringContainsString('20,00 €', $this->mails[0]['text']);
		$offer = $this->service('2026-03-02')->offerFor($this->assignment, $this->normal);
		$this->assertSame([null, 'Nicht lesbar.'], [$offer['pending'], $offer['rejectReason']]);
		$this->assertSame([], $this->service('2026-03-02')->findAll());
	}

	/** @return iterable<string, array{\Closure(ContributionGroup, Assignment): void}> */
	public static function nichtBeantragbar(): iterable {
		yield 'vom Verein abgeschaltet' => [static fn (ContributionGroup $g) => $g->setSelfApply(false)];
		yield 'Gruppe inaktiv' => [static fn (ContributionGroup $g) => $g->setIsActive(false)];
		yield 'andere normale Gruppe' => [static fn (ContributionGroup $g) => $g->setFallbackGroupId(3)];
		yield 'Turnus nicht erlaubt' => [static fn (ContributionGroup $g) => $g->setAllowedIntervalsArray([12])];
		yield 'nicht günstiger' => [static fn (ContributionGroup $g, Assignment $a) => $a->setMonthlyAmountCents(800)];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('nichtBeantragbar')]
	public function testNichtBeantragbareErmaessigung(\Closure $change): void {
		$this->paysNormal();
		$change($this->reduced, $this->assignment);
		$this->assertNull($this->service('2026-03-01')->offerFor($this->assignment, $this->normal));
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-03-01')->apply(5, 2, 'a.pdf', self::PDF, 'max');
	}

	public function testVorzeitigerNachweisLaesstDenAltenGelten(): void {
		$this->approvedUntil('2026-09-30');
		$id = (int)$this->service('2026-06-01')->upload(5, 'neu.pdf', self::PDF, 'max')->getId();
		$this->service('2026-06-02')->reject($id, 'Falsches Semester.', 'admin');
		$this->assertNull($this->assignment->getProofDue(), 'Der bisherige gilt noch lange');
		$this->assertSame('2026-09-30', $this->service('2026-06-02')->findAll()[0]['deadline']);
		$this->assertSame(0, $this->service('2026-09-01')->runDaily()['requested']);
		$this->assertSame(1, $this->service('2026-09-02')->runDaily()['requested'], 'Die übliche Bitte kommt trotzdem');
	}

	public function testAblehnungBeiErmaessigungOhneAblaufAendertNichts(): void {
		$this->approvedUntil(null);
		$id = (int)$this->service('2026-06-01')->upload(5, 'neu.pdf', self::PDF, 'max')->getId();
		$this->service('2026-06-02')->reject($id, 'Unnötig.', 'admin');
		$this->assertSame(ReductionService::STATE_APPROVED, $this->state('2026-08-01'));
		$this->assertSame([], $this->service('2026-08-01')->findTasks());
	}
}
