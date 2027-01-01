<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEvent;
use OCA\Vereinsbuchhaltung\Service\EpcQrCodeGenerator;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementTransferService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Überweisungsdaten und GiroCode einer freigegebenen Auslage
 * (docs/specs/reimbursement-design.md §7).
 */
class ReimbursementTransferServiceTest extends TestCase {
	/** Vereinswährung des Dienstes (#202). */
	private string $currencyCode = 'EUR';

	private ReimbursementService&MockObject $service;
	private MemberMapper&MockObject $members;
	private EpcQrCodeGenerator&MockObject $qr;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->service = $this->createMock(ReimbursementService::class);
		$this->members = $this->createMock(MemberMapper::class);
		$this->qr = $this->createMock(EpcQrCodeGenerator::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function transfer(): ReimbursementTransferService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return new ReimbursementTransferService($this->service, $this->members, $this->qr, $this->logger, $l10n, ClubCurrencyStub::of($this, $this->currencyCode));
	}

	private function reimbursement(string $status = Reimbursement::STATUS_APPROVED, string $holder = 'Erika Muster', string $iban = 'DE02120300000000202051'): Reimbursement {
		$r = new Reimbursement();
		$r->setId(12);
		$r->setNumber('AUSL-2026-0012');
		$r->setMemberId(3);
		$r->setAmountCents(4599);
		$r->setPurpose('Material Sommerfest');
		$r->setStatus($status);
		$r->setIban($iban);
		$r->setAccountHolder($holder);
		return $r;
	}

	public function testVerwendungszweckHatNummerUndZweck(): void {
		$this->assertSame('AUSL-2026-0012 - Material Sommerfest', ReimbursementTransferService::remittance(12, 'AUSL-2026-0012', 'Material Sommerfest'));
	}

	public function testVerwendungszweckOhneZweckHatNurDieNummer(): void {
		$this->assertSame('AUSL-2026-0007', ReimbursementTransferService::remittance(7, 'AUSL-2026-0007', "  \n "));
	}

	public function testZeilenumbruecheImZweckWerdenZuLeerzeichen(): void {
		$this->assertSame('AUSL-2026-0001 - Zeile eins Zeile zwei', ReimbursementTransferService::remittance(1, 'AUSL-2026-0001', "Zeile eins\r\n\n  Zeile zwei"));
	}

	public function testLangerZweckWirdAuf140ZeichenGekuerzt(): void {
		$text = ReimbursementTransferService::remittance(12, 'AUSL-2026-0012', str_repeat('ä', 300));
		$this->assertSame(140, mb_strlen($text));
		$this->assertStringStartsWith('AUSL-2026-0012 - ää', $text);
	}

	public function testOhneNummerFaelltDerVerwendungszweckAufDieAntragsnummerZurueck(): void {
		$this->assertSame('Auslage Nr. 12 - Material', ReimbursementTransferService::remittance(12, null, 'Material'));
	}

	public function testPrepareLiefertDatenUndGiroCode(): void {
		$this->service->method('find')->with(12)->willReturn($this->reimbursement());
		$this->qr->expects($this->once())->method('generatePng')
			->with('Erika Muster', 'DE02120300000000202051', null, 4599, 'AUSL-2026-0012 - Material Sommerfest')
			->willReturn('PNGDATA');

		$data = $this->transfer()->prepare(12);

		$this->assertSame('Erika Muster', $data['recipient']);
		$this->assertSame('DE02120300000000202051', $data['iban']);
		$this->assertSame(4599, $data['amountCents']);
		$this->assertSame('AUSL-2026-0012 - Material Sommerfest', $data['remittance']);
		$this->assertSame(base64_encode('PNGDATA'), $data['qrPng']);
	}

	public function testOhneKontoinhaberDientDerMitgliedsnameAlsEmpfaenger(): void {
		$this->service->method('find')->willReturn($this->reimbursement(holder: ''));
		$member = $this->createMock(Member::class);
		$member->method('displayName')->willReturn('Max Mitglied');
		$this->members->method('find')->with(3)->willReturn($member);
		$this->qr->method('generatePng')->willReturn('x');

		$this->assertSame('Max Mitglied', $this->transfer()->prepare(12)['recipient']);
	}

	public function testFehlerBeimGiroCodeLassenDieFelderTrotzdemDurch(): void {
		$this->service->method('find')->willReturn($this->reimbursement());
		$this->qr->method('generatePng')->willThrowException(new \RuntimeException('gd fehlt'));
		$this->logger->expects($this->once())->method('warning');

		$data = $this->transfer()->prepare(12);

		$this->assertNull($data['qrPng']);
		$this->assertSame('DE02120300000000202051', $data['iban']);
	}

	#[DataProvider('nichtFreigegeben')]
	public function testNurFreigegebeneAuslagenLassenSichUeberweisen(string $status): void {
		$this->service->method('find')->willReturn($this->reimbursement($status));
		$this->expectException(\InvalidArgumentException::class);
		$this->transfer()->prepare(12);
	}

	/** @return array<string, array{string}> */
	public static function nichtFreigegeben(): array {
		return [
			'eingereicht' => [Reimbursement::STATUS_SUBMITTED],
			'teilweise' => [Reimbursement::STATUS_PARTIALLY_APPROVED],
			'bezahlt' => [Reimbursement::STATUS_PAID],
			'abgelehnt' => [Reimbursement::STATUS_REJECTED],
			'zurückgezogen' => [Reimbursement::STATUS_WITHDRAWN],
		];
	}

	public function testAnonymisierteAuslageOhneIbanWirft(): void {
		$this->service->method('find')->willReturn($this->reimbursement(iban: ''));
		$this->expectException(\InvalidArgumentException::class);
		$this->transfer()->prepare(12);
	}

	public function testUnbekannterAntragWirftDoesNotExist(): void {
		$this->service->method('find')->willThrowException(new DoesNotExistException(''));
		$this->expectException(DoesNotExistException::class);
		$this->transfer()->prepare(99);
	}

	/** Vereinswährung (#202): ohne Euro kein GiroCode, die Felder zum Abtippen bleiben. */
	public function testOhneEuroKeinGiroCode(): void {
		$this->currencyCode = 'CHF';
		$this->service->method('find')->with(12)->willReturn($this->reimbursement());
		$this->qr->expects($this->never())->method('generatePng');
		$this->logger->expects($this->never())->method('warning');

		$data = $this->transfer()->prepare(12);

		$this->assertNull($data['qrPng']);
		$this->assertSame('DE02120300000000202051', $data['iban']);
	}

	// --- Rechnungen (#498) -----------------------------------------------------

	private function invoice(?string $invoiceNumber = 'RE 4711', string $iban = 'DE02120300000000202051'): Reimbursement {
		$r = $this->reimbursement(iban: $iban);
		$r->setKind(Reimbursement::KIND_INVOICE);
		$r->setMemberId(Reimbursement::NO_MEMBER);
		$r->setAccountHolder(null);
		$r->setSupplier('Stadthalle GmbH');
		$r->setProject('Internes Projekt');
		$r->setExpenseDate('2026-10-20');
		$r->setInvoiceNumber($invoiceNumber);
		return $r;
	}

	private function event(string $action, array $data = []): ReimbursementEvent {
		$event = new ReimbursementEvent();
		$event->setAction($action);
		$event->setActorUid('bert');
		$event->setCreatedAt('2026-11-02 10:00:00');
		$event->setData(json_encode($data));
		return $event;
	}

	public function testRechnungGehtAnDenRechnungsstellerMitBeidenNummern(): void {
		$this->service->method('find')->willReturn($this->invoice());
		$this->service->method('history')->willReturn([$this->event(ReimbursementEvent::ACTION_APPROVED)]);

		$data = $this->transfer()->prepare(12);

		$this->assertSame('Stadthalle GmbH', $data['recipient']);
		$this->assertSame('Rechnung RE 4711 - AUSL-2026-0012', $data['remittance']);
		$this->assertStringNotContainsString('Internes Projekt', $data['remittance']);
		$this->assertNull($data['bankDetailsChanged']);
	}

	public function testVerwendungszweckBehaeltUnsereNummerAuchBeiLangerRechnungsnummer(): void {
		$this->assertSame('Rechnung vom 20.10.2026 - AUSL-2026-0012', ReimbursementTransferService::invoiceRemittance($this->invoice(null)));

		$long = $this->invoice(str_repeat('9', 100));
		$long->setNumber(str_repeat('A', 60));
		$text = ReimbursementTransferService::invoiceRemittance($long);
		$this->assertSame(140, mb_strlen($text));
		$this->assertStringEndsWith(' - ' . str_repeat('A', 60), $text);
	}

	public function testRechnungOhneIbanLaesstSichNichtUeberweisen(): void {
		$this->service->method('find')->willReturn($this->invoice(iban: ''));
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('IBAN des Rechnungsstellers fehlt');
		$this->transfer()->prepare(12);
	}

	public function testNachDerFreigabeGeaenderteIbanWirdGemeldet(): void {
		$this->service->method('find')->willReturn($this->invoice());
		$this->service->method('history')->willReturn([
			$this->event(ReimbursementEvent::ACTION_APPROVED),
			$this->event(ReimbursementEvent::ACTION_DETAILS_CHANGED, ['changes' => ['iban' => ['from' => null, 'to' => 'DE02…2051']]]),
		]);

		$this->assertSame(['name' => 'bert', 'at' => '2026-11-02 10:00:00'], $this->transfer()->prepare(12)['bankDetailsChanged']);
	}
}
