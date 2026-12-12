import { inNextcloud } from './girocode.mjs'

// Belege für die Belegvorbelegung (21-belegordner): eine echte ZUGFeRD-Rechnung
// eines fremden Verkäufers und ein kleines JPG. Beides entsteht im Container
// mit den Klassen der App (wie die Rechnungen des Vereins selbst) bzw. mit gd,
// damit die Datei genau so aussieht, wie sie der Belegleser später vorfindet.

/**
 * ZUGFeRD-PDF (EN 16931) mit einer Position zu 19 %.
 *
 * @param {object} options
 * @param {string} options.seller Name des Rechnungsstellers
 * @param {string} options.number Rechnungsnummer
 * @param {string} options.date Rechnungsdatum (Y-m-d)
 * @param {number} [options.netCents] Nettobetrag in Cent (10000 → brutto 119,00 €)
 * @return {Promise<Buffer>} die PDF-Datei
 */
export async function zugferdPdf({ seller, number, date, netCents = 10000 }) {
	const result = await inNextcloud(String.raw`
\OCA\Vereinsbuchhaltung\AppInfo\Application::loadComposerAutoloader();
[, $seller, $number, $date, $net] = $argv;
$net = (int)$net;
$line = new \OCA\Vereinsbuchhaltung\Db\InvoiceLine();
$line->setPosition(1);
$line->setName('Kursgebühr');
$line->setQuantityE4(10000);
$line->setUnitCode('LS');
$line->setUnitPriceCents($net);
$line->setDiscountBp(0);
$line->setTaxCategory('S');
$line->setTaxRateBp(1900);
$line->setLineNetCents($net);
$totals = \OCA\Vereinsbuchhaltung\Service\InvoiceCalculator::totals([
	['lineNetCents' => $net, 'taxRateBp' => 1900, 'taxCategory' => 'S'],
], \OCA\Vereinsbuchhaltung\Db\Invoice::TAX_REGULAR);
$inv = new \OCA\Vereinsbuchhaltung\Db\Invoice();
$inv->setId(1);
$inv->setKind(\OCA\Vereinsbuchhaltung\Db\Invoice::KIND_INVOICE);
$inv->setNumber($number);
$inv->setIssueDate($date);
$inv->setDeliveryDate($date);
$inv->setDueDate($date);
$inv->setCurrency('EUR');
$inv->setTaxMode(\OCA\Vereinsbuchhaltung\Db\Invoice::TAX_REGULAR);
$inv->setExemptionText('');
$inv->setNetCents($totals['netCents']);
$inv->setTaxCents($totals['taxCents']);
$inv->setGrossCents($totals['grossCents']);
$inv->setNoteHead('vielen Dank für Ihren Auftrag.');
$inv->setPaymentTerms('Zahlbar innerhalb von 14 Tagen ohne Abzug.');
$inv->setBuyerReference('K-17');
$issuer = ['name' => $seller, 'street' => 'Sportweg 5', 'postalCode' => '54321', 'city' => 'Musterstadt', 'country' => 'DE',
	'taxNumber' => '98/765/43210', 'vatId' => 'DE123456789', 'registerCourt' => 'AG Musterstadt', 'registerNo' => 'HRB 4711',
	'representatives' => 'Max Muster, Geschäftsführer', 'phone' => '0987 654321', 'email' => 'rechnung@muster-sport.example'];
$debtor = ['name' => 'Testverein e.V.', 'street' => 'Hauptstr. 1', 'postalCode' => '12345', 'city' => 'Beispielstadt', 'country' => 'DE',
	'customerNo' => 'K-17', 'email' => 'kasse@testverein.example', 'leitwegId' => '', 'vatId' => null];
$bank = ['iban' => 'DE02120300000000202051', 'bic' => 'BYLADEM1001', 'holder' => $seller];
$data = new \OCA\Vereinsbuchhaltung\Service\EInvoice\EInvoiceData($inv, [$line], $debtor, $issuer, $bank);
$writer = new \OCA\Vereinsbuchhaltung\Service\EInvoice\InvoiceSuiteEInvoiceWriter();
$format = \OCA\Vereinsbuchhaltung\Service\EInvoice\EInvoiceFormat::ZUGFERD;
$pdf = \OCP\Server::get(\OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfRenderer::class)->render(
	new \OCA\Vereinsbuchhaltung\Service\Invoice\InvoicePdfData($inv, [$line], $debtor, $issuer, $bank),
);
echo 'VBH-RESULT ' . json_encode(base64_encode($writer->embedIntoPdf($writer->buildXml($data, $format), $pdf, $format)));
`, [seller, number, date, String(netCents)])
	return Buffer.from(result, 'base64')
}

/** Ein kleines, echtes JPG (graue Fläche) – ein „Foto“ ohne lesbaren Text. */
export async function jpegPhoto() {
	const result = await inNextcloud(String.raw`
$img = imagecreatetruecolor(16, 16);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 200, 200));
ob_start();
imagejpeg($img);
echo 'VBH-RESULT ' . json_encode(base64_encode(ob_get_clean()));
`)
	return Buffer.from(result, 'base64')
}
