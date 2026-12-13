<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Controller\DebitBatchController;
use OCA\Vereinsbuchhaltung\Db\DebitBatch;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleSettings;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleTaskService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchXmlStorageService;
use OCA\Vereinsbuchhaltung\Service\DebitTimelineService;
use OCA\Vereinsbuchhaltung\Service\FolderPathValidator;
use OCA\Vereinsbuchhaltung\Service\ForeignHomeGuard;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Die Lauf-Antwort des Controllers (Issue #103): `xmlStoragePath` sagt dem
 * Buchhalter, in welchem Nextcloud-Ordner die optionale XML-Kopie liegt. Die
 * Einstellung selbst ist `verwalter`-only, die Oberfläche der Freigabe braucht
 * den Ordnernamen aber ab `buchhalter`.
 */
class DebitBatchControllerDecorateTest extends TestCase {

	private DebitBatchService&MockObject $service;
	private DebitBatchXmlStorageService&MockObject $xmlStorage;

	protected function setUp(): void {
		$this->service = $this->createMock(DebitBatchService::class);
		$this->service->method('itemTotals')->willReturn([7 => ['count' => 2, 'sumCents' => 1750]]);
		$this->service->method('driftWarning')->willReturn(null);
		$this->xmlStorage = $this->createMock(DebitBatchXmlStorageService::class);
	}

	private function controller(): DebitBatchController {
		$config = $this->createMock(IAppConfig::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []) => vsprintf($text, $params));

		return new DebitBatchController(
			$this->createMock(IRequest::class),
			$this->service,
			$this->xmlStorage,
			new ContributionCycleSettings($config),
			new FolderPathValidator($l10n),
			$l10n,
			$this->createMock(DebitTimelineService::class),
			$this->createMock(ContributionCycleTaskService::class),
			$this->createMock(MemberMapper::class),
			$this->createMock(IUserManager::class),
			$this->createMock(ForeignHomeGuard::class),
			new \OCA\Vereinsbuchhaltung\Db\ReadCache(),
		);
	}

	private function batch(): DebitBatch {
		$batch = new DebitBatch();
		$batch->setId(7);
		$batch->setDueDate('2026-11-01');
		$batch->setStatus(DebitBatch::STATUS_RELEASED);
		return $batch;
	}

	public function testFreigabeNenntDenAblageordnerBeiEingeschalteterAblage(): void {
		$this->xmlStorage->method('isEnabled')->willReturn(true);
		$this->xmlStorage->method('folderPath')->willReturn('SEPA-Einreichungen');
		$this->service->method('release')->with('2026-11-01')->willReturn($this->batch());

		$response = $this->controller()->release('2026-11-01');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('SEPA-Einreichungen', $data['xmlStoragePath']);
		$this->assertSame(2, $data['itemCount']);
		$this->assertSame(1750, $data['sumCents']);
	}

	public function testOhneAblageKeinOrdner(): void {
		$this->xmlStorage->method('isEnabled')->willReturn(false);
		$this->xmlStorage->expects($this->never())->method('folderPath');
		$this->service->method('release')->willReturn($this->batch());

		$this->assertNull($this->controller()->release('2026-11-01')->getData()['xmlStoragePath']);
	}

	public function testDieTerminverschiebungTraegtDenOrdnerEbenfalls(): void {
		// Auch die Verschiebung legt eine neue Kopie ab (DebitBatchService::rescheduleDueDate()).
		$this->xmlStorage->method('isEnabled')->willReturn(true);
		$this->xmlStorage->method('folderPath')->willReturn('Einreichungen/SEPA');
		$this->service->method('rescheduleDueDate')->with(7, '2026-11-15')->willReturn($this->batch());

		$this->assertSame('Einreichungen/SEPA', $this->controller()->reschedule(7, '2026-11-15')->getData()['xmlStoragePath']);
	}

	/** Issue #407: ein freigegebener Lauf nennt Posten außerhalb des EWR ohne BIC oder Anschrift. */
	public function testFreigegebenerLaufNenntStoerfaelleDerZahler(): void {
		$issue = ['severity' => 'handlungsbedarf', 'message' => 'Heidi Muster: …', 'objectType' => 'mandate', 'objectId' => 3];
		$this->service->method('debtorIssues')->with(7)->willReturn([$issue]);
		$this->service->method('release')->willReturn($this->batch());

		$this->assertSame([$issue], $this->controller()->release('2026-11-01')->getData()['debtorIssues']);
	}

	/** Ein eingereichter Lauf liegt schon bei der Bank: dort hilft der Störfall nicht mehr. */
	public function testEingereichterLaufOhneStoerfaelleDerZahler(): void {
		$this->service->expects($this->never())->method('debtorIssues');
		$batch = $this->batch();
		$batch->setStatus(DebitBatch::STATUS_SUBMITTED);
		$this->service->method('submit')->willReturn($batch);

		$this->assertSame([], $this->controller()->submit(7)->getData()['debtorIssues']);
	}
}
