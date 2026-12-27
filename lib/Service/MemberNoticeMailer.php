<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * Kurze Mitteilungen des Vereins an ein Mitglied, in dessen Sprache
 * ({@see RecipientL10n}): Beitragspause ({@see MemberPauseService}) und
 * Nachweis der Ermäßigung ({@see ReductionService}).
 *
 * Der Versand scheitert nie laut: der Vorgang, über den die Mail berichtet, ist
 * schon gespeichert. Der Aufrufer bekommt den Ausgang und zeigt ihn an.
 */
class MemberNoticeMailer {

	public const SENT = 'sent';
	/** Weder eine Adresse in der Akte noch ein bestätigtes Nextcloud-Konto mit Adresse. */
	public const NO_EMAIL = 'no_email';
	public const FAILED = 'failed';

	public function __construct(
		private IMailer $mailer,
		private RecipientL10n $recipientL10n,
		private ClubMailBranding $mailBranding,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
		private SelfServiceService $selfService,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param string $kind Kennung der Vorlage, z. B. `memberPause`
	 * @param callable(IL10N): array{subject: string, paragraphs: list<string>} $text der Inhalt in der Sprache des Mitglieds
	 * @param bool $selfServiceButton Knopf zu „Mein Bereich“, sofern das Mitglied dort hineinkommt
	 * @return string eine der Konstanten SENT, NO_EMAIL, FAILED
	 */
	public function send(Member $member, string $kind, callable $text, bool $selfServiceButton = false): string {
		$recipient = $this->recipient($member);
		if ($recipient === null) {
			return self::NO_EMAIL;
		}
		try {
			$l = $this->recipientL10n->forMember($member);
			['subject' => $subject, 'paragraphs' => $paragraphs] = $text($l);

			$mail = $this->mailer->createEMailTemplate('vereinsbuchhaltung.' . $kind);
			$mail->setSubject($subject);
			$this->mailBranding->addHeader($mail);
			$mail->addHeading($subject);
			foreach ([$l->t('Guten Tag %s,', [$member->displayName()]), ...$paragraphs] as $paragraph) {
				$mail->addBodyText(htmlspecialchars($paragraph, ENT_QUOTES), $paragraph);
			}
			if ($selfServiceButton && $this->reachesSelfService($member)) {
				$mail->addBodyButton($l->t('„Mein Bereich" öffnen'), $this->urlGenerator->linkToRouteAbsolute('vereinsbuchhaltung.page.catchAll', ['path' => 'self']));
			}
			$this->mailBranding->addFooter($mail, $l->getLanguageCode());

			$message = $this->mailer->createMessage();
			$this->mailBranding->apply($message);
			$message->setTo([$recipient => $member->displayName()]);
			$message->setSubject($mail->renderSubject());
			$message->useTemplate($mail);
			return $this->mailer->send($message) === [] ? self::SENT : self::FAILED;
		} catch (\Throwable $e) {
			$this->logger->warning('Mitteilung an ein Mitglied konnte nicht verschickt werden', ['exception' => $e, 'member' => $member->getId(), 'kind' => $kind]);
			return self::FAILED;
		}
	}

	/** Kann das Mitglied „Mein Bereich“ öffnen? Sonst nennt die Mail den Weg über den Vorstand. */
	public function reachesSelfService(Member $member): bool {
		return $this->selfService->isEnabled() && $member->confirmedNcUserId() !== null;
	}

	private function recipient(Member $member): ?string {
		$email = trim((string)$member->getEmail());
		if ($email !== '') {
			return $email;
		}
		$uid = $member->confirmedNcUserId();
		$accountEmail = $uid !== null ? (string)$this->userManager->get($uid)?->getEMailAddress() : '';
		return $accountEmail !== '' ? $accountEmail : null;
	}
}
