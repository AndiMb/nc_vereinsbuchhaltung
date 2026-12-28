<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\MemberDocument;

/** Die Dateien zu den Dokumenten der Mitglieder (#320). */
class MemberDocumentStorage extends AppDataFolder {

	public const APPDATA_FOLDER = 'member_documents';

	protected function folderName(): string {
		return self::APPDATA_FOLDER;
	}

	public function write(MemberDocument $document, string $content): void {
		$this->writeFile((int)$document->getId(), $content);
	}

	public function readOrNull(MemberDocument $document): ?string {
		return $this->readFile((int)$document->getId());
	}
}
