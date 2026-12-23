<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\MailInbox\ImapClient;
use OCA\Vereinsbuchhaltung\Service\MailInbox\ImapConnector;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxException;
use OCP\ICertificateManager;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\TestCase;

/** Verbindung zum Rechnungspostfach (#402): interne Adressen und lange Antworten. */
class ImapConnectorTest extends TestCase {

	/** @param list<string> $addresses */
	private function connector(array $addresses): ImapConnector {
		$validator = $this->createMock(IRemoteHostValidator::class);
		$validator->method('isValid')->willReturnCallback(static fn (string $host): bool => !str_starts_with($host, '10.'));
		return new class($validator, $this->createMock(ICertificateManager::class), $addresses) extends ImapConnector {
			/** @param list<string> $found */
			public function __construct(
				IRemoteHostValidator $validator,
				ICertificateManager $certificates,
				private array $found,
			) {
				parent::__construct($validator, $certificates);
			}

			protected function resolve(string $host): array {
				return $this->found;
			}
		};
	}

	public function testNameDerInsInterneNetzZeigtWirdAbgelehnt(): void {
		$this->assertSame(['192.0.2.1'], $this->connector(['192.0.2.1'])->addresses('imap.example.org'));
		foreach ([[['192.0.2.1', '10.0.0.5'], MailInboxException::HOST], [[], MailInboxException::CONNECT]] as [$addresses, $reason]) {
			try {
				$this->connector($addresses)->addresses('imap.example.org');
				$this->fail('Ausnahme erwartet');
			} catch (MailInboxException $e) {
				$this->assertSame($reason, $e->reason);
			}
		}
	}

	public function testAntwortIstAlsGanzesBegrenzt(): void {
		$stream = fopen('php://temp', 'r+');
		fwrite($stream, str_repeat("* X {900}\r\n" . str_repeat('x', 900), 6000));
		rewind($stream);
		$client = new ImapClient(1000);
		(new \ReflectionProperty($client, 'stream'))->setValue($client, $stream);
		$this->expectException(MailInboxException::class);
		$this->expectExceptionMessage('zu groß');
		(new \ReflectionMethod($client, 'readResponse'))->invoke($client);
	}

	public function testTausendeWartendeNachrichten(): void {
		[$server, $near] = stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
		$client = new ImapClient(1000);
		(new \ReflectionProperty($client, 'stream'))->setValue($client, $near);
		fwrite($server, '* SEARCH ' . implode(' ', range(5, 12000)) . "\r\nV1 OK\r\n");
		$this->assertSame(range(10, 12000), $client->uidsAfter(9));
	}
}
