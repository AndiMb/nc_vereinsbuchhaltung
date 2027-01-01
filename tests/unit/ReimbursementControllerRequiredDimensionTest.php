<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\ReimbursementController;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Service\ActorContextService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionSettings;
use OCA\Vereinsbuchhaltung\Service\NumberRangeService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementMatchingService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementPresenter;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementTransferService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Zuordnung eines Kontoumsatzes zu einer Auslage ist Handeingabe: mit
 * „Pflichtangaben erzwingen“ (Issue #429) prüft der Endpunkt die
 * Pflicht-Dimensionen des Aufwandskontos, bevor gebucht wird.
 */
class ReimbursementControllerRequiredDimensionTest extends TestCase {

	private ReimbursementService&MockObject $service;
	private RequiredDimensionGuard&MockObject $guard;

	private function controller(): ReimbursementController {
		$tx = new BankTransaction();
		$tx->setId(9);
		$tx->setAmountCents(-4250);
		$txMapper = $this->createMock(BankTransactionMapper::class);
		$txMapper->method('find')->willReturn($tx);
		$this->service = $this->createMock(ReimbursementService::class);
		$this->guard = $this->createMock(RequiredDimensionGuard::class);
		return new ReimbursementController(
			$this->createMock(IRequest::class),
			$this->createMock(ActorContextService::class),
			$this->createMock(PermissionService::class),
			$this->service,
			$this->createMock(ReimbursementPresenter::class),
			$this->createMock(ReimbursementMapper::class),
			$this->createMock(ReimbursementFileService::class),
			$this->createMock(ReimbursementTransferService::class),
			$this->createMock(ReimbursementMatchingService::class),
			$txMapper,
			$this->createMock(NumberRangeService::class),
			$this->createMock(IL10N::class),
			$this->guard,
			$this->createMock(InvoiceSubmissionService::class),
			$this->createMock(InvoiceSubmissionSettings::class),
			$this->createMock(AuditService::class),
		);
	}

	public function testReichtKontoBetragUndVerteilungAnDiePruefung(): void {
		$controller = $this->controller();
		$this->guard->expects($this->once())->method('assert')->with($this->anything(), [[
			'accountId' => 5200,
			'amountCents' => 4250,
			'allocations' => [['costCenterId' => 7, 'amountCents' => 4250]],
		]]);
		$this->service->expects($this->once())->method('payFromBankTransaction');

		$this->assertSame(200, $controller->assignTransaction(3, 9, 5200, [['costCenterId' => 7, 'amount' => 42.5]])->getStatus());
	}

	public function testFehlendePflichtangabeWirdAbgelehntUndNichtGebucht(): void {
		$controller = $this->controller();
		$this->guard->method('assert')->willThrowException(new \InvalidArgumentException('Pflichtangabe fehlt'));
		$this->service->expects($this->never())->method('payFromBankTransaction');

		$response = $controller->assignTransaction(3, 9, 5200);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Pflichtangabe fehlt'], $response->getData());
	}
}
