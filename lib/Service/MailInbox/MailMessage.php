<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

/** Was der Abruf (#402) von einer Nachricht braucht. */
final class MailMessage {

	/**
	 * @param string $sender Adresse des Absenders in Kleinbuchstaben, '' wenn nicht eindeutig
	 * @param list<array{name: string, content: string}> $receipts Anhänge, die Belege sein können
	 * @param list<string> $unusable Namen von Anhängen, die der Eingangskorb nicht aufnimmt
	 * @param bool $incomplete Teile der Nachricht ließen sich nicht lesen (Grenzen in MimeParser)
	 */
	public function __construct(
		public readonly string $sender,
		public readonly array $receipts,
		public readonly array $unusable,
		public readonly bool $incomplete = false,
	) {
	}
}
