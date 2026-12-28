<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\MemberFieldService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Zusatzfelder der Mitglieder festlegen (#320), siehe {@see MemberFieldService}.
 * Festgelegt werden sie in den Einstellungen, also nur vom Verwalter; lesen
 * darf sie, wer Mitglieder bearbeitet ({@see MemberController}): ab Buchhalter.
 */
class MemberFieldController extends Controller {

	public function __construct(
		IRequest $request,
		private MemberFieldService $service,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** @param bool $usage mit der Zahl der Mitglieder, bei denen das Feld ausgefüllt ist bzw. fehlt (liest alle Mitglieder) */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(bool $usage = false): DataResponse {
		return new DataResponse($usage ? $this->service->listWithUsage() : $this->service->findAll());
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function create(string $name = '', string $type = '', array $options = [], bool $showInList = false, string $section = '', bool $mandatory = false, bool $showInStats = false): DataResponse {
		try {
			return new DataResponse($this->service->create($name, $type, $options, $showInList, $section, $mandatory, $showInStats), Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function update(int $id, string $name = '', string $type = '', array $options = [], bool $showInList = false, string $section = '', bool $mandatory = false, bool $showInStats = false): DataResponse {
		try {
			return new DataResponse($this->service->update($id, $name, $type, $options, $showInList, $section, $mandatory, $showInStats));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Zusatzfeld nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** @param array<int> $ids alle Feld-IDs in der gewünschten Reihenfolge */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function reorder(array $ids = []): DataResponse {
		$this->service->reorder($ids);
		return new DataResponse([]);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($id);
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Zusatzfeld nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
