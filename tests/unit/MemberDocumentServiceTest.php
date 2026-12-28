<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberDocument;
use OCA\Vereinsbuchhaltung\Db\MemberDocumentMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\MemberDocumentService;
use OCA\Vereinsbuchhaltung\Service\MemberDocumentStorage;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/** Dokumente der Mitglieder (#320): Ablegen, Lesen, Löschen samt Datei. */
class MemberDocumentServiceTest extends TestCase {
	private const PDF = "%PDF-1.4\n%%EOF\n";

	private Member $member;
	/** @var array<int, MemberDocument> */
	private array $documents = [];
	/** @var array<int, string> */
	private array $files = [];

	protected function setUp(): void {
		$this->member = new Member();
		$this->member->setId(7);
	}

	private function service(): MemberDocumentService {
		$mapper = $this->createMock(MemberDocumentMapper::class);
		$mapper->method('insert')->willReturnCallback(function (MemberDocument $document): MemberDocument {
			$document->setId(count($this->documents) + 1);
			return $this->documents[$document->getId()] = $document;
		});
		$mapper->method('find')->willReturnCallback(fn (int $id): MemberDocument => $this->documents[$id]);
		$mapper->method('findByMember')->willReturnCallback(fn (int $memberId): array => array_values(array_filter($this->documents, static fn (MemberDocument $d): bool => $d->getMemberId() === $memberId)));
		$mapper->method('delete')->willReturnCallback(function (MemberDocument $document): MemberDocument {
			unset($this->documents[$document->getId()]);
			return $document;
		});
		$members = $this->createMock(MemberMapper::class);
		$members->method('find')->willReturnCallback(fn (): Member => $this->member);
		$storage = $this->createMock(MemberDocumentStorage::class);
		$storage->method('write')->willReturnCallback(function (MemberDocument $document, string $content): void {
			$this->files[(int)$document->getId()] = $content;
		});
		$storage->method('readOrNull')->willReturnCallback(fn (MemberDocument $document): ?string => $this->files[(int)$document->getId()] ?? null);
		$storage->method('delete')->willReturnCallback(function (int $id): void {
			unset($this->files[$id]);
		});
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$transaction->method('afterCommit')->willReturnCallback(static fn (callable $fn) => $fn());
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		return new MemberDocumentService($mapper, $members, $storage, $transaction, $this->createMock(AuditService::class), $l10n);
	}

	public function testAblegenMitUndOhneBezeichnung(): void {
		$service = $this->service();
		$named = $service->upload(7, ' Aufnahmeantrag ', '../scan.pdf', self::PDF, 'kassier');
		$unnamed = $service->upload(7, '', 'scan.pdf', self::PDF, 'kassier');

		$this->assertSame('Aufnahmeantrag', $named->getTitle());
		$this->assertStringNotContainsString('/', $named->getFileName());
		$this->assertSame('application/pdf', $named->getMimeType());
		$this->assertSame('scan.pdf', $unnamed->getTitle());
		$this->assertSame(['content' => self::PDF, 'name' => 'scan.pdf', 'mimeType' => 'application/pdf'], $service->content(2));
	}

	public function testNurPdfUndBilder(): void {
		$this->expectExceptionMessage('Nur Bilder (JPG/PNG/GIF/WebP) und PDFs erlaubt');
		$this->service()->upload(7, '', 'seite.pdf', '<html><body>Hallo</body></html>', null);
	}

	public function testNichtBeiAnonymisierten(): void {
		$this->member->setRedactedAt('2026-01-01 00:00:00');
		$this->expectExceptionMessage('anonymisiert');
		$this->service()->upload(7, '', 'scan.pdf', self::PDF, null);
	}

	public function testLoeschenNimmtDieDateiMit(): void {
		$service = $this->service();
		$service->upload(7, 'A', 'a.pdf', self::PDF, null);
		$service->upload(7, 'B', 'b.pdf', self::PDF, null);
		$service->upload(7, 'C', 'c.pdf', self::PDF, null);

		$service->delete(1);
		$this->assertSame([2, 3], array_keys($this->documents));
		$this->assertSame([2, 3], array_keys($this->files));

		$service->deleteForMember(7);
		$this->assertSame([], $this->documents);
		$this->assertSame([], $this->files);
	}

	public function testFehlendeDatei(): void {
		$service = $this->service();
		$service->upload(7, 'A', 'a.pdf', self::PDF, null);
		$this->files = [];
		$this->assertNull($service->content(1));
	}
}
