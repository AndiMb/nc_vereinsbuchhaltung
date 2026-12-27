import { showError } from '@nextcloud/dialogs'
import { reactive } from 'vue'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createSharedLoader } from '../lib/sharedLoader.js'

/** Zusatzfelder der Mitglieder (#320): geteilter Zustand, analog useMembers.js. */
const state = reactive({
	memberFields: [],
})

const load = createSharedLoader(async (isCurrent) => {
	try {
		const { data } = await api.listMemberFields()
		if (isCurrent()) { state.memberFields = data }
	} catch (e) {
		showError(errMsg(e, t('Zusatzfelder konnten nicht geladen werden')))
	}
})

/** Ohne `force` teilen parallele Aufrufe eine Abfrage; nach Schreibzugriffen `{ force: true }`. */
function loadMemberFields(opts) {
	return load(opts)
}

export function useMemberFields() {
	return { state, loadMemberFields }
}
