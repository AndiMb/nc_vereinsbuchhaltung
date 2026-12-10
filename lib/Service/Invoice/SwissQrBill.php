<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Invoice;

/**
 * Schweizer QR-Rechnung (Issue #425): die Angaben eines Zahlteils und der
 * Inhalt seines Swiss QR Code. Reine Wertlogik – das Zeichnen übernimmt
 * {@see SwissQrBillSlip}.
 *
 * Maßgeblich sind die „Swiss Implementation Guidelines QR-bill“ von SIX
 * (v2.4, gültig ab 14.11.2026; v2.3 gilt bis November 2027 weiter und
 * unterscheidet sich nur darin, dass die QR-IBAN dort auch Euro kennt):
 *
 * - nur strukturierte Adressen (Typ „S“); die Hausnummer darf in der
 *   Strassenzeile stehen (IG 4.3.1), so führt die App ihre Anschriften;
 * - eine QR-IBAN verlangt eine QR-Referenz (QRR, nur CHF), eine gewöhnliche
 *   IBAN erlaubt nur die Creditor Reference (SCOR, ISO 11649) oder keine (NON);
 * - Zeichensatz: Latin (U+0020–007E, U+00A0–017F), Ș ș Ț ț und €.
 */
final class SwissQrBill {

	public const TYPE_QRR = 'QRR';
	public const TYPE_SCOR = 'SCOR';
	public const TYPE_NON = 'NON';

	/** Höchstbetrag eines Zahlteils: 999 999 999.99. */
	private const MAX_AMOUNT_CENTS = 99999999999;
	/** Tabelle für Modulo 10 rekursiv (IG Annex B). */
	private const MOD10_TABLE = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];

	/**
	 * @param array{name: string, street: string, postalCode: string, city: string, country: string} $creditor
	 * @param array{name: string, street: string, postalCode: string, city: string, country: string}|null $debtor null = Feld zum Ausfüllen
	 */
	private function __construct(
		public readonly string $iban,
		public readonly array $creditor,
		public readonly ?array $debtor,
		public readonly string $currency,
		public readonly int $amountCents,
		public readonly string $referenceType,
		public readonly string $reference,
		public readonly string $message,
	) {
	}

	/**
	 * Der Zahlteil zu einer Rechnung – oder null, wenn sie keinen bekommt:
	 * Verein nicht in der Schweiz oder Liechtenstein, keine IBAN von dort,
	 * andere Währung als CHF oder EUR, kein positiver Betrag, unvollständige
	 * Anschrift des Vereins, oder eine QR-IBAN, zu der sich keine QR-Referenz
	 * bilden lässt.
	 *
	 * @param array<string, mixed> $issuer Angaben des Vereins (InvoiceSettings::issuer())
	 * @param array{iban: string, bic: string, holder: string} $bank
	 * @param array<string, mixed> $debtor Empfänger der Rechnung
	 * @param string|null $number Rechnungsnummer; null beim Entwurf
	 * @param string|null $creditorReference RF-Referenz der Rechnung (ISO 11649), falls sie eine führt
	 */
	public static function forInvoice(array $issuer, array $bank, array $debtor, string $currency, int $amountCents, ?string $number, ?string $creditorReference): ?self {
		$country = strtoupper(trim((string)($issuer['country'] ?? '')));
		$iban = strtoupper((string)preg_replace('/\s+/', '', (string)($bank['iban'] ?? '')));
		$currency = strtoupper(trim($currency));
		if (!in_array($country, ['CH', 'LI'], true)
			|| preg_match('/^(CH|LI)\d{2}[0-9A-Z]{17}$/', $iban) !== 1
			|| !in_array($currency, ['CHF', 'EUR'], true)
			|| $amountCents <= 0 || $amountCents > self::MAX_AMOUNT_CENTS) {
			return null;
		}
		$creditor = self::address(['name' => $bank['holder'] ?? ''] + $issuer, $country);
		if ($creditor === null) {
			return null;
		}

		$number = trim((string)$number);
		if (self::isQrIban($iban)) {
			$reference = $currency === 'CHF' ? self::qrReference($number) : null;
			if ($reference === null) {
				return null;
			}
			$type = self::TYPE_QRR;
		} elseif ($creditorReference !== null && CreditorReference::isValid($creditorReference)) {
			$type = self::TYPE_SCOR;
			$reference = strtoupper((string)preg_replace('/\s+/', '', $creditorReference));
		} else {
			$type = self::TYPE_NON;
			$reference = '';
		}

		return new self($iban, $creditor, self::address($debtor, $country), $currency, $amountCents, $type, $reference, self::clean($number, 140));
	}

	/** QR-IBAN: die Instituts-Identifikation (Stellen 5–9) liegt zwischen 30000 und 31999. */
	public static function isQrIban(string $iban): bool {
		$iid = (int)substr((string)preg_replace('/\s+/', '', $iban), 4, 5);
		return $iid >= 30000 && $iid <= 31999;
	}

	/**
	 * QR-Referenz aus den Ziffern einer Nummer: links mit Nullen auf 26
	 * Stellen aufgefüllt, dazu die Prüfziffer (Modulo 10 rekursiv). Null, wenn
	 * die Nummer keine Ziffer ungleich null enthält oder mehr als 26 Ziffern hat.
	 */
	public static function qrReference(string $number): ?string {
		$digits = (string)preg_replace('/\D+/', '', $number);
		if ($digits === '' || strlen($digits) > 26 || trim($digits, '0') === '') {
			return null;
		}
		$digits = str_pad($digits, 26, '0', STR_PAD_LEFT);
		$carry = 0;
		foreach (str_split($digits) as $digit) {
			$carry = self::MOD10_TABLE[($carry + (int)$digit) % 10];
		}
		return $digits . ((10 - $carry) % 10);
	}

	/** Inhalt des Swiss QR Code: 31 Zeilen, mit LF getrennt, ohne Zeilenende nach „EPD“. */
	public function payload(): string {
		$none = ['', '', '', '', '', '', ''];
		return implode("\n", [
			'SPC', '0200', '1',
			$this->iban,
			...self::addressFields($this->creditor),
			// Endgültiger Zahlungsempfänger: für künftige Verwendung, bleibt leer.
			...$none,
			sprintf('%d.%02d', intdiv($this->amountCents, 100), $this->amountCents % 100),
			$this->currency,
			...($this->debtor !== null ? self::addressFields($this->debtor) : $none),
			$this->referenceType,
			$this->reference,
			$this->message,
			'EPD',
		]);
	}

	/** IBAN in Vierergruppen: `CH58 0079 1123 0008 8901 2`. */
	public function printedIban(): string {
		return trim(chunk_split($this->iban, 4, ' '));
	}

	/** Betrag wie auf dem Zahlteil: Leerzeichen als Tausendertrenner, Punkt vor den Rappen. */
	public function printedAmount(): string {
		return number_format(intdiv($this->amountCents, 100), 0, '.', ' ') . sprintf('.%02d', $this->amountCents % 100);
	}

	/** Referenz zum Lesen: QR-Referenz in 2+5×5, Creditor Reference in Vierergruppen; leer ohne Referenz. */
	public function printedReference(): string {
		return match ($this->referenceType) {
			self::TYPE_QRR => substr($this->reference, 0, 2) . ' ' . trim(chunk_split(substr($this->reference, 2), 5, ' ')),
			self::TYPE_SCOR => CreditorReference::format($this->reference),
			default => '',
		};
	}

	/**
	 * Name und Anschrift in Druckzeilen; ein fremdes Land steht als Kürzel vor
	 * der Postleitzahl (`DE-78462 Konstanz`).
	 *
	 * @param array{name: string, street: string, postalCode: string, city: string, country: string} $address
	 * @return list<string>
	 */
	public static function addressLines(array $address): array {
		$town = $address['postalCode'] . ' ' . $address['city'];
		if (!in_array($address['country'], ['CH', 'LI'], true)) {
			$town = $address['country'] . '-' . $town;
		}
		return array_values(array_filter([$address['name'], $address['street'], $town], static fn (string $line): bool => $line !== ''));
	}

	/**
	 * @param array{name: string, street: string, postalCode: string, city: string, country: string} $address
	 * @return list<string> Adresstyp, Name, Strasse, Hausnummer (leer), PLZ, Ort, Land
	 */
	private static function addressFields(array $address): array {
		return ['S', $address['name'], $address['street'], '', $address['postalCode'], $address['city'], $address['country']];
	}

	/**
	 * Strukturierte Adresse; null, wenn Name, Postleitzahl oder Ort fehlen.
	 *
	 * @param array<string, mixed> $source
	 * @return array{name: string, street: string, postalCode: string, city: string, country: string}|null
	 */
	private static function address(array $source, string $defaultCountry): ?array {
		$country = strtoupper(trim((string)($source['country'] ?? '')));
		$address = [
			'name' => self::clean((string)($source['name'] ?? ''), 70),
			'street' => self::clean((string)($source['street'] ?? ''), 70),
			'postalCode' => self::clean((string)($source['postalCode'] ?? ''), 16),
			'city' => self::clean((string)($source['city'] ?? ''), 35),
			'country' => preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : $defaultCountry,
		];
		return $address['name'] === '' || $address['postalCode'] === '' || $address['city'] === '' ? null : $address;
	}

	/** Auf den erlaubten Zeichensatz und die Feldlänge bringen; Umbrüche und Mehrfach-Leerzeichen werden ein Leerzeichen. */
	private static function clean(string $text, int $max): string {
		if (class_exists(\Normalizer::class)) {
			$text = (string)(\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text);
		}
		$text = (string)preg_replace('/\s+/u', ' ', $text);
		$text = (string)preg_replace('/[^\x{0020}-\x{007E}\x{00A0}-\x{017F}\x{0218}-\x{021B}\x{20AC}]/u', '', $text);
		return trim(mb_substr(trim((string)preg_replace('/ {2,}/', ' ', $text)), 0, $max));
	}
}
