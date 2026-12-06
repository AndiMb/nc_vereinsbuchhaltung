<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Sepa;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;

/**
 * Vorgaben einer Beitragsforderung (Issue #333, #354): Forderung →
 * Zuweisung → Beitragsgruppe → Vorgaben je Dimension.
 *
 * Jedes fehlende Glied heißt „keine Vorgabe“, nie ein Fehler – die
 * Verbuchung eines Einzugs darf an einer Vorgabe nicht scheitern. Das gilt
 * auch für eine Kostenstelle, die inaktiv ist, und für das ausgeschaltete
 * Modul ({@see CostCenterDefaults::usableIds()}).
 */
class ContributionCostCenterResolver {

	/** @var array<int, list<int>> Zuweisung => nutzbare Vorgaben ihrer Gruppe, für die Dauer des Requests */
	private array $byAssignment = [];

	/** @var array<int, list<int>> Buchung => Kostenstellen, die sie trägt */
	private array $byJournal = [];

	public function __construct(
		private AssignmentMapper $assignments,
		private ContributionGroupMapper $groups,
		private CostCenterDefaults $defaults,
		private ?LineAllocationMapper $allocations = null,
	) {
	}

	/** @return list<int> die nutzbaren Vorgaben der Gruppe, je Dimension höchstens einer */
	public function forOpenItem(OpenItem $item): array {
		$assignmentId = $item->getAssignmentId();
		if ($assignmentId === null) {
			return [];
		}
		if (!array_key_exists($assignmentId, $this->byAssignment)) {
			$this->byAssignment[$assignmentId] = $this->lookup($assignmentId);
		}
		return $this->byAssignment[$assignmentId];
	}

	/**
	 * Kostenstellen für die Rückgabe eines Einzugs: die Vorgaben der Gruppe –
	 * aber nur die, welche die Buchung des Einzugs auch trug. Wurde der Einzug
	 * ohne Kostenstelle verbucht (Modul damals aus, Gruppe noch ohne Vorgabe)
	 * oder ist die Vorgabe inzwischen eine andere, bliebe sonst ein Minus auf
	 * einer Kostenstelle stehen, die den Erlös nie bekommen hat.
	 *
	 * @return list<int>
	 */
	public function forReturn(OpenItem $item): array {
		$costCenterIds = $this->forOpenItem($item);
		$journalId = $item->getPaidJournalId();
		if ($costCenterIds === [] || $journalId === null || $this->allocations === null) {
			return [];
		}
		if (!isset($this->byJournal[$journalId])) {
			$ids = [];
			foreach ($this->allocations->findByJournal($journalId) as $lineAllocations) {
				foreach ($lineAllocations as $allocation) {
					$ids[] = $allocation['costCenterId'];
				}
			}
			$this->byJournal[$journalId] = array_values(array_unique($ids));
		}
		return array_values(array_filter($costCenterIds, fn (int $id): bool => in_array($id, $this->byJournal[$journalId], true)));
	}

	/** @return list<int> */
	private function lookup(int $assignmentId): array {
		try {
			$group = $this->groups->find($this->assignments->find($assignmentId)->getGroupId());
		} catch (\Throwable) {
			return [];
		}
		$usable = $this->defaults->usableIds(Application::BOOK);
		return array_values(array_filter($group->getDefaultsList(), static fn (int $id): bool => in_array($id, $usable, true)));
	}
}
