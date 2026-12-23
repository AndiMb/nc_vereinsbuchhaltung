<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\DonationMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLine;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationLedger;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptSettings;
use PHPUnit\Framework\TestCase;

/** Eingezogene Spenden (#406) im Spendenbuch: jede genau einmal, auch wenn ein Sammeleinzug mehrere enthält. */
class DonationLedgerTest extends TestCase {

	/** @param list<OpenItem> $items */
	private function ledger(array $items, array $claimedCents, int $credit = 10000): DonationLedger {
		$settings = $this->createMock(DonationReceiptSettings::class);
		$settings->method('donationAccountIds')->willReturn([50]);
		$journal = new Journal();
		$journal->setId(200);
		$journal->setDate('2026-03-15');
		$journals = $this->createMock(JournalMapper::class);
		$journals->method('findByIds')->willReturnCallback(static fn (string $user, array $ids): array => array_intersect_key([200 => $journal], array_flip($ids)));
		$line = new JournalLine();
		$line->setJournalId(200);
		$line->setAccountId(50);
		$line->setDebitCents(0);
		$line->setCreditCents($credit);
		$lines = $this->createMock(JournalLineMapper::class);
		$lines->method('findJournalIdsForAccounts')->willReturn([200]);
		$lines->method('findByJournals')->willReturn([200 => [$line]]);
		$openItems = $this->createMock(OpenItemMapper::class);
		$openItems->method('findByMember')->willReturn($items);
		$openItems->method('findBookedDonations')->willReturn($items);
		$openItems->method('donationCentsByJournal')->willReturn($claimedCents);
		return new DonationLedger($settings, $this->createMock(DonationMapper::class), $journals, $lines, $openItems);
	}

	private function item(int $id, int $cents, string $type = OpenItem::TYPE_DONATION, string $status = 'paid', ?int $journalId = 200): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setMemberId(7);
		$item->setType($type);
		$item->setStatus($status);
		$item->setAmountCents($cents);
		$item->setPaidJournalId($journalId);
		$item->setDescription('Spende');
		return $item;
	}

	public function testSammeleinzugMitSpendenBrauchtKeineZuordnungMehr(): void {
		$this->assertSame([], $this->ledger([], [200 => 10000])->inYear(2026));
	}

	/** Enthält die Buchung außerdem eine von Hand zuzuordnende Spende, bleibt nur dieser Rest. */
	public function testRestDerBuchungBleibtZuzuordnen(): void {
		$rows = $this->ledger([], [200 => 6000])->inYear(2026);

		$this->assertSame([4000], array_column($rows, 'amountCents'));
	}

	public function testNurVerbuchteSpendenZaehlenFuerDieBestaetigung(): void {
		$claims = $this->ledger([
			$this->item(1, 2500),
			$this->item(2, 3000, OpenItem::TYPE_CONTRIBUTION),
			$this->item(3, 1000, status: 'open', journalId: null),
			$this->item(4, 1500, journalId: null),
		], [])->claimsOf(7);

		$this->assertSame([['openItemId' => 1, 'type' => 'spende', 'date' => '2026-03-15', 'amountCents' => 2500, 'description' => 'Spende', 'waiver' => false]], $claims);
	}

	public function testJahreslisteNenntDenSpender(): void {
		$rows = $this->ledger([$this->item(1, 2500), $this->item(2, 1000)], [])->claimsInYear(2026);

		$this->assertSame([1, 2], array_map(static fn (array $r): int => $r['entry']['openItemId'], $rows));
		$this->assertSame([7, 7], array_column($rows, 'memberId'));
	}
}
