// Eingabe je Dimension an der Buchungszeile (Issue #354): welche Dimension ein
// Eingabefeld bekommt, was dort zur Auswahl steht, welche Eintraege nur noch
// entfernt werden koennen, und die Texte der Felder. Reine Funktionen, damit
// LineDimensions.vue, AllocationEditor.vue und die Vorgabefelder duenn bleiben.
//
// Leitregel: ein Bestand mit genau der unbenannten Standarddimension sieht
// aus wie vor dem Umbau - dieselben Texte, dieselben Schluessel.

import { allocatedCents, byDimension, dimensionOfEntry, mergeDimension } from './allocation.js'
import { activeOf, dimensionLabel, hasMultiple, isUnnamedDefault } from './dimensions.js'
import { t, tRaw } from './l10n.js'

const cents = (euro) => Math.round(Number(euro || 0) * 100)

/**
 * Steht fuer die Standarddimension, solange die Dimensionen nicht geladen sind
 * (zweiter Request, oder er ist gescheitert). Dann gilt das Verhalten von vor
 * dem Umbau: ein Feld ueber die ganze Verteilung, alle aktiven Werte zur
 * Auswahl. `id: null` kennzeichnet diesen Fall.
 */
export const FALLBACK_DIMENSION = Object.freeze({ id: null, isDefault: true, active: true, name: null, singular: null, sortOrder: 0 })

/** Bisherige Kostenstellen-Texte? Ohne geladene Standarddimension und solange sie nicht umbenannt ist. */
const keepsOldTexts = (dimension) => !dimension || isUnnamedDefault(dimension)

/**
 * Die Dimensionen, die an einer Zeile ein Eingabefeld bekommen: jede aktive
 * mit mindestens einem aktiven Wert oder einer vorhandenen Zuordnung, die
 * aktive Standarddimension immer (so wie das Feld vor dem Umbau auch ohne
 * Werte dastand). In `sortOrder`.
 *
 * @param {Array|undefined} dimensions alle Dimensionen (leer = noch nicht geladen)
 * @param {Array} values alle Werte (aktiv und inaktiv)
 * @param {Array} allocations Verteilung der Zeile ueber alle Dimensionen
 * @param {object} valuesById Werte nach ID
 * @return {Array} Dimensionen
 */
export function editorDimensions(dimensions, values, allocations, valuesById) {
	if (!(dimensions || []).length) { return [FALLBACK_DIMENSION] }
	const groups = byDimension(allocations, valuesById)
	return activeOf(dimensions).filter((d) => d.isDefault
		|| (values || []).some((v) => v.active && v.dimensionId === d.id)
		|| (groups[d.id] || []).length > 0)
}

/**
 * Der Ausschnitt, den der Editor einer Dimension zeigt.
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @param {Array} allocations Verteilung der Zeile
 * @param {object} valuesById Werte nach ID
 * @return {Array}
 */
export function editorPart(dimension, allocations, valuesById) {
	if (dimension.id === null) { return allocations || [] }
	return byDimension(allocations, valuesById)[dimension.id] || []
}

/**
 * Schreibt den Ausschnitt eines Editors in die Verteilung der Zeile zurueck.
 *
 * @param {Array} allocations Verteilung der Zeile
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @param {Array} part neuer Ausschnitt
 * @param {object} valuesById Werte nach ID
 * @return {Array} vollstaendige Verteilung
 */
export function mergeEditorPart(allocations, dimension, part, valuesById) {
	if (dimension.id === null) { return part }
	return mergeDimension(allocations, dimension.id, part, valuesById)
}

/**
 * Eintraege, die kein Editor zeigt, weil ihre Dimension inaktiv ist (oder
 * nicht mehr in der Liste steht). Sie duerfen an der Buchung bleiben, lassen
 * sich aber nur noch entfernen. Leere Zeilen und Eintraege ohne bekannte
 * Dimension zaehlen nicht.
 *
 * @param {Array|undefined} dimensions alle Dimensionen
 * @param {Array} allocations Verteilung der Zeile
 * @param {object} valuesById Werte nach ID
 * @return {Array<{entry: object, dimension: object|undefined, value: object|undefined}>}
 */
export function inactiveEntries(dimensions, allocations, valuesById) {
	if (!(dimensions || []).length) { return [] }
	const active = new Set(activeOf(dimensions).map((d) => d.id))
	return (allocations || [])
		.filter((a) => a.costCenterId)
		.filter((a) => {
			const dimensionId = dimensionOfEntry(a, valuesById)
			return dimensionId !== 0 && !active.has(dimensionId)
		})
		.map((entry) => ({
			entry,
			dimension: dimensions.find((d) => d.id === dimensionOfEntry(entry, valuesById)),
			value: valuesById[entry.costCenterId],
		}))
}

/**
 * Inaktive Dimensionen, denen an der Zeile mehr zugeordnet ist, als sie
 * hergibt. Speichern geht erst, wenn ein Eintrag entfernt ist.
 *
 * @param {number} lineAmountEuro Betrag der Zeile
 * @param {Array|undefined} dimensions alle Dimensionen
 * @param {Array} allocations Verteilung der Zeile
 * @param {object} valuesById Werte nach ID
 * @return {Array} Dimensionen (unbekannte als { id })
 */
export function overflowingInactive(lineAmountEuro, dimensions, allocations, valuesById) {
	const groups = {}
	for (const { entry, dimension } of inactiveEntries(dimensions, allocations, valuesById)) {
		const id = dimensionOfEntry(entry, valuesById)
		if (!groups[id]) { groups[id] = { dimension: dimension ?? { id }, entries: [] } }
		groups[id].entries.push(entry)
	}
	return Object.values(groups)
		.filter((g) => Math.abs(allocatedCents(g.entries)) > Math.abs(cents(lineAmountEuro)))
		.map((g) => g.dimension)
}

/**
 * Auswahl im Editor einer Dimension: ihre aktiven Werte, dazu inaktive, die
 * an der Zeile schon zugeordnet sind; nach Kuerzel. In der Ersatzdimension
 * alle aktiven Werte (wie vor dem Umbau).
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @param {Array} rows Ausschnitt des Editors
 * @param {Array} values alle Werte
 * @param {object} valuesById Werte nach ID
 * @return {Array}
 */
export function editorOptions(dimension, rows, values, valuesById) {
	const belongs = (v) => dimension.id === null || v.dimensionId === dimension.id
	const list = (values || []).filter((v) => v.active && belongs(v))
	for (const row of rows || []) {
		const value = valuesById[row.costCenterId]
		if (value && belongs(value) && !list.includes(value)) { list.push(value) }
	}
	return list.sort((a, b) => String(a.code).localeCompare(String(b.code), 'de', { numeric: true }))
}

/**
 * Auswahl eines Vorgabefeldes: die angebotenen Werte, dazu der gespeicherte,
 * falls er nicht (mehr) darunter ist - sonst zeigte das Feld ihn nicht an.
 *
 * @param {Array} values angebotene Werte
 * @param {number|null} storedId gespeicherter Wert
 * @param {object} valuesById Werte nach ID
 * @return {Array}
 */
export function withStoredValue(values, storedId, valuesById) {
	const list = [...(values || [])]
	const stored = valuesById[storedId]
	if (stored && !list.some((v) => v.id === stored.id)) { list.push(stored) }
	return list
}

/**
 * Texte des Editors einer Dimension. Die unbenannte Standarddimension behaelt
 * die bisherigen Schluessel; jede andere nennt sich beim Namen (als Nutzerdatum
 * per tRaw eingesetzt).
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @return {object} Funktionen, die je den fertigen Text liefern
 */
export function editorTexts(dimension) {
	if (keepsOldTexts(dimension)) {
		return {
			rowLabel: (n) => t('Kostenstelle {n}', { n }),
			choose: () => t('– Kostenstelle wählen –'),
			rowAmount: (n) => t('Betrag für Kostenstelle {n}', { n }),
			rowRemove: (n) => t('Kostenstelle {n} entfernen', { n }),
			add: () => t('+ Kostenstelle'),
			missing: () => t('Einem Betrag fehlt die Kostenstelle.'),
			amount: () => t('Jede Kostenstelle braucht einen Betrag ungleich 0 mit dem Vorzeichen ihrer Zeile.'),
			duplicate: () => t('Jede Kostenstelle nur einmal je Zeile.'),
			rest: (amount) => t('Rest ohne Kostenstelle: {amount}', { amount }),
			required: (amount) => t('Für dieses Konto ist eine Kostenstelle vorgesehen; {amount} sind noch nicht zugeordnet.', { amount }),
			requiredEnforced: (amount) => t('Für dieses Konto ist eine Kostenstelle verpflichtend; {amount} sind noch nicht zugeordnet.', { amount }),
		}
	}
	const label = dimensionLabel(dimension)
	return {
		rowLabel: (n) => tRaw('{label} {n}', { label }, { n }),
		choose: () => tRaw('– {label} wählen –', { label }),
		rowAmount: (n) => tRaw('Betrag für {label} {n}', { label }, { n }),
		rowRemove: (n) => tRaw('{label} {n} entfernen', { label }, { n }),
		add: () => tRaw('+ {label}', { label }),
		missing: () => tRaw('Einem Betrag fehlt die Angabe „{label}“.', { label }),
		amount: () => tRaw('Jeder Eintrag „{label}“ braucht einen Betrag ungleich 0 mit dem Vorzeichen seiner Zeile.', { label }),
		duplicate: () => tRaw('Jeden Eintrag „{label}“ nur einmal je Zeile.', { label }),
		rest: (amount) => tRaw('Rest ohne {name}: {amount}', { name: label }, { amount }),
		required: (amount) => tRaw('Für dieses Konto ist die Angabe „{label}“ vorgesehen; {amount} sind noch nicht zugeordnet.', { label }, { amount }),
		requiredEnforced: (amount) => tRaw('Für dieses Konto ist die Angabe „{label}“ verpflichtend; {amount} sind noch nicht zugeordnet.', { label }, { amount }),
	}
}

/**
 * Sichtbare Beschriftung und Screenreader-Beschriftung des Feldes einer
 * Dimension. Der Buchungsdialog nennt bei mehreren Zeilen das Konto
 * (`account`), der Aufteilen-Dialog die Zeilennummer nur fuer den Screenreader
 * (`row`) - genau wie vor dem Umbau.
 *
 * @param {object} dimension Dimension (oder FALLBACK_DIMENSION)
 * @param {{account?: string, row?: number}} context Konto bzw. Zeilennummer
 * @return {{visible: string, aria: string}}
 */
export function lineLabels(dimension, { account = '', row = 0 } = {}) {
	if (keepsOldTexts(dimension)) {
		if (account) {
			const text = tRaw('Kostenstelle für {account}', { account })
			return { visible: text, aria: text }
		}
		return { visible: t('Kostenstelle'), aria: row ? t('Kostenstelle Zeile {n}', { n: row }) : t('Kostenstelle') }
	}
	const label = dimensionLabel(dimension)
	if (account) {
		const text = tRaw('{label} für {account}', { label, account })
		return { visible: text, aria: text }
	}
	return { visible: label, aria: row ? tRaw('{label} Zeile {n}', { label }, { n: row }) : label }
}

/**
 * Beschriftung des Schalters „… verpflichtend“ am Konto, je Dimension.
 *
 * @param {object|null} dimension Dimension (null = nicht geladen, dann wie bisher)
 * @return {string}
 */
export function requiredSwitchLabel(dimension) {
	if (keepsOldTexts(dimension)) { return t('Kostenstelle verpflichtend') }
	return tRaw('{label} verpflichtend', { label: dimensionLabel(dimension) })
}

/**
 * Die Dimensionen, in denen das Konto eine Angabe vorsieht: das Feld des
 * Servers, sonst (aelterer Stand) das Kennzeichen der Standarddimension.
 *
 * @param {object|undefined} account Konto
 * @param {object|null} defaultDimension Standarddimension (null = nicht geladen)
 * @return {number[]}
 */
export function requiredDimensionIdsOf(account, defaultDimension) {
	if (Array.isArray(account?.requiredDimensionIds)) { return account.requiredDimensionIds }
	// Ohne geladene Dimensionen steht null fuer die Ersatzdimension (FALLBACK_DIMENSION)
	return account?.costCenterRequired ? [defaultDimension?.id ?? null] : []
}

/**
 * Hinweis unter den Schaltern am Konto. Genau eine gewaehlte aktive Dimension
 * nennt sich beim Namen, mehrere bleiben neutral, keine gibt keinen Hinweis.
 *
 * @param {Array} activeDimensions aktive Dimensionen (die Schalter)
 * @param {number[]} requiredIds gewaehlte Dimensionen
 * @return {string} leer, wenn keine aktive Dimension gewaehlt ist
 */
export function accountRequiredHint(activeDimensions, requiredIds, enforced = false) {
	const chosen = (activeDimensions || []).filter((d) => (requiredIds || []).includes(d.id))
	if (!chosen.length) { return '' }
	// Mit der Einstellung "Pflichtangaben erzwingen" (Issue #429) stimmt
	// "Speichern bleibt immer möglich" nicht mehr.
	if (enforced) {
		return t('Buchungen von Hand auf dieses Konto lassen sich nur mit den gewählten Angaben speichern. Automatische Buchungen (Import-Regeln, Einzüge, Rechnungszahlungen) werden weiter gebucht; der Bericht listet nicht zugeordnete Beträge.')
	}
	if (chosen.length === 1) { return requiredHint(chosen[0]) }
	return t('Beim Buchen auf dieses Konto erinnert die App an die gewählten Angaben; der Bericht listet nicht zugeordnete Beträge. Speichern bleibt immer möglich.')
}

/**
 * Screenreader-Beschriftung des Vorgabefeldes eines Regelteils.
 *
 * @param {object|null} defaultDimension Standarddimension (null = nicht geladen)
 * @param {number} n Nummer des Anteils
 * @return {string}
 */
export function partSelectLabel(defaultDimension, n) {
	if (keepsOldTexts(defaultDimension)) { return t('Kostenstelle Anteil {n}', { n }) }
	return tRaw('{label} Anteil {n}', { label: dimensionLabel(defaultDimension) }, { n })
}

/**
 * Meldung beim Speichern, wenn eine Verteilung nicht passt. Im Bestand mit nur
 * der unbenannten Standarddimension (oder ohne geladene Dimensionen) der
 * bisherige Satz; sonst nennt sie die betroffene Dimension, und laesst die sich
 * nicht erkennen, bleibt sie neutral.
 *
 * @param {Array|undefined} dimensions alle Dimensionen
 * @param {number|null} dimensionId betroffene Dimension (allocationErrorDimension)
 * @param {'line'|'section'} where Aufteilen-Dialog (Zeile) oder Buchungsdialog (Abschnitt)
 * @return {string}
 */
export function allocationProblemText(dimensions, dimensionId, where) {
	const list = dimensions || []
	if (!hasMultiple(list) && (!list.length || isUnnamedDefault(list[0]))) {
		return where === 'section'
			? t('Die Verteilung auf Kostenstellen passt noch nicht – bitte im Abschnitt „Kostenstelle“ korrigieren.')
			: t('Die Verteilung auf Kostenstellen passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
	}
	const dimension = list.find((d) => d.id === dimensionId)
	if (!dimension) { return t('Die Verteilung passt noch nicht – bitte in der betroffenen Zeile korrigieren.') }
	const name = dimensionLabel(dimension, true)
	return where === 'section'
		? tRaw('Die Verteilung auf {name} passt noch nicht – bitte im Abschnitt „{label}“ korrigieren.', { name, label: dimensionLabel(dimension) })
		: tRaw('Die Verteilung auf {name} passt noch nicht – bitte in der betroffenen Zeile korrigieren.', { name })
}

/**
 * Hinweis zu einer Dimension, die am Konto verpflichtend ist.
 *
 * @param {object|null} defaultDimension die Dimension (null = nicht geladen, dann wie bisher)
 * @return {string}
 */
export function requiredHint(defaultDimension) {
	if (keepsOldTexts(defaultDimension)) {
		return t('Beim Buchen auf dieses Konto erinnert die App an die Kostenstelle; der Bericht „Kostenstellen“ listet nicht zugeordnete Beträge. Speichern bleibt immer möglich.')
	}
	return tRaw('Beim Buchen auf dieses Konto erinnert die App an die Angabe „{label}“; der Bericht listet nicht zugeordnete Beträge. Speichern bleibt immer möglich.', { label: dimensionLabel(defaultDimension) })
}

/**
 * Hinweis unter der Vorgabe einer Beitragsgruppe (gilt nur fuer die
 * Standarddimension).
 *
 * @param {object|null} defaultDimension Standarddimension (null = nicht geladen)
 * @param {Array} [dimensions] alle Dimensionen; mit mehreren aktiven bleibt der Text neutral
 * @return {string}
 */
export function contributionDefaultHint(defaultDimension, dimensions = []) {
	if (activeOf(dimensions).length > 1) {
		return t('Beiträge dieser Gruppe werden beim Verbuchen des Einzugs den hier gewählten Vorgaben zugeordnet.')
	}
	if (keepsOldTexts(defaultDimension)) {
		return t('Beiträge dieser Gruppe werden beim Verbuchen des Einzugs dieser Kostenstelle zugeordnet.')
	}
	return tRaw('Beiträge dieser Gruppe werden beim Verbuchen des Einzugs dem hier gewählten Eintrag „{label}“ zugeordnet.', { label: dimensionLabel(defaultDimension) })
}

/**
 * Fehlermeldung der Sperre "Pflichtangaben erzwingen" (Issue #429): welchem
 * Konto welche Angabe fehlt. Gleicher Wortlaut wie die Meldung des Servers
 * (RequiredDimensionGuard).
 *
 * @param {string} account Kontobezeichnung (Nummer und Name)
 * @param {object|null} dimension die fehlende Dimension (null = nicht geladen)
 * @param {string} amount offener Betrag, fertig formatiert
 * @return {string}
 */
export function requiredProblemText(account, dimension, amount) {
	return tRaw('Für das Konto „{account}“ ist die Angabe „{label}“ verpflichtend; {amount} sind noch nicht zugeordnet.', { account, label: dimensionLabel(dimension) }, { amount })
}

/**
 * Die Pflicht-Dimensionen, die sich tatsächlich angeben lassen (Issue #429):
 * eine deaktivierte Dimension hat kein Eingabefeld und wird deshalb nicht
 * verlangt - so hält es auch der Server (RequiredDimensionGuard). Für die
 * Sperre und den Zuordnen-Dialog; der Hinweis im Feld braucht das nicht, weil
 * es für eine deaktivierte Dimension gar kein Feld gibt.
 *
 * @param {Array<number|null>|undefined} ids Pflicht-Dimensionen eines Kontos (requiredDimensionIdsOf)
 * @param {object} dimensionsById Dimensionen nach ID
 * @return {Array<number|null>}
 */
export function activeRequiredIds(ids, dimensionsById) {
	return (ids || []).filter((id) => id === null || dimensionsById?.[id]?.active !== false)
}
