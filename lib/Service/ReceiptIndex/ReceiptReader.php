<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\EInvoice\EInvoiceException;
use OCA\Vereinsbuchhaltung\Service\EInvoice\InvoiceSuiteEInvoiceWriter;
use OCA\Vereinsbuchhaltung\Service\Text\SafeXml;
use PrinsFrank\PdfParser\PdfParser;
use Psr\Log\LoggerInterface;

/**
 * Liest eine einzelne Belegdatei und liefert die Merkmale für die
 * Belegvorschläge: Referenz-Kerne aus dem Dateinamen, bei PDFs bis 15 MB aus
 * der E-Rechnung (ZUGFeRD) oder aus der Textebene. Bilder und große Dateien
 * zählen nur über den Dateinamen. Ein Fehler beim Lesen wirft nie, er ergibt
 * den Status `unreadable`.
 */
class ReceiptReader {
	/** Ändern sich die Leseregeln, hochzählen: dann werden alle Belege neu gelesen. */
	public const VERSION = 1;

	public const MAX_PDF_BYTES = 15 * 1024 * 1024;
	public const MAX_TEXT_CHARS = 200000;
	public const MIN_VISIBLE_CHARS = 20;
	public const MAX_VENDOR_CHARS = 120;
	/**
	 * Höchste Laufzeit für das Lesen eines PDFs. Der PDF-Parser durchläuft einen
	 * Seitenbaum mit mehrfach verwiesenen Teilbäumen exponentiell; ein 10 KB
	 * großes PDF reicht, um ihn ohne Ende rechnen zu lassen. Im Cron gilt sonst
	 * gar keine Grenze (set_time_limit(0)). Das Überschreiten beendet den
	 * Prozess; der vorher abgelegte Platzhalter ({@see nameOnly()}) verhindert,
	 * dass dieselbe Datei erneut versucht wird.
	 */
	public const MAX_READ_SECONDS = 20;

	private const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
	private const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
	private const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

	/** @var \Closure(): \DateTimeImmutable */
	private \Closure $today;

	/** @param ?\Closure(): \DateTimeImmutable $today für Tests; sonst die aktuelle Zeit */
	public function __construct(
		private ?InvoiceSuiteEInvoiceWriter $eInvoice = null,
		?\Closure $today = null,
		private ?LoggerInterface $logger = null,
	) {
		$this->today = $today ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable(ClubClock::todayFromSystemClock());
	}

	/**
	 * @param \Closure(): string $content liefert die Bytes; wird nur bei PDFs bis 15 MB aufgerufen
	 */
	public function read(string $fileName, string $mime, int $size, \Closure $content): ReceiptFacts {
		$nameRefs = ReceiptFeatures::refs(self::stripExtension($fileName));
		$isPdf = $mime === 'application/pdf' || strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'pdf';

		if (!$isPdf || $size > self::MAX_PDF_BYTES) {
			return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, ReceiptFacts::STATUS_SKIPPED, $nameRefs, $nameRefs);
		}

		$canLimit = \function_exists('set_time_limit');
		$previousLimit = (int)ini_get('max_execution_time');
		if ($canLimit) {
			set_time_limit(self::MAX_READ_SECONDS);
		}
		try {
			$bytes = $content();
			// Die gemeldete Größe kann veraltet sein: Zu Großes nie parsen (Speicher, Laufzeit).
			if (strlen($bytes) > self::MAX_PDF_BYTES) {
				return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, ReceiptFacts::STATUS_SKIPPED, $nameRefs, $nameRefs);
			}
			return $this->readEInvoice($bytes, $nameRefs) ?? $this->readText($bytes, $nameRefs);
		} catch (\Throwable $e) {
			$this->logger?->debug('Beleg {file} nicht lesbar: {message}', [
				'app' => Application::APP_ID,
				'file' => $fileName,
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
			return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, ReceiptFacts::STATUS_UNREADABLE, $nameRefs, $nameRefs);
		} finally {
			// Startet den Zeitgeber neu; zwischen den Dateien hat der Index sein eigenes Zeitbudget.
			if ($canLimit) {
				set_time_limit($previousLimit);
			}
		}
	}

	/**
	 * Merkmale allein aus dem Dateinamen, ohne die Datei zu öffnen. Der Index
	 * legt sie als Platzhalter ab, bevor er liest: stirbt der Prozess beim
	 * Lesen (Speicher, Zeitlimit), bleibt so eine nicht erneut versuchte Zeile.
	 */
	public static function nameOnly(string $fileName, string $status = ReceiptFacts::STATUS_UNREADABLE): ReceiptFacts {
		$nameRefs = ReceiptFeatures::refs(self::stripExtension($fileName));
		return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, $status, $nameRefs, $nameRefs);
	}

	/**
	 * @param list<string> $nameRefs
	 */
	private function readEInvoice(string $bytes, array $nameRefs): ?ReceiptFacts {
		$doc = $this->loadInvoiceXml($bytes);
		if ($doc === null) {
			return null;
		}

		$invoiceNo = self::first($doc, '//rsm:ExchangedDocument/ram:ID');
		$issueDate = self::isoDate(self::first($doc, '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString'));
		$gross = self::first($doc, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount');
		$totalCents = $gross !== null && is_numeric($gross) ? (int)round((float)$gross * 100) : null;
		$vendor = self::first($doc, '//ram:SellerTradeParty/ram:Name');
		if ($vendor !== null) {
			$vendor = mb_substr($vendor, 0, self::MAX_VENDOR_CHARS);
		}
		if ($invoiceNo === null && $totalCents === null) {
			return null;
		}

		$refs = $nameRefs;
		foreach ($invoiceNo !== null ? ReceiptFeatures::refs($invoiceNo) : [] as $core) {
			if (!in_array($core, $refs, true)) {
				$refs[] = $core;
			}
		}
		$amounts = $totalCents !== null && $totalCents > 0 ? [$totalCents] : [];

		return new ReceiptFacts(
			ReceiptFacts::SOURCE_EINVOICE,
			ReceiptFacts::STATUS_OK,
			array_slice($refs, 0, ReceiptFeatures::MAX_REFS),
			$nameRefs,
			$amounts,
			$issueDate !== null ? [$issueDate] : [],
			$invoiceNo !== null ? mb_substr($invoiceNo, 0, 64) : null,
			$totalCents,
			$issueDate,
			$vendor,
		);
	}

	/** Das eingebettete Rechnungs-XML, mit registrierten Namensräumen; null, wenn keines da ist. */
	private function loadInvoiceXml(string $bytes): ?\SimpleXMLElement {
		try {
			$xml = ($this->eInvoice ??= new InvoiceSuiteEInvoiceWriter())->extractXml($bytes);
		} catch (EInvoiceException) {
			return null; // kein eingebettetes XML: weiter mit der Textebene
		}

		$doc = SafeXml::load($xml);
		if ($doc === null) {
			return null;
		}
		$doc->registerXPathNamespace('rsm', self::NS_RSM);
		$doc->registerXPathNamespace('ram', self::NS_RAM);
		$doc->registerXPathNamespace('udt', self::NS_UDT);
		return $doc;
	}

	/**
	 * Liest eine Datei ausführlich für die Buchungsvorbelegung: E-Rechnung,
	 * sonst PDF-Text. Wirft nie; was kein PDF ist, zu groß ist oder sich nicht
	 * lesen lässt, ergibt {@see ReceiptDetails::none()}.
	 */
	public function readDetails(string $fileName, string $mime, string $bytes): ReceiptDetails {
		$isPdf = $mime === 'application/pdf' || strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'pdf';
		if (!$isPdf || strlen($bytes) > self::MAX_PDF_BYTES) {
			return ReceiptDetails::none();
		}

		$canLimit = \function_exists('set_time_limit');
		$previousLimit = (int)ini_get('max_execution_time');
		if ($canLimit) {
			set_time_limit(self::MAX_READ_SECONDS);
		}
		try {
			return $this->detailsFromEInvoice($bytes) ?? $this->detailsFromText($bytes);
		} catch (\Throwable $e) {
			$this->logger?->debug('Beleg {file} nicht lesbar: {message}', [
				'app' => Application::APP_ID,
				'file' => $fileName,
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
			return ReceiptDetails::none();
		} finally {
			if ($canLimit) {
				set_time_limit($previousLimit);
			}
		}
	}

	private function detailsFromEInvoice(string $bytes): ?ReceiptDetails {
		$doc = $this->loadInvoiceXml($bytes);
		if ($doc === null) {
			return null;
		}

		$invoiceNo = self::first($doc, '//rsm:ExchangedDocument/ram:ID');
		$gross = self::first($doc, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount');
		$amountCents = $gross !== null && is_numeric($gross) ? (int)round((float)$gross * 100) : null;
		if ($invoiceNo === null && $amountCents === null) {
			return null;
		}

		$vendor = self::first($doc, '//ram:SellerTradeParty/ram:Name');
		$iban = self::first($doc, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount/ram:IBANID');

		return new ReceiptDetails(
			ReceiptDetails::SOURCE_EINVOICE,
			$amountCents,
			self::first($doc, '//ram:ApplicableHeaderTradeSettlement/ram:InvoiceCurrencyCode'),
			self::isoDate(self::first($doc, '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString')),
			$vendor !== null ? mb_substr($vendor, 0, self::MAX_VENDOR_CHARS) : null,
			$invoiceNo !== null ? mb_substr($invoiceNo, 0, ReceiptTextFields::MAX_INVOICE_NO) : null,
			self::vatByRate($doc),
			$iban !== null ? strtoupper((string)preg_replace('/\s+/', '', $iban)) : null,
			self::first($doc, '//rsm:ExchangedDocument/ram:TypeCode'),
		);
	}

	private function detailsFromText(string $bytes): ReceiptDetails {
		Application::loadComposerAutoloader();
		$text = (new PdfParser())->parseString($bytes)->getText();
		$text = mb_substr($text, 0, self::MAX_TEXT_CHARS);
		if (mb_strlen((string)preg_replace('/\s+/u', '', $text)) < self::MIN_VISIBLE_CHARS) {
			return ReceiptDetails::none();
		}

		$ibans = ReceiptTextFields::ibanCandidates($text);
		$total = ReceiptTextFields::totalWithCurrency($text);
		return new ReceiptDetails(
			ReceiptDetails::SOURCE_TEXT,
			$total['cents'] ?? null,
			$total['currency'] ?? null,
			ReceiptTextFields::date($text, ($this->today)()),
			null,
			ReceiptTextFields::invoiceNo($text),
			[],
			count($ibans) === 1 ? $ibans[0] : null,
			null,
			$text,
		);
	}

	/**
	 * Umsatzsteuer aus dem Kopf der Rechnung, Positionen gleichen Satzes zusammengezählt.
	 *
	 * @return list<array{ratePercent: float, cents: int}>
	 */
	private static function vatByRate(\SimpleXMLElement $doc): array {
		$nodes = $doc->xpath('//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax');
		$byRate = [];
		foreach (is_array($nodes) ? $nodes : [] as $node) {
			$node->registerXPathNamespace('ram', self::NS_RAM);
			$rate = self::first($node, 'ram:RateApplicablePercent');
			$amount = self::first($node, 'ram:CalculatedAmount');
			if ($rate === null || $amount === null || !is_numeric($rate) || !is_numeric($amount)) {
				continue;
			}
			$key = (string)(float)$rate;
			$byRate[$key] = ($byRate[$key] ?? 0) + (int)round((float)$amount * 100);
		}

		$vat = [];
		foreach ($byRate as $rate => $cents) {
			$vat[] = ['ratePercent' => (float)$rate, 'cents' => $cents];
		}
		return $vat;
	}

	/**
	 * @param list<string> $nameRefs
	 */
	private function readText(string $bytes, array $nameRefs): ReceiptFacts {
		// pdfparser liegt in vendor/, das Nextcloud nicht selbst lädt (#265).
		Application::loadComposerAutoloader();
		$text = (new PdfParser())->parseString($bytes)->getText();
		$text = mb_substr($text, 0, self::MAX_TEXT_CHARS);

		if (mb_strlen((string)preg_replace('/\s+/u', '', $text)) < self::MIN_VISIBLE_CHARS) {
			return new ReceiptFacts(ReceiptFacts::SOURCE_NAME, ReceiptFacts::STATUS_NO_TEXT, $nameRefs, $nameRefs);
		}

		$refs = $nameRefs;
		foreach (ReceiptFeatures::refs($text) as $core) {
			if (!in_array($core, $refs, true)) {
				$refs[] = $core;
			}
		}

		return new ReceiptFacts(
			ReceiptFacts::SOURCE_TEXT,
			ReceiptFacts::STATUS_OK,
			array_slice($refs, 0, ReceiptFeatures::MAX_REFS),
			$nameRefs,
			ReceiptFeatures::amounts($text),
			ReceiptFeatures::dates($text, ($this->today)()),
		);
	}

	private static function stripExtension(string $fileName): string {
		$dot = strrpos($fileName, '.');
		return $dot === false || $dot === 0 ? $fileName : substr($fileName, 0, $dot);
	}

	private static function first(\SimpleXMLElement $doc, string $xpath): ?string {
		$nodes = $doc->xpath($xpath);
		if (!is_array($nodes) || $nodes === []) {
			return null;
		}
		$value = trim((string)$nodes[0]);
		return $value === '' ? null : $value;
	}

	/** Format 102 (JJJJMMTT) → ISO; sonst null. */
	private static function isoDate(?string $raw): ?string {
		if ($raw === null || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $raw, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return null;
		}
		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}
}
