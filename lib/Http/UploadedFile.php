<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Http;

use OCA\Vereinsbuchhaltung\Service\ReceiptFile;
use OCP\IL10N;

/** Eine einzelne hochgeladene Datei aus {@see \OCP\IRequest::getUploadedFile()}. */
final class UploadedFile {

	/**
	 * @param array<string, mixed>|null $upload
	 * @return array{name: string, content: string}
	 * @throws \InvalidArgumentException wenn nichts oder nur ein Teil ankam oder die Datei zu groß ist
	 */
	public static function read(?array $upload, IL10N $l10n): array {
		$error = $upload !== null ? (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
		if ($error === UPLOAD_ERR_NO_FILE) {
			throw new \InvalidArgumentException($l10n->t('Keine Datei empfangen'));
		}
		if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int)($upload['size'] ?? 0) > ReceiptFile::MAX_SIZE) {
			throw new \InvalidArgumentException($l10n->t('Datei zu groß (max. 20 MB)'));
		}
		$path = (string)($upload['tmp_name'] ?? '');
		if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($path)) {
			throw new \InvalidArgumentException($l10n->t('Datei-Upload fehlgeschlagen (Fehlercode: %s)', [(string)$error]));
		}
		$content = file_get_contents($path);
		if ($content === false) {
			throw new \InvalidArgumentException($l10n->t('Datei konnte nicht gelesen werden'));
		}
		return ['name' => (string)($upload['name'] ?? ''), 'content' => $content];
	}
}
