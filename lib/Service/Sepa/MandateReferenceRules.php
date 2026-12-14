<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Sepa;

/**
 * Regeln für eine Mandatsreferenz (MndtId, Issue #451).
 *
 * pain.008 erlaubt höchstens 35 Zeichen aus dem SEPA-Zeichensatz; die
 * Deutsche Kreditwirtschaft schließt für die Mandatsreferenz zusätzlich das
 * Leerzeichen aus. Ein „/“ ist erlaubt, aber nicht am Anfang oder Ende und
 * nicht doppelt. Eine Referenz außerhalb dieser Regeln kann die Bank die ganze
 * Einreichungsdatei abweisen lassen – deshalb wird sie schon bei der Eingabe
 * abgelehnt statt still umgeschrieben: die Referenz steht auf dem
 * unterschriebenen Mandat und muss genau so in der Datei ankommen.
 */
final class MandateReferenceRules {

	public const MAX_LENGTH = SepaText::MAX_ID;

	private const ALLOWED = "/^[A-Za-z0-9'():?,\\-+.\\/]+$/";

	/** Erfüllt die Referenz alle Regeln? */
	public static function isValid(string $reference): bool {
		return $reference !== ''
			&& strlen($reference) <= self::MAX_LENGTH
			&& preg_match(self::ALLOWED, $reference) === 1
			&& !str_starts_with($reference, '/')
			&& !str_ends_with($reference, '/')
			&& !str_contains($reference, '//');
	}

	/**
	 * Taugt der Text als Präfix einer erzeugten Referenz `<Präfix>-<Nr.>`? Leer
	 * ist erlaubt (dann gilt das Standard-Präfix).
	 */
	public static function isValidPrefix(string $prefix): bool {
		return $prefix === '' || self::isValid($prefix . '-1');
	}
}
