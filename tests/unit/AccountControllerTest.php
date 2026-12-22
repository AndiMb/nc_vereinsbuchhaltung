<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Controller\AccountController;
use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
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
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []) => vsprintf($text, (array)$params));
		return new AccountController(
			$this->createMock(IRequest::class),
			$this->service,
			$this->createMock(OpeningBalanceService::class),
			$this->createMock(AuditService::class),
			$l10n,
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

	/**
	 * „2026/02/15" speichert die Datenbank als 15.02.2026, die Sperre abgeschlossener
	 * Geschäftsjahre vergleicht aber Zeichen: nur JJJJ-MM-TT darf durch.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unzulaessigeDaten(): array {
		return [
			'Schrägstriche' => ['2026/02/15'],
			'ohne Trenner' => ['20260215'],
			'Zeilenumbruch am Ende' => ["2026-12-31\n"],
			'mit Uhrzeit' => ['2026-02-15 10:00:00'],
			'gibt es nicht' => ['2026-02-30'],
			'außerhalb' => ['1025-02-15'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('unzulaessigeDaten')]
	public function testEroeffnungssaldoLehntAndereDatumsformenAb(string $date): void {
		$controller = $this->controller();
		$this->service->expects($this->never())->method('setOpeningFields');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->setOpening(7, 10, $date)->getStatus());
	}

	public function testEroeffnungssaldoMitGueltigemOderOhneDatum(): void {
		$controller = $this->controller();
		$seen = [];
		$this->service->method('setOpeningFields')->willReturnCallback(static function (int $id, string $userId, int $cents, ?string $date) use (&$seen): Account {
			$seen[] = $date;
			return new Account();
		});

		foreach (['2026-02-15', null, ''] as $date) {
			$this->assertSame(Http::STATUS_OK, $controller->setOpening(7, 10, $date)->getStatus());
		}
		$this->assertSame(['2026-02-15', null, ''], $seen);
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

	/** Kontenrahmen-Vorlagen (#4): ohne Angabe der Standardrahmen, wie bisher. */
	public function testSeedOhneVorlageLegtDenStandardAn(): void {
		$controller = $this->controller();
		$this->service->expects($this->exactly(2))->method('seedDefaults')
			->with(Application::BOOK, 'standard')
			->willReturn([]);

		$this->assertSame(Http::STATUS_OK, $controller->seedDefaults()->getStatus());
		$this->assertSame(Http::STATUS_OK, $controller->seedDefaults('')->getStatus());
	}

	public function testSeedReichtDieVorlageWeiter(): void {
		$controller = $this->controller();
		$account = new Account();
		$this->service->expects($this->once())->method('seedDefaults')
			->with(Application::BOOK, 'sports')
			->willReturn([$account]);

		$response = $controller->seedDefaults('sports');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([$account], $response->getData());
	}

	public function testUnbekannteVorlageIst400(): void {
		$controller = $this->controller();
		$this->service->method('seedDefaults')->willThrowException(new \InvalidArgumentException('Unbekannte Kontenrahmen-Vorlage: verein'));

		$response = $controller->seedDefaults('verein');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Unbekannte Kontenrahmen-Vorlage: verein'], $response->getData());
	}

	/** @return array<string, array{mixed}> */
	public static function keineZeichenkette(): array {
		return ['Liste' => [['sports']], 'Zahl' => [4], 'Wahrheitswert' => [true], 'Objekt' => [['key' => 'sports']]];
	}

	/**
	 * Aus dem JSON-Body kann jeder Typ kommen; eine Vorlage ist nur eine
	 * Zeichenkette. Alles andere ist 400 statt eines TypeError (500).
	 *
	 * @dataProvider keineZeichenkette
	 */
	public function testVorlageOhneZeichenketteIst400(mixed $template): void {
		$controller = $this->controller();
		$this->service->expects($this->never())->method('seedDefaults');

		$response = $controller->seedDefaults($template);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Ungültige Kontenrahmen-Vorlage.'], $response->getData());
	}

	public function testVorlagenlisteKommtVomDienst(): void {
		$controller = $this->controller();
		$list = [['key' => 'standard', 'label' => 'Allgemein (schlank)', 'description' => '…', 'accounts' => []]];
		$this->service->expects($this->once())->method('chartTemplates')->willReturn($list);

		$response = $controller->chartTemplates();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($list, $response->getData());
	}

	/**
	 * AccountController gehört zum Kern und bleibt bei der Verb-Heuristik der
	 * PermissionMiddleware (siehe ControllerRoleDeclarationTest): die Liste ist
	 * ein GET (lesen, Revisor+), das Anlegen ein POST (schreiben, Buchhalter+) –
	 * dieselbe Rolle wie bisher. Die Liste liegt bewusst nicht unter
	 * /api/accounts/…, wo GET /api/accounts/{id} sie verschlucken würde.
	 */
	public function testRoutenDerVorlagen(): void {
		$config = require dirname(__DIR__, 2) . '/appinfo/routes.php';
		$byName = [];
		foreach ($config['routes'] as $route) {
			$byName[$route['name']] = $route;
		}

		$this->assertSame('POST', $byName['account#seedDefaults']['verb']);
		$this->assertSame('/api/accounts/seed', $byName['account#seedDefaults']['url']);
		$this->assertSame('GET', $byName['account#chartTemplates']['verb']);
		$this->assertSame('/api/chart-templates', $byName['account#chartTemplates']['url']);
		foreach (['seedDefaults', 'chartTemplates'] as $method) {
			$this->assertSame([], (new \ReflectionMethod(AccountController::class, $method))->getAttributes(RequiresRole::class), $method);
		}
	}
}
