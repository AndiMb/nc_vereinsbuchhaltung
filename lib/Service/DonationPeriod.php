<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

/**
 * Zeiträume einer regelmäßigen Spende (#406). Anders als beim Beitrag zählen
 * sie nicht im Raster des Beitragsjahrs, sondern ab dem Beginn der Spende: wer
 * ab 1. Dezember jährlich spendet, wird nicht schon am 1. Januar wieder
 * belastet. Soll die Spende mit dem Beitrag zusammen eingezogen werden, beginnt
 * sie an dessen Termin.
 */
final class DonationPeriod {

	/**
	 * @param string|null $begin Beginn der Spende; sein Tag gilt auch nach einem kurzen Monat weiter (31.01. → 28.02. → 31.03.)
	 * @return array{0:string, 1:string} [Beginn, Ende], beide inklusive
	 */
	public static function from(string $start, int $months, ?string $begin = null): array {
		$next = new \DateTimeImmutable(self::addMonths(substr($start, 0, 8) . substr($begin ?? $start, 8, 2), $months));
		return [$start, $next->modify('-1 day')->format('Y-m-d')];
	}

	/** Derselbe Tag `$months` Monate später, höchstens der letzte des Monats (31.01. → 28.02.). */
	public static function addMonths(string $date, int $months): string {
		$day = (int)substr($date, 8, 2);
		$first = (new \DateTimeImmutable(substr($date, 0, 7) . '-01'))->modify('+' . $months . ' months');
		return $first->format('Y-m-') . sprintf('%02d', min($day, (int)$first->format('t')));
	}
}
