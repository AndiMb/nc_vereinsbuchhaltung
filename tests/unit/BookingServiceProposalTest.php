<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\EntryNumberService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #321: Buchungsvorschläge werden in derselben Transaktion als gebucht
 * markiert, in der eine Bankzeile zugeordnet wird, und wieder geöffnet, wenn
 * deren Buchungssatz verschwindet (Aufheben, Neu-Zuordnung).
 */
class BookingServiceProposalTest extends TestCase {

	/** Ob der Umsatz in der Datenbank noch so steht, wie die Zuordnung ihn gesehen hat. */
	private bool $switchSucceeds = true;

	private const OLD_JOURNAL = 9;
	private const NEW_JOURNAL = 10;

	private ProposalService&MockObject $proposals;
	private JournalMapper&MockObject $journals;
	private BankTransactionMapper&MockObject $txs;
	/** @var list<string> Reihenfolge der beobachteten Aufrufe */
	private array $calls = [];

	protected function setUp(): void {
		$this->calls = [];
		$this->proposals = $this->createMock(ProposalService::class);
		$this->journals = $this->createMock(JournalMapper::class);
		$old = new Journal();
		$old->setId(self::OLD_JOURNAL);
		$old->setUserId('__verein__');
		$old->setDate('2026-03-01');
		$old->setPeriodId(1);
		$this->journals->method('find')->willReturn($old);
		$this->journals->method('insert')->willReturnCallback(static function (Journal $journal): Journal {
			$journal->setId(self::NEW_JOURNAL);
			return $journal;
		});
		$this->journals->method('delete')->willReturnCallback(function (Journal $journal): Journal {
			$this->calls[] = 'deleteJournal ' . $journal->getId();
			return $journal;
		});
		$this->txs = $this->createMock(BankTransactionMapper::class);
		$this->txs->method('switchJournal')->willReturnCallback(fn (): bool => $this->switchSucceeds);
		$this->txs->method('update')->willReturnCallback(function (BankTransaction $tx): BankTransaction {
			$this->calls[] = 'updateTx';
			return $tx;
		});
	}

	private function service(bool $withProposals = true): BookingService {
		$accounts = $this->createMock(AccountService::class);
		$accounts->method('find')->willReturnCallback(static function (int $id): Account {
			$account = new Account();
			$account->setId($id);
			$account->setNumber((string)$id);
			$account->setName('Konto ' . $id);
			$account->setType('income');
			return $account;
		});
		$bank = new Account();
		$bank->setId(1200);
		$bank->setType('asset');
		$accounts->method('resolveBankAccount')->willReturn($bank);

		$period = new Period();
		$period->setId(1);
		$periods = $this->createMock(PeriodService::class);
		$periods->method('forDateOrCreate')->willReturn($period);

		$runner = $this->createMock(TransactionRunner::class);
		$runner->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$runner->method('runWithRetry')->willReturnCallback(static fn (callable $fn) => $fn());
		$runner->method('isActive')->willReturn(false);

		return new BookingService(
			$this->journals,
			$this->createMock(JournalLineMapper::class),
			$this->txs,
			$accounts,
			$this->createMock(AttachmentStorageService::class),
			$periods,
			$this->createMock(AuditService::class),
			$this->createMock(EntryNumberService::class),
			$runner,
			$this->createMock(IL10N::class),
			ClubCurrencyStub::of($this),
			proposals: $withProposals ? $this->proposals : null,
		);
	}

	/** Eingang über 1.240,00 €, optional schon einem Buchungssatz zugeordnet. */
	private function transaction(?int $journalId = null): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(5);
		$tx->setUserId('__verein__');
		$tx->setBookingDate('2026-03-01');
		$tx->setAmountCents(124000);
		$tx->setJournalId($journalId);
		$tx->setStatus($journalId === null ? 'unassigned' : 'assigned');
		return $tx;
	}

	private const PARTS = [
		['accountId' => 4000, 'amountCents' => 100000],
		['accountId' => 4100, 'amountCents' => 24000],
	];

	/**
	 * @param list<int> $reopened Vorschläge, die die alte Buchung erfüllt hatte
	 */
	private function beobachteVorschlaege(array $reopened = [3]): void {
		$this->proposals->method('markBooked')->willReturnCallback(function (string $userId, array $ids, int $journalId): void {
			$this->calls[] = 'markBooked ' . implode(',', $ids) . ' ' . $journalId;
		});
		$this->proposals->method('reopenForJournal')->willReturnCallback(function (string $userId, int $journalId) use ($reopened): array {
			$this->calls[] = 'reopen ' . $journalId;
			return $reopened;
		});
	}

	public function testZuordnungMitVorschlaegenMarkiertImSelbenAblauf(): void {
		$tx = $this->transaction();
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [5, 6], self::NEW_JOURNAL, $this->identicalTo($tx))
			->willReturnCallback(function (string $userId, array $ids, int $journalId, BankTransaction $booked): void {
				// Die Bankzeile zeigt beim Markieren schon auf die neue Buchung.
				$this->assertSame(self::NEW_JOURNAL, $booked->getJournalId());
				$this->calls[] = 'markBooked ' . $journalId;
			});

		$this->service()->assignParts($tx, self::PARTS, [5, 6]);

		$this->assertSame(['updateTx', 'markBooked ' . self::NEW_JOURNAL], $this->calls);
	}

	public function testEinzelzuordnungReichtVorschlaegeDurch(): void {
		$this->proposals->expects($this->once())->method('markBooked')->with('__verein__', [7], self::NEW_JOURNAL, $this->anything());
		$this->service()->assign($this->transaction(), 4000, null, [7]);
	}

	public function testStandGehtMitDenVorschlaegenAnDenDienst(): void {
		$versions = [5 => '2027-01-01T10:00:00+00:00', 6 => '2027-01-01T10:00:01+00:00'];
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [5, 6], self::NEW_JOURNAL, $this->anything(), $versions);
		$this->service()->assignParts($this->transaction(), self::PARTS, [5, 6], $versions);
	}

	public function testEinzelzuordnungReichtStandDurch(): void {
		$versions = [7 => '2027-01-01T10:00:00+00:00'];
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [7], self::NEW_JOURNAL, $this->anything(), $versions);
		$this->service()->assign($this->transaction(), 4000, null, [7], $versions);
	}

	/** Neu-Zuordnung ohne eigene Vorschläge übernimmt die alten ohne Prüfung des Stands. */
	public function testUebernommeneVorschlaegeOhneStand(): void {
		$this->beobachteVorschlaege([5, 6]);
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [5, 6], self::NEW_JOURNAL, $this->anything(), null);
		$this->service()->assign($this->transaction(self::OLD_JOURNAL), 4200);
	}

	public function testOhneVorschlaegeKeinMarkieren(): void {
		$this->proposals->expects($this->never())->method('markBooked');
		$this->service()->assignParts($this->transaction(), self::PARTS);
		$this->service()->assign($this->transaction(), 4000);
	}

	public function testOhneDienstGehtZuordnungOhneVorschlaegeDurch(): void {
		$tx = $this->service(withProposals: false)->assign($this->transaction(), 4000);
		$this->assertSame('assigned', $tx->getStatus());
	}

	public function testVorschlaegeOhneDienstSindEinFehler(): void {
		$this->txs->expects($this->never())->method('update');
		try {
			$this->service(withProposals: false)->assignParts($this->transaction(), self::PARTS, [5]);
			$this->fail('keine Ausnahme');
		} catch (\LogicException $e) {
			// Genau LogicException: InvalidArgumentException (eine Unterklasse)
			// würde der Controller als Eingabefehler 400 melden.
			$this->assertSame(\LogicException::class, $e::class);
		}
	}

	public function testAufhebenOeffnetWieder(): void {
		$this->beobachteVorschlaege();
		$this->proposals->expects($this->once())->method('reopenForJournal')->with('__verein__', self::OLD_JOURNAL);

		$this->service()->unassign($this->transaction(self::OLD_JOURNAL));

		$this->assertSame(['reopen ' . self::OLD_JOURNAL, 'deleteJournal ' . self::OLD_JOURNAL, 'updateTx'], $this->calls);
	}

	public function testNeuzuordnungOeffnetErstUndMarkiertDann(): void {
		$this->beobachteVorschlaege();

		$this->service()->assignParts($this->transaction(self::OLD_JOURNAL), self::PARTS, [5, 6]);

		$this->assertSame([
			'reopen ' . self::OLD_JOURNAL,
			'deleteJournal ' . self::OLD_JOURNAL,
			'updateTx',
			'markBooked 5,6 ' . self::NEW_JOURNAL,
		], $this->calls);
	}

	public function testNeuzuordnungOhneIdsUebernimmtDieVorschlaegeDerAltenBuchung(): void {
		// Gleiche Bankzeile, gleiches Geld: wer nur das Konto ändert, bucht die
		// Vorschläge nicht ab - sie wandern mit an die neue Buchung.
		$this->beobachteVorschlaege([5, 6]);
		$tx = $this->transaction(self::OLD_JOURNAL);
		$this->proposals->expects($this->once())->method('markBooked')
			->with('__verein__', [5, 6], self::NEW_JOURNAL, $this->identicalTo($tx));

		$this->service()->assign($tx, 4200);
	}

	public function testExpliziteIdsErsetzenDieAlteVerknuepfung(): void {
		$this->beobachteVorschlaege([5, 6]);

		$this->service()->assignParts($this->transaction(self::OLD_JOURNAL), self::PARTS, [7]);

		$this->assertSame([
			'reopen ' . self::OLD_JOURNAL,
			'deleteJournal ' . self::OLD_JOURNAL,
			'updateTx',
			'markBooked 7 ' . self::NEW_JOURNAL,
		], $this->calls);
	}

	public function testNeuzuordnungOhneVorschlaegeWieBisher(): void {
		$this->proposals->expects($this->once())->method('reopenForJournal')->willReturn([]);
		$this->proposals->expects($this->never())->method('markBooked');

		$tx = $this->service()->assign($this->transaction(self::OLD_JOURNAL), 4200);

		$this->assertSame(self::NEW_JOURNAL, $tx->getJournalId());
	}

	public function testAufhebenLiefertDieWiederGeoeffnetenVorschlaege(): void {
		$this->beobachteVorschlaege([5, 6]);

		$result = $this->service()->unassignWithProposals($this->transaction(self::OLD_JOURNAL));

		$this->assertSame([5, 6], $result['reopenedProposalIds']);
		$this->assertSame('unassigned', $result['tx']->getStatus());
	}

	public function testAufhebenOhneVorschlaegeLiefertLeereListe(): void {
		$this->proposals->expects($this->once())->method('reopenForJournal')->willReturn([]);

		$result = $this->service()->unassignWithProposals($this->transaction(self::OLD_JOURNAL));

		$this->assertSame([], $result['reopenedProposalIds']);
	}

	public function testAufhebenOhneBuchungFragtNichtNach(): void {
		$this->proposals->expects($this->never())->method('reopenForJournal');

		$result = $this->service()->unassignWithProposals($this->transaction());

		$this->assertSame([], $result['reopenedProposalIds']);
	}

	public function testKonfliktLaeuftDurch(): void {
		$this->proposals->method('markBooked')->willThrowException(new ConflictException('geändert'));
		$this->expectException(ConflictException::class);
		$this->service()->assignParts($this->transaction(), self::PARTS, [5, 6]);
	}
}
