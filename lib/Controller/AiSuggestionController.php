<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Middleware\NoRevisionBump;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiSuggestionService;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiUnavailableException;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\TaskProcessing\Exception\Exception as TaskException;
use Psr\Log\LoggerInterface;

/** KI-Kontovorschläge für offene Bankumsätze (Issue #5). Bucht nie, schlägt nur vor. */
class AiSuggestionController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private AiSuggestionService $service,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Vorschläge und Stand der eigenen Anfragen. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(): DataResponse {
		try {
			$overview = $this->service->overview($this->userId(), $this->uid());
		} catch (TaskException|\JsonException $e) {
			return $this->failed($e);
		}
		// Leer wäre in JSON ein Array statt eines Objekts.
		return new DataResponse(['suggestions' => (object)$overview['suggestions']] + $overview);
	}

	/** Schickt Umsätze an die KI; die Antwort kommt später über index(). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	#[NoRevisionBump]
	#[UserRateLimit(limit: 30, period: 600)]
	public function create(array $transactionIds = []): DataResponse {
		$ids = array_values(array_filter($transactionIds, static fn ($id): bool => is_int($id) && $id > 0));
		if ($ids === []) {
			return new DataResponse(['message' => $this->l10n->t('Keine Umsätze ausgewählt.')], Http::STATUS_BAD_REQUEST);
		}
		try {
			return new DataResponse(['requested' => $this->service->request($this->userId(), $this->uid(), $ids)]);
		} catch (AiUnavailableException) {
			return new DataResponse(['message' => $this->l10n->t('KI-Vorschläge sind ausgeschaltet, oder in Nextcloud ist kein KI-Anbieter eingerichtet.')], Http::STATUS_CONFLICT);
		} catch (TaskException|\JsonException $e) {
			return $this->failed($e);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function settings(): DataResponse {
		return new DataResponse($this->service->settingsView());
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function saveSettings(bool $enabled = false, bool $confirmed = false): DataResponse {
		if ($enabled && !$confirmed) {
			return new DataResponse(['message' => $this->l10n->t('Bitte bestätigen Sie zuerst den Datenschutzhinweis.')], Http::STATUS_BAD_REQUEST);
		}
		try {
			if ($enabled) {
				$this->service->enable($this->uid());
			} else {
				$this->service->disable();
			}
		} catch (TaskException|\JsonException $e) {
			return $this->failed($e);
		}
		return new DataResponse($this->service->settingsView());
	}

	private function uid(): string {
		return $this->userSession->getUser()?->getUID() ?? throw new \LogicException('Kein angemeldeter Nutzer.');
	}

	private function failed(\Throwable $e): DataResponse {
		$this->logger->error('KI-Kontovorschläge: Nextclouds Aufgabenverarbeitung meldet einen Fehler', ['app' => Application::APP_ID, 'exception' => $e]);
		return new DataResponse(['message' => $this->l10n->t('Die KI-Schnittstelle von Nextcloud meldet einen Fehler. Näheres steht im Nextcloud-Protokoll.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}
