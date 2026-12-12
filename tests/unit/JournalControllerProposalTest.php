<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\JournalController;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\AccountStatementService;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\CostCenter\LineAllocationWriter;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #321: „Buchung anlegen“ aus einem Vorschlag reicht dessen Kennung an den
 * Dienst durch; ein Konflikt wird 409, ein ungültiger Vorschlag 400.
 */
class JournalControllerProposalTest extends TestCase {

	private JournalService&MockObject $journalService;

	protected function setUp(): void {
		$this->journalService = $this->createMock(JournalService::class);
	}

	private function controller(): JournalController {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []): string => $text);
		return new JournalController(
			$this->createMock(IRequest::class),
			$this->createMock(JournalMapper::class),
			$this->createMock(JournalLineMapper::class),
			$this->createMock(AccountMapper::class),
			$this->createMock(BankTransactionMapper::class),
			$this->createMock(PeriodService::class),
			$this->journalService,
			$this->createMock(AccountStatementService::class),
			$l10n,
			$this->createMock(ClubCurrency::class),
			$this->createMock(CostCenterSettings::class),
			$this->createMock(LineAllocationWriter::class),
			$this->createMock(RequiredDimensionGuard::class),
		);
	}

	private function create(?int $proposalId) {
		return $this->controller()->create('2026-03-01', 'Beiträge', 1200, 4000, 1240.0, null, [], $proposalId);
	}

	public function testAnlegenReichtVorschlagDurch(): void {
		$journal = new Journal();
		$journal->setId(77);
		$this->journalService->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-03-01', 'Beiträge', null, $this->anything(), null, true, 9)
			->willReturn($journal);

		$this->assertSame(201, $this->create(9)->getStatus());
	}

	public function testAnlegenOhneVorschlag(): void {
		$this->journalService->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-03-01', 'Beiträge', null, $this->anything(), null, true, null)
			->willReturn(new Journal());

		$this->assertSame(201, $this->create(null)->getStatus());
	}

	public function testVorschlagskonfliktGibt409(): void {
		$this->journalService->method('createBookingLines')->willThrowException(new ConflictException('geändert'));
		$response = $this->create(9);
		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['message' => 'geändert'], $response->getData());
	}

	public function testUngueltigerVorschlagGibt400(): void {
		$this->journalService->method('createBookingLines')->willThrowException(new \InvalidArgumentException('Buchung nicht gefunden'));
		$this->assertSame(400, $this->create(9)->getStatus());
	}
}
