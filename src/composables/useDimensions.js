import { showError } from '@nextcloud/dialogs'
import { computed, reactive } from 'vue'
import api from '../api.js'
import { activeOf, hasMultiple } from '../lib/dimensions.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'

/**
 * Dimensionen der Buchungszeile (Issue #354): Kostenstellen, Kostenträger, ...
 * Geteilter Zustand für Buchungsdialog, Buchungsliste, Bericht und Einstellungen.
 *
 * Geladen und geleert wird zusammen mit den Kostenstellen
 * (useBookingCostCenters.js: setBookingCostCentersEnabled). Die Abhängigkeit
 * läuft nur in diese eine Richtung - dieses Modul kennt useBookingCostCenters
 * nicht, damit beim Laden der Module kein Kreis entsteht.
 */
const state = reactive({
	dimensions: [],
})

const dimensionsById = computed(() => {
	const map = {}
	for (const d of state.dimensions) { map[d.id] = d }
	return map
})

/** Nur diese stehen für eine neue Zuordnung zur Auswahl, in `sortOrder`. */
const activeDimensions = computed(() => activeOf(state.dimensions))

/** Die Standarddimension (`isDefault`), solange sie geladen ist. */
const defaultDimension = computed(() => state.dimensions.find((d) => d.isDefault) ?? null)

/** Mehr als eine Dimension: erst dann zeigt die Oberfläche die Dimension an. */
const multiple = computed(() => hasMultiple(state.dimensions))

/** @return {Promise<Array|null>} die geladenen Dimensionen, oder null bei Fehler (bereits als Toast gemeldet) */
async function loadDimensions() {
	try {
		const { data } = await api.dimensions()
		state.dimensions = data
		return data
	} catch (e) {
		showError(errMsg(e, t('Dimensionen konnten nicht geladen werden')))
		return null
	}
}

/** Leert die Liste (Kostenstellen ausgeschaltet). */
function clearDimensions() {
	state.dimensions = []
}

export function useDimensions() {
	return { state, dimensionsById, activeDimensions, defaultDimension, multiple, loadDimensions, clearDimensions }
}
