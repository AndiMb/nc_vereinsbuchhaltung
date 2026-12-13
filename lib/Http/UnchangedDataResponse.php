<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Http;

use OCP\AppFramework\Http\DataResponse;

/**
 * Antwort auf einen Schreibaufruf, der nichts geändert hat – etwa eine
 * unveränderte erneute Lieferung eines Buchungsvorschlags (#321). Die
 * {@see \OCA\Vereinsbuchhaltung\Middleware\RevisionMiddleware} erhöht den
 * Änderungsstand dann nicht; sonst lüden alle anderen offenen Browser bei
 * jeder Wiederholung der liefernden App ihre Ansicht neu.
 *
 * Für den Client ist sie eine gewöhnliche DataResponse (auch im OCS-Umschlag).
 */
class UnchangedDataResponse extends DataResponse {
}
