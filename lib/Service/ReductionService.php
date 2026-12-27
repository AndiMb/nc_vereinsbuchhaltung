<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentEvent;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\ReductionProof;
use OCA\Vereinsbuchhaltung\Db\ReductionProofMapper;
use OCA\Vereinsbuchhaltung\Db\Task;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Nachweise für ermäßigte Beiträge. Ermäßigt ist eine Zuweisung, deren
 * Beitragsgruppe eine normale Gruppe nennt ({@see ContributionGroup::isReduced()});
 * ohne solche Gruppen tut dieser Dienst nichts.
 *
 * Ablauf:
 *
 * 1. Fehlt ein Nachweis oder läuft der anerkannte in vier Wochen ab, bittet der
 *    Tageslauf das Mitglied per Mail darum und setzt die Frist
 *    (`Assignment.proof_due`). Sie liegt nie vor dem Ende der Ermäßigung und
 *    lässt immer mindestens zwei Wochen Zeit.
 * 2. Das Mitglied (oder der Verein für es) lädt den Nachweis hoch. Solange er
 *    auf die Prüfung wartet, geschieht nichts – eine langsame Prüfung geht nie
 *    zulasten des Mitglieds.
 * 3. Der Verein erkennt ihn mit einem Ende an oder lehnt ihn mit Begründung ab;
 *    beides erfährt das Mitglied per Mail.
 * 4. Verstreicht die Frist ohne neuen Nachweis, stellt der Tageslauf die
 *    Zuweisung auf die normale Gruppe um und sagt es dem Mitglied.
 *
 * Wer den normalen Beitrag zahlt, kann eine Ermäßigung auch selbst beantragen:
 * Der Antrag ist ein eingereichter Nachweis für eine Gruppe, in der die
 * Zuweisung noch nicht ist. Erst die Anerkennung wechselt die Gruppe. Damit
 * bleibt ein ungeprüfter Nachweis auch dann in der Prüfung, wenn der Verein die
 * Gruppe zwischendurch von Hand wechselt, in beide Richtungen.
 *
 * Während einer Beitragspause ruht das alles: wer nichts zahlt, muss nichts
 * nachweisen. Danach beginnt die Frist neu.
 */
class ReductionService {

	/** So viele Tage vor dem Ende wird um einen neuen Nachweis gebeten. */
	public const REQUEST_DAYS = 28;
	/** So viele Tage hat das Mitglied nach einer Mail mindestens. */
	public const MIN_DAYS = 14;

	/** Es liegt kein gültiger Nachweis vor. */
	public const STATE_MISSING = 'fehlt';
	/** Ein Nachweis wartet auf die Prüfung. */
	public const STATE_REVIEW = 'pruefen';
	public const STATE_APPROVED = 'anerkannt';
	/** Noch gültig, aber ein neuer Nachweis ist schon angefordert. */
	public const STATE_EXPIRING = 'laeuft_ab';
	/** Der letzte Nachweis wurde abgelehnt, ein neuer fehlt. */
	public const STATE_REJECTED = 'abgelehnt';

	/** Das Mitglied zahlt noch den normalen Beitrag und hat die Ermäßigung beantragt. */
	public const STATE_APPLIED = 'beantragt';

	/** So viele Tage sieht das Mitglied, warum sein Antrag abgelehnt wurde. */
	private const REJECTION_SHOWN_DAYS = 28;

	private ClubClock $clock;

	public function __construct(
		private ReductionProofMapper $proofs,
		private ReductionProofStorage $storage,
		private AssignmentMapper $assignments,
		private AssignmentService $assignmentService,
		private ContributionGroupMapper $groups,
		private MemberMapper $members,
		private MemberPauseService $pauses,
		private MemberNoticeMailer $mailer,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private ClubCurrency $currency,
		private ITimeFactory $time,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		$this->clock = new ClubClock($time);
	}

	/** @return list<array<string, mixed>> Stand aller ermäßigten Zuweisungen und offenen Anträge, siehe {@see describe()} */
	public function findAll(): array {
		$all = $this->groupsById();
		if (self::reducedOnly($all) === []) {
			return [];
		}
		$proofs = [];
		foreach ($this->proofs->findAll() as $proof) {
			$proofs[$proof->getAssignmentId()][] = $proof;
		}
		$states = [];
		foreach ($this->liveAssignments($all) as $assignment) {
			$group = $all[$assignment->getGroupId()];
			$own = $proofs[$assignment->getId()] ?? [];
			if ($group->isReduced()) {
				$normal = $all[(int)$group->getFallbackGroupId()] ?? $this->normalGroup($group);
				$states[] = $this->describe($assignment, $group, $normal, $own);
			} elseif (($application = $this->application($assignment, $own, $all)) !== null) {
				$states[] = $this->describeApplication($assignment, $all[$application->getGroupId()], $group, $application);
			}
		}
		return $states;
	}

	/** @return array<string, mixed>|null Stand einer Zuweisung; null, wenn sie nicht ermäßigt ist */
	public function stateOf(Assignment $assignment, ContributionGroup $group): ?array {
		return $group->isReduced() && $this->isLive($assignment)
			? $this->describe($assignment, $group, $this->normalGroup($group), $this->proofs->findByAssignment((int)$assignment->getId()))
			: null;
	}

	/**
	 * Was ein Mitglied mit normalem Beitrag beantragen kann. Angeboten wird nur,
	 * was günstiger ist und den Turnus des Mitglieds erlaubt.
	 *
	 * @return array{options: list<array{groupId:int, groupName:string, proofHint:string, amountCents:int}>, annual:bool, pending:?array{groupId:int, groupName:string}, rejectReason:?string}|null null = nichts zu zeigen
	 */
	public function offerFor(Assignment $assignment, ContributionGroup $group): ?array {
		if ($group->isReduced() || $group->isDonation() || !$this->isLive($assignment)) {
			return null;
		}
		$all = $this->groupsById();
		$options = [];
		foreach ($all as $id => $reduced) {
			if ($this->canApplyFor($assignment, $reduced)) {
				$options[] = [
					'groupId' => $id,
					'groupName' => (string)$reduced->getName(),
					'proofHint' => (string)$reduced->getProofHint(),
					'amountCents' => $this->reducedAmountCents($assignment, $reduced),
				];
			}
		}
		$proofs = $this->proofs->findByAssignment((int)$assignment->getId());
		$pending = $this->application($assignment, $proofs, $all);
		if ($options === [] && $pending === null) {
			return null;
		}
		$newest = $proofs !== [] ? $proofs[count($proofs) - 1] : null;
		$rejected = $newest?->getStatus() === ReductionProof::STATUS_REJECTED
			&& ClubClock::localDate((string)$newest->getReviewedAt()) >= $this->inDays(-self::REJECTION_SHOWN_DAYS);
		return [
			'options' => $options,
			'annual' => $group->isAnnual(),
			'pending' => $pending !== null ? [
				'groupId' => $pending->getGroupId(),
				'groupName' => (string)$all[$pending->getGroupId()]->getName(),
			] : null,
			'rejectReason' => $rejected ? $newest->getRejectReason() : null,
		];
	}

	/**
	 * Beantragt eine Ermäßigung: der Nachweis kommt gleich mit, der Beitrag
	 * bleibt bis zur Anerkennung unverändert.
	 *
	 * @throws \InvalidArgumentException bei ungeeigneter Datei oder nicht beantragbarer Gruppe
	 * @throws DoesNotExistException wenn es die Zuweisung nicht gibt
	 */
	public function apply(int $assignmentId, int $groupId, string $name, string $content, string $uploadedBy): ReductionProof {
		$assignment = $this->assignments->find($assignmentId);
		$reduced = $this->groupsById()[$groupId] ?? null;
		if ($reduced === null || !$this->isLive($assignment) || !$this->canApplyFor($assignment, $reduced)) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Ermäßigung lässt sich für Ihren Beitrag nicht beantragen. Bitte wenden Sie sich an den Vorstand.'));
		}
		return $this->store($assignment, $groupId, $name, $content, $uploadedBy, 'Ermäßigung beantragt');
	}

	/**
	 * Nimmt einen Nachweis entgegen. Ein noch ungeprüfter wird dadurch ersetzt.
	 *
	 * @param string $uploadedBy Konto, das hochgeladen hat
	 * @throws \InvalidArgumentException bei ungeeigneter Datei oder nicht ermäßigter Zuweisung
	 * @throws DoesNotExistException wenn es die Zuweisung nicht gibt
	 */
	public function upload(int $assignmentId, string $name, string $content, string $uploadedBy): ReductionProof {
		$assignment = $this->assignments->find($assignmentId);
		if (!$this->groups->find($assignment->getGroupId())->isReduced() || !$this->isLive($assignment)) {
			throw new \InvalidArgumentException($this->l10n->t('Für diesen Beitrag ist kein Nachweis nötig.'));
		}
		return $this->store($assignment, $assignment->getGroupId(), $name, $content, $uploadedBy, 'Ermäßigungsnachweis hochgeladen');
	}

	/** Legt einen eingereichten Nachweis ab; ein noch ungeprüfter wird ersetzt. */
	private function store(Assignment $assignment, int $groupId, string $name, string $content, string $uploadedBy, string $auditText): ReductionProof {
		$mime = ReceiptFile::assertValid($content, $this->l10n);
		$fileName = mb_substr(basename(trim($name)), 0, 255);

		return $this->transaction->run(function () use ($assignment, $groupId, $fileName, $mime, $content, $uploadedBy, $auditText): ReductionProof {
			foreach ($this->proofs->findByAssignment((int)$assignment->getId()) as $older) {
				if ($older->getStatus() === ReductionProof::STATUS_SUBMITTED) {
					$this->proofs->delete($older);
					$this->deleteFileAfterCommit((int)$older->getId());
				}
			}
			$proof = new ReductionProof();
			$proof->setAssignmentId((int)$assignment->getId());
			$proof->setGroupId($groupId);
			$proof->setMemberId($assignment->getMemberId());
			$proof->setStatus(ReductionProof::STATUS_SUBMITTED);
			$proof->setFileName($fileName !== '' ? $fileName : 'nachweis');
			$proof->setMimeType($mime);
			$proof->setUploadedBy($uploadedBy);
			$proof->setUploadedAt($this->now());
			$proof = $this->proofs->insert($proof);
			$id = (int)$proof->getId();
			$this->transaction->afterRollback(fn () => $this->storage->delete($id));
			$this->storage->write($proof, $content);
			$this->audit->log($auditText, 'member', $proof->getMemberId());
			return $proof;
		});
	}

	/**
	 * Erkennt einen Nachweis an oder ändert das Ende eines anerkannten. War es
	 * ein Antrag, wechselt die Zuweisung damit in die ermäßigte Gruppe.
	 *
	 * @param string|null $validUntil letzter Tag der Ermäßigung (JJJJ-MM-TT), null = ohne Ablauf
	 * @return string Ausgang der Mail, siehe {@see MemberNoticeMailer}
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es den Nachweis nicht gibt
	 */
	public function approve(int $proofId, ?string $validUntil, ?string $actorUid): string {
		$proof = $this->proofs->find($proofId);
		$assignment = $this->assertReviewable($proof, [ReductionProof::STATUS_SUBMITTED, ReductionProof::STATUS_APPROVED]);
		if ($validUntil !== null) {
			$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);
			if ($parsed === false || $parsed->format('Y-m-d') !== $validUntil) {
				throw new \InvalidArgumentException($this->l10n->t('Bitte ein gültiges Datum angeben (JJJJ-MM-TT).'));
			}
			if ($validUntil < $this->clock->today()) {
				throw new \InvalidArgumentException($this->l10n->t('Das Ende der Ermäßigung darf nicht in der Vergangenheit liegen.'));
			}
		}
		$application = $proof->getGroupId() !== $assignment->getGroupId() ? $this->groups->find($proof->getGroupId()) : null;
		$effectiveFrom = $application !== null ? $this->previewReduction($assignment, $application)['effectiveFrom'] : null;
		$assignment = $this->transaction->run(function () use ($proof, $assignment, $application, $validUntil, $actorUid): Assignment {
			if ($application !== null) {
				[$monthly, $annual] = self::inBasis($application, $this->reducedAmountCents($assignment, $application));
				$assignment = $this->assignmentService->update((int)$assignment->getId(), $monthly, null, $application->getId(), AssignmentEvent::ACTOR_STAFF, $actorUid, null, null, $annual);
			}
			$proof->setStatus(ReductionProof::STATUS_APPROVED);
			$proof->setValidUntil($validUntil);
			$proof->setReviewedBy($actorUid);
			$proof->setReviewedAt($this->now());
			$this->proofs->update($proof);
			$this->dropFiles($assignment, (int)$proof->getId());
			$this->setDeadline($assignment, null);
			$this->audit->log('Ermäßigung anerkannt', 'member', $proof->getMemberId(), ['bis' => $validUntil ?? 'ohne Ablauf'] + ($application !== null ? ['gruppe' => $application->getName()] : []));
			return $assignment;
		});
		return $this->mailer->send($this->members->find($proof->getMemberId()), 'reductionApproved', fn (IL10N $l): array => [
			'subject' => $l->t('Ihre Ermäßigung ist bestätigt'),
			'paragraphs' => $application !== null ? [
				$l->t('danke, Ihr Nachweis ist geprüft. Ihr Beitrag ist jetzt ermäßigt: „%1$s“, %2$s.', [$application->getName(), $this->amountLabel($assignment->amountCents(), $application, $l)]),
				$l->t('Wirkt ab: %s', [GermanDate::format((string)$effectiveFrom)]),
				$validUntil !== null
					? $l->t('Die Ermäßigung gilt bis zum %s. Rechtzeitig vorher bitten wir Sie per Mail um einen neuen Nachweis.', [GermanDate::format($validUntil)])
					: $l->t('Die Ermäßigung gilt ohne Ablaufdatum.'),
			] : [
				$validUntil !== null
					? $l->t('danke, Ihr Nachweis ist geprüft. Ihr ermäßigter Beitrag gilt bis zum %s. Rechtzeitig vorher bitten wir Sie per Mail um einen neuen Nachweis.', [GermanDate::format($validUntil)])
					: $l->t('danke, Ihr Nachweis ist geprüft. Ihr ermäßigter Beitrag gilt ohne Ablaufdatum.'),
			],
		]);
	}

	/**
	 * Lehnt einen Nachweis ab. Die Datei wird gelöscht, das Mitglied bekommt die
	 * Begründung und mindestens zwei Wochen Zeit für einen neuen. Ein
	 * abgelehnter Antrag ändert nichts am Beitrag und setzt keine Frist.
	 *
	 * @return string Ausgang der Mail, siehe {@see MemberNoticeMailer}
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es den Nachweis nicht gibt
	 */
	public function reject(int $proofId, string $reason, ?string $actorUid): string {
		$reason = trim($reason);
		if ($reason === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte einen Grund angeben. Das Mitglied bekommt ihn per Mail.'));
		}
		$proof = $this->proofs->find($proofId);
		$assignment = $this->assertReviewable($proof, [ReductionProof::STATUS_SUBMITTED]);
		$isApplication = $proof->getGroupId() !== $assignment->getGroupId();
		$approved = $this->latestApproved($assignment, $this->proofs->findByAssignment((int)$assignment->getId()));
		$stillValid = $approved !== null && $this->isLongValid($approved);
		$unlimited = $stillValid && $approved->getValidUntil() === null;
		$deadline = max((string)$assignment->getProofDue(), (string)$approved?->getValidUntil(), $this->inDays(self::MIN_DAYS));

		$this->transaction->run(function () use ($proof, $assignment, $reason, $actorUid, $deadline, $isApplication, $stillValid): void {
			$proof->setStatus(ReductionProof::STATUS_REJECTED);
			$proof->setRejectReason(mb_substr($reason, 0, 1000));
			$proof->setReviewedBy($actorUid);
			$proof->setReviewedAt($this->now());
			$proof->setFileName(null);
			$this->proofs->update($proof);
			$this->deleteFileAfterCommit((int)$proof->getId());
			if (!$isApplication) {
				// Zu früh eingereicht, der bisherige gilt noch lange: dann bittet der Tageslauf zur üblichen Zeit.
				$this->setDeadline($assignment, $stillValid ? null : $deadline);
			}
			$this->audit->log($isApplication ? 'Antrag auf Ermäßigung abgelehnt' : 'Ermäßigungsnachweis abgelehnt', 'member', $proof->getMemberId());
		});
		$member = $this->members->find($proof->getMemberId());
		if ($isApplication) {
			$current = $this->groups->find($assignment->getGroupId());
			return $this->mailer->send($member, 'reductionRejected', fn (IL10N $l): array => [
				'subject' => $l->t('Ihr Antrag auf Ermäßigung'),
				'paragraphs' => [
					$l->t('wir konnten Ihren Nachweis für den ermäßigten Beitrag nicht anerkennen. Grund: %s', [$reason]),
					$l->t('Es bleibt bei Ihrem bisherigen Beitrag „%1$s“: %2$s.', [$current->getName(), $this->amountLabel($assignment->amountCents(), $current, $l)]),
					$l->t('Mit einem passenden Nachweis können Sie die Ermäßigung in „Mein Bereich“ jederzeit neu beantragen.'),
				],
			]);
		}
		$normal = $this->normalGroup($this->groups->find($assignment->getGroupId()));
		return $this->mailer->send($member, 'reductionRejected', fn (IL10N $l): array => [
			'subject' => $l->t('Ihr Nachweis reicht leider nicht aus'),
			'paragraphs' => [
				$l->t('wir konnten Ihren Nachweis für den ermäßigten Beitrag nicht anerkennen. Grund: %s', [$reason]),
				...($unlimited ? [$l->t('Ihre bisherige Ermäßigung gilt unverändert weiter.')] : [
					$this->howTo($member, $l),
					$this->consequence($assignment, $normal, $deadline, $l),
				]),
			],
		], true);
	}

	/**
	 * Der Tageslauf: bittet um fehlende und ablaufende Nachweise und stellt um,
	 * was nach der Frist noch offen ist. Jede Zuweisung für sich – ein Fehler
	 * hält die übrigen nicht auf.
	 *
	 * @return array{requested:int, switched:int, failed:int}
	 */
	public function runDaily(): array {
		$result = ['requested' => 0, 'switched' => 0, 'failed' => 0];
		$all = $this->groupsById();
		$groups = self::reducedOnly($all);
		$assignments = $groups !== [] ? $this->liveAssignments($groups) : [];
		$this->dropOrphans($groups !== [] ? $this->liveAssignments($all) : [], $groups);
		foreach ($assignments as $assignment) {
			try {
				$outcome = $this->process($assignment, $groups[$assignment->getGroupId()]);
			} catch (\Throwable $e) {
				$outcome = 'failed';
				$this->logger->error('Ermäßigung: Zuweisung {assignment} nicht bearbeitet', ['app' => Application::APP_ID, 'assignment' => $assignment->getId(), 'exception' => $e]);
			}
			if ($outcome !== null) {
				$result[$outcome]++;
			}
		}
		return $result;
	}

	/** @return 'requested'|'switched'|'failed'|null */
	private function process(Assignment $assignment, ContributionGroup $group): ?string {
		$today = $this->clock->today();
		$member = $this->members->findOrNull($assignment->getMemberId());
		if ($member === null || $member->isRedacted()) {
			return null;
		}
		if ($this->pauses->currentFor($assignment->getMemberId())?->covers($today) === true) {
			if ($assignment->getProofDue() !== null) {
				$this->setDeadline($assignment, null);
			}
			return null;
		}
		$proofs = $this->proofs->findByAssignment((int)$assignment->getId());
		if ($this->latest($assignment, $proofs, ReductionProof::STATUS_SUBMITTED) !== null) {
			return null;
		}
		$approved = $this->latestApproved($assignment, $proofs);
		if ($approved !== null && $this->isLongValid($approved)) {
			return null;
		}
		if ($assignment->getProofDue() === null) {
			$deadline = max((string)$approved?->getValidUntil(), $this->inDays($approved !== null ? self::MIN_DAYS : self::REQUEST_DAYS));
			return $this->request($assignment, $group, $member, $approved, $deadline);
		}
		if ($today <= $assignment->getProofDue()) {
			return null;
		}
		$this->switchToNormal($assignment, $group, $member);
		return 'switched';
	}

	/** @return 'requested'|'failed' */
	private function request(Assignment $assignment, ContributionGroup $group, Member $member, ?ReductionProof $approved, string $deadline): string {
		$normal = $this->normalGroup($group);
		$mail = $this->mailer->send($member, 'reductionRequest', fn (IL10N $l): array => [
			'subject' => $approved !== null ? $l->t('Bitte laden Sie einen neuen Nachweis hoch') : $l->t('Bitte laden Sie einen Nachweis hoch'),
			'paragraphs' => [
				$approved?->getValidUntil() !== null
					? $l->t('Ihre Ermäßigung gilt bis zum %s. Damit Sie weiter den ermäßigten Beitrag zahlen, brauchen wir einen neuen Nachweis.', [GermanDate::format($approved->getValidUntil())])
					: $l->t('Sie zahlen einen ermäßigten Beitrag. Dafür brauchen wir einen Nachweis.'),
				...((string)$group->getProofHint() !== '' ? [$l->t('Als Nachweis gilt: %s', [$group->getProofHint()])] : []),
				$this->howTo($member, $l),
				$this->consequence($assignment, $normal, $deadline, $l),
			],
		], true);
		if ($mail === MemberNoticeMailer::FAILED) {
			return 'failed'; // Ohne Mail keine Frist: morgen noch einmal.
		}
		$this->setDeadline($assignment, $deadline);
		return 'requested';
	}

	private function switchToNormal(Assignment $assignment, ContributionGroup $group, Member $member): void {
		$normal = $this->normalGroup($group);
		$cents = $this->normalAmountCents($assignment, $normal);
		[$monthly, $annual] = self::inBasis($normal, $cents);
		$preview = $this->assignmentService->previewChange((int)$assignment->getId(), $monthly, null, $normal->getId(), null, $annual);
		$after = $this->transaction->run(function () use ($assignment, $normal, $monthly, $annual): Assignment {
			// Setzt auch die Frist zurück, siehe AssignmentService::update().
			$after = $this->assignmentService->update((int)$assignment->getId(), $monthly, null, $normal->getId(), AssignmentEvent::ACTOR_SYSTEM, null, null, null, $annual);
			$this->dropFiles($assignment, null);
			$this->audit->log('Ermäßigung abgelaufen, Beitrag umgestellt', 'member', $assignment->getMemberId(), ['gruppe' => $normal->getName()], 'system');
			return $after;
		});
		$this->mailer->send($member, 'reductionEnded', fn (IL10N $l): array => [
			'subject' => $l->t('Ihr Beitrag wurde umgestellt'),
			'paragraphs' => [
				$l->t('wir haben keinen gültigen Nachweis für Ihre Ermäßigung bekommen. Deshalb gilt jetzt der normale Beitrag „%1$s“: %2$s.', [$normal->getName(), $this->amountLabel($after->amountCents(), $normal, $l)]),
				$l->t('Wirkt ab: %s', [GermanDate::format($preview['effectiveFrom'])]),
				$group->allowsApplication() && $this->mailer->reachesSelfService($member)
					? $l->t('Haben Sie weiterhin Anspruch auf die Ermäßigung? Dann beantragen Sie sie in „Mein Bereich“ mit einem neuen Nachweis.')
					: $l->t('Haben Sie weiterhin Anspruch auf die Ermäßigung? Dann melden Sie sich bitte beim Vorstand, er kann Ihren Beitrag wieder umstellen.'),
			],
		]);
	}

	/** @return array{content: string, name: string, mimeType: string}|null */
	public function document(int $proofId): ?array {
		$proof = $this->proofs->find($proofId);
		$content = $this->storage->readOrNull($proof);
		return $content !== null ? ['content' => $content, 'name' => (string)$proof->getFileName(), 'mimeType' => (string)$proof->getMimeType()] : null;
	}

	/**
	 * Aufgaben für den Verein: Nachweise prüfen, und Umstellungen, die der
	 * Tageslauf nicht vornehmen konnte.
	 *
	 * @return list<array{severity:string, message:string, objectType:string, objectId:int, memberId:int, kind:string}>
	 */
	public function findTasks(): array {
		$today = $this->clock->today();
		$yesterday = $this->inDays(-1);
		$tasks = [];
		foreach ($this->findAll() as $state) {
			$name = $this->members->displayNameOr($state['memberId'], $this->l10n->t('unbekanntes Mitglied'));
			if ($state['state'] === self::STATE_REVIEW) {
				$message = $this->l10n->t('%1$s hat einen Nachweis für den ermäßigten Beitrag „%2$s“ eingereicht. Bitte prüfen.', [$name, $state['groupName']]);
				$kind = 'reduction_review';
			} elseif ($state['state'] === self::STATE_APPLIED) {
				$message = $this->l10n->t('%1$s beantragt die Ermäßigung „%2$s“. Bitte den Nachweis prüfen.', [$name, $state['groupName']]);
				$kind = 'reduction_review';
			} elseif ($state['deadline'] !== null && $state['deadline'] < $yesterday && $this->pauses->currentFor($state['memberId'])?->covers($today) !== true) {
				$message = $this->l10n->t('Die Ermäßigung von %s ist abgelaufen, der Beitrag ließ sich aber nicht automatisch umstellen. Bitte die Beitragsgruppe von Hand wechseln.', [$name]);
				$kind = 'reduction_switch_failed';
			} else {
				continue;
			}
			$tasks[] = [
				'severity' => Task::SEVERITY_ACTION_REQUIRED,
				'message' => $message,
				'objectType' => 'member',
				'objectId' => $state['memberId'],
				'memberId' => $state['memberId'],
				'kind' => $kind,
			];
		}
		return $tasks;
	}

	/** Entfernt alle Nachweise eines Mitglieds samt Dateien (Löschen, Anonymisierung). */
	public function deleteForMember(int $memberId): void {
		foreach ($this->proofs->findByMember($memberId) as $proof) {
			$this->proofs->delete($proof);
			$this->deleteFileAfterCommit((int)$proof->getId());
		}
	}

	/**
	 * @param list<ReductionProof> $proofs
	 * @return array{assignmentId:int, memberId:int, groupName:string, proofHint:string, state:string, validUntil:?string, unlimited:bool, deadline:?string, normalGroupName:string, normalAmountCents:int, annual:bool, rejectReason:?string, proof:?array{id:int, fileName:string}}
	 */
	private function describe(Assignment $assignment, ContributionGroup $group, ContributionGroup $normal, array $proofs): array {
		$newest = $this->latest($assignment, $proofs);
		// Ein ungeprüfter Nachweis ist immer der jüngste: upload() ersetzt ältere.
		$submitted = $newest?->getStatus() === ReductionProof::STATUS_SUBMITTED ? $newest : null;
		$rejected = $newest?->getStatus() === ReductionProof::STATUS_REJECTED ? $newest : null;
		$approved = $this->latestApproved($assignment, $proofs);
		$valid = $approved?->isValidOn($this->clock->today()) === true;
		$unlimited = $approved !== null && $approved->getValidUntil() === null;
		$state = match (true) {
			$submitted !== null => self::STATE_REVIEW,
			$rejected !== null && !$unlimited => self::STATE_REJECTED,
			$valid && $assignment->getProofDue() !== null => self::STATE_EXPIRING,
			$valid => self::STATE_APPROVED,
			default => self::STATE_MISSING,
		};
		$shown = $submitted ?? $approved;
		return [
			'assignmentId' => (int)$assignment->getId(),
			'memberId' => $assignment->getMemberId(),
			'groupName' => (string)$group->getName(),
			'proofHint' => (string)$group->getProofHint(),
			'state' => $state,
			'validUntil' => $approved?->getValidUntil(),
			'unlimited' => $unlimited,
			// Früh eingereicht und abgelehnt: bis zum Ende des bisherigen ist Zeit.
			'deadline' => $assignment->getProofDue() ?? ($rejected !== null && $valid ? $approved->getValidUntil() : null),
			'normalGroupName' => (string)$normal->getName(),
			'normalAmountCents' => $this->normalAmountCents($assignment, $normal),
			'annual' => $normal->isAnnual(),
			'rejectReason' => $rejected?->getRejectReason(),
			'proof' => $shown !== null && $shown->hasFile() ? [
				'id' => (int)$shown->getId(),
				'fileName' => (string)$shown->getFileName(),
			] : null,
		];
	}

	/**
	 * Ein offener Antrag in der Form von {@see describe()}: `groupName` ist die
	 * beantragte Gruppe, `normalGroupName` die bisherige.
	 *
	 * @return array<string, mixed>
	 */
	private function describeApplication(Assignment $assignment, ContributionGroup $reduced, ContributionGroup $current, ReductionProof $proof): array {
		try {
			$effectiveFrom = $this->previewReduction($assignment, $reduced)['effectiveFrom'];
		} catch (\InvalidArgumentException) {
			$effectiveFrom = null; // Passt nicht mehr zusammen; warum, sagt das Bestätigen.
		}
		return [
			'assignmentId' => (int)$assignment->getId(),
			'memberId' => $assignment->getMemberId(),
			'groupName' => (string)$reduced->getName(),
			'proofHint' => (string)$reduced->getProofHint(),
			'state' => self::STATE_APPLIED,
			'validUntil' => null,
			'unlimited' => false,
			'deadline' => null,
			'normalGroupName' => (string)$current->getName(),
			'normalAmountCents' => $assignment->amountCents(),
			'annual' => $reduced->isAnnual(),
			'rejectReason' => null,
			'proof' => ['id' => (int)$proof->getId(), 'fileName' => (string)$proof->getFileName()],
			'reducedAmountCents' => $this->reducedAmountCents($assignment, $reduced),
			'effectiveFrom' => $effectiveFrom,
		];
	}

	/** @return array{effectiveFrom:string, periodStart:string, periodEnd:string, firstDueDate:?string, amountCents:int} */
	private function previewReduction(Assignment $assignment, ContributionGroup $reduced): array {
		[$monthly, $annual] = self::inBasis($reduced, $this->reducedAmountCents($assignment, $reduced));
		return $this->assignmentService->previewChange((int)$assignment->getId(), $monthly, null, $reduced->getId(), null, $annual);
	}

	/**
	 * Der noch ungeprüfte Nachweis für eine Ermäßigung, in der die Zuweisung
	 * noch nicht ist.
	 *
	 * @param list<ReductionProof> $proofs
	 * @param array<int, ContributionGroup> $groups
	 */
	private function application(Assignment $assignment, array $proofs, array $groups): ?ReductionProof {
		foreach ($proofs as $proof) {
			if ($proof->getStatus() === ReductionProof::STATUS_SUBMITTED
				&& ($groups[$proof->getGroupId()] ?? null)?->isReductionOf($assignment->getGroupId()) === true) {
				return $proof;
			}
		}
		return null;
	}

	private function canApplyFor(Assignment $assignment, ContributionGroup $reduced): bool {
		return $reduced->allowsApplication()
			&& $reduced->isReductionOf($assignment->getGroupId())
			&& in_array($assignment->getIntervalMonths(), $reduced->getAllowedIntervalsArray(), true)
			&& $this->reducedAmountCents($assignment, $reduced) < $assignment->amountCents();
	}

	/** Der Standardbeitrag der ermäßigten Gruppe; eine individuelle Untergrenze gilt weiter. */
	private function reducedAmountCents(Assignment $assignment, ContributionGroup $reduced): int {
		return max($reduced->defaultAmountCents(), $assignment->effectiveMinAmountCents($reduced));
	}

	/** @return array{?int, ?int} Monats- und Jahresbetrag, einer davon null */
	private static function inBasis(ContributionGroup $group, int $cents): array {
		return $group->isAnnual() ? [null, $cents] : [$cents, null];
	}

	/** Gilt er noch so lange, dass nach einem neuen nicht gefragt wird? */
	private function isLongValid(ReductionProof $approved): bool {
		return $approved->getValidUntil() === null || $approved->getValidUntil() > $this->inDays(self::REQUEST_DAYS);
	}

	private function howTo(Member $member, IL10N $l): string {
		return $this->mailer->reachesSelfService($member)
			? $l->t('So geht es: „Mein Bereich“ öffnen, beim Beitrag auf „Nachweis hochladen“ klicken und die Datei oder ein Foto auswählen.')
			: $l->t('Bitte schicken Sie den Nachweis an den Vorstand, eine Datei oder ein gut lesbares Foto genügt.');
	}

	private function consequence(Assignment $assignment, ContributionGroup $normal, string $deadline, IL10N $l): string {
		return $l->t('Bitte erledigen Sie das bis zum %1$s. Ohne Nachweis gilt danach der normale Beitrag „%2$s“: %3$s.', [
			GermanDate::format($deadline),
			$normal->getName(),
			$this->amountLabel($this->normalAmountCents($assignment, $normal), $normal, $l),
		]);
	}

	private function amountLabel(int $cents, ContributionGroup $group, IL10N $l): string {
		$amount = $this->currency->format($cents);
		return $group->isAnnual() ? $l->t('%s pro Jahr', [$amount]) : $l->t('%s pro Monat', [$amount]);
	}

	/** Der Standardbeitrag der normalen Gruppe; wer freiwillig mehr zahlt, behält seinen Betrag. */
	private function normalAmountCents(Assignment $assignment, ContributionGroup $normal): int {
		return max($normal->defaultAmountCents(), $assignment->amountCents(), $assignment->effectiveMinAmountCents($normal));
	}

	/** @throws DoesNotExistException */
	private function normalGroup(ContributionGroup $group): ContributionGroup {
		return $this->groups->find((int)$group->getFallbackGroupId());
	}

	/** @param list<ReductionProof> $proofs */
	private function latestApproved(Assignment $assignment, array $proofs): ?ReductionProof {
		return $this->latest($assignment, $proofs, ReductionProof::STATUS_APPROVED);
	}

	/** @param list<ReductionProof> $proofs */
	private function latest(Assignment $assignment, array $proofs, ?string $status = null): ?ReductionProof {
		foreach (array_reverse($proofs) as $proof) {
			if (($status === null || $proof->getStatus() === $status) && $proof->getGroupId() === $assignment->getGroupId()) {
				return $proof;
			}
		}
		return null;
	}

	/** @param list<string> $statuses */
	private function assertReviewable(ReductionProof $proof, array $statuses): Assignment {
		$assignment = $this->assignments->find($proof->getAssignmentId());
		if (!in_array($proof->getStatus(), $statuses, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Dieser Nachweis ist schon geprüft.'));
		}
		$fits = $proof->getGroupId() === $assignment->getGroupId()
			|| ($proof->getStatus() === ReductionProof::STATUS_SUBMITTED && $this->groups->find($proof->getGroupId())->isReductionOf($assignment->getGroupId()));
		if (!$fits || !$this->isLive($assignment)) {
			throw new \InvalidArgumentException($this->l10n->t('Dieser Nachweis gehört nicht mehr zum aktuellen Beitrag des Mitglieds.'));
		}
		return $assignment;
	}

	/** Löscht die Dateien aller Nachweise der Zuweisung außer einem: gebraucht wird nur der geltende. */
	private function dropFiles(Assignment $assignment, ?int $keepId): void {
		foreach ($this->proofs->findByAssignment((int)$assignment->getId()) as $proof) {
			if ((int)$proof->getId() === $keepId || !$proof->hasFile()) {
				continue;
			}
			$proof->setFileName(null);
			$this->proofs->update($proof);
			$this->deleteFileAfterCommit((int)$proof->getId());
		}
	}

	/**
	 * Nachweise zu Beiträgen, die nicht mehr ermäßigt sind (Gruppe von Hand
	 * gewechselt, Austritt): ihre Dateien braucht niemand mehr.
	 *
	 * @param list<Assignment> $live die laufenden Zuweisungen
	 * @param array<int, ContributionGroup> $reduced die ermäßigten Gruppen
	 */
	private function dropOrphans(array $live, array $reduced): void {
		$groupOf = [];
		foreach ($live as $assignment) {
			$groupOf[(int)$assignment->getId()] = $assignment->getGroupId();
		}
		foreach ($this->proofs->findAll() as $proof) {
			$current = $groupOf[$proof->getAssignmentId()] ?? null;
			$group = $reduced[$proof->getGroupId()] ?? null;
			$needed = $group !== null && $current !== null
				&& ($current === $proof->getGroupId() || ($proof->getStatus() === ReductionProof::STATUS_SUBMITTED && $group->isReductionOf($current)));
			if ($needed || !$proof->hasFile()) {
				continue;
			}
			if ($proof->getStatus() === ReductionProof::STATUS_SUBMITTED) {
				$this->proofs->delete($proof); // nie geprüft, also auch nichts festzuhalten
			} else {
				$proof->setFileName(null);
				$this->proofs->update($proof);
			}
			$this->deleteFileAfterCommit((int)$proof->getId());
		}
	}

	private function deleteFileAfterCommit(int $proofId): void {
		$this->transaction->afterCommit(fn () => $this->storage->delete($proofId));
	}

	private function setDeadline(Assignment $assignment, ?string $deadline): void {
		$assignment->setProofDue($deadline);
		$this->assignments->update($assignment);
	}

	/** @return array<int, ContributionGroup> */
	private function groupsById(): array {
		$groups = [];
		foreach ($this->groups->findAll() as $group) {
			$groups[(int)$group->getId()] = $group;
		}
		return $groups;
	}

	/**
	 * @param array<int, ContributionGroup> $groups
	 * @return array<int, ContributionGroup>
	 */
	private static function reducedOnly(array $groups): array {
		return array_filter($groups, static fn (ContributionGroup $group): bool => $group->isReduced());
	}

	/**
	 * @param array<int, ContributionGroup> $groups
	 * @return list<Assignment>
	 */
	private function liveAssignments(array $groups): array {
		return array_values(array_filter(
			$this->assignments->findAll(),
			fn (Assignment $a): bool => isset($groups[$a->getGroupId()]) && $this->isLive($a),
		));
	}

	/** Läuft oder beginnt erst, ist aber weder beendet noch zurückgenommen. */
	private function isLive(Assignment $assignment): bool {
		$validTo = $assignment->getValidTo();
		return $validTo === null || ($validTo >= $this->clock->today() && $validTo >= $assignment->getValidFrom());
	}

	private function inDays(int $days): string {
		return (new \DateTimeImmutable($this->clock->today()))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
	}

	private function now(): string {
		return $this->time->getDateTime()->format(\DateTime::ATOM);
	}
}
