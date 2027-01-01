import { reactive } from 'vue'
import { t } from '../lib/l10n.js'
import { useConfirm } from './useConfirm.js'

/**
 * Die Mitglieder-Seite (MemberPage.vue): welches Mitglied offen ist. Geteilter
 * Zustand, weil sie von vielen Stellen geöffnet wird (Liste, „Neu“-Menü,
 * Aufgaben-Flyout, Forderungen, Spenden) und die Adresse ihr folgt (App.vue).
 *
 * `target`: null = Liste, 'new' = Aufnahme, 'donor' = Aufnahme eines externen
 * Spenders (#406), sonst die Mitglieds-ID.
 */
export const NEW_MEMBER = 'new'
export const NEW_DONOR = 'donor'

const state = reactive({
	target: null,
	/** Abschnitt, zu dem beim Öffnen gescrollt wird, z. B. 'mandate'. */
	section: '',
	/** Zählt jedes Öffnen: App.vue zeigt daraufhin den Reiter „Mitglieder“. */
	openings: 0,
	/** Es gibt ungespeicherte Eingaben (meldet MemberPage.vue). */
	dirty: false,
})

function confirmDiscard() {
	return useConfirm().askConfirm(
		t('Änderungen verwerfen?'),
		t('Die Eingaben zu diesem Mitglied sind noch nicht gespeichert.'),
		t('Verwerfen'),
	)
}

/*
 * Ohne ungespeicherte Eingaben ändern openMember() und closeMember() den Zustand sofort, nicht erst
 * nach einem await: Aufrufer wechseln im selben Zug den Reiter, und App.vue darf dazwischen keine
 * halbe Adresse bilden (die Ansicht liefe sonst der Adresse hinterher und umgekehrt, ohne Ende).
 */

/**
 * Öffnet die Seite; liegen dort ungespeicherte Eingaben zu jemand anderem, nach Rückfrage.
 *
 * @param {number|string} target Mitglieds-ID, NEW_MEMBER oder NEW_DONOR
 * @param {string} section Abschnitt, zu dem gescrollt wird
 * @return {Promise<boolean>} false, wenn die Eingaben behalten werden sollen
 */
async function openMember(target, section = '') {
	if (target !== state.target) {
		if (state.dirty && !await confirmDiscard()) { return false }
		state.dirty = false
	}
	state.target = target
	state.section = section
	state.openings++
	return true
}

/**
 * Zurück zur Liste.
 *
 * @param {{force?: boolean}} [options] `force` ohne Rückfrage, z. B. nach dem Speichern
 * @return {Promise<boolean>} false, wenn die Eingaben behalten werden sollen
 */
async function closeMember({ force = false } = {}) {
	if (state.target === null) { return true }
	if (!force && state.dirty && !await confirmDiscard()) { return false }
	state.dirty = false
	state.target = null
	state.section = ''
	return true
}

export function useMemberPage() {
	return { state, openMember, closeMember, confirmDiscard }
}
