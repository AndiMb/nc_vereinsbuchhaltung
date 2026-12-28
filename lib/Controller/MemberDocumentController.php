<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Http\ReceiptPreviewPolicy;
use OCA\Vereinsbuchhaltung\Http\UploadedFile;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\MemberDocumentService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Dokumente der Mitglieder (#320), siehe {@see MemberDocumentService}.
 * Durchweg ab Buchhalter, wie die Akte selbst ({@see MemberController}).
 */
class MemberDocumentController extends Controller {

	public function __construct(
		IRequest $request,
		private MemberDocumentService $service,
		private IUserSession $userSession,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(int $memberId): DataResponse {
		return new DataResponse($this->service->findByMember($memberId));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function create(int $memberId, string $title = ''): DataResponse {
		try {
			$file = UploadedFile::read($this->request->getUploadedFile('file'), $this->l10n);
			$document = $this->service->upload($memberId, $title, $file['name'], $file['content'], $this->userSession->getUser()?->getUID());
			return new DataResponse($document, Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function view(int $id): DataResponse|DataDownloadResponse {
		try {
			$file = $this->service->content($id);
		} catch (DoesNotExistException) {
			$file = null;
		}
		return $file !== null
			? ReceiptPreviewPolicy::inlineResponse($file['content'], $file['name'], $file['mimeType'])
			: $this->notFound();
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($id);
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return $this->notFound();
		}
	}

	private function notFound(): DataResponse {
		return new DataResponse(['message' => $this->l10n->t('Dokument nicht gefunden')], Http::STATUS_NOT_FOUND);
	}
}
