import { showError } from '@nextcloud/dialogs'
import { reactive } from 'vue'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createSharedLoader } from '../lib/sharedLoader.js'

/** Regelmäßige Spenden (#406), Zeilen aus GET /donation-plans (DonationPlanService::list()). */
const state = reactive({
	plans: [],
	loaded: false,
})

const load = createSharedLoader(async (isCurrent) => {
	try {
		const { data } = await api.listDonationPlans()
		if (isCurrent()) {
			state.plans = data
			state.loaded = true
		}
	} catch (e) {
		showError(errMsg(e, t('Die regelmäßigen Spenden konnten nicht geladen werden')))
	}
	return undefined
})

/** Ohne `force` teilen parallele Aufrufe eine Abfrage; nach Schreibzugriffen `{ force: true }`. */
function loadDonationPlans(opts) {
	return load(opts)
}

export function useDonationPlans() {
	return { state, loadDonationPlans }
}
