<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Exception;

/**
 * Das Buch hat die Höchstzahl offener Buchungsvorschläge erreicht (#321).
 */
final class ProposalLimitException extends \RuntimeException {
}
