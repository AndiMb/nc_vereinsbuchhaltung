import { showError } from '@nextcloud/dialogs'
import { computed, reactive } from 'vue'
import api from '../api.js'
import { isDonationGroup } from '../lib/amountBasis.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createSharedLoader } from '../lib/sharedLoader.js'

const state = reactive({
	groups: [],
	/** Ohne Spendengruppen (#406): nur diese lassen sich Mitgliedern als Beitrag zuweisen. */
	feeGroups: computed(() => state.groups.filter((g) => !isDonationGroup(g))),
	donationGroups: computed(() => state.groups.filter(isDonationGroup)),
})

const load = createSharedLoader(async (isCurrent) => {
	try {
		const { data } = await api.listContributionGroups()
		if (isCurrent()) { state.groups = data }
		return undefined
	} catch (e) {
		showError(errMsg(e, t('Beitragsgruppen konnten nicht geladen werden')))
		return undefined
	}
})

/** Ohne `force` teilen parallele Aufrufe eine Abfrage; nach Schreibzugriffen `{ force: true }`. */
function loadContributionGroups(opts) {
	return load(opts)
}

export function useContributionGroups() {
	return { state, loadContributionGroups }
}
