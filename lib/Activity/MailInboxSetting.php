<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Activity;

use OCP\Activity\ActivitySettings;
use OCP\IL10N;

/**
 * Meldungen des E-Mail-Eingangs (#402) in den persönlichen
 * Benachrichtigungseinstellungen. Push ist voreingestellt, E-Mail wählt, wer
 * sie haben möchte.
 */
class MailInboxSetting extends ActivitySettings {

	public const TYPE = 'vereinsbuchhaltung_mail_inbox';

	public function __construct(
		private IL10N $l10n,
	) {
	}

	public function getIdentifier(): string {
		return self::TYPE;
	}

	public function getGroupIdentifier(): string {
		return 'vereinsbuchhaltung';
	}

	public function getGroupName(): string {
		return $this->l10n->t('Vereinsbuchhaltung');
	}

	public function getName(): string {
		return $this->l10n->t('Neue Belege aus dem E-Mail-Eingang (für Buchhalter und Verwalter)');
	}

	public function getPriority(): int {
		return 51;
	}

	public function canChangeMail(): bool {
		return true;
	}

	public function isDefaultEnabledMail(): bool {
		return false;
	}

	public function canChangeNotification(): bool {
		return true;
	}

	public function isDefaultEnabledNotification(): bool {
		return true;
	}
}
