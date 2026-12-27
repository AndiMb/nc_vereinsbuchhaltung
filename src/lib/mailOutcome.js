import { showSuccess, showWarning } from '@nextcloud/dialogs'
import { t } from './l10n.js'

/**
 * Meldung nach dem Speichern, mit dem Ausgang der Mail an das Mitglied
 * (MemberNoticeMailer auf dem Server).
 *
 * @param {'sent'|'no_email'|'failed'|null} mail null = es ging keine Mail raus, weil sich nichts geändert hat
 * @param {string} result was gespeichert wurde, als ganzer Satz
 */
export function showMailOutcome(mail, result) {
	switch (mail) {
		case 'sent': return showSuccess(t('{result} Das Mitglied hat eine Mail bekommen.', { result }))
		case 'no_email': return showWarning(t('{result} Das Mitglied hat keine E-Mail-Adresse, bitte selbst Bescheid geben.', { result }))
		case 'failed': return showWarning(t('{result} Die Mail an das Mitglied konnte nicht verschickt werden, bitte selbst Bescheid geben.', { result }))
		default: return showSuccess(result)
	}
}
