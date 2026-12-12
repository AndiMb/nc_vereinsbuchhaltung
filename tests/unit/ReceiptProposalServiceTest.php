<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\IbanValidator;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptAccountSuggester;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptDetails;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptFacts;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptIndexService;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptProposalService;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Vorschlag aus einem Beleg: Reihenfolge (Index vor dem Lesen), Sonderfälle
 * und die Prüfungen vor der Ausgabe (Spec §6.1).
 */
class ReceiptProposalServiceTest extends TestCase {
	private const USER = '__verein__';
	private const IBAN = 'DE02120300000000202051';

	private AttachmentStorageService&MockObject $storage;
	private AttachmentWatchFolderService&MockObject $watchFolder;
	private ReceiptIndexService&MockObject $index;
	private ReceiptReader&MockObject $reader;
	private ReceiptAccountSuggester&MockObject $suggester;
	private IAppConfig&MockObject $config;
	private File&MockObject $file;
	private string $clubName = 'Sportverein Beispiel e. V.';
	private string $currency = 'EUR';

	protected function setUp(): void {
		$this->storage = $this->createMock(AttachmentStorageService::class);
		$this->storage->method('isWatchMode')->willReturn(true);
		$this->watchFolder = $this->createMock(AttachmentWatchFolderService::class);
		$this->index = $this->createMock(ReceiptIndexService::class);
		$this->reader = $this->createMock(ReceiptReader::class);
		$this->suggester = $this->createMock(ReceiptAccountSuggester::class);
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => match ($key) {
				'club_name' => $this->clubName,
				ClubCurrency::SETTING => $this->currency,
				default => $default,
			},
		);

		$this->file = $this->createMock(File::class);
		$this->file->method('getId')->willReturn(7);
		$this->file->method('getName')->willReturn('rechnung.pdf');
		$this->file->method('getSize')->willReturn(1234);
		$this->file->method('getMTime')->willReturn(1760000000);
		$this->file->method('getMimetype')->willReturn('application/pdf');
		$this->watchFolder->method('fileInFolder')->willReturn($this->file);
		$this->index->method('ensure')->willReturn(new ReceiptFacts('einvoice', ReceiptFacts::STATUS_OK));
	}

	private function service(): ReceiptProposalService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-12 12:00:00', new \DateTimeZone('UTC')));
		$l10n = $this->createMock(IL10N::class);
		return new ReceiptProposalService(
			$this->storage, $this->watchFolder, $this->index, $this->reader, $this->suggester,
			$this->config, new ClubCurrency($this->config), new IbanValidator($l10n), new ClubClock($time),
		);
	}

	private static function empty(): array {
		return ['source' => 'none', 'amountCents' => null, 'currency' => null, 'date' => null, 'vendor' => null,
			'invoiceNo' => null, 'vat' => [], 'iban' => null, 'account' => null, 'foreignCurrency' => false];
	}

	private static function einvoice(array $override = []): ReceiptDetails {
		$f = $override + [
			'amountCents' => 11900, 'currency' => 'EUR', 'date' => '2026-10-20', 'vendor' => 'Muster Sport GmbH',
			'invoiceNo' => 'R-2026-4711', 'vat' => [['ratePercent' => 19.0, 'cents' => 1900]],
			'iban' => self::IBAN, 'typeCode' => '380', 'text' => '',
		];
		return new ReceiptDetails(ReceiptDetails::SOURCE_EINVOICE, $f['amountCents'], $f['currency'], $f['date'],
			$f['vendor'], $f['invoiceNo'], $f['vat'], $f['iban'], $f['typeCode'], $f['text']);
	}

	public function testKeinWaechterModusLeer(): void {
		$storage = $this->createMock(AttachmentStorageService::class);
		$storage->method('isWatchMode')->willReturn(false);
		$this->storage = $storage;
		$this->watchFolder = $this->createMock(AttachmentWatchFolderService::class);
		$this->watchFolder->expects($this->never())->method('fileInFolder');
		$this->assertSame(self::empty(), $this->service()->propose(self::USER, 7));
	}

	public function testDateiAusserhalbDesOrdnersWirft(): void {
		$this->watchFolder = $this->createMock(AttachmentWatchFolderService::class);
		$this->watchFolder->method('fileInFolder')->willThrowException(new \RuntimeException('weg'));
		$this->expectException(\RuntimeException::class);
		$this->service()->propose(self::USER, 7);
	}

	/** @return array<string, array{string}> */
	public static function statusProvider(): array {
		return [
			'skipped' => [ReceiptFacts::STATUS_SKIPPED],
			'no_text' => [ReceiptFacts::STATUS_NO_TEXT],
			'unreadable' => [ReceiptFacts::STATUS_UNREADABLE],
		];
	}

	#[DataProvider('statusProvider')]
	public function testIndexStatusSkippedNoTextUnreadableOeffnetDateiNicht(string $status): void {
		$this->index = $this->createMock(ReceiptIndexService::class);
		$this->index->expects($this->once())->method('ensure')
			->with(['fileId' => 7, 'name' => 'rechnung.pdf', 'size' => 1234, 'mtime' => 1760000000, 'mime' => 'application/pdf'])
			->willReturn(new ReceiptFacts('text', $status));
		$this->file->expects($this->never())->method('getContent');
		$this->reader->expects($this->never())->method('readDetails');
		$this->assertSame(self::empty(), $this->service()->propose(self::USER, 7));
	}

	public function testERechnungVollstaendig(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->with('rechnung.pdf', 'application/pdf', '%PDF')->willReturn(self::einvoice());
		$this->suggester->expects($this->never())->method('findVendor');
		$this->suggester->method('suggest')->with(self::USER, 'Muster Sport GmbH', '')
			->willReturn(['id' => 42, 'source' => 'history']);
		$this->assertSame([
			'source' => 'einvoice', 'amountCents' => 11900, 'currency' => 'EUR', 'date' => '2026-10-20',
			'vendor' => 'Muster Sport GmbH', 'invoiceNo' => 'R-2026-4711',
			'vat' => [['ratePercent' => 19.0, 'cents' => 1900]], 'iban' => self::IBAN,
			'account' => ['id' => 42, 'source' => 'history'], 'foreignCurrency' => false,
		], $this->service()->propose(self::USER, 7));
	}

	public function testTextPdfFindetBekannteFirma(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$details = new ReceiptDetails(ReceiptDetails::SOURCE_TEXT, 5000, null, '2026-11-01', null, 'A-1', [], null, null, 'Rechnung Muster Sport GmbH');
		$this->reader->method('readDetails')->willReturn($details);
		$this->suggester->expects($this->once())->method('findVendor')->with(self::USER, 'Rechnung Muster Sport GmbH')
			->willReturn('Muster Sport GmbH');
		$this->suggester->expects($this->once())->method('suggest')->with(self::USER, 'Muster Sport GmbH', 'Rechnung Muster Sport GmbH')
			->willReturn(['id' => 43, 'source' => 'bank']);
		$r = $this->service()->propose(self::USER, 7);
		$this->assertSame('text', $r['source']);
		$this->assertSame('Muster Sport GmbH', $r['vendor']);
		$this->assertSame(['id' => 43, 'source' => 'bank'], $r['account']);
		$this->assertSame(5000, $r['amountCents']);
	}

	/** @return array<string, array{string}> Belegarten nach UNTDID 1001, die keine Eingangsrechnung sind */
	public static function gutschriftProvider(): array {
		return [
			'261 Selbstfakturierte Gutschrift' => ['261'],
			'381 Gutschrift' => ['381'],
			'396 Factoring-Gutschrift' => ['396'],
			'532 Gutschrift des Spediteurs' => ['532'],
		];
	}

	#[DataProvider('gutschriftProvider')]
	public function testGutschriftLeer(string $typeCode): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->willReturn(self::einvoice(['typeCode' => $typeCode]));
		$this->suggester->expects($this->never())->method('suggest');
		$this->assertSame(self::empty(), $this->service()->propose(self::USER, 7));
	}

	public function testTextPdfInFremdwaehrung(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$details = new ReceiptDetails(ReceiptDetails::SOURCE_TEXT, 11900, 'USD', '2026-10-20', null, 'INV-9', [], null, null, 'Amount due: USD 119.00');
		$this->reader->method('readDetails')->willReturn($details);
		$this->suggester->method('findVendor')->willReturn(null);
		$this->suggester->method('suggest')->willReturn(null);
		$r = $this->service()->propose(self::USER, 7);
		$this->assertSame('text', $r['source']);
		$this->assertSame(11900, $r['amountCents']);
		$this->assertSame('USD', $r['currency']);
		$this->assertTrue($r['foreignCurrency']);
	}

	public function testTextPdfOhneWaehrungIstVereinswaehrung(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$details = new ReceiptDetails(ReceiptDetails::SOURCE_TEXT, 4250, null, null, null, null, [], null, null, 'Amount due: 42.50');
		$this->reader->method('readDetails')->willReturn($details);
		$this->suggester->method('findVendor')->willReturn(null);
		$this->suggester->method('suggest')->willReturn(null);
		$r = $this->service()->propose(self::USER, 7);
		$this->assertNull($r['currency']);
		$this->assertFalse($r['foreignCurrency']);
	}

	public function testEigeneRechnungLeer(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->willReturn(self::einvoice(['vendor' => 'SPORTVEREIN BEISPIEL e.V.']));
		$this->suggester->expects($this->never())->method('suggest');
		$this->assertSame(self::empty(), $this->service()->propose(self::USER, 7));
	}

	public function testLeererVereinsnameTrifftNie(): void {
		$this->clubName = '';
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->willReturn(self::einvoice(['vendor' => '']));
		$this->suggester->method('suggest')->willReturn(null);
		$this->assertSame('einvoice', $this->service()->propose(self::USER, 7)['source']);
	}

	public function testFremdwaehrung(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->willReturn(self::einvoice(['currency' => 'CHF']));
		$this->suggester->method('suggest')->willReturn(null);
		$r = $this->service()->propose(self::USER, 7);
		$this->assertSame(11900, $r['amountCents']);
		$this->assertSame('CHF', $r['currency']);
		$this->assertTrue($r['foreignCurrency']);
	}

	public function testUngueltigeFelderWerdenNull(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->suggester->method('suggest')->willReturn(null);
		$bad = [
			['amountCents' => 0, 'vat' => []],
			['date' => '2027-01-01'],
			['iban' => 'DE02120300000000202052'],
			['vat' => [['ratePercent' => 19.0, 'cents' => 99999]]],
			['vat' => [['ratePercent' => 45.0, 'cents' => 100]]],
		];
		$expected = [
			['amountCents' => null, 'vat' => []],
			['date' => null],
			['iban' => null],
			['vat' => []],
			['vat' => []],
		];
		$reader = $this->createMock(ReceiptReader::class);
		$reader->method('readDetails')->willReturnOnConsecutiveCalls(...array_map(fn (array $o): ReceiptDetails => self::einvoice($o), $bad));
		$this->reader = $reader;
		$service = $this->service();
		foreach ($expected as $i => $keys) {
			$r = $service->propose(self::USER, 7);
			foreach ($keys as $k => $v) {
				$this->assertSame($v, $r[$k], "Fall $i: $k");
			}
			$this->assertSame('Muster Sport GmbH', $r['vendor'], "Fall $i: Firma bleibt");
			$this->assertSame('R-2026-4711', $r['invoiceNo'], "Fall $i: Nummer bleibt");
		}
	}

	public function testDatumZehnJahreAlterWirdNull(): void {
		$this->file->method('getContent')->willReturn('%PDF');
		$this->reader->method('readDetails')->willReturn(self::einvoice(['date' => '2016-12-11']));
		$this->suggester->method('suggest')->willReturn(null);
		$this->assertNull($this->service()->propose(self::USER, 7)['date']);
	}

	public function testLesefehlerLeer(): void {
		$this->file->method('getContent')->willThrowException(new \RuntimeException('kaputt'));
		$this->assertSame(self::empty(), $this->service()->propose(self::USER, 7));
	}
}
