// Ermäßigte Beiträge und ihre Nachweise; die Zustände bildet der Server
// (ReductionService::describe()).
import { clubToday } from './clubTime.js'
import { formatDate } from './format.js'
import { addDays } from './invoices.js'
import { t } from './l10n.js'
import { addMonths } from './months.js'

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

/** Marke in der Mitgliederliste, solange der Verein etwas zu prüfen hat; sonst null. */
export function reviewLabel(reductions) {
	const open = reductions.find(awaitsReview)
	if (!open) { return null }
	return open.state === 'beantragt' ? t('Ermäßigung beantragt') : t('Nachweis prüfen')
}

/** Derselbe Tag einige Monate später; fehlt er dort, der letzte des Monats. */
function monthsLater(date, count) {
	const month = addMonths(date.slice(0, 7), count)
	const lastDay = addDays(`${addMonths(month, 1)}-01`, -1)
	const sameDay = `${month}-${date.slice(8, 10)}`
	return sameDay < lastDay ? sameDay : lastDay
}

/**
 * Die üblichen Enden als Knöpfe: in 6 und 12 Monaten, das Jahresende und die
 * nächsten beiden Semesterenden, jedes Datum nur einmal. Ein Ende in weniger als vier Wochen ist nicht dabei – dann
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
	const ends = [
		...[6, 12].map((count) => {
			const date = monthsLater(today, count)
			return { date, label: t('In {count} Monaten ({date})', { count, date: formatDate(date) }) }
		}),
		...upcoming(years.map((y) => ({ date: `${y}-12-31`, label: t('Jahresende ({date})', { date: formatDate(`${y}-12-31`) }) }))).slice(0, 1),
		...upcoming(years.flatMap((y) => [
			{ date: `${y}-03-31`, label: t('Ende Wintersemester ({date})', { date: formatDate(`${y}-03-31`) }) },
			{ date: `${y}-09-30`, label: t('Ende Sommersemester ({date})', { date: formatDate(`${y}-09-30`) }) },
		])).slice(0, 2),
	]
	return ends.filter((end, index) => ends.findIndex((other) => other.date === end.date) === index)
}
