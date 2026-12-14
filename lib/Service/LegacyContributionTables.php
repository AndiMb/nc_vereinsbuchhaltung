<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Die Tabellen des früheren flachen Beitragsmoduls (Issue #450).
 *
 * Sie bleiben nur dort stehen, wo sie beim Update Daten hatten, und die App
 * liest sie nicht mehr (Migrationen 157/158, Liste in
 * {@see \OCA\Vereinsbuchhaltung\Migration\Version000157Date20261004130000::LEGACY_TABLES}). Damit ihr Inhalt trotzdem nicht
 * an Zurücksetzen und Anonymisierung vorbeiläuft, kennen beide sie über diese
 * Klasse:
 *
 * - Die alten Sammeleinzüge (`vbh_sepa_batches`, `vbh_sepa_batch_items`)
 *   gehören zum Buchungsbestand und fallen beim Zurücksetzen mit den
 *   Lastschrift-Läufen des neuen Modells.
 * - Nicht übernommene Mandate und Beiträge (`vbh_sepa_mandates`,
 *   `vbh_membership_fees`) tragen Name und IBAN. Sie gehören wie die Mandate
 *   des neuen Modells zum Mitglied und werden bei dessen Anonymisierung
 *   gelöscht – fachlich gebraucht werden sie nicht mehr.
 *
 * Gibt es eine Tabelle nicht (Neuinstallation, Modul nie benutzt), passiert
 * nichts.
 */
class LegacyContributionTables {

	/** Alte Sammeleinzüge, Posten zuerst. */
	public const BATCH_TABLES = ['vbh_sepa_batch_items', 'vbh_sepa_batches'];

	/** Alte Mandate und Beiträge mit Bezug auf ein Mitglied (Spalte `member_id`, Migration 137). */
	public const MEMBER_TABLES = ['vbh_membership_fees', 'vbh_sepa_mandates'];

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/** Löscht die alten Sammeleinzüge samt Posten. */
	public function deleteBatches(): void {
		foreach (self::BATCH_TABLES as $table) {
			if ($this->db->tableExists($table)) {
				$this->db->getQueryBuilder()->delete($table)->executeStatement();
			}
		}
	}

	/** Löscht die nicht übernommenen alten Mandate und Beiträge eines Mitglieds. */
	public function deleteForMember(int $memberId): void {
		foreach (self::MEMBER_TABLES as $table) {
			if (!$this->db->tableExists($table)) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();
		}
	}
}
