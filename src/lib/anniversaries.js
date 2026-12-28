// Geburtstage und Mitgliedschaftsjubiläen (AnniversariesPanel.vue). Alle Daten
// sind Kalendertage als JJJJ-MM-TT, ohne Uhrzeit und Zeitzone.
import { deCollator } from './collator.js'
import { isLeapYear } from './dueDateSchedule.js'
import { isRegularMember } from './memberKind.js'

export const BIRTHDAY = 'birthday'
export const MEMBERSHIP = 'membership'

function pad(n) {
	return String(n).padStart(2, '0')
}

/** Der Jahrestag eines Datums in einem Jahr; der 29. Februar fällt sonst auf den 28. */
export function anniversaryIn(date, year) {
	const day = date.slice(5) === '02-29' && !isLeapYear(year) ? '02-28' : date.slice(5)
	return `${year}-${day}`
}

/**
 * Runde Geburtstage: Volljährigkeit, alle zehn Jahre, ab 70 alle fünf.
 *
 * @param {number} age
 * @return {boolean}
 */
export function isRoundBirthday(age) {
	return age === 18 || (age > 0 && age % 10 === 0) || (age >= 70 && age % 5 === 0)
}

/**
 * Jubiläen, die Vereine üblicherweise ehren: alle zehn Jahre, dazu 25 und 75.
 *
 * @param {number} years
 * @return {boolean}
 */
export function isMembershipJubilee(years) {
	return years > 0 && (years % 10 === 0 || years === 25 || years === 75)
}

/**
 * Die wählbaren Zeiträume, vom Stichtag aus.
 *
 * @param {string} period 'quarter' (die nächsten drei Monate), 'year' (dieses Jahr) oder 'nextYear'
 * @param {string} today JJJJ-MM-TT
 * @return {{from: string, to: string}} beide Grenzen einschließlich
 */
export function anniversaryRange(period, today) {
	const [year, month, day] = today.split('-').map(Number)
	if (period === 'year') { return { from: `${year}-01-01`, to: `${year}-12-31` } }
	if (period === 'nextYear') { return { from: `${year + 1}-01-01`, to: `${year + 1}-12-31` } }
	const index = month - 1 + 3
	const toYear = year + Math.floor(index / 12)
	const toMonth = index % 12 + 1
	const lastDay = new Date(Date.UTC(toYear, toMonth, 0)).getUTCDate()
	return { from: today, to: `${toYear}-${pad(toMonth)}-${pad(Math.min(day, lastDay))}` }
}

/**
 * Alle Geburtstage und die Jubiläen im Zeitraum, nach Datum. Wer am Tag selbst
 * nicht mehr Mitglied ist, externe Spender und anonymisierte Akten fehlen.
 *
 * @param {Array<object>} members
 * @param {{from: string, to: string}} range beide Grenzen einschließlich
 * @return {Array<{key: string, kind: string, date: string, years: number, round: boolean, member: object}>}
 */
export function anniversaries(members, { from, to }) {
	const entries = []
	const add = (member, kind, start, year) => {
		const date = anniversaryIn(start, year)
		const years = year - Number(start.slice(0, 4))
		if (date < from || date > to || years < 1) { return }
		if (member.leftAt && member.leftAt < date) { return }
		if (kind === MEMBERSHIP && !isMembershipJubilee(years)) { return }
		entries.push({
			key: `${kind}-${member.id}-${year}`,
			kind,
			date,
			years,
			round: kind === MEMBERSHIP || isRoundBirthday(years),
			member,
		})
	}
	for (const member of members) {
		if (!isRegularMember(member)) { continue }
		for (let year = Number(from.slice(0, 4)); year <= Number(to.slice(0, 4)); year++) {
			if (member.birthDate) { add(member, BIRTHDAY, member.birthDate, year) }
			if (member.joinedAt) { add(member, MEMBERSHIP, member.joinedAt, year) }
		}
	}
	return entries.sort((a, b) => a.date.localeCompare(b.date) || deCollator.compare(a.member.displayName, b.member.displayName))
}
