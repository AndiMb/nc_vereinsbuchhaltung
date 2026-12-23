<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Activity;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IProvider;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;

/** Formuliert die Meldungen des E-Mail-Eingangs (#402) in der Sprache der lesenden Person. */
class MailInboxProvider implements IProvider {

	public const SUBJECT_RECEIVED = 'mail_inbox_received';
	public const SUBJECT_GAP = 'mail_inbox_gap';
	public const SUBJECT_LIMITED = 'mail_inbox_limited';
	public const SUBJECT_FAILING = 'mail_inbox_failing';

	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
		private IDateTimeFormatter $dates,
	) {
	}

	public function parse($language, IEvent $event, ?IEvent $previousEvent = null): IEvent {
		if ($event->getApp() !== Application::APP_ID || $event->getType() !== MailInboxSetting::TYPE) {
			throw new UnknownActivityException('Kein Ereignis des E-Mail-Eingangs');
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $language);
		$params = $event->getSubjectParameters();
		$message = [];

		switch ($event->getSubject()) {
			case self::SUBJECT_RECEIVED:
				$count = (int)($params['count'] ?? 0);
				$problems = (int)($params['problems'] ?? 0);
				$subject = match (true) {
					$count === 1 => $l->t('1 neuer Beleg per E-Mail eingegangen'),
					$count > 1 => $l->t('%1$d neue Belege per E-Mail eingegangen', [$count]),
					default => $l->t('E-Mail-Eingang: Anhang bitte im Postfach ansehen'),
				};
				if ($count > 0) {
					$message[] = self::names($params['files'] ?? [], $count);
				}
				$senders = self::names($params['senders'] ?? [], 0);
				if ($senders !== '') {
					$message[] = $l->t('Absender: %s', [$senders]);
				}
				if ($problems > 0) {
					$message[] = $l->t('Nicht übernommen (%1$d), bitte im Postfach ansehen: %2$s', [$problems, self::names($params['problemFiles'] ?? [], $problems) ?: '–']);
				}
				break;
			case self::SUBJECT_GAP:
				$subject = $l->t('Rechnungspostfach: Bitte Nachrichten seit %s selbst ansehen', [
					$this->dates->formatDateTime((int)($params['since'] ?? 0), 'short', 'short', null, $l),
				]);
				$message[] = $l->t('Der Mailserver hat das Postfach neu nummeriert. Was seither eintraf, wurde vielleicht nicht abgeholt; neue Nachrichten kommen wieder an.');
				break;
			case self::SUBJECT_LIMITED:
				$subject = $l->t('Der Abruf des Rechnungspostfachs macht bis morgen Pause');
				$message[] = $l->t('Heute kamen ungewöhnlich viele Belege an. Die übrigen Nachrichten bleiben im Postfach und folgen ab morgen. Unerwünschtes bitte dort löschen.');
				break;
			case self::SUBJECT_FAILING:
				$subject = $l->t('Der Abruf des Rechnungspostfachs schlägt seit %s fehl', [
					$this->dates->formatDateTime((int)($params['since'] ?? 0), 'short', 'short', null, $l),
				]);
				$message[] = $l->t('Neue Rechnungen kommen gerade nicht an. Den Grund nennt die Karte „Rechnungseingang per E-Mail“ in den Einstellungen.');
				break;
			default:
				throw new UnknownActivityException('Unbekanntes Ereignis: ' . $event->getSubject());
		}

		$event->setParsedSubject($subject);
		// Ohne ihn verwirft die Aktivitäten-App die Push-Benachrichtigung. Dateinamen
		// und Absender stehen nur in der Nachricht: „{…}“ darin gälte hier als Platzhalter.
		$event->setRichSubject($subject);
		$event->setParsedMessage(implode("\n", $message));
		$event->setLink($this->urlGenerator->linkToRouteAbsolute('vereinsbuchhaltung.page.index'));
		$event->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $event;
	}

	private static function names(mixed $names, int $total): string {
		$names = array_map('strval', is_array($names) ? $names : []);
		return implode(', ', $names) . ($names !== [] && $total > count($names) ? ' …' : '');
	}
}
