<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Regelmäßige Spenden (#406) von Mitgliedern und externen Spendern.
 *
 * Eine regelmäßige Spende ist eine Zuweisung zu einer Spendengruppe: Tageslauf,
 * Vorabinfo, Lastschriftlauf und Bankabgleich behandeln sie damit wie einen
 * Beitrag, mit demselben Mandat und in derselben Mail. Die Forderungen tragen
 * den Typ `spende` ({@see \OCA\Vereinsbuchhaltung\Db\OpenItem::TYPE_DONATION}).
 */
class DonationPlanService {

	public function __construct(
		private AssignmentService $assignments,
		private AssignmentMapper $assignmentMapper,
		private ContributionGroupMapper $groups,
		private ContributionGroupService $groupService,
		private MemberMapper $members,
		private DirectDebitEligibilityResolver $eligibility,
		private IL10N $l10n,
	) {
	}

	/**
	 * Alle regelmäßigen Spenden, laufende zuerst, dann nach Name.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function list(): array {
		$groups = [];
		foreach ($this->groups->findAll() as $group) {
			if ($group->isDonation()) {
				$groups[(int)$group->getId()] = $group;
			}
		}
		if ($groups === []) {
			return [];
		}
		$members = $this->members->findAllById();
		$rows = [];
		foreach ($this->assignmentMapper->findAll() as $assignment) {
			$group = $groups[$assignment->getGroupId()] ?? null;
			if ($group === null) {
				continue;
			}
			$member = $members[$assignment->getMemberId()] ?? null;
			$rows[] = $assignment->jsonSerialize() + [
				'groupName' => $group->getName(),
				'donorName' => $member?->displayName() ?? $this->l10n->t('(unbekanntes Mitglied #%s)', [(string)$assignment->getMemberId()]),
				'donorOnly' => $member?->isDonorOnly() ?? false,
				'missingMandate' => $assignment->getPaymentMethod() === Assignment::PAYMENT_METHOD_DIRECT_DEBIT
					&& !$this->eligibility->hasCollectibleMandate($assignment->getMemberId()),
			];
		}
		$ended = static fn (array $row): int => $row['validTo'] !== null && !$row['active'] ? 1 : 0;
		usort($rows, static fn (array $a, array $b): int => [$ended($a), mb_strtolower($a['donorName']), $a['id']] <=> [$ended($b), mb_strtolower($b['donorName']), $b['id']]);
		return $rows;
	}

	/**
	 * @param int|null $groupId Spendengruppe; null = die erste aktive, sonst wird eine angelegt
	 * @throws \InvalidArgumentException bei ungültigen Angaben
	 * @throws DoesNotExistException wenn es Mitglied oder Gruppe nicht gibt
	 */
	public function create(int $memberId, int $amountCents, int $intervalMonths, string $paymentMethod, string $validFrom, ?string $validTo, ?int $groupId, ?string $actorUid): Assignment {
		if ($this->members->find($memberId)->isRedacted()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Mitglied ist anonymisiert.'));
		}
		if ($amountCents <= 0) {
			// Vor dem Anlegen der Spendengruppe, sonst bliebe sie bei einem Fehler leer zurück.
			throw new \InvalidArgumentException($this->l10n->t('Der Spendenbetrag muss größer als 0 sein.'));
		}
		$group = $groupId !== null ? $this->donationGroup($groupId) : $this->defaultGroup();
		return $this->assignments->create(
			$memberId,
			(int)$group->getId(),
			$intervalMonths,
			0,
			$paymentMethod,
			$validFrom,
			$validTo,
			null,
			null,
			'staff',
			$actorUid,
			intervalAmountCents: $amountCents,
		);
	}

	/**
	 * @throws \InvalidArgumentException bei ungültigen Angaben
	 * @throws DoesNotExistException wenn es die Spende nicht gibt
	 */
	public function update(int $id, int $amountCents, int $intervalMonths, string $paymentMethod, ?int $groupId, ?string $actorUid): Assignment {
		$this->plan($id);
		if ($groupId !== null) {
			$this->donationGroup($groupId);
		}
		return $this->assignments->update($id, null, $intervalMonths, $groupId, 'staff', $actorUid, paymentMethod: $paymentMethod, intervalAmountCents: $amountCents);
	}

	/**
	 * @throws \InvalidArgumentException bei ungültigem Datum
	 * @throws DoesNotExistException wenn es die Spende nicht gibt
	 */
	public function end(int $id, string $validTo, ?string $actorUid): Assignment {
		$this->plan($id);
		return $this->assignments->end($id, $validTo, 'staff', $actorUid);
	}

	/**
	 * Erster Einzug einer noch nicht gespeicherten Spende.
	 *
	 * @return array{periodStart:string, periodEnd:string, months:int, amountCents:int, dueDate:string, scheduledDueDate:string}
	 * @throws \InvalidArgumentException bei ungültigen Angaben
	 */
	public function preview(int $amountCents, int $intervalMonths, string $paymentMethod, string $validFrom): array {
		if (!in_array($intervalMonths, ContributionGroup::VALID_INTERVALS, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Dieser Turnus ist für die gewählte Beitragsgruppe nicht erlaubt.'));
		}
		$assignment = new Assignment();
		$assignment->setIntervalMonths($intervalMonths);
		$assignment->setIntervalAmountCents(max(1, $amountCents));
		$assignment->setPaymentMethod($paymentMethod);
		$assignment->setValidFrom($validFrom);
		return $this->assignments->previewFirstPeriod($assignment);
	}

	private function plan(int $id): Assignment {
		$assignment = $this->assignments->find($id);
		if (!$assignment->isDonation()) {
			throw new DoesNotExistException('Keine regelmäßige Spende.');
		}
		return $assignment;
	}

	private function donationGroup(int $id): ContributionGroup {
		$group = $this->groups->find($id);
		if (!$group->isDonation()) {
			throw new \InvalidArgumentException($this->l10n->t('Das ist keine Spendengruppe.'));
		}
		return $group;
	}

	private function defaultGroup(): ContributionGroup {
		foreach ($this->groups->findAll() as $group) {
			if ($group->isDonation() && $group->getIsActive()) {
				return $group;
			}
		}
		return $this->groupService->createDonationGroup($this->l10n->t('Spende'));
	}
}
