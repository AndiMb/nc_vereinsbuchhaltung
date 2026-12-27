<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Beitragspause eines Mitglieds: volle Kalendermonate, in denen kein Beitrag
 * anfällt. `endMonth` ist der letzte Pausenmonat, null = noch offen.
 *
 * Eine vor ihrem Beginn zurückgenommene Pause bleibt als Zeile stehen, ihr Ende
 * liegt dann vor ihrem Beginn (wie bei zurückgenommenen Zuweisungen): die
 * Forderungserzeugung muss wissen, dass ein schon angekündigter Beitrag an
 * dieser Stelle gekürzt wurde und danach weiterzurechnen ist
 * ({@see \OCA\Vereinsbuchhaltung\Service\PausePlan}).
 *
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method string getStartMonth()
 * @method void setStartMonth(string $startMonth)
 * @method string|null getEndMonth()
 * @method void setEndMonth(?string $endMonth)
 * @method string|null getEndNotifiedAt()
 * @method void setEndNotifiedAt(?string $endNotifiedAt)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 */
class MemberPause extends Entity implements \JsonSerializable {
	protected $memberId;
	/** JJJJ-MM */
	protected $startMonth;
	/** JJJJ-MM, letzter Pausenmonat */
	protected $endMonth;
	/** Wann das Mitglied von genau diesem Ende erfahren hat (kurz vorher); null = steht noch aus. */
	protected $endNotifiedAt;
	protected $createdAt;

	public function __construct() {
		$this->addType('memberId', 'integer');
	}

	public function isWithdrawn(): bool {
		return $this->endMonth !== null && $this->endMonth < $this->startMonth;
	}

	/** Läuft oder kommt noch: das ist die eine Pause, die ein Mitglied haben kann. */
	public function isCurrentAt(string $month): bool {
		return !$this->isWithdrawn() && ($this->endMonth === null || $this->endMonth >= $month);
	}

	/** Erster Tag der Pause. */
	public function firstDay(): string {
		return $this->startMonth . '-01';
	}

	/** Letzter Tag der Pause, null solange sie offen ist. */
	public function lastDay(): ?string {
		return $this->endMonth !== null ? (new \DateTimeImmutable($this->endMonth . '-01'))->format('Y-m-t') : null;
	}

	/** Erster Tag nach der Pause, null solange sie offen ist. */
	public function resumeDay(): ?string {
		return $this->endMonth !== null ? (new \DateTimeImmutable($this->endMonth . '-01'))->modify('+1 month')->format('Y-m-d') : null;
	}

	public function covers(string $day): bool {
		$month = substr($day, 0, 7);
		return !$this->isWithdrawn() && $this->startMonth <= $month && ($this->endMonth === null || $month <= $this->endMonth);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'memberId' => $this->memberId,
			'startMonth' => $this->startMonth,
			'endMonth' => $this->endMonth,
			'resumeDay' => $this->resumeDay(),
		];
	}
}
