<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\TransactionController;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * `GET /api/transactions/context` (Issue #255): „Zuzuordnen" lädt nur noch
 * offene Umsätze; Historie für Vorschläge, Fortschritt und die Umsätze der
 * Journal-Zeilen kommen als Kennzahlen aus diesem Endpunkt.
 */
class TransactionControllerTest extends TestCase {

	private BankTransactionMapper&MockObject $txMapper;
	private PeriodService&MockObject $periods;
	private BookingService&MockObject $bookingService;
	private RequiredDimensionGuard&MockObject $requiredDimensions;

	protected function setUp(): void {
		$this->txMapper = $this->createMock(BankTransactionMapper::class);
		$this->periods = $this->createMock(PeriodService::class);
		$this->bookingService = $this->createMock(BookingService::class);
		$this->requiredDimensions = $this->createMock(RequiredDimensionGuard::class);
	}

	private function controller(): TransactionController {
		return new TransactionController(
			$this->createMock(IRequest::class),
			$this->txMapper,
			$this->bookingService,
			$this->periods,
			$this->createMock(IL10N::class),
			$this->requiredDimensions,
		);
	}

	private function assigned(int $id, int $journalId, ?string $counterparty, ?int $contra): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId($id);
		$tx->setStatus('assigned');
		$tx->setJournalId($journalId);
		$tx->setCounterparty($counterparty);
		$tx->setContraAccountId($contra);
		return $tx;
	}

	public function testKontextLiefertHistorieFortschrittUndBuchungenDerPeriode(): void {
		$this->periods->expects($this->once())->method('range')->with($this->anything(), 7)->willReturn(['2026-01-01', '2026-12-31']);
		$history = [['counterparty' => 'Stadtwerke', 'contraAccountId' => 4200, 'count' => 3]];
		$this->txMapper->method('counterpartyHistory')->willReturn($history);
		$this->txMapper->method('statusCounts')->willReturn(['total' => 10, 'assigned' => 6]);
		$this->txMapper->expects($this->once())->method('findAssignedInRange')
			->with($this->anything(), '2026-01-01', '2026-12-31')
			->willReturn([
				$this->assigned(1, 101, 'Stadtwerke', 4200),
				$this->assigned(2, 102, 'Bäckerei', 4300),
				// Ohne Zahlungspartner oder Gegenkonto bietet das Journal keine Regel an.
				$this->assigned(3, 103, null, 4300),
				$this->assigned(4, 104, 'Kasse', null),
			]);

		$data = $this->controller()->context(7)->getData();

		$this->assertSame(['history', 'progress', 'byJournal'], array_keys($data));
		$this->assertSame($history, $data['history']);
		$this->assertSame(['total' => 10, 'assigned' => 6], $data['progress']);
		$this->assertSame([101, 102], array_keys($data['byJournal']));
		$this->assertSame(1, $data['byJournal'][101]->getId());
		$this->assertSame(2, $data['byJournal'][102]->getId());
	}

	public function testKontextOhneTreffernLiefertEinLeeresObjektStattEinesArrays(): void {
		$this->periods->method('range')->willReturn([null, null]);
		$this->txMapper->method('counterpartyHistory')->willReturn([]);
		$this->txMapper->method('statusCounts')->willReturn(['total' => 0, 'assigned' => 0]);
		$this->txMapper->method('findAssignedInRange')->willReturn([]);

		$data = $this->controller()->context(null)->getData();

		$this->assertInstanceOf(\stdClass::class, $data['byJournal']);
		$this->assertSame('{}', json_encode($data['byJournal']));
	}

	// --- Aufheben mit Vorschlägen (#321) -------------------------------------

	public function testAufhebenNenntDieWiederGeoeffnetenVorschlaege(): void {
		$tx = $this->assigned(5, 101, 'Stadtwerke', 4200);
		$this->txMapper->method('find')->willReturn($tx);
		$tx->setStatus('unassigned');
		$this->bookingService->expects($this->once())->method('unassignWithProposals')
			->willReturn(['tx' => $tx, 'reopenedProposalIds' => [3, 4]]);

		$data = $this->controller()->unassign(5)->getData();

		// Zusätzlicher Schlüssel, die übrigen wie bisher die Bankzeile.
		$this->assertSame([3, 4], $data['reopenedProposalIds']);
		$this->assertSame(5, $data['id']);
		$this->assertSame('unassigned', $data['status']);
	}

	// --- Pflichtangaben beim Zuordnen (Issue #429) ---------------------------

	private function unassigned(int $amountCents): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(5);
		$tx->setAmountCents($amountCents);
		return $tx;
	}

	public function testEinzelzuordnungReichtKontoBetragUndVerteilungAnDiePruefung(): void {
		$tx = $this->unassigned(-12050);
		$this->txMapper->method('find')->willReturn($tx);
		$this->requiredDimensions->expects($this->once())->method('assert')->with($this->anything(), [[
			'accountId' => 4200,
			'amountCents' => 12050,
			'allocations' => [['costCenterId' => 7, 'amountCents' => 12050]],
		]]);
		$this->bookingService->expects($this->once())->method('assign')->willReturn($tx);

		$response = $this->controller()->assign(5, 4200, [], [['costCenterId' => 7, 'amount' => 120.5]]);

		$this->assertSame(200, $response->getStatus());
	}

	public function testEinzelzuordnungOhneVerteilungZaehltAlsNichtZugeordnet(): void {
		$tx = $this->unassigned(5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->requiredDimensions->expects($this->once())->method('assert')->with($this->anything(), [[
			'accountId' => 4200,
			'amountCents' => 5000,
			'allocations' => [],
		]]);
		$this->bookingService->method('assign')->willReturn($tx);

		$this->controller()->assign(5, 4200);
	}

	public function testFehlendePflichtangabeWirdAbgelehntUndNichtGebucht(): void {
		$this->txMapper->method('find')->willReturn($this->unassigned(5000));
		$this->requiredDimensions->method('assert')->willThrowException(new \InvalidArgumentException('Pflichtangabe fehlt'));
		$this->bookingService->expects($this->never())->method('assign');
		$this->bookingService->expects($this->never())->method('assignParts');

		$response = $this->controller()->assign(5, 4200);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Pflichtangabe fehlt'], $response->getData());
	}

	public function testAufteilungReichtJedenTeilAnDiePruefung(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->requiredDimensions->expects($this->once())->method('assert')->with($this->anything(), [
			['accountId' => 4200, 'amountCents' => 6000, 'allocations' => [['costCenterId' => 7, 'amountCents' => 6000]]],
			['accountId' => 4300, 'amountCents' => 4000],
		]);
		$this->bookingService->expects($this->once())->method('assignParts')->willReturn($tx);

		$this->controller()->assign(5, 0, [
			['accountId' => 4200, 'amount' => 60, 'allocations' => [['costCenterId' => 7, 'amount' => 60]]],
			['accountId' => 4300, 'amount' => 40],
		]);
	}

	/** Issue #442: ein negativer Teil geht ohne Vorzeichen in die Pflichtprüfung, samt Anteilen. */
	public function testNegativerTeilGehtOhneVorzeichenInDiePruefung(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->requiredDimensions->expects($this->once())->method('assert')->with($this->anything(), [
			['accountId' => 4200, 'amountCents' => 12000],
			['accountId' => 4300, 'amountCents' => 2000, 'allocations' => [['costCenterId' => 7, 'amountCents' => 2000]]],
		]);
		$this->bookingService->expects($this->once())->method('assignParts')->with($tx, [
			['accountId' => 4200, 'amountCents' => 12000],
			['accountId' => 4300, 'amountCents' => -2000, 'allocations' => [['costCenterId' => 7, 'amountCents' => -2000]]],
		])->willReturn($tx);

		$this->controller()->assign(5, 0, [
			['accountId' => 4200, 'amount' => 120],
			['accountId' => 4300, 'amount' => -20, 'allocations' => [['costCenterId' => 7, 'amount' => -20]]],
		]);
	}

	// --- Buchungsvorschläge (#321) -------------------------------------------

	public function testZuordnungReichtVorschlagsIdsDurch(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assignParts')
			->with($tx, $this->anything(), [5, 6])
			->willReturn($tx);

		$response = $this->controller()->assign(5, 0, [
			['accountId' => 4200, 'amount' => 60],
			['accountId' => 4300, 'amount' => 40],
		], null, ['5', 6]);

		$this->assertSame(200, $response->getStatus());
	}

	public function testEinzelzuordnungReichtVorschlagsIdsDurch(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assign')
			->with($tx, 4200, null, [5])
			->willReturn($tx);

		$this->controller()->assign(5, 4200, [], null, ['5']);
	}

	public function testOhneVorschlaegeLeereListe(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assign')
			->with($tx, 4200, null, [])
			->willReturn($tx);

		$this->controller()->assign(5, 4200);
	}

	/**
	 * Kennungen müssen ganze Zahlen oder Ziffernfolgen sein. Vorher machte
	 * intval aus "5abc" eine 5, aus true und [9] eine 1 – und buchte womöglich
	 * einen anderen Vorschlag als gemeint.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function ungueltigeVorschlagsIds(): array {
		return [
			'Ziffern mit Rest' => [['5abc']],
			'bool' => [[true]],
			'verschachtelt' => [[[9]]],
			'Fließkomma' => [[5.5]],
			'negativ als Text' => [['-5']],
			'leere Zeichenkette' => [['']],
			'keine Liste' => ['5'],
			'null als Zahl' => [[0]],
			'negative Zahl' => [[-5]],
			'null als Text' => [['0']],
		];
	}

	#[DataProvider('ungueltigeVorschlagsIds')]
	public function testUngueltigeVorschlagsIdsGeben400(mixed $proposalIds): void {
		$this->txMapper->method('find')->willReturn($this->unassigned(10000));
		$this->bookingService->expects($this->never())->method('assign');
		$this->bookingService->expects($this->never())->method('assignParts');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$controller = new TransactionController(
			$this->createMock(IRequest::class),
			$this->txMapper,
			$this->bookingService,
			$this->periods,
			$l10n,
			$this->requiredDimensions,
		);

		$response = $controller->assign(5, 4200, [], null, $proposalIds);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Ungültige Vorschlagskennung.'], $response->getData());
	}

	public function testVorschlagsIdsNullHeisstKeineVorschlaege(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assign')
			->with($tx, 4200, null, [])
			->willReturn($tx);

		$response = $this->controller()->assign(5, 4200, [], null, null);

		$this->assertSame(200, $response->getStatus());
	}

	public function testZuordnungReichtStandDurch(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assignParts')
			->with($tx, $this->anything(), [5, 6], [5 => '2027-01-01T10:00:00+00:00', 6 => '2027-01-01T10:00:01+00:00'])
			->willReturn($tx);

		// JSON-Objekt mit den Kennungen als Schlüssel, wie die Oberfläche es schickt.
		$versions = json_decode('{"5": "2027-01-01T10:00:00+00:00", "6": "2027-01-01T10:00:01+00:00"}', true);
		$response = $this->controller()->assign(5, 0, [
			['accountId' => 4200, 'amount' => 60],
			['accountId' => 4300, 'amount' => 40],
		], null, [5, 6], $versions);

		$this->assertSame(200, $response->getStatus());
	}

	public function testEinzelzuordnungReichtStandDurch(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assign')
			->with($tx, 4200, null, [5], [5 => '2027-01-01T10:00:00+00:00'])
			->willReturn($tx);

		$this->controller()->assign(5, 4200, [], null, [5], ['5' => '2027-01-01T10:00:00+00:00']);
	}

	public function testOhneStandWieBisher(): void {
		$tx = $this->unassigned(10000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->bookingService->expects($this->once())->method('assign')
			->with($tx, 4200, null, [5], null)
			->willReturn($tx);

		$this->controller()->assign(5, 4200, [], null, [5]);
	}

	/** @return array<string, array{mixed, mixed}> */
	public static function ungueltigeStaende(): array {
		return [
			'Stand ohne Vorschläge' => [null, ['5' => '2027-01-01T10:00:00+00:00']],
			'Zeichenkette statt Zuordnung' => [[5], '2027-01-01T10:00:00+00:00'],
			'Wert keine Zeichenkette' => [[5], ['5' => 1767225600]],
			'Schlüssel keine Kennung' => [[5], ['x' => '2027-01-01T10:00:00+00:00']],
		];
	}

	#[DataProvider('ungueltigeStaende')]
	public function testUngueltigerStandGibt400(mixed $proposalIds, mixed $proposalVersions): void {
		$this->txMapper->method('find')->willReturn($this->unassigned(10000));
		$this->bookingService->expects($this->never())->method('assign');
		$this->bookingService->expects($this->never())->method('assignParts');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$controller = new TransactionController(
			$this->createMock(IRequest::class),
			$this->txMapper,
			$this->bookingService,
			$this->periods,
			$l10n,
			$this->requiredDimensions,
		);

		$response = $controller->assign(5, 4200, [], null, $proposalIds, $proposalVersions);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Ungültiger Stand eines Vorschlags.'], $response->getData());
	}

	public function testVorschlagskonfliktGibt409(): void {
		$this->txMapper->method('find')->willReturn($this->unassigned(10000));
		$this->bookingService->method('assign')->willThrowException(new ConflictException('Ein Vorschlag wurde inzwischen geändert, gebucht oder zurückgezogen. Bitte neu laden.'));

		$response = $this->controller()->assign(5, 4200, [], null, [5]);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['message' => 'Ein Vorschlag wurde inzwischen geändert, gebucht oder zurückgezogen. Bitte neu laden.'], $response->getData());
	}
}
