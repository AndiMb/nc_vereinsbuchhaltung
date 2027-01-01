<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\ProposalApiController;
use OCA\Vereinsbuchhaltung\Controller\TransactionController;
use OCA\Vereinsbuchhaltung\Exception\ForbiddenException;
use OCA\Vereinsbuchhaltung\Exception\PaymentTransferredException;
use OCA\Vereinsbuchhaltung\Exception\PeriodClosedException;
use OCA\Vereinsbuchhaltung\Exception\PeriodNotFoundException;
use OCA\Vereinsbuchhaltung\Middleware\PermissionMiddleware;
use OCA\Vereinsbuchhaltung\Service\ActorContextService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionAccess;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementAccess;
use OCA\Vereinsbuchhaltung\Service\SelfServiceService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * #321: an der öffentlichen OCS-Schnittstelle kommen die Fehler der App im
 * OCS-Umschlag an. Die Middleware wandelt sie für einen OCSController in
 * OCS-Ausnahmen und wirft sie weiter; Nextclouds OCSMiddleware baut daraus die
 * Antwort mit dem HTTP-Status. Für die übrigen Controller bleibt es bei der
 * JSON-Antwort.
 *
 * Controller ohne Konstruktor, Aufbau wie {@see PermissionMiddlewareDeclaredRoleTest}.
 */
class PermissionMiddlewareOcsTest extends TestCase {

	private function middleware(string $role = PermissionService::ROLE_ADMIN, string $verb = 'GET'): PermissionMiddleware {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('getRole')->willReturn($role);
		$request = $this->createMock(IRequest::class);
		$request->method('getMethod')->willReturn($verb);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PermissionMiddleware(
			$permissions,
			$this->createMock(SelfServiceService::class),
			$this->createMock(ReimbursementAccess::class),
			$this->createMock(InvoiceSubmissionAccess::class),
			new ActorContextService($this->createMock(IUserSession::class)),
			$request,
			$l10n,
		);
	}

	/**
	 * @param class-string<Controller> $class
	 */
	private function controller(string $class): Controller {
		return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
	}

	private function thrownAt(string $class, \Exception $exception): \Throwable {
		try {
			$this->middleware()->afterException($this->controller($class), 'create', $exception);
		} catch (\Throwable $thrown) {
			return $thrown;
		}
		$this->fail('Für einen OCSController muss die Middleware werfen, nicht antworten.');
	}

	public function testFestgeschriebenesJahrWird423(): void {
		$original = new PeriodClosedException('Das Geschäftsjahr 2026 ist festgeschrieben.');
		$thrown = $this->thrownAt(ProposalApiController::class, $original);

		$this->assertInstanceOf(OCSException::class, $thrown);
		$this->assertSame(423, $thrown->getCode());
		$this->assertSame('Das Geschäftsjahr 2026 ist festgeschrieben.', $thrown->getMessage());
		$this->assertSame($original, $thrown->getPrevious());
	}

	public function testFehlendeRolleWird403(): void {
		$thrown = $this->thrownAt(ProposalApiController::class, new ForbiddenException('Keine Schreibberechtigung.'));

		$this->assertInstanceOf(OCSForbiddenException::class, $thrown);
		$this->assertSame(403, $thrown->getCode());
		$this->assertSame('Keine Schreibberechtigung.', $thrown->getMessage());
	}

	public function testUnbekannterZeitraumWird404(): void {
		$thrown = $this->thrownAt(ProposalApiController::class, new PeriodNotFoundException('Zeitraum nicht gefunden'));

		$this->assertInstanceOf(OCSNotFoundException::class, $thrown);
		$this->assertSame(404, $thrown->getCode());
	}

	public function testUmgebuchteZahlungWird409(): void {
		$thrown = $this->thrownAt(ProposalApiController::class, new PaymentTransferredException('umgebucht'));

		$this->assertInstanceOf(OCSException::class, $thrown);
		$this->assertSame(409, $thrown->getCode());
	}

	public function testFremdeAusnahmeWirdUnveraendertWeitergeworfen(): void {
		$original = new \RuntimeException('kaputt');

		$this->assertSame($original, $this->thrownAt(ProposalApiController::class, $original));
	}

	public function testAndereControllerAntwortenWeiterMitJson423(): void {
		$response = $this->middleware()->afterException($this->controller(TransactionController::class), 'assign', new PeriodClosedException('festgeschrieben'));

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(423, $response->getStatus());
		$this->assertSame(['message' => 'festgeschrieben'], $response->getData());
	}

	public function testRevisorDarfKeinenVorschlagAnlegen(): void {
		$this->expectException(ForbiddenException::class);
		$this->middleware(PermissionService::ROLE_READ, 'POST')->beforeController($this->controller(ProposalApiController::class), 'create');
	}

	public function testRevisorDarfVorschlaegeLesen(): void {
		foreach (['accounts', 'costCenters', 'index'] as $method) {
			$this->middleware(PermissionService::ROLE_READ, 'GET')->beforeController($this->controller(ProposalApiController::class), $method);
		}
		$this->expectException(ForbiddenException::class);
		$this->middleware(PermissionService::ROLE_NONE, 'GET')->beforeController($this->controller(ProposalApiController::class), 'index');
	}
}
