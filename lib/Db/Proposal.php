<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Ein Buchungsvorschlag einer anderen App (#321, Migration 000196).
 *
 * Betrag in ganzen Cent, vorzeichenbehaftet (positiv = Einnahme). `status` ist
 * offen, gebucht oder verworfen; `journalId` zeigt nur bei „gebucht“ auf den
 * Buchungssatz. Die Zeitstempel stehen in UTC (#263).
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getExternalRef()
 * @method void setExternalRef(string $externalRef)
 * @method string getProposalDate()
 * @method void setProposalDate(string $proposalDate)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string getDescription()
 * @method void setDescription(string $description)
 * @method int|null getAccountId()
 * @method void setAccountId(?int $accountId)
 * @method int|null getCostCenterId()
 * @method void setCostCenterId(?int $costCenterId)
 * @method string|null getGroupKey()
 * @method void setGroupKey(?string $groupKey)
 * @method string|null getSource()
 * @method void setSource(?string $source)
 * @method int|null getFileId()
 * @method void setFileId(?int $fileId)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int|null getJournalId()
 * @method void setJournalId(?int $journalId)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method \DateTime getCreatedAt()
 * @method void setCreatedAt(\DateTime $createdAt)
 * @method \DateTime getUpdatedAt()
 * @method void setUpdatedAt(\DateTime $updatedAt)
 */
class Proposal extends Entity implements \JsonSerializable {

	public const STATUS_OPEN = 'open';
	public const STATUS_BOOKED = 'booked';
	public const STATUS_DISMISSED = 'dismissed';
	public const STATUSES = [self::STATUS_OPEN, self::STATUS_BOOKED, self::STATUS_DISMISSED];

	protected $userId;
	protected $externalRef;
	protected $proposalDate;
	protected $amountCents;
	protected $description;
	protected $accountId;
	protected $costCenterId;
	protected $groupKey;
	protected $source;
	protected $fileId;
	protected $status;
	protected $journalId;
	protected $createdBy;
	protected $createdAt;
	protected $updatedAt;

	public function __construct() {
		$this->addType('amountCents', 'integer');
		$this->addType('accountId', 'integer');
		$this->addType('costCenterId', 'integer');
		$this->addType('fileId', 'integer');
		$this->addType('journalId', 'integer');
		$this->addType('createdAt', 'datetime');
		$this->addType('updatedAt', 'datetime');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'externalRef' => $this->externalRef,
			'date' => $this->proposalDate,
			'amountCents' => $this->amountCents,
			'description' => $this->description,
			'accountId' => $this->accountId,
			'costCenterId' => $this->costCenterId,
			'group' => $this->groupKey,
			'source' => $this->source,
			'fileId' => $this->fileId,
			'status' => $this->status,
			'journalId' => $this->status === self::STATUS_BOOKED ? $this->journalId : null,
			'createdAt' => self::utc($this->createdAt),
			'updatedAt' => self::utc($this->updatedAt),
		];
	}

	/**
	 * Stand dieses Vorschlags: `updatedAt` genau so, wie die Antwort es
	 * liefert. Die Oberfläche schickt ihn beim Buchen mit; weicht er ab, wurde
	 * der Vorschlag inzwischen ersetzt ({@see \OCA\Vereinsbuchhaltung\Service\ProposalService::markBooked()}).
	 */
	public function version(): ?string {
		return self::utc($this->updatedAt);
	}

	private static function utc(?\DateTime $time): ?string {
		return $time === null
			? null
			: \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone('UTC'))->format(\DateTime::ATOM);
	}
}
