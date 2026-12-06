<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\Sepa\ContributionCostCenterResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Forderung → Zuweisung → Beitragsgruppe → Vorgabe-Kostenstelle (Issue #333).
 * Jedes fehlende Glied heißt „keine Kostenstelle“, nie ein Fehler: die
 * Verbuchung eines Einzugs darf an einer Vorgabe nicht scheitern.
 */
class ContributionCostCenterResolverTest extends TestCase {

	private AssignmentMapper&MockObject $assignments;
	private ContributionGroupMapper&MockObject $groups;
	private CostCenterDefaults&MockObject $defaults;
	private LineAllocationMapper&MockObject $allocations;

	protected function setUp(): void {
		$this->assignments = $this->createMock(AssignmentMapper::class);
		$this->groups = $this->createMock(ContributionGroupMapper::class);
		$this->defaults = $this->createMock(CostCenterDefaults::class);
		$this->defaults->method('usableIds')->willReturn([3, 5]);
		$this->allocations = $this->createMock(LineAllocationMapper::class);
	}

	private function resolver(): ContributionCostCenterResolver {
		return new ContributionCostCenterResolver($this->assignments, $this->groups, $this->defaults, $this->allocations);
	}

	private function item(?int $assignmentId): OpenItem {
		$item = new OpenItem();
		$item->setId(100);
		$item->setAssignmentId($assignmentId);
		return $item;
	}

	private function assignment(int $groupId): Assignment {
		$assignment = new Assignment();
		$assignment->setGroupId($groupId);
		return $assignment;
	}

	/** @param list<int>|int|null $valueIds */
	private function group(array|int|null $valueIds): ContributionGroup {
		$group = new ContributionGroup();
		$group->setDefaultsList($valueIds === null ? [] : (array)$valueIds);
		return $group;
	}

	public function testKostenstelleDerGruppe(): void {
		$this->assignments->method('find')->with(7)->willReturn($this->assignment(2));
		$this->groups->method('find')->with(2)->willReturn($this->group(3));

		$this->assertSame([3], $this->resolver()->forOpenItem($this->item(7)));
	}

	public function testOhneZuweisungNull(): void {
		$this->assignments->expects($this->never())->method('find');

		$this->assertSame([], $this->resolver()->forOpenItem($this->item(null)));
	}

	public function testGruppeOhneKostenstelleNull(): void {
		$this->assignments->method('find')->willReturn($this->assignment(2));
		$this->groups->method('find')->willReturn($this->group(null));

		$this->assertSame([], $this->resolver()->forOpenItem($this->item(7)));
	}

	/** Inaktive Kostenstelle oder ausgeschaltetes Modul: die Vorgabe greift nicht. */
	public function testNichtNutzbareKostenstelleNull(): void {
		$this->assignments->method('find')->willReturn($this->assignment(2));
		$this->groups->method('find')->willReturn($this->group(9));

		$this->assertSame([], $this->resolver()->forOpenItem($this->item(7)));
	}

	public function testUnbekannteZuweisungNull(): void {
		$this->assignments->method('find')->willThrowException(new DoesNotExistException('weg'));

		$this->assertSame([], $this->resolver()->forOpenItem($this->item(7)));
	}

	public function testUnbekannteGruppeNull(): void {
		$this->assignments->method('find')->willReturn($this->assignment(2));
		$this->groups->method('find')->willThrowException(new DoesNotExistException('weg'));

		$this->assertSame([], $this->resolver()->forOpenItem($this->item(7)));
	}

	/** Ein Sammeleinzug hat viele Posten derselben Zuweisung über die Monate – einmal lesen reicht. */
	public function testGleicheZuweisungWirdNurEinmalGeladen(): void {
		$this->assignments->expects($this->once())->method('find')->with(7)->willReturn($this->assignment(2));
		$this->groups->expects($this->once())->method('find')->with(2)->willReturn($this->group(5));
		$resolver = $this->resolver();

		$this->assertSame([[5], [5]], [$resolver->forOpenItem($this->item(7)), $resolver->forOpenItem($this->item(7))]);
	}

	// ---- Rücklastschrift: nur zurücknehmen, was der Einzug der Kostenstelle gab ----

	private function paidItem(?int $journalId): OpenItem {
		$item = $this->item(7);
		$item->setPaidJournalId($journalId);
		return $item;
	}

	/** @param list<int>|int $costCenterId */
	private function groupDefault(array|int $costCenterId): void {
		$this->assignments->method('find')->willReturn($this->assignment(2));
		$this->groups->method('find')->willReturn($this->group($costCenterId));
	}

	public function testRueckgabeTraegtDieKostenstelleWennDerEinzugSieTrug(): void {
		$this->groupDefault(3);
		$this->allocations->method('findByJournal')->with(900)->willReturn([11 => [['costCenterId' => 3, 'amountCents' => 4500]]]);

		$this->assertSame([3], $this->resolver()->forReturn($this->paidItem(900)));
	}

	/**
	 * Der Einzug wurde verbucht, bevor die Gruppe eine Vorgabe hatte (oder das
	 * Modul lief): die Rückgabe darf die Kostenstelle nicht ins Minus buchen.
	 */
	public function testRueckgabeBleibtOhneWennDerEinzugKeineKostenstelleTrug(): void {
		$this->groupDefault(3);
		$this->allocations->method('findByJournal')->with(900)->willReturn([]);

		$this->assertSame([], $this->resolver()->forReturn($this->paidItem(900)));
	}

	public function testRueckgabeBleibtOhneWennDieVorgabeInzwischenEineAndereIst(): void {
		$this->groupDefault(5);
		$this->allocations->method('findByJournal')->willReturn([11 => [['costCenterId' => 3, 'amountCents' => 4500]]]);

		$this->assertSame([], $this->resolver()->forReturn($this->paidItem(900)));
	}

	public function testVorgabenInZweiDimensionen(): void {
		$this->defaults = $this->createMock(CostCenterDefaults::class);
		$this->defaults->method('usableIds')->willReturn([11, 21]);
		$this->groupDefault([11, 21]);

		$this->assertSame([11, 21], $this->resolver()->forOpenItem($this->item(7)));
	}

	/** Eine inaktive Dimension fällt einzeln weg, die andere bleibt. */
	public function testInaktiveDimensionFaelltWeg(): void {
		$this->defaults = $this->createMock(CostCenterDefaults::class);
		$this->defaults->method('usableIds')->willReturn([11]);
		$this->groupDefault([11, 21]);

		$this->assertSame([11], $this->resolver()->forOpenItem($this->item(7)));
	}

	/** Trug die Einzugsbuchung nur den Wert 11, nimmt die Rückgabe nur 11 zurück. */
	public function testRueckgabeNurWerteDieDieBuchungTrug(): void {
		$this->defaults = $this->createMock(CostCenterDefaults::class);
		$this->defaults->method('usableIds')->willReturn([11, 21]);
		$this->groupDefault([11, 21]);
		$this->allocations->method('findByJournal')->willReturn([11 => [['costCenterId' => 11, 'amountCents' => 4500]]]);

		$this->assertSame([11], $this->resolver()->forReturn($this->paidItem(900)));
	}

	public function testRueckgabeOhneEinzugsbuchungBleibtOhne(): void {
		$this->groupDefault(3);
		$this->allocations->expects($this->never())->method('findByJournal');

		$this->assertSame([], $this->resolver()->forReturn($this->paidItem(null)));
	}
}
