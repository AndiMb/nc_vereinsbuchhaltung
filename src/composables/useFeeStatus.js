import { showError } from '@nextcloud/dialogs'
import { reactive } from 'vue'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { createSharedLoader } from '../lib/sharedLoader.js'

/** Was den Beitrag eines Mitglieds außer der Zuweisung bestimmt: Pausen und der Stand der Ermäßigungsnachweise. */
const state = reactive({
	pauses: [],
	reductions: [],
})

const load = createSharedLoader(async (isCurrent) => {
	try {
		const [pauses, reductions] = await Promise.all([api.listMemberPauses(), api.listReductions()])
		if (isCurrent()) {
			state.pauses = pauses.data
			state.reductions = reductions.data
		}
	} catch (e) {
		showError(errMsg(e, t('Pausen und Ermäßigungen konnten nicht geladen werden')))
	}
})

export function useFeeStatus() {
	return { state, load }
}
