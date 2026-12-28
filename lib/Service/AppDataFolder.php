<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Ein Ordner der app-internen Ablage, jede Datei unter der ID ihres
 * Datensatzes. Für Personendaten der Mitglieder, die nie in einem Nutzerordner
 * liegen sollen.
 */
abstract class AppDataFolder {

	private IAppData $appData;

	public function __construct(IAppDataFactory $appDataFactory) {
		$this->appData = $appDataFactory->get(Application::APP_ID);
	}

	/** Name des Ordners = Dateiart der Sicherung ({@see Backup\BackupSchema::FILE_KINDS}). */
	abstract protected function folderName(): string;

	/** Eine fehlende Datei ist kein Fehler. */
	public function delete(int $id): void {
		try {
			$this->folder(false)?->getFile((string)$id)->delete();
		} catch (\Throwable) {
		}
	}

	protected function writeFile(int $id, string $content): void {
		$this->folder(true)?->newFile((string)$id, $content);
	}

	protected function readFile(int $id): ?string {
		try {
			return $this->folder(false)?->getFile((string)$id)->getContent();
		} catch (\Throwable) {
			return null;
		}
	}

	private function folder(bool $create): ?ISimpleFolder {
		try {
			return $this->appData->getFolder($this->folderName());
		} catch (NotFoundException) {
			return $create ? $this->appData->newFolder($this->folderName()) : null;
		}
	}
}
