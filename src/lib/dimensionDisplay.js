// Anzeige je Dimension (Issue #354): Etikett in der Buchungsliste, Bericht,
// Budget-Dialog und Name des Berichtseintrags. Reine Funktionen, damit die
// Komponenten keine Fallunterscheidung im Template tragen.
//
// Leitregel: ein Bestand mit genau der unbenannten Standarddimension sieht
// aus wie vor dem Umbau - dieselben Texte, dieselben Schluessel. Jede andere
// Dimension nennt sich beim Namen, den der Verein ihr gegeben hat; der Name
// ist ein Nutzerdatum und wird per tRaw eingesetzt, nie durch t() geschickt.

import { dimensionLabel, hasMultiple, isUnnamedDefault } from './dimensions.js'
import { formatMoney } from './format.js'
import { t, tRaw } from './l10n.js'

/** Bisherige Kostenstellen-Texte? Ohne geladene Dimension und solange die Standarddimension nicht umbenannt ist. */
const keepsOldTexts = (dimension) => !dimension || isUnnamedDefault(dimension)

/**
 * Titel und aria-label eines Etiketts der Buchungsliste. Im Bestand mit nur
 * der unbenannten Standarddimension (oder ohne geladene Dimensionen) wie
 * bisher: Kuerzel und Betrag je Kostenstelle, davor „Kostenstellen:“. Sonst
 * der Titel des Eintrags aus allocationBadges(), der Dimension, Name und
 * Betrag nennt.
 *
 * @param {{dimensionId: number, title: string}} badge Eintrag aus allocationBadges()
 * @param {Array<{costCenterId: number, amount: number}>} allocations Verteilung ueber alle Dimensionen (je Wert summiert)
 * @param {object} valuesById Kostenstellenwerte nach ID
 * @param {Array|undefined} dimensions alle Dimensionen
 * @return {{title: string, ariaLabel: string}}
 */
export function badgeAttributes(badge, allocations, valuesById, dimensions) {
	const list = dimensions || []
	if (!hasMultiple(list) && (!list.length || isUnnamedDefault(list[0]))) {
		const details = (allocations || [])
			.map((a) => `${valuesById[a.costCenterId]?.code ?? '#' + a.costCenterId} ${formatMoney(a.amount)}`)
			.join(', ')
		return { title: details, ariaLabel: tRaw('Kostenstellen: {list}', { list: details }) }
	}
	return { title: badge.title, ariaLabel: badge.title }
}

/**
 * Die Dimension aus dem Query-Parameter `dimension` der Berichts-URL. Nur die
 * ID einer bekannten Dimension, die nicht die Standarddimension ist, zaehlt
 * (auch eine inaktive: ihre alten Buchungen bleiben auswertbar). Alles andere
 * - unbekannt, keine Zahl, die Standarddimension selbst - heisst `null`: der
 * Bericht der Standarddimension, ohne Parameter in der URL.
 *
 * @param {string|string[]|undefined} raw Wert aus route.query.dimension
 * @param {Array} dimensions alle Dimensionen
 * @return {number|null}
 */
export function dimensionIdFromQuery(raw, dimensions) {
	if (typeof raw !== 'string' || !/^\d+$/.test(raw)) { return null }
	const dimension = (dimensions || []).find((d) => d.id === Number(raw))
	return dimension && !dimension.isDefault ? dimension.id : null
}

/**
 * Die gewählte Dimension des Berichts nach dem (Neu-)Laden der Liste: gibt es
 * sie nicht mehr (gelöscht) oder ist es die Standarddimension, gilt `null` -
 * der Bericht der Standarddimension, ohne Parameter in der URL. Solange die
 * Liste leer ist (noch nicht geladen), bleibt die Wahl stehen.
 *
 * @param {number|null} id gewählte Dimension (`null` = Standarddimension)
 * @param {Array|undefined} dimensions alle Dimensionen
 * @return {number|null}
 */
export function keptDimensionId(id, dimensions) {
	if (id === null || !(dimensions || []).length) { return id }
	const dimension = dimensions.find((d) => d.id === id)
	return dimension && !dimension.isDefault ? dimension.id : null
}

/**
 * Name des Berichts im Reiter „Berichte“: bei einer Dimension ihr Name (die
 * unbenannte heisst wie bisher „Kostenstellen“), bei mehreren allgemein.
 *
 * @param {Array} dimensions alle Dimensionen
 * @param {object|null} defaultDimension Standarddimension (null = nicht geladen)
 * @return {string}
 */
export function reportEntryName(dimensions, defaultDimension) {
	if (hasMultiple(dimensions)) { return t('Kostenstellen und Dimensionen') }
	return dimensionLabel(defaultDimension ?? undefined, true)
}

/**
 * Texte des Berichts einer Dimension.
 *
 * @param {object|null} dimension `dimension` aus der Berichtsantwort (null = noch nicht geladen)
 * @return {object} fertige Texte
 */
export function reportTexts(dimension) {
	if (keepsOldTexts(dimension)) {
		return {
			hint: t('Einnahmen, Ausgaben und Ergebnis je Kostenstelle – nach den Beträgen, die beim Buchen zugeordnet wurden. Was keiner Kostenstelle zugeordnet ist, steht unter „Ohne Kostenstelle“.'),
			requiredOpenHint: t('Für diese Konten ist eine Kostenstelle vorgesehen. Die Beträge sind noch keiner Kostenstelle zugeordnet – ein Klick auf das Konto führt zu den Buchungen.'),
			empty: t('Noch keine Beträge einer Kostenstelle zugeordnet.'),
			filterLabel: t('Kostenstellen:'),
			filterAria: t('Kostenstellen auswählen'),
			without: t('Ohne Kostenstelle'),
			printTitle: t('Druckfertiger Bericht je Kostenstelle (öffnet in neuem Tab, dort drucken oder als PDF speichern)'),
			csvTitle: t('Bericht je Kostenstelle als CSV exportieren'),
		}
	}
	const label = dimensionLabel(dimension)
	const name = dimensionLabel(dimension, true)
	const without = tRaw('Ohne {label}', { label })
	return {
		hint: tRaw('Einnahmen, Ausgaben und Ergebnis je {label} – nach den Beträgen, die beim Buchen zugeordnet wurden. Was keinem Eintrag zugeordnet ist, steht unter „{without}“.', { label, without }),
		requiredOpenHint: tRaw('Für diese Konten ist die Angabe „{label}“ vorgesehen. Die Beträge sind noch nicht zugeordnet – ein Klick auf das Konto führt zu den Buchungen.', { label }),
		empty: tRaw('Noch keine Beträge der Dimension „{name}“ zugeordnet.', { name }),
		filterLabel: tRaw('{name}:', { name }),
		filterAria: tRaw('{name} auswählen', { name }),
		without,
		printTitle: tRaw('Druckfertiger Bericht je {label} (öffnet in neuem Tab, dort drucken oder als PDF speichern)', { label }),
		csvTitle: tRaw('Bericht je {label} als CSV exportieren', { label }),
	}
}

/**
 * Texte des Dialogs „Budget planen“ fuer eine Dimension.
 *
 * @param {object|null} dimension die Dimension, fuer die geplant wird (null = nicht geladen)
 * @return {{hint: string, empty: string}}
 */
export function budgetTexts(dimension) {
	if (keepsOldTexts(dimension)) {
		return {
			hint: t('Je Kostenstelle ein Planwert für die Einnahmen und einer für die Ausgaben des Geschäftsjahres. Gespeichert wird beim Verlassen des Feldes; ein leeres Feld heißt: kein Plan.'),
			empty: t('Es gibt noch keine aktive Kostenstelle.'),
		}
	}
	const label = dimensionLabel(dimension)
	const name = dimensionLabel(dimension, true)
	return {
		hint: tRaw('Je Eintrag „{label}“ ein Planwert für die Einnahmen und einer für die Ausgaben des Geschäftsjahres. Gespeichert wird beim Verlassen des Feldes; ein leeres Feld heißt: kein Plan.', { label }),
		empty: tRaw('Es gibt noch keinen aktiven Eintrag in „{name}“.', { name }),
	}
}
