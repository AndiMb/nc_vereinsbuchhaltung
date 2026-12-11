<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Invoice;
use OCA\Vereinsbuchhaltung\Db\InvoiceLine;
use OCA\Vereinsbuchhaltung\Db\InvoiceLineMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceMapper;
use OCA\Vereinsbuchhaltung\Db\InvoicePayment;
use OCA\Vereinsbuchhaltung\Db\InvoicePaymentMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Exception\PaymentTransferredException;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoiceCredit;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Das Zahlungsbuch der Rechnungen: hält fest, welche Zahlung welchen Teil
 * einer Rechnung ausgeglichen hat, und führt den offenen Posten und den Status
 * der Rechnung mit.
 *
 * Bewusst ohne Abhängigkeit zu BookingService und JournalService: beide rufen
 * {@see revertForJournal()} auf, wenn ein Buchungssatz verschwindet, und der
 * Weg zurück wäre ein Zirkelschluss. Gebucht wird anderswo
 * ({@see InvoicePaymentService}); hier steht nur die Buchführung über die
 * Zahlungen.
 *
 * Aufteilung auf die Erlöskonten: Jede Zahlung verteilt sich im Verhältnis des
 * noch nicht ausgeglichenen Anteils der Konten. Bei der letzten Zahlung bleibt
 * damit genau der Rest übrig, und die Summe je Konto entspricht am Ende exakt
 * den Rechnungspositionen.
 *
 * Rabattkonto (#403): Ist eines eingestellt, gehört zu jeder Zahlung eine
 * Begleitbuchung „Rabattkonto an Erlöskonto" über den anteiligen Rabatt der
 * Positionen ({@see discountParts()}). Die Zahlung selbst bleibt, wie sie ist;
 * das Erlöskonto zeigt danach den vollen Preis. Verschwindet die Zahlung,
 * nennt {@see revertForJournal()} die Begleitbuchung, damit der Aufrufer sie
 * mit entfernt.
 */
class InvoicePaymentLedger {

	public function __construct(
		private InvoicePaymentMapper $payments,
		private InvoiceMapper $invoices,
		private OpenItemMapper $openItems,
		private InvoiceLineMapper $lines,
		private InvoiceSettings $settings,
		private ?IL10N $l10n = null,
		// Kostenstellen der Rechnungszeilen (Issue #332); ohne den Helfer bleibt
		// jede Zahlung ohne Kostenstelle, wie zuvor.
		private ?CostCenterDefaults $costCenterDefaults = null,
		// Dimension je Wert und deren Reihenfolge (#354).
		private ?DimensionService $dimensions = null,
	) {
	}

	/**
	 * Noch nicht ausgeglichener Betrag je Erlöskonto.
	 *
	 * @return array<int, int> Konto-ID => Cent
	 */
	public function remainingWeights(Invoice $invoice): array {
		$weights = [];
		$lines = $this->lines->findByInvoice((int)$invoice->getId());
		foreach ($lines as $line) {
			$accountId = $line->getAccountId();
			if ($accountId === null) {
				continue;
			}
			$weights[$accountId] = ($weights[$accountId] ?? 0) + $line->getLineNetCents();
		}
		// Regelbesteuerung: die Umsatzsteuer je Satz gehört auf das Umsatzsteuerkonto.
		if ($invoice->getTaxMode() === Invoice::TAX_REGULAR) {
			$totals = InvoiceCalculator::totals(array_map(static fn (InvoiceLine $l): array => [
				'lineNetCents' => $l->getLineNetCents(),
				'taxRateBp' => $l->getTaxRateBp(),
				'taxCategory' => $l->getTaxCategory(),
			], $lines), Invoice::TAX_REGULAR);
			foreach ($totals['taxBreakdown'] as $group) {
				if ($group['taxCents'] === 0) {
					continue;
				}
				$vatAccount = $this->settings->vatAccountId($group['rateBp']);
				if ($vatAccount === null) {
					throw new \InvalidArgumentException($this->msg('Für den Steuersatz %s Prozent ist kein Umsatzsteuerkonto eingestellt.', [rtrim(rtrim(number_format($group['rateBp'] / 100, 2, ',', ''), '0'), ',')]));
				}
				$weights[$vatAccount] = ($weights[$vatAccount] ?? 0) + $group['taxCents'];
			}
		}
		foreach ($this->payments->findByInvoice((int)$invoice->getId()) as $payment) {
			foreach ($payment->partsMap() as $accountId => $cents) {
				if (isset($weights[$accountId])) {
					$weights[$accountId] -= $cents;
				}
			}
		}
		return array_map(static fn (int $w): int => max(0, $w), $weights);
	}

	/**
	 * Verteilt eine Zahlung auf die Erlöskonten, ohne dass ein Cent verloren geht.
	 *
	 * @return array<int, int> Konto-ID => Cent, nur Konten mit Betrag
	 * @throws \InvalidArgumentException wenn die Zahlung den offenen Rest übersteigt
	 */
	public function allocate(Invoice $invoice, int $amountCents): array {
		$remaining = $this->remainingWeights($invoice);
		if ($amountCents > array_sum($remaining)) {
			throw new \InvalidArgumentException($this->msg('Die Zahlung übersteigt den offenen Rest der Rechnung.'));
		}
		$accounts = array_keys($remaining);
		$shares = InvoiceCalculator::allocate($amountCents, array_values($remaining));
		$parts = [];
		foreach ($accounts as $i => $accountId) {
			if ($shares[$i] > 0) {
				$parts[(int)$accountId] = $shares[$i];
			}
		}
		return $parts;
	}

	/**
	 * Der Rabatt, den die Begleitbuchung dieser Zahlung umbucht (#403).
	 *
	 * Rabatt einer Position ist Menge × Einzelpreis minus ihr Netto. Eine
	 * Teilzahlung nimmt den Rabatt im Verhältnis ihres Betrags zum
	 * Rechnungsbetrag mit, die letzte Zahlung den ganzen Rest: am Ende steht je
	 * Erlöskonto genau der Rabatt seiner Positionen auf dem Rabattkonto.
	 * Positionen, die selbst auf das Rabattkonto buchen, zählen nicht.
	 *
	 * @param OpenItem $item der offene Posten vor dieser Zahlung
	 * @return array{accountId: int, parts: array<int, int>}|null Rabattkonto und Erlöskonto-ID => Cent; null, wenn nichts umzubuchen ist
	 */
	public function discountParts(Invoice $invoice, OpenItem $item, int $amountCents): ?array {
		$discountAccountId = $this->settings->discountAccountId();
		if ($discountAccountId === null || $invoice->isCredit() || $amountCents <= 0) {
			return null;
		}
		$total = [];
		foreach ($this->discountLines($invoice, $discountAccountId) as $line) {
			$total[$line['accountId']] = ($total[$line['accountId']] ?? 0) + $line['discountCents'];
		}
		if ($total === []) {
			return null;
		}
		$remaining = $total;
		foreach ($this->payments->findByInvoice((int)$invoice->getId()) as $payment) {
			foreach ($payment->discountPartsMap() as $accountId => $cents) {
				if (isset($remaining[$accountId])) {
					$remaining[$accountId] = max(0, $remaining[$accountId] - $cents);
				}
			}
		}
		if ($amountCents >= $item->remainingCents()) {
			$parts = $remaining;
		} else {
			$gross = $invoice->getGrossCents();
			if ($gross <= 0) {
				return null;
			}
			$share = min(array_sum($remaining), InvoiceCalculator::roundDiv($amountCents * array_sum($total), $gross));
			$parts = array_combine(array_keys($remaining), InvoiceCalculator::allocate($share, array_values($remaining)));
		}
		$parts = array_filter($parts, static fn (int $cents): bool => $cents > 0);
		return $parts === [] ? null : ['accountId' => $discountAccountId, 'parts' => $parts];
	}

	/**
	 * Kostenstellen der Begleitbuchung (#403): je Erlöskonto und für das
	 * Rabattkonto, gewichtet mit dem Rabatt der Positionen. So mindert der
	 * Rabatt dieselbe Kostenstelle, der der volle Erlös zugeordnet ist.
	 *
	 * @param array<int, int> $parts Erlöskonto-ID => Cent, aus {@see discountParts()}
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>> Konto-ID => Anteile; Konten ohne Kostenstelle fehlen
	 */
	public function discountCostCenterShares(Invoice $invoice, int $discountAccountId, array $parts): array {
		$lines = [];
		foreach ($this->discountLines($invoice, $discountAccountId) as $line) {
			$lines[] = ['accountId' => $line['accountId'], 'lineNetCents' => $line['discountCents'], 'defaults' => $line['defaults']];
			// Dieselbe Zeile noch einmal für das Rabattkonto, das alle Rabatte trägt.
			if (isset($parts[$line['accountId']])) {
				$lines[] = ['accountId' => $discountAccountId, 'lineNetCents' => $line['discountCents'], 'defaults' => $line['defaults']];
			}
		}
		return $this->sharesFor($lines, $parts + [$discountAccountId => array_sum($parts)]);
	}

	/**
	 * Positionen mit Rabatt und Erlöskonto, ohne die, die selbst auf das Rabattkonto buchen.
	 *
	 * @return list<array{accountId: int, discountCents: int, defaults: list<int>}>
	 */
	private function discountLines(Invoice $invoice, int $discountAccountId): array {
		$out = [];
		foreach ($this->lines->findByInvoice((int)$invoice->getId()) as $line) {
			$accountId = $line->getAccountId();
			if ($accountId === null || $accountId === $discountAccountId || $line->getDiscountBp() <= 0) {
				continue;
			}
			$base = InvoiceCalculator::roundDiv($line->getQuantityE4() * $line->getUnitPriceCents(), 10_000);
			$discount = $base - $line->getLineNetCents();
			if ($discount > 0) {
				$out[] = ['accountId' => (int)$accountId, 'discountCents' => $discount, 'defaults' => $line->getDefaultsList()];
			}
		}
		return $out;
	}

	/**
	 * Anteile der Kostenstellen an einer Zahlung, je Erlöskonto (Issue #332).
	 *
	 * Zweiter Schritt nach {@see allocate()}: dessen Aufteilung auf die
	 * Erlöskonten bleibt unverändert, hier wird nur der Betrag je Konto auf die
	 * Kostenstellen der Rechnungszeilen dieses Kontos verteilt.
	 *
	 * @param array<int, int> $parts Konto-ID => Cent, aus {@see allocate()}
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>> Konto-ID => Anteile; Konten ohne Kostenstelle fehlen
	 */
	public function costCenterShares(Invoice $invoice, array $parts): array {
		return $this->sharesFor(array_map(static fn (InvoiceLine $line): array => [
			'accountId' => $line->getAccountId(),
			'lineNetCents' => $line->getLineNetCents(),
			'defaults' => $line->getDefaultsList(),
		], $this->lines->findByInvoice((int)$invoice->getId())), $parts);
	}

	/**
	 * @param list<array{accountId:?int, lineNetCents:int, defaults:list<int>}> $lines
	 * @param array<int, int> $parts Konto-ID => Cent
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>>
	 */
	private function sharesFor(array $lines, array $parts): array {
		if ($this->costCenterDefaults === null || $this->dimensions === null) {
			return [];
		}
		$usable = $this->costCenterDefaults->usableIds(Application::BOOK);
		if ($usable === []) {
			return [];
		}
		// Ein Erlöskonto, das inzwischen keine Kostenstelle mehr trägt (Kontotyp
		// geändert), bleibt ohne: der Schreiber lehnte die Verteilung sonst ab,
		// und die Zahlung scheiterte an einer Vorgabe.
		$defaults = $this->costCenterDefaults;
		$carrying = array_filter(
			$parts,
			static fn (int $accountId): bool => $defaults->carries(Application::BOOK, $accountId),
			ARRAY_FILTER_USE_KEY,
		);
		$order = array_map(static fn ($dimension): int => (int)$dimension->getId(), $this->dimensions->all(Application::BOOK));
		return self::sharesByDimensions($lines, $carrying, $usable, $this->dimensions->valueDimensions(Application::BOOK), $order);
	}

	/**
	 * Wie {@see sharesByCostCenter()}, aber je Dimension (#354): jede Dimension
	 * verteilt den gezahlten Betrag für sich voll, mit dem Wert, den die Zeile
	 * in dieser Dimension trägt. Die Anteile eines Kontos stehen hintereinander,
	 * Dimension für Dimension; je Dimension ergeben sie höchstens den gezahlten
	 * Betrag, so dass nichts doppelt zählt.
	 *
	 * @param list<array{accountId:?int, lineNetCents:int, defaults:list<int>}> $lines
	 * @param array<int, int> $parts Konto-ID => gezahlte Cent
	 * @param list<int> $usableIds Werte, die sich neu zuordnen lassen
	 * @param array<int, int> $dimensionOf Wert-ID => Dimensions-ID; Werte außerhalb zählen nicht
	 * @param list<int>|null $dimensionOrder Dimensions-IDs in ihrer Reihenfolge; ohne: aufsteigend nach ID
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>>
	 */
	public static function sharesByDimensions(array $lines, array $parts, array $usableIds, array $dimensionOf, ?array $dimensionOrder = null): array {
		$dimensionIds = array_values(array_unique($dimensionOf));
		sort($dimensionIds);
		if ($dimensionOrder !== null) {
			$rank = array_flip($dimensionOrder);
			usort($dimensionIds, static fn (int $a, int $b): int => [$rank[$a] ?? PHP_INT_MAX, $a] <=> [$rank[$b] ?? PHP_INT_MAX, $b]);
		}
		$out = [];
		foreach ($dimensionIds as $dimensionId) {
			$single = [];
			foreach ($lines as $line) {
				$value = null;
				foreach ($line['defaults'] as $valueId) {
					if (($dimensionOf[$valueId] ?? null) === $dimensionId) {
						$value = $valueId;
						break;
					}
				}
				$single[] = ['accountId' => $line['accountId'], 'lineNetCents' => $line['lineNetCents'], 'bookingCostCenterId' => $value];
			}
			foreach (self::sharesByCostCenter($single, $parts, $usableIds) as $accountId => $allocations) {
				$out[$accountId] = array_merge($out[$accountId] ?? [], $allocations);
			}
		}
		return $out;
	}

	/**
	 * Verteilt den gezahlten Betrag je Erlöskonto anteilig auf die
	 * Kostenstellen der Rechnungszeilen.
	 *
	 * Gewicht ist der Nettobetrag der Zeilen je Kostenstelle, saldiert: eine
	 * Rabattzeile mindert den Anteil ihrer Kostenstelle, ein negativer Saldo
	 * zählt als 0. Zeilen ohne –
	 * oder mit nicht nutzbarer – Kostenstelle bilden eine Gruppe „ohne“, deren
	 * Anteil keiner Kostenstelle zugeordnet wird. Verteilt wird wie bei den
	 * Erlöskonten nach dem größten Rest: die Anteile eines Kontos ergeben
	 * zusammen nie mehr als den gezahlten Betrag, und sind alle Zeilen einer
	 * Kostenstelle zugeordnet, ergeben sie ihn genau. Jede Zahlung wird für
	 * sich verteilt; über mehrere Teilzahlungen kann die Summe je Kostenstelle
	 * deshalb um höchstens einen Cent je Zahlung vom rechnerischen Anteil
	 * abweichen.
	 *
	 * @param list<array{accountId:?int, lineNetCents:int, bookingCostCenterId:?int}> $lines
	 * @param array<int, int> $parts Konto-ID => gezahlte Cent
	 * @param list<int> $usableIds Kostenstellen, die sich neu zuordnen lassen
	 * @return array<int, list<array{costCenterId:int, amountCents:int}>>
	 */
	public static function sharesByCostCenter(array $lines, array $parts, array $usableIds): array {
		// Je Konto: Kostenstelle (0 = ohne) => Netto, in der Reihenfolge der Zeilen.
		$weights = [];
		foreach ($lines as $line) {
			$accountId = $line['accountId'];
			$net = (int)$line['lineNetCents'];
			if ($accountId === null || $net === 0) {
				continue;
			}
			$costCenterId = $line['bookingCostCenterId'];
			$key = $costCenterId !== null && in_array($costCenterId, $usableIds, true) ? $costCenterId : 0;
			$weights[(int)$accountId][$key] = ($weights[(int)$accountId][$key] ?? 0) + $net;
		}

		$out = [];
		foreach ($parts as $accountId => $paid) {
			$byCostCenter = array_map(static fn (int $net): int => max(0, $net), $weights[(int)$accountId] ?? []);
			$withCostCenter = $byCostCenter;
			unset($withCostCenter[0]);
			if ($paid <= 0 || array_sum($withCostCenter) <= 0) {
				continue;
			}
			$shares = InvoiceCalculator::allocate((int)$paid, array_values($byCostCenter));
			$allocations = [];
			foreach (array_keys($byCostCenter) as $index => $costCenterId) {
				if ($costCenterId !== 0 && $shares[$index] > 0) {
					$allocations[] = ['costCenterId' => $costCenterId, 'amountCents' => $shares[$index]];
				}
			}
			if ($allocations !== []) {
				$out[(int)$accountId] = $allocations;
			}
		}
		return $out;
	}

	/**
	 * Verbucht eine Zahlung im Zahlungsbuch.
	 *
	 * @param array<int, int> $parts Konto-ID => Cent
	 * @param int|null $discountJournalId Begleitbuchung „Rabattkonto an Erlöskonto" (#403)
	 * @param array<int, int> $discountParts Erlöskonto-ID => umgebuchter Rabatt in Cent
	 */
	public function record(Invoice $invoice, OpenItem $item, int $amountCents, ?int $bankTxId, ?int $journalId, array $parts, string $actor, ?int $discountJournalId = null, array $discountParts = []): InvoicePayment {
		$now = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM); // UTC-Zeitstempel (#263)
		$payment = new InvoicePayment();
		$payment->setInvoiceId((int)$invoice->getId());
		$payment->setOpenItemId((int)$item->getId());
		$payment->setBankTxId($bankTxId);
		$payment->setJournalId($journalId);
		$payment->setAmountCents($amountCents);
		$payment->setParts(json_encode($parts) ?: null);
		if ($discountJournalId !== null) {
			$payment->setDiscountJournalId($discountJournalId);
			$payment->setDiscountParts(json_encode($discountParts) ?: null);
		}
		$payment->setCreatedAt($now);
		$payment->setCreatedBy($actor);
		$payment = $this->payments->insert($payment);

		$item->setSettledCents($item->getSettledCents() + $amountCents);
		if ($item->remainingCents() === 0) {
			$item->setStatus('paid');
			$item->setPaidJournalId($journalId);
			$item->setSettledAt($now);
			$item->setSettledBy($actor);
			if ($invoice->getStatus() !== Invoice::STATUS_CANCELLED) {
				$invoice->setStatus(Invoice::STATUS_PAID);
				$invoice->setUpdatedAt($now);
				$this->invoices->update($invoice);
			}
		}
		$this->openItems->update($item);
		return $payment;
	}

	/**
	 * Nimmt die Zahlungen zurück, die über diesen Buchungssatz liefen. Wird
	 * aufgerufen, wenn ein Buchungssatz verschwindet (Zuordnung gelöst,
	 * Buchung gelöscht, Umsatz neu zugeordnet). Ohne Zahlung zu dem
	 * Buchungssatz passiert nichts.
	 *
	 * Verschwindet nur die Rabatt-Begleitbuchung einer Zahlung (#403), bleibt
	 * die Zahlung bestehen; sie gilt dann als ohne Rabattbuchung.
	 *
	 * @return list<int> Begleitbuchungen der zurückgenommenen Zahlungen; der Aufrufer entfernt sie
	 */
	public function revertForJournal(int $journalId): array {
		$companions = [];
		foreach ($this->payments->findByJournal($journalId) as $payment) {
			$companion = $this->revert($payment);
			if ($companion !== null && $companion !== $journalId) {
				$companions[] = $companion;
			}
		}
		foreach ($this->payments->findByDiscountJournal($journalId) as $payment) {
			$payment->setDiscountJournalId(null);
			$payment->setDiscountParts(null);
			$this->payments->update($payment);
		}
		return $companions;
	}

	/** @return int|null die Rabatt-Begleitbuchung der Zahlung (#403), die der Aufrufer entfernt */
	public function revert(InvoicePayment $payment): ?int {
		$now = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM); // UTC-Zeitstempel (#263)
		$this->assertNotTransferred($payment);
		try {
			$item = $this->openItems->find($payment->getOpenItemId());
			$item->setSettledCents(max(0, $item->getSettledCents() - $payment->getAmountCents()));
			if ($item->getStatus() === 'paid') {
				$item->setStatus('open');
				$item->setPaidJournalId(null);
				$item->setSettledAt(null);
				$item->setSettledBy(null);
			}
			$this->openItems->update($item);
		} catch (DoesNotExistException) {
		}
		try {
			$invoice = $this->invoices->find($payment->getInvoiceId());
			if ($invoice->getStatus() === Invoice::STATUS_PAID) {
				$invoice->setStatus($invoice->getSentAt() !== null ? Invoice::STATUS_SENT : Invoice::STATUS_ISSUED);
				$invoice->setUpdatedAt($now);
				$this->invoices->update($invoice);
			}
		} catch (DoesNotExistException) {
		}
		$this->payments->delete($payment);
		return $payment->getDiscountJournalId();
	}

	/**
	 * Guthaben einer stornierten Rechnung je Konto (#398): ihre Zahlungen,
	 * soweit sie noch keine andere Rechnung ausgeglichen haben.
	 *
	 * @return array<int, int> Konto-ID => Cent
	 */
	public function creditParts(int $invoiceId): array {
		return InvoiceCredit::parts($this->payments->findByInvoice($invoiceId), $this->payments->findBySourceInvoice($invoiceId));
	}

	/**
	 * Vermerkt an einer Zahlung, dass sie aus dem Guthaben einer stornierten
	 * Rechnung stammt (#398).
	 *
	 * @param array<int, int> $sourceParts Konto-ID der Quellrechnung => Cent
	 */
	public function markTransfer(InvoicePayment $payment, int $sourceInvoiceId, array $sourceParts): InvoicePayment {
		$payment->setSourceInvoiceId($sourceInvoiceId);
		$payment->setSourceParts(json_encode($sourceParts) ?: null);
		return $this->payments->update($payment);
	}

	/**
	 * Eine Zahlung, deren Geld inzwischen eine andere Rechnung ausgleicht
	 * (#398), lässt sich erst zurücknehmen, wenn die Übernahme dort
	 * zurückgenommen ist. Sonst stünde die andere Rechnung als bezahlt da, ohne
	 * dass Geld dahinter liegt.
	 *
	 * @throws PaymentTransferredException
	 */
	private function assertNotTransferred(InvoicePayment $payment): void {
		$transfers = $this->payments->findBySourceInvoice($payment->getInvoiceId());
		if ($transfers === []) {
			return;
		}
		$others = array_filter(
			$this->payments->findByInvoice($payment->getInvoiceId()),
			static fn (InvoicePayment $p): bool => $p->getId() !== $payment->getId(),
		);
		$transferred = array_sum(array_map(static fn (InvoicePayment $p): int => $p->getAmountCents(), $transfers));
		$left = array_sum(array_map(static fn (InvoicePayment $p): int => $p->getAmountCents(), $others));
		if ($left >= $transferred) {
			return;
		}
		$numbers = [];
		foreach ($transfers as $transfer) {
			try {
				$numbers[(string)$this->invoices->find($transfer->getInvoiceId())->getNumber()] = true;
			} catch (DoesNotExistException) {
			}
		}
		throw new PaymentTransferredException($this->msg(
			'Diese Zahlung gleicht inzwischen eine andere Rechnung aus (%s). Bitte nehmen Sie zuerst dort die übernommene Zahlung zurück.',
			[implode(', ', array_keys($numbers))],
		));
	}

	/** @return InvoicePayment[] */
	public function forInvoice(int $invoiceId): array {
		return $this->payments->findByInvoice($invoiceId);
	}

	/** @param list<int|string> $params */
	private function msg(string $text, array $params = []): string {
		return $this->l10n !== null ? $this->l10n->t($text, $params) : vsprintf($text, $params);
	}
}
