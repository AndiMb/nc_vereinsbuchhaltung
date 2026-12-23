<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\PreNotificationTemplate;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Vorlage der Vorabinfo (#405). Lesen darf sie, wer Beitragsgruppen pflegt
 * (dort lässt sie sich abweichend festlegen), ändern nur der Verwalter.
 */
class PreNotificationController extends Controller {

	public function __construct(
		IRequest $request,
		private PreNotificationTemplate $template,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function settings(): DataResponse {
		return new DataResponse($this->template->settings());
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function save(string $address = '', string $subject = '', string $body = '', bool $bundle = false, int $changeDays = PreNotificationTemplate::DEFAULT_CHANGE_DAYS): DataResponse {
		try {
			$this->template->save($address, $subject, $body, $bundle, $changeDays);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse($this->template->settings());
	}
}
