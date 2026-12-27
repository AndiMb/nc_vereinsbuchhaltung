<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPause;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Beitragspausen: volle Kalendermonate, in denen ein Mitglied keinen Beitrag
 * zahlt. Ein Mitglied hat höchstens eine laufende oder geplante Pause; ihr Ende
 * darf offen bleiben und lässt sich jederzeit setzen, frühestens auf den
 * laufenden Monat – der Beitrag läuft dann ab dem nächsten wieder.
 *
 * Für die Forderungen sorgt {@see ClaimGenerationService::applyPauses()}. Was
 * schon angekündigt oder bezahlt ist, bleibt stehen; {@see keptClaims()} nennt
 * es, damit der Verein entscheiden kann.
 *
 * Mails an das Mitglied: beim Eintragen (Beginn), bei jeder Änderung des Endes
 * und – durch den Tageslauf – zwei Wochen bevor der Beitrag wieder läuft.
 */
class MemberPauseService {

	/** So viele Tage vor dem Ende erinnert die Mail daran, dass der Beitrag wieder läuft. */
	public const END_NOTICE_DAYS = 14;

	private const MONTH = '/^\d{4}-(0[1-9]|1[0-2])$/';

	private ClubClock $clock;

	public function __construct(
		private MemberPauseMapper $mapper,
		private MemberMapper $members,
		private OpenItemMapper $openItems,
		private ClaimGenerationService $claimGeneration,
		private MemberNoticeMailer $mailer,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private ClubCurrency $currency,
		private ITimeFactory $time,
		private IL10N $l10n,
	) {
		$this->clock = new ClubClock($time);
	}

	/** @return list<MemberPause> alle außer den zurückgenommenen, auch vergangene */
	public function findAll(): array {
		return array_values(array_filter($this->mapper->findAll(), static fn (MemberPause $p): bool => !$p->isWithdrawn()));
	}

	/** Die laufende oder geplante Pause eines Mitglieds. */
	public function currentFor(int $memberId): ?MemberPause {
		$month = $this->currentMonth();
		foreach ($this->mapper->findByMember($memberId) as $pause) {
			if ($pause->isCurrentAt($month)) {
				return $pause;
			}
		}
		return null;
	}

	/**
	 * @param string $startMonth JJJJ-MM, frühestens der laufende Monat
	 * @param string|null $endMonth JJJJ-MM, letzter Pausenmonat; null = offen
	 * @return array{pause: MemberPause, mail: string}
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es das Mitglied nicht gibt
	 */
	public function create(int $memberId, string $startMonth, ?string $endMonth): array {
		$member = $this->members->find($memberId);
		if ($member->isRedacted() || $member->isDonorOnly()) {
			throw new \InvalidArgumentException($this->l10n->t('Für diese Akte fällt kein Beitrag an, es gibt also nichts zu pausieren.'));
		}
		$this->assertMonth($startMonth);
		if ($startMonth < $this->currentMonth()) {
			throw new \InvalidArgumentException($this->l10n->t('Eine Pause beginnt frühestens im laufenden Monat.'));
		}
		$this->assertEnd($endMonth, $startMonth);
		if ($member->getLeftAt() !== null && $startMonth > substr($member->getLeftAt(), 0, 7)) {
			throw new \InvalidArgumentException($this->l10n->t('Das Mitglied ist zu diesem Zeitpunkt schon ausgetreten.'));
		}

		$pause = $this->transaction->run(function () use ($memberId, $startMonth, $endMonth): MemberPause {
			if ($this->currentFor($memberId) !== null) {
				throw new \InvalidArgumentException($this->l10n->t('Für dieses Mitglied ist schon eine Pause eingetragen. Bitte dort das Ende ändern.'));
			}
			$pause = new MemberPause();
			$pause->setMemberId($memberId);
			$pause->setStartMonth($startMonth);
			$pause->setEndMonth($endMonth);
			$pause->setCreatedAt($this->now());
			$pause = $this->mapper->insert($pause);
			$this->claimGeneration->applyPauses($memberId);
			$this->audit->log('Beitragspause eingetragen', 'member', $memberId, ['ab' => $startMonth, 'bis' => $endMonth ?? 'offen']);
			return $pause;
		});

		$mail = $this->mailer->send($member, 'memberPauseStart', fn (IL10N $l): array => $this->startText($pause, $l));
		return ['pause' => $this->rememberEndNotice($pause, $mail), 'mail' => $mail];
	}

	/**
	 * Setzt, ändert oder entfernt das Ende. „Zum nächsten Monat beenden“ ist
	 * das Ende im laufenden Monat.
	 *
	 * @return array{pause: MemberPause, mail: string|null} mail null = nichts geändert
	 * @throws \InvalidArgumentException
	 * @throws DoesNotExistException wenn es die Pause nicht gibt
	 */
	public function setEnd(int $id, ?string $endMonth): array {
		$pause = $this->mapper->find($id);
		$this->assertCurrent($pause);
		$this->assertEnd($endMonth, max($pause->getStartMonth(), $this->currentMonth()));
		if ($endMonth === $pause->getEndMonth()) {
			return ['pause' => $pause, 'mail' => null];
		}
		$pause = $this->transaction->run(function () use ($pause, $endMonth): MemberPause {
			$before = $pause->getEndMonth();
			$pause->setEndMonth($endMonth);
			$pause->setEndNotifiedAt(null);
			$pause = $this->mapper->update($pause);
			$this->claimGeneration->applyPauses($pause->getMemberId());
			$this->audit->log('Ende der Beitragspause geändert', 'member', $pause->getMemberId(), ['von' => $before ?? 'offen', 'auf' => $endMonth ?? 'offen']);
			return $pause;
		});
		$mail = $this->mailer->send($this->members->find($pause->getMemberId()), 'memberPauseEnd', fn (IL10N $l): array => $this->endText($pause, $l));
		return ['pause' => $this->rememberEndNotice($pause, $mail), 'mail' => $mail];
	}

	/**
	 * Nimmt eine Pause zurück, die noch nicht begonnen hat. Die Zeile bleibt,
	 * siehe {@see MemberPause}.
	 *
	 * @return array{pause: MemberPause, mail: string}
	 * @throws \InvalidArgumentException wenn sie schon läuft oder vorbei ist
	 * @throws DoesNotExistException wenn es die Pause nicht gibt
	 */
	public function withdraw(int $id): array {
		$pause = $this->mapper->find($id);
		$this->assertCurrent($pause);
		if ($pause->getStartMonth() <= $this->currentMonth()) {
			throw new \InvalidArgumentException($this->l10n->t('Die Pause läuft schon. Sie lässt sich nur noch beenden.'));
		}
		$pause = $this->transaction->run(function () use ($pause): MemberPause {
			$pause->setEndMonth((new \DateTimeImmutable($pause->firstDay()))->modify('-1 month')->format('Y-m'));
			$pause = $this->mapper->update($pause);
			$this->claimGeneration->applyPauses($pause->getMemberId());
			$this->audit->log('Beitragspause zurückgenommen', 'member', $pause->getMemberId(), ['ab' => $pause->getStartMonth()]);
			return $pause;
		});
		$mail = $this->mailer->send($this->members->find($pause->getMemberId()), 'memberPauseWithdrawn', static fn (IL10N $l): array => [
			'subject' => $l->t('Ihre Beitragspause entfällt'),
			'paragraphs' => [
				$l->t('der Vorstand hat die für %s geplante Beitragspause zurückgenommen. Ihr Beitrag läuft unverändert weiter.', [self::monthLabel($pause->getStartMonth(), $l)]),
				$l->t('Bei Fragen wenden Sie sich bitte an den Vorstand.'),
			],
		]);
		return ['pause' => $pause, 'mail' => $mail];
	}

	/**
	 * Tageslauf: kündigt das Ende einer Pause an, sobald es in zwei Wochen
	 * erreicht ist. Ein gescheiterter Versand wird am nächsten Tag wiederholt.
	 *
	 * @return int Anzahl verschickter Mails
	 */
	public function notifyEnding(): int {
		$today = $this->clock->today();
		$sent = 0;
		foreach ($this->findAll() as $pause) {
			if ($pause->getEndNotifiedAt() !== null || !$this->endsSoon($pause) || $today >= $pause->resumeDay()) {
				continue;
			}
			$member = $this->members->findOrNull($pause->getMemberId());
			if ($member === null || $member->isRedacted() || ($member->getLeftAt() !== null && $member->getLeftAt() < $pause->resumeDay())) {
				continue; // Nach der Pause fällt kein Beitrag mehr an.
			}
			$mail = $this->mailer->send($member, 'memberPauseEnd', fn (IL10N $l): array => $this->endText($pause, $l));
			if ($mail !== MemberNoticeMailer::FAILED) {
				$pause->setEndNotifiedAt($this->now());
				$this->mapper->update($pause);
			}
			$sent += $mail === MemberNoticeMailer::SENT ? 1 : 0;
		}
		return $sent;
	}

	/**
	 * Beiträge, die trotz Pause bestehen: ihr Zeitraum reicht in die Pause, sie
	 * waren aber schon angekündigt, fällig oder bezahlt. Bei einer vergangenen
	 * Pause leer: dort fragt niemand mehr danach.
	 *
	 * @return list<array{description:string, amountCents:int, paid:bool}>
	 */
	public function keptClaims(MemberPause $pause): array {
		if (!$pause->isCurrentAt($this->currentMonth())) {
			return [];
		}
		$claims = [];
		foreach ($this->openItems->findByMember($pause->getMemberId()) as $item) {
			$from = $item->getPeriodStart();
			$to = $item->getPeriodEnd();
			if ($item->getAssignmentId() === null || $item->getType() === OpenItem::TYPE_DONATION || $from === null || $to === null || $item->getAmountCents() <= 0
				|| $to < $pause->firstDay() || ($pause->lastDay() !== null && $from > $pause->lastDay())) {
				continue;
			}
			$state = ClaimStateResolver::resolveForItem($item);
			if ($state === ClaimStateResolver::STATE_CANCELLED || $item->getStatus() === 'waived') {
				continue;
			}
			$claims[] = [
				'description' => (string)$item->getDescription(),
				'amountCents' => $item->getAmountCents(),
				'paid' => $state === ClaimStateResolver::STATE_SETTLED,
			];
		}
		return $claims;
	}

	/** @return array{subject: string, paragraphs: list<string>} */
	private function startText(MemberPause $pause, IL10N $l): array {
		$start = self::monthLabel($pause->getStartMonth(), $l);
		$paragraphs = [$l->t('der Vorstand hat für Sie eine Beitragspause eingetragen. Sie beginnt im %s. Solange sie dauert, zahlen Sie keinen Beitrag.', [$start])];
		$paragraphs[] = $pause->getEndMonth() !== null
			? $this->endSentence($pause, $l)
			: $l->t('Ein Ende steht noch nicht fest. Sobald es feststeht, bekommen Sie eine Mail.');
		$kept = array_values(array_filter($this->keptClaims($pause), static fn (array $claim): bool => !$claim['paid']));
		if ($kept !== []) {
			$paragraphs[] = $l->t('Schon angekündigt und davon nicht betroffen: %s.', [implode('; ', array_map(
				fn (array $claim): string => $claim['description'] . ', ' . $this->currency->format($claim['amountCents']),
				$kept,
			))]);
		}
		$paragraphs[] = $l->t('Bei Fragen wenden Sie sich bitte an den Vorstand.');
		return ['subject' => $l->t('Ihr Beitrag pausiert ab %s', [$start]), 'paragraphs' => $paragraphs];
	}

	/** @return array{subject: string, paragraphs: list<string>} */
	private function endText(MemberPause $pause, IL10N $l): array {
		if ($pause->getEndMonth() === null) {
			return [
				'subject' => $l->t('Ihre Beitragspause läuft weiter'),
				'paragraphs' => [
					$l->t('das bisherige Ende Ihrer Beitragspause gilt nicht mehr. Sie zahlen weiterhin keinen Beitrag. Sobald ein neues Ende feststeht, bekommen Sie eine Mail.'),
					$l->t('Bei Fragen wenden Sie sich bitte an den Vorstand.'),
				],
			];
		}
		return [
			'subject' => $l->t('Ihre Beitragspause endet mit dem %s', [self::monthLabel($pause->getEndMonth(), $l)]),
			'paragraphs' => [
				$this->endSentence($pause, $l),
				$l->t('Bei Fragen wenden Sie sich bitte an den Vorstand.'),
			],
		];
	}

	private function endSentence(MemberPause $pause, IL10N $l): string {
		return $l->t('Ihre Beitragspause dauert bis einschließlich %1$s. Ab %2$s läuft Ihr Beitrag wieder wie vorher.', [
			self::monthLabel((string)$pause->getEndMonth(), $l),
			self::monthLabel(substr((string)$pause->resumeDay(), 0, 7), $l),
		]);
	}

	/** „April 2027“ in der Sprache von $l. */
	private static function monthLabel(string $month, IL10N $l): string {
		return (string)PeriodLabel::months($month . '-01', (new \DateTimeImmutable($month . '-01'))->format('Y-m-t'), $l);
	}

	/** Hat die eben verschickte Mail schon alles gesagt, erinnert der Tageslauf nicht noch einmal. */
	private function rememberEndNotice(MemberPause $pause, string $mail): MemberPause {
		if ($mail !== MemberNoticeMailer::SENT || !$this->endsSoon($pause)) {
			return $pause;
		}
		$pause->setEndNotifiedAt($this->now());
		return $this->mapper->update($pause);
	}

	private function endsSoon(MemberPause $pause): bool {
		$lastDay = $pause->lastDay();
		return $lastDay !== null
			&& $this->clock->today() >= (new \DateTimeImmutable($lastDay))->modify('-' . self::END_NOTICE_DAYS . ' days')->format('Y-m-d');
	}

	private function assertCurrent(MemberPause $pause): void {
		if (!$pause->isCurrentAt($this->currentMonth())) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Pause ist schon vorbei.'));
		}
	}

	private function assertEnd(?string $endMonth, string $earliest): void {
		if ($endMonth === null) {
			return;
		}
		$this->assertMonth($endMonth);
		if ($endMonth < $earliest) {
			throw new \InvalidArgumentException($this->l10n->t('Der letzte Pausenmonat liegt zu früh: Er ist frühestens der laufende Monat und nie vor dem Beginn.'));
		}
	}

	private function assertMonth(string $month): void {
		if (preg_match(self::MONTH, $month) !== 1) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte einen gültigen Monat angeben (JJJJ-MM).'));
		}
	}

	private function currentMonth(): string {
		return substr($this->clock->today(), 0, 7);
	}

	private function now(): string {
		return $this->time->getDateTime()->format(\DateTime::ATOM);
	}
}
