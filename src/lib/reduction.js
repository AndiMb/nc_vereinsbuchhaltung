// Ermäßigte Beiträge und ihre Nachweise; die Zustände bildet der Server
// (ReductionService::describe()).
import { clubToday } from './clubTime.js'
import { formatDate } from './format.js'
import { addDays } from './invoices.js'
import { t } from './l10n.js'

/** Zustand in Worten, mit dem Ton des Statuspunkts (`vbh-status--<ton>`). */
export function reductionStatus(reduction) {
	switch (reduction.state) {
		case 'beantragt': return { label: t('Ermäßigung beantragt'), tone: 'info' }
		case 'pruefen': return { label: t('Nachweis wartet auf Prüfung'), tone: 'info' }
		case 'abgelehnt': return { label: t('Nachweis abgelehnt, neuer fehlt'), tone: 'warning' }
		case 'laeuft_ab': return { label: t('gilt bis {date}, neuer Nachweis angefordert', { date: formatDate(reduction.validUntil) }), tone: 'warning' }
		case 'anerkannt': return {
			label: reduction.unlimited ? t('anerkannt, ohne Ablauf') : t('anerkannt bis {date}', { date: formatDate(reduction.validUntil) }),
			tone: 'success',
		}
		default: return { label: t('Nachweis fehlt'), tone: 'warning' }
	}
}

/** Wartet ein Nachweis auf die Prüfung, ob als Antrag oder zu einer laufenden Ermäßigung? */
export function awaitsReview(reduction) {
	return ['pruefen', 'beantragt'].includes(reduction.state)
}

/**
 * Die üblichen Enden als Knöpfe: die nächsten beiden Semesterenden und das
 * Jahresende. Ein Ende in weniger als vier Wochen ist nicht dabei – dann
 * folgte auf die Anerkennung sofort die Bitte um den nächsten Nachweis.
 *
 * @param {string} today JJJJ-MM-TT
 * @return {Array<{date: string, label: string}>}
 */
export function endSuggestions(today = clubToday()) {
	const year = Number(today.slice(0, 4))
	const from = addDays(today, 28)
	const upcoming = (ends) => ends.filter((end) => end.date > from).sort((a, b) => a.date.localeCompare(b.date))
	const years = [year, year + 1, year + 2]
	return [
		...upcoming(years.flatMap((y) => [
			{ date: `${y}-03-31`, label: t('Ende Wintersemester ({date})', { date: formatDate(`${y}-03-31`) }) },
			{ date: `${y}-09-30`, label: t('Ende Sommersemester ({date})', { date: formatDate(`${y}-09-30`) }) },
		])).slice(0, 2),
		...upcoming(years.map((y) => ({ date: `${y}-12-31`, label: t('Jahresende ({date})', { date: formatDate(`${y}-12-31`) }) }))).slice(0, 1),
	]
}
