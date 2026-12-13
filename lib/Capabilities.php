<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung;

use OCP\Capabilities\ICapability;

/**
 * Meldet anderen Apps die Schnittstelle für Buchungsvorschläge (#321, Spec §5).
 *
 * Bewusst ICapability und nicht IPublicCapability: sichtbar nur für angemeldete
 * Benutzer. Ob jemand die Schnittstelle auch benutzen darf, entscheidet erst die
 * Rolle beim Aufruf; die Capability selbst enthält keine Buchdaten.
 */
class Capabilities implements ICapability {

	public const API_VERSION = 1;
	public const ENDPOINT = '/ocs/v2.php/apps/vereinsbuchhaltung/api/v1';

	/**
	 * @return array{vereinsbuchhaltung: array{proposals: array{apiVersion: int, endpoint: string}}}
	 */
	public function getCapabilities(): array {
		return [
			'vereinsbuchhaltung' => [
				'proposals' => [
					'apiVersion' => self::API_VERSION,
					'endpoint' => self::ENDPOINT,
				],
			],
		];
	}
}
