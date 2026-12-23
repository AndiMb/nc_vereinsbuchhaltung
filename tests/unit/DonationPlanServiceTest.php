<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Service\AssignmentService;
use OCA\Vereinsbuchhaltung\Service\ContributionGroupService;
use OCA\Vereinsbuchhaltung\Service\DirectDebitEligibilityResolver;
use OCA\Vereinsbuchhaltung\Service\DonationPlanService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Regelmäßige Spenden (#406): Zuweisungen zu einer Spendengruppe, mit eigener Liste und eigenen Regeln. */
class DonationPlanServiceTest extends TestCase {

	private AssignmentService&MockObject $assignments;
	private AssignmentMapper&MockObject $mapper;
	private ContributionGroupService&MockObject $groupService;
	/** @var array<int, ContributionGroup> */
	private array $groups = [];
	private Member $member;

	protected function setUp(): void {
		$this->assignments = $this->createMock(AssignmentService::class);
		$this->mapper = $this->createMock(AssignmentMapper::class);
		$this->groupService = $this->createMock(ContributionGroupService::class);
		$this->groups = [1 => $this->group(1, false), 5 => $this->group(5, true)];
		$this->member = new Member();
		$this->member->setId(7);
		$this->member->setLastName('Spender');
		$this->member->setDonorOnly(1);
	}

	private function group(int $id, bool $donation): ContributionGroup {
		$group = new ContributionGroup();
		$group->setId($id);
		$group->setName('Gruppe ' . $id);
		$group->setIsActive(true);
		$group->setClaimType($donation ? OpenItem::TYPE_DONATION : null);
		return $group;
	}

	private function plan(int $id, int $groupId, ?int $cents, ?string $validTo = null): Assignment {
		$a = new Assignment();
		$a->setId($id);
		$a->setMemberId(7);
		$a->setGroupId($groupId);
		$a->setIntervalMonths(3);
		$a->setIntervalAmountCents($cents);
		$a->setMonthlyAmountCents(833);
		$a->setPaymentMethod(Assignment::PAYMENT_METHOD_DIRECT_DEBIT);
		$a->setValidFrom('2020-01-01');
		$a->setValidTo($validTo);
		return $a;
	}

	private function service(): DonationPlanService {
		$groups = $this->createMock(ContributionGroupMapper::class);
		$groups->method('findAll')->willReturnCallback(fn (): array => array_values($this->groups));
		$groups->method('find')->willReturnCallback(fn (int $id): ContributionGroup => $this->groups[$id] ?? throw new DoesNotExistException(''));
		$members = $this->createMock(MemberMapper::class);
		$members->method('find')->willReturn($this->member);
		$members->method('findAllById')->willReturn([7 => $this->member]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		return new DonationPlanService($this->assignments, $this->mapper, $groups, $this->groupService, $members, new DirectDebitEligibilityResolver($this->mapper, $this->createMock(MandateMapper::class)), $l10n);
	}

	public function testListeZeigtNurSpendenBeendeteZuletzt(): void {
		$this->mapper->method('findAll')->willReturn([$this->plan(1, 5, 2500, '2020-12-31'), $this->plan(2, 5, 1000), $this->plan(3, 1, null)]);

		$rows = $this->service()->list();

		$this->assertSame([2, 1], array_column($rows, 'id'));
		$this->assertSame('Spender', $rows[0]['donorName']);
		$this->assertTrue($rows[0]['donorOnly']);
		$this->assertTrue($rows[0]['missingMandate'], 'Lastschrift ohne aktives Mandat');
		$this->assertSame(10.0, (float)$rows[0]['intervalAmount']);
	}

	public function testErsteSpendeLegtIhreGruppeAn(): void {
		$this->groups = [1 => $this->group(1, false)];
		$this->groupService->expects($this->once())->method('createDonationGroup')->with('Spende')->willReturn($this->group(9, true));
		$this->assignments->expects($this->once())->method('create')
			->with(7, 9, 3, 0, 'direct_debit', '2027-01-01', null, null, null, 'staff', 'kasse', null, null, null, 2500)
			->willReturn($this->plan(1, 9, 2500));

		$this->service()->create(7, 2500, 3, 'direct_debit', '2027-01-01', null, null, 'kasse');
	}

	public function testUngueltigerBetragLegtKeineGruppeAn(): void {
		$this->groups = [];
		$this->groupService->expects($this->never())->method('createDonationGroup');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(7, 0, 12, 'direct_debit', '2027-01-01', null, null, 'kasse');
	}

	public function testBeitragsgruppeWirdAbgelehnt(): void {
		$this->assignments->expects($this->never())->method('create');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('keine Spendengruppe');
		$this->service()->create(7, 2500, 12, 'direct_debit', '2027-01-01', null, 1, 'kasse');
	}

	/** Eine Beitragszuweisung lässt sich über die Spenden-Schnittstelle weder ändern noch beenden. */
	public function testBeitragszuweisungIstKeineSpende(): void {
		$this->assignments->method('find')->willReturn($this->plan(3, 1, null));
		$this->assignments->expects($this->never())->method('end');

		$this->expectException(DoesNotExistException::class);
		$this->service()->end(3, '2026-12-31', 'kasse');
	}
}
