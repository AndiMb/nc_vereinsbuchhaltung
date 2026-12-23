<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Pdf;

/** Ein PDF braucht mehr Zeit oder Speicher, als {@see BoundedPdf} erlaubt. */
class PdfLimitException extends \RuntimeException {
}
