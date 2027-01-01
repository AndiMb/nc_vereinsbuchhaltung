<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\Reimbursement;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * Mails zur Auslagenerstattung (docs/specs/reimbursement-design.md §9):
 *
 * - neuer Antrag: an alle Verwalter außer dem Einreicher,
 * - endgültig freigegeben, abgelehnt, ausgezahlt: an das Mitglied.
 *
 * Teilfreigaben lösen keine Mail aus. Jede Mail geht in der Sprache des
 * Empfängers raus ({@see RecipientL10n}). Ein Fehler bei einem Empfänger
 * (keine Adresse, Mailserver) bricht weder den Vorgang noch die Mails an die
 * anderen ab: der Antrag ist längst gespeichert, Mails sind eine Zugabe.
 */
class ReimbursementMailService {

	public function __construct(
		private IMailer $mailer,
		private ClubMailBranding $mailBranding,
		private RecipientL10n $recipientL10n,
		private IUserManager $userManager,
		private MemberMapper $members,
		private ReimbursementSettings $settings,
		private LoggerInterface $logger,
		private ClubCurrency $currency,
	) {
	}

	/** Neuer Antrag: alle Verwalter außer dem Einreicher erfahren davon. */
	public function submitted(Reimbursement $reimbursement): void {
		if ($reimbursement->isInvoice()) {
			$this->invoiceSubmitted($reimbursement);
			return;
		}
		$memberName = $this->memberName($reimbursement);
		foreach ($this->settings->approversFor($reimbursement->getSubmittedBy()) as $uid) {
			$user = $this->userManager->get($uid);
			$email = $user?->getEMailAddress();
			if ($user === null || $email === null || $email === '') {
				$this->logger->info('Auslagenerstattung: Verwalter {uid} hat keine E-Mail-Adresse, keine Benachrichtigung.', ['uid' => $uid]);
				continue;
			}
			$l = $this->recipientL10n->forNcUser($uid);
			$this->send(
				'vereinsbuchhaltung.reimbursementSubmitted',
				$email,
				$user->getDisplayName(),
				$l,
				$l->t('Neue Auslage zur Freigabe'),
				[
					$l->t('Guten Tag %s,', [$user->getDisplayName()]),
					$l->t('%1$s hat eine Auslage über %2$s eingereicht: %3$s', [$memberName, $this->euro($reimbursement->getAmountCents(), $l), $reimbursement->getPurpose()]),
					$l->t('Sie finden den Antrag unter „Buchungen → Auslagen“. Freigegeben wird er, sobald %d Verwalter zugestimmt haben.', [$reimbursement->getRequiredApprovals()]),
				],
			);
		}
	}

	/** Die letzte nötige Freigabe liegt vor: dem Mitglied wurde stattgegeben. */
	public function approved(Reimbursement $reimbursement): void {
		if ($reimbursement->isInvoice()) {
			$this->toSubmitter($reimbursement, 'vereinsbuchhaltung.invoiceSubmissionApproved', static fn (IL10N $l, string $label): array => [
				$l->t('Eingereichte Rechnung freigegeben'),
				[
					$l->t('Die Rechnung %s wurde freigegeben und wird in Kürze überwiesen.', [$label]),
					$l->t('Sobald die Zahlung gebucht ist, folgt eine weitere Nachricht.'),
				],
			]);
			return;
		}
		$this->toMember($reimbursement, 'vereinsbuchhaltung.reimbursementApproved', static fn (IL10N $l, Reimbursement $r, Member $m, string $amount): array => [
			$l->t('Ihre Auslage wurde freigegeben'),
			[
				$l->t('Guten Tag %s,', [$m->displayName()]),
				$l->t('Ihrem Antrag auf Erstattung von %1$s wurde stattgegeben: %2$s', [$amount, $r->getPurpose()]),
				$l->t('Der Betrag wird in Kürze auf Ihr angegebenes Konto überwiesen. Sie bekommen eine weitere Nachricht, sobald die Überweisung vermerkt ist.'),
			],
		]);
	}

	public function rejected(Reimbursement $reimbursement): void {
		if ($reimbursement->isInvoice()) {
			$this->toSubmitter($reimbursement, 'vereinsbuchhaltung.invoiceSubmissionRejected', static fn (IL10N $l, string $label): array => [
				$l->t('Eingereichte Rechnung abgelehnt'),
				[
					$l->t('Die Rechnung %s wurde abgelehnt und wird nicht überwiesen.', [$label]),
					$l->t('Begründung: %s', [(string)$reimbursement->getRejectionReason()]),
				],
			]);
			return;
		}
		$this->toMember($reimbursement, 'vereinsbuchhaltung.reimbursementRejected', static fn (IL10N $l, Reimbursement $r, Member $m, string $amount): array => [
			$l->t('Ihre Auslage wurde abgelehnt'),
			[
				$l->t('Guten Tag %s,', [$m->displayName()]),
				$l->t('Ihr Antrag auf Erstattung von %1$s wurde abgelehnt: %2$s', [$amount, $r->getPurpose()]),
				$l->t('Begründung: %s', [(string)$r->getRejectionReason()]),
				$l->t('Bei Fragen wenden Sie sich bitte an den Vorstand.'),
			],
		]);
	}

	/** Ein Verwalter hat den Betrag korrigiert (#353). */
	public function corrected(Reimbursement $reimbursement, int $fromCents, string $reason): void {
		$this->toMember($reimbursement, 'vereinsbuchhaltung.reimbursementCorrected', fn (IL10N $l, Reimbursement $r, Member $m, string $amount): array => [
			$l->t('Ihre Auslage wurde korrigiert'),
			[
				$l->t('Guten Tag %s,', [$m->displayName()]),
				$l->t('Bei der Prüfung Ihres Antrags „%1$s“ wurde der Betrag von %2$s auf %3$s korrigiert.', [$r->getPurpose(), $this->euro($fromCents, $l), $amount]),
				$l->t('Begründung: %s', [$reason]),
				$l->t('Ihre ursprünglichen Angaben bleiben im Verlauf des Antrags sichtbar. Sind Sie mit der Korrektur nicht einverstanden, wenden Sie sich bitte an den Vorstand oder ziehen den Antrag unter „Mein Bereich → Auslagen“ zurück.'),
			],
		]);
	}

	public function paid(Reimbursement $reimbursement): void {
		if ($reimbursement->isInvoice()) {
			$this->toSubmitter($reimbursement, 'vereinsbuchhaltung.invoiceSubmissionPaid', static fn (IL10N $l, string $label): array => [
				$l->t('Eingereichte Rechnung bezahlt'),
				[
					$l->t('Die Rechnung %1$s wurde am %2$s bezahlt.', [$label, GermanDate::format($reimbursement->getPaidAt())]),
				],
			]);
			return;
		}
		$this->toMember($reimbursement, 'vereinsbuchhaltung.reimbursementPaid', static fn (IL10N $l, Reimbursement $r, Member $m, string $amount): array => [
			$l->t('Ihre Auslage wurde erstattet'),
			[
				$l->t('Guten Tag %s,', [$m->displayName()]),
				$l->t('Die Erstattung von %1$s für „%2$s“ wurde am %3$s überwiesen.', [$amount, $r->getPurpose(), GermanDate::format($r->getPaidAt())]),
			],
		]);
	}

	/** Neue Rechnung (#498): an alle, die sie ergänzen, freigeben oder überweisen können, außer dem Einreicher. */
	private function invoiceSubmitted(Reimbursement $invoice): void {
		$submitter = $this->userManager->get($invoice->getSubmittedBy())?->getDisplayName() ?? $invoice->getSubmittedBy();
		foreach ($this->settings->handlerUids() as $uid) {
			$user = $uid === $invoice->getSubmittedBy() ? null : $this->userManager->get($uid);
			$email = $user?->getEMailAddress();
			if ($user === null || $email === null || $email === '') {
				continue;
			}
			$l = $this->recipientL10n->forNcUser($uid);
			$this->send('vereinsbuchhaltung.invoiceSubmissionSubmitted', $email, $user->getDisplayName(), $l, $l->t('Neue Rechnung zur Überweisung'), [
				$l->t('Guten Tag %s,', [$user->getDisplayName()]),
				$l->t('%1$s hat eine Rechnung eingereicht. Projekt: %2$s', [$submitter, (string)$invoice->getProject()]),
				$l->t('Sie finden sie unter „Buchungen → Auslagen“.'),
			]);
		}
	}

	/** @param callable(IL10N, string): array{0: string, 1: list<string>} $compose bekommt „AUSL-… (Projekt)“ als Bezeichnung */
	private function toSubmitter(Reimbursement $invoice, string $templateId, callable $compose): void {
		$user = $invoice->getSubmittedBy() !== '' ? $this->userManager->get($invoice->getSubmittedBy()) : null;
		$email = $user?->getEMailAddress();
		if ($user === null || $email === null || $email === '') {
			return;
		}
		$l = $this->recipientL10n->forNcUser($user->getUID());
		[$subject, $paragraphs] = $compose($l, $invoice->getNumber() . ' (' . $invoice->getProject() . ')');
		$this->send($templateId, $email, $user->getDisplayName(), $l, $subject, [$l->t('Guten Tag %s,', [$user->getDisplayName()]), ...$paragraphs]);
	}

	/**
	 * @param callable(IL10N, Reimbursement, Member, string): array{0: string, 1: list<string>} $compose
	 */
	private function toMember(Reimbursement $reimbursement, string $templateId, callable $compose): void {
		try {
			$member = $this->members->find($reimbursement->getMemberId());
		} catch (DoesNotExistException) {
			return;
		}
		$email = $this->memberEmail($member);
		if ($email === null) {
			$this->logger->info('Auslagenerstattung: Mitglied {id} hat keine E-Mail-Adresse, keine Benachrichtigung.', ['id' => $member->getId()]);
			return;
		}
		$l = $this->recipientL10n->forMember($member);
		[$subject, $paragraphs] = $compose($l, $reimbursement, $member, $this->euro($reimbursement->getAmountCents(), $l));
		$this->send($templateId, $email, $member->displayName(), $l, $subject, $paragraphs);
	}

	/** Die Adresse aus den Mitgliedsdaten, sonst die des verknüpften Kontos. */
	private function memberEmail(Member $member): ?string {
		$email = trim((string)$member->getEmail());
		if ($email !== '') {
			return $email;
		}
		$ncUserId = $member->confirmedNcUserId();
		$fromAccount = $ncUserId !== null ? $this->userManager->get($ncUserId)?->getEMailAddress() : null;
		return $fromAccount !== null && $fromAccount !== '' ? $fromAccount : null;
	}

	/**
	 * @param list<string> $paragraphs
	 */
	private function send(string $templateId, string $email, string $recipientName, IL10N $l, string $subject, array $paragraphs): void {
		try {
			$template = $this->mailer->createEMailTemplate($templateId);
			$template->setSubject($subject);
			$this->mailBranding->addHeader($template);
			$template->addHeading($subject);
			foreach ($paragraphs as $paragraph) {
				$template->addBodyText($paragraph);
			}
			$this->mailBranding->addFooter($template, $l->getLanguageCode());

			$message = $this->mailer->createMessage();
			$this->mailBranding->apply($message);
			$message->setTo([$email => $recipientName]);
			$message->setSubject($template->renderSubject());
			$message->useTemplate($template);
			$this->mailer->send($message);
		} catch (\Throwable $e) {
			$this->logger->warning('Auslagenerstattung: Mail {template} konnte nicht gesendet werden: {message}', [
				'template' => $templateId,
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
		}
	}

	private function memberName(Reimbursement $reimbursement): string {
		try {
			return $this->members->find($reimbursement->getMemberId())->displayName();
		} catch (DoesNotExistException) {
			return '';
		}
	}

	/** Betrag in der Schreibweise der Mailsprache mit Zeichen der Vereinswährung: 12,50 € auf Deutsch, 12.50 € auf Englisch. */
	private function euro(int $cents, IL10N $l): string {
		return $this->currency->withSymbol(str_starts_with($l->getLanguageCode(), 'en')
			? number_format($cents / 100, 2, '.', ',')
			: number_format($cents / 100, 2, ',', '.'));
	}
}
