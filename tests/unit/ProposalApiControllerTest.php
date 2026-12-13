<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\ProposalApiController;
use OCA\Vereinsbuchhaltung\Db\Proposal;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Exception\ProposalLimitException;
use OCA\Vereinsbuchhaltung\Exception\ProposalValidationException;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCA\Vereinsbuchhaltung\Service\RevisionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #321: die öffentliche OCS-Schnittstelle für Buchungsvorschläge anderer Apps.
 * Status und Feldnamen sind ein Vertrag mit fremden Apps (Spec §5).
 */
class ProposalApiControllerTest extends TestCase {

	private ProposalService&MockObject $service;
	private RevisionService&MockObject $revision;

	protected function setUp(): void {
		$this->service = $this->createMock(ProposalService::class);
		$this->revision = $this->createMock(RevisionService::class);
	}

	private function controller(): ProposalApiController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('kassierer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return new ProposalApiController($this->createMock(IRequest::class), $this->service, $session, $l10n, $this->revision);
	}

	private function proposal(string $status = Proposal::STATUS_OPEN): Proposal {
		$proposal = new Proposal();
		$proposal->setId(4);
		$proposal->setExternalRef('vv:beitrag:2027-erw');
		$proposal->setProposalDate('2027-01-15');
		$proposal->setAmountCents(124000);
		$proposal->setDescription('Beiträge Erwachsene');
		$proposal->setStatus($status);
		$proposal->setCreatedAt(new \DateTime('2026-12-12 10:00:00'));
		$proposal->setUpdatedAt(new \DateTime('2026-12-12 10:00:00'));
		return $proposal;
	}

	private function createRequest(): \OCP\AppFramework\Http\DataResponse {
		return $this->controller()->create('vv:beitrag:2027-erw', '2027-01-15', 124000, 'Beiträge Erwachsene');
	}

	public function testRollenJeMethode(): void {
		$expected = [
			'accounts' => PermissionService::ROLE_READ,
			'costCenters' => PermissionService::ROLE_READ,
			'index' => PermissionService::ROLE_READ,
			'create' => PermissionService::ROLE_WRITE,
			'withdraw' => PermissionService::ROLE_WRITE,
		];
		foreach ($expected as $method => $role) {
			$attributes = (new \ReflectionMethod(ProposalApiController::class, $method))->getAttributes(RequiresRole::class);
			$this->assertCount(1, $attributes, $method . ' trägt kein #[RequiresRole]');
			$this->assertSame($role, $attributes[0]->newInstance()->role, $method);
		}
	}

	public function testKontenUndKostenstellen(): void {
		$this->service->method('accounts')->with('__verein__')->willReturn([['id' => 2, 'number' => '4000', 'name' => 'Beiträge', 'type' => 'income']]);
		$this->service->method('costCenters')->with('__verein__')->willReturn([]);

		$this->assertSame([['id' => 2, 'number' => '4000', 'name' => 'Beiträge', 'type' => 'income']], $this->controller()->accounts()->getData());
		$this->assertSame([], $this->controller()->costCenters()->getData());
	}

	public function testAnlegenNeu201(): void {
		$this->service->expects($this->once())->method('upsert')
			->with('__verein__', [
				'externalRef' => 'vv:beitrag:2027-erw',
				'date' => '2027-01-15',
				'amountCents' => 124000,
				'description' => 'Beiträge Erwachsene',
				'accountId' => null,
				'costCenterId' => null,
				'group' => null,
				'source' => null,
				'fileId' => null,
			], 'kassierer')
			->willReturn(['proposal' => $this->proposal(), 'created' => true, 'changed' => true]);

		$response = $this->createRequest();

		$this->assertSame(201, $response->getStatus());
		$data = $response->getData();
		$this->assertTrue($data['created']);
		$this->assertSame('vv:beitrag:2027-erw', $data['externalRef']);
		$this->assertSame(124000, $data['amountCents']);
		$this->assertSame('open', $data['status']);
	}

	public function testUngetypteFelderWerdenUnveraendertDurchgereicht(): void {
		// Nextcloud soll nichts still casten (Review Focus 3): die Prüfung im Dienst sieht den Rohwert.
		$this->service->expects($this->once())->method('upsert')
			->with('__verein__', $this->callback(static fn (array $in): bool => $in['amountCents'] === 1240.5 && $in['accountId'] === '2' && $in['fileId'] === true), 'kassierer')
			->willReturn(['proposal' => $this->proposal(), 'created' => true, 'changed' => true]);

		$this->controller()->create('r', '2027-01-15', 1240.5, 'x', '2', null, null, null, true);
	}

	public function testErsetzen200(): void {
		$this->service->method('upsert')->willReturn(['proposal' => $this->proposal(), 'created' => false, 'changed' => true]);
		// Ersetzt: andere Browser sollen es mitbekommen.
		$this->revision->expects($this->never())->method('markUnchanged');

		$response = $this->createRequest();

		$this->assertSame(200, $response->getStatus());
		$this->assertFalse($response->getData()['created']);
	}

	/** Unverändert geliefert: gleiche Antwort, aber ohne neuen Änderungsstand der App. */
	public function testUnveraendert200OhneNeuenStand(): void {
		$this->service->method('upsert')->willReturn(['proposal' => $this->proposal(), 'created' => false, 'changed' => false]);
		$this->revision->expects($this->once())->method('markUnchanged');

		$response = $this->createRequest();

		$this->assertSame(200, $response->getStatus());
		$this->assertFalse($response->getData()['created']);
	}

	public function testAngelegtMitNeuemStand(): void {
		$this->service->method('upsert')->willReturn(['proposal' => $this->proposal(), 'created' => true, 'changed' => true]);
		$this->revision->expects($this->never())->method('markUnchanged');
		$this->assertSame(201, $this->createRequest()->getStatus());
	}

	public function testGebuchterBleibt200MitBestehendemStand(): void {
		$booked = $this->proposal(Proposal::STATUS_BOOKED);
		$booked->setJournalId(77);
		$this->service->method('upsert')->willReturn(['proposal' => $booked, 'created' => false, 'changed' => false]);
		$this->revision->expects($this->once())->method('markUnchanged');

		$response = $this->createRequest();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('booked', $response->getData()['status']);
		$this->assertSame(77, $response->getData()['journalId']);
	}

	public function testValidierungsfehler400MitFeldname(): void {
		$this->service->method('upsert')->willThrowException(new ProposalValidationException('amountCents', 'Erwartet wird eine ganze Zahl.'));

		try {
			$this->createRequest();
			$this->fail('OCSBadRequestException erwartet');
		} catch (OCSBadRequestException $e) {
			$this->assertStringStartsWith('amountCents: ', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}

	public function testObergrenze429(): void {
		$this->service->method('upsert')->willThrowException(new ProposalLimitException('Es sind bereits 500 offene Vorschläge vorhanden.'));

		try {
			$this->createRequest();
			$this->fail('OCSException erwartet');
		} catch (OCSException $e) {
			$this->assertSame(429, $e->getCode());
			$this->assertSame('Es sind bereits 500 offene Vorschläge vorhanden.', $e->getMessage());
		}
	}

	public function testKonfliktBeimErsetzen409(): void {
		$this->service->method('upsert')->willThrowException(new ConflictException('Der Vorschlag wurde inzwischen geändert.'));

		try {
			$this->createRequest();
			$this->fail('OCSException erwartet');
		} catch (OCSException $e) {
			$this->assertSame(409, $e->getCode());
		}
	}

	public function testZurueckziehen200(): void {
		$this->service->expects($this->once())->method('withdraw')->with('__verein__', 'vv:beitrag:2027-erw');

		$response = $this->controller()->withdraw('vv:beitrag:2027-erw');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['externalRef' => 'vv:beitrag:2027-erw', 'withdrawn' => true], $response->getData());
	}

	public function testZurueckziehenUnbekannt404(): void {
		$this->service->method('withdraw')->willThrowException(new DoesNotExistException('Vorschlag nicht gefunden'));

		$this->expectException(OCSNotFoundException::class);
		$this->controller()->withdraw('vv:unbekannt');
	}

	public function testZurueckziehenGebucht409(): void {
		$this->service->method('withdraw')->willThrowException(new ConflictException('Nur offene Vorschläge können zurückgezogen werden.'));

		try {
			$this->controller()->withdraw('vv:beitrag:2027-erw');
			$this->fail('OCSException erwartet');
		} catch (OCSException $e) {
			$this->assertSame(409, $e->getCode());
			$this->assertSame('Nur offene Vorschläge können zurückgezogen werden.', $e->getMessage());
		}
	}

	public function testZurueckziehenOhneReferenz400(): void {
		$this->service->expects($this->never())->method('withdraw');

		try {
			$this->controller()->withdraw('');
			$this->fail('OCSBadRequestException erwartet');
		} catch (OCSBadRequestException $e) {
			$this->assertStringStartsWith('externalRef: ', $e->getMessage());
		}
	}

	public function testListeReichtFilterDurch(): void {
		$this->service->expects($this->once())->method('list')
			->with('__verein__', 'vv:beitrag:2027-erw', 'open')
			->willReturn([$this->proposal()]);

		$response = $this->controller()->index('vv:beitrag:2027-erw', 'open');

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertCount(1, $data);
		$this->assertSame('vv:beitrag:2027-erw', $data[0]['externalRef']);
		$this->assertArrayNotHasKey('created', $data[0]);
	}

	public function testAntwortenEnthaltenKeineInterneId(): void {
		// Fremde Apps arbeiten mit externalRef; die id hängt am Primärschlüssel und überlebt keine Rücksicherung.
		$this->service->method('upsert')->willReturn(['proposal' => $this->proposal(), 'created' => true, 'changed' => true]);
		$this->service->method('list')->willReturn([$this->proposal()]);

		$this->assertArrayNotHasKey('id', $this->createRequest()->getData());
		$this->assertArrayNotHasKey('id', $this->controller()->index()->getData()[0]);
	}

	/** @return array<string, array{string, string, mixed}> */
	public static function falscheTypen(): array {
		return [
			'Liste: Liste als Referenz' => ['index', 'externalRef', ['a']],
			'Liste: Zahl als Referenz' => ['index', 'externalRef', 123],
			'Liste: Liste als Status' => ['index', 'status', ['open']],
			'Liste: Zahl als Status' => ['index', 'status', 1],
			'Zurückziehen: Liste' => ['withdraw', 'externalRef', ['a']],
			'Zurückziehen: Zahl' => ['withdraw', 'externalRef', 123],
		];
	}

	/**
	 * Der Dispatcher castet nicht zu string: ohne eigene Prüfung käme
	 * `?externalRef[]=a` als TypeError ohne OCS-Umschlag an.
	 */
	#[DataProvider('falscheTypen')]
	public function testFalscherTypGibt400MitFeldname(string $method, string $field, mixed $value): void {
		$this->service->expects($this->never())->method('list');
		$this->service->expects($this->never())->method('withdraw');

		try {
			$this->controller()->$method(...[$field => $value]);
			$this->fail('OCSBadRequestException erwartet');
		} catch (OCSBadRequestException $e) {
			$this->assertStringStartsWith($field . ': ', $e->getMessage());
		}
	}

	public function testListeMitUngueltigemStatus400(): void {
		$this->service->method('list')->willThrowException(new ProposalValidationException('status', 'Erlaubt sind open, booked und dismissed.'));

		try {
			$this->controller()->index(null, 'offen');
			$this->fail('OCSBadRequestException erwartet');
		} catch (OCSBadRequestException $e) {
			$this->assertSame('status: Erlaubt sind open, booked und dismissed.', $e->getMessage());
		}
	}
}
