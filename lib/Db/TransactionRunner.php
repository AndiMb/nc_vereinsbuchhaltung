<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\DB\Exception as DbException;
use OCP\IDBConnection;

/**
 * Klammert mehrstufige Schreibvorgänge in eine Datenbank-Transaktion.
 *
 * Hintergrund: ein Buchungssatz besteht immer aus mindestens drei Statements
 * (Kopf + Soll-Zeile + Haben-Zeile). Ohne Transaktion hinterlässt ein Abbruch
 * dazwischen – Timeout, Verbindungsabriss, Exception – einen Kopf ohne Zeilen
 * oder eine einseitige Buchung. Damit wäre die zentrale Invariante der
 * doppelten Buchführung (Soll = Haben) dauerhaft verletzt, ohne dass es
 * jemandem auffällt.
 *
 * Verschachtelung: die Datenbanken hinter Nextcloud behandeln geschachtelte
 * BEGIN/COMMIT unterschiedlich (SQLite kennt sie gar nicht). Deshalb zählt
 * diese Klasse die Tiefe selbst mit und öffnet/schließt nur auf der äußersten
 * Ebene eine echte Transaktion. Ein Import darf dadurch gefahrlos
 * {@see \OCA\Vereinsbuchhaltung\Service\JournalService::createBooking()}
 * aufrufen, obwohl beide für sich transaktional sind.
 */
class TransactionRunner {

	private int $depth = 0;

	/** @var list<callable():void> Aufgaben, die erst nach dem Commit laufen dürfen */
	private array $afterCommit = [];

	/** @var list<callable():void> Aufgaben, die nach einem Rollback laufen müssen */
	private array $afterRollback = [];

	/** Fortlaufende Nummer für Sicherungspunkte, siehe {@see runIsolated()}. */
	private int $savepoints = 0;

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/** Läuft gerade eine von dieser Klasse geöffnete Transaktion? */
	public function isActive(): bool {
		return $this->depth > 0;
	}

	/**
	 * Verschiebt eine Aufgabe hinter den Commit der äußersten Transaktion.
	 *
	 * Gedacht für Wirkungen außerhalb der Datenbank – konkret das Löschen von
	 * Beleg-Dateien. Ein Rollback macht Datenbankänderungen rückgängig, eine
	 * bereits gelöschte Datei aber nicht: der Buchungssatz wäre wieder da, sein
	 * Beleg jedoch unwiederbringlich weg. Deshalb wird erst gelöscht, wenn
	 * feststeht, dass die Datensätze tatsächlich verschwunden sind.
	 *
	 * Läuft gerade keine Transaktion, wird sofort ausgeführt.
	 *
	 * @param callable():void $fn
	 */
	public function afterCommit(callable $fn): void {
		if ($this->depth === 0) {
			$fn();
			return;
		}
		$this->afterCommit[] = $fn;
	}

	/**
	 * Meldet eine Aufgabe an, die nach einem Rollback laufen muss.
	 *
	 * Das Gegenstück zu {@see afterCommit()}, und aus demselben Grund nötig:
	 * ein Rollback macht nur die Datenbank rückgängig. Wer Datenbankinhalte im
	 * Speicher zwischenhält – der PeriodService seine Zeiträume –, hält danach
	 * einen Stand, den es nicht mehr gibt. Meist fällt das nicht auf, weil der
	 * Request ohnehin mit einem Fehler endet; {@see runWithRetry()} setzt den
	 * Vorgang aber fort, und dann rechnete er mit Perioden weiter, die gar
	 * nicht angelegt wurden.
	 *
	 * Läuft gerade keine Transaktion, gibt es nichts zurückzurollen.
	 *
	 * @param callable():void $fn
	 */
	public function afterRollback(callable $fn): void {
		if ($this->depth === 0) {
			return;
		}
		$this->afterRollback[] = $fn;
	}

	/**
	 * Arbeitet die aufgeschobenen Aufgaben ab. Fehler einzelner Aufgaben dürfen
	 * die bereits committete Transaktion nicht nachträglich als gescheitert
	 * erscheinen lassen – die Daten sind ja korrekt geschrieben.
	 */
	private function runAfterCommit(): void {
		$tasks = $this->afterCommit;
		$this->afterCommit = [];
		foreach ($tasks as $task) {
			try {
				$task();
			} catch (\Throwable) {
				// Verwaiste Datei ist ärgerlich, aber kein Grund, den
				// erfolgreichen Vorgang als Fehler zu melden.
			}
		}
	}

	/**
	 * Wie {@see runAfterCommit()}, nur für den Fehlerfall. Auch hier darf ein
	 * Fehler in einer Aufräumaufgabe die eigentliche Ursache nicht verdecken –
	 * die wird gleich danach weitergereicht.
	 */
	private function runAfterRollback(): void {
		$tasks = $this->afterRollback;
		$this->afterRollback = [];
		foreach ($tasks as $task) {
			try {
				$task();
			} catch (\Throwable) {
			}
		}
	}

	/**
	 * Führt $fn in einer Transaktion aus und gibt dessen Rückgabewert weiter.
	 * Bei einer Exception wird zurückgerollt und die Exception weitergereicht.
	 *
	 * @template T
	 * @param callable():T $fn
	 * @return T
	 */
	public function run(callable $fn) {
		if ($this->depth > 0) {
			// Bereits in einer Transaktion: nur mitzählen, kein zweites BEGIN.
			$this->depth++;
			try {
				return $fn();
			} finally {
				$this->depth--;
			}
		}

		$this->db->beginTransaction();
		$this->depth = 1;
		try {
			$result = $fn();
			$this->db->commit();
			$this->afterRollback = [];
		} catch (\Throwable $e) {
			$this->db->rollBack();
			$this->afterCommit = []; // aufgeschobene Aufgaben verwerfen
			$this->runAfterRollback();
			throw $e;
		} finally {
			$this->depth = 0;
		}

		$this->runAfterCommit();
		return $result;
	}

	/**
	 * Führt $fn als abgegrenzten Teilschritt einer laufenden Transaktion aus:
	 * scheitert er, wird NUR er zurückgerollt (Sicherungspunkt), die äußere
	 * Transaktion bleibt brauchbar, und die Exception geht an den Aufrufer.
	 *
	 * Gedacht für „versuch es, sonst eben nicht“ innerhalb eines größeren
	 * Vorgangs – der Kontoauszugsimport ordnet je Zeile automatisch zu und
	 * lässt die Zeile bei einem Fehler offen. Ein bloßes try/catch um einen
	 * verschachtelten {@see run()} reicht dafür nicht: der zählt nur die Tiefe,
	 * und was der Teilschritt vor dem Fehler schon geschrieben hat (Buchungssatz,
	 * Umsatz „zugeordnet“), würde mit dem Rest festgeschrieben – eine halbe
	 * Zuordnung. Auf PostgreSQL wäre nach einem Datenbankfehler zudem die ganze
	 * Transaktion verloren.
	 *
	 * Mit dem Teilschritt verfallen auch seine aufgeschobenen Aufgaben
	 * ({@see afterCommit()}, etwa Protokolleinträge und Dateilöschungen); seine
	 * Rollback-Aufgaben ({@see afterRollback()}) laufen sofort.
	 *
	 * Ohne laufende Transaktion ist es ein gewöhnliches {@see run()}.
	 *
	 * @template T
	 * @param callable():T $fn
	 * @return T
	 */
	public function runIsolated(callable $fn) {
		if ($this->depth === 0) {
			return $this->run($fn);
		}
		// SAVEPOINT / ROLLBACK TO SAVEPOINT / RELEASE SAVEPOINT sind auf SQLite, MariaDB/MySQL
		// und PostgreSQL gleich; IDBConnection bietet dafür keine eigene Methode.
		$name = 'vbh_sp_' . (++$this->savepoints);
		$commitTasks = count($this->afterCommit);
		$rollbackTasks = count($this->afterRollback);
		$this->db->executeStatement('SAVEPOINT ' . $name);
		$this->depth++;
		try {
			$result = $fn();
		} catch (\Throwable $e) {
			$this->db->executeStatement('ROLLBACK TO SAVEPOINT ' . $name);
			$this->db->executeStatement('RELEASE SAVEPOINT ' . $name);
			array_splice($this->afterCommit, $commitTasks);
			foreach (array_splice($this->afterRollback, $rollbackTasks) as $task) {
				try {
					$task();
				} catch (\Throwable) {
					// Wie in runAfterRollback(): die eigentliche Ursache geht vor.
				}
			}
			throw $e;
		} finally {
			$this->depth--;
		}
		$this->db->executeStatement('RELEASE SAVEPOINT ' . $name);
		return $result;
	}

	/**
	 * Wie {@see run()}, wiederholt den Vorgang aber, wenn er an einem
	 * Unique-Index scheitert. Genutzt für die Vergabe der Buchungsnummer: zwei
	 * gleichzeitige Buchungen können dieselbe freie Nummer ermitteln: eine
	 * gewinnt, die andere läuft mit neu ermittelter Nummer erneut.
	 *
	 * Bewusst nur auf der äußersten Ebene sinnvoll – innerhalb einer laufenden
	 * Transaktion ist nach einem Constraint-Fehler auf PostgreSQL ohnehin die
	 * ganze Transaktion verloren. Die Aufrufer prüfen das per {@see isActive()}.
	 *
	 * @template T
	 * @param callable():T $fn
	 * @return T
	 */
	public function runWithRetry(callable $fn, int $maxAttempts = 5) {
		for ($attempt = 1; ; $attempt++) {
			try {
				return $this->run($fn);
			} catch (DbException $e) {
				$isDuplicate = $e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION;
				if (!$isDuplicate || $attempt >= $maxAttempts) {
					throw $e;
				}
			}
		}
	}
}
