<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Controller\AccountController;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\OpeningBalanceService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Pflicht je Dimension am Konto (#354): was der Controller an den Dienst weitergibt. */
class AccountControllerTest extends TestCase {
	private AccountService&MockObject $service;

	private function controller(): AccountController {
		$this->service = $this->createMock(AccountService::class);
		return new AccountController(
			$this->createMock(IRequest::class),
			$this->service,
			$this->createMock(OpeningBalanceService::class),
			$this->createMock(AuditService::class),
			$this->createMock(IL10N::class),
		);
	}

	public function testUpdateReichtRequiredDimensionIdsNurBeiAngabeWeiter(): void {
		$controller = $this->controller();
		$captured = [];
		$this->service->method('update')->willReturnCallback(function (int $id, string $userId, array $data) use (&$captured): Account {
			$captured[] = $data;
			return new Account();
		});

		$controller->update(7, costCenterRequired: false);
		$controller->update(7, requiredDimensionIds: []);
		$controller->update(7, requiredDimensionIds: [2, 3]);

		$this->assertArrayNotHasKey('requiredDimensionIds', $captured[0]);
		$this->assertSame(false, $captured[0]['costCenterRequired']);
		$this->assertSame([], $captured[1]['requiredDimensionIds']);
		$this->assertSame([2, 3], $captured[2]['requiredDimensionIds']);
	}

	public function testUnbekannteDimensionIst400(): void {
		$controller = $this->controller();
		$this->service->method('update')->willThrowException(new \InvalidArgumentException('Dimension nicht gefunden'));

		$response = $controller->update(7, requiredDimensionIds: [99]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Dimension nicht gefunden'], $response->getData());
	}

	public function testCreateReichtDieListeWeiter(): void {
		$controller = $this->controller();
		$this->service->expects($this->once())->method('create')
			->with(Application::BOOK, '5300', 'X', 'expense', null, false, null, null, null, null, null, true, true, null, null, false, null, [2])
			->willReturn(new Account());

		$this->assertSame(Http::STATUS_CREATED, $controller->create('5300', 'X', 'expense', requiredDimensionIds: [2])->getStatus());
	}
}
