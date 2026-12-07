// Vorgaben je Dimension (Issue #354): Regeln, Rechnungspositionen und
// Beitragsgruppen tragen eine Liste von Wert-IDs (`defaults`), hoechstens einen
// je Dimension. Reine Funktionen fuer die Vorgabefelder.
//
// Leitregel: ein Bestand mit genau der unbenannten Standarddimension sieht aus
// wie vorher - ein Feld "Kostenstelle", dieselbe Spaltenueberschrift.

import { dimensionLabel, hasMultiple } from './dimensions.js'
import { t, tRaw } from './l10n.js'

/** Dimension eines Wertes: ohne eigene gilt die Standarddimension; ohne geladene Dimensionen gibt es nur eine (null). */
function dimensionKey(value, dimensions) {
	if (!(dimensions || []).length) { return null }
	return value.dimensionId ?? (dimensions.find((d) => d.isDefault)?.id ?? null)
}

/**
 * Der Wert je Dimension: { [dimensionId]: valueId }.
 *
 * @param {Array<number>} ids Vorgaben
 * @param {Array} dimensions alle Dimensionen
 * @param {object} valuesById Werte nach ID
 * @return {object}
 */
export function defaultsByDimension(ids, dimensions, valuesById) {
	const result = {}
	for (const id of ids || []) {
		const value = valuesById[id]
		if (!value) { continue }
		// Je Dimension zaehlt der erste Wert (ohne geladene Dimensionen: der erste ueberhaupt).
		const key = dimensionKey(value, dimensions)
		if (!(key in result)) { result[key] = id }
	}
	return result
}

/**
 * Ersetzt den Wert einer Dimension in der Liste (null entfernt ihn). Werte
 * anderer, auch inaktiver Dimensionen bleiben; das Ergebnis steht in der
 * Reihenfolge der Dimensionen.
 *
 * @param {Array<number>} ids Vorgaben
 * @param {number|null} dimensionId betroffene Dimension
 * @param {number|null} valueId neuer Wert, null = entfernen
 * @param {Array} dimensions alle Dimensionen
 * @param {object} valuesById Werte nach ID
 * @return {Array<number>}
 */
export function withDimensionValue(ids, dimensionId, valueId, dimensions, valuesById) {
	if (!(dimensions || []).length) {
		// Ersatzfeld ohne geladene Dimensionen: nur den angezeigten (ersten) Wert
		// ersetzen, alle anderen Vorgaben bleiben.
		const list = [...(ids || [])]
		const index = list.findIndex((id) => valuesById[id])
		const has = valueId !== null && valueId !== undefined
		if (index < 0) { return has ? [valueId, ...list] : list }
		if (has) { list[index] = valueId } else { list.splice(index, 1) }
		return list
	}
	const order = new Map([...(dimensions || [])]
		.sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)
		.map((d, i) => [d.id, i]))
	const keyOf = (id) => (valuesById[id] ? dimensionKey(valuesById[id], dimensions) : undefined)
	const rank = (id) => order.get(keyOf(id)) ?? Number.MAX_SAFE_INTEGER
	const kept = (ids || []).filter((id) => keyOf(id) !== dimensionId)
	if (valueId !== null && valueId !== undefined) { kept.push(valueId) }
	return kept
		.map((id, i) => ({ id, i }))
		.sort((a, b) => rank(a.id) - rank(b.id) || a.i - b.i)
		.map((x) => x.id)
}

/**
 * Auswahl eines Vorgabefeldes: aktive Werte der Dimension, dazu der gespeicherte.
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION mit id null: alle Werte)
 * @param {Array} values alle Werte
 * @param {object} valuesById Werte nach ID
 * @param {number|null} storedId gespeicherter Wert
 * @return {Array}
 */
export function fieldOptions(dimension, values, valuesById, storedId) {
	const belongs = (v) => dimension.id === null || (v.dimensionId ?? (dimension.isDefault ? dimension.id : undefined)) === dimension.id
	const list = (values || []).filter((v) => v.active && belongs(v))
	const stored = valuesById[storedId]
	if (stored && !list.some((v) => v.id === stored.id)) { list.push(stored) }
	return list
}

/**
 * Vorgaben in inaktiven Dimensionen: bleiben gespeichert, lassen sich nur entfernen.
 *
 * @param {Array<number>} ids Vorgaben
 * @param {Array} dimensions alle Dimensionen
 * @param {object} valuesById Werte nach ID
 * @return {Array<{dimension: object, value: object, text: string}>}
 */
export function inactiveDefaults(ids, dimensions, valuesById) {
	const list = []
	for (const id of ids || []) {
		const value = valuesById[id]
		if (!value) { continue }
		const key = dimensionKey(value, dimensions)
		const dimension = (dimensions || []).find((d) => d.id === key)
		if (dimension && !dimension.active) {
			list.push({ dimension, value, text: tRaw('{label}: {code} (deaktiviert)', { label: dimensionLabel(dimension), code: value.code }) })
		}
	}
	return list
}

/**
 * Kuerzel der Vorgaben fuer Tabellenspalten.
 *
 * Die Server-Liste steht in der Dimensionsreihenfolge zum Zeitpunkt des
 * Speicherns; nach dem Umsortieren der Dimensionen ordnet die Anzeige neu.
 *
 * @param {Array<number>} ids Vorgaben
 * @param {object} valuesById Werte nach ID
 * @param {Array} [dimensions] alle Dimensionen; ohne bleibt die Reihenfolge der Liste
 * @return {string}
 */
export function defaultsCodes(ids, valuesById, dimensions = []) {
	let list = [...(ids || [])]
	if ((dimensions || []).length) {
		const order = new Map([...dimensions]
			.sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)
			.map((d, i) => [d.id, i]))
		const rank = (id) => (valuesById[id] ? order.get(dimensionKey(valuesById[id], dimensions)) : undefined) ?? Number.MAX_SAFE_INTEGER
		list = list
			.map((id, i) => ({ id, i }))
			.sort((a, b) => rank(a.id) - rank(b.id) || a.i - b.i)
			.map((x) => x.id)
	}
	return list.map((id) => valuesById[id]?.code ?? `#${id}`).join(' · ')
}

/**
 * Spaltenkopf: bei mehreren Dimensionen "Vorgaben", sonst der bisherige Titel.
 *
 * @param {Array} dimensions alle Dimensionen
 * @param {string} oldTitle bisheriger Titel
 * @return {string}
 */
export function defaultsColumnTitle(dimensions, oldTitle) {
	return hasMultiple(dimensions) ? t('Vorgaben') : oldTitle
}

/**
 * Beschriftung eines Vorgabefeldes; die unbenannte Standarddimension heisst "Kostenstelle".
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @return {string}
 */
export function fieldLabel(dimension) {
	return dimensionLabel(dimension)
}
