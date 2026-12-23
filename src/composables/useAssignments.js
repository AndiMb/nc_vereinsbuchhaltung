import { showError } from '@nextcloud/dialogs'
import { reactive } from 'vue'
import api from '../api.js'
import { isDonationAssignment } from '../lib/amountBasis.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createSharedLoader } from '../lib/sharedLoader.js'

/**
 * `assignments` sind die Beiträge. Regelmäßige Spenden (#406) sind für den Server
 * auch Zuweisungen, haben aber eigene Regeln und den Unterreiter „Spenden“
 * (useDonationPlans.js); hier zählt nur, zu welchen Gruppen es welche gibt.
 */
const state = reactive({
	assignments: [],
	donationGroupIds: [],
})

const load = createSharedLoader(async (isCurrent) => {
	try {
		const { data } = await api.listAssignments()
		if (isCurrent()) {
			state.assignments = data.filter((a) => !isDonationAssignment(a))
			state.donationGroupIds = [...new Set(data.filter(isDonationAssignment).map((a) => a.groupId))]
		}
		return undefined
	} catch (e) {
		showError(errMsg(e, t('Zuweisungen konnten nicht geladen werden')))
		return undefined
	}
})

/** Ohne `force` teilen parallele Aufrufe eine Abfrage; nach Schreibzugriffen `{ force: true }`. */
function loadAssignments(opts) {
	return load(opts)
}

export function useAssignments() {
	return { state, loadAssignments }
}
