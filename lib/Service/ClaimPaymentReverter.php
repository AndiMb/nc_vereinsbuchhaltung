<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;

/**
 * Nimmt den Zahlungsvermerk von Forderungen zurück, wenn der Buchungssatz
 * verschwindet, der sie bezahlt hat.
 *
 * Eine Beitragsforderung wird „bezahlt“, indem ein Bankumsatz auf sie gebucht
 * wird (Zahlungseingang, SEPA-Sammelgutschrift); sie merkt sich die Buchung in
 * `paid_journal_id`. Löscht jemand diese Buchung oder nimmt die Zuordnung des
 * Umsatzes zurück, ist das Geld der Forderung nicht mehr zugeordnet – bliebe
 * sie „bezahlt“, zeigte sie auf eine Buchung, die es nicht mehr gibt, und der
 * Beitrag würde nie wieder eingefordert.
 *
 * Läuft in der Transaktion, die den Buchungssatz entfernt, und NACH den
 * Rücknahmen für Rechnungen ({@see InvoicePaymentLedger}) und Auslagen
 * ({@see ReimbursementPaymentReverter}): deren Posten sind dann schon gelöst
 * und tauchen hier nicht mehr auf.
 */
class ClaimPaymentReverter {

	public function __construct(
		private OpenItemMapper $openItems,
		private AuditService $audit,
	) {
	}

	/**
	 * @return int Anzahl der Posten, die dadurch wieder offen sind
	 */
	public function revertForJournal(int $journalId): int {
		$reopened = 0;
		foreach ($this->openItems->findByPaidJournal($journalId) as $item) {
			// Nur der Zahlungsvermerk einer Forderung hängt an der Buchung. Storno und Erlass
			// sind eigene Entscheidungen, und einen freien Posten hat jemand von Hand als
			// bezahlt vermerkt: beide bleiben, ihnen wird nur der Verweis ins Leere genommen.
			$wasPaid = $item->isClaim() && $item->getStatus() === 'paid';
			$item->setPaidJournalId(null);
			if ($wasPaid) {
				$item->setStatus('open');
				$item->setSettledAt(null);
				$item->setSettledBy(null);
			}
			$this->openItems->update($item);
			if (!$wasPaid) {
				continue;
			}
			$reopened++;
			$this->audit->log(
				'Forderung wieder offen (Buchung entfernt)',
				'open_item',
				(int)$item->getId(),
				['journalId' => $journalId, 'betrag' => $item->getAmountCents() / 100],
			);
		}
		return $reopened;
	}
}
