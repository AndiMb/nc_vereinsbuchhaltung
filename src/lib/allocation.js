// Regeln fuer die Verteilung einer Buchungszeile auf Kostenstellen (Issue #7).
// Reine Funktionen ohne Vue-Bezug, damit Buchungsdialog, Aufteilen-Dialog und
// App.vue dieselbe Entscheidung treffen - und damit sie ohne Browser pruefbar
// sind. Verbindlich prueft das Backend (AllocationRules.php); hier steht die
// bedienfreundliche Vorstufe.
//
// Eine Verteilung ist eine Liste [{ costCenterId, amount }] mit Betraegen in
// Euro. Im Formular liegt sie je Konto: { [accountId]: [...] } - ein Konto
// kommt in einer Buchung nur einmal vor.
//
// Die Liste ist flach ueber alle Dimensionen (Issue #354): jeder Wert gehoert
// zu genau einer Dimension (valuesById[id].dimensionId), und die Regeln
// "Summe hoechstens Zeilenbetrag" und "folgt dem Betrag" gelten je Dimension.
// 100 EUR ganz auf "Jugend" UND ganz auf "Sommerfest" ist daher gueltig.

import { dimensionLabel } from './dimensions.js'
import { formatMoney } from './format.js'
import { splitSideOf } from './split.js'

const cents = (euro) => Math.round(Number(euro || 0) * 100)

/** Vorzeichen einer Zeile; eine leere Zeile zaehlt als positiv. */
const signOf = (euro) => (cents(euro) < 0 ? -1 : 1)

/**
 * Passt der Anteil zur Zeile? Er braucht einen Betrag ungleich 0 mit dem
 * Vorzeichen der Zeile (Issue #442: eine negative Zeile verteilt sich auf
 * negative Anteile).
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {number} shareEuro Betrag des Anteils
 * @return {boolean}
 */
const fitsLine = (lineAmountEuro, shareEuro) => cents(shareEuro) * signOf(lineAmountEuro) > 0

/**
 * Summe einer Verteilung in Cent. Gerechnet wird je Eintrag in Cent, damit
 * 33,33 + 33,33 + 33,34 wirklich 100 ergibt.
 *
 * Arbeitet auf dem Ausschnitt einer Dimension (so ruft sie der AllocationEditor).
 *
 * @param {Array<{amount: number}>} allocations Verteilung
 * @return {number} Summe in Cent
 */
export function allocatedCents(allocations) {
	return (allocations || []).reduce((sum, a) => sum + cents(a.amount), 0)
}

/**
 * Was von der Zeile keiner Kostenstelle zugeordnet ist (im Ausschnitt einer
 * Dimension).
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {Array} allocations Verteilung
 * @return {number} Rest in Euro (negativ = zu viel verteilt)
 */
export function remainderEuro(lineAmountEuro, allocations) {
	return (cents(lineAmountEuro) - allocatedCents(allocations)) / 100
}

/**
 * Der noch offene Rest in Richtung der Zeile: positiv = noch nicht alles
 * zugeordnet, negativ = zu viel. Bei einer negativen Zeile (Issue #442, z. B.
 * Pfand im Dialog „Umsatz aufteilen“) ist der Rest selbst negativ, solange
 * etwas fehlt; hier zaehlt das Vorzeichen der Zeile.
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile (mit Vorzeichen)
 * @param {Array} allocations Verteilung
 * @return {number} offener Rest in Euro
 */
export function openRemainderEuro(lineAmountEuro, allocations) {
	return remainderEuro(lineAmountEuro, allocations) * signOf(lineAmountEuro)
}

const isBlank = (a) => !a.costCenterId && !cents(a.amount)

/**
 * Die Dimension eines Eintrags: die seines Wertes, soweit bekannt; sonst die
 * eigene Markierung `dimensionId` (leere Zeile, die ein Dimensions-Editor
 * angelegt hat, bevor ein Wert gewaehlt ist); sonst 0. Die Markierung geht nie
 * an die API (toPayload).
 *
 * @param {{costCenterId: number|null, dimensionId?: number}} entry Eintrag der Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID (mit dimensionId)
 * @return {number}
 */
export function dimensionOfEntry(entry, valuesById) {
	return valuesById[entry.costCenterId]?.dimensionId ?? entry.dimensionId ?? 0
}

/**
 * Die Verteilung nach Dimension gruppiert (siehe dimensionOfEntry; ohne
 * Wert und ohne Markierung liegt ein Eintrag unter Schluessel 0).
 *
 * @param {Array<{costCenterId: number}>} allocations Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID (mit dimensionId)
 * @return {{[dimensionId: number]: Array}}
 */
export function byDimension(allocations, valuesById) {
	const groups = {}
	for (const a of allocations || []) {
		const key = dimensionOfEntry(a, valuesById)
		if (!groups[key]) { groups[key] = [] }
		groups[key].push(a)
	}
	return groups
}

/**
 * Ersetzt die Eintraege einer Dimension durch `part`; die uebrigen bleiben in
 * ihrer Reihenfolge (und als dieselben Objekte), `part` steht am Ende. Jeder
 * Eintrag von `part` wird mit `dimensionId` markiert (traegt er sie schon,
 * bleibt das Objekt dasselbe), damit auch leere Zeilen in ihrer Dimension
 * bleiben.
 *
 * @param {Array} allocations Verteilung ueber alle Dimensionen
 * @param {number} dimensionId Dimension, deren Ausschnitt ersetzt wird
 * @param {Array} part neuer Ausschnitt dieser Dimension
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @return {Array}
 */
export function mergeDimension(allocations, dimensionId, part, valuesById) {
	const others = (allocations || []).filter((a) => dimensionOfEntry(a, valuesById) !== dimensionId)
	const stamped = (part || []).map((a) => (a.dimensionId === dimensionId ? a : { ...a, dimensionId }))
	return [...others, ...stamped]
}

/**
 * Erster Fehler einer Verteilung, in der Reihenfolge, in der man ihn behebt.
 * Ganz leere Zeilen (noch nichts gewaehlt) zaehlen nicht. missing, amount und
 * duplicate gelten fuer die ganze Liste, exceeds je Dimension.
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {Array} allocations Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID (Pflicht)
 * @return {null|'missing'|'amount'|'duplicate'|'exceeds'} Fehlercode
 */
export function allocationError(lineAmountEuro, allocations, valuesById) {
	if (!valuesById) { throw new TypeError('allocationError: valuesById fehlt') }
	const rows = (allocations || []).filter((a) => !isBlank(a))
	const seen = new Set()
	for (const a of rows) {
		if (!a.costCenterId) { return 'missing' }
		if (!fitsLine(lineAmountEuro, a.amount)) { return 'amount' }
		if (seen.has(a.costCenterId)) { return 'duplicate' }
		seen.add(a.costCenterId)
	}
	for (const part of Object.values(byDimension(rows, valuesById))) {
		if (Math.abs(allocatedCents(part)) > Math.abs(cents(lineAmountEuro))) { return 'exceeds' }
	}
	return null
}

/**
 * Die Dimension, in der allocationError() den ersten Fehler findet - fuer
 * eine Meldung, die die betroffene Dimension nennt. Gleiche Reihenfolge wie
 * dort; null ohne Fehler oder wenn sich keine Dimension erkennen laesst
 * (fehlender Wert in einer unmarkierten Zeile).
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {Array} allocations Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @return {number|null} ID der Dimension
 */
export function allocationErrorDimension(lineAmountEuro, allocations, valuesById) {
	const rows = (allocations || []).filter((a) => !isBlank(a))
	const known = (id) => (id ? id : null)
	const seen = new Set()
	for (const a of rows) {
		if (!a.costCenterId || !fitsLine(lineAmountEuro, a.amount) || seen.has(a.costCenterId)) { return known(dimensionOfEntry(a, valuesById)) }
		seen.add(a.costCenterId)
	}
	for (const [id, part] of Object.entries(byDimension(rows, valuesById))) {
		if (Math.abs(allocatedCents(part)) > Math.abs(cents(lineAmountEuro))) { return known(Number(id)) }
	}
	return null
}

/**
 * Genau eine Kostenstelle ueber den ganzen Zeilenbetrag - der Normalfall,
 * den das einfache Auswahlfeld abbildet (im Ausschnitt einer Dimension).
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {Array} allocations Verteilung
 * @return {boolean}
 */
export function isSingleFull(lineAmountEuro, allocations) {
	return (allocations || []).length === 1
		&& !!allocations[0].costCenterId
		&& cents(allocations[0].amount) === cents(lineAmountEuro)
}

/**
 * Aendert sich der Zeilenbetrag, wandert je Dimension die eine Kostenstelle
 * ueber den ganzen Betrag mit. Eine bewusste Aufteilung bleibt dagegen stehen -
 * passt sie nicht mehr, meldet das allocationError().
 *
 * @param {number} oldAmountEuro bisheriger Zeilenbetrag
 * @param {number} newAmountEuro neuer Zeilenbetrag
 * @param {Array} allocations Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @return {Array} dieselbe Liste oder die mitgezogene
 */
export function followAmount(oldAmountEuro, newAmountEuro, allocations, valuesById) {
	// Unveraenderter Betrag: dieselbe Liste zurueck, nicht eine gleiche neue -
	// sonst gaelte das Formular als geaendert und der Watcher im Dialog liefe
	// ohne Ende.
	if (cents(oldAmountEuro) === cents(newAmountEuro)) { return allocations }
	const moving = new Set()
	for (const part of Object.values(byDimension(allocations, valuesById))) {
		if (isSingleFull(oldAmountEuro, part)) { moving.add(part[0]) }
	}
	if (!moving.size) { return allocations }
	return allocations.map((a) => (moving.has(a) ? { ...a, amount: Number(newAmountEuro || 0) } : a))
}

/**
 * Die Verteilung, wie sie an die API geht: nur vollstaendige Eintraege.
 *
 * @param {Array} allocations Verteilung
 * @return {Array<{costCenterId: number, amount: number}>}
 */
export function toPayload(allocations) {
	return (allocations || [])
		.filter((a) => a.costCenterId && cents(a.amount) !== 0)
		.map((a) => ({ costCenterId: a.costCenterId, amount: cents(a.amount) / 100 }))
}

/**
 * Die Buchungszeilen, die aus dem Formular entstehen - dieselbe Ableitung
 * wie beim Speichern (App.vue: deriveSimpleAccounts, buildSplitPayloadLines),
 * hier fuer die Anzeige der Kostenstellen je Zeile. Zeilen ohne Konto fehlen.
 *
 * @param {object} form bookingForm
 * @param {string} mode 'simple' | 'expert'
 * @return {Array<{accountId: number, amount: number, side: string}>}
 */
export function bookingLines(form, mode) {
	const total = Number(form.amount || 0)
	let lines
	if (form.splitMode) {
		const splitSide = splitSideOf(form, mode)
		const fixedSide = splitSide === 'credit' ? 'debit' : 'credit'
		const fixedAccountId = mode === 'simple'
			? form.moneyAccountId
			: (splitSide === 'credit' ? form.debitAccountId : form.creditAccountId)
		lines = [
			{ accountId: fixedAccountId, amount: total, side: fixedSide },
			...(form.splitLines || []).map((l) => ({ accountId: l.accountId, amount: Number(l.amount || 0), side: splitSide })),
		]
	} else if (mode === 'simple') {
		const [debit, credit] = form.kind === 'income'
			? [form.moneyAccountId, form.categoryId]
			: [form.categoryId, form.moneyAccountId]
		lines = [{ accountId: debit, amount: total, side: 'debit' }, { accountId: credit, amount: total, side: 'credit' }]
	} else {
		lines = [
			{ accountId: form.debitAccountId, amount: total, side: 'debit' },
			{ accountId: form.creditAccountId, amount: total, side: 'credit' },
		]
	}
	return lines.filter((l) => l.accountId)
}

/**
 * Nur Zeilen auf Ertrags- und Aufwandskonten tragen eine Kostenstelle
 * (wie Account::canCarryCostCenter() im Backend).
 *
 * @param {Array} lines Zeilen aus bookingLines()
 * @param {object} accountsById Konten nach ID
 * @return {Array}
 */
export function carryingLines(lines, accountsById) {
	return lines.filter((l) => {
		const type = accountsById[l.accountId]?.type
		return type === 'income' || type === 'expense'
	})
}

/**
 * Haelt die Verteilungen des Formulars zu den Zeilen passend, wenn sich
 * Konten oder Betraege aendern:
 *
 * - wechselt genau eine Zeile ihr Konto, zieht ihre Verteilung (aller
 *   Dimensionen) mit um (die Mannschaft bleibt dieselbe, nur die Kostenart
 *   aendert sich);
 * - faellt eine Zeile weg oder traegt sie keine Kostenstelle mehr, wird ihre
 *   Verteilung verworfen;
 * - aendert sich ein Betrag, greift followAmount().
 *
 * Aendert sich nichts, kommt dieselbe Referenz zurueck (kein unnoetiges
 * Neuzeichnen, kein falsches "geaendert").
 *
 * @param {Array<{accountId: number, amount: number}>} prevLines tragende Zeilen vorher
 * @param {Array<{accountId: number, amount: number}>} nextLines tragende Zeilen jetzt
 * @param {object} allocations { [accountId]: Verteilung }
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @return {object} Verteilungen, passend zu nextLines
 */
export function syncAllocations(prevLines, nextLines, allocations, valuesById) {
	const current = allocations || {}
	const prevIds = prevLines.map((l) => l.accountId)
	const nextIds = nextLines.map((l) => l.accountId)
	const removed = prevIds.filter((id) => !nextIds.includes(id))
	const added = nextIds.filter((id) => !prevIds.includes(id))
	const movedFrom = removed.length === 1 && added.length === 1 ? removed[0] : null

	const out = {}
	let changed = false
	for (const line of nextLines) {
		const sourceId = movedFrom !== null && line.accountId === added[0] ? movedFrom : line.accountId
		const before = current[sourceId]
		if (!before || !before.length) { continue }
		const prevLine = prevLines.find((l) => l.accountId === sourceId)
		const after = prevLine ? followAmount(prevLine.amount, line.amount, before, valuesById) : before
		out[line.accountId] = after
		if (after !== before || sourceId !== line.accountId) { changed = true }
	}
	const keptKeys = Object.keys(out).length
	const hadKeys = Object.keys(current).filter((id) => current[id] && current[id].length).length
	if (!changed && keptKeys === hadKeys && keptKeys === Object.keys(current).length) { return current }
	return out
}

/**
 * Erster Fehler ueber alle tragenden Zeilen.
 *
 * @param {Array<{accountId: number, amount: number}>} lines tragende Zeilen
 * @param {object} allocations { [accountId]: Verteilung }
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @return {{accountId: number, error: string}|null}
 */
export function firstAllocationError(lines, allocations, valuesById) {
	for (const line of lines) {
		const error = allocationError(line.amount, (allocations || {})[line.accountId], valuesById)
		if (error) { return { accountId: line.accountId, error } }
	}
	return null
}

/**
 * Haengt den Zeilen der API-Nutzlast ihre Verteilung an. Jede Zeile bekommt
 * den Schluessel - auch leer: bei eingeschaltetem Modul heisst das "ersetzen".
 * (Fehlt er, laesst das Backend die bisherige Verteilung stehen.)
 *
 * @param {Array<{accountId: number}>} payloadLines Zeilen fuer die API
 * @param {object} allocations { [accountId]: Verteilung }
 * @param {Array<number>} carryingIds Konten, die eine Kostenstelle tragen duerfen
 * @return {Array}
 */
export function withAllocations(payloadLines, allocations, carryingIds) {
	return payloadLines.map((line) => ({
		...line,
		allocations: carryingIds.includes(line.accountId) ? toPayload((allocations || {})[line.accountId]) : [],
	}))
}

/**
 * Was auf einem Pflichtkonto (Kennzeichen "Kostenstelle verpflichtend",
 * Issue #334) noch keiner Kostenstelle zugeordnet ist. Grundlage eines
 * Hinweises, nie einer Sperre. 0 ohne Kennzeichen, bei voller Zuordnung und
 * bei Ueberverteilung (die meldet allocationError()). Arbeitet auf dem
 * Ausschnitt einer Dimension.
 *
 * @param {number} lineAmountEuro Betrag der Buchungszeile
 * @param {Array} allocations Verteilung
 * @param {object|undefined} account Konto der Zeile
 * @return {number} offener Betrag in Euro
 */
export function requiredRemainder(lineAmountEuro, allocations, account) {
	if (!account?.costCenterRequired) { return 0 }
	const rest = (cents(lineAmountEuro) - allocatedCents((allocations || []).filter((a) => a.costCenterId))) * signOf(lineAmountEuro)
	return rest > 0 ? rest / 100 : 0
}

/**
 * Die Vorgabe-Kostenstelle (z. B. einer Importregel) als Verteilung ueber
 * den ganzen Betrag - oder undefined, wenn sie nicht anwendbar ist: keine
 * Vorgabe, Kostenstelle unbekannt oder inaktiv, ihre Dimension fehlt oder ist
 * inaktiv, Konto traegt keine. Mit undefined bleibt der Request wie ohne die
 * Funktion.
 *
 * Sind die Dimensionen nicht geladen (leere oder fehlende Liste: Request noch
 * unterwegs oder gescheitert), entfaellt die Pruefung der Dimension - sonst
 * ginge die Vorgabe im Bestand mit nur einer Dimension still verloren; der
 * Server wendet sie beim Zuordnen nicht von sich aus an.
 *
 * @param {number|null} costCenterId Vorgabe
 * @param {number} amountEuro Betrag der Zeile
 * @param {object|undefined} account Konto der Zeile
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @param {object} dimensionsById Dimensionen nach ID
 * @return {Array<{costCenterId: number, amount: number}>|undefined}
 */
export function defaultAllocation(costCenterId, amountEuro, account, valuesById, dimensionsById) {
	if (!costCenterId || !(cents(amountEuro) > 0)) { return undefined }
	const value = valuesById[costCenterId]
	if (!value?.active) { return undefined }
	const dimensionsLoaded = Object.keys(dimensionsById || {}).length > 0
	if (dimensionsLoaded && !dimensionsById[value.dimensionId]?.active) { return undefined }
	if (account?.type !== 'income' && account?.type !== 'expense') { return undefined }
	return [{ costCenterId, amount: cents(amountEuro) / 100 }]
}

/**
 * Kurzform fuer die Buchungsliste, je Dimension mit Zuordnung ein Eintrag in
 * der Reihenfolge der Dimensionen: das Kuerzel, bei mehreren "JUG +1". Der
 * Titel nennt jeden Eintrag mit Dimension, Name und Betrag.
 *
 * @param {Array<{costCenterId: number, amount: number}>} allocations Verteilung
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @param {Array} dimensions Dimensionen (mit sortOrder)
 * @return {Array<{dimensionId: number, text: string, title: string}>} leer ohne Verteilung
 */
export function allocationBadges(allocations, valuesById, dimensions) {
	const groups = byDimension(allocations, valuesById)
	const known = [...(dimensions || [])].sort((a, b) => a.sortOrder - b.sortOrder)
	const knownIds = new Set(known.map((d) => d.id))
	// Eintraege, deren Dimension nicht (mehr) in der Liste steht, kommen ans Ende.
	const unknown = Object.keys(groups).map(Number).filter((id) => !knownIds.has(id)).sort((a, b) => a - b).map((id) => ({ id }))
	const badges = []
	for (const dimension of [...known, ...unknown]) {
		const part = (groups[dimension.id] || []).filter((a) => a.costCenterId)
		if (!part.length) { continue }
		const first = valuesById[part[0].costCenterId]?.code ?? `#${part[0].costCenterId}`
		const label = dimensionLabel(dimension)
		badges.push({
			dimensionId: dimension.id,
			text: part.length === 1 ? first : `${first} +${part.length - 1}`,
			title: part
				.map((a) => {
					const value = valuesById[a.costCenterId]
					return `${label}: ${value?.name ?? value?.code ?? `#${a.costCenterId}`} ${formatMoney(a.amount)}`
				})
				.join(' · '),
		})
	}
	return badges
}

/**
 * Die erste Zeile, der eine Pflichtangabe ihres Kontos fehlt (Issue #429) -
 * Grundlage der Sperre bei eingeschalteter Einstellung "Pflichtangaben
 * erzwingen". Dieselbe Regel prüft der Server (RequiredAllocationRules):
 * jede Pflicht-Dimension muss den vollen Zeilenbetrag tragen. Ohne die
 * Einstellung bleibt es beim Hinweis aus requiredRemainder().
 *
 * @param {Array<{accountId: number, amount: number, allocations?: Array}>} lines Zeilen, Beträge in Euro
 * @param {object} valuesById Werte nach ID (liefern die Dimension)
 * @param {(accountId: number) => Array<number|null>} requiredIdsOf Pflicht-Dimensionen eines Kontos;
 *   null steht für die Standarddimension, solange die Dimensionen nicht geladen sind - dann zählt jeder Wert
 * @return {{accountId: number, dimensionId: number|null, missing: number}|null} missing in Euro
 */
export function firstRequiredGap(lines, valuesById, requiredIdsOf) {
	for (const line of lines || []) {
		// Negative Zeilen (Issue #442) zaehlen mit ihrem Betrag; ihre Anteile auch.
		const sign = signOf(line.amount)
		const amount = cents(line.amount) * sign
		const required = requiredIdsOf(line.accountId) || []
		if (amount <= 0 || !required.length) { continue }
		const entries = (line.allocations || []).filter((a) => a.costCenterId)
		for (const dimensionId of required) {
			const part = dimensionId === null
				? entries
				: entries.filter((a) => valuesById[a.costCenterId]?.dimensionId === dimensionId)
			const missing = amount - allocatedCents(part) * sign
			if (missing > 0) { return { accountId: line.accountId, dimensionId, missing: missing / 100 } }
		}
	}
	return null
}
