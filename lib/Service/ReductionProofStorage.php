<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\ReductionProof;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Die Dateien der Ermäßigungsnachweise, app-intern unter der ID des
 * Datensatzes. Bewusst nie in einem Nutzerordner: es sind Personendaten der
 * Mitglieder (Studien-, Ausbildungs-, Sozialnachweise), die nur zur Prüfung
 * gebraucht werden und danach wieder verschwinden.
 */
class ReductionProofStorage {

	/** Ordner der app-internen Ablage = Dateiart der Sicherung. */
	public const APPDATA_FOLDER = 'reduction_proofs';

	private IAppData $appData;

	public function __construct(IAppDataFactory $appDataFactory) {
		$this->appData = $appDataFactory->get(Application::APP_ID);
	}

	public function write(ReductionProof $proof, string $content): void {
		$this->folder(true)?->newFile((string)$proof->getId(), $content);
	}

	public function readOrNull(ReductionProof $proof): ?string {
		if (!$proof->hasFile()) {
			return null;
		}
		try {
			return $this->folder(false)?->getFile((string)$proof->getId())->getContent();
		} catch (\Throwable) {
			return null;
		}
	}

	/** Eine fehlende Datei ist kein Fehler. */
	public function delete(int $proofId): void {
		try {
			$this->folder(false)?->getFile((string)$proofId)->delete();
		} catch (\Throwable) {
		}
	}

	private function folder(bool $create): ?ISimpleFolder {
		try {
			return $this->appData->getFolder(self::APPDATA_FOLDER);
		} catch (NotFoundException) {
			return $create ? $this->appData->newFolder(self::APPDATA_FOLDER) : null;
		}
	}
}
