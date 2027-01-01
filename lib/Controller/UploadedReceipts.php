<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;

/**
 * Hochgeladene Belege aus einer Anfrage lesen: für Auslagen und eingereichte
 * Rechnungen. Erwartet `$this->request` und `$this->l10n`.
 */
trait UploadedReceipts {

	/**
	 * Die hochgeladenen Dateien unter `$key`, einzeln oder als Liste (`files[]`).
	 *
	 * @return list<array{name: string, content: string}>
	 * @throws \InvalidArgumentException bei fehlgeschlagenem Upload
	 */
	private function readUploads(string $key): array {
		$raw = $this->request->getUploadedFile($key);
		if ($raw === null || $raw === []) {
			return [];
		}
		$entries = [];
		if (is_array($raw['name'] ?? null)) {
			foreach (array_keys($raw['name']) as $i) {
				$entries[] = [
					'name' => (string)$raw['name'][$i],
					'tmp_name' => (string)($raw['tmp_name'][$i] ?? ''),
					'error' => (int)($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE),
				];
			}
		} else {
			$entries[] = [
				'name' => (string)($raw['name'] ?? ''),
				'tmp_name' => (string)($raw['tmp_name'] ?? ''),
				'error' => (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE),
			];
		}

		if (count($entries) > ReimbursementService::MAX_FILES) {
			throw new \InvalidArgumentException($this->l10n->t('Zu viele Dateien (höchstens %d je Antrag).', [ReimbursementService::MAX_FILES]));
		}

		$uploads = [];
		foreach ($entries as $entry) {
			if ($entry['error'] === UPLOAD_ERR_OK && is_file($entry['tmp_name']) && filesize($entry['tmp_name']) > ReimbursementFileService::MAX_SIZE) {
				// Vor dem Einlesen ablehnen: sonst läge die Summe aller Uploads im Speicher.
				throw new \InvalidArgumentException($this->l10n->t('Datei zu groß (max. 20 MB)'));
			}
			if ($entry['error'] !== UPLOAD_ERR_OK || $entry['tmp_name'] === '' || !is_uploaded_file($entry['tmp_name'])) {
				throw new \InvalidArgumentException($this->l10n->t('Datei-Upload fehlgeschlagen (Fehlercode: %s)', [(string)$entry['error']]));
			}
			$content = file_get_contents($entry['tmp_name']);
			if ($content === false) {
				throw new \InvalidArgumentException($this->l10n->t('Datei konnte nicht gelesen werden'));
			}
			$uploads[] = ['name' => $entry['name'], 'content' => $content];
		}
		return $uploads;
	}
}
