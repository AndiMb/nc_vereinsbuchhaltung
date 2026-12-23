<?php

// Kleiner IMAP-Server für die E2E-Spec 102 (#402), läuft im Container der
// Testinstanz. Er liefert die .eml-Dateien aus einem Verzeichnis, die UID ist
// der Dateiname. Nur TLS, ein Konto, nur die Befehle, die die App benutzt.
// Aufruf: php imap-stub.php <Verzeichnis> <Port>

[, $dir, $port] = $argv;
$context = stream_context_create(['ssl' => ['local_cert' => "$dir/server.pem", 'verify_peer' => false]]);
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
	fwrite(STDERR, $error);
	exit(1);
}
file_put_contents("$dir/ready", '1');

for (;;) {
	$client = @stream_socket_accept($server, 3600);
	if ($client === false) {
		continue;
	}
	stream_set_timeout($client, 10);
	if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
		fclose($client);
		continue;
	}
	fwrite($client, "* OK bereit\r\n");
	while (($line = fgets($client)) !== false) {
		[$tag, $command] = explode(' ', rtrim($line), 2) + ['', ''];
		$uids = array_map(static fn (string $f): int => (int)basename($f), glob("$dir/*.eml") ?: []);
		sort($uids);
		$ok = "$tag OK fertig\r\n";
		if ($command === 'CAPABILITY') {
			fwrite($client, "* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n$ok");
		} elseif ($command === 'AUTHENTICATE PLAIN') {
			fwrite($client, "+ \r\n");
			$given = base64_decode(rtrim((string)fgets($client)));
			fwrite($client, $given === "\0rechnungen\0geheim" ? $ok : "$tag NO falsch\r\n");
		} elseif (str_starts_with($command, 'EXAMINE ')) {
			$next = ($uids === [] ? 0 : max($uids)) + 1;
			fwrite($client, "* " . count($uids) . " EXISTS\r\n* OK [UIDVALIDITY 1] ok\r\n* OK [UIDNEXT $next] ok\r\n$ok");
		} elseif (preg_match('/^UID SEARCH UID (\d+):\*$/', $command, $m) === 1) {
			// Wie ein echter Server: „n:*“ trifft immer mindestens die letzte Nachricht.
			$found = array_filter($uids, static fn (int $u): bool => $u >= (int)$m[1] || $u === max($uids));
			fwrite($client, '* SEARCH' . implode('', array_map(static fn (int $u): string => " $u", $found)) . "\r\n$ok");
		} elseif (preg_match('/^UID FETCH (\d+) \(UID (RFC822\.SIZE|BODY\.PEEK\[\])\)$/', $command, $m) === 1) {
			$mail = (string)file_get_contents("$dir/$m[1].eml");
			fwrite($client, $m[2] === 'RFC822.SIZE'
				? "* 1 FETCH (UID $m[1] RFC822.SIZE " . strlen($mail) . ")\r\n$ok"
				: "* 1 FETCH (UID $m[1] BODY[] {" . strlen($mail) . "}\r\n$mail)\r\n$ok");
		} elseif ($command === 'LOGOUT') {
			fwrite($client, "* BYE\r\n$ok");
			break;
		} else {
			fwrite($client, "$tag BAD unbekannt\r\n");
		}
	}
	fclose($client);
}
