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
