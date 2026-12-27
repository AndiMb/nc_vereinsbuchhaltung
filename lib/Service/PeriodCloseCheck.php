<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;

/**
 * Was vor dem Abschluss eines Geschäftsjahres noch offen ist.
 *
 * Bewusst nur Auskunft, keine Sperre: ein Umsatz kann absichtlich offen
 * bleiben, und ob der Abschluss trotzdem richtig ist, entscheidet der Mensch.
 * Danach lässt sich in dem Zeitraum aber nichts mehr zuordnen oder anhängen,
 * deshalb nennt der Dialog es vorher.
 */
class PeriodCloseCheck {

	/** Höchstens so viele Buchungen zählt der Beleghinweis. */
	private const MAX_JOURNALS = 100000;

	public function __construct(
		private PeriodService $periods,
		private BankTransactionMapper $transactions,
		private JournalMapper $journals,
		private AttachmentMapper $attachments,
		private ClubClock $clock,
	) {
	}

	/**
	 * @return array{running: bool, unassigned: int, withoutReceipt: int} running: der letzte Tag des
	 *                                                                    Zeitraums ist noch nicht vorbei; withoutReceipt ohne Eröffnungsbuchungen
	 * @throws \OCA\Vereinsbuchhaltung\Exception\PeriodNotFoundException
	 */
	public function run(string $userId, int $periodId): array {
		$period = $this->periods->find($userId, $periodId);
		$from = $period->getStartDate();
		$to = $period->getEndDate();

		$withReceipt = $this->attachments->countByUser($userId, $from, $to);
		$withoutReceipt = array_filter(
			$this->journals->findAll($userId, self::MAX_JOURNALS, 0, $from, $to),
			static fn (Journal $journal): bool => $journal->getDocumentRef() !== JournalMapper::OPENING_REF
				&& !isset($withReceipt[$journal->getId()]),
		);

		return [
			'running' => $this->clock->today() <= $to,
			'unassigned' => count($this->transactions->findUnassignedInRange($userId, $from, $to)),
			'withoutReceipt' => count($withoutReceipt),
		];
	}
}
