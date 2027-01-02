<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Backup;

use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\RevisionService;

/**
 * „Bestand vollständig leeren“ (Issue #111) – die Vorstufe zum Einspielen
 * einer Sicherung in eine Instanz, die schon Daten hat.
 *
 * Anders als „Alle Daten löschen“ ({@see \OCA\Vereinsbuchhaltung\Service\ResetService}),
 * das Mitglieder, Mandate, Beitragsgruppen und Einstellungen stehen lässt,
 * geht hier alles, was eine Sicherung enthält. Stehen bleiben das
 * Änderungsprotokoll (außer auf Wunsch, Issue #497), die Rollen und die
 * instanzgebundenen Einstellungen (Ablage, Wächter-Ordner).
 */
class BackupWipeService {

	/** Aktion des Eintrags, der vom geleerten Änderungsprotokoll übrig bleibt. */
	public const ACTION_AUDIT_CLEARED = 'Bestand und Änderungsprotokoll geleert';

	public function __construct(
		private BackupTableStore $tables,
		private BackupConfigStore $config,
		private BackupFileSink $sink,
		private TransactionRunner $tx,
		private RevisionService $revision,
	) {
	}

	/** Leer heißt: keine Tabelle mit eigenem Inhalt ist gefüllt ({@see BackupSchema::substantiveTables()}). */
	public function isEmpty(): bool {
		return array_sum($this->counts()) === 0;
	}

	/**
	 * @return array<string, int> Zeilenzahl je Inhaltstabelle
	 */
	public function counts(): array {
		$counts = [];
		foreach (BackupSchema::substantiveTables() as $table) {
			$counts[$table] = $this->tables->exists($table) ? $this->tables->count($table) : 0;
		}
		return $counts;
	}

	/** Zahl der Einträge im Änderungsprotokoll. */
	public function auditEntries(): int {
		return $this->tables->count(BackupSchema::AUDIT_TABLE);
	}

	/**
	 * @param string|null $clearAuditAs Nutzer, in dessen Namen auch das Änderungsprotokoll
	 *                                  geleert wird; null lässt es stehen
	 */
	public function wipe(?string $clearAuditAs = null): void {
		$counts = $clearAuditAs !== null ? array_filter($this->counts()) : [];
		$deleteFiles = $this->sink->prepareWipe();

		$this->tx->run(function () use ($clearAuditAs, $counts): void {
			foreach (array_merge(array_keys(BackupSchema::tables()), BackupSchema::excludedTables()) as $table) {
				if (!in_array($table, BackupSchema::keptOnWipe(), true) && $this->tables->exists($table)) {
					$this->tables->truncate($table);
				}
			}
			if ($clearAuditAs !== null) {
				$this->clearAudit($clearAuditAs, $counts);
			}
		});

		$this->config->clear();
		$deleteFiles();
		$this->revision->bump();
	}

	/**
	 * Leert das Änderungsprotokoll und hinterlässt einen Eintrag, wer das wann
	 * tat und was wegfiel. Der Eintrag gehört zur Transaktion: lässt er sich
	 * nicht schreiben, wird nichts geleert. Einträge früherer Leerungen bleiben
	 * stehen – sonst verwischte ein zweites Leeren die Spur des ersten.
	 *
	 * @param array<string, int> $counts gelöschte Zeilen je Inhaltstabelle
	 */
	private function clearAudit(string $uid, array $counts): void {
		$kept = [];
		$removed = 0;
		$from = null;
		$to = null;
		foreach ($this->tables->rows(BackupSchema::AUDIT_TABLE) as $row) {
			if (($row['action'] ?? null) === self::ACTION_AUDIT_CLEARED) {
				$kept[] = $row;
				continue;
			}
			$removed++;
			$day = substr((string)($row['ts'] ?? ''), 0, 10);
			if ($day !== '') {
				$from = $from === null ? $day : min($from, $day);
				$to = $to === null ? $day : max($to, $day);
			}
		}
		// Die Kennung läuft weiter, auch wenn die Tabelle gleich leer ist.
		$id = $this->tables->maxId(BackupSchema::AUDIT_TABLE) + 1;

		$this->tables->truncate(BackupSchema::AUDIT_TABLE);
		$this->tables->insert(BackupSchema::AUDIT_TABLE, [...$kept, [
			BackupSchema::PK => $id,
			'ts' => (new \DateTime())->format('Y-m-d H:i:s'), // UTC-Zeitstempel (#263)
			'user_id' => $uid,
			'action' => self::ACTION_AUDIT_CLEARED,
			'object_type' => 'backup',
			'object_id' => null,
			'details' => json_encode($counts + [
				'protokoll_geloescht' => $removed,
				'protokoll_von' => $from,
				'protokoll_bis' => $to,
			], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
		]]);
		$this->tables->syncSequence(BackupSchema::AUDIT_TABLE);
	}
}
