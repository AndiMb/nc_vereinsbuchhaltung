<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Exception\ForbiddenException;
use OCA\Vereinsbuchhaltung\Http\ReceiptPreviewPolicy;
use OCA\Vereinsbuchhaltung\Service\ActorContextService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionAccess;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementPresenter;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * „Rechnungen einreichen“ aus Sicht der Einreichenden (#498).
 *
 * Keine vbh-Rolle und keine Kontoverknüpfung: Zugang haben die vom Verwalter
 * freigeschalteten Nextcloud-Konten, geprüft zentral in
 * PermissionMiddleware::authorizeInvoiceSubmission(). Jede Methode mit einer ID
 * geht über {@see ReimbursementService::findInvoiceForSubmitter()}: eine fremde
 * Einreichung ist von einer nicht vorhandenen nicht zu unterscheiden.
 *
 * Wem die Berechtigung entzogen wurde, der sieht die eigenen Einreichungen
 * weiter, kann aber nichts Neues hochladen ({@see requireSubmit()}).
 */
class InvoiceSubmissionController extends Controller {

	use InternalErrorResponder;
	use UploadedReceipts;

	public function __construct(
		IRequest $request,
		private ActorContextService $actor,
		private InvoiceSubmissionAccess $access,
		private InvoiceSubmissionService $submissions,
		private ReimbursementService $service,
		private ReimbursementPresenter $presenter,
		private ReimbursementMapper $mapper,
		private ReimbursementFileService $fileService,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return $this->actor->actorUid() ?? throw new \LogicException('InvoiceSubmissionController ohne angemeldetes Konto');
	}

	/** @throws ForbiddenException wenn das Konto nur noch lesen darf */
	private function requireSubmit(): void {
		if (!$this->access->canSubmit()) {
			throw new ForbiddenException($this->l10n->t('Das Einreichen von Rechnungen ist für dieses Konto nicht freigeschaltet.'));
		}
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		$own = $this->mapper->findInvoicesBySubmitter($this->uid());
		$this->presenter->preload($own);
		$canSubmit = $this->access->canSubmit();
		return new DataResponse([
			'canSubmit' => $canSubmit,
			'costCenters' => $canSubmit ? $this->submissions->costCenterOptions() : [],
			'items' => array_map(fn (Reimbursement $r): array => $this->presenter->forSubmitter($r), $own),
		]);
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		return $this->handle(fn (): DataResponse => new DataResponse(
			$this->presenter->forSubmitter($this->service->findInvoiceForSubmitter($id, $this->uid()), true),
		));
	}

	/** Einreichen (multipart): `project` und mindestens eine Datei in `files[]`, alles andere freiwillig. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 3600)]
	public function create(): DataResponse {
		$this->requireSubmit();
		return $this->handle(function (): DataResponse {
			$details = ['project' => $this->request->getParam('project', '')];
			foreach (['purpose', 'supplier', 'invoiceNumber', 'expenseDate', 'dueDate', 'iban', 'accountHolder', 'costCenterId'] as $field) {
				$value = $this->request->getParam($field);
				if ($value !== null && $value !== '') {
					$details[$field] = $value;
				}
			}
			$amount = $this->request->getParam('amount', '');
			if ($amount !== '' && $amount !== null) {
				$details['amountCents'] = AmountParam::cents($amount, $this->l10n);
			}
			$invoice = $this->submissions->submit($this->uid(), $details, $this->readUploads('files'));
			return new DataResponse($this->presenter->forSubmitter($invoice, true), Http::STATUS_CREATED);
		});
	}

	#[NoAdminRequired]
	public function withdraw(int $id): DataResponse {
		return $this->handle(fn (): DataResponse => new DataResponse(
			$this->presenter->forSubmitter($this->service->withdrawInvoice($id, $this->uid()), true),
		));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 3600)]
	public function addReceipt(int $id): DataResponse {
		$this->requireSubmit();
		return $this->handle(function () use ($id): DataResponse {
			$uploads = $this->readUploads('file');
			if (count($uploads) !== 1) {
				throw new \InvalidArgumentException($this->l10n->t('Keine Datei empfangen'));
			}
			$file = $this->service->addInvoiceReceipt($id, $this->uid(), $uploads[0]['name'], $uploads[0]['content']);
			return new DataResponse($file, Http::STATUS_CREATED);
		});
	}

	/** Dokument einer eigenen Einreichung inline ausliefern (Vorschau). */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function receipt(int $id, int $fileId): DataDownloadResponse|DataResponse {
		try {
			$this->service->findInvoiceForSubmitter($id, $this->uid());
			$file = $this->fileService->findActiveFor($id, $fileId);
			$content = $this->fileService->content($file);
		} catch (DoesNotExistException) {
			return $this->notFound();
		} catch (\RuntimeException) {
			return new DataResponse(['message' => $this->l10n->t('Datei nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		return ReceiptPreviewPolicy::inlineResponse($content, $file->getFileName(), $file->getMimeType());
	}

	/** @param callable(): DataResponse $action */
	private function handle(callable $action): DataResponse {
		try {
			return $action();
		} catch (DoesNotExistException) {
			return $this->notFound();
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\RuntimeException $e) {
			return $this->internalError($e, Http::STATUS_INTERNAL_SERVER_ERROR, $this->l10n->t('Die Aktion ist fehlgeschlagen.'));
		}
	}

	private function notFound(): DataResponse {
		return new DataResponse(['message' => $this->l10n->t('Nicht gefunden')], Http::STATUS_NOT_FOUND);
	}
}
