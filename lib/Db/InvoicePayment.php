<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Eine Zahlung zu einer Rechnung. `parts` hält die Aufteilung auf die
 * Erlöskonten als JSON `{"<Konto-ID>": <Cent>}`.
 *
 * Ist ein Rabattkonto eingestellt (#403), gehört zur Zahlung eine
 * Begleitbuchung „Rabattkonto an Erlöskonto" (`discountJournalId`);
 * `discountParts` hält, wie viel Rabatt sie je Erlöskonto umgebucht hat.
 * Stammt die Zahlung aus dem Guthaben einer stornierten Rechnung (#398), nennt
 * `sourceInvoiceId` diese Rechnung und `sourceParts`, wie viel dabei von
 * welchem ihrer Konten kam.
 *
 * @method int getInvoiceId()
 * @method void setInvoiceId(int $invoiceId)
 * @method int getOpenItemId()
 * @method void setOpenItemId(int $openItemId)
 * @method int|null getBankTxId()
 * @method void setBankTxId(?int $bankTxId)
 * @method int|null getJournalId()
 * @method void setJournalId(?int $journalId)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string|null getParts()
 * @method void setParts(?string $parts)
 * @method int|null getDiscountJournalId()
 * @method void setDiscountJournalId(?int $discountJournalId)
 * @method string|null getDiscountParts()
 * @method void setDiscountParts(?string $discountParts)
 * @method int|null getSourceInvoiceId()
 * @method void setSourceInvoiceId(?int $sourceInvoiceId)
 * @method string|null getSourceParts()
 * @method void setSourceParts(?string $sourceParts)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 */
class InvoicePayment extends Entity implements \JsonSerializable {
	protected $invoiceId;
	protected $openItemId;
	protected $bankTxId;
	protected $journalId;
	protected $amountCents = 0;
	protected $parts;
	protected $discountJournalId;
	protected $discountParts;
	protected $createdAt;
	protected $createdBy;
	protected $sourceInvoiceId;
	protected $sourceParts;

	public function __construct() {
		// Pflichtspalte ohne Datenbank-Vorgabe: auch der Vorgabewert muss im INSERT stehen
		// (der Setter merkt nur geänderte Werte vor, siehe EntityDefaultValueInsertTest).
		$this->markFieldUpdated('amountCents');
		$this->addType('invoiceId', 'integer');
		$this->addType('openItemId', 'integer');
		$this->addType('bankTxId', 'integer');
		$this->addType('journalId', 'integer');
		$this->addType('discountJournalId', 'integer');
		$this->addType('amountCents', 'integer');
		$this->addType('sourceInvoiceId', 'integer');
	}

	/** @return array<int, int> Konto-ID der Quellrechnung => übernommene Cent */
	public function sourcePartsMap(): array {
		$data = $this->sourceParts !== null ? json_decode($this->sourceParts, true) : null;
		$out = [];
		if (is_array($data)) {
			foreach ($data as $accountId => $cents) {
				$out[(int)$accountId] = (int)$cents;
			}
		}
		return $out;
	}

	/** @return array<int, int> Konto-ID => Cent */
	public function partsMap(): array {
		return self::decodeParts($this->parts);
	}

	/** @return array<int, int> Erlöskonto-ID => umgebuchter Rabatt in Cent */
	public function discountPartsMap(): array {
		return self::decodeParts($this->discountParts);
	}

	/** @return array<int, int> */
	private static function decodeParts(?string $json): array {
		$data = $json !== null ? json_decode($json, true) : null;
		$out = [];
		if (is_array($data)) {
			foreach ($data as $accountId => $cents) {
				$out[(int)$accountId] = (int)$cents;
			}
		}
		return $out;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'invoiceId' => $this->invoiceId,
			'bankTxId' => $this->bankTxId,
			'journalId' => $this->journalId,
			'discountJournalId' => $this->discountJournalId,
			'discountCents' => array_sum($this->discountPartsMap()),
			'amountCents' => $this->amountCents,
			'createdAt' => $this->createdAt,
			'createdBy' => $this->createdBy,
			'sourceInvoiceId' => $this->sourceInvoiceId,
		];
	}
}
