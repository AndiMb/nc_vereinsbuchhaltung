<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Middleware\NoRevisionBump;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\DonationPlanService;
use OCA\Vereinsbuchhaltung\Service\MonthlyAmount;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/** Regelmäßige Spenden (#406), siehe {@see DonationPlanService}. */
class DonationPlanController extends Controller {

	public function __construct(
		IRequest $request,
		private DonationPlanService $service,
		private IUserSession $userSession,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(): DataResponse {
		return new DataResponse($this->service->list());
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function create(
		int $memberId,
		float $amount,
		int $intervalMonths,
		string $validFrom,
		?string $validTo = null,
		string $paymentMethod = Assignment::PAYMENT_METHOD_DIRECT_DEBIT,
		?int $groupId = null,
	): DataResponse {
		return $this->respond(
			fn (): array => $this->service->create($memberId, MonthlyAmount::centsFromEuro($amount), $intervalMonths, $paymentMethod, $validFrom, $validTo ?: null, $groupId, $this->actor())->jsonSerialize(),
			$this->l10n->t('Spender nicht gefunden'),
			Http::STATUS_CREATED,
		);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	#[NoRevisionBump]
	public function preview(float $amount, int $intervalMonths, string $validFrom, string $paymentMethod = Assignment::PAYMENT_METHOD_DIRECT_DEBIT): DataResponse {
		return $this->respond(
			fn (): array => $this->service->preview(MonthlyAmount::centsFromEuro($amount), $intervalMonths, $paymentMethod, $validFrom),
			$this->l10n->t('Regelmäßige Spende nicht gefunden'),
		);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function update(int $id, float $amount, int $intervalMonths, string $paymentMethod, ?int $groupId = null): DataResponse {
		return $this->respond(
			fn (): array => $this->service->update($id, MonthlyAmount::centsFromEuro($amount), $intervalMonths, $paymentMethod, $groupId, $this->actor())->jsonSerialize(),
			$this->l10n->t('Regelmäßige Spende nicht gefunden'),
		);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function end(int $id, string $validTo): DataResponse {
		return $this->respond(
			fn (): array => $this->service->end($id, $validTo, $this->actor())->jsonSerialize(),
			$this->l10n->t('Regelmäßige Spende nicht gefunden'),
		);
	}

	/**
	 * @param \Closure(): array<string, mixed> $action
	 * @param Http::STATUS_OK|Http::STATUS_CREATED $status
	 */
	private function respond(\Closure $action, string $notFound, int $status = Http::STATUS_OK): DataResponse {
		try {
			return new DataResponse($action(), $status);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $notFound], Http::STATUS_NOT_FOUND);
		}
	}

	private function actor(): ?string {
		return $this->userSession->getUser()?->getUID();
	}
}
