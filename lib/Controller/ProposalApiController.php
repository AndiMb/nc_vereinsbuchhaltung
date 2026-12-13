<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Proposal;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Exception\ProposalLimitException;
use OCA\Vereinsbuchhaltung\Exception\ProposalValidationException;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ProposalService;
use OCA\Vereinsbuchhaltung\Service\RevisionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Öffentliche Schnittstelle für Buchungsvorschläge anderer Apps (#321, Spec §5)
 * unter `/ocs/v2.php/apps/vereinsbuchhaltung/api/v1`.
 *
 * Antworten und Fehler kommen im OCS-Umschlag. Fehler werden als OCS-Ausnahmen
 * geworfen; Nextclouds OCSMiddleware setzt daraus den HTTP-Status. Was die
 * Buchhaltung selbst wirft (fehlende Rolle, festgeschriebenes Jahr), wandelt die
 * {@see \OCA\Vereinsbuchhaltung\Middleware\PermissionMiddleware} für diesen
 * Controller ebenso um.
 *
 * Jede Methode trägt ihre Rolle ausdrücklich: Lesen ab Revisor, Schreiben ab
 * Buchhalter.
 */
class ProposalApiController extends OCSController {

	use BookContext;

	public function __construct(
		IRequest $request,
		private ProposalService $proposals,
		private IUserSession $userSession,
		private IL10N $l10n,
		private RevisionService $revision,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Aktive Ertrags- und Aufwandskonten: id, number, name, type. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function accounts(): DataResponse {
		return new DataResponse($this->proposals->accounts($this->userId()));
	}

	/** Aktive Buchungs-Kostenstellen: id, code, name; leer, wenn die Funktion aus ist. */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function costCenters(): DataResponse {
		return new DataResponse($this->proposals->costCenters($this->userId()));
	}

	/**
	 * Legt einen Vorschlag an (201) oder ersetzt den offenen mit derselben
	 * Referenz (200). Gebuchte und verworfene bleiben unverändert (200), ebenso
	 * ein offener, der genau so schon vorliegt; dann steigt auch der
	 * Änderungsstand der App nicht ({@see RevisionService::markUnchanged()}).
	 *
	 * Die Parameter sind absichtlich ungetypt: Nextcloud castet getypte
	 * Parameter still (aus 1240.5 würde 1240, aus true eine 1). So sieht die
	 * Prüfung im Dienst den Rohwert und lehnt ihn mit Feldnamen ab.
	 *
	 * @throws OCSBadRequestException bei einem ungültigen Feld
	 * @throws OCSException 429 bei zu vielen offenen Vorschlägen, 409 bei einem gleichzeitig geänderten Vorschlag
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function create(
		mixed $externalRef = null,
		mixed $date = null,
		mixed $amountCents = null,
		mixed $description = null,
		mixed $accountId = null,
		mixed $costCenterId = null,
		mixed $group = null,
		mixed $source = null,
		mixed $fileId = null,
	): DataResponse {
		$input = [
			'externalRef' => $externalRef,
			'date' => $date,
			'amountCents' => $amountCents,
			'description' => $description,
			'accountId' => $accountId,
			'costCenterId' => $costCenterId,
			'group' => $group,
			'source' => $source,
			'fileId' => $fileId,
		];
		try {
			$result = $this->proposals->upsert($this->userId(), $input, $this->actor());
		} catch (ProposalValidationException $e) {
			throw new OCSBadRequestException($e->field . ': ' . $e->getMessage(), $e);
		} catch (ProposalLimitException $e) {
			throw new OCSException($e->getMessage(), Http::STATUS_TOO_MANY_REQUESTS, $e);
		} catch (ConflictException $e) {
			throw new OCSException($e->getMessage(), Http::STATUS_CONFLICT, $e);
		}
		// PeriodClosedException bleibt unbehandelt: die PermissionMiddleware macht daraus 423.

		if (!$result['changed']) {
			$this->revision->markUnchanged();
		}
		return new DataResponse(
			self::publicForm($result['proposal']) + ['created' => $result['created']],
			$result['created'] ? Http::STATUS_CREATED : Http::STATUS_OK,
		);
	}

	/**
	 * Vorschläge mit Status, höchstens 500.
	 *
	 * Ungetypt wie bei {@see create()}: der Dispatcher castet nicht zu string,
	 * `?externalRef[]=a` endete sonst als TypeError ohne OCS-Umschlag.
	 *
	 * @throws OCSBadRequestException bei einem unbekannten Status oder einem Wert, der keine Zeichenkette ist
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function index(mixed $externalRef = null, mixed $status = null): DataResponse {
		$externalRef = $this->optionalString($externalRef, 'externalRef');
		$status = $this->optionalString($status, 'status');
		try {
			$list = $this->proposals->list($this->userId(), $externalRef, $status);
		} catch (ProposalValidationException $e) {
			throw new OCSBadRequestException($e->field . ': ' . $e->getMessage(), $e);
		}
		return new DataResponse(array_map(static fn (Proposal $proposal): array => self::publicForm($proposal), $list));
	}

	/**
	 * Zieht einen offenen Vorschlag zurück.
	 *
	 * @throws OCSBadRequestException ohne Referenz oder wenn sie keine Zeichenkette ist
	 * @throws OCSNotFoundException bei unbekannter Referenz
	 * @throws OCSException 409, wenn der Vorschlag gebucht oder verworfen ist
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function withdraw(mixed $externalRef = null): DataResponse {
		$externalRef = $this->optionalString($externalRef, 'externalRef');
		if ($externalRef === null || $externalRef === '') {
			throw new OCSBadRequestException('externalRef: ' . $this->l10n->t('Pflichtfeld, 1 bis 190 Zeichen.'));
		}
		try {
			$this->proposals->withdraw($this->userId(), $externalRef);
		} catch (DoesNotExistException $e) {
			throw new OCSNotFoundException($this->l10n->t('Vorschlag nicht gefunden'), $e);
		} catch (ConflictException $e) {
			throw new OCSException($e->getMessage(), Http::STATUS_CONFLICT, $e);
		}
		return new DataResponse(['externalRef' => $externalRef, 'withdrawn' => true]);
	}

	/**
	 * @throws OCSBadRequestException wenn der Wert weder fehlt noch eine Zeichenkette ist
	 */
	private function optionalString(mixed $value, string $field): ?string {
		if ($value === null || is_string($value)) {
			return $value;
		}
		throw new OCSBadRequestException($field . ': ' . $this->l10n->t('Erwartet wird eine Zeichenkette.'));
	}

	/**
	 * Die Form eines Vorschlags nach außen: ohne die interne id. Fremde Apps
	 * arbeiten mit externalRef; die id hängt am Primärschlüssel der Tabelle und
	 * bleibt bei einer Rücksicherung nicht erhalten. Die Oberfläche der App
	 * braucht sie, deshalb bleibt sie in {@see Proposal::jsonSerialize()}.
	 *
	 * @return array<string, mixed>
	 */
	private static function publicForm(Proposal $proposal): array {
		$data = $proposal->jsonSerialize();
		unset($data['id']);
		return $data;
	}

	/** Wer geliefert hat: das angemeldete Konto (App-Passwort der liefernden App). */
	private function actor(): string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}
}
