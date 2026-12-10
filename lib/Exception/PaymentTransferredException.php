<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Exception;

/**
 * Die Zahlung einer stornierten Rechnung gleicht inzwischen eine andere
 * Rechnung aus (Issue #398) und lässt sich deshalb nicht zurücknehmen, solange
 * die Übernahme dort besteht.
 *
 * Geworfen wird tief im Zahlungsbuch, auch wenn jemand nur eine Buchung löscht
 * oder eine Zuordnung im Kontoauszug löst. Die PermissionMiddleware antwortet
 * darauf überall mit 409 und der Meldung, statt mit einem Serverfehler.
 */
class PaymentTransferredException extends UserFacingException {
}
