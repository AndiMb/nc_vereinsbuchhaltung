<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\MailInbox;

/**
 * Fehler beim Abruf des Rechnungspostfachs (#402).
 *
 * Trägt einen Grund statt eines fertigen Satzes: der Abruf läuft im
 * Hintergrund ohne Sprache eines Lesers, übersetzt wird erst beim Anzeigen
 * ({@see MailInboxSettings::errorText()}). Die Nachricht selbst ist nur für
 * das Nextcloud-Log und enthält nie Zugangsdaten.
 */
class MailInboxException extends \RuntimeException {

	/** Host nicht erlaubt (lokale Adresse) oder leer. */
	public const HOST = 'host';
	/** Keine verschlüsselte Verbindung: Server, Port, Zertifikat. */
	public const CONNECT = 'connect';
	/** Anmeldung abgelehnt. */
	public const LOGIN = 'login';
	/** Der Ordner des Postfachs lässt sich nicht öffnen. */
	public const MAILBOX = 'mailbox';
	/** Zeitüberschreitung oder unerwartete Antwort. */
	public const PROTOCOL = 'protocol';
	/** Kein Wächter-Ordner eingerichtet oder er fehlt. */
	public const FOLDER = 'folder';
	/** Die Datei ließ sich nicht ablegen (Speicherplatz, Sperre, Rechte). */
	public const STORAGE = 'storage';
	/** Gespeichertes Passwort nicht lesbar (anderes `secret`). */
	public const PASSWORD = 'password';
	/** Es läuft schon ein Abruf. */
	public const BUSY = 'busy';

	public function __construct(
		public readonly string $reason,
		string $message = '',
		?\Throwable $previous = null,
	) {
		parent::__construct($message !== '' ? $message : $reason, 0, $previous);
	}
}
