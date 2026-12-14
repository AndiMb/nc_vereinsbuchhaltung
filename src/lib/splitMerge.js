// Zeilen des Dialogs „Umsatz aufteilen“ mit demselben Konto (Issue #442).
//
// Eine Buchung hat je Konto hoechstens eine Zeile, die Kostenstellen-Anteile
// haengen an der Zeile (vbh_line_alloc, je Zeile und Wert einmal); der Server
// lehnt ein doppeltes Konto ab (BookingService::validateParts). Der Nutzer
// denkt dagegen in Zeilen - „50 EUR auf 1234 fuer Kostenstelle 1, 50 EUR auf
// 1234 fuer Kostenstelle 2“. Vor dem Speichern werden solche Zeilen deshalb
// zu einem Teil je Konto zusammengefasst: Betraege addiert, Anteile
// nebeneinander, Anteile desselben Werts addiert.
//
// Ein Wert gehoert zu genau einer Dimension; wer nach Wert addiert, addiert
// also je Dimension. Waren die Zeilen fuer sich gueltig (Summe je Dimension
// hoechstens Zeilenbetrag), ist es der Teil auch.

const cents = (euro) => Math.round(Number(euro || 0) * 100)

/**
 * Fasst Zeilen mit demselben Konto zusammen. Reihenfolge: erstes Auftreten
 * des Kontos. Zeilen ohne Konto bleiben einzeln stehen. Gerechnet wird in
 * Cent; Eintraege ohne Wert fallen weg. Die Eingabe bleibt unveraendert.
 *
 * @param {Array<{accountId: number|null, amount: number, allocations?: Array<{costCenterId: number|null, amount: number}>}>} rows Zeilen in Euro
 * @return {Array<{accountId: number|null, amount: number, allocations: Array<{costCenterId: number, amount: number}>}>}
 */
export function mergeSplitRows(rows) {
	const parts = []
	const byAccount = new Map()
	for (const row of rows || []) {
		let part = row.accountId ? byAccount.get(row.accountId) : undefined
		if (!part) {
			part = { accountId: row.accountId, cents: 0, shares: new Map() }
			parts.push(part)
			if (row.accountId) { byAccount.set(row.accountId, part) }
		}
		part.cents += cents(row.amount)
		for (const a of row.allocations || []) {
			if (!a.costCenterId || !cents(a.amount)) { continue }
			part.shares.set(a.costCenterId, (part.shares.get(a.costCenterId) || 0) + cents(a.amount))
		}
	}
	return parts.map((p) => ({
		accountId: p.accountId,
		amount: p.cents / 100,
		allocations: [...p.shares].map(([costCenterId, c]) => ({ costCenterId, amount: c / 100 })),
	}))
}

/**
 * Konten, die in der Aufteilung zugleich mit positivem und negativem Betrag
 * vorkommen (Issue #442). Zusammengefasst ergaeben sie eine Buchungszeile,
 * deren Kostenstellen-Anteile verschiedene Vorzeichen haetten - das laesst
 * sich nicht speichern. Der Nutzer verrechnet sie dann selbst in einer Zeile.
 *
 * @param {Array<{accountId: number|null, amount: number}>} rows Zeilen in Euro
 * @return {Array<number>} betroffene Konten, nach erstem Auftreten
 */
export function mixedSignAccountIds(rows) {
	const signs = new Map()
	const mixed = []
	for (const { accountId, amount } of rows || []) {
		const c = cents(amount)
		if (!accountId || !c) { continue }
		const sign = Math.sign(c)
		if (signs.has(accountId) && signs.get(accountId) !== sign && !mixed.includes(accountId)) { mixed.push(accountId) }
		if (!signs.has(accountId)) { signs.set(accountId, sign) }
	}
	return mixed
}

/**
 * Kommt ein Konto in mehr als einer Zeile vor? Grundlage des Hinweises im
 * Dialog, dass diese Zeilen eine Buchungszeile werden.
 *
 * @param {Array<{accountId: number|null}>} rows Zeilen des Dialogs
 * @return {Array<number>} die mehrfach gewaehlten Konten, nach erstem Auftreten
 */
export function sharedAccountIds(rows) {
	const seen = new Set()
	const shared = []
	for (const { accountId } of rows || []) {
		if (!accountId) { continue }
		if (seen.has(accountId) && !shared.includes(accountId)) { shared.push(accountId) }
		seen.add(accountId)
	}
	return shared
}
