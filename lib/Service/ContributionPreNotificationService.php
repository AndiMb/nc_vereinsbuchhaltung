<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * Die Vorabinfo (Spec §3.5/§3.11 „Vorabinfo-Mail" T31, Issue #70) –
 * arbeitet gegen `Assignment`/`vbh_open_items` (Claim-Modell aus Issue #68).
 * Sie löste die Vorankündigung des flachen Alt-Moduls ab, die mit dem Cutover
 * (Issue #107) entfernt wurde.
 *
 * Unterschiede zur früheren Vorankündigung, alle aus Spec §3.11/T31:
 * - **Ein Rendering-Pfad, gebündelt je Mitglied** statt einer Mail je Posten:
 *   hat ein Mitglied mehrere Forderungen mit Fälligkeit innerhalb der
 *   Vorlauffrist (z. B. Basis- + Sparten-Beitrag), bekommt es EINE Mail mit
 *   einer Positionsliste – auch bei nur einer Position derselbe Rendering-Pfad,
 *   keine Sonderform für den Ein-Posten-Fall.
 * - Positionsliste (Bezeichnung + Periode + Betrag), chronologisch sortiert;
 *   „Frühester Einzug" als eigene Fakten-Zeile; Sperrgrenzen-Hinweis als
 *   eigener Satz; Betreff ohne „SEPA"; Anrede „Guten Tag {Name},".
 * - Empfänger kommt ausschließlich vom Mitglied (Member.email, sonst
 *   NC-Konto) – das Mandat (Issue #66) trägt anders als das frühere
 *   flache Mandat keine eigene Mailadresse.
 *
 * Anrede, Betreff und Text kommen seit #405 aus {@see PreNotificationTemplate},
 * auch abweichend je Beitragsgruppe. Auf Wunsch geht eine Mail je Konto statt je
 * Mitglied raus ({@see bundle()}): Eltern bekommen dann den eigenen Beitrag und
 * die der Kinder zusammen angekündigt, je Mitglied mit seiner Mandatsreferenz.
 *
 * Setzt bei erfolgreichem Versand `prenotified_at` an jeder enthaltenen
 * Forderung – ab dann greift {@see EffectivityRuleService} scharf (vorher gab
 * es nie ein gesetztes `prenotified_at`, siehe dortiger Klassendoc).
 */
class ContributionPreNotificationService {

	private ClubClock $clock;

	public function __construct(
		private OpenItemMapper $openItems,
		private MandateMapper $mandates,
		private MemberMapper $members,
		private DirectDebitEligibilityResolver $eligibility,
		private IUserManager $userManager,
		private IMailer $mailer,
		private IAppConfig $config,
		private ContributionCycleSettings $settings,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private RecipientL10n $recipientL10n,
		private ClubMailBranding $mailBranding,
		private PreNotificationTemplate $template,
		private AssignmentMapper $assignments,
		private ContributionGroupMapper $groups,
		?ClubClock $clock = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	/**
	 * Verschickt die gebündelte Vorabinfo für alle Forderungen, die innerhalb
	 * der Vorlauffrist fällig werden und noch keine bekommen haben.
	 *
	 * @param string|null $today Stichtag, sonst heute (für Tests)
	 * @return array{sent:int, skipped:int, failed:int} Mitglieder, nicht Forderungen
	 */
	public function sendDue(?string $today = null): array {
		$today ??= $this->today();
		$until = (new \DateTimeImmutable($today))->modify('+' . $this->settings->prenotificationLeadDays() . ' days')->format('Y-m-d');

		$byMember = [];
		foreach ($this->openItems->findClaimsAwaitingPrenotification($until) as $item) {
			if ($item->getMemberId() === null || !$this->eligibility->isEligible($item)) {
				continue;
			}
			$byMember[$item->getMemberId()][] = $item;
		}

		$result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
		$parts = [];
		foreach ($byMember as $memberId => $items) {
			$part = $this->part((int)$memberId, $items);
			if ($part === null) {
				// Keine Adresse: kein Vermerk, der naechste Lauf versucht es
				// erneut, solange die Frist noch offen ist. Reisst die Frist
				// trotzdem, meldet ContributionCycleTaskService::findBrokenLeadTimeTasks()
				// eine eskalierende Aufgabe - dieselbe Aufgabe faengt auch echte
				// Zustellfehler ab, eine zweite Markierung dafuer ist nicht noetig.
				$result['skipped']++;
				continue;
			}
			$parts[] = $part;
		}
		foreach ($this->bundle($parts) as $bundle) {
			$this->addResult($result, $this->notify($bundle));
		}
		return $result;
	}

	/**
	 * Was ein Mitglied zu einer Mail beiträgt; null ohne Mitglied oder Adresse.
	 *
	 * @param list<OpenItem> $items
	 * @return array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}|null
	 */
	private function part(int $memberId, array $items): ?array {
		$member = $this->members->findOrNull($memberId);
		$recipient = $member !== null ? $this->resolveRecipient($member) : null;
		if ($member === null || $recipient === null) {
			return null;
		}
		return [
			'member' => $member,
			'email' => $recipient[0],
			'name' => $recipient[1],
			'mandate' => $this->mandates->findLiveByMember($memberId)[0] ?? null,
			'items' => $items,
		];
	}

	/**
	 * Fasst zusammen, was auf dasselbe Konto (IBAN und Kontoinhaber) läuft und an
	 * dieselbe Adresse geht. Beides muss übereinstimmen: eine gemeinsame Adresse
	 * allein (etwa die einer Schule) darf keine fremden Beiträge zeigen.
	 * Ausgeschaltet: jedes Mitglied für sich.
	 *
	 * @param list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return list<non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}>>
	 */
	private function bundle(array $parts): array {
		$enabled = $this->template->bundles();
		$bundles = [];
		foreach ($parts as $part) {
			$iban = strtoupper((string)preg_replace('/\s+/', '', (string)$part['mandate']?->getIban()));
			$holder = mb_strtolower(trim((string)$part['mandate']?->getAccountHolder()));
			$key = $enabled && $iban !== '' && $holder !== ''
				? implode('|', [$iban, $holder, mb_strtolower(trim($part['email']))])
				: 'member:' . $part['member']->getId();
			$bundles[$key][] = $part;
		}
		return array_values($bundles);
	}

	/**
	 * Verschickt eine Mail. Gezählt werden Mitglieder: `skipped` sind die, deren
	 * Forderungen inzwischen ein anderer Lauf hat.
	 *
	 * @param non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return array{sent:int, skipped:int, failed:int}
	 */
	private function notify(array $parts): array {
		// Erst vermerken, dann senden (Issue #449): bricht der Lauf zwischen
		// beidem ab, ginge die Vorabinfo sonst beim nächsten Lauf doppelt raus.
		// Der bedingte Vermerk ist zugleich die Sperre gegen einen parallelen
		// Lauf - die Mail nennt nur die Forderungen, die dieser Lauf für sich hat.
		$now = $this->now();
		$total = count($parts);
		$claimed = [];
		$items = [];
		try {
			foreach ($parts as $part) {
				$own = [];
				foreach ($part['items'] as $item) {
					if ($this->openItems->claimPrenotification((int)$item->getId(), $now)) {
						$own[] = $item;
						$items[] = $item;
					}
				}
				if ($own !== []) {
					$part['items'] = $own;
					$claimed[] = $part;
				}
			}
			if ($claimed === []) {
				return ['sent' => 0, 'skipped' => $total, 'failed' => 0];
			}
			$delivered = $this->sendMail($claimed) === [];
		} catch (\Throwable $e) {
			$delivered = false;
			$this->logger->warning('Vorabinfo für Mitglied {id} fehlgeschlagen', [
				'app' => Application::APP_ID,
				'id' => implode(', ', array_map(static fn (array $part): string => (string)$part['member']->getId(), $parts)),
				'exception' => $e,
			]);
		}
		if (!$delivered) {
			$this->releasePrenotifications($items, $now);
			return ['sent' => 0, 'skipped' => 0, 'failed' => $total];
		}
		foreach ($items as $item) {
			$item->setPrenotifiedAt($now);
		}
		return ['sent' => count($claimed), 'skipped' => $total - count($claimed), 'failed' => 0];
	}

	/**
	 * @param array{sent:int, skipped:int, failed:int} $into
	 * @param array{sent:int, skipped:int, failed:int} $from
	 * @param-out array{sent:int, skipped:int, failed:int} $into
	 */
	private function addResult(array &$into, array $from): void {
		$into['sent'] += $from['sent'];
		$into['skipped'] += $from['skipped'];
		$into['failed'] += $from['failed'];
	}

	/** @param OpenItem[] $items */
	private function releasePrenotifications(array $items, string $now): void {
		foreach ($items as $item) {
			$this->openItems->releasePrenotification((int)$item->getId(), $now);
		}
	}

	/**
	 * @param non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return string[] Empfänger, an die die Mail nicht ging
	 */
	private function sendMail(array $parts): array {
		foreach ($parts as $i => $part) {
			usort($parts[$i]['items'], static fn (OpenItem $a, OpenItem $b) => ((string)$a->getDueDate()) <=> ((string)$b->getDueDate()));
		}
		[$addressee, $firstName, $name] = $this->addressee($parts);
		$template = $this->template->forGroups($this->groupsOf($parts));
		// Sprache des Empfängers, nicht die des Cron-Laufs (siehe RecipientL10n).
		$l = $this->recipientL10n->forMemberAddressed($addressee, $template['address']);
		$text = $template['body'] !== '' ? $template : PreNotificationTemplate::defaultText($l);

		$values = $this->values($parts, $name, $firstName, $l);
		$subject = $this->fill($text['subject'], $values);

		$mail = $this->mailer->createEMailTemplate('vereinsbuchhaltung.contributionPreNotification');
		$mail->setSubject($subject);
		$this->mailBranding->addHeader($mail);
		$mail->addHeading($template['body'] !== '' ? $subject : $l->t('Bevorstehender Lastschrifteinzug'));
		$sections = explode('{' . PreNotificationTemplate::ITEMS_PLACEHOLDER . '}', $text['body'], 2);
		$this->addParagraphs($mail, $sections[0], $values);
		$this->addPositions($mail, $parts, $values, $text['subject'] . $text['body'], $l);
		// Ein zweites Vorkommen des Platzhalters fällt weg.
		$this->addParagraphs($mail, str_replace('{' . PreNotificationTemplate::ITEMS_PLACEHOLDER . '}', '', $sections[1] ?? ''), $values);
		// Auch die Fußzeile von Nextcloud (der Slogan) in der Sprache des Empfängers, nicht des Cron-Laufs.
		$this->mailBranding->addFooter($mail, $l->getLanguageCode());

		$message = $this->mailer->createMessage();
		$this->mailBranding->apply($message);
		$message->setTo([$parts[0]['email'] => $name]);
		$message->setSubject($mail->renderSubject());
		$message->useTemplate($mail);

		return $this->mailer->send($message);
	}

	/**
	 * Wen die Mail anspricht: bei einem Mitglied dieses, bei gebündelten der
	 * Kontoinhaber – er bezahlt. Ist er selbst Mitglied, gelten dessen Vorname
	 * und Sprache.
	 *
	 * @param non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return array{0:Member, 1:string, 2:string} [Mitglied für die Sprache, Vorname, Name]
	 */
	private function addressee(array $parts): array {
		$holder = trim((string)$parts[0]['mandate']?->getAccountHolder());
		foreach ($parts as $part) {
			if (count($parts) === 1 || mb_strtolower($part['member']->displayName()) === mb_strtolower($holder)) {
				$firstName = trim((string)$part['member']->getFirstName());
				return [$part['member'], $firstName !== '' ? $firstName : $part['name'], $part['name']];
			}
		}
		return [$parts[0]['member'], $holder, $holder];
	}

	/**
	 * Die Beitragsgruppen der Positionen, für die abweichende Vorlage. Manuelle
	 * Forderungen haben keine.
	 *
	 * @param list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return array<int, ContributionGroup>
	 */
	private function groupsOf(array $parts): array {
		$groups = [];
		foreach ($parts as $part) {
			foreach ($part['items'] as $item) {
				if ($item->getAssignmentId() === null) {
					continue;
				}
				try {
					$groupId = $this->assignments->find($item->getAssignmentId())->getGroupId();
					$groups[$groupId] ??= $this->groups->find($groupId);
				} catch (DoesNotExistException) {
					// Zuweisung oder Gruppe fehlt: dann gilt die allgemeine Vorlage.
				}
			}
		}
		return $groups;
	}

	/**
	 * @param non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @return array<string, string> Platzhalter => Wert, ohne `positionen`
	 */
	private function values(array $parts, string $name, string $firstName, IL10N $l): array {
		$clubName = $this->config->getValueString(Application::APP_ID, 'club_name', '');
		$items = array_merge(...array_column($parts, 'items'));
		$due = min(array_map(static fn (OpenItem $item): string => (string)$item->getDueDate(), $items));
		$references = array_filter(array_map(static fn (array $part): string => (string)$part['mandate']?->getMandateReference(), $parts));
		return [
			'name' => $name,
			'vorname' => $firstName,
			'verein' => $clubName !== '' ? $clubName : $l->t('Ihr Verein'),
			'faelligkeit' => GermanDate::format($due),
			'summe' => self::amount((int)array_sum(array_map(static fn (OpenItem $item): int => $item->getAmountCents(), $items))),
			'mandatsreferenz' => implode(', ', array_unique($references)),
			'glaeubiger_id' => $this->config->getValueString(Application::APP_ID, 'sepa_creditor_id', ''),
			'iban' => (string)$parts[0]['mandate']?->maskedIban(),
			'aenderungsfrist' => GermanDate::format((new \DateTimeImmutable($due))->modify('-' . $this->template->changeDays() . ' days')->format('Y-m-d')),
		];
	}

	/** @param array<string, string> $values */
	private function fill(string $text, array $values): string {
		$replace = [];
		foreach ($values as $key => $value) {
			$replace['{' . $key . '}'] = $value;
		}
		return strtr($text, $replace);
	}

	/**
	 * Absätze (getrennt durch Leerzeilen), Zeilenumbrüche bleiben. Erst teilen,
	 * dann ersetzen: ein Wert erzeugt so nie einen eigenen Absatz.
	 *
	 * @param array<string, string> $values
	 */
	private function addParagraphs(IEMailTemplate $mail, string $text, array $values): void {
		foreach (preg_split('/\R{2,}/', $text) ?: [] as $paragraph) {
			$paragraph = trim($this->fill($paragraph, $values));
			if ($paragraph !== '') {
				$mail->addBodyText(nl2br(htmlspecialchars($paragraph, ENT_QUOTES)), $paragraph);
			}
		}
	}

	/**
	 * Die Positionen, bei mehreren Mitgliedern je Mitglied mit seiner
	 * Mandatsreferenz. Danach die Pflichtangaben, die der Text nicht nennt.
	 *
	 * @param non-empty-list<array{member:Member, email:string, name:string, mandate:?Mandate, items:list<OpenItem>}> $parts
	 * @param array<string, string> $values
	 */
	private function addPositions(IEMailTemplate $mail, array $parts, array $values, string $source, IL10N $l): void {
		$several = count($parts) > 1;
		$count = 0;
		foreach ($parts as $part) {
			if ($several) {
				$heading = $l->t('%1$s (Mandatsreferenz %2$s):', [$part['member']->displayName(), (string)$part['mandate']?->getMandateReference()]);
				$mail->addBodyText(htmlspecialchars($heading, ENT_QUOTES), $heading);
			}
			foreach ($part['items'] as $item) {
				$line = '– ' . $this->positionLine($item, $l);
				$mail->addBodyText(htmlspecialchars($line, ENT_QUOTES), $line);
				$count++;
			}
		}
		$facts = [];
		if ($count > 1 && !str_contains($source, '{summe}')) {
			$facts[] = $l->t('Zusammen: %s', [$values['summe']]);
		}
		if (!$several && $values['mandatsreferenz'] !== '' && !str_contains($source, '{mandatsreferenz}')) {
			$facts[] = $l->t('Mandatsreferenz: %s', [$values['mandatsreferenz']]);
		}
		if ($values['glaeubiger_id'] !== '' && !str_contains($source, '{glaeubiger_id}')) {
			$facts[] = $l->t('Gläubiger-Identifikationsnummer: %s', [$values['glaeubiger_id']]);
		}
		foreach ($facts as $fact) {
			$mail->addBodyText(htmlspecialchars($fact, ENT_QUOTES), $fact);
		}
	}

	private static function amount(int $cents): string {
		return number_format($cents / 100, 2, ',', '.') . ' €';
	}

	private function positionLine(OpenItem $item, IL10N $l): string {
		$amount = self::amount($item->getAmountCents());
		$label = (string)($item->getDescription() ?? $l->t('Beitrag'));
		$months = PeriodLabel::months($item->getPeriodStart(), $item->getPeriodEnd(), $l);
		if ($months !== null) {
			return $l->t('%1$s, %2$s: %3$s, fällig %4$s', [$label, $months, $amount, GermanDate::format($item->getDueDate())]);
		}
		if ($item->getPeriodStart() !== null && $item->getPeriodEnd() !== null) {
			return $l->t('%1$s (%2$s – %3$s): %4$s, fällig %5$s', [$label, GermanDate::format($item->getPeriodStart()), GermanDate::format($item->getPeriodEnd()), $amount, GermanDate::format($item->getDueDate())]);
		}
		return $l->t('%1$s: %2$s, fällig %3$s', [$label, $amount, GermanDate::format($item->getDueDate())]);
	}

	/**
	 * Empfänger der Vorabinfo (Spec §2.2 Mitglied „email"): vorrangig die
	 * Mitglieds-Mailadresse, ersatzweise das verknüpfte NC-Konto. Eine
	 * Mandats-Mailadresse gibt es nicht – das Mandat (Issue #66) trägt keine.
	 *
	 * @return array{0:string,1:string}|null [Adresse, Anzeigename]
	 */
	private function resolveRecipient(Member $member): ?array {
		$name = $member->displayName();
		if ($member->getEmail() !== null && $member->getEmail() !== '') {
			return [$member->getEmail(), $name];
		}
		$user = $member->confirmedNcUserId() !== null ? $this->userManager->get($member->confirmedNcUserId()) : null;
		$accountEmail = $user?->getEMailAddress();
		if ($user !== null && $accountEmail !== null && $accountEmail !== '') {
			return [$accountEmail, $user->getDisplayName()];
		}
		return null;
	}

	private function today(): string {
		return $this->clock->today();
	}

	private function now(): string {
		return $this->time->getDateTime()->format(\DateTime::ATOM);
	}
}
