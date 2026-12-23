<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\MailInbox\MimeParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Belege aus E-Mails holen (#402). */
class MimeParserTest extends TestCase {

	/** Lang genug, um als PDF zu gelten ({@see MimeParser::MIN_PDF_BYTES}). */
	private const PDF = "%PDF-1.4\nRechnung" . self::FILL;
	private const FILL = '----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------';
	private const PNG = "\x89PNG\r\n\x1A\nBild";

	private static function part(string $headers, string $content): string {
		return $headers . "\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content));
	}

	private static function mail(array $parts, string $from = 'Lieferant <rechnung@lieferant.de>'): string {
		return "From: $from\r\nSubject: Rechnung\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed;\r\n boundary=\"=_Grenze (1)\"\r\n\r\nVorspann\r\n"
			. implode('', array_map(static fn (string $p): string => "--=_Grenze (1)\r\n" . $p . "\r\n", $parts))
			. "--=_Grenze (1)--\r\nNachspann";
	}

	/** @return list<string> */
	private static function names(string $raw): array {
		return array_column(MimeParser::parse($raw)->receipts, 'name');
	}

	public function testPdfUndTextteil(): void {
		$message = MimeParser::parse(self::mail([
			"Content-Type: text/plain\r\n\r\nAnbei die Rechnung.",
			self::part("Content-Type: application/pdf; name=\"R-1.pdf\"\r\nContent-Disposition: attachment; filename=\"R-1.pdf\"", self::PDF),
		]));
		$this->assertSame('rechnung@lieferant.de', $message->sender);
		$this->assertSame([['name' => 'R-1.pdf', 'content' => self::PDF]], $message->receipts);
		$this->assertSame([], $message->unusable);
	}

	public function testDerInhaltZaehltNichtDieAngabe(): void {
		$message = MimeParser::parse(self::mail([
			self::part("Content-Type: application/octet-stream\r\nContent-Disposition: attachment; filename=\"Rechnung 7\"", self::PDF),
			self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"Rechnung.pdf\"", "MZ\x90 Programm"),
			self::part("Content-Type: image/png\r\nContent-Disposition: attachment; filename=\"foto.exe\"", self::PNG),
		]));
		$this->assertSame(['Rechnung 7.pdf', 'foto.exe.png'], array_column($message->receipts, 'name'));
		$this->assertSame(['Rechnung.pdf'], $message->unusable);
	}

	public function testScheinPdfOhneInhaltWirdNichtAbgelegt(): void {
		$message = MimeParser::parse(self::mail([self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"leer.pdf\"", '%PDF-1.4')]));
		$this->assertSame([], $message->receipts);
		$this->assertSame(['leer.pdf'], $message->unusable);
	}

	public function testXmlUndZipWerdenGemeldet(): void {
		$message = MimeParser::parse(self::mail([
			self::part("Content-Type: application/xml\r\nContent-Disposition: attachment; filename=\"xrechnung.xml\"", '<?xml version="1.0"?><Invoice/>'),
			self::part("Content-Type: application/pgp-signature\r\nContent-Disposition: attachment; filename=\"signature.asc\"", 'PGP'),
		]));
		$this->assertSame([], $message->receipts);
		$this->assertSame(['xrechnung.xml'], $message->unusable);
	}

	public function testLogosDerSignaturZaehlenNicht(): void {
		$this->assertSame(['scan.png'], self::names(self::mail([
			"Content-Type: text/html\r\n\r\n<img src=\"cid:logo@x\">",
			self::part("Content-Type: image/png; name=\"logo.png\"\r\nContent-ID: <logo@x>\r\nContent-Disposition: inline; filename=\"logo.png\"", self::PNG),
			self::part("Content-Type: image/png; name=\"scan.png\"\r\nContent-Disposition: inline; filename=\"scan.png\"", self::PNG),
		])));
	}

	public function testWeitergeleiteteMailAlsAnhang(): void {
		$inner = self::mail([self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"innen.pdf\"", self::PDF)]);
		// Eigene Grenze außen: innen kommt dieselbe Zeichenfolge vor.
		$raw = "From: kasse@verein.de\r\nContent-Type: multipart/mixed; boundary=aussen\r\n\r\n--aussen\r\nContent-Type: message/rfc822\r\n\r\n" . $inner . "\r\n--aussen--\r\n";
		$this->assertSame(['innen.pdf'], self::names($raw));
	}

	public function testNachrichtDieNurAusDemPdfBesteht(): void {
		$raw = "From: a@b.de\nContent-Type: application/pdf; name=x.pdf\nContent-Transfer-Encoding: base64\n\n" . base64_encode(self::PDF);
		$this->assertSame(['x.pdf'], self::names($raw));
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function fileNames(): array {
		return [
			'RFC 2231' => ["attachment; filename*=UTF-8''M%C3%BCller%20R1.pdf", 'Müller R1.pdf'],
			'RFC 2231 Latin-1' => ["attachment; filename*=iso-8859-1''M%FCller.pdf", 'Müller.pdf'],
			'RFC 2231 in Teilen' => ["attachment; filename*0*=UTF-8''M%C3%BC; filename*1=\"ller\"; filename*2=\".pdf\"", 'Müller.pdf'],
			'RFC 2047' => ['attachment; filename="=?UTF-8?B?' . base64_encode('Gebühr.pdf') . '?="', 'Gebühr.pdf'],
			'rohes Latin-1' => ["attachment; filename=\"Geb\xFChr.pdf\"", 'Gebühr.pdf'],
			'umgebrochen' => ["attachment;\r\n\tfilename=\"a b.PDF\"", 'a b.pdf'],
			'ohne Namen' => ['attachment', 'Beleg.pdf'],
			'Semikolon im Namen' => ['attachment; filename="a;b.pdf"', 'a;b.pdf'],
		];
	}

	#[DataProvider('fileNames')]
	public function testDateinamen(string $disposition, string $expected): void {
		$this->assertSame([$expected], self::names(self::mail([self::part("Content-Type: application/pdf\r\nContent-Disposition: $disposition", self::PDF)])));
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function senders(): array {
		return [
			'einfach' => ['Rechnung@Lieferant.DE', 'rechnung@lieferant.de'],
			'mit Namen' => ['"Müller, GmbH" <a@b.de>', 'a@b.de'],
			'Adresse im Anzeigenamen' => ['"chef@verein.de" <boese@example.org>', 'boese@example.org'],
			'Adresse im Kommentar' => ['boese@example.org (chef@verein.de)', 'boese@example.org'],
			'zwei Absender' => ['a@b.de, c@d.de', ''],
			'zwei mit Klammern' => ['A <a@b.de>, C <c@d.de>', ''],
			'gemischt' => ['a@b.de, C <c@d.de>', ''],
			'leer' => ['', ''],
		];
	}

	#[DataProvider('senders')]
	public function testAbsender(string $from, string $expected): void {
		$this->assertSame($expected, MimeParser::parse(self::mail([], $from))->sender);
	}

	public function testZweiFromZeilenSindKeinAbsender(): void {
		$this->assertSame('', MimeParser::parse("From: a@b.de\r\nFrom: c@d.de\r\n\r\nx")->sender);
	}

	public function testVerschachtelungUndMengeSindBegrenzt(): void {
		$raw = self::part('Content-Type: application/pdf', self::PDF);
		for ($i = 0; $i < 50; $i++) {
			$raw = "Content-Type: multipart/mixed; boundary=b$i\r\n\r\n--b$i\r\n$raw\r\n--b$i--";
		}
		$this->assertSame([], self::names($raw));

		$many = MimeParser::parse(self::mail(array_fill(0, 40, self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"r.pdf\"", self::PDF))));
		$this->assertCount(MimeParser::MAX_RECEIPTS, $many->receipts);
		$this->assertCount(40 - MimeParser::MAX_RECEIPTS, $many->unusable);
	}

	public function testAbgeschnitteneUndLeereNachrichtenWerfenNicht(): void {
		$this->assertSame([], MimeParser::parse('')->receipts);
		$this->assertSame([], self::names("Content-Type: multipart/mixed\r\n\r\n--x\r\n"));
		$cut = "Content-Type: multipart/mixed; boundary=x\r\n\r\n--x\r\n" . self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=r.pdf", self::PDF);
		$this->assertSame(['r.pdf'], self::names($cut));
	}

	public function testFotosUndNichtEingebundeneBilderGehenNichtVerloren(): void {
		$jpeg = "\xFF\xD8\xFF" . str_repeat('x', MimeParser::MAX_LOGO_BYTES);
		$message = MimeParser::parse(self::mail([
			"Content-Type: text/html\r\n\r\n<img src=\"cid:foto@x\">",
			self::part("Content-Type: image/jpeg; name=image0.jpeg\r\nContent-ID: <foto@x>\r\nContent-Disposition: inline; filename=image0.jpeg", $jpeg),
			self::part("Content-Type: image/png; name=klein.png\r\nContent-ID: <ohne@x>\r\nContent-Disposition: inline; filename=klein.png", self::PNG),
		]));
		$this->assertSame(['image0.jpeg', 'klein.png'], array_column($message->receipts, 'name'));
	}

	public function testBenannteUnverwertbareTeileWerdenAuchOhneAttachmentGemeldet(): void {
		$message = MimeParser::parse(self::mail([
			"Content-Type: text/plain; name=text.txt\r\n\r\nGuten Tag",
			self::part("Content-Type: application/xml\r\nContent-Disposition: inline; filename=xrechnung.xml", '<Invoice/>'),
			self::part('Content-Type: application/zip; name=rechnung.zip', 'PK'),
			self::part("Content-Type: image/heic\r\nContent-Disposition: inline; filename=IMG_1.heic", 'heic'),
		]));
		$this->assertSame(['xrechnung.xml', 'rechnung.zip', 'IMG_1.heic'], $message->unusable);
	}

	public function testLeereTeileVerdoppelnNichts(): void {
		$pdf = self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=r.pdf", self::PDF);
		$this->assertSame(['r.pdf'], self::names("Content-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\n--b\r\n--b\r\n$pdf\r\n--b--\r\n"));
	}

	public function testLangerNamePasstInsDateisystem(): void {
		$name = self::names(self::mail([self::part("Content-Type: application/pdf\r\nContent-Disposition: attachment; filename*=UTF-8''" . rawurlencode(str_repeat('Ж', 140)) . '.pdf', self::PDF)]))[0];
		$this->assertLessThanOrEqual(160, strlen($name));
		$this->assertTrue(mb_check_encoding($name, 'UTF-8'));
		$this->assertStringEndsWith('.pdf', $name);
	}

	public function testLangerWertInAnfuehrungszeichen(): void {
		$raw = 'Content-Type: multipart/mixed; x="' . str_repeat('a', 12000) . "\"; boundary=b\r\n\r\n--b\r\n" . self::part('Content-Type: application/pdf; name=r.pdf', self::PDF) . "\r\n--b--";
		$this->assertSame(['r.pdf'], self::names($raw));
	}

	/** @return array<string, array{0: \Closure(): string}> */
	public static function hostile(): array {
		return [
			'riesige Content-Type-Zeile' => [static fn (): string => 'Content-Type: multipart/mixed' . str_repeat(';a=b', 2_500_000) . "\r\n\r\nx"],
			'nur Kopfzeilen' => [static fn (): string => str_repeat("a:\n", 11_000_000)],
			'tief verschachtelt' => [static function (): string {
				$raw = '';
				for ($i = 0; $i < 20; $i++) {
					$raw .= "Content-Type: multipart/mixed; boundary=b$i\r\n\r\n--b$i\r\n";
				}
				return $raw . str_repeat('x', 20 * 1024 * 1024);
			}],
			'Millionen Grenzen' => [static fn (): string => "Content-Type: multipart/mixed; boundary=b\r\n\r\n" . str_repeat("--b\r\nx\r\n", 3_000_000)],
		];
	}

	/** @param \Closure(): string $build */
	#[DataProvider('hostile')]
	public function testBoesartigeNachrichtenBrauchenWederSpeicherNochZeit(\Closure $build): void {
		$raw = $build();
		memory_reset_peak_usage();
		$before = memory_get_usage();
		$start = microtime(true);
		$message = MimeParser::parse($raw);
		$this->assertLessThan(60 * 1024 * 1024, memory_get_peak_usage() - $before);
		$this->assertLessThan(10, microtime(true) - $start);
		$this->assertTrue($message->incomplete);
		$this->assertSame([], $message->receipts);
	}
}
