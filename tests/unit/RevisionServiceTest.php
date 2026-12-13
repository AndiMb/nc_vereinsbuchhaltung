<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\RevisionService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Ein Schreibaufruf, der nichts geändert hat, meldet es für die laufende
 * Anfrage (#321); die RevisionMiddleware erhöht den Stand dann nicht.
 */
class RevisionServiceTest extends TestCase {

	public function testUnveraendertGiltNurNachMeldung(): void {
		$service = new RevisionService($this->createMock(IAppConfig::class));
		$this->assertFalse($service->isUnchanged());
		$service->markUnchanged();
		$this->assertTrue($service->isUnchanged());
	}
}
