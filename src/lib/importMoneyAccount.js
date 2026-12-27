// Frage nach dem Geldkonto im Import-Dialog: an keinem Geldkonto steht eine
// IBAN, also nennt der Mensch einmal, wohin der Auszug gehört. Zustandslos,
// damit die Regeln ohne Vue getestet werden können.

/**
 * Vorauswahl: bei einer einzigen IBAN das vorgeschlagene Konto. Bei mehreren
 * bleibt alles offen – welche zu welchem Konto gehört, kann die App nicht wissen.
 *
 * @param {{ibans: string[], suggestedId: number}|null} question moneyAccountQuestion der Vorschau
 * @return {{[iban: string]: number|null}}
 */
export function initialMoneyAccounts(question) {
	const ibans = question?.ibans ?? []
	return Object.fromEntries(ibans.map((iban) => [iban, ibans.length === 1 ? question.suggestedId : null]))
}

/**
 * @param {{[iban: string]: number|null}} choices
 * @return {'open'|'duplicate'|'ready'}
 */
export function moneyAccountsState(choices) {
	const ids = Object.values(choices)
	if (ids.some((id) => !id)) { return 'open' }
	return new Set(ids).size < ids.length ? 'duplicate' : 'ready'
}
