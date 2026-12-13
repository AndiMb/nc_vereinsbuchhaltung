<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\EntryNumberService;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #321: Eine aus einem Vorschlag angelegte Buchung markiert ihn in derselben
 * Transaktion als gebucht; das Löschen der Buchung öffnet ihn wieder.
 */
class JournalServiceProposalTest extends TestCase {

	private const JOURNAL = 77;
	private const LINES = [
		['accountId' => 1200, 'debitCents' => 124000, 'creditCents' => 0],
		['accountId' => 4000, 'debitCents' => 0, 'creditCents' => 124000],
	];

	private ProposalService&MockObject $proposals;
	/** @var list<string> */
	private array $calls = [];

	protected function setUp(): void {
		$this->calls = [];
		$this->proposals = $this->createMock(ProposalService::class);
	}

	private function service(bool $withProposals = true): JournalService {
		$journal = new Journal();
		$journal->setId(self::JOURNAL);
		$journal->setUserId('__verein__');
		$journal->setEntryNo(7);
		$journal->setDate('2026-03-01');
		$journal->setPeriodId(1);

		$journals = $this->createMock(JournalMapper::class);
		$journals->method('find')->willReturn($journal);
		$journals->method('insert')->willReturnCallback(function (Journal $new): Journal {
			$this->calls[] = 'insertJournal';
			$new->setId(self::JOURNAL);
			return $new;
		});
		$journals->method('delete')->willReturnCallback(function (Journal $j): Journal {
			$this->calls[] = 'deleteJournal ' . $j->getId();
			return $j;
		});

		$period = new Period();
		$period->setId(1);
		$periods = $this->createMock(PeriodService::class);
		$periods->method('forDateOrCreate')->willReturn($period);

		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$transaction->method('runWithRetry')->willReturnCallback(static fn (callable $fn) => $fn());

		return new JournalService(
			$journals,
			$this->createMock(JournalLineMapper::class),
			$this->createMock(AccountMapper::class),
			$this->createMock(BankTransactionMapper::class),
			$this->createMock(AttachmentStorageService::class),
			$periods,
			$this->createMock(AuditService::class),
			$this->createMock(EntryNumberService::class),
			$transaction,
			$this->createMock(IL10N::class),
			ClubCurrencyStub::of($this),
			proposals: $withProposals ? $this->proposals : null,
		);
	}

	public function testAnlegenMitVorschlag(): void {
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [9], self::JOURNAL, null)
			->willReturnCallback(function (): void {
				$this->calls[] = 'markBooked';
			});

		$journal = $this->service()->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES, proposalId: 9);

		$this->assertSame(self::JOURNAL, $journal->getId());
		$this->assertSame(['insertJournal', 'markBooked'], $this->calls);
	}

	public function testAnlegenMitVorschlagUndStand(): void {
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [9], self::JOURNAL, null, [9 => '2027-01-01T10:00:00+00:00']);

		$this->service()->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES, proposalId: 9, proposalVersion: '2027-01-01T10:00:00+00:00');
	}

	public function testAnlegenMitVorschlagOhneStandWieBisher(): void {
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [9], self::JOURNAL, null, null);

		$this->service()->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES, proposalId: 9);
	}

	public function testAnlegenOhneVorschlag(): void {
		$this->proposals->expects($this->never())->method('markBooked');
		$this->service()->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES);
		$this->service()->createBooking('__verein__', '2026-03-01', 'Beiträge', null, 1200, 4000, 124000);
	}

	public function testAnlegenMitVorschlagOhneDienstIstEinFehler(): void {
		try {
			$this->service(withProposals: false)->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES, proposalId: 9);
			$this->fail('keine Ausnahme');
		} catch (\LogicException $e) {
			$this->assertSame(\LogicException::class, $e::class);
		}
		$this->assertSame([], $this->calls);
	}

	public function testKonfliktLaeuftDurch(): void {
		$this->proposals->method('markBooked')->willThrowException(new ConflictException('geändert'));
		$this->expectException(ConflictException::class);
		$this->service()->createBookingLines('__verein__', '2026-03-01', 'Beiträge', null, self::LINES, proposalId: 9);
	}

	public function testLoeschenOeffnetWieder(): void {
		$this->proposals->expects($this->once())->method('reopenForJournal')
			->with('__verein__', self::JOURNAL)
			->willReturnCallback(function (): array {
				$this->calls[] = 'reopen';
				return [1];
			});

		$this->service()->deleteBooking(self::JOURNAL, '__verein__');

		$this->assertSame(['reopen', 'deleteJournal ' . self::JOURNAL], $this->calls);
	}

	public function testLoeschenOhneDienstUnveraendert(): void {
		$this->service(withProposals: false)->deleteBooking(self::JOURNAL, '__verein__');
		$this->assertSame(['deleteJournal ' . self::JOURNAL], $this->calls);
	}
}
