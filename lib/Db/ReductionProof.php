<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Nachweis zu einem ermäßigten Beitrag (z. B. eine Immatrikulations-
 * bescheinigung). Er gehört zur Zuweisung und zu der Gruppe, in der sie beim
 * Hochladen war: nach einem Gruppenwechsel zählt er nicht mehr.
 *
 * Die Datei liegt app-intern ({@see \OCA\Vereinsbuchhaltung\Service\ReductionProofStorage});
 * ist sie gelöscht (abgelehnt oder abgelöst), ist `fileName` leer, die Prüfung
 * selbst bleibt nachvollziehbar.
 *
 * @method int getAssignmentId()
 * @method void setAssignmentId(int $assignmentId)
 * @method int getGroupId()
 * @method void setGroupId(int $groupId)
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method string|null getFileName()
 * @method void setFileName(?string $fileName)
 * @method string|null getMimeType()
 * @method void setMimeType(?string $mimeType)
 * @method string|null getValidUntil()
 * @method void setValidUntil(?string $validUntil)
 * @method string|null getRejectReason()
 * @method void setRejectReason(?string $rejectReason)
 * @method string|null getUploadedBy()
 * @method void setUploadedBy(?string $uploadedBy)
 * @method string getUploadedAt()
 * @method void setUploadedAt(string $uploadedAt)
 * @method string|null getReviewedBy()
 * @method void setReviewedBy(?string $reviewedBy)
 * @method string|null getReviewedAt()
 * @method void setReviewedAt(?string $reviewedAt)
 */
class ReductionProof extends Entity {
	public const STATUS_SUBMITTED = 'eingereicht';
	public const STATUS_APPROVED = 'anerkannt';
	public const STATUS_REJECTED = 'abgelehnt';

	protected $assignmentId;
	protected $groupId;
	protected $memberId;
	protected $status;
	protected $fileName;
	protected $mimeType;
	/** Letzter Tag der Ermäßigung; bei einem anerkannten Nachweis heißt null „ohne Ablauf“. */
	protected $validUntil;
	protected $rejectReason;
	protected $uploadedBy;
	protected $uploadedAt;
	protected $reviewedBy;
	protected $reviewedAt;

	public function __construct() {
		$this->addType('assignmentId', 'integer');
		$this->addType('groupId', 'integer');
		$this->addType('memberId', 'integer');
	}

	public function hasFile(): bool {
		return $this->fileName !== null && $this->fileName !== '';
	}

	public function isValidOn(string $day): bool {
		return $this->status === self::STATUS_APPROVED && ($this->validUntil === null || $this->validUntil >= $day);
	}
}
