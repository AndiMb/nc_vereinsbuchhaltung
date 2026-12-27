<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPause;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ClaimGenerationService;
use OCA\Vereinsbuchhaltung\Service\MemberNoticeMailer;
use OCA\Vereinsbuchhaltung\Service\MemberPauseService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Regeln und Mails der Beitragspausen; die Forderungen prüft ClaimGenerationServiceTest. */
class MemberPauseServiceTest extends TestCase {

	/** @var array<int, MemberPause> */
	private array $pauses = [];
	/** @var list<OpenItem> */
	private array $claims = [];
	/** @var list<array{kind: string, subject: string, text: string}> */
	private array $mails = [];
	private string $mailResult = MemberNoticeMailer::SENT;
	private Member $member;
	private ClaimGenerationService&MockObject $claimGeneration;

	protected function setUp(): void {
		$this->pauses = $this->claims = $this->mails = [];
		$this->mailResult = MemberNoticeMailer::SENT;
		$this->member = new Member();
		$this->member->setId(7);
		$this->member->setFirstName('Max');
		$this->member->setLastName('Muster');
		$this->claimGeneration = $this->createMock(ClaimGenerationService::class);
	}

	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return $l10n;
	}

	private function service(string $today): MemberPauseService {
		$mapper = $this->createMock(MemberPauseMapper::class);
		$mapper->method('findAll')->willReturnCallback(fn (): array => array_values($this->pauses));
		$mapper->method('findByMember')->willReturnCallback(fn (): array => array_values($this->pauses));
		$mapper->method('find')->willReturnCallback(fn (int $id): MemberPause => clone $this->pauses[$id]);
		$mapper->method('insert')->willReturnCallback(function (MemberPause $pause): MemberPause {
			$pause->setId(count($this->pauses) + 1);
			return $this->pauses[$pause->getId()] = $pause;
		});
		$mapper->method('update')->willReturnCallback(fn (MemberPause $pause): MemberPause => $this->pauses[$pause->getId()] = $pause);
		$members = $this->createMock(MemberMapper::class);
		$members->method('find')->willReturnCallback(fn (): Member => $this->member);
		$members->method('findOrNull')->willReturnCallback(fn (): Member => $this->member);
		$openItems = $this->createMock(OpenItemMapper::class);
		$openItems->method('findByMember')->willReturnCallback(fn (): array => $this->claims);
		$mailer = $this->createMock(MemberNoticeMailer::class);
		$mailer->method('send')->willReturnCallback(function (Member $member, string $kind, callable $text): string {
			$content = $text($this->l10n());
			$this->mails[] = ['kind' => $kind, 'subject' => $content['subject'], 'text' => implode("\n", $content['paragraphs'])];
			return $this->mailResult;
		});
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime($today . ' 12:00:00'));
		return new MemberPauseService(
			$mapper, $members, $openItems, $this->claimGeneration, $mailer, new TransactionRunner($this->createMock(IDBConnection::class)),
			$this->createMock(AuditService::class), ClubCurrencyStub::of($this), $time, $this->l10n(),
		);
	}

	public function testPauseMitEndeNenntBeideMonateInDerMail(): void {
		$this->claimGeneration->expects($this->once())->method('applyPauses')->with(7);

		$result = $this->service('2026-03-10')->create(7, '2026-04', '2026-06');

		$this->assertSame(MemberNoticeMailer::SENT, $result['mail']);
		$this->assertCount(1, $this->mails);
		$this->assertStringContainsString('April 2026', $this->mails[0]['subject']);
		$this->assertStringContainsString('bis einschließlich Juni 2026', $this->mails[0]['text']);
		$this->assertStringContainsString('Ab Juli 2026', $this->mails[0]['text']);
	}

	public function testPauseOhneEndeLaesstSichZumNaechstenMonatBeenden(): void {
		$service = $this->service('2026-05-20');
		$pause = $service->create(7, '2026-05', null)['pause'];
		$this->assertNull($pause->getEndMonth());

		$ended = $service->setEnd((int)$pause->getId(), '2026-05')['pause'];

		$this->assertSame('2026-06-01', $ended->resumeDay());
		$this->assertStringContainsString('Ab Juni 2026', $this->mails[1]['text']);
		// Diese Mail war schon die Ankündigung des Endes, der Tageslauf wiederholt sie nicht.
		$this->assertSame(0, $service->notifyEnding());
	}

	public function testUngueltigeAngabenWerdenAbgelehnt(): void {
		foreach ([['2026-02', null], ['2026-04', '2026-03'], ['2026-13', null], ['04/2026', null]] as [$start, $end]) {
			try {
				$this->service('2026-03-10')->create(7, $start, $end);
				$this->fail("$start angenommen");
			} catch (\InvalidArgumentException) {
				$this->assertSame([], $this->pauses);
			}
		}
	}

	public function testZweitePauseErstNachDemEndeDerErsten(): void {
		$this->service('2026-03-10')->create(7, '2026-04', '2026-06');
		try {
			$this->service('2026-05-10')->create(7, '2026-09', null);
			$this->fail('zweite Pause angenommen');
		} catch (\InvalidArgumentException) {
		}
		$this->service('2026-07-01')->create(7, '2026-09', null);
		$this->assertCount(2, $this->pauses);
	}

	public function testGeplantePauseLaesstSichZuruecknehmenLaufendeNicht(): void {
		$id = (int)$this->service('2026-03-10')->create(7, '2026-04', null)['pause']->getId();
		$withdrawn = $this->service('2026-03-11')->withdraw($id)['pause'];
		$this->assertTrue($withdrawn->isWithdrawn());
		$this->assertSame([], $this->service('2026-03-11')->findAll());

		$id = (int)$this->service('2026-04-01')->create(7, '2026-04', null)['pause']->getId();
		$this->expectException(\InvalidArgumentException::class);
		$this->service('2026-04-02')->withdraw($id);
	}

	public function testUnveraendertesEndeVerschicktKeineMail(): void {
		$id = (int)$this->service('2026-03-10')->create(7, '2026-04', '2026-06')['pause']->getId();
		$this->assertNull($this->service('2026-03-10')->setEnd($id, '2026-06')['mail']);
		$this->assertCount(1, $this->mails);
	}

	public function testErinnerungZweiWochenVorDemEndeGenauEinmal(): void {
		$this->service('2026-03-10')->create(7, '2026-04', '2026-06');
		$this->assertSame(0, $this->service('2026-06-15')->notifyEnding());
		$this->mailResult = MemberNoticeMailer::FAILED;
		$this->assertSame(0, $this->service('2026-06-16')->notifyEnding());
		$this->mailResult = MemberNoticeMailer::SENT;
		$this->assertSame(1, $this->service('2026-06-17')->notifyEnding());
		$this->assertSame(0, $this->service('2026-06-18')->notifyEnding());
	}

	public function testKeineErinnerungNachEinemAustritt(): void {
		$this->service('2026-03-10')->create(7, '2026-04', '2026-06');
		$this->member->setLeftAt('2026-06-30');
		$this->assertSame(0, $this->service('2026-06-20')->notifyEnding());
		$this->assertCount(1, $this->mails);
	}

	public function testSchonAngekuendigteForderungStehtInMailUndHinweis(): void {
		$claim = new OpenItem();
		$claim->setId(3);
		$claim->setAssignmentId(1);
		$claim->setType(OpenItem::TYPE_CONTRIBUTION);
		$claim->setStatus('open');
		$claim->setAmountCents(1000);
		$claim->setDescription('Basisbeitrag');
		$claim->setPeriodStart('2026-04-01');
		$claim->setPeriodEnd('2026-04-30');
		$this->claims = [$claim];

		$service = $this->service('2026-03-28');
		$pause = $service->create(7, '2026-04', null)['pause'];

		$this->assertSame([['description' => 'Basisbeitrag', 'amountCents' => 1000, 'paid' => false]], $service->keptClaims($pause));
		$this->assertStringContainsString('Basisbeitrag, 10,00 €', $this->mails[0]['text']);
	}
}
