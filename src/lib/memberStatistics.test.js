import { describe, expect, it } from 'vitest'
import { FILTER_EMPTY } from './memberFields.js'
import { memberStatistics, memberStatisticsCsv } from './memberStatistics.js'

const STATUS = { id: 1, name: 'Status', type: 'select', showInStats: true, options: [{ id: 1, label: 'aktiv' }, { id: 2, label: '=passiv' }] }
const FUNKTION = { id: 2, name: 'Funktion', type: 'multiselect', showInStats: true, options: [{ id: 1, label: 'Vorstand' }, { id: 2, label: 'Trainer' }] }
const FOTO = { id: 3, name: 'Foto', type: 'boolean', showInStats: true, options: [] }
const STILL = { id: 4, name: 'Still', type: 'boolean', showInStats: false, options: [] }

const member = (customFields, rest = {}) => ({ active: true, donorOnly: false, redactedAt: null, customFields, ...rest })
const MEMBERS = [
	member({ 1: 1, 2: [1, 2], 3: false }),
	member({ 1: 2, 2: [2] }),
	member({ 3: true }),
	member({ 1: 1 }, { active: false }),
	member({ 1: 1 }, { donorOnly: true }),
	member({}, { redactedAt: '2026-01-01' }),
]
const counts = (block) => block.rows.map((row) => [row.value, row.count])

describe('memberStatistics', () => {
	const statistics = memberStatistics([STATUS, FUNKTION, FOTO, STILL], MEMBERS)

	it('zählt nur aktuelle Mitglieder und nur Felder der Statistik', () => {
		expect(statistics.total).toBe(3)
		expect(statistics.fields.map(({ field }) => field.name)).toEqual(['Status', 'Funktion', 'Foto'])
	})

	it('zählt jeden Wert samt „ohne Angabe“; „Nein“ ist eine Angabe', () => {
		expect(counts(statistics.fields[0])).toEqual([[1, 1], [2, 1], [FILTER_EMPTY, 1]])
		expect(counts(statistics.fields[1])).toEqual([[1, 1], [2, 2], [FILTER_EMPTY, 1]])
		expect(counts(statistics.fields[2])).toEqual([[true, 1], [false, 1], [FILTER_EMPTY, 1]])
	})

	it('kommt ohne Mitglieder aus', () => {
		expect(memberStatistics([FOTO], []).fields[0].rows[0]).toMatchObject({ count: 0, percent: 0 })
	})

	it('schreibt Summen als CSV und entschärft Formeln', () => {
		const lines = memberStatisticsCsv(memberStatistics([STATUS], MEMBERS)).split('\r\n')
		expect(lines).toEqual(['\uFEFFFeld;Wert;Anzahl;Prozent', 'Status;aktiv;1;33,3', 'Status;\'=passiv;1;33,3', 'Status;ohne Angabe;1;33,3', ''])
	})
})
