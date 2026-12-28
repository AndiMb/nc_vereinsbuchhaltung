import { describe, expect, it, vi } from 'vitest'
import { FILTER_EMPTY, matchesMemberField, memberFieldFilters, memberFieldInputs, memberFieldSections, memberFieldText, missingMandatoryFields, missingMandatoryOf } from './memberFields.js'

vi.mock('./l10n.js', () => ({ t: (text) => text }))

const OPTIONS = [{ id: 1, label: 'Jugend' }, { id: 2, label: 'Tanz' }]
const FIELDS = {
	text: { id: 1, type: 'text', options: [], showInList: true },
	number: { id: 2, type: 'number', options: [], showInList: true },
	boolean: { id: 3, type: 'boolean', options: [], showInList: true },
	select: { id: 4, type: 'select', options: OPTIONS, showInList: false },
	multi: { id: 5, type: 'multiselect', options: OPTIONS, showInList: true },
}
const MEMBER = { customFields: { 1: 'Kalle', 2: '12.5', 3: false, 4: 2, 5: [1, 2] } }
const EMPTY = { customFields: {} }

describe('memberFieldText', () => {
	it('zeigt jeden Typ lesbar, ohne Angabe leer', () => {
		expect(Object.values(FIELDS).map((f) => memberFieldText(f, MEMBER))).toEqual(['Kalle', '12,5', 'Nein', 'Tanz', 'Jugend, Tanz'])
		expect(Object.values(FIELDS).map((f) => memberFieldText(f, EMPTY))).toEqual(['', '', '', '', ''])
	})
})

describe('memberFieldInputs', () => {
	it('füllt das Formular vor, „Nein" bleibt dabei „Nein"', () => {
		const inputs = memberFieldInputs(Object.values(FIELDS), MEMBER)
		expect(inputs).toEqual({ 1: 'Kalle', 2: '12,5', 3: false, 4: 2, 5: [1, 2] })
		expect(inputs[5]).not.toBe(MEMBER.customFields[5])
		expect(memberFieldInputs(Object.values(FIELDS), null)).toEqual({ 1: '', 2: '', 3: '', 4: '', 5: [] })
	})
})

describe('memberFieldSections', () => {
	it('fasst Bereiche in der Reihenfolge ihres ersten Felds zusammen, der Rest bleibt ohne', () => {
		const [a, b, c, d] = [{ id: 1, section: 'Sport' }, { id: 2, section: null }, { id: 3, section: 'Ehrenamt' }, { id: 4, section: 'Sport' }]
		expect(memberFieldSections([a, b, c, d])).toEqual({
			sections: [{ title: 'Sport', fields: [a, d] }, { title: 'Ehrenamt', fields: [c] }],
			rest: [b],
		})
		expect(memberFieldSections([])).toEqual({ sections: [], rest: [] })
	})
})

describe('Pflichtfelder', () => {
	const fields = Object.values(FIELDS).map((field) => ({ ...field, mandatory: true }))

	it('nennt leere Eingaben; „Nein“ zählt als Angabe', () => {
		expect(missingMandatoryFields(fields, memberFieldInputs(fields, MEMBER))).toEqual([])
		expect(missingMandatoryFields(fields, memberFieldInputs(fields, EMPTY))).toHaveLength(fields.length)
		expect(missingMandatoryFields([{ id: 1, mandatory: true }], { 1: '  ' })).toHaveLength(1)
		expect(missingMandatoryFields([{ id: 1, mandatory: false }], {})).toEqual([])
	})

	it('gelten nicht für externe Spender und anonymisierte Akten', () => {
		expect(missingMandatoryOf(fields, { ...EMPTY, donorOnly: true })).toEqual([])
		expect(missingMandatoryOf(fields, { ...EMPTY, redactedAt: '2026-01-01' })).toEqual([])
		expect(missingMandatoryOf(fields, EMPTY)).toHaveLength(fields.length)
	})
})

describe('Filter der Mitgliederliste', () => {
	it('gibt es auch für Felder, die nur in der Statistik stehen', () => {
		expect(memberFieldFilters([{ ...FIELDS.boolean, showInList: false, showInStats: true }])).toHaveLength(1)
	})

	it('gibt es nur für gezeigte Felder mit festen Werten', () => {
		expect(memberFieldFilters(Object.values(FIELDS)).map((f) => f.field.id)).toEqual([3, 5])
	})

	it('unterscheidet Nein von ohne Angabe und findet einzelne Werte der Mehrfachauswahl', () => {
		expect(matchesMemberField(FIELDS.boolean, MEMBER, false)).toBe(true)
		expect(matchesMemberField(FIELDS.boolean, MEMBER, FILTER_EMPTY)).toBe(false)
		expect(matchesMemberField(FIELDS.boolean, EMPTY, false)).toBe(false)
		expect(matchesMemberField(FIELDS.boolean, EMPTY, FILTER_EMPTY)).toBe(true)
		expect(matchesMemberField(FIELDS.multi, MEMBER, 2)).toBe(true)
		expect(matchesMemberField(FIELDS.select, MEMBER, 1)).toBe(false)
		expect(matchesMemberField(FIELDS.select, EMPTY, undefined)).toBe(true)
	})
})
