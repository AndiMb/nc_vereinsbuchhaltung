<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ClaimPaymentReverter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Verschwindet der Buchungssatz, der eine Forderung bezahlt hat (Buchung
 * gelöscht, Zuordnung des Umsatzes entfernt oder geändert), ist die Forderung
 * wieder offen – sonst bliebe sie „bezahlt“ ohne Buchung und würde nie wieder
 * eingefordert.
 */
class ClaimPaymentReverterTest extends TestCase {

	private OpenItemMapper&MockObject $openItems;
	private AuditService&MockObject $audit;
	/** @var list<OpenItem> */
	private array $updated = [];

	protected function setUp(): void {
		$this->openItems = $this->createMock(OpenItemMapper::class);
		$this->openItems->method('update')->willReturnCallback(function (OpenItem $item): OpenItem {
			$this->updated[] = $item;
			return $item;
		});
		$this->audit = $this->createMock(AuditService::class);
	}

	private function reverter(): ClaimPaymentReverter {
		return new ClaimPaymentReverter($this->openItems, $this->audit);
	}

	private function item(int $id, string $status, bool $claim = true): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setStatus($status);
		$item->setAmountCents(2500);
		$item->setPaidJournalId(42);
		$item->setSettledAt('2026-11-01T10:00:00+00:00');
		$item->setSettledBy('berta');
		if ($claim) {
			$item->setMemberId(7);
			$item->setType(OpenItem::TYPE_FEE);
		}
		return $item;
	}

	public function testOhneBezahltePostenGeschiehtNichts(): void {
		$this->openItems->method('findByPaidJournal')->with(42)->willReturn([]);
		$this->openItems->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('log');

		$this->assertSame(0, $this->reverter()->revertForJournal(42));
	}

	public function testBezahlteForderungenSindWiederOffen(): void {
		// Sammelgutschrift: ein Buchungssatz hat zwei Forderungen bezahlt.
		$this->openItems->method('findByPaidJournal')->with(42)->willReturn([$this->item(1, 'paid'), $this->item(2, 'paid')]);
		$this->audit->expects($this->exactly(2))->method('log');

		$this->assertSame(2, $this->reverter()->revertForJournal(42));

		$this->assertCount(2, $this->updated);
		foreach ($this->updated as $item) {
			$this->assertSame('open', $item->getStatus());
			$this->assertNull($item->getPaidJournalId());
			$this->assertNull($item->getSettledAt());
			$this->assertNull($item->getSettledBy());
		}
	}

	public function testErlassBleibtUndVerliertNurDenVerweis(): void {
		$this->openItems->method('findByPaidJournal')->willReturn([$this->item(1, 'waived')]);
		$this->audit->expects($this->never())->method('log');

		$this->assertSame(0, $this->reverter()->revertForJournal(42));

		$this->assertSame('waived', $this->updated[0]->getStatus());
		$this->assertNull($this->updated[0]->getPaidJournalId());
		$this->assertSame('berta', $this->updated[0]->getSettledBy());
	}

	public function testVonHandBezahlterFreierPostenBleibtBezahlt(): void {
		$this->openItems->method('findByPaidJournal')->willReturn([$this->item(1, 'paid', false)]);

		$this->assertSame(0, $this->reverter()->revertForJournal(42));

		$this->assertSame('paid', $this->updated[0]->getStatus());
		$this->assertNull($this->updated[0]->getPaidJournalId());
	}
}
