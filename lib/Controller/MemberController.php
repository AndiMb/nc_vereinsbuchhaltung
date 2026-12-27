<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\AccountHandoverService;
use OCA\Vereinsbuchhaltung\Service\AnonymizationCandidateService;
use OCA\Vereinsbuchhaltung\Service\MandateRequestMailService;
use OCA\Vereinsbuchhaltung\Service\MemberAnonymizationService;
use OCA\Vereinsbuchhaltung\Service\MemberLinkConfirmationService;
use OCA\Vereinsbuchhaltung\Service\MemberService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Mitglieder-Stammdaten (siehe {@see MemberService}). Anders als die
 * generische Verb-Heuristik der {@see \OCA\Vereinsbuchhaltung\Middleware\PermissionMiddleware}
 * verlangt jede Methode ausdrücklich mindestens Buchhalter – auch das Lesen:
 * die Personenakte zeigt unmaskierte Kontaktdaten, das ist laut Spec §3.9
 * *nicht* Revisoren vorbehalten (anders als der Einzug-Unterreiter).
 */
class MemberController extends Controller {

	public function __construct(
		IRequest $request,
		private MemberService $service,
		private AnonymizationCandidateService $anonymizationCandidates,
		private MemberAnonymizationService $anonymization,
		private MemberLinkConfirmationService $linkConfirmation,
		private AccountHandoverService $accountHandover,
		private MandateRequestMailService $mandateRequest,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** @param string[]|null $blockingReasons vorab berechnet (siehe index()), sonst wird einzeln nachgeschlagen */
	private function decorate(Member $member, ?array $blockingReasons = null): array {
		$data = $member->jsonSerialize();
		$data['blockingReasons'] = $blockingReasons ?? $this->service->blockingReasons((int)$member->getId());
		return $data;
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function index(): DataResponse {
		$members = $this->service->findAll();
		// Sperrgründe für alle Mitglieder auf einen Schlag statt je Zeile
		// einzeln nachzuschlagen (siehe MemberService::blockingReasonsForIds()).
		$reasons = $this->service->blockingReasonsForIds(array_map(
			static fn (Member $m): int => (int)$m->getId(),
			$members,
		));
		return new DataResponse(array_map(
			fn (Member $m): array => $this->decorate($m, $reasons[$m->getId()]),
			$members,
		));
	}

	/**
	 * Die Verknüpfungsvorschläge aller Mitglieder auf einmal, für die Spalte „Nextcloud-Konto?“
	 * der Mitgliederliste. Bewusst nicht Teil von {@see index()}: dort holen vier Ansichten die
	 * Mitglieder, und die Vorschläge kosten je Mailadresse eine Abfrage beim Benutzer-Backend.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function allLinkSuggestions(): DataResponse {
		// Als Objekt, damit „keine Vorschläge“ als {} ankommt und nicht als [].
		return new DataResponse((object)$this->service->linkSuggestionsFor($this->service->findAll()));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function show(int $id): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->find($id)));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * @param string|null $memberType person|organisation, Default person
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function create(
		?string $memberType = null,
		?string $firstName = null,
		?string $lastName = null,
		?string $organizationName = null,
		?string $email = null,
		?string $phone = null,
		?string $street = null,
		?string $postalCode = null,
		?string $city = null,
		?string $country = null,
		?string $birthDate = null,
		?string $memberNumber = null,
		?string $joinedAt = null,
		?string $internalNote = null,
		?bool $donorOnly = null,
		?array $customFields = null,
	): DataResponse {
		try {
			$member = $this->service->create(compact(
				'memberType', 'firstName', 'lastName', 'organizationName', 'email', 'phone',
				'street', 'postalCode', 'city', 'country', 'birthDate', 'memberNumber', 'joinedAt', 'internalNote', 'donorOnly',
				'customFields',
			));
			return new DataResponse($this->decorate($member), Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function update(
		int $id,
		?string $memberType = null,
		?string $firstName = null,
		?string $lastName = null,
		?string $organizationName = null,
		?string $email = null,
		?string $phone = null,
		?string $street = null,
		?string $postalCode = null,
		?string $city = null,
		?string $country = null,
		?string $birthDate = null,
		?string $memberNumber = null,
		?string $joinedAt = null,
		?string $internalNote = null,
		?bool $donorOnly = null,
		?array $customFields = null,
	): DataResponse {
		try {
			$member = $this->service->update($id, compact(
				'memberType', 'firstName', 'lastName', 'organizationName', 'email', 'phone',
				'street', 'postalCode', 'city', 'country', 'birthDate', 'memberNumber', 'joinedAt', 'internalNote', 'donorOnly',
				'customFields',
			));
			return new DataResponse($this->decorate($member));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($id);
			return new DataResponse([]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** Austritt: setzt left_at, auch auf ein Zukunftsdatum (Spec §3.1). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function leave(int $id, string $leftAt): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->leave($id, $leftAt)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** Nimmt einen erklärten Austritt zurück (left_at wird geleert). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function reactivate(int $id): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->reactivate($id)));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Vorschläge für eine NC-Kontoverknüpfung – zeigt nur, wählt nichts aus
	 * (Spec §3.1).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function linkSuggestions(int $id): DataResponse {
		try {
			return new DataResponse($this->service->findLinkSuggestions($id));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Verknüpft erst nach dieser ausdrücklichen, menschlichen Bestätigung – und
	 * auch dann nur ausstehend: der Bestätigungslink geht sofort an die
	 * Mailadresse des Mitglieds, erst seine Bestätigung macht die Verknüpfung
	 * wirksam (#295). Scheitert nur der Mailversand, bleibt die Verknüpfung
	 * ausstehend und die Antwort trägt den Grund in `linkMailError`. Ein Konto,
	 * das die Verwaltung gerade für das Mitglied angelegt hat, gilt sofort
	 * ({@see AccountHandoverService}).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function link(int $id, string $ncUserId): DataResponse {
		try {
			$member = $this->service->link($id, $ncUserId, $this->accountHandover->isFreshManagedAccount($ncUserId));
			$mailError = null;
			if (!$member->isNcLinkConfirmed()) {
				try {
					$this->linkConfirmation->send($member);
				} catch (UserFacingException|\InvalidArgumentException $e) {
					$mailError = $e->getMessage();
				}
			}
			return new DataResponse($this->decorate($this->service->find($id)) + ['linkMailError' => $mailError]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** Schickt den Bestätigungslink einer ausstehenden Verknüpfung erneut (#295); ein älterer verfällt. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function resendLinkConfirmation(int $id): DataResponse {
		try {
			$sent = $this->linkConfirmation->send($this->service->find($id));
			return new DataResponse($this->decorate($this->service->find($id)) + ['linkMailSentTo' => $sent['email']]);
		} catch (\InvalidArgumentException|UserFacingException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Bittet das Mitglied per Mail, sein Mandat in „Mein Bereich" selbst
	 * einzurichten. Passwort-Bestätigung wie in Nextclouds Benutzerverwaltung:
	 * die Mail kann den Link zum Festlegen des Passworts eines neu angelegten
	 * Kontos tragen ({@see \OCA\Vereinsbuchhaltung\Service\AccountHandoverService}).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	#[PasswordConfirmationRequired]
	public function requestMandate(int $id): DataResponse {
		try {
			$sent = $this->mandateRequest->send($id);
			return new DataResponse($this->decorate($this->service->find($id)) + ['mandateRequestSentTo' => $sent['email'], 'notice' => $sent['notice']]);
		} catch (\InvalidArgumentException|UserFacingException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function unlink(int $id): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->unlink($id)));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Anonymisierungsreife eines Mitglieds (Spec §3.8, Issue #78) – Grundlage
	 * für den „Jetzt anonymisieren"-Knopf der Personenakte: die 10-Jahres-Frist
	 * seit der letzten zugehörigen Buchung, unabhängig von der SEPA-14-Monats-
	 * Untergrenze (siehe {@see AnonymizationEligibilityCalculator}-Klassendoc).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function anonymizationStatus(int $id): DataResponse {
		try {
			return new DataResponse($this->anonymizationCandidates->statusFor($id));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Führt die DSGVO-Anonymisierung aus (Spec §3.8, Issue #78) – manuelle
	 * Einzelbestätigung durch `buchhalter`, kein Vollautomatismus. Irreversibel:
	 * {@see MemberAnonymizationService::anonymize()} prüft Reife und
	 * „noch nicht anonymisiert" selbst noch einmal nach.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function anonymize(int $id): DataResponse {
		try {
			return new DataResponse($this->decorate($this->anonymization->anonymize($id)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Mitglied nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
