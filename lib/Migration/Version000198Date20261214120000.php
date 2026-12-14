<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use Closure;
use OCA\Vereinsbuchhaltung\Service\ContributionAmount;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Jährliche Beiträge des früheren Beitragsmoduls, die sich nicht in gleiche
 * Monatsbeträge teilen lassen (50,00 € im Jahr), als Jahresbeträge übernehmen
 * (Issue #447).
 *
 * {@see Version000158Date20261010000000} hat sie liegen lassen: damals gab es
 * nur Monatsbeträge, und ein gerundeter Monatsbetrag hätte eine andere Summe
 * gefordert. Bis jemand die Notiz in der Akte las und von Hand eine Gruppe
 * zuwies, entstand für diese Mitglieder keine Forderung. Seit Migration 183
 * gibt es Jahresgruppen; dieser Schritt legt je Betrag eine an
 * („Beitrag 50,00 € im Jahr (übernommen)“) und weist sie zu.
 *
 * Für Installationen, die Migration 158 schon hinter sich haben, sind es die
 * Zeilen, die damals in `vbh_membership_fees` stehen blieben; bei einem Update
 * von vor 0.35 läuft 158 im selben Durchgang vorher und lässt sie für diesen
 * Schritt liegen. Wer inzwischen von Hand eine Zuweisung bekommen hat, bleibt
 * unberührt. Vierteljährliche und halbjährliche Beiträge ohne ganzzahligen
 * Monatsbetrag passen weiterhin in keine Gruppe (Jahresgruppen kennen nur den
 * jährlichen Turnus) und bleiben, wie von 158 notiert, liegen.
 *
 * Idempotent wie 158: übernommene Zeilen verlassen die Alt-Tabelle, und ihr
 * Startereignis trägt die Alt-ID.
 */
class Version000198Date20261214120000 extends Version000158Date20261010000000 {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		foreach (self::REQUIRED as $table) {
			if (!$schema->hasTable($table)) {
				return;
			}
		}
		if (!$schema->hasTable('vbh_membership_fees') || !$schema->getTable('vbh_membership_fees')->hasColumn('member_id')
			|| !$this->db->tableExists('vbh_membership_fees')
			|| !$schema->getTable('vbh_contribution_groups')->hasColumn('amount_basis')
			|| !$schema->getTable('vbh_assignments')->hasColumn('annual_amount_cents')) {
			return;
		}

		$now = (new \DateTime())->format('Y-m-d H:i:s');
		$plan = LegacyContributionPlanner::planFees(
			$this->rows('vbh_membership_fees'),
			$this->memberNames(),
			$this->membersWithAssignment(),
			$this->membersWithActiveMandate(),
			substr($now, 0, 10),
			$this->transferredFeeIds(),
			true,
		);

		$groups = [];
		$done = 0;
		foreach ($plan['assignments'] as $assignment) {
			$annual = $assignment['annualCents'];
			$monthly = $assignment['monthlyCents'];
			$groupKey = $annual !== null ? 'y' . $annual : 'm' . $monthly;
			$groups[$groupKey] ??= $annual !== null ? $this->annualGroupFor($annual, $now) : $this->groupFor($monthly, $now);
			$assignmentId = $this->insertRow('vbh_assignments', [
				'member_id' => $assignment['memberId'],
				'group_id' => $groups[$groupKey],
				'interval_months' => $assignment['intervalMonths'],
				'monthly_amount_cents' => $monthly,
				'annual_amount_cents' => $annual,
				'payment_method' => $assignment['paymentMethod'],
				'valid_from' => $assignment['validFrom'],
				'created_at' => $now,
			]);
			$this->insertRow('vbh_assignment_events', [
				'assignment_id' => $assignmentId,
				'type' => 'assignment_started',
				'actor_type' => 'system',
				'details' => json_encode($assignment['details'], JSON_UNESCAPED_UNICODE),
				'created_at' => $now,
			]);
			$this->deleteRow('vbh_membership_fees', $assignment['legacyId']);
			$this->appendNote($assignment['memberId'], sprintf(
				'Bisheriger Beitrag nachträglich übernommen: %s ab %s.',
				$annual !== null
					? LegacyContributionPlanner::euro($annual) . ' im Jahr'
					: LegacyContributionPlanner::euro($monthly) . ' im Monat',
				self::germanDate($assignment['validFrom']),
			));
			$done++;
		}

		if ($done > 0) {
			$this->insertTask(sprintf(
				'Jährliche Beiträge aus dem bisherigen Beitragsmodul nachträglich übernommen: %d (in Jahresgruppen „Beitrag … im Jahr (übernommen)“). Sie ließen sich nicht in gleiche Monatsbeträge teilen und hatten deshalb bisher keine Zuweisung. Bitte stichprobenartig prüfen.',
				$done,
			));
		}
		$output->info(sprintf('Vereinsbuchhaltung: jährliche Beiträge aus dem bisherigen Beitragsmodul nachträglich übernommen: %d.', $done));
	}

	/** Jahresgruppe zum Jahresbetrag: vorhandene mit gleichem Namen, sonst neu (Untergrenze = Betrag, nur jährlich). */
	private function annualGroupFor(int $annualCents, string $now): int {
		$name = LegacyContributionPlanner::annualGroupName($annualCents);
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from('vbh_contribution_groups')
			->where($qb->expr()->eq('name', $qb->createNamedParameter($name)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$id = $result->fetchOne();
		$result->closeCursor();
		if ($id !== false) {
			return (int)$id;
		}
		$monthly = ContributionAmount::monthlyFromAnnual($annualCents);
		return $this->insertRow('vbh_contribution_groups', [
			'name' => $name,
			'amount_basis' => 'year',
			'min_annual_amount_cents' => $annualCents,
			'default_annual_amount_cents' => $annualCents,
			'min_monthly_amount_cents' => $monthly,
			'default_monthly_amount_cents' => $monthly,
			'allowed_intervals' => '12',
			'default_interval' => 12,
			'created_at' => $now,
		]);
	}

	private static function germanDate(string $iso): string {
		return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) === 1 ? $m[3] . '.' . $m[2] . '.' . $m[1] : $iso;
	}
}
