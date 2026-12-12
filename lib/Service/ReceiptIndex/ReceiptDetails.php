<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

/**
 * Was ein einzelner Beleg über sich sagt: Felder aus der E-Rechnung oder dem
 * PDF-Text, ungeprüft. Ob die IBAN stimmt oder die Währung passt, entscheidet
 * der Aufrufer. Wurde nichts gelesen, ist `source` `none` und alles leer.
 */
final class ReceiptDetails {
	public const SOURCE_EINVOICE = 'einvoice';
	public const SOURCE_TEXT = 'text';
	public const SOURCE_NONE = 'none';

	/**
	 * @param self::SOURCE_* $source
	 * @param list<array{ratePercent: float, cents: int}> $vat Umsatzsteuer je Satz
	 * @param string $text Text der PDF-Textebene; nur im Speicher, höchstens {@see ReceiptReader::MAX_TEXT_CHARS} Zeichen
	 */
	public function __construct(
		public readonly string $source,
		public readonly ?int $amountCents = null,
		public readonly ?string $currency = null,
		public readonly ?string $date = null,
		public readonly ?string $vendor = null,
		public readonly ?string $invoiceNo = null,
		public readonly array $vat = [],
		public readonly ?string $iban = null,
		public readonly ?string $typeCode = null,
		public readonly string $text = '',
	) {
	}

	public static function none(): self {
		return new self(self::SOURCE_NONE);
	}
}
