// Bankkonto je Rechnung (Issue #428): was der Rechnungseditor zur Wahl stellt.
import { formatIban } from './iban.js'

/**
 * @param {{accounts: Array<{id: number, label: string, iban: string}>, defaultId: number|null}|undefined} bankAccounts
 *        `bankAccounts` aus GET /api/invoices/meta: aktive Geldkonten mit IBAN und das Konto, das ohne Wahl gilt
 * @param {number|null} currentId Bankkonto der Rechnung; null = Standard
 * @return {{show: boolean, options: Array<object>, defaultAccount: object|null, missing: boolean}}
 *         `show`: Auswahl nur, wenn es etwas zu wählen gibt (ab zwei Konten) oder schon gewählt ist;
 *         `missing`: das gewählte Konto steht nicht mehr zur Wahl (deaktiviert, IBAN entfernt)
 */
export function bankAccountChoice(bankAccounts, currentId) {
	const options = (bankAccounts?.accounts || []).map((account) => ({ ...account, text: `${account.label} · ${formatIban(account.iban)}` }))
	const chosen = currentId !== null && currentId !== undefined
	const missing = chosen && !options.some((account) => account.id === currentId)
	return {
		show: options.length >= 2 || chosen,
		options,
		defaultAccount: options.find((account) => account.id === bankAccounts?.defaultId) || null,
		missing,
	}
}
