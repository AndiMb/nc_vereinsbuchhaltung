<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\BackgroundJob;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\ClaimGenerationService;
use OCA\Vereinsbuchhaltung\Service\ContributionPreNotificationService;
use OCA\Vereinsbuchhaltung\Service\MemberPauseService;
use OCA\Vereinsbuchhaltung\Service\ReductionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Der tägliche Einzugszyklus-Cron für das Assignment/Claim-Modell (Spec
 * §3.5/§7, Issue #70) – Nachfolger der Jobs des flachen Alt-Moduls (Beitrags-
 * fälligkeit, Vorankündigung), die Issue #107 entfernt hat.
 *
 * Vorweg die Ermäßigungen ({@see ReductionService::runDaily()}): wer keinen
 * Nachweis mehr hat, soll schon die nächste Forderung zum normalen Beitrag
 * bekommen. Dazu die Mail kurz vor dem Ende einer Beitragspause
 * ({@see MemberPauseService::notifyEnding()}).
 *
 * Dann zwei Schritte, in dieser Reihenfolge, weil eine gerade erst erzeugte
 * Periode noch am selben Tag ins Vorabinfo-Fenster fallen kann (kurzer
 * Turnus + knapp bemessene Vorlauffrist):
 *
 * 1. {@see ClaimGenerationService::generateDue()} – Forderungen anlegen,
 *    sobald ihr Einzugstermin ins Vorwarnfenster (D−21) fällt.
 * 2. {@see ContributionPreNotificationService::sendDue()} – Vorabinfo-Mails
 *    für alles, dessen Vorlauffrist (D−14) erreicht ist.
 *
 * Beide Schritte sind für sich idempotent (siehe dortige Klassendocs); ein
 * Fehler in Schritt 1 darf Schritt 2 nicht verhindern – bereits vorhandene
 * Forderungen sollen ihre Vorabinfo trotzdem bekommen.
 *
 * Die D−21-Vorwarn-Aufgabe und alle Störfälle sind bewusst NICHT Teil dieses
 * Jobs: das sind abgeleitete Abfragen ohne eigene Persistenz (Spec §7), siehe
 * {@see \OCA\Vereinsbuchhaltung\Service\ContributionCycleTaskService}.
 */
class ContributionDueCycleJob extends TimedJob {

	public function __construct(
		ITimeFactory $time,
		private ClaimGenerationService $claimGeneration,
		private ContributionPreNotificationService $preNotification,
		private LoggerInterface $logger,
		private ReductionService $reductions,
		private MemberPauseService $pauses,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		// Tagesjob: darf in das Wartungsfenster der Instanz rutschen (#265).
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		foreach ([
			'Ermäßigungen' => fn () => $this->reductions->runDaily(),
			'Beitragspausen' => fn () => $this->pauses->notifyEnding(),
		] as $step => $run) {
			try {
				$run();
			} catch (\Throwable $e) {
				$this->logger->error('Einzugszyklus: Schritt {step} abgebrochen', [
					'app' => Application::APP_ID,
					'step' => $step,
					'exception' => $e,
				]);
			}
		}

		try {
			$generated = $this->claimGeneration->generateDue();
		} catch (\Throwable $e) {
			$generated = ['created' => 0, 'blocked' => 0, 'failed' => 0];
			$this->logger->error('Einzugszyklus: Forderungserzeugung abgebrochen', [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
		}

		try {
			$notified = $this->preNotification->sendDue();
		} catch (\Throwable $e) {
			$this->logger->error('Einzugszyklus: Vorabinfo-Versand abgebrochen', [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return;
		}

		if ($generated['created'] > 0 || $generated['blocked'] > 0 || $generated['failed'] > 0 || array_sum($notified) > 0) {
			$this->logger->info('Einzugszyklus: {created} Forderung(en) erzeugt, {blocked} durch fehlendes Mandat blockiert, {broken} mit Fehler abgebrochen, Vorabinfo an {sent} Mitglied(er) verschickt ({skipped} ohne Empfänger, {failed} fehlgeschlagen)', [
				'app' => Application::APP_ID,
				'created' => $generated['created'],
				'blocked' => $generated['blocked'],
				'broken' => $generated['failed'],
				'sent' => $notified['sent'],
				'skipped' => $notified['skipped'],
				'failed' => $notified['failed'],
			]);
		}
	}
}
