import { showError } from '@nextcloud/dialogs'
import { computed, reactive } from 'vue'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { useDimensions } from './useDimensions.js'

/**
 * Kostenstellen an der Buchungszeile (Issue #7): geteilter Zustand für
 * Buchungsdialog, Aufteilen-Dialog, Buchungsliste und Bericht.
 *
 * `enabled` spiegelt den Schalter der Einstellungen. Solange er aus ist,
 * zeigt keine Komponente etwas von der Funktion, und die Liste wird gar
 * nicht erst geladen.
 *
 * Nicht zu verwechseln mit useCostCenters.js: das sind die
 * Auswertungsgruppen, die ganze Konten zusammenfassen.
 */
const state = reactive({
	enabled: false,
	// Einstellung "Pflichtangaben erzwingen" (Issue #429): Pflicht-Dimensionen
	// eines Kontos sperren dann das Speichern von Hand, statt nur zu erinnern.
	enforceRequired: false,
	// Erst wenn die Einstellungen gelesen sind, ist `enabled` verlaesslich -
	// bis dahin darf niemand aus "aus" Schluesse ziehen (Deep-Link).
	known: false,
	bookingCostCenters: [],
})

const bookingCostCentersById = computed(() => {
	const map = {}
	for (const cc of state.bookingCostCenters) { map[cc.id] = cc }
	return map
})

/** Nur diese stehen für eine neue Zuordnung zur Auswahl. */
const activeBookingCostCenters = computed(() => state.bookingCostCenters.filter((cc) => cc.active))

const { state: dimensionsState, defaultDimension, loadDimensions, clearDimensions } = useDimensions()

/** Aktive Werte einer Dimension - die Auswahl für eine neue Zuordnung. */
function valuesOf(dimensionId) {
	return state.bookingCostCenters.filter((cc) => cc.active && cc.dimensionId === dimensionId)
}

/**
 * Aktive Werte der aktiven Standarddimension (der Normalfall: nur diese eine),
 * sonst leer. Solange die Dimensionen nicht geladen sind (eigener Request,
 * oder er ist gescheitert), alle aktiven Werte wie vor Issue #354 - sonst
 * stünde ein Vorgabefeld leer da.
 */
const defaultDimensionValues = computed(() => {
	if (!dimensionsState.dimensions.length) { return activeBookingCostCenters.value }
	const dimension = defaultDimension.value
	return dimension?.active ? valuesOf(dimension.id) : []
})

/** @return {Promise<Array|null>} die geladenen Kostenstellen, oder null bei Fehler (bereits als Toast gemeldet) */
async function loadBookingCostCenters() {
	try {
		const { data } = await api.bookingCostCenters()
		state.bookingCostCenters = data
		return data
	} catch (e) {
		showError(errMsg(e, t('Kostenstellen konnten nicht geladen werden')))
		return null
	}
}

/**
 * Lädt Dimensionen und Werte nacheinander, Dimensionen zuerst. Beide Abrufe
 * legen am Server bei Bedarf die Standarddimension an; gleichzeitig gestellt,
 * konnten daraus zwei werden (Issue #354).
 *
 * @return {Promise<void>}
 */
async function loadBookingCostCenterData() {
	await loadDimensions()
	await loadBookingCostCenters()
}

/**
 * Übernimmt den Schalter aus den Einstellungen und lädt die Liste, sobald
 * die Funktion eingeschaltet ist.
 *
 * @param {boolean} enabled Wert von `cost_centers_enabled`
 * @param {boolean} enforceRequired Wert von `cost_centers_enforce_required`; gilt nur eingeschaltet
 * @return {Promise<void>} erfüllt, wenn geladen (oder geleert) ist
 */
function setBookingCostCentersEnabled(enabled, enforceRequired = false) {
	state.enabled = !!enabled
	state.enforceRequired = !!enabled && !!enforceRequired
	state.known = true
	if (state.enabled) {
		return loadBookingCostCenterData()
	}
	state.bookingCostCenters = []
	clearDimensions()
	return Promise.resolve()
}

export function useBookingCostCenters() {
	return { state, bookingCostCentersById, activeBookingCostCenters, defaultDimensionValues, valuesOf, loadBookingCostCenters, loadBookingCostCenterData, setBookingCostCentersEnabled }
}
