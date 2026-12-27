<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCP\IL10N;

/** Was als hochgeladener Beleg oder Nachweis zulässig ist: Bild oder PDF bis 20 MB. */
final class ReceiptFile {

	public const MAX_SIZE = 20 * 1024 * 1024;

	/**
	 * @return string der am Inhalt erkannte Dateityp
	 * @throws \InvalidArgumentException bei leerer oder zu großer Datei oder falschem Dateityp
	 */
	public static function assertValid(string $content, IL10N $l10n): string {
		if ($content === '') {
			throw new \InvalidArgumentException($l10n->t('Die Datei ist leer.'));
		}
		if (strlen($content) > self::MAX_SIZE) {
			throw new \InvalidArgumentException($l10n->t('Datei zu groß (max. 20 MB)'));
		}
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
		if ($mime === false || !AttachmentWatchFolderService::isReceipt($mime)) {
			throw new \InvalidArgumentException($l10n->t('Nur Bilder (JPG/PNG/GIF/WebP) und PDFs erlaubt'));
		}
		return $mime;
	}
}
