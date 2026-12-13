// Buchungsvorschlaege anderer Apps (#321): welche offenen Vorschlaege zu einer
// offenen Bankzeile passen (Chip in "Zuzuordnen") und womit das Buchungsformular
// vorbelegt wird. Reine Funktionen ohne Vue-Bezug, damit sie ohne Browser
// pruefbar sind. Betraege rechnen wir durchgehend in ganzen Cent; nach Euro
// (Formular, Verteilung) wird erst am Ende geteilt.
//
// Ein Vorschlag so, wie ihn die Oberflaeche erhaelt (Proposal::jsonSerialize()):
// { id, date, amountCents (mit Vorzeichen), description, accountId, costCenterId,
//   group, source, status, updatedAt, ... }.
import { defaultAllocation } from './allocation.js'
import { formatMoney } from './format.js'
import { t, tRaw } from './l10n.js'

/** Hoechstabstand zwischen Vorschlags- und Buchungsdatum in Kalendertagen. */
export const PROPOSAL_DATE_WINDOW_DAYS = 7

/** Hoechstzahl der Teile einer Aufteilung (JournalService::MAX_LINES - 1). */
export const MAX_PROPOSAL_PARTS = 49

const DAY_MS = 86400000

/**
 * Tagesnummer eines Kalenderdatums `YYYY-MM-DD`; NaN, wenn es keines ist
 * (falsches Format oder ein Tag, den es nicht gibt, etwa 2027-02-30).
 *
 * @param {string} iso Datum
 * @return {number}
 */
function dayNumber(iso) {
	const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(typeof iso === 'string' ? iso : '')
	if (!parts) { return NaN }
	const [y, m, d] = parts.slice(1).map(Number)
	const date = new Date(Date.UTC(y, m - 1, d))
	if (date.getUTCFullYear() !== y || date.getUTCMonth() !== m - 1 || date.getUTCDate() !== d) { return NaN }
	return date.getTime() / DAY_MS
}

const byDateThenId = (a, b) => dayNumber(a.date) - dayNumber(b.date) || a.id - b.id

/**
 * Fasst die Vorschlaege eines Kandidaten zu Teilen zusammen: je Konto einer, in
 * der Reihenfolge des ersten Auftretens, je Kostenstelle ein Anteil.
 *
 * @param {Array} sorted Vorschlaege, nach Datum und id sortiert
 * @return {Array<{accountId: number, amountCents: number, costCenters: Array}>}
 */
function buildParts(sorted) {
	const parts = new Map()
	for (const proposal of sorted) {
		let part = parts.get(proposal.accountId)
		if (!part) {
			part = { accountId: proposal.accountId, amountCents: 0, costCenters: [] }
			parts.set(proposal.accountId, part)
		}
		const cents = Math.abs(proposal.amountCents)
		part.amountCents += cents
		if (proposal.costCenterId) {
			const entry = part.costCenters.find((c) => c.costCenterId === proposal.costCenterId)
			if (entry) {
				entry.amountCents += cents
			} else {
				part.costCenters.push({ costCenterId: proposal.costCenterId, amountCents: cents })
			}
		}
	}
	return [...parts.values()]
}

/**
 * Passt dieser Kandidat (Gruppe als Ganzes oder Einzelvorschlag) zur Bankzeile?
 *
 * @param {object} tx Bankzeile
 * @param {Array} candidate Vorschlaege des Kandidaten
 * @param {object} accountsById Konten nach ID
 * @return {boolean}
 */
function fits(tx, candidate, accountsById) {
	const sign = Math.sign(tx.amountCents)
	const txDay = dayNumber(tx.bookingDate)
	if (Number.isNaN(txDay)) { return false }
	let sum = 0
	const accountIds = new Set()
	for (const proposal of candidate) {
		if (Math.sign(proposal.amountCents) !== sign) { return false }
		// Nicht „> Fenster“: ein ungültiges Datum ergibt NaN, und jeder
		// Vergleich mit NaN ist falsch - es würde sonst immer passen.
		if (!(Math.abs(dayNumber(proposal.date) - txDay) <= PROPOSAL_DATE_WINDOW_DAYS)) { return false }
		const account = accountsById[proposal.accountId]
		if (!account || !account.active || (account.type !== 'income' && account.type !== 'expense')) { return false }
		accountIds.add(proposal.accountId)
		sum += proposal.amountCents
	}
	return sum === tx.amountCents && accountIds.size <= MAX_PROPOSAL_PARTS
}

/**
 * Der eine offene Vorschlag bzw. die eine offene Gruppe, die zur Bankzeile
 * passt (Spec §6). Bei keinem oder mehreren Treffern null - der Chip erscheint
 * nur bei Eindeutigkeit.
 *
 * @param {{amountCents: number, bookingDate: string}} tx Bankzeile
 * @param {Array} proposals Vorschlaege (beliebiger Status)
 * @param {object} accountsById Konten nach ID
 * @return {null|{proposalIds: number[], proposalVersions: object, items: Array<{description: string, amountCents: number}>, source: string|null, parts: Array}}
 */
export function matchProposals(tx, proposals, accountsById) {
	if (!tx || !tx.amountCents) { return null }
	const matching = candidatesOf(proposals).filter((c) => fits(tx, c, accountsById || {}))
	return matching.length === 1 ? toMatch(matching[0]) : null
}

/**
 * Wie matchProposals(), aber über alle offenen Bankzeilen zugleich: passt
 * derselbe Kandidat zu mehreren Zeilen, ist er mehrdeutig - dann bekommt
 * keine dieser Zeilen den Chip, die Vorschläge bleiben im Abschnitt.
 *
 * @param {Array<{id: number, amountCents: number, bookingDate: string}>} rows offene Bankzeilen
 * @param {Array} proposals Vorschlaege (beliebiger Status)
 * @param {object} accountsById Konten nach ID
 * @return {Object<number, {proposalIds: number[], source: string|null, parts: Array}>} Treffer je Bankzeilen-ID
 */
export function matchProposalsForRows(rows, proposals, accountsById) {
	const candidates = candidatesOf(proposals)
	if (!candidates.length) { return {} }
	const rowsOfCandidate = new Map(candidates.map((c) => [c, 0]))
	const fitting = []
	for (const tx of rows || []) {
		if (!tx || !tx.amountCents) { continue }
		const matching = candidates.filter((c) => fits(tx, c, accountsById || {}))
		for (const c of matching) { rowsOfCandidate.set(c, rowsOfCandidate.get(c) + 1) }
		fitting.push([tx, matching])
	}
	const out = {}
	for (const [tx, matching] of fitting) {
		if (matching.length === 1 && rowsOfCandidate.get(matching[0]) === 1) {
			out[tx.id] = toMatch(matching[0])
		}
	}
	return out
}

/**
 * Kandidaten aus den offenen Vorschlaegen: jede Gruppe als Ganzes, jeder
 * Vorschlag ohne Gruppe fuer sich.
 *
 * @param {Array} proposals Vorschlaege (beliebiger Status)
 * @return {Array<Array>}
 */
function candidatesOf(proposals) {
	const groups = new Map()
	const candidates = []
	for (const proposal of (proposals || []).filter((p) => p.status === 'open')) {
		if (proposal.group) {
			if (!groups.has(proposal.group)) {
				groups.set(proposal.group, [])
				candidates.push(groups.get(proposal.group))
			}
			groups.get(proposal.group).push(proposal)
		} else {
			candidates.push([proposal])
		}
	}
	return candidates
}

function toMatch(candidate) {
	const sorted = [...candidate].sort(byDateThenId)
	return {
		proposalIds: sorted.map((p) => p.id),
		// Stand je Vorschlag, wie geliefert: geht beim Buchen mit; hat die
		// liefernde App einen Vorschlag inzwischen ersetzt, antwortet der Server 409.
		proposalVersions: Object.fromEntries(sorted.map((p) => [p.id, p.updatedAt])),
		// Wofür der Chip steht (Titel und Beschreibung am Chip).
		items: sorted.map((p) => ({ description: p.description, amountCents: p.amountCents })),
		source: sorted[0].source || null,
		parts: buildParts(sorted),
	}
}

/**
 * Der Chip-Vorschlag in der Form der uebrigen Vorschlaege (computeSuggestion in
 * App.vue), erweitert um die Vorschlags-IDs, die Kostenstellen-Anteile und je
 * Vorschlag eine Zeile „Text: Betrag“ (details) - der Chip nennt sie im Titel,
 * damit vor dem Klick zu sehen ist, welche Vorschlaege er bucht.
 *
 * @param {object} match Ergebnis von matchProposals()
 * @return {{accountId: number, label: string, proposalIds: number[], proposalVersions: object, details: string[], splitParts: Array|null, costCenters: Array}}
 */
export function proposalSuggestion(match) {
	const [first] = match.parts
	return {
		accountId: first.accountId,
		label: tRaw('Aufteilung laut {source}', { source: match.source || t('Andere App') }),
		proposalIds: match.proposalIds,
		proposalVersions: match.proposalVersions,
		details: (match.items || []).map((item) => `${item.description}: ${formatMoney(item.amountCents / 100)}`),
		splitParts: match.parts.length > 1
			? match.parts.map((p) => ({ accountId: p.accountId, amountCents: p.amountCents, costCenterId: null, costCenters: p.costCenters }))
			: null,
		costCenters: first.costCenters,
	}
}

/**
 * Verteilung auf Kostenstellen in Euro; Eintraege, die nicht anwendbar sind
 * (inaktiv, unbekannt, Konto traegt keine), fallen weg.
 *
 * @param {Array<{costCenterId: number, amountCents: number}>} costCenters Anteile in Cent
 * @param {object|undefined} account Konto
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @param {object} dimensionsById Dimensionen nach ID
 * @return {Array<{costCenterId: number, amount: number}>|undefined}
 */
export function proposalAllocations(costCenters, account, valuesById, dimensionsById) {
	const entries = (costCenters || [])
		.map((cc) => defaultAllocation(cc.costCenterId, cc.amountCents / 100, account, valuesById, dimensionsById)?.[0])
		.filter(Boolean)
	return entries.length ? entries : undefined
}

/**
 * Vorbelegung des Buchungsdialogs aus einem einzelnen Vorschlag.
 *
 * @param {object} proposal Vorschlag
 * @param {object} accountsById Konten nach ID
 * @param {number|null} moneyAccountId Geldkonto der Buchung
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @param {object} dimensionsById Dimensionen nach ID
 * @return {{fields: object, accountMismatch: boolean}}
 */
export function proposalBookingForm(proposal, accountsById, moneyAccountId, valuesById, dimensionsById) {
	const positive = proposal.amountCents > 0
	const kind = positive ? 'income' : 'expense'
	const absCents = Math.abs(proposal.amountCents)
	const fields = {
		kind,
		amount: absCents / 100,
		date: proposal.date,
		description: proposal.description,
	}
	let accountMismatch = false
	const account = accountsById?.[proposal.accountId]
	if (account && account.active && (account.type === 'income' || account.type === 'expense')) {
		fields.debitAccountId = positive ? moneyAccountId : account.id
		fields.creditAccountId = positive ? account.id : moneyAccountId
		if (account.type === kind) {
			fields.categoryId = account.id
		} else {
			accountMismatch = true
		}
		const allocations = proposalAllocations([{ costCenterId: proposal.costCenterId, amountCents: absCents }], account, valuesById, dimensionsById)
		if (allocations) { fields.allocations = { [account.id]: allocations } }
	}
	return { fields, accountMismatch }
}
