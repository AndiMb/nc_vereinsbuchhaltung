<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCP\IAppConfig;

/**
 * Buchungsvorschlag aus einer Datei des Wächter-Ordners (Spec §6.1).
 *
 * Liest genau eine Datei frisch, sichert sich vorher über den Belegindex gegen
 * kaputte PDFs ab und prüft jedes Feld vor der Ausgabe. Ein ungültiges Feld
 * wird leer, der Rest bleibt; bei jedem Lesefehler ist der Vorschlag leer.
 */
class ReceiptProposalService {
	/** Betrag in Cent: unter 10 Mio. Euro. */
	private const MAX_CENTS = 1_000_000_000;
	private const MAX_VAT_RATE = 30.0;
	private const MAX_AGE_YEARS = 10;
	/** Belegarten Gutschrift (UNTDID 1001): 261 selbstfakturiert, 381 Gutschrift, 396 Factoring, 532 Spediteur. */
	private const TYPES_CREDIT_NOTE = ['261', '381', '396', '532'];

	public function __construct(
		private AttachmentStorageService $storage,
		private AttachmentWatchFolderService $watchFolder,
		private ReceiptIndexService $index,
		private ReceiptReader $reader,
		private ReceiptAccountSuggester $suggester,
		private IAppConfig $config,
		private ClubCurrency $currency,
		private IbanValidator $ibanValidator,
		private ClubClock $clock,
	) {
	}

	/**
	 * @return array{source:string, amountCents:?int, currency:?string, date:?string, vendor:?string, invoiceNo:?string, vat:list<array{ratePercent:float, cents:int}>, iban:?string, account:?array{id:int, source:string}, foreignCurrency:bool}
	 * @throws \Throwable wenn die Datei nicht im Wächter-Ordner liegt (von fileInFolder)
	 */
	public function propose(string $userId, int $fileId): array {
		if (!$this->storage->isWatchMode()) {
			return self::none();
		}
		$file = $this->watchFolder->fileInFolder($fileId);

		try {
			// Erst der Index (legt den Platzhalter ab), dann erst die Datei öffnen:
			// stirbt der Prozess am PDF, landet der nächste Klick im Status-Zweig.
			$facts = $this->index->ensure([
				'fileId' => $file->getId(),
				'name' => $file->getName(),
				'size' => (int)$file->getSize(),
				'mtime' => (int)$file->getMTime(),
				'mime' => $file->getMimetype(),
			]);
			if ($facts->status !== ReceiptFacts::STATUS_OK) {
				return self::none();
			}
			$details = $this->reader->readDetails($file->getName(), $file->getMimetype(), $file->getContent());
		} catch (\Throwable) {
			return self::none();
		}

		if ($details->source === ReceiptDetails::SOURCE_NONE
			|| in_array($details->typeCode, self::TYPES_CREDIT_NOTE, true)
			|| $this->isOwnInvoice($details->vendor)) {
			return self::none();
		}

		$vendor = $details->vendor !== null && trim($details->vendor) !== '' ? $details->vendor : null;
		try {
			$vendor ??= $this->suggester->findVendor($userId, $details->text);
			$account = $this->suggester->suggest($userId, $vendor, $details->text);
		} catch (\Throwable) {
			$account = null;
		}

		$amount = $details->amountCents !== null && $details->amountCents > 0 && $details->amountCents < self::MAX_CENTS
			? $details->amountCents : null;
		$currency = $details->currency !== null && $details->currency !== '' ? strtoupper($details->currency) : null;

		return [
			'source' => $details->source,
			'amountCents' => $amount,
			'currency' => $currency,
			'date' => $this->plausibleDate($details->date),
			'vendor' => $vendor,
			'invoiceNo' => $details->invoiceNo,
			'vat' => $amount === null ? [] : self::validVat($details->vat, $amount),
			'iban' => $this->validIban($details->iban),
			'account' => $account,
			'foreignCurrency' => $currency !== null && $currency !== $this->currency->code(),
		];
	}

	/** @return array{source:'none', amountCents:null, currency:null, date:null, vendor:null, invoiceNo:null, vat:array{}, iban:null, account:null, foreignCurrency:false} */
	private static function none(): array {
		return ['source' => 'none', 'amountCents' => null, 'currency' => null, 'date' => null, 'vendor' => null,
			'invoiceNo' => null, 'vat' => [], 'iban' => null, 'account' => null, 'foreignCurrency' => false];
	}

	/** Der Verein selbst als Verkäufer: eine Ausgangsrechnung, keine Eingangsrechnung. */
	private function isOwnInvoice(?string $vendor): bool {
		$club = ReceiptTextFields::normalizeVendor(trim($this->config->getValueString(Application::APP_ID, 'club_name', '')));
		return $club !== '' && $vendor !== null && ReceiptTextFields::normalizeVendor($vendor) === $club;
	}

	/** Gültiges ISO-Datum, nicht nach heute (Vereinszone), nicht älter als 10 Jahre. */
	private function plausibleDate(?string $date): ?string {
		if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
			return null;
		}
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			return null;
		}
		$today = $this->clock->now();
		$oldest = $today->modify('-' . self::MAX_AGE_YEARS . ' years')->format('Y-m-d');
		return $date <= $today->format('Y-m-d') && $date >= $oldest ? $date : null;
	}

	/**
	 * Alles oder nichts: Satz 0–30 %, Beträge nicht negativ, Summe höchstens der
	 * Betrag. Sonst ist die ganze Liste unsicher und bleibt leer.
	 *
	 * @param list<array{ratePercent: float, cents: int}> $vat
	 * @return list<array{ratePercent: float, cents: int}>
	 */
	private static function validVat(array $vat, int $amountCents): array {
		$sum = 0;
		foreach ($vat as $line) {
			if ($line['ratePercent'] < 0 || $line['ratePercent'] > self::MAX_VAT_RATE || $line['cents'] < 0) {
				return [];
			}
			$sum += $line['cents'];
		}
		return $sum <= $amountCents ? $vat : [];
	}

	/** Format über den IbanValidator, dazu die Prüfziffer (mod 97), die er bewusst nicht rechnet. */
	private function validIban(?string $iban): ?string {
		if ($iban === null) {
			return null;
		}
		try {
			$normalized = $this->ibanValidator->validate($iban);
		} catch (\InvalidArgumentException) {
			return null;
		}
		return $normalized !== null && self::checksumOk($normalized) ? $normalized : null;
	}

	private static function checksumOk(string $iban): bool {
		$moved = substr($iban, 4) . substr($iban, 0, 4);
		$digits = '';
		foreach (str_split($moved) as $char) {
			$digits .= ctype_alpha($char) ? (string)(ord($char) - 55) : $char;
		}
		$rest = 0;
		foreach (str_split($digits, 7) as $chunk) {
			$rest = (int)($rest . $chunk) % 97;
		}
		return $rest === 1;
	}
}
