<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Middleware\RequiresRole;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BudgetStatusSettings;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\ClubCurrencySwitchGuard;
use OCA\Vereinsbuchhaltung\Service\ContributionYearService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCA\Vereinsbuchhaltung\Service\DunningSettings;
use OCA\Vereinsbuchhaltung\Service\Export\KassenberichtArchive;
use OCA\Vereinsbuchhaltung\Service\FolderPathValidator;
use OCA\Vereinsbuchhaltung\Service\ForeignHomeGuard;
use OCA\Vereinsbuchhaltung\Service\FrontendStateService;
use OCA\Vereinsbuchhaltung\Service\InvoiceSettings;
use OCA\Vereinsbuchhaltung\Service\MandateDocumentService;
use OCA\Vereinsbuchhaltung\Service\MandateExpirySettings;
use OCA\Vereinsbuchhaltung\Service\MandateReferenceGenerator;
use OCA\Vereinsbuchhaltung\Service\MandateService;
use OCA\Vereinsbuchhaltung\Service\PermissionService;
use OCA\Vereinsbuchhaltung\Service\ReimbursementSettings;
use OCA\Vereinsbuchhaltung\Service\ReportService;
use OCA\Vereinsbuchhaltung\Service\SelfServiceService;
use OCA\Vereinsbuchhaltung\Service\Sepa\MandateReferenceRules;
use OCA\Vereinsbuchhaltung\Service\SepaDebtorAccountService;
use OCA\Vereinsbuchhaltung\Service\UpdateHintSettings;
use OCA\Vereinsbuchhaltung\Service\WatchFolderService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;

class SettingsController extends Controller {

	use BookContext;

	/** Siehe FrontendStateService::AMOUNT_DISPLAYS. */
	public const AMOUNT_DISPLAYS = FrontendStateService::AMOUNT_DISPLAYS;

	public function __construct(
		IRequest $request,
		private IAppConfig $config,
		private PermissionService $permissionService,
		private AccountMapper $accountMapper,
		private IUserManager $userManager,
		private SepaDebtorAccountService $sepaDebtorAccount,
		private AttachmentStorageService $attachmentStorage,
		private AttachmentWatchFolderService $attachmentWatchFolder,
		private ContributionYearService $contributionYear,
		private FolderPathValidator $folderPathValidator,
		private DunningSettings $dunningSettings,
		private MandateExpirySettings $mandateExpirySettings,
		private InvoiceSettings $invoiceSettings,
		private ReimbursementSettings $reimbursementSettings,
		private IL10N $l10n,
		private FrontendStateService $frontendState,
		private AuditService $audit,
		private ForeignHomeGuard $foreignHomeGuard,
		private ClubCurrency $currency,
		private ClubCurrencySwitchGuard $currencySwitchGuard,
		private BudgetStatusSettings $budgetStatusSettings,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Wächter-Ordner für Belege und Wachordner für Kontoauszüge dürfen sich
	 * nicht überschneiden: die PDF-Kontoauszüge unter „verarbeitet/"
	 * erschienen sonst als Dokumente ohne Buchung, und der Import räumte die
	 * Belege nach „fehler/" (#220). Auch über zwei Nutzer hinweg, wenn einer
	 * den Ordner des anderen als Freigabe sieht. Beide Speicherpfade in
	 * update() prüfen dieselbe Regel, jeweils gegen den Stand, den der andere
	 * nach diesem Request hat.
	 *
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function foldersOverlap(string $userA, string $pathA, string $userB, string $pathB): ?string {
		return $this->attachmentWatchFolder->foldersOverlap($userA, $pathA, $userB, $pathB)
			? $this->l10n->t('Der Wächter-Ordner für Belege darf sich nicht mit dem überwachten Ordner für Kontoauszüge überschneiden.')
			: null;
	}

	/**
	 * Nutzer und Pfad müssen eng geführt werden: die App legt im
	 * konfigurierten Ordner Dateien im Home eines echten Nextcloud-Nutzers an,
	 * beim Wachordner liest sie sogar aus ihm und verschiebt die Dateien, und
	 * zwar mit den Rechten der App statt denen des Handelnden. Ein Verwalter
	 * der App muss kein Nextcloud-Administrator sein und darf so nicht an die
	 * Dateien anderer Nutzer kommen: einen fremden Ordner wählt oder ändert nur,
	 * wer als Administrator ohnehin an fremde Homes herankommt.
	 *
	 * Aufgerufen wird das nur, wenn sich Nutzer, Pfad oder die Art der Ablage
	 * tatsächlich ändern, und vor jeder Prüfung, die Nutzer oder Ordner
	 * nachschlägt: deren Meldungen verrieten sonst, welche Nutzer und Ordner es
	 * gibt. Ein unverändert gespeicherter Wert öffnet keinen fremden Ordner, der
	 * nicht schon offen war, und die Karte „Belege“ sendet Nutzer, Pfad und
	 * Art immer gemeinsam (siehe validateUser()).
	 *
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function foreignHomeError(string $user): ?string {
		return $this->foreignHomeGuard->error($user);
	}

	/**
	 * Fremd-Home-Prüfung für die Unterordner im Home des Belegablage-Nutzers
	 * (#307). Ändert derselbe Request den Belegablage-Nutzer, zählt der neue –
	 * dessen eigene Prüfung läuft weiter unten.
	 *
	 * @param array<string, mixed> $params
	 */
	private function folderSettingsError(array $params): ?string {
		// null heißt wie beim Speichern der Belegablage „nicht angegeben", nicht „kein Nutzer".
		$storageUser = isset($params['storage_user']) ? trim((string)$params['storage_user']) : null;
		if (array_key_exists(MandateDocumentService::SETTING_FOLDER, $params)) {
			$stored = $this->config->getValueString(Application::APP_ID, MandateDocumentService::SETTING_FOLDER, MandateDocumentService::DEFAULT_FOLDER);
			$requested = trim(str_replace('\\', '/', (string)$params[MandateDocumentService::SETTING_FOLDER]), '/');
			$error = $this->foreignHomeGuard->folderChangeError(
				$stored !== '' ? $stored : MandateDocumentService::DEFAULT_FOLDER,
				$requested !== '' ? $requested : MandateDocumentService::DEFAULT_FOLDER,
				$storageUser,
			);
			if ($error !== null) {
				return $error;
			}
		}
		if (array_key_exists(InvoiceSettings::SETTING_FOLDER, $params)) {
			$requested = trim(str_replace('\\', '/', (string)$params[InvoiceSettings::SETTING_FOLDER]), '/');
			$error = $this->foreignHomeGuard->folderChangeError(
				$this->invoiceSettings->folder(),
				$requested !== '' ? $requested : InvoiceSettings::DEFAULT_FOLDER,
				$storageUser,
			);
			if ($error !== null) {
				return $error;
			}
		}
		// Ablage des Kassenberichts beim Jahresabschluss (#364): derselbe Schutz wie bei Rechnungen.
		if (array_key_exists(KassenberichtArchive::SETTING_FOLDER, $params)) {
			$requested = trim(str_replace('\\', '/', (string)$params[KassenberichtArchive::SETTING_FOLDER]), '/');
			$stored = trim($this->config->getValueString(Application::APP_ID, KassenberichtArchive::SETTING_FOLDER, ''), '/');
			return $this->foreignHomeGuard->folderChangeError(
				$stored !== '' ? $stored : KassenberichtArchive::DEFAULT_FOLDER,
				$requested !== '' ? $requested : KassenberichtArchive::DEFAULT_FOLDER,
				$storageUser,
			);
		}
		return null;
	}

	/**
	 * Prüft, ob ein neu gewählter Nextcloud-Nutzer existiert.
	 *
	 * (Gelöscht werden beim Zurücksetzen nur noch die bekannten Beleg-Dateien,
	 * siehe AttachmentStorageService::deleteAllFiles() – die Pfadprüfung bleibt
	 * trotzdem die erste Verteidigungslinie.)
	 *
	 * Aufgerufen wird das nur für einen tatsächlich GEÄNDERTEN Nutzer. Ein
	 * gespeicherter Name kann verwaisen, ohne dass die App etwas davon merkt:
	 * der UserDeletedListener räumt ihn zwar ab, erreicht aber nicht jede
	 * Löschung (fremdes Nutzer-Backend, eingespielter Datenbank-Dump, Löschung
	 * bei abgeschalteter App). Die Einstellungsseite speichert je Karte nur
	 * deren Felder (src/lib/settingsSave.js), die Karte „Belege“ aber Nutzer,
	 * Pfad und Art immer gemeinsam; ein Aufrufer ohne Teilangabe schickt
	 * weiter den vollständigen Feldsatz – ein verwaister Name ließe sonst das
	 * Speichern der übrigen Felder derselben Anfrage mit HTTP 400 scheitern. An der Absicherung oben ändert das nichts: der gespeicherte
	 * Wert hat sie schon einmal bestanden, unverändert öffnet er keinen
	 * fremden Ordner, der nicht schon offen war.
	 *
	 * @param string $subject wofür der Nutzer gebraucht wird (für die Meldung)
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function validateUser(string $user, string $subject): ?string {
		if ($user !== '' && !$this->userManager->userExists($user)) {
			return $this->l10n->t('Der angegebene Nextcloud-Nutzer für die %s existiert nicht.', [$subject]);
		}
		return null;
	}

	/**
	 * @param string $pathLabel wie der Pfad in Meldungen heißen soll
	 * @return string|null Fehlermeldung oder null, wenn alles in Ordnung ist
	 */
	private function validatePath(string $path, string $pathLabel): ?string {
		// Die Regeln selbst stehen in FolderPathValidator – die XML-Ablage der
		// Einzugsdateien (DebitBatchController) braucht dieselben.
		return $this->folderPathValidator->validate($path, $pathLabel);
	}

	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_READ)]
	public function index(): DataResponse {
		$settings = $this->frontendState->settings();
		// Die Zahl der Verwalter zählt Gruppenmitglieder durch: nur die Einstellungsseite der
		// Auslagen fragt danach, nicht jeder Seitenaufruf der App.
		if ($this->request->getParam('withApprovers') === '1') {
			$settings['reimbursement_approver_count'] = count($this->reimbursementSettings->approverUids());
		}
		return new DataResponse($settings);
	}

	/**
	 * Unterordner im Home eines Nutzers – für die Ordnerwahl in den
	 * Einstellungen (Belegablage, Wachordner für Kontoauszüge). Verwaltern
	 * vorbehalten wie das Speichern der Einstellungen selbst, für das Home eines
	 * anderen Nutzers Nextcloud-Administratoren (siehe foreignHomeError()).
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function folders(string $user = '', string $path = ''): DataResponse {
		$user = trim($user);
		$error = $user === ''
			? $this->l10n->t('Für die Ablage im Nextcloud-Dateibaum muss ein Nutzer gewählt sein.')
			: ($this->foreignHomeError($user) ?? $this->validateUser($user, $this->l10n->t('Belegablage')));
		$error ??= $this->validatePath($path, $this->l10n->t('Ablagepfad'));
		if ($error !== null) {
			return new DataResponse(['message' => $error], Http::STATUS_BAD_REQUEST);
		}
		$path = trim(str_replace('\\', '/', $path), '/');
		$folders = $this->attachmentStorage->subfoldersAt($user, $path);
		if ($folders === null) {
			return new DataResponse(['message' => $this->l10n->t('Ordner nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		return new DataResponse(['path' => $path, 'folders' => $folders]);
	}

	/**
	 * Schreibt nur die Schlüssel, die tatsächlich im Request stehen - die
	 * Einstellungsseite (elf Felder) und der Kostenstellen-Modus in
	 * ReportsTab (ein Feld) teilen sich diesen Endpunkt, seit sie nicht mehr
	 * im selben Formular stehen. Ohne diese Unterscheidung würde das jeweils
	 * andere Formular mit einem veralteten Schnappschuss überschrieben.
	 */
	#[NoAdminRequired]
	#[RequiresRole(PermissionService::ROLE_ADMIN)]
	public function update(): DataResponse {
		if (PermissionService::RANK[$this->permissionService->getRole()] < PermissionService::RANK[PermissionService::ROLE_ADMIN]) {
			return new DataResponse(['message' => $this->l10n->t('Zugriff verweigert')], Http::STATUS_FORBIDDEN);
		}

		$params = $this->request->getParams();
		$appId = Application::APP_ID;

		// Mandats-Nachweise und Rechnungen liegen in Unterordnern im Home des
		// Belegablage-Nutzers: einen anderen Ordner dort wählt nur, wer auch die
		// Belegablage dort wählen dürfte (#307). Vor allen Schreibzugriffen, damit
		// eine Ablehnung nichts halb Gespeichertes hinterlässt.
		$folderError = $this->folderSettingsError($params);
		if ($folderError !== null) {
			return new DataResponse(['message' => $folderError], Http::STATUS_BAD_REQUEST);
		}

		// Vereinswährung (#202): ebenfalls vor allen Schreibzugriffen prüfen.
		$newCurrency = null;
		if (array_key_exists('club_currency', $params)) {
			$newCurrency = strtoupper(trim((string)$params['club_currency']));
			$currencyError = $this->currencySwitchGuard->error($newCurrency);
			if ($currencyError !== null) {
				return new DataResponse(['message' => $currencyError], Http::STATUS_BAD_REQUEST);
			}
		}

		// Belegablage (Tripel Modus + Nutzer + Pfad): nur anfassen, wenn
		// mindestens ein Teil gesendet wurde; die fehlenden Teile werden aus
		// dem aktuellen Stand ergänzt, damit die Prüfung vollständig bleibt.
		$backfilled = null;
		if (array_key_exists('storage_user', $params) || array_key_exists('storage_path', $params) || array_key_exists('storage_mode', $params)) {
			$storedStorageUser = $this->config->getValueString($appId, AttachmentStorageService::SETTING_USER, '');
			$storedStoragePath = $this->config->getValueString($appId, AttachmentStorageService::SETTING_PATH, AttachmentStorageService::DEFAULT_PATH);
			$storedMode = $this->attachmentStorage->mode();
			$storageUser = trim((string)($params['storage_user'] ?? $storedStorageUser));
			$storagePath = trim((string)($params['storage_path'] ?? $storedStoragePath));
			// Ohne ausdrückliche Art gilt die alte Lesart: leerer Nutzer heißt
			// intern, gesetzter Nutzer heißt Nutzerordner – ein eingeschalteter
			// Wächter-Ordner bleibt dabei eingeschaltet.
			$storageMode = (string)($params['storage_mode'] ?? match (true) {
				$storageUser === '' => AttachmentStorageService::MODE_APPDATA,
				$storedMode === AttachmentStorageService::MODE_WATCH => AttachmentStorageService::MODE_WATCH,
				default => AttachmentStorageService::MODE_USER,
			});
			if (!in_array($storageMode, [AttachmentStorageService::MODE_APPDATA, AttachmentStorageService::MODE_USER, AttachmentStorageService::MODE_WATCH], true)) {
				return new DataResponse(['message' => $this->l10n->t('Unbekannte Art der Belegablage.')], Http::STATUS_BAD_REQUEST);
			}
			// Leerer Nutzer heißt seit jeher app-interne Ablage – die Auswahl
			// „intern" räumt den Nutzer deshalb ab, und die beiden anderen
			// Arten kommen ohne Nutzer nicht aus.
			if ($storageMode === AttachmentStorageService::MODE_APPDATA) {
				$storageUser = '';
			} elseif ($storageUser === '') {
				return new DataResponse(['message' => $this->l10n->t('Für die Ablage im Nextcloud-Dateibaum muss ein Nutzer gewählt sein.')], Http::STATUS_BAD_REQUEST);
			}
			$storageError = $this->validatePath($storagePath, $this->l10n->t('Ablagepfad'));
			if ($storageError !== null) {
				return new DataResponse(['message' => $storageError], Http::STATUS_BAD_REQUEST);
			}
			$storagePath = trim(str_replace('\\', '/', $storagePath), '/');
			if ($storagePath === '') {
				$storagePath = AttachmentStorageService::DEFAULT_PATH;
			}
			$storedPathNormalized = trim($storedStoragePath, '/');
			// Auch ein gespeicherter fremder Nutzer ist nicht frei: ein anderer Ordner
			// oder der Wechsel zum Wächter-Ordner, der aus dem Home liest, öffnet mehr
			// als bisher. Zurück auf die app-interne Ablage geht immer.
			$storageChanged = $storageUser !== $storedStorageUser
				|| $storagePath !== $storedPathNormalized
				|| ($storageMode === AttachmentStorageService::MODE_WATCH && $storedMode !== AttachmentStorageService::MODE_WATCH);
			$storageError = $storageChanged ? $this->foreignHomeError($storageUser) : null;
			// Der Nutzer nur, wenn er sich ändert – warum, steht an validateUser().
			$storageError ??= $storageUser === $storedStorageUser ? null : $this->validateUser($storageUser, $this->l10n->t('Belegablage'));
			if ($storageError !== null) {
				return new DataResponse(['message' => $storageError], Http::STATUS_BAD_REQUEST);
			}
			if ($storageMode === AttachmentStorageService::MODE_WATCH) {
				// Der Ordner muss existieren: ein Tippfehler soll auffallen, nicht
				// still einen leeren Ordner erzeugen.
				if ($this->attachmentStorage->folderAt($storageUser, $storagePath) === null) {
					return new DataResponse(['message' => $this->l10n->t('Der Wächter-Ordner „%s" existiert im Home von %s nicht. Bitte zuerst in der Dateien-App anlegen.', [$storagePath, $storageUser])], Http::STATUS_BAD_REQUEST);
				}
				$overlap = $this->foldersOverlap(
					$storageUser,
					$storagePath,
					trim((string)($params['statement_watch_user'] ?? $this->config->getValueString($appId, WatchFolderService::SETTING_USER, ''))),
					trim(str_replace('\\', '/', (string)($params['statement_watch_path'] ?? $this->config->getValueString($appId, WatchFolderService::SETTING_PATH, ''))), '/'),
				);
				if ($overlap !== null) {
					return new DataResponse(['message' => $overlap], Http::STATUS_BAD_REQUEST);
				}
			}
			// Beim Einschalten bekommen die Belege, die die App bisher unter
			// <Pfad>/<BuchungsID>/ abgelegt hat, ihre Datei-ID – gesucht mit
			// Nutzer und Pfad der bisherigen Ablage, denn dort liegen die Dateien
			// (AttachmentWatchFolderService::backfillFileIds()).
			if ($storageMode === AttachmentStorageService::MODE_WATCH && $storedMode === AttachmentStorageService::MODE_USER) {
				$backfilled = $this->attachmentWatchFolder->backfillFileIds($this->userId(), $storedStorageUser, $storedStoragePath);
			}
			$this->config->setValueString($appId, AttachmentStorageService::SETTING_USER, $storageUser);
			$this->config->setValueString($appId, AttachmentStorageService::SETTING_PATH, $storagePath);
			$this->config->setValueString($appId, AttachmentStorageService::SETTING_MODE, $storageMode);
			if ($storageUser !== $storedStorageUser || $storagePath !== $storedPathNormalized || $storageMode !== $storedMode) {
				$this->audit->log('Belegablage geändert', 'settings', null, [
					'von' => $storedMode . ': ' . $storedStorageUser . '/' . $storedPathNormalized,
					'nach' => $storageMode . ': ' . $storageUser . '/' . $storagePath,
				]);
			}
		}

		if (array_key_exists('cost_center_mode', $params)) {
			$ccMode = (string)($params['cost_center_mode'] ?? 'group');
			if (!in_array($ccMode, ReportService::MODES, true)) {
				$ccMode = 'group';
			}
			$this->config->setValueString($appId, 'cost_center_mode', $ccMode);
		}

		if (array_key_exists('amount_display', $params)) {
			$amountDisplay = (string)$params['amount_display'];
			if (!in_array($amountDisplay, self::AMOUNT_DISPLAYS, true)) {
				$amountDisplay = 'plain';
			}
			$this->config->setValueString($appId, 'amount_display', $amountDisplay);
		}

		if (array_key_exists('club_name', $params)) {
			$clubName = mb_substr(trim((string)$params['club_name']), 0, 128);
			$this->config->setValueString($appId, 'club_name', $clubName);
		}

		if ($newCurrency !== null) {
			$oldCurrency = $this->currency->code();
			$this->config->setValueString($appId, ClubCurrency::SETTING, $newCurrency);
			if ($oldCurrency !== $newCurrency) {
				$this->audit->log('Vereinswährung geändert', 'settings', null, ['von' => $oldCurrency, 'nach' => $newCurrency]);
			}
		}

		if (array_key_exists('brand_color', $params)) {
			$brandColor = trim((string)$params['brand_color']);
			if ($brandColor !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor)) {
				return new DataResponse(['message' => $this->l10n->t('Ungültige Akzentfarbe (Format #RRGGBB erwartet)')], Http::STATUS_BAD_REQUEST);
			}
			$this->config->setValueString($appId, 'brand_color', $brandColor);
		}

		// Wachordner (Paar): dieselbe Ergänzungslogik wie bei der Belegablage.
		if (array_key_exists('statement_watch_user', $params) || array_key_exists('statement_watch_path', $params)) {
			$storedWatchUser = $this->config->getValueString($appId, WatchFolderService::SETTING_USER, '');
			$storedWatchPath = trim($this->config->getValueString($appId, WatchFolderService::SETTING_PATH, ''), '/');
			$watchUser = trim((string)($params['statement_watch_user'] ?? $storedWatchUser));
			$watchPath = trim(str_replace('\\', '/', (string)($params['statement_watch_path'] ?? $storedWatchPath)), '/');
			// Nur beides zusammen ergibt einen Wachordner; halb ausgefüllt wäre er
			// eingeschaltet, fände aber nie etwas. Dann gibt es auch nichts zu prüfen.
			if ($watchUser === '' || $watchPath === '') {
				$watchUser = '';
				$watchPath = '';
			} else {
				$watchChanged = $watchUser !== $storedWatchUser || $watchPath !== $storedWatchPath;
				$watchError = $watchChanged ? $this->foreignHomeError($watchUser) : null;
				$watchError ??= $watchUser === $storedWatchUser ? null : $this->validateUser($watchUser, $this->l10n->t('überwachten Ordner'));
				$watchError ??= $this->validatePath($watchPath, $this->l10n->t('Ordnerpfad'));
				if ($watchError === null && $this->attachmentStorage->isWatchMode()) {
					$watchError = $this->foldersOverlap($this->attachmentStorage->storageUser(), $this->attachmentStorage->storagePath(), $watchUser, $watchPath);
				}
				if ($watchError !== null) {
					return new DataResponse(['message' => $watchError], Http::STATUS_BAD_REQUEST);
				}
			}
			$this->config->setValueString($appId, WatchFolderService::SETTING_USER, $watchUser);
			$this->config->setValueString($appId, WatchFolderService::SETTING_PATH, $watchPath);
			if ($watchUser !== $storedWatchUser || $watchPath !== $storedWatchPath) {
				$this->audit->log('Wachordner geändert', 'settings', null, [
					'von' => $storedWatchUser === '' ? '' : $storedWatchUser . '/' . $storedWatchPath,
					'nach' => $watchUser === '' ? '' : $watchUser . '/' . $watchPath,
				]);
			}
		}

		if (array_key_exists('sepa_creditor_id', $params)) {
			$creditorId = strtoupper(trim((string)$params['sepa_creditor_id']));
			if ($creditorId !== '' && !preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{1,28}$/', $creditorId)) {
				return new DataResponse(['message' => $this->l10n->t('Das sieht nicht nach einer SEPA-Gläubiger-ID aus (erwartet wird z. B. DE98ZZZ09999999999).')], Http::STATUS_BAD_REQUEST);
			}
			$this->config->setValueString($appId, 'sepa_creditor_id', $creditorId);
		}

		if (array_key_exists('sepa_debtor_account_id', $params)) {
			$debtorAccountParam = $params['sepa_debtor_account_id'];
			$debtorAccountId = $debtorAccountParam !== null && $debtorAccountParam !== '' ? (int)$debtorAccountParam : null;
			// Die Karte „Beiträge & SEPA“ sendet das Konto bei jedem Speichern mit
			// (Teil 'sepa' in src/lib/settingsSave.js), ebenso Aufrufer ohne
			// Teilangabe, die den vollständigen Feldsatz schicken. Ein unverändert
			// durchgereichtes Konto, das inzwischen ungültig geworden ist – etwa
			// weil es seine IBAN verloren hat –, ließe sonst auch das Speichern
			// der übrigen Felder dieser Anfrage mit HTTP 400 scheitern.
			if ($debtorAccountId !== null && $debtorAccountId !== $this->sepaDebtorAccount->getAccountId()) {
				try {
					$account = $this->accountMapper->find($debtorAccountId, $this->userId());
					if (!$account->getIsBank()) {
						return new DataResponse(['message' => $this->l10n->t('Das einziehende Konto muss ein Geldkonto sein.')], Http::STATUS_BAD_REQUEST);
					}
					// Gleich hier prüfen und nicht erst beim Erzeugen des Einzugs: die
					// fehlende IBAN fiele sonst erst auf, wenn es eilig ist.
					if ($account->getIban() === null) {
						return new DataResponse(['message' => $this->l10n->t('Für das einziehende Konto ist keine IBAN hinterlegt. Bitte tragen Sie sie zuerst am Konto ein.')], Http::STATUS_BAD_REQUEST);
					}
				} catch (DoesNotExistException) {
					return new DataResponse(['message' => $this->l10n->t('Das gewählte einziehende Konto wurde nicht gefunden.')], Http::STATUS_BAD_REQUEST);
				}
			}
			$this->sepaDebtorAccount->setAccountId($debtorAccountId);
		}

		if (array_key_exists('membership_enabled', $params)) {
			$membershipEnabled = (string)$params['membership_enabled'] === '1';
			$this->config->setValueString($appId, 'membership_enabled', $membershipEnabled ? '1' : '0');
		}

		// Mandats-Lifecycle (Issue #66): Präfix "verwalter"-Einstellung (Spec §4/§3.9).
		// Leer ist erlaubt (fällt beim Generieren auf MandateReferenceGenerator::DEFAULT_PREFIX
		// zurück) - dasselbe Muster wie ein geleerter Belegablage-Pfad oben.
		if (array_key_exists('mandate_reference_prefix', $params)) {
			$prefix = mb_substr(trim((string)$params['mandate_reference_prefix']), 0, 16);
			// Die erzeugte Referenz `<Präfix>-<Nr.>` muss die SEPA-Regeln erfüllen (Issue #451).
			if (preg_match('/[\/\\\\]/', $prefix) === 1 || !MandateReferenceRules::isValidPrefix($prefix)) {
				return new DataResponse(['message' => $this->l10n->t('Ungültiges Mandatsreferenz-Präfix.')], Http::STATUS_BAD_REQUEST);
			}
			$this->config->setValueString($appId, MandateService::SETTING_REFERENCE_PREFIX, $prefix);
		}

		if (array_key_exists('mandate_document_folder', $params)) {
			$mandateFolder = (string)$params['mandate_document_folder'];
			$mandateFolderError = $this->validatePath($mandateFolder, $this->l10n->t('Nachweis-Ordner'));
			if ($mandateFolderError !== null) {
				return new DataResponse(['message' => $mandateFolderError], Http::STATUS_BAD_REQUEST);
			}
			$mandateFolder = trim(str_replace('\\', '/', $mandateFolder), '/');
			$this->config->setValueString($appId, MandateDocumentService::SETTING_FOLDER, $mandateFolder !== '' ? $mandateFolder : MandateDocumentService::DEFAULT_FOLDER);
		}

		if (array_key_exists(KassenberichtArchive::SETTING_FOLDER, $params)) {
			$reportFolder = (string)$params[KassenberichtArchive::SETTING_FOLDER];
			$reportFolderError = $this->validatePath($reportFolder, $this->l10n->t('Berichtsordner'));
			if ($reportFolderError !== null) {
				return new DataResponse(['message' => $reportFolderError], Http::STATUS_BAD_REQUEST);
			}
			$reportFolder = trim(str_replace('\\', '/', $reportFolder), '/');
			$this->config->setValueString($appId, KassenberichtArchive::SETTING_FOLDER, $reportFolder !== '' ? $reportFolder : KassenberichtArchive::DEFAULT_FOLDER);
		}

		if (array_key_exists(KassenberichtArchive::SETTING_ENABLED, $params)) {
			$this->config->setValueString($appId, KassenberichtArchive::SETTING_ENABLED, (string)$params[KassenberichtArchive::SETTING_ENABLED] === '1' ? '1' : '0');
		}

		if (array_key_exists('show_missing_document_warning', $params)) {
			$this->config->setValueString($appId, MandateDocumentService::SETTING_SHOW_MISSING_WARNING, (string)$params['show_missing_document_warning'] === '1' ? '1' : '0');
		}

		if (array_key_exists('fiscal_year_start_month', $params)) {
			try {
				$this->contributionYear->setStartMonth((int)$params['fiscal_year_start_month']);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		}

		if (array_key_exists('expiry_warning_days', $params)) {
			try {
				$this->mandateExpirySettings->setWarningDays((int)$params['expiry_warning_days']);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		}

		if (array_key_exists('dunning_interval_days', $params)) {
			try {
				$this->dunningSettings->setIntervalDays((int)$params['dunning_interval_days']);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		}

		// Ampel-Schwellen der visuellen Gliederungsansicht: die fünf Werte nur gemeinsam.
		if (array_key_exists(BudgetStatusSettings::KEY, $params)) {
			$thresholds = $params[BudgetStatusSettings::KEY];
			try {
				$this->budgetStatusSettings->set(is_array($thresholds) ? $thresholds : []);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		}

		if (array_key_exists('self_service_enabled', $params)) {
			$selfServiceEnabled = (string)$params['self_service_enabled'] === '1';
			$this->config->setValueString($appId, SelfServiceService::SETTING_ENABLED, $selfServiceEnabled ? '1' : '0');
		}

		if (array_key_exists('self_service_transfer_switch_enabled', $params)) {
			$transferSwitchEnabled = (string)$params['self_service_transfer_switch_enabled'] === '1';
			$this->config->setValueString($appId, SelfServiceService::SETTING_TRANSFER_SWITCH, $transferSwitchEnabled ? '1' : '0');
		}

		// Auslagenerstattung: Schalter und N hängen zusammen (beim Einschalten muss der Kreis der
		// Verwalter für N+1 reichen), deshalb werden sie gemeinsam gespeichert.
		if (array_key_exists('reimbursement_enabled', $params) || array_key_exists('reimbursement_required_approvals', $params)) {
			$reimbursementEnabled = array_key_exists('reimbursement_enabled', $params)
				? (string)$params['reimbursement_enabled'] === '1'
				: $this->reimbursementSettings->isEnabled();
			$reimbursementRequired = array_key_exists('reimbursement_required_approvals', $params)
				? (int)$params['reimbursement_required_approvals']
				: $this->reimbursementSettings->requiredApprovals();
			try {
				$this->reimbursementSettings->save($reimbursementEnabled, $reimbursementRequired);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		}

		// Kostenstellen an der Buchungszeile (Issue #7). Ausschalten löscht nichts:
		// die Zuordnungen bleiben gespeichert und werden nur ausgeblendet.
		if (array_key_exists(CostCenterSettings::SETTING_ENABLED, $params)) {
			$this->config->setValueString($appId, CostCenterSettings::SETTING_ENABLED, (string)$params[CostCenterSettings::SETTING_ENABLED] === '1' ? '1' : '0');
		}
		// Pflichtangaben erzwingen (Issue #429), standardmäßig aus.
		if (array_key_exists(CostCenterSettings::SETTING_ENFORCE_REQUIRED, $params)) {
			$this->config->setValueString($appId, CostCenterSettings::SETTING_ENFORCE_REQUIRED, (string)$params[CostCenterSettings::SETTING_ENFORCE_REQUIRED] === '1' ? '1' : '0');
		}

		// Hinweise auf neue Versionen (UpdateHintSettings), standardmäßig an.
		if (array_key_exists(UpdateHintSettings::SETTING_ENABLED, $params)) {
			$this->config->setValueString($appId, UpdateHintSettings::SETTING_ENABLED, (string)$params[UpdateHintSettings::SETTING_ENABLED] === '1' ? '1' : '0');
		}

		// Rechnungsmodul (Epic #168): Ausstellerangaben und Vorgaben. Das
		// Geldkonto prüfen wir hier, weil nur der Controller die Konten kennt.
		if (array_key_exists(InvoiceSettings::SETTING_ACCOUNT_ID, $params)) {
			$invoiceAccountParam = $params[InvoiceSettings::SETTING_ACCOUNT_ID];
			$invoiceAccountId = $invoiceAccountParam !== null && $invoiceAccountParam !== '' ? (int)$invoiceAccountParam : null;
			if ($invoiceAccountId !== null && $invoiceAccountId !== $this->invoiceSettings->accountId()) {
				try {
					$invoiceAccount = $this->accountMapper->find($invoiceAccountId, $this->userId());
				} catch (DoesNotExistException) {
					return new DataResponse(['message' => $this->l10n->t('Das gewählte Konto für Rechnungen wurde nicht gefunden.')], Http::STATUS_BAD_REQUEST);
				}
				if (!$invoiceAccount->getIsBank() || $invoiceAccount->getIban() === null) {
					return new DataResponse(['message' => $this->l10n->t('Das Konto für Rechnungen muss ein Geldkonto mit IBAN sein.')], Http::STATUS_BAD_REQUEST);
				}
			}
			$this->invoiceSettings->setAccountId($invoiceAccountId);
		}
		// Umsatzsteuerkonten (Regelbesteuerung): ein Konto, das kein Geldkonto ist.
		foreach ([InvoiceSettings::SETTING_VAT_ACCOUNT_19, InvoiceSettings::SETTING_VAT_ACCOUNT_7] as $vatKey) {
			if (!array_key_exists($vatKey, $params)) {
				continue;
			}
			$vatParam = $params[$vatKey];
			$vatAccountId = $vatParam !== null && $vatParam !== '' ? (int)$vatParam : null;
			if ($vatAccountId !== null) {
				try {
					$vatAccount = $this->accountMapper->find($vatAccountId, $this->userId());
				} catch (DoesNotExistException) {
					return new DataResponse(['message' => $this->l10n->t('Das gewählte Umsatzsteuerkonto wurde nicht gefunden.')], Http::STATUS_BAD_REQUEST);
				}
				if ($vatAccount->getIsBank() || !in_array($vatAccount->getType(), ['liability', 'income'], true)) {
					return new DataResponse(['message' => $this->l10n->t('Das Umsatzsteuerkonto muss ein Passiv- oder Ertragskonto sein, kein Geldkonto.')], Http::STATUS_BAD_REQUEST);
				}
			}
			$this->invoiceSettings->setVatAccountId($vatKey, $vatAccountId);
		}
		// Rabattkonto (#403): ein Ertrags- oder Aufwandskonto, kein Geldkonto.
		if (array_key_exists(InvoiceSettings::SETTING_DISCOUNT_ACCOUNT, $params)) {
			$discountParam = $params[InvoiceSettings::SETTING_DISCOUNT_ACCOUNT];
			$discountAccountId = $discountParam !== null && $discountParam !== '' ? (int)$discountParam : null;
			if ($discountAccountId !== null) {
				try {
					$discountAccount = $this->accountMapper->find($discountAccountId, $this->userId());
				} catch (DoesNotExistException) {
					return new DataResponse(['message' => $this->l10n->t('Das gewählte Rabattkonto wurde nicht gefunden.')], Http::STATUS_BAD_REQUEST);
				}
				if ($discountAccount->getIsBank() || !in_array($discountAccount->getType(), ['income', 'expense'], true)) {
					return new DataResponse(['message' => $this->l10n->t('Das Rabattkonto muss ein Ertrags- oder Aufwandskonto sein, kein Geldkonto.')], Http::STATUS_BAD_REQUEST);
				}
			}
			$this->invoiceSettings->setDiscountAccountId($discountAccountId);
		}
		$invoiceError = $this->invoiceSettings->update($params);
		if ($invoiceError !== null) {
			return new DataResponse(['message' => $invoiceError], Http::STATUS_BAD_REQUEST);
		}

		$settings = $this->frontendState->settings();
		if ($backfilled !== null) {
			$settings['storage_backfilled'] = $backfilled;
		}
		return new DataResponse($settings);
	}
}
