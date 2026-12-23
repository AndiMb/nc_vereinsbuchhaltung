// Vorlage der Vorabinfo (#405) zwischen Server und Formular. Ohne eigenen Text
// zeigt das Formular den Standardtext; unverändert gespeichert bleibt es beim
// Standard, statt ihn in der Sprache des Bearbeiters einzufrieren.

/**
 * @param {object} template Antwort von GET /prenotification/template
 * @return {{address: string, subject: string, body: string, bundle: boolean, changeDays: number}}
 */
export function templateForm(template) {
	return {
		address: template.address,
		subject: template.isDefault ? template.defaults.subject : template.subject,
		body: template.isDefault ? template.defaults.body : template.body,
		bundle: template.bundle,
		changeDays: template.changeDays,
	}
}

/**
 * Betreff und Text für den Server; der unveränderte Standardtext geht leer hinaus.
 *
 * @param {{subject: string, body: string}} text
 * @param {{defaults: {subject: string, body: string}}} template
 * @return {{subject: string, body: string}}
 */
export function ownText({ subject, body }, template) {
	const isDefault = subject.trim() === template.defaults.subject.trim() && body.trim() === template.defaults.body.trim()
	return isDefault ? { subject: '', body: '' } : { subject, body }
}

/**
 * @param {object} form siehe {@link templateForm}
 * @param {object} template zuletzt geladene Vorlage
 * @return {object} Nutzlast für PUT /prenotification/template
 */
export function templatePayload(form, template) {
	return { ...form, ...ownText(form, template) }
}

/**
 * Hat die Beitragsgruppe eine abweichende Vorabinfo?
 *
 * @param {{address: string, subject: string, body: string}|undefined} own
 * @return {boolean}
 */
export function hasOwnPreNotification(own) {
	return !!own && [own.address, own.subject, own.body].some((v) => v !== '')
}
