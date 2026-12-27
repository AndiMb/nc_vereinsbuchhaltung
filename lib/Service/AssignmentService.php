<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentEvent;
use OCA\Vereinsbuchhaltung\Db\AssignmentEventMapper;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Pflege der Zuweisungen (Spec §2.2/§3.3 „Zuweisung (Assignment)"):
 * zeitraumbehaftete Kante Mitglied↔Beitragsgruppe, append-only Historie in
 * {@see AssignmentEvent}. Eine Wirksamkeitsregel für Gruppenwechsel/
 * Turnuswechsel/Betragsänderung/Untergrenzen-Erhöhung –
 * {@see EffectivityRuleService} – gilt für alle Änderungsmethoden gleich.
 *
 * {@see previewFirstPeriod()} zeigt seit Issue #69 zusätzlich den
 * vorgeschlagenen Einzugstermin der Prorata-Erstforderung (Spec §3.1 „Schritt
 * 3 … schlägt den Einzugstermin vor") – dieselbe Vorschau bedient sowohl den
 * Aufnahme-Assistenten als auch die bestehende manuelle Zuweisungs-Erfassung
 * (AssignmentDialog.vue).
 */
class AssignmentService {

	private ClubClock $clock;

	public function __construct(
		private AssignmentMapper $mapper,
		private AssignmentEventMapper $eventMapper,
		private ContributionGroupMapper $groupMapper,
		private OpenItemMapper $openItemMapper,
		private ContributionYearService $contributionYear,
		// Erst mit Issue #70 hinzugekommen (Terminplan) – gebraucht sowohl für
		// die Einzugstermin-Vorschau in previewFirstPeriod() (Issue #69) als
		// auch für previewChange() (Issue #76).
		private DueDateScheduleService $dueDateSchedule,
		private ITimeFactory $time,
		private IL10N $l10n,
		private ClubCurrency $currency,
		// Zuweisung und Ereignis (die Historie der Beitragsänderungen) werden
		// gemeinsam geschrieben oder gar nicht (Review 2026-11-18).
		private TransactionRunner $transaction,
		// Erster Einzugstermin der Vorschau und Nachziehen schon angelegter Forderungen.
		private ClaimGenerationService $claimGeneration,
		// Storno, siehe cancelClaimsOfUnstarted().
		private ClaimService $claims,
		?ClubClock $clock = null,
		// Externe Spender (#406) bekommen keine Beitragsgruppe.
		private ?MemberMapper $members = null,
		// In einer Beitragspause wirkt eine Änderung erst danach (Vorschau).
		private ?MemberPauseMapper $pauses = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	/** @return Assignment[] */
	public function findAll(): array {
		return $this->mapper->findAll();
	}

	public function find(int $id): Assignment {
		return $this->mapper->find($id);
	}

	/** @return Assignment[] */
	public function findByMember(int $memberId): array {
		return $this->mapper->findByMember($memberId);
	}

	/**
	 * Bei Gruppen mit Jahresbetrag (Issue #270) zählt `$annualAmountCents`
	 * (Pflicht) samt `$minAnnualOverrideCents`; `$monthlyAmountCents` und
	 * `$minMonthlyAmountOverrideCents` bleiben dort unbeachtet. Bei
	 * Monatsgruppen ist es umgekehrt, ein Jahresbetrag wird abgelehnt. Bei
	 * Spendengruppen (#406) zählt nur `$intervalAmountCents`, siehe
	 * {@see DonationPlanService}.
	 *
	 * @throws \InvalidArgumentException bei ungültigen Werten oder Überlappung
	 * @throws DoesNotExistException wenn es die Gruppe nicht gibt
	 */
	public function create(
		int $memberId,
		int $groupId,
		int $intervalMonths,
		int $monthlyAmountCents,
		string $paymentMethod,
		string $validFrom,
		?string $validTo,
		?int $minMonthlyAmountOverrideCents,
		?string $overrideReason,
		string $actorType,
		?string $actorUid,
		?string $onBehalfNote = null,
		?int $annualAmountCents = null,
		?int $minAnnualOverrideCents = null,
		?int $intervalAmountCents = null,
	): Assignment {
		$group = $this->groupMapper->find($groupId);
		$annual = $group->isAnnual();
		$amountCents = $this->amountInBasis($group, $monthlyAmountCents, $annualAmountCents, $intervalAmountCents);
		if ($amountCents === null) {
			throw new \InvalidArgumentException($group->isDonation()
				? $this->l10n->t('Regelmäßige Spenden werden im Unterreiter „Spenden“ angelegt und geändert.')
				: $this->l10n->t('Diese Beitragsgruppe erwartet einen Jahresbetrag.'));
		}
		if (!$group->isDonation() && $this->members?->findOrNull($memberId)?->isDonorOnly() === true) {
			throw new \InvalidArgumentException($this->l10n->t('Externe Spender zahlen keinen Beitrag. Für eine Beitragsgruppe muss die Akte ein Mitglied sein.'));
		}
		$overrideCents = $annual ? $minAnnualOverrideCents : $minMonthlyAmountOverrideCents;
		if ($group->isDonation()) {
			$overrideCents = null; // Spenden sind freiwillig, eine Untergrenze gibt es nicht.
		}
		$this->assertValidInterval($group, $intervalMonths);
		if ($overrideCents !== null) {
			MonthlyAmount::assertValid($overrideCents, $this->l10n, $annual);
		}
		$this->assertIsoDate($validFrom);
		if ($validTo !== null) {
			$this->assertIsoDate($validTo);
		}
		$this->assertNotInPast($validFrom);
		if ($validTo !== null && $validTo < $validFrom) {
			throw new \InvalidArgumentException($this->l10n->t('Ende der Zuweisung darf nicht vor ihrem Beginn liegen.'));
		}
		$this->assertValidPaymentMethod($paymentMethod);
		$this->assertDirectDebitAvailable($paymentMethod, null);
		$this->assertNotBelow($annual, $amountCents, $overrideCents ?? $group->minAmountCents());
		if (!$group->isDonation()) {
			$this->assertNoOverlap($memberId, $groupId, $validFrom, $validTo, null);
		}

		$assignment = new Assignment();
		$assignment->setMemberId($memberId);
		$assignment->setGroupId($groupId);
		$assignment->setIntervalMonths($intervalMonths);
		$this->applyAmount($assignment, $group->basis(), $amountCents);
		$this->applyMinOverride($assignment, $annual, $overrideCents);
		$assignment->setOverrideReason($overrideReason !== null && trim($overrideReason) !== '' ? trim($overrideReason) : null);
		$assignment->setPaymentMethod($paymentMethod);
		$assignment->setValidFrom($validFrom);
		$assignment->setValidTo($validTo);
		$assignment->setCreatedAt($this->now());

		return $this->transaction->run(function () use ($assignment, $actorType, $actorUid, $onBehalfNote, $groupId, $intervalMonths, $validFrom, $annual, $amountCents): Assignment {
			$assignment = $this->mapper->insert($assignment);
			$this->logEvent($assignment->getId(), AssignmentEvent::TYPE_ASSIGNMENT_STARTED, $actorType, $actorUid, $onBehalfNote, [
				'groupId' => $groupId,
				'intervalMonths' => $intervalMonths,
				'monthlyAmountCents' => $assignment->getMonthlyAmountCents(),
				'validFrom' => $validFrom,
			] + ($annual ? ['annualAmountCents' => $amountCents] : [])
				+ ($assignment->isDonation() ? ['intervalAmountCents' => $amountCents] : []));
			return $assignment;
		});
	}

	/**
	 * Betrag, Turnus und/oder Gruppe ändern – die allgemeinen, künftig auch
	 * per Self-Service erreichbaren Felder (Spec §3.4 Aktionskatalog:
	 * Monatsbeitrag/Turnus „darf", individuelle Untergrenze „darf nicht" –
	 * letztere hat deshalb eine eigene Methode, {@see setMinAmountOverride()}).
	 *
	 * @throws \InvalidArgumentException bei ungültigen Werten
	 * @throws DoesNotExistException wenn es die Zuweisung/Gruppe nicht gibt
	 */
	public function update(
		int $id,
		?int $monthlyAmountCents,
		?int $intervalMonths,
		?int $groupId,
		string $actorType,
		?string $actorUid,
		?string $onBehalfNote = null,
		?string $paymentMethod = null,
		?int $annualAmountCents = null,
		?int $intervalAmountCents = null,
	): Assignment {
		return $this->transaction->run(function () use ($id, $monthlyAmountCents, $intervalMonths, $groupId, $actorType, $actorUid, $onBehalfNote, $paymentMethod, $annualAmountCents, $intervalAmountCents): Assignment {
			$assignment = $this->mapper->find($id);
			$group = $this->groupMapper->find($groupId ?? $assignment->getGroupId());
			$this->assertSameBasis($assignment, $group);
			// Neuer Betrag in der Betragsangabe der Gruppe (Monats- oder Jahresbetrag, Betrag je Einzug), null = unverändert.
			$amountCents = $this->amountInBasis($group, $monthlyAmountCents, $annualAmountCents, $intervalAmountCents);
			$effectiveFrom = $this->effectiveFromFor($assignment);
			if ($paymentMethod !== null) {
				$this->assertValidPaymentMethod($paymentMethod);
				$this->assertDirectDebitAvailable($paymentMethod, $assignment->getPaymentMethod());
			}
			$claimsAffected = false;

			if ($groupId !== null && $groupId !== $assignment->getGroupId()) {
				if (!$group->isDonation()) {
					$this->assertNoOverlap($assignment->getMemberId(), $groupId, $effectiveFrom, $assignment->getValidTo(), $assignment->getId());
				}
				// Turnus und Betrag bleiben beim Gruppenwechsel stehen, müssen aber zur NEUEN Gruppe passen
				// (erlaubter Turnus, Untergrenze) – sonst entstünde eine Zuweisung, die die Gruppe nie zugelassen hätte.
				$this->assertValidInterval($group, $intervalMonths ?? $assignment->getIntervalMonths());
				$this->assertAtLeastMinimum($assignment, $group, $amountCents ?? $assignment->amountCents());
				$this->logEvent($id, AssignmentEvent::TYPE_GROUP_CHANGED, $actorType, $actorUid, $onBehalfNote, [
					'from' => $assignment->getGroupId(), 'to' => $groupId, 'effectiveFrom' => $effectiveFrom,
				]);
				$assignment->setGroupId($groupId);
				// Frist und Nachweise einer Ermäßigung gehören zur bisherigen Gruppe (ReductionService).
				$assignment->setProofDue(null);
				$claimsAffected = true;
			}

			if ($intervalMonths !== null && $intervalMonths !== $assignment->getIntervalMonths()) {
				$this->assertValidInterval($group, $intervalMonths);
				if (!$group->isDonation()) {
					$this->assertIntervalChangeLeavesNoGap($assignment, $intervalMonths);
				}
				// Turnuswechsel-Sonderfall (Spec §3.4): eigene Wirksamkeitsberechnung
				// statt der generischen $effectiveFrom von oben - siehe
				// effectiveFromFor()/EffectivityRuleService::firstUnlockedDay().
				$intervalEffectiveFrom = $this->effectiveFromFor($assignment, $group->isDonation() ? null : $intervalMonths);
				$this->logEvent($id, AssignmentEvent::TYPE_INTERVAL_CHANGED, $actorType, $actorUid, $onBehalfNote, [
					'from' => $assignment->getIntervalMonths(), 'to' => $intervalMonths, 'effectiveFrom' => $intervalEffectiveFrom,
				]);
				$assignment->setIntervalMonths($intervalMonths);
				if ($group->isDonation()) {
					$this->applyAmount($assignment, $group->basis(), $assignment->amountCents()); // Monats-Hilfswert zum neuen Turnus
				}
			}

			if ($amountCents !== null && $amountCents !== $assignment->amountCents()) {
				$this->assertAtLeastMinimum($assignment, $group, $amountCents);
				$this->logEvent($id, AssignmentEvent::TYPE_AMOUNT_CHANGED, $actorType, $actorUid, $onBehalfNote, [
					'from' => $assignment->amountCents(), 'to' => $amountCents, 'effectiveFrom' => $effectiveFrom,
				] + self::basisDetail($group->basis()));
				$this->applyAmount($assignment, $group->basis(), $amountCents);
				$claimsAffected = true;
			}

			if ($paymentMethod !== null && $paymentMethod !== $assignment->getPaymentMethod()) {
				// Zahlungsart wirkt sofort und kennt kein Sperrfenster: die
				// Einzugsfähigkeit liest DirectDebitEligibilityResolver bei jedem
				// Lauf frisch von der Zuweisung – eine Überweiser-Zuweisung liefert
				// ab jetzt keine Einzugsposten mehr, offene Forderungen bleiben
				// bestehen und werden zur Überweisung angemahnt. Das Mandat selbst
				// bleibt unberührt (es wird nur nicht mehr genutzt), siehe Spec §3.5.
				$this->logEvent($id, AssignmentEvent::TYPE_PAYMENT_METHOD_CHANGED, $actorType, $actorUid, $onBehalfNote, [
					'from' => $assignment->getPaymentMethod(), 'to' => $paymentMethod,
				]);
				$assignment->setPaymentMethod($paymentMethod);
			}

			$saved = $this->mapper->update($assignment);
			if ($claimsAffected) {
				// Betrag und Bezeichnung schon angelegter, noch nicht angekündigter Forderungen folgen (Spec §3.3).
				$this->claimGeneration->refreshUnlockedClaims($saved, $group);
			}
			return $saved;
		});
	}

	/**
	 * Individuelle Untergrenze setzen/ändern/entfernen – nur `buchhalter`
	 * (Gate am Controller, siehe AssignmentController). Ersetzt die
	 * Gruppen-Untergrenze in beide Richtungen; unterschreitet der aktuelle
	 * Monatsbeitrag die neue Untergrenze, wird er analog zur
	 * Untergrenzen-Erhöhung (ContributionGroupService) automatisch mit
	 * angehoben statt einen inkonsistenten Zustand stehen zu lassen. Bei einer
	 * Zuweisung mit Jahresbetrag (Issue #270) ist `$overrideCents` ein
	 * Jahresbetrag.
	 *
	 * @throws DoesNotExistException wenn es die Zuweisung nicht gibt
	 */
	public function setMinAmountOverride(
		int $id,
		?int $overrideCents,
		?string $reason,
		string $actorType,
		?string $actorUid,
		?string $onBehalfNote = null,
	): Assignment {
		return $this->transaction->run(function () use ($id, $overrideCents, $reason, $actorType, $actorUid, $onBehalfNote): Assignment {
			$assignment = $this->mapper->find($id);
			$annual = $assignment->isAnnual();
			if ($assignment->isDonation()) {
				throw new \InvalidArgumentException($this->l10n->t('Spenden haben keine Untergrenze.'));
			}
			if ($overrideCents !== null) {
				MonthlyAmount::assertValid($overrideCents, $this->l10n, $annual);
			}
			$this->logEvent($id, AssignmentEvent::TYPE_MIN_AMOUNT_OVERRIDE_SET, $actorType, $actorUid, $onBehalfNote, [
				'from' => $annual ? $assignment->getMinAnnualOverrideCents() : $assignment->getMinMonthlyAmountOverrideCents(), 'to' => $overrideCents,
			] + self::basisDetail($assignment->amountBasis()));
			$this->applyMinOverride($assignment, $annual, $overrideCents);
			$assignment->setOverrideReason($reason !== null && trim($reason) !== '' ? trim($reason) : null);

			if ($overrideCents !== null && $assignment->amountCents() < $overrideCents) {
				$this->logEvent($id, AssignmentEvent::TYPE_AMOUNT_CHANGED, $actorType, $actorUid, $onBehalfNote, [
					'from' => $assignment->amountCents(), 'to' => $overrideCents, 'reason' => 'min_amount_override',
				] + self::basisDetail($assignment->amountBasis()));
				$this->applyAmount($assignment, $assignment->amountBasis(), $overrideCents);
				$saved = $this->mapper->update($assignment);
				$this->claimGeneration->refreshUnlockedClaims($saved);
				return $saved;
			}
			return $this->mapper->update($assignment);
		});
	}

	/**
	 * Zuweisung beenden (manuell, z.B. Sparte gewechselt) – rückt `validTo`
	 * nur vor, verlängert es nie über einen bereits gesetzten Wert hinaus.
	 *
	 * @throws \InvalidArgumentException wenn $validTo vor dem Beginn läge (und die Zuweisung schon begonnen hat)
	 * @throws DoesNotExistException wenn es die Zuweisung nicht gibt
	 */
	public function end(int $id, string $validTo, string $actorType, ?string $actorUid, ?string $onBehalfNote = null): Assignment {
		return $this->transaction->run(function () use ($id, $validTo, $actorType, $actorUid, $onBehalfNote): Assignment {
			$assignment = $this->mapper->find($id);
			$this->assertIsoDate($validTo);
			if ($validTo < $assignment->getValidFrom()) {
				if ($assignment->getValidFrom() <= $this->today()) {
					throw new \InvalidArgumentException($this->l10n->t('Ende der Zuweisung darf nicht vor ihrem Beginn liegen.'));
				}
				// Noch nicht begonnen: „beenden“ heißt zurücknehmen. Das Ende liegt dann einen Tag vor dem Beginn, die
				// Zuweisung wird nie wirksam, erzeugt keine Forderung mehr und bleibt als Ereignis nachvollziehbar.
				$withdrawnTo = (new \DateTimeImmutable($assignment->getValidFrom()))->modify('-1 day')->format('Y-m-d');
				if ($assignment->getValidTo() !== null && $assignment->getValidTo() <= $withdrawnTo) {
					return $assignment;
				}
				$this->cancelClaimsOfUnstarted($assignment, true);
				$assignment->setValidTo($withdrawnTo);
				$this->logEvent($id, AssignmentEvent::TYPE_ASSIGNMENT_ENDED, $actorType, $actorUid, $onBehalfNote, ['validTo' => $withdrawnTo, 'reason' => 'withdrawn']);
				return $this->mapper->update($assignment);
			}
			if ($assignment->getValidTo() !== null && $assignment->getValidTo() <= $validTo) {
				return $assignment; // bereits (frueher oder gleich) beendet - nichts zu tun
			}
			$assignment->setValidTo($validTo);
			$this->logEvent($id, AssignmentEvent::TYPE_ASSIGNMENT_ENDED, $actorType, $actorUid, $onBehalfNote, ['validTo' => $validTo]);
			return $this->mapper->update($assignment);
		});
	}

	/**
	 * Austritts-Hook (Spec §3.1/Issue #68 AK 8): beendet automatisch alle noch
	 * offenen Zuweisungen eines Mitglieds zum Austrittsdatum. Aufgerufen vom
	 * {@see \OCA\Vereinsbuchhaltung\BackgroundJob\MemberDepartureJob} und –
	 * sobald es sie gibt – direkt vom künftigen MemberService (#65), damit die
	 * Wirkung nicht erst mit dem nächsten Tageslauf sichtbar wird.
	 *
	 * @return int Anzahl beendeter Zuweisungen
	 */
	public function onMemberLeft(int $memberId, string $leftAt): int {
		return $this->transaction->run(function () use ($memberId, $leftAt): int {
			$count = 0;
			foreach ($this->mapper->findOpenAsOf($memberId, $leftAt) as $assignment) {
				if ($leftAt < $assignment->getValidFrom()) {
					// Austritt vor dem Beginn: Die Zuweisung wird nie wirksam, wie beim Zurücknehmen in end().
					$this->cancelClaimsOfUnstarted($assignment, false);
				}
				$assignment->setValidTo($leftAt);
				$this->mapper->update($assignment);
				$this->logEvent($assignment->getId(), AssignmentEvent::TYPE_ASSIGNMENT_ENDED, AssignmentEvent::ACTOR_SYSTEM, null, null, [
					'validTo' => $leftAt, 'reason' => 'member_left',
				]);
				$count++;
			}
			return $count;
		});
	}

	/**
	 * Untergrenzen-Erhöhung anwenden (ContributionGroupService::
	 * applyMinAmountIncrease() ruft dies je betroffener Zuweisung auf) – hebt
	 * den Monatsbeitrag exakt auf die neue Untergrenze, nie darüber hinaus.
	 * Zuweisungen mit individueller Untergrenze sind hier nie betroffen (siehe
	 * ContributionGroupService::previewMinAmountIncrease()).
	 */
	public function raiseToMinimum(Assignment $assignment, int $newMinCents, string $actorUid): void {
		$this->transaction->run(function () use ($assignment, $newMinCents, $actorUid): void {
			// Bei einer Zuweisung mit Jahresbetrag (Issue #270) ist $newMinCents ein Jahresbetrag.
			$old = $assignment->amountCents();
			$this->applyAmount($assignment, $assignment->amountBasis(), $newMinCents);
			$this->claimGeneration->refreshUnlockedClaims($this->mapper->update($assignment));
			$this->logEvent($assignment->getId(), AssignmentEvent::TYPE_AMOUNT_CHANGED, AssignmentEvent::ACTOR_STAFF, $actorUid, null, [
				'from' => $old, 'to' => $newMinCents, 'reason' => 'min_amount_increase',
			] + self::basisDetail($assignment->amountBasis()));
		});
	}

	/**
	 * Vorschau der ersten (typischerweise anteiligen) Periode einer Zuweisung
	 * – Prorata-Mathematik (Spec §3.3): angebrochene Monate zählen an beiden
	 * Enden voll, Einzugsbetrag = Monatsbeitrag × Turnusmonate.
	 *
	 * `dueDate` ist der Einzugstermin der Prorata-Erstforderung (Spec
	 * §3.1/§3.5, Issue #69/#70), wie ihn der Tageslauf vergeben wird
	 * ({@see ClaimGenerationService::firstClaimDueDate()}); `scheduledDueDate`
	 * der laut Terminplan. Weichen sie ab, reicht die Zeit für die Vorabinfo
	 * nicht mehr (Nachzügler-Regel).
	 *
	 * @throws \InvalidArgumentException bei unbekannter Zahlungsart
	 * @return array{periodStart:string, periodEnd:string, months:int, amountCents:int, dueDate:string, scheduledDueDate:string}
	 */
	public function previewFirstPeriod(Assignment $assignment): array {
		$this->assertValidPaymentMethod($assignment->getPaymentMethod());
		if ($assignment->isDonation()) {
			$this->assertIsoDate($assignment->getValidFrom());
			[$periodStart, $periodEnd] = DonationPeriod::from($assignment->getValidFrom(), $assignment->getIntervalMonths());
			return [
				'periodStart' => $periodStart,
				'periodEnd' => $periodEnd,
				'months' => $assignment->getIntervalMonths(),
				'amountCents' => $assignment->amountCents(),
			] + $this->claimGeneration->firstClaimDueDate($assignment);
		}
		[$periodStart, $periodEnd] = $this->contributionYear->periodContaining($assignment->getIntervalMonths(), $assignment->getValidFrom());
		$from = max($periodStart, $assignment->getValidFrom());
		$months = ProrataCalculator::monthsSpanned($from, $periodEnd);
		// Ob ein angebrochenes Jahr anteilig zählt, steht an der Gruppe – nur beim Jahresbetrag von Belang (Issue #270).
		$prorate = !$assignment->isAnnual() || $this->groupMapper->find($assignment->getGroupId())->prorates();
		return [
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'months' => $months,
			'amountCents' => ContributionAmount::cents((int)$assignment->getMonthlyAmountCents(), $assignment->getAnnualAmountCents(), $prorate, $from, $periodEnd),
		] + $this->claimGeneration->firstClaimDueDate($assignment);
	}

	/** @return AssignmentEvent[] */
	public function findEvents(int $assignmentId): array {
		return $this->eventMapper->findByAssignment($assignmentId);
	}

	/**
	 * Der früheste laut Wirksamkeitsregel zulässige Stichtag für eine
	 * Änderung an dieser Zuweisung, ausgehend von heute (siehe
	 * {@see EffectivityRuleService}). Solange keine Forderung dieser
	 * Zuweisung je vorabinformiert wurde, ist das schlicht heute.
	 *
	 * @param int|null $newIntervalMonths Turnuswechsel-Sonderfall (Spec §3.4,
	 *                                    Issue #76): wechselt der Turnus, wirkt die Änderung nicht einfach ab
	 *                                    dem Tag nach der letzten gesperrten Periode (das alte Perioden-Raster
	 *                                    ist dann irrelevant), sondern "ab der ersten Periode des NEUEN Turnus,
	 *                                    die vollständig hinter der letzten eingezogenen liegt" - deshalb hier
	 *                                    ab der Sperrgrenze im NEUEN Raster weitergerechnet.
	 *                                    `null`/gleicher Wert wie bisher = generische Regel.
	 */
	private function effectiveFromFor(Assignment $assignment, ?int $newIntervalMonths = null): string {
		// Eine Zuweisung, die erst künftig beginnt, wirkt nie vor ihrem Beginn – auch wenn heute noch nichts gesperrt ist.
		return max($this->effectiveFromWithoutStart($assignment, $newIntervalMonths), $assignment->getValidFrom());
	}

	private function effectiveFromWithoutStart(Assignment $assignment, ?int $newIntervalMonths): string {
		$periods = array_map(
			static fn ($item) => [
				'periodStart' => (string)$item->getPeriodStart(),
				'periodEnd' => (string)$item->getPeriodEnd(),
				'prenotifiedAt' => $item->getPrenotifiedAt(),
			],
			array_values(array_filter(
				$this->openItemMapper->findByAssignment($assignment->getId()),
				static fn ($item) => $item->getPeriodStart() !== null && $item->getPeriodEnd() !== null,
			)),
		);
		$today = $this->today();

		if ($newIntervalMonths === null || $newIntervalMonths === $assignment->getIntervalMonths()) {
			return EffectivityRuleService::firstEffectiveDate($periods, $today);
		}

		$blockedUntil = EffectivityRuleService::firstUnlockedDay($periods);
		if ($blockedUntil === null) {
			return $today;
		}
		// Das Raster des NEUEN Turnus muss nicht an derselben Stelle beginnen
		// wie das alte - periodContaining() kann deshalb eine Periode liefern,
		// die VOR $blockedUntil beginnt (aber $blockedUntil noch enthält). So
		// lange weiterspringen, bis eine Periode vollständig dahinter liegt
		// ("kein Überholen", analog zum Guard in ClaimGenerationService).
		[$periodStart, $periodEnd] = $this->contributionYear->periodContaining($newIntervalMonths, $blockedUntil);
		while ($periodStart < $blockedUntil) {
			[$periodStart, $periodEnd] = $this->contributionYear->periodContaining($newIntervalMonths, PeriodRule::nextDay($periodEnd));
		}
		return max($periodStart, $today);
	}

	/**
	 * Vorschau einer Betrags-/Turnus-/Zahlungsartänderung, OHNE zu speichern (Spec §3.4
	 * Pflicht-UI: "Vorschau vor jedem Speichern - Wirkt ab … · erster Einzug
	 * am … · Betrag"). Dieselbe Validierung wie {@see update()} (Untergrenze,
	 * erlaubter Turnus), damit Vorschau und tatsächliche Änderung nie
	 * auseinanderlaufen - ruft dafür bewusst dieselben privaten
	 * Prüfmethoden auf.
	 *
	 * @return array{effectiveFrom:string, periodStart:string, periodEnd:string, firstDueDate:?string, amountCents:int} firstDueDate null = Beitragspause ohne Ende
	 * @throws \InvalidArgumentException bei ungültigen Werten
	 * @throws DoesNotExistException wenn es die Zuweisung/Gruppe nicht gibt
	 */
	public function previewChange(int $id, ?int $monthlyAmountCents, ?int $intervalMonths, ?int $groupId = null, ?string $paymentMethod = null, ?int $annualAmountCents = null): array {
		$assignment = $this->mapper->find($id);
		if ($paymentMethod !== null) {
			// Nur die Gültigkeit – die Zahlungsart ändert weder Periode noch Betrag, die Vorschau soll aber
			// dieselbe Ablehnung liefern wie update() gleich.
			$this->assertValidPaymentMethod($paymentMethod);
			$this->assertDirectDebitAvailable($paymentMethod, $assignment->getPaymentMethod());
		}
		if ($assignment->isDonation()) {
			// Verwaltung und Self-Service ändern hier nur Beiträge; Spenden laufen über DonationPlanService.
			throw new \InvalidArgumentException($this->l10n->t('Regelmäßige Spenden ändert der Verein. Bitte dort melden oder den Unterreiter „Spenden“ verwenden.'));
		}
		$groupChanged = $groupId !== null && $groupId !== $assignment->getGroupId();
		$group = $this->groupMapper->find($groupChanged ? $groupId : $assignment->getGroupId());
		$this->assertSameBasis($assignment, $group);
		$annual = $group->isAnnual();
		// Neuer Betrag in der Betragsangabe der Gruppe (Monats- oder Jahresbetrag), null = unverändert.
		$amountCents = $this->amountInBasis($group, $monthlyAmountCents, $annualAmountCents);

		$effectiveIntervalMonths = $intervalMonths ?? $assignment->getIntervalMonths();
		// Bei einem Gruppenwechsel zählt der Turnus auch dann, wenn er unverändert bleibt: die neue Gruppe muss ihn erlauben.
		if ($intervalMonths !== null || $groupChanged) {
			$this->assertValidInterval($group, $effectiveIntervalMonths);
		}

		$effectiveAmountCents = $amountCents ?? $assignment->amountCents();
		if ($amountCents !== null || $groupChanged) {
			$this->assertAtLeastMinimum($assignment, $group, $effectiveAmountCents);
		}

		$intervalChanged = $intervalMonths !== null && $intervalMonths !== $assignment->getIntervalMonths();
		$amountChanged = $amountCents !== null && $amountCents !== $assignment->amountCents();
		if ($intervalChanged) {
			$this->assertIntervalChangeLeavesNoGap($assignment, $intervalMonths);
			$effectiveFrom = $this->effectiveFromFor($assignment, $intervalMonths);
		} elseif ($amountChanged || $groupChanged) {
			$effectiveFrom = $this->effectiveFromFor($assignment);
		} else {
			// Nur die Zahlungsart ändert sich (oder gar nichts): das Sperrfenster nach der Vorabinfo
			// schützt den angekündigten BETRAG, die Zahlungsart wirkt sofort – frühestens ab Beginn der
			// Zuweisung (siehe update()). Ein angekündigter Einzug entfällt dann, die Forderung bleibt
			// offen, und der tägliche Mahnlauf schickt die Zahlungsaufforderung zur Überweisung.
			$effectiveFrom = max($this->today(), $assignment->getValidFrom());
		}
		if ($groupChanged) {
			$this->assertNoOverlap($assignment->getMemberId(), $groupId, $effectiveFrom, $assignment->getValidTo(), $assignment->getId());
		}

		// Ab wann die Änderung gilt, ist eine Frage der Vorabinfo; ab wann danach gezahlt wird, eine der Beitragspause.
		$plan = new PausePlan($this->pauses?->findByMember($assignment->getMemberId()) ?? []);
		$payingFrom = $plan->firstUnpausedDay($effectiveFrom);
		[$periodStart, $periodEnd] = $this->contributionYear->periodContaining($effectiveIntervalMonths, $payingFrom ?? $effectiveFrom);
		$from = max($periodStart, $payingFrom ?? $effectiveFrom);
		$to = $plan->lastUnpausedDay($from, $periodEnd);
		$prorate = $group->prorates() || $plan->cuts($from, $to, $periodStart, $periodEnd);

		return [
			'effectiveFrom' => $effectiveFrom,
			'periodStart' => $periodStart,
			'periodEnd' => $to,
			'firstDueDate' => $payingFrom !== null ? $this->dueDateSchedule->dueDateForPeriod($effectiveIntervalMonths, $from) : null,
			'amountCents' => $annual
				? ContributionAmount::cents(0, $effectiveAmountCents, $prorate, $from, $to)
				: ContributionAmount::cents($effectiveAmountCents, null, true, $from, $to),
		];
	}

	/** Der Beitrag (in der Betragsangabe der Gruppe) darf die wirksame Untergrenze (individuelle, sonst die der Gruppe) nicht unterschreiten. */
	private function assertAtLeastMinimum(Assignment $assignment, ContributionGroup $group, int $amountCents): void {
		$this->assertNotBelow($group->isAnnual(), $amountCents, $assignment->effectiveMinAmountCents($group));
	}

	private function assertNotBelow(bool $annual, int $amountCents, int $effectiveMin): void {
		if ($amountCents >= $effectiveMin) {
			return;
		}
		throw new \InvalidArgumentException($annual
			? $this->l10n->t('Der Jahresbeitrag darf die Untergrenze von %s nicht unterschreiten.', [$this->currency->format($effectiveMin)])
			: $this->l10n->t('Der Monatsbeitrag darf die Untergrenze von %s nicht unterschreiten.', [$this->currency->format($effectiveMin)]));
	}

	/**
	 * Der übergebene Betrag in der Betragsangabe der Gruppe (Issue #270):
	 * Jahresbetrag bei Jahresgruppen, sonst Monatsbetrag; null, wenn keiner
	 * mitkam. Ein Betrag in der jeweils anderen Angabe wird abgelehnt – als
	 * Monats- statt Jahreswert gelesen läge er um den Faktor 12 daneben.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function amountInBasis(ContributionGroup $group, ?int $monthlyAmountCents, ?int $annualAmountCents, ?int $intervalAmountCents = null): ?int {
		if ($group->isDonation() !== ($intervalAmountCents !== null)) {
			if (!$group->isDonation()) {
				throw new \InvalidArgumentException($this->l10n->t('Das ist keine Spendengruppe.'));
			}
			if ($annualAmountCents !== null || ($monthlyAmountCents ?? 0) !== 0) {
				throw new \InvalidArgumentException($this->l10n->t('Regelmäßige Spenden werden im Unterreiter „Spenden“ angelegt und geändert.'));
			}
			return null;
		}
		if ($intervalAmountCents !== null) {
			if ($intervalAmountCents <= 0) {
				throw new \InvalidArgumentException($this->l10n->t('Der Spendenbetrag muss größer als 0 sein.'));
			}
			MonthlyAmount::assertValid($intervalAmountCents, $this->l10n, true);
			return $intervalAmountCents;
		}
		if ($group->isAnnual()) {
			if ($annualAmountCents === null && $monthlyAmountCents !== null && $monthlyAmountCents !== 0) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Beitragsgruppe erwartet einen Jahresbetrag.'));
			}
			$amountCents = $annualAmountCents;
		} else {
			if ($annualAmountCents !== null) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Beitragsgruppe erwartet einen Monatsbetrag.'));
			}
			$amountCents = $monthlyAmountCents;
		}
		if ($amountCents !== null) {
			// Hier, vor jeder Rechnung: ein zu hoher Betrag liefe in Vorschau und Forderungslauf über.
			MonthlyAmount::assertValid($amountCents, $this->l10n, $group->isAnnual());
		}
		return $amountCents;
	}

	/**
	 * Eine Zuweisung bleibt bei ihrer Betragsangabe: ihr Betrag bliebe beim
	 * Wechsel in eine Gruppe der anderen Angabe stehen, hätte dort aber eine
	 * andere Bedeutung. Beenden und neu zuweisen ist der Weg.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function assertSameBasis(Assignment $assignment, ContributionGroup $group): void {
		if ($assignment->getId() !== null && $assignment->amountBasis() !== $group->basis() && $assignment->getGroupId() !== $group->getId()) {
			throw new \InvalidArgumentException($this->l10n->t('Ein Wechsel zwischen Gruppen mit unterschiedlicher Betragsangabe (pro Monat und pro Jahr) ist nicht möglich. Bitte die Zuweisung beenden und neu anlegen.'));
		}
	}

	/** Betrag in der Betragsangabe setzen; bei Jahresbeträgen und Spenden trägt die Monatsspalte nur den gerundeten Monatswert. */
	private function applyAmount(Assignment $assignment, string $basis, int $amountCents): void {
		$assignment->setAnnualAmountCents($basis === ContributionGroup::BASIS_YEAR ? $amountCents : null);
		$assignment->setIntervalAmountCents($basis === ContributionGroup::BASIS_INTERVAL ? $amountCents : null);
		$assignment->setMonthlyAmountCents(match ($basis) {
			ContributionGroup::BASIS_YEAR => ContributionAmount::monthlyFromAnnual($amountCents),
			ContributionGroup::BASIS_INTERVAL => ContributionAmount::monthlyFromInterval($amountCents, $assignment->getIntervalMonths()),
			default => $amountCents,
		});
	}

	private function applyMinOverride(Assignment $assignment, bool $annual, ?int $overrideCents): void {
		$assignment->setMinAnnualOverrideCents($annual ? $overrideCents : null);
		$assignment->setMinMonthlyAmountOverrideCents($annual ? null : $overrideCents);
	}

	/** Kennzeichnet Ereignis-Beträge als Jahreswerte oder Beträge je Einzug; ohne den Schlüssel sind es Monatswerte (alle Altereignisse). */
	private static function basisDetail(string $basis): array {
		return $basis !== ContributionGroup::BASIS_MONTH ? ['basis' => $basis] : [];
	}

	private function assertValidInterval(ContributionGroup $group, int $intervalMonths): void {
		if (!in_array($intervalMonths, $group->getAllowedIntervalsArray(), true)) {
			throw new \InvalidArgumentException($this->l10n->t('Dieser Turnus ist für die gewählte Beitragsgruppe nicht erlaubt.'));
		}
	}

	/**
	 * Vereinswährung (#202): Lastschrift gibt es nur in Euro. Eine bestehende
	 * Lastschrift-Zuweisung bleibt änderbar (Betrag, Turnus), solange die
	 * Zahlungsart gleich bleibt – nur der Wechsel auf Lastschrift ist gesperrt.
	 */
	private function assertDirectDebitAvailable(string $paymentMethod, ?string $current): void {
		if ($paymentMethod === Assignment::PAYMENT_METHOD_DIRECT_DEBIT && $current !== Assignment::PAYMENT_METHOD_DIRECT_DEBIT) {
			$this->currency->assertSepaAvailable($this->l10n);
		}
	}

	private function assertValidPaymentMethod(string $paymentMethod): void {
		if (!in_array($paymentMethod, Assignment::PAYMENT_METHODS, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannte Zahlungsart.'));
		}
	}

	/**
	 * Storniert die offenen Forderungen einer Zuweisung, die nie wirksam wird
	 * (zurückgenommen oder Austritt vor dem Beginn): Der Tageslauf legt die
	 * erste Forderung schon vor dem Beginn an ({@see ClaimGenerationService}),
	 * ohne Zuweisung hätte sie nie existieren dürfen.
	 *
	 * @param bool $strict true: eine Forderung in einem freigegebenen oder
	 *                     eingereichten Lauf bricht mit der Erklärung aus
	 *                     {@see ClaimService::cancel()} ab. false (Austritts-Lauf): sie bleibt
	 *                     stehen und wird von Hand geklärt, der Lauf für die übrigen Mitglieder läuft weiter.
	 * @throws \InvalidArgumentException nur mit `$strict`
	 */
	private function cancelClaimsOfUnstarted(Assignment $assignment, bool $strict): void {
		$reason = $this->l10n->t('Die Zuweisung wurde vor ihrem Beginn beendet.');
		foreach ($this->openItemMapper->findByAssignment($assignment->getId()) as $item) {
			if (ClaimStateResolver::resolveForItem($item) !== ClaimStateResolver::STATE_OPEN) {
				continue;
			}
			try {
				$this->claims->cancel($item->getId(), $reason);
			} catch (\InvalidArgumentException $e) {
				if ($strict) {
					throw $e;
				}
			}
		}
	}

	/** „valid_from (nie in der Vergangenheit)" – Spec §2.2/§3.1. */
	/**
	 * Ein Turnuswechsel darf keine Zeit ohne Beitrag hinterlassen.
	 *
	 * Die Forderungserzeugung setzt nach der zuletzt berechneten Periode im
	 * Raster des NEUEN Turnus fort und nimmt die erste Periode, die vollständig
	 * dahinter liegt. Endet die Berechnung nicht an einer Grenze dieses
	 * Rasters, bliebe die Zeit bis dorthin ohne Forderung: wer im Februar von
	 * monatlich auf jährlich wechselte, zahlte für März bis Dezember nichts.
	 * Solange noch nichts berechnet ist, gibt es keine Lücke – die erste
	 * Periode rechnet anteilig ab Beginn der Zuweisung.
	 *
	 * @throws \InvalidArgumentException wenn der Wechsel eine Lücke ließe
	 */
	private function assertIntervalChangeLeavesNoGap(Assignment $assignment, int $newIntervalMonths): void {
		$billedUntil = null;
		foreach ($this->openItemMapper->findByAssignment((int)$assignment->getId()) as $item) {
			if ($item->getPeriodEnd() !== null && ($billedUntil === null || $item->getPeriodEnd() > $billedUntil)) {
				$billedUntil = $item->getPeriodEnd();
			}
		}
		if ($billedUntil === null || ($assignment->getValidTo() !== null && $billedUntil >= $assignment->getValidTo())) {
			return;
		}
		$next = PeriodRule::nextDay($billedUntil);
		[$periodStart, $periodEnd] = $this->contributionYear->periodContaining($newIntervalMonths, $next);
		if ($periodStart === $next) {
			return;
		}
		throw new \InvalidArgumentException($this->l10n->t(
			'Dieser Turnuswechsel ist im Moment nicht möglich: Der Beitrag ist bis %1$s berechnet, die nächste volle Periode im neuen Turnus beginnt erst am %2$s. Die Zeit dazwischen bliebe ohne Beitrag. Der Wechsel geht, sobald die Berechnung an einer Periodengrenze des neuen Turnus endet – spätestens zum Ende des Beitragsjahres.',
			[GermanDate::format($billedUntil), GermanDate::format(PeriodRule::nextDay($periodEnd))],
		));
	}

	/**
	 * Beginn und Ende werden als Text verglichen und gespeichert; etwas
	 * anderes als ein Kalenderdatum ließe später die Forderungserzeugung
	 * abbrechen und landete ungeprüft in Ausdrucken.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function assertIsoDate(string $date): void {
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte ein gültiges Datum angeben (JJJJ-MM-TT).'));
		}
	}

	private function assertNotInPast(string $validFrom): void {
		if ($validFrom < $this->today()) {
			throw new \InvalidArgumentException($this->l10n->t('Der Beginn einer Zuweisung darf nicht in der Vergangenheit liegen.'));
		}
	}

	/**
	 * „keine zeitlich überlappende Doppelzuweisung zur selben Gruppe" – zwei
	 * Zeiträume mit NULL als „unbegrenzt" überlappen, wenn keiner ganz vor dem
	 * anderen endet.
	 *
	 * @throws \InvalidArgumentException bei Überlappung
	 */
	private function assertNoOverlap(int $memberId, int $groupId, string $validFrom, ?string $validTo, ?int $excludeId): void {
		$newEnd = $validTo ?? '9999-12-31';
		foreach ($this->mapper->findByMemberAndGroup($memberId, $groupId) as $existing) {
			if ($existing->getId() === $excludeId) {
				continue;
			}
			$existingEnd = $existing->getValidTo() ?? '9999-12-31';
			if ($existing->getValidFrom() <= $newEnd && $validFrom <= $existingEnd) {
				throw new \InvalidArgumentException($this->l10n->t('Das Mitglied hat für diesen Zeitraum bereits eine Zuweisung zu dieser Beitragsgruppe.'));
			}
		}
	}

	private function logEvent(int $assignmentId, string $type, string $actorType, ?string $actorUid, ?string $onBehalfNote, array $details): void {
		$event = new AssignmentEvent();
		$event->setAssignmentId($assignmentId);
		$event->setType($type);
		$event->setActorType($actorType);
		$event->setActorUid($actorUid);
		$event->setOnBehalfNote($onBehalfNote !== null && trim($onBehalfNote) !== '' ? trim($onBehalfNote) : null);
		$event->setDetailsArray($details);
		$event->setCreatedAt($this->now());
		$this->eventMapper->insert($event);
	}

	private function today(): string {
		return $this->clock->today();
	}

	private function now(): string {
		return $this->time->getDateTime()->format(\DateTime::ATOM);
	}
}
