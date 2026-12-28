import { formatDate } from './format.js'
import { t } from './l10n.js'
import { isRegularMember } from './memberKind.js'

// Zusatzfelder der Mitglieder (#320): Anzeige, Eingabe und Filter. Die
// gespeicherte Form je Typ beschreibt lib/Service/MemberFieldService.php;
// „keine Angabe" fehlt in `member.customFields`.

/** Filterwert „ohne Angabe" (die übrigen sind Options-IDs bzw. true/false, leer = alle). */
export const FILTER_EMPTY = 'empty'

export function memberFieldTypes() {
	return [
		{ id: 'text', label: t('Text (einzeilig)') },
		{ id: 'textarea', label: t('Text (mehrzeilig)') },
		{ id: 'number', label: t('Zahl') },
		{ id: 'date', label: t('Datum') },
		{ id: 'boolean', label: t('Ja/Nein') },
		{ id: 'select', label: t('Auswahl (eine)') },
		{ id: 'multiselect', label: t('Auswahl (mehrere)') },
	]
}

export function hasOptions(type) {
	return type === 'select' || type === 'multiselect'
}

/**
 * Der Wert eines Zusatzfelds als Text, leer ohne Angabe.
 *
 * @param {object} field
 * @param {object} member
 * @return {string}
 */
export function memberFieldText(field, member) {
	const value = member.customFields?.[field.id]
	if (value === undefined || value === null) { return '' }
	switch (field.type) {
		case 'number': return String(value).replace('.', ',')
		case 'date': return formatDate(value)
		case 'boolean': return value ? t('Ja') : t('Nein')
		case 'select':
		case 'multiselect': {
			const chosen = [value].flat()
			return field.options.filter((o) => chosen.includes(o.id)).map((o) => o.label).join(', ')
		}
		default: return String(value)
	}
}

/**
 * Die Werte eines Mitglieds in der Form der Eingabefelder (Zahl mit Komma,
 * leer statt fehlend).
 *
 * @param {Array<object>} fields
 * @param {object|null} member null = Aufnahme
 * @return {object} Feld-ID → Eingabewert
 */
export function memberFieldInputs(fields, member) {
	const inputs = {}
	for (const field of fields) {
		const value = member?.customFields?.[field.id]
		if (field.type === 'multiselect') {
			inputs[field.id] = [...(value ?? [])]
		} else if (field.type === 'number') {
			inputs[field.id] = value === undefined ? '' : String(value).replace('.', ',')
		} else {
			inputs[field.id] = value ?? ''
		}
	}
	return inputs
}

/**
 * Die Felder nach Bereichen, in der Reihenfolge des jeweils ersten Felds.
 *
 * @param {Array<object>} fields
 * @return {{sections: Array<{title: string, fields: Array<object>}>, rest: Array<object>}} rest = ohne Bereich
 */
export function memberFieldSections(fields) {
	const titles = [...new Set(fields.map((field) => field.section).filter(Boolean))]
	return {
		sections: titles.map((title) => ({ title, fields: fields.filter((field) => field.section === title) })),
		rest: fields.filter((field) => !field.section),
	}
}

/** Felder mit festen Werten: sie lassen sich filtern und auszählen. */
export function isCountable(type) {
	return hasOptions(type) || type === 'boolean'
}

/**
 * Die Pflichtfelder ohne Angabe. „Nein“ ist eine Angabe.
 *
 * @param {Array<object>} fields
 * @param {object} values Feld-ID → gespeicherter Wert oder Eingabewert
 * @return {Array<object>}
 */
export function missingMandatoryFields(fields, values) {
	return fields.filter((field) => field.mandatory && String(values?.[field.id] ?? '').trim() === '')
}

/** Pflichtangaben gelten für Mitglieder, nicht für externe Spender und anonymisierte Akten. */
export function missingMandatoryOf(fields, member) {
	return isRegularMember(member) ? missingMandatoryFields(fields, member.customFields) : []
}

/** Die Werte eines Felds mit festen Werten, zuletzt „ohne Angabe“. */
export function memberFieldChoices(field) {
	return [
		...(field.type === 'boolean'
			? [{ value: true, label: t('Ja') }, { value: false, label: t('Nein') }]
			: field.options.map((o) => ({ value: o.id, label: o.label }))),
		{ value: FILTER_EMPTY, label: t('ohne Angabe') },
	]
}

/**
 * Ein Filter je Feld mit festen Werten, das in der Liste oder der Statistik steht. Freie Texte,
 * Zahlen und Datumsangaben findet die Suche.
 *
 * @param {Array<object>} fields
 * @return {Array<{field: object, choices: Array<{value: string|number|boolean, label: string}>}>}
 */
export function memberFieldFilters(fields) {
	return fields
		.filter((field) => (field.showInList || field.showInStats) && isCountable(field.type))
		.map((field) => ({ field, choices: memberFieldChoices(field) }))
}

/**
 * @param {object} field
 * @param {object} member
 * @param {string|number|boolean} [wanted] Filterwert, leer = alle
 * @return {boolean}
 */
export function matchesMemberField(field, member, wanted) {
	if (wanted === '' || wanted === undefined) { return true }
	const value = member.customFields?.[field.id]
	if (wanted === FILTER_EMPTY) { return value === undefined }
	return Array.isArray(value) ? value.includes(wanted) : value === wanted
}
