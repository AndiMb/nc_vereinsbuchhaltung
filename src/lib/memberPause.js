// Beitragspausen (MemberPauseService auf dem Server): volle Kalendermonate ohne
// Beitrag, das Ende darf offen sein.
import { clubToday } from './clubTime.js'
import { t } from './l10n.js'
import { addMonths, monthLabel } from './months.js'

function thisMonth() {
	return clubToday().slice(0, 7)
}

/** Läuft die Pause noch oder kommt sie erst? */
export function isCurrentPause(pause, month = thisMonth()) {
	return pause.endMonth === null || pause.endMonth >= month
}

export function hasStarted(pause, month = thisMonth()) {
	return pause.startMonth <= month
}

/** Die laufende oder geplante Pause eines Mitglieds, höchstens eine. */
export function currentPause(pauses, memberId, month = thisMonth()) {
	return pauses.find((p) => p.memberId === memberId && isCurrentPause(p, month)) ?? null
}

/** Die Pause in einem Satz. */
export function pauseSummary(pause, month = thisMonth()) {
	const start = monthLabel(pause.startMonth)
	if (pause.endMonth === pause.startMonth) {
		return t('Pause nur im {start}. Ab {resume} läuft der Beitrag wieder.', { start, resume: monthLabel(addMonths(pause.endMonth, 1)) })
	}
	if (pause.endMonth === null) {
		return hasStarted(pause, month)
			? t('Pausiert seit {start}, das Ende ist offen.', { start })
			: t('Pause ab {start}, das Ende ist offen.', { start })
	}
	const params = { start, end: monthLabel(pause.endMonth), resume: monthLabel(addMonths(pause.endMonth, 1)) }
	return hasStarted(pause, month)
		? t('Pausiert seit {start} bis einschließlich {end}. Ab {resume} läuft der Beitrag wieder.', params)
		: t('Pause von {start} bis einschließlich {end}. Ab {resume} läuft der Beitrag wieder.', params)
}

/** Kurzform für die Mitgliederliste; null, solange die Pause nicht läuft. */
export function pauseLabel(pause, month = thisMonth()) {
	if (pause === null || !hasStarted(pause, month)) { return null }
	return pause.endMonth === null ? t('pausiert') : t('Pause bis {end}', { end: pause.endMonth.split('-').reverse().join('/') })
}
