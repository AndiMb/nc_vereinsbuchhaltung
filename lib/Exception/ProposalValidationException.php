<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Exception;

/**
 * Ein Feld eines Buchungsvorschlags ist ungültig (#321). `field` nennt das
 * Feld mit dem API-Namen; die Meldung kommt ohne Feldnamen, der Controller
 * stellt ihn voran.
 */
final class ProposalValidationException extends \InvalidArgumentException {
	public function __construct(
		public readonly string $field,
		string $message,
	) {
		parent::__construct($message);
	}
}
