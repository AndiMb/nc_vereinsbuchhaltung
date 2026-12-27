<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\Task;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Störfälle/Aufgaben des Einzugszyklus (Spec §3.5/§7, Issue #70) – „Störfälle
 * blockieren nie, niemand quittiert sie: abgeleitete Abfrage mit zwei
 * Schweregraden (Handlungsbedarf/Hinweis)". Nach demselben Muster wie
 * {@see \OCA\Vereinsbuchhaltung\Service\MandateActivationService::findStaleElectronicDraftTasks()}
 * (Issue #67) – keine eigene Persistenz, {@see \OCA\Vereinsbuchhaltung\Controller\TaskController}
 * mischt das Ergebnis mit den echten {@see Task}-Datensätzen.
 *
 * Deckt aus dem vollständigen Aufgaben-Katalog (Spec §7) die vier Fälle ab,
 * die unmittelbar zu diesem Ticket gehören:
 * - **Kein Mandat + Lastschrift gewollt** (Handlungsbedarf): `direct_debit`-
 *   Zuweisung ohne einzugsfähiges Mandat unter denselben Zuweisungen, die
 *   {@see ClaimGenerationService} betrachtet (auch künftig beginnende) –
 *   dieselbe Bedingung, die ihn von der Forderungserzeugung abhält.
 * - **Vorabinfo nicht rechtzeitig möglich** / „gerissene Vorlauffrist"
 *   (Handlungsbedarf): eine einzugsfähige Forderung, deren Vorabinfo-Frist
 *   verstrichen ist, ohne dass `prenotified_at` gesetzt wurde. Deckt sowohl
 *   einen echten Zustellfehler als auch einen fehlenden Empfänger ab (Spec
 *   §3.5 „blockiert nichts, verschiebt nichts automatisch, verfällt nicht –
 *   nur eine eskalierende Aufgabe").
 * - **Überweiser-Forderungen überfällig**, aggregiert (Hinweis).
 * - **Vorwarnfenster D−21**: „Nächster Lauf am … — N Forderungen, Summe, M
 *   Störfälle" (Hinweis). Die anderen Aufgaben-Katalog-Einträge stehen in
 *   {@see MandateTaskService} (Mandatszustände, Nachweis, Verfall, Austritt),
 *   {@see ClaimFollowUpTaskService} (Rücklastschrift, Widerruf),
 *   {@see DebitBatchTaskService} (Freigabe/Einreichung) und
 *   {@see DunningTaskService} (Eskalation).
 *
 * „M Störfälle" der Vorwarn-Aufgabe zählt bewusst ALLE aktuell offenen
 * „Kein Mandat"-Fälle, nicht nur die, deren nächste Periode zufällig auf denselben
 * Termin fiele – das wäre eine deutlich aufwendigere Simulation für einen
 * Zähler, der ohnehin nur zum Nachschauen einlädt, nicht zum automatischen
 * Entscheiden.
 */
class ContributionCycleTaskService {

	/** Typkennung der „Vorabinfo nicht rechtzeitig“-Meldungen; die Oberfläche fasst sie zusammen. */
	public const KIND_PRENOTIFICATION_LATE = 'prenotification_late';

	private ClubClock $clock;

	public function __construct(
		private OpenItemMapper $openItems,
		private AssignmentMapper $assignments,
		private MemberMapper $members,
		private DirectDebitEligibilityResolver $eligibility,
		private ContributionCycleSettings $settings,
		private ITimeFactory $time,
		private IL10N $l10n,
		private ClubCurrency $currency,
		private DebitRunQueryService $runQuery,
		private NonEeaDebtorService $nonEeaDebtors,
		?ClubClock $clock = null,
		private ?MemberPauseMapper $pauses = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	/**
	 * Mit `$skipExplainedMissingMandates` bekommen Mitglieder, deren fehlende
	 * Einzugsfähigkeit eine genauere Aufgabe benennt ({@see MandateTaskService}:
	 * Entwurf auf Papier, gesperrt, erloschen; {@see MandateSituation::hasOwnTask()}),
	 * die allgemeine Zeile „kein einzugsfähiges Mandat“ nicht zusätzlich – für die
	 * Aufgabenliste, in der sonst dasselbe Problem zweimal und doppelt im Badge
	 * stünde. Die Forderungsübersicht und die Lauf-Vorschau lesen die allgemeine
	 * Aussage („nicht einzugsfähig“) dagegen unverändert.
	 *
	 * @return list<array{severity:string,message:string,objectType:?string,objectId:?int}>
	 */
	public function findTasks(?string $today = null, bool $skipExplainedMissingMandates = false): array {
		$today ??= $this->today();
		return [
			...$this->findFailedGenerationTasks(),
			...$this->findMissingMandateTasks($today, $skipExplainedMissingMandates),
			...$this->findBrokenLeadTimeTasks($today),
			...$this->findOverdueTransferTask($today),
			...$this->findUpcomingRunTask($today),
		];
	}

	/**
	 * Die Störfälle zu EINEM Einzugstermin – die Datenquelle der Geisterkarte
	 * im Einzug-Unterreiter (Issue #102, Spec §3.5/§6: „N Forderungen, Summe, M
	 * Störfälle", zwei Schweregrade). Nur lesend und ab `revisor` abrufbar
	 * (Spec §3.9 „Störfall-/Rücklastschriftlisten"), anders als die
	 * Aufgabenliste insgesamt ({@see \OCA\Vereinsbuchhaltung\Controller\TaskController},
	 * `buchhalter`).
	 *
	 * Setzt sich aus vier Quellen zusammen, in dieser Reihenfolge:
	 * - **Konto außerhalb des EWR ohne BIC oder vollständige Anschrift**
	 *   (Handlungsbedarf, Issue #407): je Mandat einer Forderung, die in den
	 *   Lauf käme – siehe {@see NonEeaDebtorService}. Die Lastschrift steht
	 *   trotzdem im Lauf; die Bank weist sie aber voraussichtlich zurück.
	 *   Bewusst VORN: der Freigabedialog zeigt nur die ersten Störfälle, und
	 *   gerade dieser wird sonst erst bei der Rücklastschrift sichtbar.
	 * - **Kein Mandat + Lastschrift gewollt** (Handlungsbedarf): wie in der
	 *   Vorwarn-Aufgabe zählen ALLE aktuell offenen Fälle, nicht nur die, deren
	 *   nächste Periode auf genau diesen Termin zeigt (siehe Klassendoc).
	 * - **Vorabinfo nicht rechtzeitig** (Handlungsbedarf): nur Forderungen, die
	 *   an diesem Termin fällig sind.
	 * - **Manuelle Forderung ohne einzugsfähiges Mandat** (Hinweis, aggregiert):
	 *   Spec §3.3 erlaubt eine manuelle Einzelforderung „auch ohne aktives
	 *   Mandat" – sie bleibt dann ein normaler offener Posten zur manuellen
	 *   Klärung und kommt nicht in den Lauf. Kein Störfall im Sinne von
	 *   Handlungsbedarf, aber wer den Lauf freigibt, soll wissen, dass sie zum
	 *   Termin fällig und nicht dabei ist. (Überweiser-Zuweisungen bleiben
	 *   bewusst außen vor: „nie Störfall", Spec §3.5.)
	 *
	 * @param OpenItem[]|null $claims die Forderungen des Laufs, falls der
	 *                                Aufrufer sie schon hat ({@see DebitRunQueryService::preview()}) – spart die zweite Abfrage
	 * @return list<array{severity:string,message:string,objectType:?string,objectId:?int,kind?:string}>
	 */
	public function findRunIssues(string $dueDate, ?string $today = null, ?array $claims = null): array {
		$today ??= $this->today();
		return [
			...$this->nonEeaDebtors->issuesForClaims($claims ?? $this->runQuery->preview($dueDate)),
			...$this->findMissingMandateTasks($today),
			...$this->findBrokenLeadTimeTasks($today, $dueDate),
			...$this->findManualClaimsWithoutMandateHint($dueDate),
		];
	}

	/** @return list<array{severity:string,message:string,objectType:string,objectId:int}> */
	private function findMissingMandateTasks(string $today, bool $skipExplained = false): array {
		$explained = [];
		if ($skipExplained) {
			$explained = array_filter($this->eligibility->situationsByMember(), MandateSituation::hasOwnTask(...));
		}
		$tasks = [];
		$horizon = $this->settings->warningHorizon($today);
		$paused = $this->pausedBeyond($today, $horizon);
		foreach ($this->assignments->findActiveOrStartingBy($today, $horizon) as $assignment) {
			if ($assignment->getPaymentMethod() !== Assignment::PAYMENT_METHOD_DIRECT_DEBIT) {
				continue;
			}
			// Beitragsfrei (0 €): es wird nichts eingezogen, also fehlt auch kein Mandat.
			if ($assignment->getMonthlyAmountCents() === 0) {
				continue;
			}
			if (isset($explained[$assignment->getMemberId()]) || (!$assignment->isDonation() && isset($paused[$assignment->getMemberId()]))) {
				continue;
			}
			if ($this->eligibility->hasCollectibleMandate($assignment->getMemberId())) {
				continue;
			}
			$name = $this->members->displayNameOr($assignment->getMemberId(), $this->l10n->t('unbekanntes Mitglied'));
			$tasks[] = [
				'severity' => Task::SEVERITY_ACTION_REQUIRED,
				'message' => $this->l10n->t('%s hat eine Zuweisung mit Lastschrift, aber kein einzugsfähiges Mandat.', [$name]),
				'objectType' => 'assignment',
				'objectId' => (int)$assignment->getId(),
			];
		}
		return $tasks;
	}

	/**
	 * Mitglieder, deren Beitragspause heute läuft und über das Vorwarnfenster hinausreicht: es wird nichts eingezogen,
	 * also fehlt auch kein Mandat.
	 *
	 * @return array<int, true>
	 */
	private function pausedBeyond(string $today, string $horizon): array {
		$paused = [];
		foreach ($this->pauses?->findAll() ?? [] as $pause) {
			if ($pause->covers($today) && $pause->covers($horizon)) {
				$paused[$pause->getMemberId()] = true;
			}
		}
		return $paused;
	}

	/** @return list<array{severity:string,message:string,objectType:string,objectId:int,kind:string}> */
	private function findBrokenLeadTimeTasks(string $today, ?string $onlyDueDate = null): array {
		$leadDays = $this->settings->prenotificationLeadDays();
		$tasks = [];
		// Grosszuegiges Fenster (weiter als "until" bei sendDue): wir wollen
		// auch Forderungen sehen, deren Faelligkeit schon lange verstrichen ist.
		foreach ($this->openItems->findClaimsAwaitingPrenotification('9999-12-31') as $item) {
			if ($onlyDueDate !== null && $item->getDueDate() !== $onlyDueDate) {
				continue;
			}
			if (!$this->eligibility->isEligible($item)) {
				continue;
			}
			$deadline = (new \DateTimeImmutable((string)$item->getDueDate()))->modify('-' . $leadDays . ' days')->format('Y-m-d');
			if ($today < $deadline) {
				continue; // Frist noch nicht angebrochen - kein Problem
			}
			$name = $this->members->displayNameOr($item->getMemberId(), $this->l10n->t('unbekanntes Mitglied'));
			$tasks[] = [
				'severity' => Task::SEVERITY_ACTION_REQUIRED,
				'message' => $this->l10n->t('Vorabinfo für %1$s (%2$s, fällig %3$s) konnte nicht rechtzeitig verschickt werden.', [$name, (string)$item->getDescription(), GermanDate::format($item->getDueDate())]),
				'objectType' => 'claim',
				'objectId' => (int)$item->getId(),
				// Gleichartige Meldungen fasst die Oberfläche zu einer Zeile zusammen (src/lib/tasks.js).
				'kind' => self::KIND_PRENOTIFICATION_LATE,
			];
		}
		return $tasks;
	}

	/** @return list<array{severity:string,message:string,objectType:null,objectId:null}> */
	private function findManualClaimsWithoutMandateHint(string $dueDate): array {
		$count = 0;
		$sumCents = 0;
		foreach ($this->openItems->findClaimsDueOn($dueDate) as $item) {
			if ($item->getAssignmentId() !== null || $this->eligibility->isEligible($item)) {
				continue;
			}
			$count++;
			$sumCents += $item->getAmountCents();
		}
		if ($count === 0) {
			return [];
		}
		return [[
			'severity' => Task::SEVERITY_HINT,
			'message' => $this->l10n->n(
				'%n manuelle Forderung zu diesem Termin hat kein einzugsfähiges Mandat und kommt nicht in den Lauf (%s).',
				'%n manuelle Forderungen zu diesem Termin haben kein einzugsfähiges Mandat und kommen nicht in den Lauf (zusammen %s).',
				$count,
				[$this->currency->format($sumCents)],
			),
			'objectType' => null,
			'objectId' => null,
		]];
	}

	/**
	 * Zuweisungen, für die der letzte Tageslauf keine Forderung erzeugen
	 * konnte. Der Lauf selbst geht für alle anderen weiter; ohne diese Aufgabe
	 * stünde der Fehler nur im Log des Servers.
	 *
	 * @return list<array{severity:string,message:string,objectType:string,objectId:int}>
	 */
	private function findFailedGenerationTasks(): array {
		$tasks = [];
		foreach ($this->settings->failedAssignmentIds() as $assignmentId) {
			try {
				$assignment = $this->assignments->find($assignmentId);
			} catch (DoesNotExistException) {
				continue;
			}
			$name = $this->members->displayNameOr($assignment->getMemberId(), $this->l10n->t('unbekanntes Mitglied'));
			$tasks[] = [
				'severity' => Task::SEVERITY_ACTION_REQUIRED,
				'message' => $this->l10n->t('Für %s konnte der Tageslauf keine Forderung erzeugen. Bitte die Zuweisung prüfen (Betrag, Beginn, Ende).', [$name]),
				'objectType' => 'assignment',
				'objectId' => $assignmentId,
			];
		}
		return $tasks;
	}

	/** @return list<array{severity:string,message:string,objectType:null,objectId:null}> */
	private function findOverdueTransferTask(string $today): array {
		$count = 0;
		$sumCents = 0;
		$transferAssignments = null;
		foreach ($this->openItems->findOpenClaims() as $item) {
			if ($item->getAssignmentId() === null || $item->getDueDate() === null || $item->getDueDate() >= $today) {
				continue;
			}
			if (ClaimStateResolver::resolveForItem($item) !== ClaimStateResolver::STATE_OPEN) {
				continue;
			}
			// Alle Zuweisungen einmal laden, erst beim ersten überfälligen Kandidaten,
			// statt je Forderung eine Abfrage (die Liste lädt bei jedem Öffnen des Flyouts).
			$transferAssignments ??= $this->eligibility->transferAssignmentIds();
			if (!isset($transferAssignments[$item->getAssignmentId()])) {
				continue;
			}
			$count++;
			$sumCents += $item->getAmountCents();
		}
		if ($count === 0) {
			return [];
		}
		return [[
			'severity' => Task::SEVERITY_HINT,
			'message' => $this->l10n->n('%n überfällige Überweiser-Forderung, zusammen %s.', '%n überfällige Überweiser-Forderungen, zusammen %s.', $count, [$this->currency->format($sumCents)]),
			'objectType' => null,
			'objectId' => null,
		]];
	}

	/** @return list<array{severity:string,message:string,objectType:null,objectId:null}> */
	private function findUpcomingRunTask(string $today): array {
		$horizon = $this->settings->warningHorizon($today);

		/** @var OpenItem[] $candidates */
		$candidates = [];
		foreach ($this->openItems->findOpenClaims() as $item) {
			if ($item->getDueDate() === null || $item->getDueDate() < $today || $item->getDueDate() > $horizon) {
				continue;
			}
			if (ClaimStateResolver::resolveForItem($item) !== ClaimStateResolver::STATE_OPEN) {
				continue;
			}
			if (!$this->eligibility->isEligible($item)) {
				continue;
			}
			$candidates[] = $item;
		}
		if ($candidates === []) {
			return [];
		}
		usort($candidates, static fn (OpenItem $a, OpenItem $b) => ((string)$a->getDueDate()) <=> ((string)$b->getDueDate()));
		$nextDue = (string)$candidates[0]->getDueDate();
		$sameRun = array_values(array_filter($candidates, static fn (OpenItem $i) => $i->getDueDate() === $nextDue));
		$sum = array_sum(array_map(static fn (OpenItem $i) => $i->getAmountCents(), $sameRun));
		$problemCount = count($this->findMissingMandateTasks($today));

		return [[
			'severity' => Task::SEVERITY_HINT,
			'message' => $this->l10n->n(
				'Nächster Lauf am %s: %n Forderung, %s',
				'Nächster Lauf am %s: %n Forderungen, %s',
				count($sameRun),
				[GermanDate::format($nextDue), $this->currency->format($sum)],
			) . ($problemCount > 0 ? ' ' . $this->l10n->n('– %n Störfall', '– %n Störfälle', $problemCount) : ''),
			'objectType' => null,
			'objectId' => null,
		]];
	}

	private function today(): string {
		return $this->clock->today();
	}
}
