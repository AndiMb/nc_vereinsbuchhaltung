<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\Attachment;
use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFile;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Wo die Beleg-Dateien liegen und wie man an sie herankommt.
 *
 * Drei Ablagen: app-intern (AppData), ein Ordner im Home eines Nextcloud-
 * Nutzers, in dem die App je Buchung einen Unterordner anlegt, oder der
 * Wächter-Ordner. Im Wächter-Ordner gehören die Dateien dem Nutzer: die App
 * legt Uploads unter <Ordner>/<Jahr>/ ab, merkt sich die Nextcloud-Datei-ID
 * ({@see Attachment::isLinked()}) und löscht dort nie etwas.
 *
 * Maßgeblich für den Zugriff ist die Zeile, nicht der eingestellte Modus:
 * verknüpfte Belege gibt es nach einem Moduswechsel in jeder Ablage, und
 * Belege ohne Verweis liegen weiter unter dem berechneten Pfad.
 */
class AttachmentStorageService {

	/** Leerer Nutzer = app-interne Ablage (AppData), gesetzter Nutzer = sein Nextcloud-Home. */
	public const SETTING_USER = 'storage_user';
	public const SETTING_PATH = 'storage_path';
	/** Unterscheidet bei gesetztem Nutzer zwischen App-Ablage und Wächter-Ordner. */
	public const SETTING_MODE = 'storage_mode';
	public const DEFAULT_PATH = 'Vereinsbuchhaltung/Belege';

	public const MODE_APPDATA = 'appdata';
	public const MODE_USER = 'user';
	public const MODE_WATCH = 'watch';

	private $appData;

	private ?Folder $watchFolderMemo = null;
	private bool $watchFolderResolved = false;
	private ?Folder $invoiceFolderMemo = null;
	private bool $invoiceFolderResolved = false;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private IRootFolder $rootFolder,
		private IAppConfig $config,
		private AttachmentMapper $attachmentMapper,
		private TransactionRunner $transaction,
		private IL10N $l10n,
	) {
		$this->appData = $appDataFactory->get(Application::APP_ID);
	}

	// --- Einstellung -------------------------------------------------------

	public function storageUser(): string {
		return $this->config->getValueString(Application::APP_ID, self::SETTING_USER, '');
	}

	public function storagePath(): string {
		return trim($this->config->getValueString(Application::APP_ID, self::SETTING_PATH, self::DEFAULT_PATH), '/');
	}

	/**
	 * Eine der MODE_*-Konstanten. Ohne Nutzer immer die app-interne Ablage –
	 * so war die Einstellung vor dem Wächter-Ordner definiert, und so lässt
	 * sie sich auch per occ nicht in einen Zustand ohne Nutzer-Home bringen.
	 */
	public function mode(): string {
		if ($this->storageUser() === '') {
			return self::MODE_APPDATA;
		}
		$mode = $this->config->getValueString(Application::APP_ID, self::SETTING_MODE, '');
		return $mode === self::MODE_WATCH ? self::MODE_WATCH : self::MODE_USER;
	}

	/** Liegen die Dateien im Nextcloud-Dateibaum (Nutzerordner oder Wächter-Ordner)? */
	public function isNcMode(): bool {
		return $this->mode() !== self::MODE_APPDATA;
	}

	public function isWatchMode(): bool {
		return $this->mode() === self::MODE_WATCH;
	}

	/**
	 * Stellt die Belegablage auf die app-interne zurück, wenn sie im Home
	 * dieses Nutzers lag – neue Belege haben damit sofort wieder einen Platz.
	 * Gegenstück zu {@see SepaDebtorAccountService::forgetIfSetTo()};
	 * aufgerufen vom UserDeletedListener.
	 *
	 * @return bool ob die Ablage tatsächlich zurückgestellt wurde
	 */
	public function forgetUser(string $uid): bool {
		if ($this->storageUser() !== $uid) {
			return false;
		}
		$this->config->setValueString(Application::APP_ID, self::SETTING_USER, '');
		$this->config->setValueString(Application::APP_ID, self::SETTING_MODE, '');
		return true;
	}

	// --- Ordner im Dateibaum -----------------------------------------------

	/**
	 * Ein Ordner unter dem Home eines Nutzers, oder null, wenn dort keiner
	 * liegt. Bewusst nicht anlegen: ein Tippfehler im Pfad soll auffallen,
	 * nicht still einen leeren Ordner erzeugen (dasselbe Prinzip wie beim
	 * Wachordner für Kontoauszüge).
	 */
	public function folderAt(string $uid, string $path): ?Folder {
		try {
			$home = $this->userFolder($uid);
			$node = $path === '' ? $home : $home->get($path);
		} catch (\Throwable) {
			return null;
		}
		return $node instanceof Folder ? $node : null;
	}

	/** Je Anfrage einmal aufgelöst – nodeOrNull() fragt ihn je Beleg. */
	public function watchFolder(): ?Folder {
		if (!$this->watchFolderResolved) {
			$this->watchFolderMemo = $this->isWatchMode() ? $this->folderAt($this->storageUser(), $this->storagePath()) : null;
			$this->watchFolderResolved = true;
		}
		return $this->watchFolderMemo;
	}

	/**
	 * Die Unterordner eines Ordners im Home eines Nutzers – für die Ordnerwahl
	 * in den Einstellungen. Versteckte Ordner bleiben außen vor, wie beim Scan
	 * des Wächter-Ordners.
	 *
	 * @return list<array{name: string, path: string}>|null null, wenn es den Ordner nicht gibt
	 */
	public function subfoldersAt(string $uid, string $path): ?array {
		$folder = $this->folderAt($uid, $path);
		if ($folder === null) {
			return null;
		}
		$out = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (!$node instanceof Folder || AttachmentWatchFolderService::isHidden($node->getName())) {
				continue;
			}
			$out[] = ['name' => $node->getName(), 'path' => ltrim($path . '/' . $node->getName(), '/')];
		}
		usort($out, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
		return $out;
	}

	private function userFolder(string $uid): Folder {
		return $this->rootFolder->getUserFolder($uid);
	}

	private function ensureFolder(Folder $root, string $path): Folder {
		$parts = array_values(array_filter(explode('/', $path)));
		$current = $root;
		foreach ($parts as $part) {
			if ($current->nodeExists($part)) {
				$node = $current->get($part);
				if (!($node instanceof Folder)) {
					throw new UserFacingException($this->l10n->t("Pfadkomponente '%s' ist kein Ordner", [$part]));
				}
				$current = $node;
			} else {
				$current = $current->newFolder($part);
			}
		}
		return $current;
	}

	private function getNcFolder(int $journalId): Folder {
		return $this->ensureFolder($this->userFolder($this->storageUser()), $this->journalFolderPath($journalId));
	}

	/** Das Ablageschema der App: <Ablage>/<BuchungsID>/ – unter der aktuellen oder, für den Backfill, einer früheren Ablage. */
	private function journalFolderPath(int $journalId, ?string $basePath = null): string {
		return ($basePath ?? $this->storagePath()) . '/' . $journalId;
	}

	private function appDataFolder() {
		try {
			return $this->appData->getFolder('attachments');
		} catch (\OCP\Files\NotFoundException) {
			return $this->appData->newFolder('attachments');
		}
	}

	// --- Ein Beleg und seine Datei -----------------------------------------

	/**
	 * Die verwiesene Datei – oder null, wenn sie fehlt. Im Wächter-Modus zählt
	 * nur, was im Wächter-Ordner liegt: eine hinausgeschobene Datei gilt als
	 * fehlend, sonst bliebe sie über die App für alle Leser erreichbar, auch
	 * wenn sie in der Dateien-App längst in einem privaten Ordner liegt.
	 *
	 * Ausnahme ist der Rechnungsordner des Ablage-Nutzers: Dort liegen die
	 * Rechnungs-PDFs, die die App an die Zahlungsbuchung hängt (#366), und er
	 * muss nicht im Wächter-Ordner liegen. Auch er gehört der App; was der
	 * Nutzer von dort wegschiebt, gilt ebenso als fehlend.
	 */
	public function nodeOrNull(Attachment $attachment): ?File {
		if (!$attachment->isLinked()) {
			return null;
		}
		try {
			$root = $this->isWatchMode() ? $this->watchFolder() : $this->userFolder((string)$attachment->getFileOwner());
			$node = $root?->getFirstNodeById((int)$attachment->getFileId());
			if (!$node instanceof File && $this->isWatchMode() && $attachment->getFileOwner() === $this->storageUser()) {
				$node = $this->invoiceFolder()?->getFirstNodeById((int)$attachment->getFileId());
			}
		} catch (\Throwable) {
			return null;
		}
		return $node instanceof File ? $node : null;
	}

	/** Der Ordner für erzeugte Rechnungsdokumente im Home des Ablage-Nutzers, je Anfrage einmal aufgelöst. */
	private function invoiceFolder(): ?Folder {
		if (!$this->invoiceFolderResolved) {
			$path = trim($this->config->getValueString(Application::APP_ID, InvoiceSettings::SETTING_FOLDER, ''), '/');
			$this->invoiceFolderMemo = $this->folderAt($this->storageUser(), $path !== '' ? $path : InvoiceSettings::DEFAULT_FOLDER);
			$this->invoiceFolderResolved = true;
		}
		return $this->invoiceFolderMemo;
	}

	/** @throws \RuntimeException wenn die Datei nicht (mehr) auffindbar ist */
	private function nodeFor(Attachment $attachment): File {
		return $this->nodeOrNull($attachment)
			?? throw new UserFacingException($this->l10n->t('Die Datei zu diesem Beleg wurde nicht gefunden.'));
	}

	/** Ist die verwiesene Datei noch da? Für Belege ohne Verweis immer true. */
	public function exists(Attachment $attachment): bool {
		return !$attachment->isLinked() || $this->nodeOrNull($attachment) !== null;
	}

	/**
	 * Bleibt die Datei beim Löschen des Belegs stehen? Verwiesene Dateien und
	 * alles im Wächter-Ordner gehören dem Verein, nicht der App – dort löst
	 * „Beleg löschen" nur die Verknüpfung.
	 */
	public function keepsFile(Attachment $attachment): bool {
		return $attachment->isLinked() || $this->isWatchMode();
	}

	/** Der Nutzer, in dessen Home der Beleg liegt – null bei app-interner Ablage. */
	public function ownerOf(Attachment $attachment): ?string {
		if ($attachment->isLinked()) {
			return $attachment->getFileOwner();
		}
		return $this->isNcMode() ? $this->storageUser() : null;
	}

	/**
	 * Pfad relativ zum Home des Besitzers, mit führendem Schrägstrich – für
	 * den Nextcloud-Viewer. Null, wenn die Datei nicht im Dateibaum liegt.
	 *
	 * @param File|null $node der schon aufgelöste Knoten, damit der Aufrufer
	 *                        ihn nicht ein zweites Mal suchen muss
	 */
	public function ncPathOf(Attachment $attachment, ?File $node): ?string {
		if ($attachment->isLinked()) {
			$owner = (string)$attachment->getFileOwner();
		} else {
			// Ein Beleg aus der app-internen Zeit hat im Nutzerordner keine Datei –
			// der Viewer bekäme einen Pfad ins Leere.
			$node = $this->legacyNode($attachment);
			$owner = $this->storageUser();
		}
		if ($node === null) {
			return null;
		}
		$path = $this->userFolder($owner)->getRelativePath($node->getPath());
		return $path === null ? null : '/' . ltrim($path, '/');
	}

	/**
	 * Pfad der Datei relativ zum Nutzer-Home (ohne führenden Slash) – unter
	 * der aktuellen Ablage oder, für den Backfill, unter einer früheren.
	 */
	public function getNcFilePath(int $id, int $journalId, string $fileName, ?string $basePath = null): string {
		return $this->journalFolderPath($journalId, $basePath) . '/' . $this->ncFileName($id, $fileName);
	}

	private function ncFileName(int $id, string $fileName): string {
		return $id . '_' . preg_replace('/[^\w.\-]/', '_', $fileName);
	}

	/**
	 * Die Beleg-Datei unter einem Namen im Nextcloud-Dateibaum.
	 *
	 * Folder::get() liefert einen Node – das kann auch ein Ordner sein. Nur eine
	 * File hat getContent()/putContent(). Liegt an der Stelle etwas anderes, ist
	 * die Ablage nicht so aufgebaut, wie diese Klasse sie anlegt; dann lieber
	 * eine verständliche Meldung als ein Aufruf ins Leere.
	 *
	 * @throws \RuntimeException wenn dort keine Datei liegt
	 */
	private function ncFile(Folder $folder, string $name): File {
		$node = $folder->get($name);
		if (!$node instanceof File) {
			throw new UserFacingException($this->l10n->t('In der Belegablage liegt unter "%s" keine Datei.', [$name]));
		}
		return $node;
	}

	// --- Schreiben ----------------------------------------------------------

	/**
	 * Legt den Inhalt eines eben angelegten Belegs ab. Im Wächter-Ordner wird
	 * der Beleg dabei zum Verweis auf die neue Datei und aktualisiert.
	 *
	 * @param int $year Jahr des Buchungsdatums, bestimmt den Jahresordner im Wächter-Ordner
	 */
	public function store(Attachment $attachment, int $year, string $content): Attachment {
		if (!$this->isWatchMode()) {
			$this->putFile($attachment->getId(), $attachment->getJournalId(), $attachment->getFileName(), $content);
			return $attachment;
		}
		$file = $this->putWatchFile($year, $attachment->getFileName(), $content);
		$attachment->setFileName($file->getName());
		$this->attach($attachment, $file);
		return $this->attachmentMapper->update($attachment);
	}

	public function attach(Attachment $attachment, File $file, ?string $owner = null): void {
		$attachment->setFileId($file->getId());
		$attachment->setFileOwner($owner ?? $this->storageUser());
	}

	private function putFile(int $id, int $journalId, string $fileName, string $content): void {
		if ($this->isNcMode()) {
			$folder = $this->getNcFolder($journalId);
			$name = $this->ncFileName($id, $fileName);
			if ($folder->nodeExists($name)) {
				$this->ncFile($folder, $name)->putContent($content);
			} else {
				$folder->newFile($name)->putContent($content);
			}
		} else {
			$this->appDataFolder()->newFile((string)$id)->putContent($content);
		}
	}

	/**
	 * Legt einen Upload im Wächter-Ordner ab, unter <Ordner>/<Jahr>/<Name>.
	 *
	 * Der Jahresordner ist der einzige Ort, den die App dort beschreibt; alles
	 * andere im Ordner ordnet der Nutzer selbst. Der Dateiname bleibt lesbar
	 * (kein ID-Präfix wie in der App-Ablage), bei Namensgleichheit vergibt
	 * Nextcloud den üblichen Zusatz „(2)".
	 *
	 * @throws \RuntimeException wenn der Wächter-Ordner nicht existiert
	 */
	private function putWatchFile(int $year, string $fileName, string $content): File {
		$folder = $this->watchFolder();
		if ($folder === null) {
			throw new UserFacingException($this->l10n->t('Der Wächter-Ordner für Belege existiert nicht. Bitte in den Einstellungen prüfen.'));
		}
		$target = $this->ensureFolder($folder, (string)$year);
		$file = $target->newFile($target->getNonExistingName(SafeFileName::of($fileName, 200)));
		$file->putContent($content);
		return $file;
	}

	/**
	 * Legt eine Datei in einem Unterordner des Wächter-Ordners ab, ohne sie
	 * mit einer Buchung zu verknüpfen (E-Mail-Eingang, #402). Lehnt Nextcloud
	 * den Inhalt ab, etwa der Virenscanner, bleibt keine leere Datei zurück.
	 *
	 * @throws \OCP\Files\InvalidContentException wenn ein Virenscanner den Inhalt ablehnt
	 * @throws \OCP\Files\EntityTooLargeException
	 * @throws \RuntimeException wenn der Wächter-Ordner nicht existiert
	 */
	public function putInWatchFolder(string $subfolder, string $fileName, #[\SensitiveParameter] string $content): File {
		$folder = $this->watchFolder();
		if ($folder === null) {
			throw new UserFacingException($this->l10n->t('Der Wächter-Ordner für Belege existiert nicht. Bitte in den Einstellungen prüfen.'));
		}
		$target = $this->ensureFolder($folder, $subfolder);
		$name = $target->getNonExistingName(SafeFileName::of($fileName, 200));
		try {
			return $target->newFile($name, $content);
		} catch (\Throwable $e) {
			try {
				if ($target->nodeExists($name)) {
					$target->get($name)->delete();
				}
			} catch (\Throwable) {
				// Der eigentliche Fehler zählt.
			}
			throw $e;
		}
	}

	// --- Lesen ----------------------------------------------------------------

	public function contentOf(Attachment $attachment): string {
		return $attachment->isLinked()
			? $this->nodeFor($attachment)->getContent()
			: $this->legacyFile($attachment)->getContent();
	}

	/**
	 * Die Datei eines Belegs ohne Verweis: unter <Ablage>/<BuchungsID>/ im
	 * Nutzer-Home, sonst in der app-internen Ablage. Beide Orte werden nur
	 * gelesen – einen fehlenden Ordner legt das Lesen nicht an, das setzte im
	 * Wächter-Ordner leere Buchungsordner ins Archiv. Der Rückfall auf die
	 * app-interne Ablage hält Belege aus der Zeit vor einem Wechsel der
	 * Ablage lesbar.
	 *
	 * @throws NotFoundException wenn die Datei an keinem der beiden Orte liegt
	 */
	private function legacyFile(Attachment $attachment): File|ISimpleFile {
		return $this->legacyNode($attachment) ?? $this->appDataFolder()->getFile((string)$attachment->getId());
	}

	/** Die Datei eines Belegs ohne Verweis im Nutzerordner – null, wenn sie dort nicht liegt. */
	private function legacyNode(Attachment $attachment): ?File {
		if (!$this->isNcMode()) {
			return null;
		}
		$folder = $this->folderAt($this->storageUser(), $this->journalFolderPath($attachment->getJournalId()));
		if ($folder === null) {
			return null;
		}
		try {
			return $this->ncFile($folder, $this->ncFileName($attachment->getId(), $attachment->getFileName()));
		} catch (NotFoundException) {
			return null;
		}
	}

	/**
	 * Wie {@see contentOf()}, liefert die Datei aber als Lesestrom.
	 *
	 * Für den ZIP-Export der Belege: dort werden potenziell hunderte Dateien zu
	 * je bis zu 20 MB verarbeitet, die nicht alle gleichzeitig in den Speicher
	 * passen müssen.
	 *
	 * Die Ablagen liefern verschiedene Dateiobjekte, und die haben für
	 * dasselbe Anliegen verschiedene Methoden: der Nextcloud-Dateibaum eine
	 * {@see File} mit fopen(), die app-interne Ablage eine
	 * {@see \OCP\Files\SimpleFS\ISimpleFile} mit read(). Deshalb wird der Strom
	 * in jedem Zweig einzeln geholt statt hinterher gemeinsam – ein fopen() auf
	 * der ISimpleFile gibt es nicht und lief bis 0.31.1 in einen
	 * Undefined-Method-Fehler, der den ZIP-Export bei app-interner Ablage jeden
	 * Beleg als "nicht gefunden" melden ließ (Issue #40).
	 *
	 * @return resource
	 */
	public function streamOf(Attachment $attachment) {
		if ($attachment->isLinked()) {
			$stream = $this->nodeFor($attachment)->fopen('r');
		} else {
			$file = $this->legacyFile($attachment);
			$stream = $file instanceof File ? $file->fopen('r') : $file->read();
		}
		if (!is_resource($stream)) {
			throw new UserFacingException($this->l10n->t('Beleg-Datei konnte nicht geöffnet werden.'));
		}
		return $stream;
	}

	// --- Belege von Auslagenanträgen -----------------------------------------

	/**
	 * Legt die Datei eines Auslagenantrags ab, solange noch keine Buchung
	 * existiert. Im Wächter-Ordner wie jeder Upload unter <Ordner>/<Jahr>/
	 * (und die Zeile verweist danach auf die Datei), sonst unter
	 * <Ablage>/reimbursements/<Antrag>/ bzw. in der app-internen Ablage.
	 *
	 * @param int $year Ausgabejahr, bestimmt den Jahresordner im Wächter-Ordner
	 */
	public function storeReimbursementFile(ReimbursementFile $file, int $year, string $content): void {
		if ($this->isWatchMode()) {
			$node = $this->putWatchFile($year, $file->getFileName(), $content);
			$file->setFileName($node->getName());
			$file->setFileId($node->getId());
			$file->setFileOwner($this->storageUser());
			return;
		}
		if ($this->isNcMode()) {
			$folder = $this->ensureFolder($this->userFolder($this->storageUser()), $this->reimbursementFolderPath($file->getReimbursementId()));
			$folder->newFile($this->ncFileName($file->getId(), $file->getFileName()))->putContent($content);
			return;
		}
		$this->reimbursementAppDataFolder()->newFile((string)$file->getId())->putContent($content);
	}

	/** @throws \RuntimeException wenn die Datei nicht (mehr) auffindbar ist */
	public function reimbursementContent(ReimbursementFile $file): string {
		if ($file->getFileId() !== null) {
			$node = $this->reimbursementNode($file);
			if ($node === null) {
				throw new UserFacingException($this->l10n->t('Die Datei zu diesem Beleg wurde nicht gefunden.'));
			}
			return $node->getContent();
		}
		try {
			if ($this->isNcMode()) {
				$path = $this->reimbursementFolderPath($file->getReimbursementId()) . '/' . $this->ncFileName($file->getId(), $file->getFileName());
				$userFolder = $this->userFolder($this->storageUser());
				if ($userFolder->nodeExists($path)) {
					$node = $userFolder->get($path);
					if ($node instanceof File) {
						return $node->getContent();
					}
				}
			}
			// Nicht im Nutzerordner: ein Beleg aus der Zeit vor einem Wechsel der Ablage.
			return $this->reimbursementAppDataFolder()->getFile((string)$file->getId())->getContent();
		} catch (\Throwable) {
			throw new UserFacingException($this->l10n->t('Die Datei zu diesem Beleg wurde nicht gefunden.'));
		}
	}

	/**
	 * Die Datei eines Antrags im Dateibaum – null, wenn sie fehlt. Im
	 * Wächter-Modus zählt nur, was im Wächter-Ordner liegt, wie bei
	 * {@see nodeOrNull()}.
	 */
	public function reimbursementNode(ReimbursementFile $file): ?File {
		if ($file->getFileId() === null) {
			return null;
		}
		try {
			$root = $this->isWatchMode() ? $this->watchFolder() : $this->userFolder((string)$file->getFileOwner());
			$node = $root?->getFirstNodeById($file->getFileId());
		} catch (\Throwable) {
			return null;
		}
		return $node instanceof File ? $node : null;
	}

	/**
	 * Entfernt die Datei eines Antrags, erst nach dem Commit (siehe
	 * {@see deleteOne()}). Anders als bei Buchungsbelegen wird auch im
	 * Wächter-Ordner gelöscht: die Datei ist von einem Mitglied eben erst
	 * hochgeladen worden und gehört noch zu keiner Buchung.
	 */
	public function deleteReimbursementFile(ReimbursementFile $file): void {
		$node = $file->getFileId() !== null ? $this->reimbursementNode($file) : null;
		$this->transaction->afterCommit(fn () => $this->purgeReimbursementFile($file, $node));
	}

	/**
	 * Entfernt die Datei sofort. Für den Fall, dass ein Vorgang zurückgerollt
	 * wurde und die eben abgelegte Datei übrig ist ({@see
	 * TransactionRunner::afterRollback()}).
	 */
	public function purgeReimbursementFile(ReimbursementFile $file, ?File $node = null): void {
		try {
			$node ??= $file->getFileId() !== null ? $this->reimbursementNode($file) : null;
			if ($node !== null) {
				$node->delete();
				return;
			}
			if ($this->isNcMode()) {
				$userFolder = $this->userFolder($this->storageUser());
				$path = $this->reimbursementFolderPath($file->getReimbursementId()) . '/' . $this->ncFileName($file->getId(), $file->getFileName());
				if ($userFolder->nodeExists($path)) {
					$userFolder->get($path)->delete();
					return;
				}
			}
			$this->reimbursementAppDataFolder()->getFile((string)$file->getId())->delete();
		} catch (\Throwable) {
			// Datei schon weg – ignorieren.
		}
	}

	/**
	 * Hängt die Datei eines Antrags an die Buchung der Auszahlung. Im
	 * Wächter-Ordner bleibt die Datei liegen und wird nur verknüpft; in den
	 * anderen Ablagen wandert der Inhalt in die Struktur der Buchung.
	 *
	 * @param Attachment $attachment der schon angelegte Beleg-Eintrag (mit ID)
	 */
	public function moveReimbursementFileToJournal(ReimbursementFile $file, Attachment $attachment): void {
		if ($file->getFileId() !== null) {
			$attachment->setFileId($file->getFileId());
			$attachment->setFileOwner($file->getFileOwner());
			return;
		}
		$this->putFile($attachment->getId(), $attachment->getJournalId(), $attachment->getFileName(), $this->reimbursementContent($file));
		$this->deleteReimbursementFile($file);
	}

	/**
	 * Entfernt beim Zurücksetzen die Dateien der Auslagenanträge, die die App
	 * selbst abgelegt hat. Im Wächter-Ordner (Dateien mit Verweis) wird nichts
	 * gelöscht: der ist das Archiv, wie bei {@see deleteAllFiles()}.
	 *
	 * @param list<ReimbursementFile> $files
	 */
	public function deleteAllReimbursementFiles(array $files): void {
		foreach ($files as $file) {
			if ($file->getFileId() === null) {
				$this->purgeReimbursementFile($file);
			}
		}
	}

	private function reimbursementFolderPath(int $reimbursementId): string {
		return $this->storagePath() . '/reimbursements/' . $reimbursementId;
	}

	private function reimbursementAppDataFolder() {
		try {
			return $this->appData->getFolder('reimbursements');
		} catch (\OCP\Files\NotFoundException) {
			return $this->appData->newFolder('reimbursements');
		}
	}

	// --- Löschen --------------------------------------------------------------

	/**
	 * Löscht alle Anhänge (DB-Zeilen und Dateien) eines Buchungssatzes.
	 * Muss von jedem Pfad aufgerufen werden, der Buchungssätze löscht,
	 * damit keine verwaisten Belege zurückbleiben.
	 *
	 * Die Datei selbst wird erst nach dem Commit entfernt: Wird die umgebende
	 * Transaktion zurückgerollt, ist der Buchungssatz samt Beleg-Datensatz
	 * wieder da – die Datei wäre andernfalls schon weg und nicht
	 * wiederherstellbar (siehe TransactionRunner::afterCommit()).
	 */
	public function deleteForJournal(int $journalId): void {
		foreach ($this->attachmentMapper->findAllByJournal($journalId) as $attachment) {
			$this->deleteOne($attachment);
		}
	}

	/**
	 * Löscht einen einzelnen Beleg – Datensatz und Datei, in dieser Reihenfolge.
	 *
	 * Der einzige richtige Weg, einen Beleg loszuwerden, auch außerhalb einer
	 * Transaktion: {@see TransactionRunner::afterCommit()} führt die Aufgabe
	 * dann sofort aus, aber eben erst nachdem der Datensatz weg ist. Wer die
	 * Datei zuerst löscht, hat bei einem Fehler auf der Datenbankseite einen
	 * Beleg-Datensatz ohne Datei – und die ist nicht wiederherstellbar.
	 *
	 * @return bool ob die Datei stehen geblieben ist ({@see keepsFile()})
	 */
	public function deleteOne(Attachment $attachment): bool {
		$id = $attachment->getId();
		$journalId = $attachment->getJournalId();
		$fileName = $attachment->getFileName();
		$keep = $this->keepsFile($attachment);
		$this->attachmentMapper->delete($attachment);
		if (!$keep) {
			$this->transaction->afterCommit(function () use ($id, $journalId, $fileName): void {
				$this->deleteFile($id, $journalId, $fileName);
			});
		}
		return $keep;
	}

	private function deleteFile(int $id, int $journalId, string $fileName): void {
		try {
			if ($this->isNcMode()) {
				$userFolder = $this->userFolder($this->storageUser());
				$path = $this->getNcFilePath($id, $journalId, $fileName);
				if ($userFolder->nodeExists($path)) {
					$userFolder->get($path)->delete();
					return;
				}
			}
			// Nicht im Nutzerordner: ein Beleg aus der app-internen Zeit, siehe legacyFile().
			$this->appData->getFolder('attachments')->getFile((string)$id)->delete();
		} catch (\Throwable) {
			// Datei schon weg – ignorieren.
		}
	}

	/**
	 * Entfernt beim Zurücksetzen die Dateien der übergebenen Anhänge.
	 *
	 * Bewusst dateiweise statt den Ablageordner rekursiv zu löschen: der Ordner
	 * liegt im Home eines echten Nextcloud-Nutzers und kann – gerade wenn der
	 * Pfad einmal falsch konfiguriert war – auch fremde Dateien enthalten, die
	 * ein Reset der Buchhaltung nicht mitnehmen darf. Im appdata-Modus gehört
	 * der Ordner ausschließlich dieser App, dort wird er weiterhin als Ganzes
	 * entfernt. Im Wächter-Ordner wird nichts gelöscht: der ist das Archiv.
	 *
	 * @param array<int, \OCA\Vereinsbuchhaltung\Db\Attachment> $attachments
	 */
	public function deleteAllFiles(array $attachments): void {
		if ($this->isWatchMode()) {
			return;
		}
		if (!$this->isNcMode()) {
			try {
				$this->appData->getFolder('attachments')->delete();
			} catch (\Throwable) {
				// Ordner existiert nicht – kein Fehler.
			}
			return;
		}

		$own = array_filter($attachments, static fn (Attachment $a): bool => !$a->isLinked());
		foreach ($own as $attachment) {
			$this->deleteFile($attachment->getId(), $attachment->getJournalId(), $attachment->getFileName());
		}
		$this->removeEmptyJournalFolders($own);
	}

	/**
	 * Räumt die je Buchung angelegten Unterordner ab, sofern sie nach dem
	 * Löschen der Belege leer sind. Der Ablage-Wurzelordner selbst bleibt
	 * stehen – ihn hat die Nutzerin bewusst angelegt.
	 *
	 * @param array<int, \OCA\Vereinsbuchhaltung\Db\Attachment> $attachments
	 */
	private function removeEmptyJournalFolders(array $attachments): void {
		$journalIds = [];
		foreach ($attachments as $attachment) {
			$journalIds[$attachment->getJournalId()] = true;
		}
		try {
			$userFolder = $this->userFolder($this->storageUser());
		} catch (\Throwable) {
			return;
		}
		foreach (array_keys($journalIds) as $journalId) {
			try {
				$path = $this->journalFolderPath($journalId);
				if (!$userFolder->nodeExists($path)) {
					continue;
				}
				$node = $userFolder->get($path);
				if ($node instanceof Folder && $node->getDirectoryListing() === []) {
					$node->delete();
				}
			} catch (\Throwable) {
				// Ordner schon weg oder nicht löschbar – kein Grund abzubrechen.
			}
		}
	}
}
