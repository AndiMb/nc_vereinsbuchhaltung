<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\DebitBatch;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\ReadCache;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleSettings;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleTaskService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchXmlStorageService;
use OCA\Vereinsbuchhaltung\Service\DebitTimelineService;
use OCA\Vereinsbuchhaltung\Service\FolderPathValidator;
use OCA\Vereinsbuchhaltung\Service\ForeignHomeGuard;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;

/**
 * Freigabe & Einreichung des Einzugszyklus (Spec §2.2/§3.5, Issue #71) – siehe
 * {@see DebitBatchService}. Rollen laut Spec §3.9: Lauf-Freigabe/Einreichung/
 * Terminverschiebung nur `buchhalter`; „Einzug-Unterreiter lesend (Läufe,
 * Forderungen, …), IBAN maskiert" ab `revisor` – die Maskierung besorgt
 * bereits {@see \OCA\Vereinsbuchhaltung\Db\DebitItem::jsonSerialize()} selbst,
 * unabhängig von der tatsächlichen Rolle (anders als beim Mitglieder-
 * Unterreiter, siehe {@see MandateController::decorate()}). Der XML-Download
 * enthält dagegen die volle IBAN und bleibt deshalb `buchhalter`.
 *
 * Modul-Konvention (Spec §3.9): „jede neue Controller-Methode trägt explizit
 * #[RequiresRole] – die Fail-open-Verb-Heuristik des Gefäßes wird im Modul
 * nicht genutzt."
 */
class DebitBatchController extends Controller {

	public function __construct(
		IRequest $request,
		private DebitBatchService $service,
		private DebitBatchXmlStorageService $xmlStorage,
		private ContributionCycleSettings $settings,
		private FolderPathValidator $folderPaths,
		private IL10N $l10n,
		private DebitTimelineService $timeline,
		private ContributionCycleTaskService $cycleTasks,
		private MemberMapper $members,
		private IUserManager $userManager,
		private ForeignHomeGuard $foreignHomeGuard,
		private ReadCache $readCache,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param array<int, array{count:int, sumCents:int}>|null $totals Zahlen aller gezeigten Läufe aus EINER Abfrage, sonst nur für diesen Lauf geholt
	 * @return array<string,mixed>
	 */
	private function decorate(DebitBatch $batch, ?array $totals = null): array {
		$batchId = (int)$batch->getId();
		// Anzahl und Summe als Aggregat: die Liste lädt nicht jeden Posten jedes Laufs der Vereinsgeschichte.
		$totals ??= $this->service->itemTotals([$batchId]);
		$data = $batch->jsonSerialize();
		$data['itemCount'] = $totals[$batchId]['count'] ?? 0;
		$data['sumCents'] = $totals[$batchId]['sumCents'] ?? 0;
		// Abweichungspruefung nur fuer das Freigabe->Einreichung-Fenster
		// sinnvoll (Spec §3.5) - ein eingereichter/verworfener Lauf ist bereits
		// abgeschlossen, eine "Abweichung" waere folgenlose Nacharbeit.
		$data['driftWarning'] = $batch->getStatus() === DebitBatch::STATUS_RELEASED
			? $this->service->driftWarning((int)$batch->getId())
			: null;
		// Posten ohne einzugsfähiges Mandat (#302): die Einreichung verlangt dann eine Bestätigung.
		$data['nonCollectibleCount'] = $batch->getStatus() === DebitBatch::STATUS_RELEASED
			? $this->service->nonCollectibleCount((int)$batch->getId())
			: 0;
		// Konten außerhalb des EWR ohne BIC oder Anschrift (#407): Störfälle mit
		// Handlungsbedarf, solange sich die Datei noch neu erzeugen lässt.
		$data['debtorIssues'] = $batch->getStatus() === DebitBatch::STATUS_RELEASED
			? $this->service->debtorIssues((int)$batch->getId())
			: [];
		// Anzeigenamen statt Konten-IDs für „wer/wann" im Einzug-Unterreiter
		// (Issue #102) - die uid bleibt daneben unverändert erhalten.
		$data['releasedByName'] = $this->displayNameOf($batch->getReleasedBy());
		$data['submittedByName'] = $this->displayNameOf($batch->getSubmittedBy());
		$data['discardedByName'] = $this->displayNameOf($batch->getDiscardedBy());
		// Ablageordner der optionalen XML-Kopie (Issue #103): die Einstellung
		// selbst ist `verwalter`-only (settings()), der Buchhalter, der die Datei
		// freigibt, soll aber wissen, wo die Kopie liegt. Nur der Ordnername, kein
		// Nutzer-Home - und null, solange die Ablage aus ist (Default).
		$data['xmlStoragePath'] = $this->xmlStorage->isEnabled() ? $this->xmlStorage->folderPath() : null;
		return $data;
	}

	/** Anzeigename eines Nextcloud-Kontos, ersatzweise die uid selbst (z. B. nach dem Löschen des Kontos). */
	private function displayNameOf(?string $uid): ?string {
		if ($uid === null || $uid === '') {
			return null;
		}
		return $this->userManager->getDisplayName($uid) ?? $uid;
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function index(): DataResponse {
		// Im Lese-Puffer: die Prüfungen eines freigegebenen Laufs fragen Mandate sonst je Posten einzeln ab.
		return new DataResponse($this->readCache->during(function (): array {
			$totals = $this->service->itemTotals();
			return array_map(fn (DebitBatch $batch): array => $this->decorate($batch, $totals), $this->service->findAll());
		}));
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function show(int $id): DataResponse {
		try {
			$batch = $this->service->find($id);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Lauf nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		return new DataResponse($this->readCache->during(function () use ($batch, $id): array {
			$data = $this->decorate($batch);
			$data['items'] = $this->service->findItems($id);
			return $data;
		}));
	}

	/**
	 * Vorschau auf einen möglichen Lauf zu `dueDate` – reine Abfrage, kein
	 * Lauf-Datensatz (Spec §3.5 „vor der Freigabe existiert kein
	 * Lauf-Datensatz").
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function preview(string $dueDate): DataResponse {
		$claims = $this->service->preview($dueDate);
		return new DataResponse([
			'dueDate' => $dueDate,
			'claims' => array_map(fn (OpenItem $c): array => $c->jsonSerialize() + [
				'memberDisplayName' => $c->getMemberId() !== null
					? $this->members->displayNameOr($c->getMemberId(), $this->l10n->t('(unbekanntes Mitglied)'))
					: null,
			], $claims),
			'summary' => $this->service->summary($dueDate),
			// Störfälle zu diesem Termin in zwei Schweregraden (Spec §3.5/§7),
			// die Datenquelle der Geisterkarte im Einzug-Unterreiter (Issue #102).
			'issues' => $this->cycleTasks->findRunIssues($dueDate, claims: $claims),
		]);
	}

	/**
	 * Zeitstrahl eines Beitragsjahres für den Einzug-Unterreiter (Issue #102,
	 * Spec §6 Variante A): Einzugstermine mit Meilensteinen, Vorschau-
	 * Zusammenfassung und vorhandenen Läufen, dazu der nächste noch
	 * freizugebende Termin. Reine Abfrage ab `revisor` – siehe
	 * {@see DebitTimelineService}. Muss in routes.php vor `{id}` stehen.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function timeline(?int $year = null): DataResponse {
		try {
			// Im Lese-Puffer: die Einzugsfähigkeit je Forderung kommt aus einmal geladenen Zuweisungen und Mandaten.
			return new DataResponse($this->readCache->during(fn (): array => $this->timeline->build($year)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Schritt 1 „Freigeben & Datei erzeugen" (Spec §3.5). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function release(string $dueDate): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->release($dueDate)), Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Schritt 2 „Datei ist bei der Bank eingereicht" (Spec §3.5). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function submit(int $id, bool $acknowledgeNonCollectible = false): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->submit($id, $acknowledgeNonCollectible)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Lauf nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function discard(int $id, string $reason): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->discard($id, $reason)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Lauf nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/** Terminverschiebung, nur nach hinten (Spec §2.2). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function reschedule(int $id, string $dueDate): DataResponse {
		try {
			return new DataResponse($this->decorate($this->service->rescheduleDueDate($id, $dueDate)));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Lauf nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Download der pain.008-XML-Datei – anders als die übrigen Lese-Endpunkte
	 * `buchhalter`, weil sie (anders als {@see show()}/{@see index()}) die
	 * volle, unmaskierte IBAN enthält.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequiresRole(PermissionService::ROLE_WRITE)]
	public function xml(int $id): DataDownloadResponse|DataResponse {
		try {
			$xml = $this->service->renderXml($id);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Lauf nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		return new DataDownloadResponse($xml, "lastschriftlauf-{$id}.xml", 'application/xml; charset=utf-8');
	}

	/** Vorlauf-Puffer + XML-Ablage (Spec §3.9: `verwalter`-Einstellungen). */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function settings(): DataResponse {
		return new DataResponse([
			'releaseLeadDays' => $this->settings->releaseLeadDays(),
			'xmlFolderEnabled' => $this->xmlStorage->isEnabled(),
			'xmlFolderPath' => $this->xmlStorage->folderPath(),
		]);
	}

	/**
	 * `xmlFolderEnabled` als String ('1'/'0'), nicht als `bool` – dieselbe
	 * Konvention wie überall sonst in dieser App (z. B.
	 * `SettingsController::update()`: `show_missing_document_warning`), damit
	 * ein Wert unabhängig vom genauen Content-Type des Requests ankommt.
	 *
	 * Erst prüfen, dann schreiben (Issue #101): ein abgelehntes Feld soll
	 * keine halb gespeicherte Gruppe hinterlassen, die Einstellungsseite
	 * schickt Vorlauf und XML-Ablage zusammen. Der Ablage-Nutzer wird nur beim
	 * EINSCHALTEN verlangt – eine bereits eingeschaltete Ablage, deren Nutzer
	 * inzwischen fehlt, darf das Speichern des Vorlaufs nicht blockieren (der
	 * Einreichungs-Schritt meldet sie im Audit-Protokoll, siehe
	 * {@see DebitBatchXmlStorageService::store()}).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function updateSettings(?int $releaseLeadDays = null, ?string $xmlFolderEnabled = null, ?string $xmlFolderPath = null): DataResponse {
		if ($xmlFolderPath !== null) {
			$pathError = $this->folderPaths->validate($xmlFolderPath, $this->l10n->t('Ablageordner für die XML-Dateien'));
			// Die XML-Dateien liegen im Home des Belegablage-Nutzers: einen anderen
			// Ordner dort wählt nur, wer auch die Belegablage dort wählen dürfte (#307).
			$requested = trim(str_replace('\\', '/', $xmlFolderPath), '/');
			$pathError ??= $this->foreignHomeGuard->folderChangeError(
				$this->xmlStorage->folderPath(),
				$requested !== '' ? $requested : DebitBatchXmlStorageService::DEFAULT_PATH,
			);
			if ($pathError !== null) {
				return new DataResponse(['message' => $pathError], Http::STATUS_BAD_REQUEST);
			}
		}
		if ($xmlFolderEnabled === '1' && !$this->xmlStorage->isEnabled() && !$this->xmlStorage->isConfigured()) {
			return new DataResponse(
				['message' => $this->l10n->t('Für die XML-Ablage muss im Abschnitt „Belege" ein Nextcloud-Nutzer gewählt und gespeichert sein – die Dateien liegen im Home dieses Nutzers.')],
				Http::STATUS_BAD_REQUEST,
			);
		}
		try {
			if ($releaseLeadDays !== null) {
				$this->settings->setReleaseLeadDays($releaseLeadDays);
			}
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		if ($xmlFolderEnabled !== null) {
			$this->xmlStorage->setEnabled($xmlFolderEnabled === '1');
		}
		if ($xmlFolderPath !== null) {
			$this->xmlStorage->setFolderPath($xmlFolderPath);
		}
		return $this->settings();
	}
}
