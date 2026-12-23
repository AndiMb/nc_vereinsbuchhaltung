import { getContainer, runExec, runOcc } from '@nextcloud/e2e-test-server'
import { readFileSync } from 'node:fs'

// Postfach für den Rechnungseingang per E-Mail (#402): ein kleiner IMAP-Server
// (imap-stub.php) im Container der Testinstanz, wie beim sendmail-Ersatz in
// mail-capture.mjs ohne Netz und ohne zusätzlichen Dienst. Das Zertifikat
// entsteht frisch und wird der Instanz bekannt gemacht, die App prüft es also
// wie bei einem echten Anbieter.

const DIR = '/tmp/vbh-e2e-imap'
export const IMAP = { host: 'localhost', port: 9993, user: 'rechnungen', password: 'geheim' }

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const sh = (script, user = 'root') => runExec(['sh', '-c', script], { container: getContainer(), user })

async function writeFile(path, content) {
	// In Stücken: ein einzelnes Argument darf unter Linux höchstens 128 KB lang sein.
	// Erst fertig umbenennen, damit der Server keine halbe Nachricht ausliefert.
	const encoded = Buffer.from(content).toString('base64')
	await sh(`: > ${path}.part`)
	for (let i = 0; i < encoded.length; i += 60000) {
		await sh(`echo '${encoded.slice(i, i + 60000)}' | base64 -d >> ${path}.part`)
	}
	await sh(`mv ${path}.part ${path}`)
}

export async function startImap() {
	const container = getContainer()
	await sh(`rm -rf ${DIR} && mkdir -p ${DIR}`)
	await writeFile(`${DIR}/stub.php`, readFileSync(new URL('./imap-stub.php', import.meta.url)))
	await writeFile(`${DIR}/cert.php`, `<?php
		$conf = ['config' => '${DIR}/openssl.cnf', 'x509_extensions' => 'v3', 'private_key_bits' => 2048];
		file_put_contents($conf['config'], "[req]\\ndistinguished_name=dn\\n[dn]\\n[v3]\\nsubjectAltName=DNS:localhost\\nbasicConstraints=CA:TRUE\\n");
		$key = openssl_pkey_new($conf);
		$cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'localhost'], $key, $conf), null, $key, 2, $conf);
		openssl_x509_export($cert, $c);
		openssl_pkey_export($key, $k, null, $conf);
		file_put_contents('${DIR}/vbh-e2e-imap.crt', $c);
		file_put_contents('${DIR}/server.pem', $c . $k);
	`)
	await sh(`php ${DIR}/cert.php && chmod -R a+rwX ${DIR}`)
	await runOcc(['security:certificates:import', `${DIR}/vbh-e2e-imap.crt`], { container })
	await runOcc(['config:system:set', 'allow_local_remote_servers', '--type', 'bool', '--value', 'true'], { container })
	await sh(`nohup php ${DIR}/stub.php ${DIR} ${IMAP.port} > ${DIR}/log 2>&1 & echo $! > ${DIR}/pid; for i in $(seq 1 50); do [ -f ${DIR}/ready ] && exit 0; sleep 0.1; done; cat ${DIR}/log; exit 1`)
	// Der Apache-Prozess sieht die geänderte config.php erst nach dem opcache-Intervall (siehe mail-capture.mjs).
	await sleep(4000)
}

export async function stopImap() {
	const container = getContainer()
	await sh(`kill $(cat ${DIR}/pid); rm -rf ${DIR}`).catch(() => {})
	await runOcc(['security:certificates:remove', 'vbh-e2e-imap.crt'], { container, failOnError: false })
	await runOcc(['config:system:delete', 'allow_local_remote_servers'], { container, failOnError: false })
}

/**
 * Legt eine Nachricht ins Postfach.
 *
 * @param {number} uid aufsteigend, wie bei einem echten Server
 * @param {object} mail
 * @param {string} mail.from Absender
 * @param {Array<{name: string, type: string, content: Buffer|string}>} mail.attachments Anhänge
 */
export async function deliver(uid, { from, attachments }) {
	const parts = attachments.map((a) => [
		'--grenze',
		`Content-Type: ${a.type}`,
		`Content-Disposition: attachment; filename*=UTF-8''${encodeURIComponent(a.name)}`,
		'Content-Transfer-Encoding: base64',
		'',
		Buffer.from(a.content).toString('base64').replace(/(.{76})/g, '$1\r\n'),
	].join('\r\n'))
	await writeFile(`${DIR}/${uid}.eml`, [`From: ${from}`, 'Subject: Rechnung', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary=grenze', '', ...parts, '--grenze--', ''].join('\r\n'))
}
