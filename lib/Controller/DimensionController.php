<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Pflege der Buchungsdimensionen (#354), siehe {@see DimensionService}.
 *
 * Rechte wie bei {@see BookingCostCenterController}: lesen ab Revisor,
 * schreiben ab Buchhalter – die Verb-Regel der PermissionMiddleware, deshalb
 * ohne eigene Rollenangabe.
 */
class DimensionController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private DimensionService $service,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->service->listWithCounts($this->userId()));
	}

	#[NoAdminRequired]
	public function create(string $name = '', string $singular = ''): DataResponse {
		try {
			return new DataResponse($this->service->create($this->userId(), $name, $singular), Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function update(int $id, ?string $name = null, ?string $singular = null, bool $active = true, ?int $sortOrder = null): DataResponse {
		try {
			return new DataResponse($this->service->update($id, $this->userId(), $name, $singular, $active, $sortOrder));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Dimension nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($id, $this->userId());
			return new DataResponse([]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Dimension nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
