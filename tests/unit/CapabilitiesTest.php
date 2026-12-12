<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Capabilities;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Capabilities\ICapability;
use OCP\Capabilities\IPublicCapability;
use PHPUnit\Framework\TestCase;

/**
 * #321: über die Capability erkennt eine fremde App, ob und unter welcher
 * Adresse die Vorschlags-Schnittstelle bereitsteht (Spec §5). Sie verrät keine
 * Buchdaten und ist nur für angemeldete Benutzer sichtbar.
 */
class CapabilitiesTest extends TestCase {

	public function testInhaltWieInDerSpezifikation(): void {
		$this->assertSame(
			['vereinsbuchhaltung' => ['proposals' => ['apiVersion' => 1, 'endpoint' => '/ocs/v2.php/apps/vereinsbuchhaltung/api/v1']]],
			(new Capabilities())->getCapabilities(),
		);
	}

	public function testNurFuerAngemeldeteBenutzer(): void {
		$this->assertInstanceOf(ICapability::class, new Capabilities());
		$this->assertNotInstanceOf(IPublicCapability::class, new Capabilities());
	}

	public function testRegistriert(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerCapability')->with(Capabilities::class);

		// Ohne Konstruktor: der von App braucht einen laufenden Nextcloud-Server.
		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->register($context);
	}

	public function testEndpunktPasstZuDenRouten(): void {
		$config = require dirname(__DIR__, 2) . '/appinfo/routes.php';
		$this->assertNotEmpty($config['ocs'] ?? [], 'appinfo/routes.php hat keine OCS-Routen');
		foreach ($config['ocs'] as $route) {
			$this->assertStringStartsWith('/api/v1', $route['url'], $route['name']);
		}
		$this->assertStringEndsWith('/apps/vereinsbuchhaltung/api/v1', Capabilities::ENDPOINT);
		$this->assertStringStartsWith('/ocs/v2.php/apps/' . Application::APP_ID . '/', Capabilities::ENDPOINT);
		$this->assertSame(1, Capabilities::API_VERSION);
	}
}
