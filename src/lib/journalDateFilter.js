// Datumsfilter des Journals (Issue #328): eine Spanne von/bis über das
// Buchungsdatum, beide Grenzen eingeschlossen, jede Grenze für sich
// freiwillig. Zustandslos, damit die Logik ohne Vue getestet werden kann.

// Vierstellige Jahre ab 1000: Während man im Datumsfeld das Jahr tippt, meldet
// der Browser schon nach der ersten Ziffer 0002-MM-TT, 0020-MM-TT … (Issue #453).
const ISO_DATE = /^([1-9]\d{3})-(\d{2})-(\d{2})$/

/**
 * Datum aus der URL (?from=/?to=) oder dem Datumsfeld: nur ein echtes
 * Kalenderdatum JJJJ-MM-TT mit vierstelligem Jahr gilt, alles andere ist kein
 * Filter.
 *
 * @param {unknown} raw Wert des Query-Parameters
 * @return {string|null} das Datum oder null
 */
export function parseDateParam(raw) {
	if (typeof raw !== 'string') { return null }
	const m = ISO_DATE.exec(raw)
	if (!m) { return null }
	const [year, month, day] = [Number(m[1]), Number(m[2]), Number(m[3])]
	const date = new Date(Date.UTC(year, month - 1, day))
	// Date rollt den 31.09. stillschweigend auf den 01.10. - das ist kein gültiges Datum.
	return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? raw : null
}

/**
 * Eingabe eines Datumsfelds des Filters auswerten (Issue #453).
 *
 * Ein leeres Feld hebt die Grenze auf. Ein halb getipptes Jahr (0002-…)
 * ist noch keine Grenze: Würde es weitergereicht, verwürfe die URL-Prüfung es
 * und leerte das Feld samt Tag und Monat, während man noch tippt.
 *
 * @param {string} value Wert des input[type=date]
 * @return {{commit: boolean, value: string|null}} commit=false: (noch) nichts melden
 */
export function dateFilterInput(value) {
	if (!value) { return { commit: true, value: null } }
	const date = parseDateParam(value)
	return date ? { commit: true, value: date } : { commit: false, value: null }
}

/**
 * Liegt das Buchungsdatum der Journalzeile in der Spanne?
 *
 * @param {{date?: string|null}} row Journalzeile aus useJournal (Datum JJJJ-MM-TT)
 * @param {string|null} from erster Tag der Spanne oder null (offen)
 * @param {string|null} to letzter Tag der Spanne oder null (offen)
 * @return {boolean}
 */
export function journalRowInDateRange(row, from, to) {
	if (!from && !to) { return true }
	const date = String(row.date || '').slice(0, 10)
	if (!date) { return false }
	// JJJJ-MM-TT sortiert als Text wie als Datum.
	return (!from || date >= from) && (!to || date <= to)
}
