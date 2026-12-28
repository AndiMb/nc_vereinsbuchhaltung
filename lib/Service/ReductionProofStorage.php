<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\ReductionProof;

/**
 * Die Dateien der Ermäßigungsnachweise. Es sind Personendaten der Mitglieder
 * (Studien-, Ausbildungs-, Sozialnachweise), die nur zur Prüfung gebraucht
 * werden und danach wieder verschwinden.
 */
class ReductionProofStorage extends AppDataFolder {

	public const APPDATA_FOLDER = 'reduction_proofs';

	protected function folderName(): string {
		return self::APPDATA_FOLDER;
	}

	public function write(ReductionProof $proof, string $content): void {
		$this->writeFile((int)$proof->getId(), $content);
	}

	public function readOrNull(ReductionProof $proof): ?string {
		return $proof->hasFile() ? $this->readFile((int)$proof->getId()) : null;
	}
}
