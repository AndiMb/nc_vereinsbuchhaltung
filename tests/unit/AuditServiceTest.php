<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AuditEntryMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AuditServiceTest extends TestCase {

	/** Der Vorgang läuft weiter, aber die Lücke im Protokoll steht im Nextcloud-Log. */
	public function testGescheiterterEintragBrichtNichtAbUndStehtImLog(): void {
		$error = new \RuntimeException('Out of range value for column id');
		$mapper = $this->createMock(AuditEntryMapper::class);
		$mapper->method('insert')->willThrowException($error);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Änderungsprotokoll'),
			$this->callback(static fn (array $context): bool => $context['exception'] === $error && $context['action'] === 'Buchung gelöscht'),
		);

		(new AuditService($mapper, $this->createMock(IUserSession::class), new TransactionRunner($this->createMock(IDBConnection::class)), $logger))
			->log('Buchung gelöscht', 'journal', 7);
	}
}
