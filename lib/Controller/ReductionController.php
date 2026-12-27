<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Http\ReceiptPreviewPolicy;
use OCA\Vereinsbuchhaltung\Http\UploadedFile;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ReductionService;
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
 * Nachweise ermäßigter Beiträge aus Sicht des Vereins (siehe
 * {@see ReductionService}): ansehen, für ein Mitglied hochladen, anerkennen,
 * ablehnen. Durchweg ab `buchhalter`, die Dokumente sind Personendaten. Das
 * Mitglied lädt über den {@see SelfController} hoch.
 */
class ReductionController extends Controller {

	public function __construct(
		IRequest $request,
		private ReductionService $service,
		private IUserSession $userSession,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Stand aller ermäßigten Beiträge. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(): DataResponse {
		return new DataResponse($this->service->findAll());
	}

	/** Für Mitglieder, die den Nachweis per Mail oder auf Papier abgeben. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function upload(int $assignmentId): DataResponse {
		return $this->guarded(function () use ($assignmentId): array {
			$file = UploadedFile::read($this->request->getUploadedFile('file'), ReductionService::MAX_SIZE, $this->l10n);
			$this->service->upload($assignmentId, $file['name'], $file['content'], (string)$this->actorUid());
			return [];
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function document(int $id): DataResponse|DataDownloadResponse {
		try {
			$document = $this->service->document($id);
		} catch (DoesNotExistException) {
			$document = null;
		}
		return $document !== null
			? ReceiptPreviewPolicy::inlineResponse($document['content'], $document['name'], $document['mimeType'])
			: new DataResponse(['message' => $this->l10n->t('Nachweis nicht gefunden')], Http::STATUS_NOT_FOUND);
	}

	/**
	 * @param string|null $validUntil letzter Tag der Ermäßigung (JJJJ-MM-TT)
	 * @param bool $unlimited ohne Ablauf; ausdrücklich, damit ein vergessenes Datum keine Ermäßigung für immer ergibt
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function approve(int $id, ?string $validUntil = null, bool $unlimited = false): DataResponse {
		return $this->guarded(function () use ($id, $validUntil, $unlimited): array {
			if (!$unlimited && ($validUntil === null || $validUntil === '')) {
				throw new \InvalidArgumentException($this->l10n->t('Bitte angeben, bis wann die Ermäßigung gilt.'));
			}
			return ['mail' => $this->service->approve($id, $unlimited ? null : $validUntil, $this->actorUid())];
		});
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function reject(int $id, string $reason = ''): DataResponse {
		return $this->guarded(fn (): array => ['mail' => $this->service->reject($id, $reason, $this->actorUid())]);
	}

	private function actorUid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}

	/** @param callable(): array<string, mixed> $action */
	private function guarded(callable $action): DataResponse {
		try {
			return new DataResponse($action());
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Nachweis nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
