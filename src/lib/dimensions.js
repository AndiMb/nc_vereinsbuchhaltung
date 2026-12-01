// Dimensionen der Buchungszeile (Issue #354): Kostenstellen, Kostenträger, ...
// Reine Funktionen für Beschriftung und Auswahl; geladen werden sie von
// useDimensions.js.

import { t } from './l10n.js'

/**
 * Anzeigename einer Dimension. Die Standarddimension heißt, solange niemand
 * sie umbenannt hat (name/singular sind null), wie bisher „Kostenstelle(n)“.
 *
 * @param {object|undefined} dimension Dimension aus der API
 * @param {boolean} plural Mehrzahl (`name`) statt Einzahl (`singular`)
 * @return {string}
 */
export function dimensionLabel(dimension, plural = false) {
	const own = plural ? dimension?.name : dimension?.singular
	return own || (plural ? t('Kostenstellen') : t('Kostenstelle'))
}

/**
 * Die Standarddimension, die noch ihren Ursprungsnamen trägt.
 *
 * @param {object|undefined} dimension Dimension aus der API
 * @return {boolean}
 */
export function isUnnamedDefault(dimension) {
	return !!dimension?.isDefault && !dimension.name
}

/**
 * Gibt es mehr als eine Dimension? Erst dann zeigt die Oberfläche die
 * Dimension überhaupt an.
 *
 * @param {Array} dimensions Dimensionen
 * @return {boolean}
 */
export function hasMultiple(dimensions) {
	return (dimensions || []).length > 1
}

/**
 * Die aktiven Dimensionen in der Reihenfolge `sortOrder`.
 *
 * @param {Array} dimensions Dimensionen
 * @return {Array}
 */
export function activeOf(dimensions) {
	return (dimensions || []).filter((d) => d.active).sort((a, b) => a.sortOrder - b.sortOrder)
}

/**
 * Neue `sortOrder`-Werte für „Nach oben“/„Nach unten“: die Dimension tauscht
 * ihren Platz mit dem Nachbarn in der Reihenfolge `sortOrder` (bei Gleichstand
 * nach `id`). Am Rand der Liste gibt es nichts zu tauschen.
 *
 * @param {Array} dimensions Dimensionen
 * @param {number} id die zu verschiebende Dimension
 * @param {number} direction -1 nach oben, 1 nach unten
 * @return {Array<{id: number, sortOrder: number}>|null} die zwei zu speichernden Dimensionen, bewegte zuerst
 */
export function swapWithNeighbour(dimensions, id, direction) {
	const sorted = [...(dimensions || [])].sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)
	const index = sorted.findIndex((d) => d.id === id)
	const neighbour = sorted[index + direction]
	if (index < 0 || !neighbour) { return null }
	const moved = sorted[index]
	// Bei gleichem sortOrder genügt ein Tausch nicht: die bewegte Dimension muss davor/dahinter landen.
	const movedOrder = moved.sortOrder === neighbour.sortOrder ? neighbour.sortOrder + direction : neighbour.sortOrder
	return [
		{ id: moved.id, sortOrder: movedOrder },
		{ id: neighbour.id, sortOrder: moved.sortOrder },
	]
}
