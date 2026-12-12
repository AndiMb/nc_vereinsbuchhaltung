<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\ReceiptIndexMapper;
use OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService;
use OCP\DB\Exception as DbException;
use Psr\Log\LoggerInterface;

/**
 * Hält den Belegindex (Tabelle vbh_receipt_index) aktuell: liest neue und
 * geänderte Dateien des Wächter-Ordners mit dem {@see ReceiptReader}, in
 * Häppchen mit Datei- und Zeitlimit, und räumt verschwundene Dateien ab.
 */
class ReceiptIndexService {
	public const REQUEST_MAX_FILES = 5;
	public const REQUEST_MAX_SECONDS = 0.5;
	public const JOB_MAX_FILES = 300;
	public const JOB_MAX_SECONDS = 60.0;
	/** So jung ist ein Platzhalter, solange ein anderer Lauf die Datei noch lesen kann (Zeitlimit des Lesers plus Puffer). */
	public const PLACEHOLDER_FRESH_SECONDS = ReceiptReader::MAX_READ_SECONDS + 5;
	/** So lange wartet ensure() höchstens auf einen fremden Lesevorgang. */
	public const ENSURE_WAIT_SECONDS = 8.0;
	/** Abstand, in dem ensure() währenddessen die Zeile neu liest. */
	public const ENSURE_POLL_SECONDS = 0.25;

	/** @var \Closure(): float */
	private \Closure $clock;

	/** @var \Closure(float): void */
	private \Closure $sleep;

	/**
	 * @param ?\Closure(): float $clock Sekunden, für Tests; sonst microtime(true)
	 * @param ?\Closure(float): void $sleep wartet die übergebenen Sekunden, für Tests; sonst usleep()
	 */
	public function __construct(
		private ReceiptIndexMapper $mapper,
		private ReceiptReader $reader,
		private AttachmentWatchFolderService $watchFolder,
		private ?LoggerInterface $logger = null,
		?\Closure $clock = null,
		?\Closure $sleep = null,
	) {
		$this->clock = $clock ?? static fn (): float => microtime(true);
		$this->sleep = $sleep ?? static function (float $seconds): void {
			usleep((int)round($seconds * 1_000_000));
		};
	}

	/**
	 * @param list<array{fileId:int, name:string, size:int, mtime:int, mime:string}> $scanFiles
	 * @param bool $complete false, wenn der Scan gekappt war: dann fehlende Dateien nicht als verschwunden behandeln
	 * @return array{indexed:int, pending:int} gelesene Dateien dieses Laufs, noch ungelesene
	 */
	public function refresh(array $scanFiles, int $maxFiles, float $maxSeconds, bool $complete = true): array {
		$start = ($this->clock)();
		$known = $this->mapper->findAll();

		$present = [];
		foreach ($scanFiles as $file) {
			$present[$file['fileId']] = true;
		}
		$gone = $complete ? array_values(array_diff(array_keys($known), array_keys($present))) : [];
		if ($gone !== []) {
			$this->mapper->deleteByFileIds($gone);
		}

		$indexed = 0;
		$pending = 0;
		foreach ($scanFiles as $file) {
			$id = $file['fileId'];
			$row = $known[$id] ?? null;
			if ($row !== null
				&& $row['size'] === $file['size']
				&& $row['mtime'] === $file['mtime']
				&& $row['version'] === ReceiptReader::VERSION) {
				continue;
			}
			if ($indexed >= $maxFiles || ($this->clock)() - $start >= $maxSeconds) {
				$pending++;
				continue;
			}
			$this->store($file);
			$indexed++;
		}

		return ['indexed' => $indexed, 'pending' => $pending];
	}

	/**
	 * Liefert die Merkmale einer einzelnen Datei: aus dem Index, solange die Zeile
	 * gültig ist, sonst frisch gelesen (mit Platzhalter vorab, wie in refresh()).
	 *
	 * Steht für die Datei ein Platzhalter (nur Dateiname, „unreadable“), gibt es
	 * zwei Fälle: Ist er jünger als das Zeitlimit des Lesers, liest ein anderer
	 * Lauf die Datei gerade (etwa die Belegvorschläge beim Laden der Übersicht)
	 * – dann wartet ensure() bis ENSURE_WAIT_SECONDS auf dessen Ergebnis, statt
	 * den Platzhalter als „nicht lesbar“ zu nehmen. Ist er älter, kann kein Lauf
	 * mehr lesen: Der Prozess ist am Beleg gestorben (Zeitlimit, Speicher), und
	 * der Platzhalter ist der Absturzschutz – er gilt, die Datei wird nicht noch
	 * einmal geöffnet. Bleibt ein junger Platzhalter über die Wartezeit stehen,
	 * gilt er ebenso. refresh() wartet nie.
	 *
	 * @param array{fileId:int, name:string, size:int, mtime:int, mime:string} $file
	 */
	public function ensure(array $file): ReceiptFacts {
		$row = $this->mapper->find($file['fileId']);
		$deadline = ($this->clock)() + self::ENSURE_WAIT_SECONDS;
		while ($row !== null && $this->isForeignReadInProgress($row, $file) && ($this->clock)() < $deadline) {
			($this->sleep)(self::ENSURE_POLL_SECONDS);
			$row = $this->mapper->find($file['fileId']);
		}
		if ($row !== null && self::isValid($row, $file)) {
			return $row['facts'];
		}
		// Bei einem überlappenden Lauf hat dieser bereits Platzhalter oder Ergebnis abgelegt.
		return $this->store($file) ?? $this->mapper->find($file['fileId'])['facts'] ?? ReceiptReader::nameOnly($file['name']);
	}

	/**
	 * @param array{size:int, mtime:int, version:int, indexedAt?:?int, facts: ReceiptFacts} $row
	 * @param array{fileId:int, name:string, size:int, mtime:int, mime:string} $file
	 */
	private static function isValid(array $row, array $file): bool {
		return $row['size'] === $file['size']
			&& $row['mtime'] === $file['mtime']
			&& $row['version'] === ReceiptReader::VERSION;
	}

	/**
	 * Gültiger, junger Platzhalter: ein anderer Lauf liest die Datei gerade.
	 *
	 * @param array{size:int, mtime:int, version:int, indexedAt?:?int, facts: ReceiptFacts} $row
	 * @param array{fileId:int, name:string, size:int, mtime:int, mime:string} $file
	 */
	private function isForeignReadInProgress(array $row, array $file): bool {
		$indexedAt = $row['indexedAt'] ?? null;
		return self::isValid($row, $file)
			&& $row['facts']->source === ReceiptFacts::SOURCE_NAME
			&& $row['facts']->status === ReceiptFacts::STATUS_UNREADABLE
			&& $indexedAt !== null
			&& ($this->clock)() - $indexedAt < self::PLACEHOLDER_FRESH_SECONDS;
	}

	/**
	 * Platzhalter speichern, lesen, Ergebnis speichern.
	 *
	 * @param array{fileId:int, name:string, size:int, mtime:int, mime:string} $file
	 * @return ?ReceiptFacts null, wenn ein überlappender Lauf schneller war
	 */
	private function store(array $file): ?ReceiptFacts {
		$id = $file['fileId'];
		try {
			// Zuerst ein Platzhalter: ein Absturz beim Lesen (Speicher, Zeitlimit) lässt sich nicht
			// abfangen und würde sonst in jeder Anfrage dieselbe Datei erneut zu Fall bringen.
			$this->mapper->save($id, $file['size'], $file['mtime'], ReceiptReader::VERSION, ReceiptReader::nameOnly($file['name']));
			$facts = $this->readFile($file);
			$this->mapper->save($id, $file['size'], $file['mtime'], ReceiptReader::VERSION, $facts);
			return $facts;
		} catch (DbException $e) {
			// Ein überlappender Lauf war schneller: die Zeile steht schon.
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			return null;
		}
	}

	/** @return array<int, ReceiptFacts> nach Datei-ID */
	public function entries(): array {
		return array_map(static fn (array $row): ReceiptFacts => $row['facts'], $this->mapper->findAll());
	}

	/** @param array{fileId:int, name:string, size:int, mtime:int, mime:string} $file */
	private function readFile(array $file): ReceiptFacts {
		try {
			return $this->reader->read(
				$file['name'],
				$file['mime'],
				$file['size'],
				fn (): string => $this->watchFolder->fileInFolder($file['fileId'])->getContent(),
			);
		} catch (\Throwable $e) {
			// Datei zwischen Scan und Lesen verschwunden o. Ä.: als unlesbar
			// vermerken, damit sie nicht in jedem Lauf erneut versucht wird.
			$this->logger?->debug('Beleg {file} nicht indexierbar: {message}', [
				'app' => Application::APP_ID,
				'file' => $file['name'],
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
			return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, ReceiptFacts::STATUS_UNREADABLE);
		}
	}
}
