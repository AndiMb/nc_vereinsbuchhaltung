// Saldo der gefilterten Journalzeilen (Issue #427): was die Treffer eines
// Filters zusammen ergeben. Zustandslos, damit die Logik ohne Vue getestet
// werden kann.
//
// Zwei Rechenweisen, je nach Filter:
// - 'account': der Filter nennt ein Konto (ggf. samt Unterkonten). Dann
//   zählt Soll minus Haben der Buchungszeilen auf genau diesen Konten - bei
//   einer Splittbuchung also nur ihr Teil, nicht der Gesamtbetrag.
// - 'flow': ohne Kontofilter oder mit Kategoriefilter. Dann zählt die
//   Geldrichtung (bookingFlow): Einnahmen minus Ausgaben; Umbuchungen und
//   Buchungen ohne Geldkonto zählen 0.
//
// Gerechnet wird in Cent, damit viele Zeilen keinen Gleitkomma-Rest ergeben.
import { bookingFlow } from './flow.js'

/**
 * @param {object} row Journalzeile aus useJournal
 * @param {Set<number>} ids Konten des Filters
 * @return {number} Soll minus Haben der Zeile auf diesen Konten, in Cent
 */
function accountCents(row, ids) {
	const lines = row.lines || []
	if (lines.length) {
		return lines
			.filter((l) => ids.has(l.accountId))
			.reduce((sum, l) => sum + (l.debitCents || 0) - (l.creditCents || 0), 0)
	}
	const cents = Math.round((Number(row.amount) || 0) * 100)
	return (ids.has(row.debitAccountId) ? cents : 0) - (ids.has(row.creditAccountId) ? cents : 0)
}

/**
 * @param {object} row Journalzeile aus useJournal
 * @param {Object<number, object>} accountsById Konten nach ID
 * @return {number} Betrag in Cent mit dem Vorzeichen der Geldrichtung
 */
function flowCents(row, accountsById) {
	const flow = bookingFlow(row, accountsById)
	if (!flow) { return 0 }
	const cents = Math.round((Number(row.amount) || 0) * 100)
	return flow === 'in' ? cents : -cents
}

/**
 * Saldo der Treffer.
 *
 * @param {object[]} rows gefilterte Journalzeilen
 * @param {{accountId?: number, accountIds?: Set<number>, category?: string}|null} filter
 *   Kontofilter des Journals (effectiveBookingFilter), null = keiner
 * @param {Object<number, object>} accountsById Konten nach ID
 * @return {{cents: number, mode: 'flow'|'account'}}
 */
export function filteredBalance(rows, filter, accountsById) {
	if (filter?.accountId) {
		const ids = filter.accountIds || new Set([filter.accountId])
		return { cents: rows.reduce((sum, r) => sum + accountCents(r, ids), 0), mode: 'account' }
	}
	return { cents: rows.reduce((sum, r) => sum + flowCents(r, accountsById), 0), mode: 'flow' }
}
