import { showError, showInfo } from '@nextcloud/dialogs'
import { reactive } from 'vue'
import api from '../api.js'
import { pollDelay } from '../lib/aiSuggestions.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createLatestRequest } from '../lib/latestRequest.js'

/**
 * KI-Kontovorschläge (Issue #5): Stand der eigenen Anfragen, geteilt zwischen
 * App.vue (Vorschlags-Chips) und AiSuggestionBar.vue (Knopf und Hinweise). Die
 * Antworten liegen auf dem Server und überstehen ein Neuladen der Seite.
 */
const state = reactive({
	// null = noch nicht gefragt; false = ausgeschaltet oder kein Anbieter
	active: null,
	suggestions: {},
	pending: [],
	unanswered: [],
	failed: [],
	requesting: false,
	// Es wird nicht mehr von selbst nachgesehen, obwohl noch etwas aussteht.
	stalled: false,
	// Zugeordneter Umsatz, für den eine Regel angeboten wird
	ruleOffer: null,
})

const startLoad = createLatestRequest()
let timer = null
let waitingSince = 0

function schedulePoll() {
	clearTimeout(timer)
	timer = null
	if (state.pending.length === 0) {
		waitingSince = 0
		state.stalled = false
		return
	}
	waitingSince ||= Date.now()
	const delay = pollDelay(Date.now() - waitingSince)
	state.stalled = delay === null
	if (delay !== null) { timer = setTimeout(loadAiSuggestions, delay) }
}

/** Fehler bleiben still: die Vorschläge sind eine Zugabe, die Liste funktioniert ohne sie. */
async function loadAiSuggestions() {
	const isCurrent = startLoad()
	try {
		const { data } = await api.aiSuggestions()
		if (!isCurrent()) { return }
		Object.assign(state, data)
	} catch {
		if (!isCurrent()) { return }
	}
	schedulePoll()
}

/** @param {number[]} ids Umsätze, siehe askableTransactions() */
async function requestAiSuggestions(ids) {
	if (state.requesting || !ids.length) { return }
	state.requesting = true
	try {
		const { data } = await api.requestAiSuggestions(ids)
		if (!data.requested) { showInfo(t('Es gibt nichts zu fragen: Die Umsätze sind schon zugeordnet, warten bereits auf eine Antwort, oder es fehlen passende Konten.')) }
		waitingSince = 0
		await loadAiSuggestions()
	} catch (e) {
		showError(errMsg(e, t('Die KI konnte nicht gefragt werden.')))
	} finally {
		state.requesting = false
	}
}

export function useAiSuggestions() {
	return { state, loadAiSuggestions, requestAiSuggestions }
}
