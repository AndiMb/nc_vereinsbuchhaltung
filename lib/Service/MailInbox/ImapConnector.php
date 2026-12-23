<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

use OCP\ICertificateManager;
use OCP\Security\IRemoteHostValidator;

/**
 * Baut die angemeldete Verbindung zum Rechnungspostfach auf (#402).
 *
 * Den Server trägt ein Verwalter der App ein, der kein Nextcloud-Administrator
 * sein muss. Adressen im internen Netz sind deshalb nur erlaubt, wenn die
 * Instanz sie allgemein zulässt (`allow_local_remote_servers`) – sonst ließe
 * sich damit das Netz des Servers abtasten. Geprüft wird bei jedem Aufbau,
 * nicht nur beim Speichern, und zwar jede Adresse, auf die der Name zeigt;
 * verbunden wird mit genau diesen Adressen.
 */
class ImapConnector {

	/** So viele Adressen eines Servers werden versucht. */
	private const MAX_ADDRESSES = 3;

	public function __construct(
		private IRemoteHostValidator $hostValidator,
		private ICertificateManager $certificates,
	) {
	}

	/**
	 * @param array{host: string, port: int, security: string, user: string} $account
	 * @throws MailInboxException
	 */
	public function open(array $account, #[\SensitiveParameter] string $password): ImapClient {
		if ($account['host'] === '' || !$this->hostValidator->isValid($account['host'])) {
			throw new MailInboxException(MailInboxException::HOST, 'IMAP-Server nicht erlaubt: ' . $account['host']);
		}
		$addresses = $this->addresses($account['host']);
		$client = new ImapClient(MailInboxService::MAX_MESSAGE_BYTES);
		try {
			$client->connect($account['host'], $addresses, $account['port'], $account['security'], $this->certificates->getAbsoluteBundlePath());
			$client->login($account['user'], $password);
		} catch (MailInboxException $e) {
			$client->close();
			throw $e;
		}
		return $client;
	}

	/**
	 * @return list<string>
	 * @throws MailInboxException wenn der Name nicht auflösbar ist oder ins interne Netz zeigt
	 */
	public function addresses(string $host): array {
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}
		$addresses = $this->resolve($host);
		if ($addresses === []) {
			throw new MailInboxException(MailInboxException::CONNECT, 'IMAP-Server nicht gefunden: ' . $host);
		}
		foreach ($addresses as $address) {
			if (!$this->hostValidator->isValid($address)) {
				throw new MailInboxException(MailInboxException::HOST, 'IMAP-Server zeigt ins interne Netz: ' . $host);
			}
		}
		return array_slice($addresses, 0, self::MAX_ADDRESSES);
	}

	/**
	 * IPv4 zuerst: vielen Containern fehlt der Weg ins IPv6-Netz.
	 *
	 * @return list<string>
	 */
	protected function resolve(string $host): array {
		$addresses = gethostbynamel($host) ?: [];
		foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
			if (isset($record['ipv6'])) {
				$addresses[] = $record['ipv6'];
			}
		}
		return $addresses;
	}
}
