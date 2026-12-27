// Kalendermonate als „JJJJ-MM“, so wie die Beitragspausen sie speichern. Ausgewählt
// werden sie aus einer Liste: <input type="month"> kennen Firefox und Safari am
// Rechner nicht.
import { getCanonicalLocale } from '@nextcloud/l10n'

/**
 * @param {string} month JJJJ-MM
 * @param {number} count
 * @return {string} der Monat `count` Monate später (negativ: früher)
 */
export function addMonths(month, count) {
	const [year, number] = month.split('-').map(Number)
	const index = year * 12 + number - 1 + count
	return `${Math.floor(index / 12)}-${String(index % 12 + 1).padStart(2, '0')}`
}

/**
 * @param {string} month JJJJ-MM
 * @param {string} locale sonst die der Oberfläche
 * @return {string} „April 2027“
 */
export function monthLabel(month, locale = getCanonicalLocale()) {
	const [year, number] = month.split('-').map(Number)
	return new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, number - 1, 1)))
}

/**
 * Auswahlliste ab einem Monat. Ein schon gespeicherter Monat dahinter kommt dazu, sonst stünde das Feld leer.
 *
 * @param {string} from JJJJ-MM
 * @param {number} count
 * @param {string|null} saved
 * @return {Array<{value: string, label: string}>}
 */
export function monthOptions(from, count, saved = null) {
	const months = Array.from({ length: count }, (_, i) => addMonths(from, i))
	if (saved && saved >= from && !months.includes(saved)) { months.push(saved) }
	return months.map((value) => ({ value, label: monthLabel(value) }))
}
