<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\AiSuggestion;

/** KI-Kontovorschläge sind ausgeschaltet, oder Nextcloud hat keinen Anbieter dafür. */
class AiUnavailableException extends \RuntimeException {
}
