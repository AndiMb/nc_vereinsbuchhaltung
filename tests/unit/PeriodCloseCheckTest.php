<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\PeriodCloseCheck;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Was der Abschluss-Dialog vor dem Festschreiben nennt. */
class PeriodCloseCheckTest extends TestCase {

	/** @return array<string, array{string, bool}> */
	public static function days(): array {
		return [
			'mitten im Jahr' => ['2026-06-15', true],
			'letzter Tag' => ['2026-12-31', true],
			'Tag danach' => ['2027-01-01', false],
		];
	}

	#[DataProvider('days')]
	public function testErkenntDenLaufendenZeitraum(string $today, bool $running): void {
		$this->assertSame($running, $this->check($today)->run('book', 3)['running']);
	}

	public function testZaehltOffeneUmsaetzeUndBuchungenOhneBeleg(): void {
		$result = $this->check('2027-01-01', [
			$this->journal(1, null),
			$this->journal(2, 'R-17'),
			$this->journal(3, null),
			// Eine Eröffnungsbuchung hat keinen Beleg und braucht keinen.
			$this->journal(4, JournalMapper::OPENING_REF),
		], [1 => ['count' => 1, 'firstId' => 9]], [new BankTransaction(), new BankTransaction()])->run('book', 3);

		$this->assertSame(['running' => false, 'unassigned' => 2, 'withoutReceipt' => 2], $result);
	}

	private function journal(int $id, ?string $ref): Journal {
		$journal = new Journal();
		$journal->setId($id);
		$journal->setDocumentRef($ref);
		return $journal;
	}

	/**
	 * @param list<Journal> $journals
	 * @param array<int, array{count: int, firstId: int}> $receipts
	 * @param list<BankTransaction> $open
	 */
	private function check(string $today, array $journals = [], array $receipts = [], array $open = []): PeriodCloseCheck {
		$period = new Period();
		$period->setStartDate('2026-01-01');
		$period->setEndDate('2026-12-31');
		$periods = $this->createMock(PeriodService::class);
		$periods->method('find')->with('book', 3)->willReturn($period);
		$transactions = $this->createMock(BankTransactionMapper::class);
		$transactions->method('findUnassignedInRange')->with('book', '2026-01-01', '2026-12-31')->willReturn($open);
		$journalMapper = $this->createMock(JournalMapper::class);
		$journalMapper->method('findAll')->with('book', $this->anything(), 0, '2026-01-01', '2026-12-31')->willReturn($journals);
		$attachments = $this->createMock(AttachmentMapper::class);
		$attachments->method('countByUser')->with('book', '2026-01-01', '2026-12-31')->willReturn($receipts);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime($today . ' 12:00:00', new \DateTimeZone('UTC')));
		return new PeriodCloseCheck($periods, $transactions, $journalMapper, $attachments, new ClubClock($time));
	}
}
