// Zuordnen eines Bankumsatzes (Issue #429): reicht die Kontowahl, oder
// braucht es den Dialog für die Dimensionen? Zustandslos, damit die Regel
// ohne Vue getestet werden kann.
import { firstRequiredGap } from './allocation.js'

/**
 * Der Dialog öffnet sich, wenn das gewählte Konto eine Pflicht-Dimension hat,
 * die die mitgebrachte Verteilung (Vorgabe einer Regel) nicht voll abdeckt -
 * unabhängig davon, ob Pflichtangaben erzwungen werden: auch als Erinnerung
 * soll die Angabe gleich hier möglich sein statt später im Buchungsdialog.
 * Konten ohne Pflicht-Dimension werden wie bisher sofort zugeordnet.
 *
 * @param {number|null} accountId gewähltes Gegenkonto
 * @param {Array<{costCenterId: number, amount: number}>|undefined} allocations mitgebrachte Verteilung
 * @param {number} amountEuro Betrag des Umsatzes ohne Vorzeichen
 * @param {{enabled: boolean, valuesById: object, requiredIdsOf: (accountId: number) => Array<number|null>}} ctx
 *   Kostenstellen eingeschaltet?, Werte nach ID, Pflicht-Dimensionen eines Kontos
 * @return {boolean}
 */
export function needsAssignDialog(accountId, allocations, amountEuro, ctx) {
	if (!ctx.enabled || !accountId) { return false }
	return firstRequiredGap([{ accountId, amount: amountEuro, allocations: allocations || [] }], ctx.valuesById, ctx.requiredIdsOf) !== null
}
