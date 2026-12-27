<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\AiSuggestion;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Freigabe der KI-Kontovorschläge (Issue #5), ab Werk aus. Einschalten verlangt
 * die Bestätigung des Datenschutzhinweises; wer sie wann gab, steht dabei.
 *
 * Alles in einem Wert, der an der Instanz hängt und nicht in die Sicherung
 * gehört (BackupSchema::excludedConfigKeys()): im Ziel eines Umzugs kann ein
 * anderer, externer KI-Anbieter eingerichtet sein.
 */
class AiSuggestionSettings {

	public const KEY = 'ai_suggestions_consent';

	public function __construct(
		private IAppConfig $config,
	) {
	}

	public function isEnabled(): bool {
		return $this->consent() !== null;
	}

	/** @return array{by: string, at: string}|null null = ausgeschaltet */
	public function consent(): ?array {
		$stored = json_decode($this->config->getValueString(Application::APP_ID, self::KEY, ''), true);
		if (!is_array($stored) || !is_string($stored['by'] ?? null) || !is_string($stored['at'] ?? null)) {
			return null;
		}
		return ['by' => $stored['by'], 'at' => $stored['at']];
	}

	public function enable(string $uid, \DateTimeInterface $at): void {
		$this->config->setValueString(Application::APP_ID, self::KEY, (string)json_encode([
			'by' => $uid,
			'at' => $at->format(\DateTimeInterface::ATOM),
		]));
	}

	public function disable(): void {
		$this->config->deleteKey(Application::APP_ID, self::KEY);
	}
}
