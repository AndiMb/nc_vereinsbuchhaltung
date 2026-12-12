<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\ReceiptIndexMapper;
use OCA\Vereinsbuchhaltung\Service\AttachmentWatchFolderService;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptFacts;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptIndexService;
use OCA\Vereinsbuchhaltung\Service\ReceiptIndex\ReceiptReader;
use OCP\DB\Exception as DbException;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Belegindex: nur Neues und Geändertes lesen, Limits einhalten, Verwaistes
 * abräumen.
 */
class ReceiptIndexServiceTest extends TestCase {
	private ReceiptIndexMapper&MockObject $mapper;
	private ReceiptReader&MockObject $reader;
	private AttachmentWatchFolderService&MockObject $watchFolder;
	private float $now = 0.0;
	/** @var list<float> Wartezeiten, die ensure() angefordert hat */
	private array $slept = [];

	protected function setUp(): void {
		$this->mapper = $this->createMock(ReceiptIndexMapper::class);
		$this->reader = $this->createMock(ReceiptReader::class);
		$this->watchFolder = $this->createMock(AttachmentWatchFolderService::class);
		$this->now = 0.0;
		$this->slept = [];
	}

	private function service(): ReceiptIndexService {
		return new ReceiptIndexService($this->mapper, $this->reader, $this->watchFolder, null, fn (): float => $this->now, function (float $seconds): void {
			$this->slept[] = $seconds;
			$this->now += $seconds;
		});
	}

	/** @return array{fileId:int, name:string, size:int, mtime:int, mime:string} */
	private static function file(int $id, int $mtime = 100): array {
		return ['fileId' => $id, 'name' => "beleg-$id.pdf", 'size' => 10, 'mtime' => $mtime, 'mime' => 'application/pdf'];
	}

	/** @return array{size:int, mtime:int, version:int, facts: ReceiptFacts} */
	private static function row(int $mtime = 100, int $version = ReceiptReader::VERSION): array {
		return ['size' => 10, 'mtime' => $mtime, 'version' => $version, 'facts' => new ReceiptFacts('name', 'ok')];
	}

	public function testLiestNurNeueUndGeaenderteDateien(): void {
		$this->mapper->method('findAll')->willReturn([1 => self::row(100), 2 => self::row(50)]);
		$read = [];
		$this->reader->method('read')->willReturnCallback(function (string $name) use (&$read): ReceiptFacts {
			$read[] = $name;
			return new ReceiptFacts('name', 'ok');
		});
		$this->mapper->expects($this->exactly(4))->method('save'); // je Datei Platzhalter + Ergebnis

		$result = $this->service()->refresh([self::file(1), self::file(2), self::file(3)], 20, 10.0);

		$this->assertSame(['beleg-2.pdf', 'beleg-3.pdf'], $read);
		$this->assertSame(['indexed' => 2, 'pending' => 0], $result);
	}

	public function testNeueParserVersionLiestNeu(): void {
		$this->mapper->method('findAll')->willReturn([1 => self::row(100, 0)]);
		$this->reader->expects($this->once())->method('read')->willReturn(new ReceiptFacts('name', 'ok'));
		$this->mapper->expects($this->exactly(2))->method('save')
			->with(1, 10, 100, ReceiptReader::VERSION, $this->isInstanceOf(ReceiptFacts::class));

		$this->assertSame(['indexed' => 1, 'pending' => 0], $this->service()->refresh([self::file(1)], 20, 10.0));
	}

	public function testRefreshHaeltSichAnDasDateilimit(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$this->reader->expects($this->exactly(20))->method('read')->willReturn(new ReceiptFacts('name', 'ok'));

		$files = array_map(static fn (int $i): array => self::file($i), range(1, 50));
		$this->assertSame(['indexed' => 20, 'pending' => 30], $this->service()->refresh($files, 20, 10.0));
	}

	public function testRefreshHaeltSichAnDasZeitlimit(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$this->reader->expects($this->exactly(2))->method('read')->willReturnCallback(function (): ReceiptFacts {
			$this->now += 1.0;
			return new ReceiptFacts('name', 'ok');
		});

		$files = array_map(static fn (int $i): array => self::file($i), range(1, 5));
		$this->assertSame(['indexed' => 2, 'pending' => 3], $this->service()->refresh($files, 20, 2.0));
	}

	public function testVerschwundeneDateienWerdenAbgeraeumt(): void {
		$this->mapper->method('findAll')->willReturn([1 => self::row(), 9 => self::row()]);
		$this->mapper->expects($this->once())->method('deleteByFileIds')->with([9]);

		$this->assertSame(['indexed' => 0, 'pending' => 0], $this->service()->refresh([self::file(1)], 20, 10.0));
	}

	public function testDateiNichtMehrImOrdnerZaehltAlsUnreadable(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$this->watchFolder->method('fileInFolder')->willThrowException(new \RuntimeException('weg'));
		$this->reader->method('read')->willReturnCallback(
			static fn (string $n, string $m, int $s, \Closure $content): ReceiptFacts => new ReceiptFacts('name', 'ok', [], [], [], [], $content()),
		);
		$saved = null;
		$this->mapper->expects($this->exactly(2))->method('save')
			->willReturnCallback(function (int $id, int $size, int $mtime, int $version, ReceiptFacts $facts) use (&$saved): void {
				$saved = $facts;
			});

		$this->assertSame(['indexed' => 1, 'pending' => 0], $this->service()->refresh([self::file(7)], 20, 10.0));
		$this->assertSame(ReceiptFacts::STATUS_UNREADABLE, $saved?->status);
	}

	public function testBytesKommenAusDemWaechterOrdner(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn('%PDF-bytes');
		$this->watchFolder->expects($this->once())->method('fileInFolder')->with(4)->willReturn($file);
		$got = null;
		$this->reader->method('read')->willReturnCallback(function (string $n, string $m, int $s, \Closure $content) use (&$got): ReceiptFacts {
			$got = $content();
			return new ReceiptFacts('name', 'ok');
		});

		$this->service()->refresh([self::file(4)], 20, 10.0);
		$this->assertSame('%PDF-bytes', $got);
	}

	/**
	 * Ein Prozess, der beim Lesen stirbt (Speicher, Zeitlimit), schreibt keine
	 * Zeile mehr: darum steht der Platzhalter VOR dem Lesen in der Tabelle.
	 */
	public function testPlatzhalterZeileStehtVorDemLesen(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$events = [];
		$placeholder = null;
		$this->mapper->method('save')->willReturnCallback(function (int $id, int $size, int $mtime, int $version, ReceiptFacts $facts) use (&$events, &$placeholder): void {
			$events[] = 'save:' . $facts->status;
			$placeholder ??= [$id, $size, $mtime, $version, $facts];
		});
		$this->reader->method('read')->willReturnCallback(function () use (&$events): ReceiptFacts {
			$events[] = 'read';
			return new ReceiptFacts('text', 'ok');
		});

		$this->service()->refresh([['fileId' => 3, 'name' => 'RE-2026-4711.pdf', 'size' => 10, 'mtime' => 100, 'mime' => 'application/pdf']], 20, 10.0);

		$this->assertSame(['save:unreadable', 'read', 'save:ok'], $events);
		$this->assertSame([3, 10, 100, ReceiptReader::VERSION], array_slice($placeholder, 0, 4));
		$this->assertSame(ReceiptFacts::STATUS_UNREADABLE, $placeholder[4]->status);
		$this->assertSame(['20264711'], $placeholder[4]->nameRefs);
	}

	public function testEntriesLiefertDieMerkmaleNachDateiId(): void {
		$facts = new ReceiptFacts('text', 'ok', ['1234']);
		$this->mapper->method('findAll')->willReturn([5 => ['size' => 1, 'mtime' => 2, 'version' => 1, 'facts' => $facts]]);

		$this->assertSame([5 => $facts], $this->service()->entries());
	}

	public function testGekappterScanLoeschtKeineZeilen(): void {
		$this->mapper->method('findAll')->willReturn([1 => self::row(), 9 => self::row()]);
		$this->mapper->expects($this->never())->method('deleteByFileIds');

		$this->assertSame(['indexed' => 0, 'pending' => 0], $this->service()->refresh([self::file(1)], 20, 10.0, false));
	}

	public function testUeberlappenderLaufMitDoppeltemSchluesselBrichtNichtAb(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$this->reader->method('read')->willReturn(new ReceiptFacts('name', 'ok'));
		$this->mapper->expects($this->exactly(3))->method('save')->willReturnCallback(function (int $id): void {
			if ($id === 1) {
				throw $this->dbException(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
			}
		});

		$this->assertSame(['indexed' => 2, 'pending' => 0], $this->service()->refresh([self::file(1), self::file(2)], 20, 10.0));
	}

	public function testAndereDatenbankfehlerWerdenWeitergereicht(): void {
		$this->mapper->method('findAll')->willReturn([]);
		$this->reader->method('read')->willReturn(new ReceiptFacts('name', 'ok'));
		$this->mapper->method('save')->willThrowException($this->dbException(DbException::REASON_CONNECTION_LOST));

		$this->expectException(DbException::class);
		$this->service()->refresh([self::file(1)], 20, 10.0);
	}

	public function testEnsureNutztGueltigeZeile(): void {
		$facts = new ReceiptFacts('text', 'ok', ['1234']);
		$this->mapper->method('find')->with(5)->willReturn(['size' => 10, 'mtime' => 100, 'version' => ReceiptReader::VERSION, 'facts' => $facts]);
		$this->reader->expects($this->never())->method('read');
		$this->mapper->expects($this->never())->method('save');

		$this->assertSame($facts, $this->service()->ensure(self::file(5)));
	}

	public function testEnsureLegtPlatzhalterVorDemLesenAb(): void {
		$this->mapper->method('find')->willReturn(null);
		$events = [];
		$this->mapper->method('save')->willReturnCallback(function (int $id, int $size, int $mtime, int $version, ReceiptFacts $facts) use (&$events): void {
			$events[] = 'save:' . $facts->status;
		});
		$result = new ReceiptFacts('text', 'ok', ['4711']);
		$this->reader->method('read')->willReturnCallback(function () use (&$events, $result): ReceiptFacts {
			$events[] = 'read';
			return $result;
		});

		$this->assertSame($result, $this->service()->ensure(self::file(3)));
		$this->assertSame(['save:unreadable', 'read', 'save:ok'], $events);
	}

	public function testEnsureLiestBeiVeralteterZeile(): void {
		$this->mapper->method('find')->willReturn(self::row(50));
		$result = new ReceiptFacts('text', 'ok', ['4711']);
		$this->reader->expects($this->once())->method('read')->willReturn($result);
		$this->mapper->expects($this->exactly(2))->method('save')
			->with(1, 10, 100, ReceiptReader::VERSION, $this->isInstanceOf(ReceiptFacts::class));

		$this->assertSame($result, $this->service()->ensure(self::file(1, 100)));
	}

	public function testEnsureSchlucktParallelenLauf(): void {
		$this->mapper->method('find')->willReturn(null);
		$this->mapper->method('save')->willThrowException($this->dbException(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION));
		$this->reader->method('read')->willReturn(new ReceiptFacts('text', 'ok'));

		$this->assertInstanceOf(ReceiptFacts::class, $this->service()->ensure(self::file(1)));
	}

	/** @return array{size:int, mtime:int, version:int, indexedAt:?int, facts: ReceiptFacts} */
	private static function placeholder(int $indexedAt): array {
		return ['size' => 10, 'mtime' => 100, 'version' => ReceiptReader::VERSION, 'indexedAt' => $indexedAt, 'facts' => ReceiptReader::nameOnly('beleg-5.pdf')];
	}

	public function testEnsureWartetAufFremdenLesevorgang(): void {
		$this->now = 1_000_000.0;
		$final = new ReceiptFacts('einvoice', 'ok', ['4711'], [], [11900], [], 'R-4711', 11900, '2026-10-20', 'Muster Sport GmbH');
		$finalRow = ['size' => 10, 'mtime' => 100, 'version' => ReceiptReader::VERSION, 'indexedAt' => 1_000_001, 'facts' => $final];
		// Der fremde Lauf ist nach zwei Abfragen fertig.
		$this->mapper->method('find')->with(5)->willReturnOnConsecutiveCalls(self::placeholder(999_999), self::placeholder(999_999), $finalRow);
		$this->reader->expects($this->never())->method('read');
		$this->mapper->expects($this->never())->method('save');

		$this->assertSame($final, $this->service()->ensure(self::file(5)));
		$this->assertSame([ReceiptIndexService::ENSURE_POLL_SECONDS, ReceiptIndexService::ENSURE_POLL_SECONDS], $this->slept);
	}

	public function testEnsureGibtAltenPlatzhalterSofortZurueck(): void {
		$this->now = 1_000_000.0;
		$old = self::placeholder(1_000_000 - ReceiptIndexService::PLACEHOLDER_FRESH_SECONDS - 1);
		$this->mapper->expects($this->once())->method('find')->willReturn($old);
		$this->reader->expects($this->never())->method('read');
		$this->mapper->expects($this->never())->method('save');

		$facts = $this->service()->ensure(self::file(5));

		$this->assertSame($old['facts'], $facts);
		$this->assertSame(ReceiptFacts::STATUS_UNREADABLE, $facts->status);
		$this->assertSame([], $this->slept);
	}

	public function testEnsureGibtNachWartezeitAuf(): void {
		$this->now = 1_000_000.0;
		$fresh = self::placeholder(1_000_000);
		$polls = 0;
		$this->mapper->method('find')->willReturnCallback(function () use (&$polls, $fresh): array {
			$polls++;
			return $fresh;
		});
		$this->reader->expects($this->never())->method('read');
		$this->mapper->expects($this->never())->method('save');

		$facts = $this->service()->ensure(self::file(5));

		$this->assertSame($fresh['facts'], $facts);
		$this->assertEqualsWithDelta(ReceiptIndexService::ENSURE_WAIT_SECONDS, array_sum($this->slept), 0.001);
		$maxPolls = (int)ceil(ReceiptIndexService::ENSURE_WAIT_SECONDS / ReceiptIndexService::ENSURE_POLL_SECONDS) + 1;
		$this->assertLessThanOrEqual($maxPolls, $polls);
		$this->assertGreaterThan(1, $polls);
	}

	public function testEnsureLiestWennPlatzhalterVerschwindet(): void {
		$this->now = 1_000_000.0;
		// Während des Wartens räumt jemand die Zeile ab (Datei verschwunden, Index geleert).
		$this->mapper->method('find')->willReturnOnConsecutiveCalls(self::placeholder(999_999), null);
		$events = [];
		$this->mapper->method('save')->willReturnCallback(function (int $id, int $size, int $mtime, int $version, ReceiptFacts $facts) use (&$events): void {
			$events[] = 'save:' . $facts->status;
		});
		$result = new ReceiptFacts('text', 'ok', ['4711']);
		$this->reader->expects($this->once())->method('read')->willReturnCallback(function () use (&$events, $result): ReceiptFacts {
			$events[] = 'read';
			return $result;
		});

		$this->assertSame($result, $this->service()->ensure(self::file(5)));
		$this->assertSame(['save:unreadable', 'read', 'save:ok'], $events);
		$this->assertCount(1, $this->slept);
	}

	private function dbException(int $reason): DbException {
		$e = $this->createMock(DbException::class);
		$e->method('getReason')->willReturn($reason);
		return $e;
	}
}
