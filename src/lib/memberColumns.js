import { t } from './l10n.js'

// Spalten der Mitgliederliste (MembersList.vue) zum Aus- und Einblenden. Gemerkt
// werden je Browser die ausgeblendeten, damit ein neues Zusatzfeld von selbst erscheint.

export const HIDDEN_COLUMNS_KEY = 'vbh_member_hidden_columns'

/** Name und Aktionsmenü stehen immer da. */
const FIXED_WIDTH = 230 + 96

/**
 * @param {Array<{id: number, name: string}>} fields Zusatzfelder, die in der Liste stehen
 * @return {Array<{id: string, label: string, width: number}>} in der Reihenfolge der Tabelle; Breiten wie im CSS der Liste
 */
export function memberColumns(fields) {
	return [
		...fields.map((field) => ({ id: `field-${field.id}`, label: field.name, width: 150 })),
		{ id: 'bank', label: t('Bankverbindung'), width: 230 },
		{ id: 'amount', label: t('Betrag'), width: 114 },
		{ id: 'frequency', label: t('Frequenz'), width: 120 },
		{ id: 'due', label: t('Nächste Fälligkeit'), width: 130 },
		{ id: 'state', label: t('Zuweisung'), width: 150 },
		{ id: 'account', label: t('Nextcloud-Konto?'), width: 190 },
	]
}

/**
 * @param {Array<{id: string, width: number}>} columns
 * @param {string[]} hidden
 * @return {number} Mindestbreite der Tabelle in Pixeln
 */
export function memberTableWidth(columns, hidden) {
	return columns.reduce((sum, column) => sum + (hidden.includes(column.id) ? 0 : column.width), FIXED_WIDTH)
}

/** @return {string[]} */
export function readHiddenColumns() {
	try {
		const stored = JSON.parse(localStorage.getItem(HIDDEN_COLUMNS_KEY))
		return Array.isArray(stored) ? stored : []
	} catch { return [] }
}

/** @param {string[]} hidden */
export function writeHiddenColumns(hidden) {
	try { localStorage.setItem(HIDDEN_COLUMNS_KEY, JSON.stringify(hidden)) } catch { /* voll/gesperrt – dann eben ohne */ }
}
