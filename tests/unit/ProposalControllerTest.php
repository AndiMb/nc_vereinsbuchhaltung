<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Controller\ProposalController;
use OCA\Vereinsbuchhaltung\Db\Proposal;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Interne Schnittstelle der Oberfläche für Buchungsvorschläge (#321): Liste der
 * offenen und Verwerfen. Anders als die öffentliche OCS-Schnittstelle behält sie
 * die interne id, die die Oberfläche zum Verwerfen und Markieren braucht.
 */
class ProposalControllerTest extends TestCase {

	private ProposalService&MockObject $service;

	protected function setUp(): void {
		$this->service = $this->createMock(ProposalService::class);
	}

	private function controller(): ProposalController {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return new ProposalController($this->createMock(IRequest::class), $this->service, $l10n);
	}

	private function proposal(int $id): Proposal {
		$proposal = new Proposal();
		$proposal->setId($id);
		$proposal->setExternalRef('ref-' . $id);
		$proposal->setStatus(Proposal::STATUS_OPEN);
		return $proposal;
	}

	private function declaredRole(string $method): ?string {
		$attributes = (new \ReflectionMethod(ProposalController::class, $method))->getAttributes(RequiresRole::class);
		return $attributes === [] ? null : $attributes[0]->newInstance()->role;
	}

	public function testRollenLesenAbRevisorVerwerfenAbBuchhalter(): void {
		$this->assertSame(PermissionService::ROLE_READ, $this->declaredRole('index'));
		$this->assertSame(PermissionService::ROLE_WRITE, $this->declaredRole('dismiss'));
	}

	public function testListeNurOffene(): void {
		$list = [$this->proposal(3), $this->proposal(4)];
		$this->service->expects($this->once())->method('listOpen')->with(Application::BOOK)->willReturn($list);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($list, $response->getData());
		$this->assertSame(3, $response->getData()[0]->jsonSerialize()['id'], 'die interne id bleibt erhalten');
	}

	public function testVerwerfen200(): void {
		$proposal = $this->proposal(5);
		$this->service->expects($this->once())->method('dismiss')->with(Application::BOOK, 5)->willReturn($proposal);

		$response = $this->controller()->dismiss(5);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($proposal, $response->getData());
	}

	public function testVerwerfenUnbekannt404(): void {
		$this->service->method('dismiss')->willThrowException(new DoesNotExistException('weg'));

		$response = $this->controller()->dismiss(9);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Vorschlag nicht gefunden'], $response->getData());
	}

	public function testVerwerfenGebucht409(): void {
		$this->service->method('dismiss')->willThrowException(new ConflictException('Nur offene Vorschläge können verworfen werden.'));

		$response = $this->controller()->dismiss(9);

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['message' => 'Nur offene Vorschläge können verworfen werden.'], $response->getData());
	}
}
