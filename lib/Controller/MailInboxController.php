<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxException;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxService;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxSettings;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/** Rechnungseingang per E-Mail (#402): Einrichtung und Abruf von Hand, nur für Verwalter. */
class MailInboxController extends Controller {

	public function __construct(
		IRequest $request,
		private MailInboxSettings $settings,
		private MailInboxService $inbox,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function settings(): DataResponse {
		return new DataResponse($this->settings->view());
	}

	/** Begrenzt, weil jedes Speichern eine Anmeldung an einem fremden Server auslöst. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	#[UserRateLimit(limit: 20, period: 600)]
	public function save(bool $enabled = false, string $host = '', int $port = 993, string $security = 'tls', string $user = '', #[\SensitiveParameter] string $password = '', string $mailbox = 'INBOX', array $senders = []): DataResponse {
		try {
			$this->inbox->configure([
				'enabled' => $enabled,
				'host' => $host,
				'port' => $port,
				'security' => $security,
				'user' => $user,
				'mailbox' => $mailbox,
				'senders' => $senders,
			], $password);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (MailInboxException $e) {
			return $this->failed($e);
		}
		return new DataResponse($this->settings->view());
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	#[UserRateLimit(limit: 20, period: 600)]
	public function fetch(): DataResponse {
		try {
			$result = $this->inbox->fetch();
		} catch (MailInboxException $e) {
			return $this->failed($e);
		}
		return new DataResponse([
			'files' => count($result['files']),
			'problems' => count($result['unusable']) + count($result['blocked']) + $result['skipped'],
			'rejected' => $result['rejected'],
			'more' => $result['more'],
			'settings' => $this->settings->view(),
		]);
	}

	private function failed(MailInboxException $e): DataResponse {
		return new DataResponse(
			['message' => $this->settings->errorText($e->reason)],
			$e->reason === MailInboxException::BUSY ? Http::STATUS_CONFLICT : Http::STATUS_BAD_REQUEST,
		);
	}
}
