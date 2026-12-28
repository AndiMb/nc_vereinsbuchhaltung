import { csvDocument, csvLine } from './csv.js'
import { formatShare } from './format.js'
import { t } from './l10n.js'
import { matchesMemberField, memberFieldChoices } from './memberFields.js'
import { isCurrentMember } from './memberKind.js'

// Statistik der Zusatzfelder (#320): wie viele Mitglieder welchen Wert haben.
// Gezählt wird der Stand von heute; frühere Werte speichert die App nicht.

/**
 * @param {Array<object>} fields
 * @param {Array<object>} members
 * @return {{total: number, fields: Array<{field: object, rows: Array<{value: string|number|boolean, label: string, count: number, percent: number}>}>}}
 */
export function memberStatistics(fields, members) {
	const counted = members.filter(isCurrentMember)
	return {
		total: counted.length,
		fields: fields.filter((field) => field.showInStats).map((field) => ({
			field,
			rows: memberFieldChoices(field).map(({ value, label }) => {
				const count = counted.filter((member) => matchesMemberField(field, member, value)).length
				return { value, label, count, percent: counted.length ? count / counted.length * 100 : 0 }
			}),
		})),
	}
}

/** Alle ausgewerteten Felder als CSV: nur Summen, keine Namen. */
export function memberStatisticsCsv(statistics) {
	return csvDocument([
		csvLine([t('Feld'), t('Wert'), t('Anzahl'), t('Prozent')]),
		...statistics.fields.flatMap(({ field, rows }) => rows
			.map((row) => csvLine([field.name, row.label, row.count, formatShare(row.percent)]))),
	])
}
