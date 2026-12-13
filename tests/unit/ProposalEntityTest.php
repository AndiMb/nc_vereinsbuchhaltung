<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Proposal;
use PHPUnit\Framework\TestCase;

/**
 * Der Buchungsvorschlag einer anderen App (#321): Form der Antwort der Schnittstelle.
 */
class ProposalEntityTest extends TestCase {

	private static function proposal(string $status, ?int $journalId): Proposal {
		$utc = new \DateTimeZone('UTC');
		$p = new Proposal();
		$p->setId(3);
		$p->setUserId('__verein__');
		$p->setExternalRef('vv:beitrag:2027-erw');
		$p->setProposalDate('2027-01-15');
		$p->setAmountCents(124000);
		$p->setDescription('Mitgliedsbeiträge 2027, Kategorie Erwachsene');
		$p->setAccountId(12);
		$p->setCostCenterId(null);
		$p->setGroupKey('lauf-42');
		$p->setSource('Vereinsverwaltung');
		$p->setFileId(null);
		$p->setStatus($status);
		$p->setJournalId($journalId);
		$p->setCreatedBy('vv-app');
		$p->setCreatedAt(new \DateTime('2026-12-12 10:00:00', $utc));
		$p->setUpdatedAt(new \DateTime('2026-12-12 10:05:00', $utc));
		return $p;
	}

	public function testJsonFormOffen(): void {
		$p = self::proposal(status: 'open', journalId: 77);
		$this->assertSame([
			'id' => 3, 'externalRef' => 'vv:beitrag:2027-erw', 'date' => '2027-01-15', 'amountCents' => 124000,
			'description' => 'Mitgliedsbeiträge 2027, Kategorie Erwachsene', 'accountId' => 12, 'costCenterId' => null,
			'group' => 'lauf-42', 'source' => 'Vereinsverwaltung', 'fileId' => null, 'status' => 'open',
			'journalId' => null, 'createdAt' => '2026-12-12T10:00:00+00:00', 'updatedAt' => '2026-12-12T10:05:00+00:00',
		], $p->jsonSerialize());
	}

	/** Der Stand, den die Oberfläche beim Buchen mitschickt, ist genau das gelieferte updatedAt. */
	public function testStandIstUpdatedAtDerAntwort(): void {
		$p = self::proposal(status: 'open', journalId: null);
		$this->assertSame('2026-12-12T10:05:00+00:00', $p->version());
		$this->assertSame($p->jsonSerialize()['updatedAt'], $p->version());
	}

	public function testJournalNurBeiGebucht(): void {
		$this->assertSame(77, self::proposal(status: 'booked', journalId: 77)->jsonSerialize()['journalId']);
	}
}
