<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Nummernkreis für fortlaufende Rechnungsnummern. Pro Art (`rechnung`,
 * `storno`) genau eine Zeile. Das Muster enthält Platzhalter `{JJJJ}` (Jahr),
 * `{MM}` (Monat) und `{NNNN}` (Zähler, Länge über `padding`), z. B.
 * `RE-{JJJJ}-{NNNN}`. Der Zähler beginnt jährlich, monatlich oder nie neu.
 *
 * `nextNo` gehört zum Zeitraum `counterKey` (dem der zuletzt vergebenen
 * Nummer). Die Stände anderer, schon benutzter Zeiträume stehen in
 * `periodCounters` (#392), damit etwa 2026 und 2027 nebeneinander laufen.
 *
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method string getPrefixPattern()
 * @method void setPrefixPattern(string $prefixPattern)
 * @method int getPadding()
 * @method void setPadding(int $padding)
 * @method string getResetMode()
 * @method void setResetMode(string $resetMode)
 * @method int getNextNo()
 * @method void setNextNo(int $nextNo)
 * @method string|null getCounterKey()
 * @method void setCounterKey(?string $counterKey)
 * @method string|null getLastIssuedAt()
 * @method void setLastIssuedAt(?string $lastIssuedAt)
 * @method string|null getPeriodCounters()
 * @method void setPeriodCounters(?string $periodCounters)
 */
class NumberRange extends Entity implements \JsonSerializable {
	public const KIND_INVOICE = 'rechnung';
	public const KIND_CREDIT = 'storno';
	/** Auslagenanträge: `AUSL-{JJJJ}-{NNNN}`, vergeben beim Einreichen. */
	public const KIND_REIMBURSEMENT = 'auslage';
	/** Zuwendungsbestätigungen (Issue #10): `ZB-{JJJJ}-{NNNN}`, vergeben beim Ausstellen. */
	public const KIND_DONATION_RECEIPT = 'zuwendung';
	/** Die Kreise der Rechnungsstellung (Einstellungen → Rechnungen). */
	public const INVOICE_KINDS = [self::KIND_INVOICE, self::KIND_CREDIT];
	public const KINDS = [self::KIND_INVOICE, self::KIND_CREDIT, self::KIND_REIMBURSEMENT, self::KIND_DONATION_RECEIPT];

	public const RESET_YEARLY = 'yearly';
	public const RESET_MONTHLY = 'monthly';
	public const RESET_NEVER = 'never';
	public const RESET_MODES = [self::RESET_YEARLY, self::RESET_MONTHLY, self::RESET_NEVER];

	protected $kind;
	protected $prefixPattern;
	protected $padding = 4;
	protected $resetMode = self::RESET_YEARLY;
	protected $nextNo = 1;
	protected $counterKey;
	protected $lastIssuedAt;
	/** JSON: Zeitraum (`2026`, `2026-11`) => nächster Zählerstand. */
	protected $periodCounters;

	public function __construct() {
		$this->addType('padding', 'integer');
		$this->addType('nextNo', 'integer');
	}

	/** @return array<string, int> Zeitraum => nächster Zählerstand, ohne den laufenden Zeitraum */
	public function periodCountersMap(): array {
		$raw = json_decode((string)$this->periodCounters, true);
		$map = [];
		foreach (is_array($raw) ? $raw : [] as $key => $no) {
			if (is_int($no) && $no >= 1) {
				$map[(string)$key] = $no;
			}
		}
		return $map;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'kind' => $this->kind,
			'prefixPattern' => $this->prefixPattern,
			'padding' => $this->padding,
			'resetMode' => $this->resetMode,
			'nextNo' => $this->nextNo,
			'counterKey' => $this->counterKey,
			'lastIssuedAt' => $this->lastIssuedAt,
		];
	}
}
