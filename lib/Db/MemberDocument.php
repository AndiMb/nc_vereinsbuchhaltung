<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Dokument eines Mitglieds (#320), etwa der Aufnahmeantrag. Die Datei liegt
 * app-intern ({@see \OCA\Vereinsbuchhaltung\Service\MemberDocumentStorage}).
 *
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getFileName()
 * @method void setFileName(string $fileName)
 * @method string getMimeType()
 * @method void setMimeType(string $mimeType)
 * @method string|null getUploadedBy()
 * @method void setUploadedBy(?string $uploadedBy)
 * @method string getUploadedAt()
 * @method void setUploadedAt(string $uploadedAt)
 */
class MemberDocument extends Entity implements \JsonSerializable {
	protected $memberId;
	protected $title;
	protected $fileName;
	protected $mimeType;
	protected $uploadedBy;
	/** ISO 8601 mit Zeitzone */
	protected $uploadedAt;

	public function __construct() {
		$this->addType('memberId', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => (int)$this->id,
			'memberId' => $this->memberId,
			'title' => $this->title,
			'fileName' => $this->fileName,
			'uploadedAt' => $this->uploadedAt,
		];
	}
}
