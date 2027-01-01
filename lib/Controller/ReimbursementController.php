<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\NumberRange;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Exception\ForbiddenException;
use OCA\Vereinsbuchhaltung\Http\ReceiptPreviewPolicy;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\ActorContextService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\AllocationRules;
use OCA\Vereinsbuchhaltung\Service\CostCenter\RequiredDimensionGuard;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionSettings;
use OCA\Vereinsbuchhaltung\Service\NumberRangeService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementFileService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementMatchingService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementPresenter;
use OCA\Vereinsbuchhaltung\Service\ReimbursementService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementTransferService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Auslagenerstattung aus Sicht der Verwaltung (Reiter „Buchungen → Auslagen“):
 * alle Anträge lesen (Revisor), freigeben und ablehnen (Verwalter) und die
 * Auszahlung vermerken (Buchhalter).
 *
 * Die Rechte stehen an jeder Methode. Zusätzlich prüft der
 * {@see ReimbursementService}, dass nur ein Verwalter freigibt und niemand
 * seinen eigenen Antrag - die Rolle allein reicht dafür nicht.
 */
class ReimbursementController extends Controller {
	use BookContext;

	public function __construct(
		IRequest $request,
		private ActorContextService $actor,
		private PermissionService $permissions,
		private ReimbursementService $service,
		private ReimbursementPresenter $presenter,
		private ReimbursementMapper $mapper,
		private ReimbursementFileService $fileService,
		private ReimbursementTransferService $transfer,
		private ReimbursementMatchingService $matching,
		private BankTransactionMapper $txMapper,
		private NumberRangeService $numberRanges,
		private IL10N $l10n,
		private RequiredDimensionGuard $requiredDimensions,
		private InvoiceSubmissionService $submissions,
		private InvoiceSubmissionSettings $submissionSettings,
		private AuditService $audit,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return $this->actor->actorUid() ?? '?';
	}

	/** Revisoren sehen die IBAN nur maskiert. */
	private function fullIban(): bool {
		return $this->permissions->canWrite();
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function index(): DataResponse {
		$uid = $this->uid();
		$fullIban = $this->fullIban();
		$all = $this->mapper->findAll();
		$this->presenter->preload($all);
		return new DataResponse([
			'items' => array_map(fn ($r) => $this->presenter->forStaff($r, $uid, $fullIban), $all),
		]);
	}

	/** Zahlen für die Übersichtskachel „Offene Auslagen“. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function summary(): DataResponse {
		return new DataResponse($this->service->openSummary());
	}

	/**
	 * Für „Zuzuordnen“: ob eine Auslage zu bezahlen ist (`payable`) und Zuordnungs-
	 * vorschläge für die unzugeordneten Abgänge, als Objekt Umsatz-ID => Vorschläge.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function suggestions(): DataResponse {
		$approved = $this->mapper->findApproved();
		if ($approved === []) {
			return new DataResponse(['payable' => false, 'suggestions' => new \stdClass()]);
		}
		$txs = $this->txMapper->findFiltered($this->userId(), 'unassigned', 1000, 0);
		return new DataResponse(['payable' => true, 'suggestions' => (object)$this->matching->suggestForMany($txs, $approved)]);
	}

	/** Der Nummernkreis der Auslagenanträge (Einstellungen → Auslagenerstattung). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function numberRange(): DataResponse {
		return new DataResponse($this->numberRanges->ensure(NumberRange::KIND_REIMBURSEMENT));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function updateNumberRange(string $prefixPattern, string $resetMode, ?int $nextNo = null): DataResponse {
		try {
			return new DataResponse($this->numberRanges->update(NumberRange::KIND_REIMBURSEMENT, $prefixPattern, $resetMode, $nextNo));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function show(int $id): DataResponse {
		try {
			$reimbursement = $this->service->find($id);
		} catch (DoesNotExistException) {
			return $this->notFound();
		}
		return new DataResponse($this->presenter->forStaff($reimbursement, $this->uid(), $this->fullIban(), true));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function approve(int $id, ?int $revision = null): DataResponse {
		return $this->decide(fn () => $this->service->approve($id, $this->uid(), $revision));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function reject(int $id, string $reason = ''): DataResponse {
		return $this->decide(fn () => $this->service->reject($id, $this->uid(), $reason));
	}

	/**
	 * Betrag bei der Prüfung korrigieren (#353): `amount` in Euro ("12,50"
	 * oder "12.50"), `reason` Pflicht. Wer freigeben darf, darf korrigieren.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function correct(int $id, string $amount = '', string $reason = ''): DataResponse {
		return $this->decide(function () use ($id, $amount, $reason) {
			return $this->service->correctAmount($id, $this->uid(), AmountParam::cents($amount, $this->l10n), $reason);
		});
	}

	/**
	 * Angaben einer eingereichten Rechnung aus dem Dokument ergänzen (#498).
	 * Nur übergebene Felder ändern sich; `amount` in Euro, leer = noch offen.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function updateDetails(int $id): DataResponse {
		return $this->decide(function () use ($id) {
			$params = $this->request->getParams();
			$details = array_intersect_key($params, array_flip(['project', 'purpose', 'supplier', 'invoiceNumber', 'expenseDate', 'dueDate', 'iban', 'accountHolder', 'costCenterId']));
			if (array_key_exists('amount', $params)) {
				$details['amountCents'] = in_array($params['amount'], ['', null], true) ? 0 : AmountParam::cents($params['amount'], $this->l10n);
			}
			return $this->submissions->updateDetails($id, $this->uid(), $details);
		});
	}

	/** Wer Rechnungen einreichen darf, und mit wie vielen Freigaben (#498). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function submissionSettings(): DataResponse {
		return new DataResponse($this->submissionSettings->describe());
	}

	/**
	 * Vergibt wie die Rollenvergabe Zugriff auf die App, deshalb mit
	 * Passwortbestätigung und Eintrag im Änderungsprotokoll.
	 *
	 * @param list<string> $users
	 * @param list<string> $groups
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function saveSubmissionSettings(bool $enabled, int $requiredApprovals, array $users = [], array $groups = []): DataResponse {
		$strings = static fn (array $list): array => array_values(array_filter($list, static fn ($v): bool => is_string($v) && $v !== ''));
		try {
			$this->submissionSettings->save($enabled, $requiredApprovals, $strings($users), $strings($groups));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		$saved = $this->submissionSettings->describe();
		$this->audit->log('Rechnungseinreichung eingestellt', 'permission', null, array_diff_key($saved, ['approverCount' => true]));
		return new DataResponse($saved);
	}

	/**
	 * Überweisungsdaten mit GiroCode für eine freigegebene Auslage. Nur für
	 * Buchhalter und Verwalter wie die Auszahlung selbst: die Antwort trägt die
	 * volle IBAN.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function transfer(int $id): DataResponse {
		try {
			return new DataResponse($this->transfer->prepare($id));
		} catch (DoesNotExistException) {
			return $this->notFound();
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Die Überweisung ist angewiesen; gebucht wird mit dem Kontoumsatz. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function transferred(int $id): DataResponse {
		return $this->decide(fn () => $this->service->markTransferred($id, $this->uid()));
	}

	/** Nimmt die Vormerkung „Überweisung angewiesen“ zurück. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function notTransferred(int $id): DataResponse {
		return $this->decide(fn () => $this->service->unmarkTransferred($id, $this->uid()));
	}

	/** Nimmt die Auszahlung zurück und löscht ihre Buchung. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function revertPayment(int $id): DataResponse {
		return $this->decide(fn () => $this->service->revertPayment($id));
	}

	/**
	 * Ordnet einen Kontoumsatz der Auslage zu und bucht ihn gegen das gewählte
	 * Aufwandskonto.
	 *
	 * @param array|null $allocations Verteilung auf Kostenstellen, Beträge in Euro (Issue #333)
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function assignTransaction(int $id, int $bankTxId, int $contraAccountId, ?array $allocations = null): DataResponse {
		return $this->decide(function () use ($id, $bankTxId, $contraAccountId, $allocations) {
			$tx = $this->txMapper->find($bankTxId, $this->userId());
			$parsed = AllocationRules::parseEuro(['allocations' => $allocations]);
			// Handeingabe wie das Zuordnen im Journal: mit „Pflichtangaben
			// erzwingen“ (Issue #429) braucht das Aufwandskonto seine Pflicht-Dimensionen.
			$this->requiredDimensions->assert($this->userId(), [[
				'accountId' => $contraAccountId,
				'amountCents' => abs((int)$tx->getAmountCents()),
				'allocations' => $parsed ?? [],
			]]);
			return $this->service->payFromBankTransaction($id, $tx, $contraAccountId, $this->uid(), $parsed);
		});
	}

	/**
	 * Vermerkt die Überweisung. Die Buchung hat der Buchungsdialog schon
	 * angelegt; hier kommt ihre Nummer an.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function pay(int $id, int $journalId = 0, string $paidDate = ''): DataResponse {
		return $this->decide(fn () => $this->service->markPaid($id, $journalId, $paidDate, $this->uid()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function receipt(int $id, int $fileId): DataDownloadResponse|DataResponse {
		try {
			$this->service->find($id);
			$file = $this->fileService->findActiveFor($id, $fileId);
			$content = $this->fileService->content($file);
		} catch (DoesNotExistException) {
			return $this->notFound();
		} catch (\RuntimeException) {
			return new DataResponse(['message' => $this->l10n->t('Datei nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		return ReceiptPreviewPolicy::inlineResponse($content, $file->getFileName(), $file->getMimeType());
	}

	/**
	 * @param callable():\OCA\Vereinsbuchhaltung\Db\Reimbursement $action
	 */
	private function decide(callable $action): DataResponse {
		try {
			$reimbursement = $action();
		} catch (DoesNotExistException) {
			return $this->notFound();
		} catch (ForbiddenException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse($this->presenter->forStaff($reimbursement, $this->uid(), $this->fullIban(), true));
	}

	private function notFound(): DataResponse {
		return new DataResponse(['message' => $this->l10n->t('Nicht gefunden')], Http::STATUS_NOT_FOUND);
	}
}
