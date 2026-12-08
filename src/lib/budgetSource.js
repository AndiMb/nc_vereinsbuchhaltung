// Auswahl „Ist aus“ im Finanzplan (#381): das Ist kommt entweder aus den
// Buchungen des gewählten Zeitraums (Vorgabe) oder aus allem, was einem
// Dimensionswert zugeordnet ist – über alle Buchungszeiträume.

import { deCollator } from './collator.js'
import { tRaw as defaultTRaw } from './l10n.js'

/**
 * Einträge der Auswahl „Ist aus“: zuerst „Buchungen des Zeitraums“ (id null),
 * dann je Dimension in `sortOrder` deren Werte nach Kürzel, dann Name. Werte
 * ohne bekannte Dimension zählen zur Standarddimension (wie auf dem Server),
 * Dimensionen ohne Werte entfallen. `group` ist der Name der Dimension.
 *
 * @param {Array} dimensions alle Dimensionen (useDimensions)
 * @param {Array} values alle Dimensionswerte (useBookingCostCenters)
 * @param {function(string, object=): string} tRaw Übersetzung wie tRaw() (Vorgabe): Kürzel und Namen sind Nutzerdaten
 * @return {Array<{id: number|null, label: string, group?: string}>}
 */
export function budgetSourceOptions(dimensions, values, tRaw = defaultTRaw) {
	const options = [{ id: null, label: tRaw('Buchungen des Zeitraums') }]
	const dims = [...(dimensions || [])].sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)
	const known = new Set(dims.map((d) => d.id))
	// Ohne geladene Dimensionen gibt es nur die eine (unbenannte) Standarddimension.
	const defaultId = dims.find((d) => d.isDefault)?.id ?? null
	const groups = dims.length ? dims : [{ id: null, name: null }]
	for (const dim of groups) {
		const own = (values || [])
			.filter((v) => (known.has(v.dimensionId) ? v.dimensionId : defaultId) === dim.id)
			.sort((a, b) => deCollator.compare(a.code || '', b.code || '') || deCollator.compare(a.name || '', b.name || ''))
		const group = dim.name || tRaw('Kostenstellen')
		for (const v of own) {
			const label = v.code
				? tRaw('{code} {name} (alle Buchungszeiträume)', { code: v.code, name: v.name })
				: tRaw('{name} (alle Buchungszeiträume)', { name: v.name })
			options.push({ id: v.id, label: v.active ? label : `${label} (${tRaw('inaktiv')})`, group })
		}
	}
	return options
}

/**
 * „2028 Budget 2028“ – Kürzel und Name des Werts, auf den sich das Ist bezieht.
 *
 * @param {{valueCode?: string|null, valueName: string}|null} source die Quelle aus dem Bericht
 * @return {string}
 */
export function sourceValueLabel(source) {
	if (!source) { return '' }
	return source.valueCode ? `${source.valueCode} ${source.valueName}` : source.valueName
}

/**
 * Zusatz zur Überschrift („Ist aus Projekte: Jugend, alle Buchungszeiträume“); die
 * unbenannte Standarddimension heißt wie bisher „Kostenstellen“.
 *
 * @param {object|null} source die Quelle aus dem Bericht
 * @param {function(string, object=): string} tRaw Übersetzung für Texte mit Nutzerdaten
 * @param {function(string): string} t Übersetzung für feste Texte
 * @return {string}
 */
export function sourceHeading(source, tRaw, t) {
	if (!source) { return '' }
	return tRaw('Ist aus {dimension}: {value}, alle Buchungszeiträume', { dimension: source.dimensionName || t('Kostenstellen'), value: sourceValueLabel(source) })
}
