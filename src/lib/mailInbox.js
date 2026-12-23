/** Rechnungseingang per E-Mail (#402): Formular der Einstellungskarte. */

export const PORTS = { tls: 993, starttls: 143 }

/**
 * Formularwerte aus der Antwort des Servers. Das Passwort kommt nie mit
 * zurück, das Feld beginnt deshalb immer leer.
 *
 * @param {object} settings Antwort von GET /mail-inbox
 */
export function mailInboxForm(settings) {
	return {
		enabled: settings.enabled,
		host: settings.host,
		port: settings.port,
		security: settings.security,
		user: settings.user,
		password: '',
		mailbox: settings.mailbox,
		senders: settings.senders.join('\n'),
	}
}

export function mailInboxPayload(form) {
	return {
		...form,
		port: Number(form.port) || PORTS[form.security],
		senders: form.senders.split(/[\s,;]+/).filter(Boolean),
	}
}

/**
 * Muss das Passwort neu eingegeben werden? Der Server verlangt es, sobald der
 * Zugang auf ein anderes Konto zeigt (MailInboxSettings::sameLogin()).
 *
 * @param {object} form
 * @param {object} settings gespeicherter Stand
 */
export function needsPassword(form, settings) {
	return !settings.hasPassword
		|| form.host.trim().toLowerCase() !== settings.host
		|| Number(form.port) !== settings.port
		|| form.security !== settings.security
		|| form.user.trim() !== settings.user
}

/**
 * Port zur neuen Verschlüsselung, solange kein eigener eingetragen ist.
 *
 * @param {number} port
 * @param {string} security
 */
export function portFor(port, security) {
	return Object.values(PORTS).includes(Number(port)) || !port ? PORTS[security] : port
}
