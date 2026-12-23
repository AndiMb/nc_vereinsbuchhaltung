<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Vorlage und Einstellungen der Vorabinfo (#405): Anrede (Du/Sie), Betreff und
 * Text mit Platzhaltern, dazu ob Mails an dasselbe Konto gebündelt werden und
 * bis wann vor dem Einzug Änderungen gemeldet werden sollen.
 *
 * Eine Beitragsgruppe kann Anrede und Text abweichend festlegen
 * ({@see forGroups()}). Ohne eigenen Text gilt der Standardtext der App in der
 * gewählten Anrede, ohne gewählte Anrede die Sprache des Empfängers
 * ({@see RecipientL10n}).
 *
 * Die Angaben, ohne die eine Vorabinfo keine ist, kann eine Vorlage nicht
 * verlieren: `{positionen}` ist Pflicht, und Mandatsreferenz und
 * Gläubiger-Identifikationsnummer hängt {@see ContributionPreNotificationService}
 * an die Positionen an, wenn der Text sie nicht nennt.
 */
class PreNotificationTemplate {

	public const KEY_ADDRESS = 'prenotification_mail_address';
	public const KEY_SUBJECT = 'prenotification_mail_subject';
	public const KEY_BODY = 'prenotification_mail_body';
	public const KEY_BUNDLE = 'prenotification_bundle';
	public const KEY_CHANGE_DAYS = 'prenotification_change_days';

	/** Anrede nach der Sprache des Empfängers, wie in den übrigen Mails. */
	public const ADDRESS_AUTO = '';
	public const ADDRESS_FORMAL = 'sie';
	public const ADDRESS_INFORMAL = 'du';
	public const ADDRESSES = [self::ADDRESS_AUTO, self::ADDRESS_FORMAL, self::ADDRESS_INFORMAL];

	/** Die Positionen: kein Text, sondern eine Tabelle. */
	public const ITEMS_PLACEHOLDER = 'positionen';

	public const PLACEHOLDERS = [
		'name', 'vorname', 'verein', 'faelligkeit', self::ITEMS_PLACEHOLDER, 'summe',
		'mandatsreferenz', 'glaeubiger_id', 'iban', 'aenderungsfrist',
	];

	public const DEFAULT_CHANGE_DAYS = 5;
	private const MAX_CHANGE_DAYS = 60;
	private const MAX_SUBJECT = 200;
	private const MAX_BODY = 8000;

	public function __construct(
		private IAppConfig $config,
		private IL10N $l10n,
	) {
	}

	/**
	 * @return array{address:string, subject:string, body:string, isDefault:bool, bundle:bool, changeDays:int, placeholders:list<string>, defaults:array{subject:string, body:string}}
	 */
	public function settings(): array {
		$own = $this->stored();
		$defaults = self::defaultText($this->l10n);
		return [
			'address' => $own['address'],
			'subject' => $own['subject'],
			'body' => $own['body'],
			'isDefault' => $own['subject'] === '' && $own['body'] === '',
			'bundle' => $this->bundles(),
			'changeDays' => $this->changeDays(),
			'placeholders' => self::PLACEHOLDERS,
			'defaults' => $defaults,
		];
	}

	/**
	 * Speichert alles auf einmal. Betreff und Text beide leer = Standardtext.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function save(string $address, string $subject, string $body, bool $bundle, int $changeDays): void {
		[$address, $subject, $body] = $this->validated($address, $subject, $body);
		if ($changeDays < 0 || $changeDays > self::MAX_CHANGE_DAYS) {
			throw new \InvalidArgumentException($this->l10n->t('Der Wert muss zwischen %1$d und %2$d Tagen liegen.', [0, self::MAX_CHANGE_DAYS]));
		}
		foreach ([self::KEY_ADDRESS => $address, self::KEY_SUBJECT => $subject, self::KEY_BODY => $body] as $key => $value) {
			if ($value === '') {
				$this->config->deleteKey(Application::APP_ID, $key);
			} else {
				$this->config->setValueString(Application::APP_ID, $key, $value);
			}
		}
		$this->config->setValueString(Application::APP_ID, self::KEY_BUNDLE, $bundle ? '1' : '0');
		$this->config->setValueString(Application::APP_ID, self::KEY_CHANGE_DAYS, (string)$changeDays);
	}

	public function bundles(): bool {
		return $this->config->getValueString(Application::APP_ID, self::KEY_BUNDLE, '0') === '1';
	}

	/** Tage vor dem Einzug, bis zu denen Änderungen gemeldet werden sollen (`{aenderungsfrist}`). */
	public function changeDays(): int {
		$days = (int)$this->config->getValueString(Application::APP_ID, self::KEY_CHANGE_DAYS, (string)self::DEFAULT_CHANGE_DAYS);
		return $days >= 0 && $days <= self::MAX_CHANGE_DAYS ? $days : self::DEFAULT_CHANGE_DAYS;
	}

	/**
	 * Vorlage für eine Mail mit Positionen dieser Gruppen. Hat genau eine
	 * eigene Vorlage unter ihnen Vorrang, gilt sie; widersprechen sich zwei,
	 * gilt die allgemeine. Was die Gruppe offen lässt, kommt aus der allgemeinen.
	 *
	 * @param iterable<ContributionGroup> $groups
	 * @return array{address:string, subject:string, body:string} leerer Text = Standardtext
	 */
	public function forGroups(iterable $groups): array {
		$own = [];
		foreach ($groups as $group) {
			$template = [
				'address' => (string)$group->getPrenotifyAddress(),
				'subject' => (string)$group->getPrenotifySubject(),
				'body' => (string)$group->getPrenotifyBody(),
			];
			if (implode('', $template) !== '') {
				$own[serialize($template)] = $template;
			}
		}
		$general = $this->stored();
		if (count($own) !== 1) {
			return $general;
		}
		$template = reset($own);
		if ($template['address'] === '') {
			$template['address'] = $general['address'];
		}
		if ($template['body'] === '' && $template['address'] === $general['address']) {
			$template['subject'] = $general['subject'];
			$template['body'] = $general['body'];
		}
		return $template;
	}

	/**
	 * Prüft Anrede, Betreff und Text – für die Einstellungen und für die
	 * abweichende Vorlage einer Beitragsgruppe.
	 *
	 * @return array{0:string, 1:string, 2:string} bereinigte Werte
	 * @throws \InvalidArgumentException
	 */
	public function validated(string $address, string $subject, string $body): array {
		$subject = trim($subject);
		$body = trim(str_replace(["\r\n", "\r"], "\n", $body));
		if (!in_array($address, self::ADDRESSES, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannte Anrede.'));
		}
		if ($subject === '' && $body === '') {
			return [$address, '', ''];
		}
		if ($subject === '' || $body === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte Betreff und Text der Vorabinfo ausfüllen – oder beide leer lassen, dann gilt der Standardtext.'));
		}
		if (mb_strlen($subject) > self::MAX_SUBJECT) {
			throw new \InvalidArgumentException($this->l10n->t('Der Betreff ist zu lang (höchstens %d Zeichen).', [self::MAX_SUBJECT]));
		}
		if (mb_strlen($body) > self::MAX_BODY) {
			throw new \InvalidArgumentException($this->l10n->t('Der Text ist zu lang (höchstens %d Zeichen).', [self::MAX_BODY]));
		}
		$items = '{' . self::ITEMS_PLACEHOLDER . '}';
		if (str_contains($subject, $items)) {
			throw new \InvalidArgumentException($this->l10n->t('Der Platzhalter {positionen} gehört in den Text, nicht in den Betreff.'));
		}
		if (!str_contains($body, $items)) {
			throw new \InvalidArgumentException($this->l10n->t('Der Text braucht den Platzhalter {positionen}: Er nennt Beträge und Termine, ohne die es keine Vorabinformation ist.'));
		}
		preg_match_all('/\{([^{}\s]+)\}/u', $subject . "\n" . $body, $found);
		foreach ($found[1] as $token) {
			if (!in_array($token, self::PLACEHOLDERS, true)) {
				throw new \InvalidArgumentException($this->l10n->t(
					'Unbekannter Platzhalter {%1$s}. Erlaubt sind: %2$s',
					[$token, implode(', ', array_map(static fn (string $key): string => '{' . $key . '}', self::PLACEHOLDERS))],
				));
			}
		}
		return [$address, $subject, $body];
	}

	/**
	 * Der Standardtext in der Sprache und Anrede von `$l`.
	 *
	 * @return array{subject:string, body:string}
	 */
	public static function defaultText(IL10N $l): array {
		return [
			'subject' => $l->t('Bevorstehender Lastschrifteinzug von %s', ['{verein}']),
			'body' => implode("\n\n", [
				$l->t('Guten Tag %s,', ['{name}']),
				$l->t('%s wird die folgenden Beträge per Lastschrift von Ihrem Konto einziehen (Mandatsreferenz %s):', ['{verein}', '{mandatsreferenz}']),
				'{' . self::ITEMS_PLACEHOLDER . '}',
				$l->t('Frühester Einzug: %s', ['{faelligkeit}']),
				// Sperrgrenzen-Hinweis (Spec §3.11/T31): ab jetzt greift EffectivityRuleService für diese Positionen.
				$l->t('Betrag und Turnus dieser Positionen stehen ab jetzt fest und lassen sich bis zum Einzug nicht mehr ändern.'),
				$l->t('Bitte sorgen Sie für ausreichende Deckung Ihres Kontos. Bei Fragen wenden Sie sich an den Vorstand.'),
			]),
		];
	}

	/** @return array{address:string, subject:string, body:string} */
	private function stored(): array {
		$address = $this->config->getValueString(Application::APP_ID, self::KEY_ADDRESS, '');
		return [
			'address' => in_array($address, self::ADDRESSES, true) ? $address : self::ADDRESS_AUTO,
			'subject' => trim($this->config->getValueString(Application::APP_ID, self::KEY_SUBJECT, '')),
			'body' => trim($this->config->getValueString(Application::APP_ID, self::KEY_BODY, '')),
		];
	}
}
