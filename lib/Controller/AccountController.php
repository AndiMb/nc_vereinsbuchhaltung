<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCA\Vereinsbuchhaltung\Service\AccountService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BookingDate;
use OCA\Vereinsbuchhaltung\Service\ChartTemplates;
use OCA\Vereinsbuchhaltung\Service\OpeningBalanceService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

class AccountController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private AccountService $service,
		private OpeningBalanceService $openingService,
		private AuditService $audit,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->service->findAll($this->userId()));
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		try {
			return new DataResponse($this->service->find($id, $this->userId()));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function create(string $number, string $name, string $type, ?string $category = null, bool $isBank = false, ?int $parentId = null, ?string $sphere = null, ?string $reserveKind = null, ?string $iban = null, ?int $costCenterId = null, bool $countInTotal = true, ?string $shortName = null, ?string $description = null, bool $costCenterRequired = false, ?string $paypalEmail = null, ?array $requiredDimensionIds = null): DataResponse {
		try {
			$account = $this->service->create($this->userId(), $number, $name, $type, $category, $isBank, $parentId, $sphere, $reserveKind, $iban, $costCenterId, $countInTotal, shortName: $shortName, description: $description, costCenterRequired: $costCenterRequired, paypalEmail: $paypalEmail, requiredDimensionIds: $requiredDimensionIds);
			return new DataResponse($account, Http::STATUS_CREATED);
		} catch (\InvalidArgumentException|UserFacingException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * @param int $parentId 0 = kein Überkonto (Wurzel); >0 = ID des Überkontos.
	 *                      Die Account-Bearbeitung sendet das Feld immer mit.
	 * @param string|null $sphere '' = nicht zugeordnet (löscht eine ggf. gesetzte Sphäre).
	 * @param string|null $reserveKind '' = keine Rücklage (löscht eine ggf. gesetzte Rücklagen-Art).
	 * @param string|null $iban '' = keine IBAN (löscht eine ggf. gesetzte).
	 * @param string|null $paypalEmail '' = keine PayPal-Adresse (löscht eine ggf. gesetzte).
	 * @param int|null $costCenterId 0 = keine Kostenstelle (löst eine ggf.
	 *                               bestehende Zuordnung); nicht mitgesendet = unverändert. Anders als
	 *                               parentId hat dieses Feld keinen „immer mitsenden"-Zwang, damit
	 *                               Teil-Updates aus anderen Masken (z.B. Sphären-Zuordnung) eine
	 *                               Kostenstelle nicht stillschweigend entfernen.
	 * @param bool|null $countInTotal Geldkonto zählt in den Geldbestand der Kopfzeile;
	 *                                nicht mitgesendet = unverändert.
	 */
	#[NoAdminRequired]
	public function update(int $id, ?string $number = null, ?string $name = null, ?string $type = null, ?string $category = null, ?bool $isBank = null, ?bool $active = null, int $parentId = 0, ?string $sphere = null, ?string $reserveKind = null, ?string $iban = null, ?int $costCenterId = null, ?bool $countInTotal = null, ?string $shortName = null, ?string $description = null, ?bool $costCenterRequired = null, ?string $paypalEmail = null, ?array $requiredDimensionIds = null): DataResponse {
		$data = array_filter([
			'number' => $number,
			'name' => $name,
			// Leerstring löscht Kurzname/Beschreibung, null = nicht mitgesendet
			'shortName' => $shortName,
			'description' => $description,
			'type' => $type,
			'category' => $category,
			'isBank' => $isBank,
			'countInTotal' => $countInTotal,
			'costCenterRequired' => $costCenterRequired,
			'active' => $active,
			'sphere' => $sphere,
			'reserveKind' => $reserveKind,
			'iban' => $iban,
			'paypalEmail' => $paypalEmail,
			'costCenterId' => $costCenterId,
		], static fn ($v) => $v !== null);
		// „Nicht mitgesendet“ (null) lässt die Pflicht je Dimension unverändert; eine
		// leere Liste hebt sie auf (#354).
		if ($requiredDimensionIds !== null) {
			$data['requiredDimensionIds'] = $requiredDimensionIds;
		}
		// parentId immer übernehmen (0 = Wurzel), damit Umhängen/Lösen möglich ist.
		$data['parentId'] = $parentId;
		try {
			return new DataResponse($this->service->update($id, $this->userId(), $data));
		} catch (\InvalidArgumentException|UserFacingException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Mehrere Konten auf einmal einer Sphäre zuordnen (Bulk-Zuordnung, siehe
	 * SettingsSpheres.vue) – erspart bei Bestandsvereinen das Konto-für-Konto-Bearbeiten.
	 *
	 * @param int[] $accountIds
	 */
	#[NoAdminRequired]
	public function bulkSphere(array $accountIds, string $sphere): DataResponse {
		try {
			$count = $this->service->bulkSetSphere($this->userId(), $accountIds, $sphere);
			$this->audit->log('Sphären zugeordnet', 'account', null, ['anzahl' => $count, 'sphere' => $sphere]);
			return new DataResponse(['updated' => $count]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($id, $this->userId());
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			// Konto noch in Verwendung (Buchungen/Unterkonten) – siehe AccountService::delete().
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
	}

	/**
	 * Kontenrahmen anlegen, solange der Verein noch keine Konten hat.
	 *
	 * @param mixed $template Kontenrahmen-Vorlage (Issue #4, siehe
	 *                        ChartTemplates::KEYS); nicht mitgesendet oder leer = Standard.
	 *                        Bewusst ohne Typ: aus dem JSON-Body kann auch eine Liste
	 *                        oder Zahl kommen – das soll 400 sein, kein TypeError (500).
	 */
	#[NoAdminRequired]
	public function seedDefaults(mixed $template = null): DataResponse {
		if ($template !== null && !is_string($template)) {
			return new DataResponse(['message' => $this->l10n->t('Ungültige Kontenrahmen-Vorlage.')], Http::STATUS_BAD_REQUEST);
		}
		try {
			return new DataResponse($this->service->seedDefaults(
				$this->userId(),
				$template !== null && $template !== '' ? $template : ChartTemplates::STANDARD,
			));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Die Kontenrahmen-Vorlagen für die Auswahl im Start-Assistenten (Issue #4). */
	#[NoAdminRequired]
	public function chartTemplates(): DataResponse {
		return new DataResponse($this->service->chartTemplates());
	}

	/**
	 * Eröffnungssaldo setzen (Betrag in Euro) und Eröffnungsbuchung erzeugen.
	 */
	#[NoAdminRequired]
	public function setOpening(int $id, float $amount = 0, ?string $date = null): DataResponse {
		// Vor dem Speichern: an der Schreibweise hängt die Sperre abgeschlossener Geschäftsjahre.
		$dateError = $date !== null && $date !== '' ? BookingDate::error($date, $this->l10n) : null;
		if ($dateError !== null) {
			return new DataResponse(['message' => $dateError], Http::STATUS_BAD_REQUEST);
		}
		try {
			$cents = (int)round($amount * 100);
			$account = $this->service->setOpeningFields($id, $this->userId(), $cents, $date);
			$this->openingService->sync($account);
			$this->audit->log('Eröffnungssaldo gesetzt', 'account', $id, [
				'konto' => $account->getNumber() . ' ' . $account->getName(),
				'amount' => $cents / 100,
				'date' => $account->getOpeningDate(),
			]);
			return new DataResponse($account);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Konto nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
