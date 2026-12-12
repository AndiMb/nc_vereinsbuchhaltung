<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Vereinswährung (#202): Beträge tragen das Zeichen aus ClubCurrency. Ein
 * festes „€“ oder 'EUR' im Servercode wäre bei CHF falsch. Ausgenommen sind
 * Stellen, die nur bei Euro erreichbar sind (SEPA), gesetzliche Euro-Grenzen,
 * Migrationen und die Standardwerte der Entities.
 */
class CurrencyLiteralGuardTest extends TestCase {

	/** Ganze Dateien, relativ zu lib/. */
	private const ALLOWED_FILES = [
		'Service/ClubCurrency.php',
		'Service/ClubCurrencySwitchGuard.php',
		'Service/EpcQrCodeGenerator.php',
		// Schweizer QR-Rechnung (#425): der Standard kennt genau CHF und EUR, und € gehört zu seinem Zeichensatz.
		'Service/Invoice/SwissQrBill.php',
		// Belegvorbelegung: erkennt Währungszeichen und -codes in fremden Belegen, gibt selbst kein Euro aus.
		'Service/ReceiptIndex/ReceiptTextFields.php',
		'Service/Sepa/PainXmlBuilder.php',
		'Service/Sepa/SepaText.php',
		'Service/Sepa/SepaMatchingService.php',
		'Service/DebitBatchTaskService.php',
		'Service/MandateTaskService.php',
		'Service/ContributionPreNotificationService.php',
		'Db/BankTransaction.php',
		'Db/Invoice.php',
	];

	/**
	 * Einzelne Zeilen, die fachlich Euro meinen: Datei => Textstück. Gesetzliche
	 * Euro-Grenzen und der GiroCode, den es nur für Euro-Rechnungen gibt.
	 */
	private const ALLOWED_LINES = [
		'Service/Export/KassenberichtRenderer.php' => 'Freigrenze',
		'Service/Invoice/InvoicePdfRenderer.php' => "getCurrency()) !== 'EUR'",
		// Die Zuwendungsbestätigung ist ein deutsches Steuerdokument (#10).
		'Service/DonationReceipt/DonationReceiptPdfRenderer.php' => '// Zuwendungsbestätigung',
	];

	public function testKeinFestesEuroImServercode(): void {
		$lib = dirname(__DIR__, 2) . '/lib';
		$hits = [];
		$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($it as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($lib) + 1));
			if (str_starts_with($rel, 'Migration/') || in_array($rel, self::ALLOWED_FILES, true)) {
				continue;
			}
			foreach (file($file->getPathname()) as $no => $line) {
				$code = ltrim($line);
				if (str_starts_with($code, '//') || str_starts_with($code, '*') || str_starts_with($code, '/*')) {
					continue;
				}
				if (!str_contains($line, '€') && !preg_match('/\bEUR\b/', $line)) {
					continue;
				}
				if (isset(self::ALLOWED_LINES[$rel]) && str_contains($line, self::ALLOWED_LINES[$rel])) {
					continue;
				}
				$hits[] = $rel . ':' . ($no + 1) . ': ' . trim($line);
			}
		}
		$this->assertSame([], $hits, "Festes Euro im Servercode – ClubCurrency verwenden:\n" . implode("\n", $hits));
	}
}
