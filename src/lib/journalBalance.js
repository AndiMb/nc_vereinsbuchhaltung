// Saldo der gefilterten Journalzeilen (Issue #427): was die Treffer eines
// Filters zusammen ergeben. Zustandslos, damit die Logik ohne Vue getestet
// werden kann.
//
// Zwei Rechenweisen, je nach Filter:
// - 'account': der Filter nennt ein Konto (ggf. samt Unterkonten). Dann
//   zählt Soll minus Haben der Buchungszeilen auf genau diesen Konten - bei
//   einer Splittbuchung also nur ihr Teil, nicht der Gesamtbetrag.
// - 'flow': ohne Kontofilter oder mit Kategoriefilter. Dann zählt, was die
//   Treffer an den Geldkonten (isBank: Bank, Kasse) bewegen: Soll minus Haben
//   über alle Geldkonten, also Einnahmen minus Ausgaben. Eine Umbuchung
//   zwischen Geldkonten hebt sich auf, eine Buchung ohne Geldkonto zählt 0.
//   Bewusst zeilenweise und nicht über bookingFlow(): das ist eine
//   Anzeigehilfe, die gemischte Splittbuchungen neutral lässt - hier ginge
//   deren Geld verloren. Die Eröffnungsbuchung ist Anfangsbestand, keine
//   Einnahme, und bleibt außen vor.
//
// Gerechnet wird in Cent, damit viele Zeilen keinen Gleitkomma-Rest ergeben.

// Belegnummer der Eröffnungsbuchung (JournalMapper::OPENING_REF).
const OPENING_REF = 'EB'

/**
 * @param {object} row Journalzeile aus useJournal
 * @param {(id: number) => boolean} counts gehört das Konto zur Rechnung?
 * @return {number} Soll minus Haben der Zeile auf diesen Konten, in Cent
 */
function netCents(row, counts) {
	const lines = row.lines || []
	if (lines.length) {
		return lines
			.filter((l) => counts(l.accountId))
			.reduce((sum, l) => sum + (l.debitCents || 0) - (l.creditCents || 0), 0)
	}
	const cents = Math.round((Number(row.amount) || 0) * 100)
	return (counts(row.debitAccountId) ? cents : 0) - (counts(row.creditAccountId) ? cents : 0)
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
		return { cents: rows.reduce((sum, r) => sum + netCents(r, (id) => ids.has(id)), 0), mode: 'account' }
	}
	const isMoney = (id) => !!accountsById[id]?.isBank
	const cents = rows
		.filter((r) => r.documentRef !== OPENING_REF)
		.reduce((sum, r) => sum + netCents(r, isMoney), 0)
	return { cents, mode: 'flow' }
}
