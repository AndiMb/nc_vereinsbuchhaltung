<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Interne Schnittstelle der Oberfläche für Buchungsvorschläge anderer Apps
 * (#321): Liste der offenen und Verwerfen. Anders als die öffentliche
 * {@see ProposalApiController} liefert sie die interne id mit; die Oberfläche
 * braucht sie zum Verwerfen und zum Markieren als gebucht.
 *
 * Jede Methode trägt ihre Rolle ausdrücklich: Lesen ab Revisor, Verwerfen ab
 * Buchhalter.
 */
class ProposalController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private ProposalService $proposals,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Die offenen Vorschläge des Buchs, höchstens 500. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function index(): DataResponse {
		return new DataResponse($this->proposals->listOpen($this->userId()));
	}

	/** Verwirft einen offenen Vorschlag; 404 bei unbekannter id, 409 wenn er nicht mehr offen ist. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function dismiss(int $id): DataResponse {
		try {
			return new DataResponse($this->proposals->dismiss($this->userId(), $id));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Vorschlag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
	}
}
