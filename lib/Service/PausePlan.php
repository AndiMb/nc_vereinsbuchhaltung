<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\MemberPause;

/**
 * Die Beitragspausen eines Mitglieds aus Sicht der Forderungserzeugung
 * ({@see ClaimGenerationService}). Eine Pause teilt den Zeitraum, in dem sie
 * liegt: der Beitrag vor der Pause endet am Tag davor, der danach beginnt mit
 * dem ersten Monat nach der Pause. Für die Pause selbst entsteht nichts – so
 * bleibt bei einer Pause ohne Ende offen, was später noch zu berechnen ist,
 * auch beim jährlichen Turnus.
 */
final class PausePlan {

	/** @param list<MemberPause> $pauses */
	public function __construct(
		private array $pauses = [],
	) {
	}

	public function isEmpty(): bool {
		return $this->pauses === [];
	}

	public function isPaused(string $day): bool {
		foreach ($this->pauses as $pause) {
			if ($pause->covers($day)) {
				return true;
			}
		}
		return false;
	}

	/** Der erste Tag ab `$day` ohne Pause; null, wenn eine Pause ohne Ende läuft. */
	public function firstUnpausedDay(string $day): ?string {
		do {
			$moved = false;
			foreach ($this->pauses as $pause) {
				if (!$pause->covers($day)) {
					continue;
				}
				$resume = $pause->resumeDay();
				if ($resume === null) {
					return null;
				}
				$day = $resume;
				$moved = true;
			}
		} while ($moved);
		return $day;
	}

	/** Letzter Tag ab `$from` vor der nächsten Pause, spätestens `$end`. */
	public function lastUnpausedDay(string $from, string $end): string {
		$pauseStart = $this->nextPauseStart($from, $end);
		return $pauseStart !== null ? PeriodRule::previousDay($pauseStart) : $end;
	}

	/** Beginnt oder endet der Zeitraum `$from`–`$to` wegen einer Pause mitten in `$naturalStart`–`$naturalEnd`? */
	public function cuts(string $from, string $to, string $naturalStart, string $naturalEnd): bool {
		return ($from > $naturalStart && $this->isBoundary($from))
			|| ($to < $naturalEnd && $this->startsOn(PeriodRule::nextDay($to)));
	}

	/** Beginn der ersten Pause, die nach `$from` und bis einschließlich `$to` anfängt. */
	public function nextPauseStart(string $from, string $to): ?string {
		$first = null;
		foreach ($this->pauses as $pause) {
			$start = $pause->firstDay();
			if (!$pause->isWithdrawn() && $start > $from && $start <= $to && ($first === null || $start < $first)) {
				$first = $start;
			}
		}
		return $first;
	}

	/**
	 * Setzt an diesem Tag eine Pause ein, auch eine inzwischen zurückgenommene?
	 * Ein Beitrag, der am Tag davor endet, kann ihretwegen gekürzt sein.
	 */
	public function startsOn(string $day): bool {
		foreach ($this->pauses as $pause) {
			if ($pause->firstDay() === $day) {
				return true;
			}
		}
		return false;
	}

	/** Beginnt der Beitrag an diesem Tag wegen einer Pause neu (danach oder nach einer zurückgenommenen)? */
	public function isBoundary(string $day): bool {
		if ($this->startsOn($day)) {
			return true;
		}
		foreach ($this->pauses as $pause) {
			if (!$pause->isWithdrawn() && $pause->resumeDay() === $day) {
				return true;
			}
		}
		return false;
	}
}
