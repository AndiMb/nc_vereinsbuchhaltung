// Dimensionen der Buchungszeile (Issue #354): Kostenstellen, Kostenträger, ...
// Reine Funktionen für Beschriftung und Auswahl; geladen werden sie von
// useDimensions.js.

import { t, tRaw } from './l10n.js'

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
 * Was der Kopf eines Dimensionsblocks im Stammdatenbereich zeigt. Mit genau
 * einer aktiven Dimension bleibt es bei der bisherigen Ansicht (nur
 * „Umbenennen“). Eine inaktive Dimension zeigt immer Überschrift mit
 * „(inaktiv)“ und „Aktivieren“ - auch als einzige, sonst gäbe es keinen Weg
 * zurück (ältere Bestände können so dastehen).
 *
 * @param {Array} dimensions alle Dimensionen
 * @param {object} dimension die Dimension des Blocks
 * @return {{heading: boolean, toggle: boolean, move: boolean, remove: boolean}}
 */
export function dimensionActions(dimensions, dimension) {
	const multiple = hasMultiple(dimensions)
	const inactive = !dimension.active
	return {
		heading: multiple || inactive,
		toggle: multiple || inactive,
		move: multiple,
		remove: multiple && !dimension.isDefault,
	}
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

/**
 * Texte rund um die Werte einer Dimension (Anlegen, Speichern, Löschen,
 * Beschriftungen). Die unbenannte Standarddimension behält die bisherigen
 * Kostenstellen-Texte; jede andere Dimension nennt sich beim Namen, den der
 * Verein ihr gegeben hat.
 *
 * @param {object} dimension Dimension aus der API
 * @return {object} Funktionen, die je den fertigen Text liefern
 */
export function valueTexts(dimension) {
	if (isUnnamedDefault(dimension)) {
		return {
			created: () => t('Kostenstelle angelegt.'),
			createFailed: () => t('Kostenstelle konnte nicht angelegt werden'),
			saveFailed: () => t('Kostenstelle konnte nicht gespeichert werden'),
			deleteTitle: () => t('Kostenstelle löschen'),
			deleteConfirm: (code, name) => tRaw('Kostenstelle „{code} {name}" löschen?', { code, name }),
			deleted: () => t('Kostenstelle gelöscht.'),
			ariaCode: (name) => tRaw('Kürzel der Kostenstelle {name}', { name }),
			ariaName: (code) => tRaw('Name der Kostenstelle {code}', { code }),
			ariaActive: (code) => tRaw('Kostenstelle {code} aktiv', { code }),
			ariaDelete: (code) => tRaw('Kostenstelle {code} löschen', { code }),
			empty: () => t('Noch keine Kostenstelle angelegt.'),
		}
	}
	const label = dimensionLabel(dimension)
	return {
		created: () => tRaw('{label} angelegt.', { label }),
		createFailed: () => tRaw('{label} konnte nicht angelegt werden', { label }),
		saveFailed: () => tRaw('{label} konnte nicht gespeichert werden', { label }),
		deleteTitle: () => tRaw('{label} löschen', { label }),
		deleteConfirm: (code, name) => tRaw('{label} „{code} {name}" löschen?', { label, code, name }),
		deleted: () => tRaw('{label} gelöscht.', { label }),
		ariaCode: (name) => tRaw('Kürzel von {label} {name}', { label, name }),
		ariaName: (code) => tRaw('Name von {label} {code}', { label, code }),
		ariaActive: (code) => tRaw('{label} {code} aktiv', { label, code }),
		ariaDelete: (code) => tRaw('{label} {code} löschen', { label, code }),
		empty: () => t('Noch kein Eintrag angelegt.'),
	}
}

/**
 * Hinweis unter den Werte-Tabellen zu inaktiven Einträgen. Der bisherige Satz
 * gilt nur für den Bestand mit genau der unbenannten Standarddimension.
 *
 * @param {Array} dimensions alle Dimensionen
 * @return {string}
 */
export function inactiveHint(dimensions) {
	if ((dimensions || []).length === 1 && isUnnamedDefault(dimensions[0])) {
		return t('Eine inaktive Kostenstelle steht beim Buchen nicht mehr zur Auswahl; ihre bisherigen Beträge bleiben im Bericht. Löschen geht nur, solange ihr noch kein Betrag zugeordnet ist.')
	}
	return t('Ein inaktiver Eintrag steht beim Buchen nicht mehr zur Auswahl; seine bisherigen Beträge bleiben im Bericht. Löschen geht nur, solange ihm noch kein Betrag zugeordnet ist.')
}
