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
use PHPUnit\Framework\Attributes\DataProvider;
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

	private function create(mixed $proposalId) {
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

	public function testVorschlagAlsZiffernfolge(): void {
		$this->journalService->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-03-01', 'Beiträge', null, $this->anything(), null, true, 9)
			->willReturn(new Journal());

		$this->assertSame(201, $this->create('9')->getStatus());
	}

	/**
	 * Nextcloud castet einen int-Parameter still: aus "5abc" würde 5, aus true
	 * eine 1. Die Kennung wird deshalb selbst geprüft.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function ungueltigeVorschlagsIds(): array {
		return [
			'Ziffern mit Rest' => ['5abc'],
			'bool' => [true],
			'Liste' => [[9]],
			'Fließkomma' => [5.5],
			'leere Zeichenkette' => [''],
			'null als Zahl' => [0],
			'negative Zahl' => [-5],
			'negativ als Text' => ['-5'],
			'null als Text' => ['0'],
		];
	}

	#[DataProvider('ungueltigeVorschlagsIds')]
	public function testUngueltigeVorschlagskennungGibt400(mixed $proposalId): void {
		$this->journalService->expects($this->never())->method('createBookingLines');

		$response = $this->create($proposalId);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Ungültige Vorschlagskennung.'], $response->getData());
	}

	public function testAnlegenReichtStandDurch(): void {
		$this->journalService->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-03-01', 'Beiträge', null, $this->anything(), null, true, 9, '2027-01-01T10:00:00+00:00')
			->willReturn(new Journal());

		$response = $this->controller()->create('2026-03-01', 'Beiträge', 1200, 4000, 1240.0, null, [], 9, '2027-01-01T10:00:00+00:00');

		$this->assertSame(201, $response->getStatus());
	}

	/** @return array<string, array{mixed, mixed}> */
	public static function ungueltigeStaende(): array {
		return [
			'Stand ohne Vorschlag' => [null, '2027-01-01T10:00:00+00:00'],
			'Zahl' => [9, 1767225600],
			'Liste' => [9, ['2027-01-01T10:00:00+00:00']],
			'bool' => [9, true],
		];
	}

	#[DataProvider('ungueltigeStaende')]
	public function testUngueltigerStandGibt400(mixed $proposalId, mixed $proposalVersion): void {
		$this->journalService->expects($this->never())->method('createBookingLines');

		$response = $this->controller()->create('2026-03-01', 'Beiträge', 1200, 4000, 1240.0, null, [], $proposalId, $proposalVersion);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Ungültiger Stand eines Vorschlags.'], $response->getData());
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
