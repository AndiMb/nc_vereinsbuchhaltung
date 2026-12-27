<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\MemberPause;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\MemberPauseService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Beitragspausen (siehe {@see MemberPauseService}). Wie alles an der
 * Mitgliederakte ab `buchhalter`, auch das Lesen.
 */
class MemberPauseController extends Controller {

	public function __construct(
		IRequest $request,
		private MemberPauseService $service,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(): DataResponse {
		return new DataResponse(array_map($this->decorate(...), $this->service->findAll()));
	}

	/** @param string|null $endMonth letzter Pausenmonat (JJJJ-MM), leer = offen */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function create(int $memberId, string $startMonth, ?string $endMonth = null): DataResponse {
		return $this->guarded(fn (): array => $this->service->create($memberId, $startMonth, $endMonth !== '' ? $endMonth : null), true);
	}

	/** @param string|null $endMonth letzter Pausenmonat (JJJJ-MM), leer = offen */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function update(int $id, ?string $endMonth = null): DataResponse {
		return $this->guarded(fn (): array => $this->service->setEnd($id, $endMonth !== '' ? $endMonth : null));
	}

	/** Nimmt eine Pause zurück, die noch nicht begonnen hat. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function destroy(int $id): DataResponse {
		return $this->guarded(fn (): array => $this->service->withdraw($id));
	}

	/** @param callable(): array{pause: MemberPause, mail: string|null} $action */
	private function guarded(callable $action, bool $created = false): DataResponse {
		try {
			$result = $action();
			return new DataResponse(['pause' => $this->decorate($result['pause']), 'mail' => $result['mail']], $created ? Http::STATUS_CREATED : Http::STATUS_OK);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied oder Pause nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** @return array<string, mixed> */
	private function decorate(MemberPause $pause): array {
		return $pause->jsonSerialize() + ['keptClaims' => $this->service->keptClaims($pause)];
	}
}
