// KI-Kontovorschläge (Issue #5): welche Umsätze gefragt werden und wann die
// Oberfläche nachsieht. Zustandslos, damit es ohne Vue getestet werden kann.

/** Umsätze je Anfrage, wie AiSuggestionService::MAX_PER_REQUEST. */
export const MAX_PER_REQUEST = 200

/**
 * Die Umsätze, die der Knopf an die KI schickt: offen, in keinem
 * abgeschlossenen Geschäftsjahr, ohne jeden Vorschlag und nicht schon
 * unterwegs. Wozu die KI kein Konto fand, wird erst wieder gefragt, wenn sonst
 * nichts übrig ist – etwa nachdem ein passendes Konto angelegt wurde.
 *
 * @param {Array<{id: number, status: string, bookingDate: string}>} transactions
 * @param {object} suggestionsById vorhandene Vorschläge jeder Herkunft
 * @param {{pending: number[], unanswered: number[]}} state Stand vom Server
 * @param {(date: string) => boolean} isDateClosed
 * @return {{ids: number[], retry: boolean}}
 */
export function askableTransactions(transactions, suggestionsById, state, isDateClosed) {
	const pending = new Set(state.pending)
	const unanswered = new Set(state.unanswered)
	const ids = transactions
		.filter((tx) => tx.status !== 'assigned' && !suggestionsById[tx.id] && !pending.has(tx.id) && !isDateClosed(tx.bookingDate))
		.map((tx) => tx.id)
	const fresh = ids.filter((id) => !unanswered.has(id))
	const retry = fresh.length === 0 && ids.length > 0
	return { ids: (retry ? ids : fresh).slice(0, MAX_PER_REQUEST), retry }
}

/**
 * Wartezeit bis zum nächsten Nachsehen: erst alle 4 Sekunden, nach einer Minute
 * alle 15. Nach zehn Minuten null: dann läuft vermutlich kein Hintergrunddienst.
 *
 * @param {number} elapsedMs Zeit seit der Anfrage
 * @return {number|null}
 */
export function pollDelay(elapsedMs) {
	if (elapsedMs < 60_000) { return 4000 }
	return elapsedMs < 600_000 ? 15_000 : null
}

/**
 * Anlass, nach einem übernommenen KI-Vorschlag eine Importregel anzubieten: nur
 * mit Zahlungspartner und nur, wenn es für ihn noch keine gibt.
 *
 * @param {{counterparty: string|null}} tx
 * @param {Array<{matchField: string, matchValue: string}>} rules
 * @return {boolean}
 */
export function canOfferRule(tx, rules) {
	const partner = (tx.counterparty || '').trim().toLowerCase()
	return partner !== '' && !rules.some((r) => r.matchField === 'counterparty' && r.matchValue.toLowerCase() === partner)
}
