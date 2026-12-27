import { afterEach, describe, expect, it, vi } from 'vitest'
import { HIDDEN_COLUMNS_KEY, memberColumns, memberTableWidth, readHiddenColumns, writeHiddenColumns } from './memberColumns.js'

afterEach(() => vi.unstubAllGlobals())

function stubStorage(initial = {}) {
	const store = { ...initial }
	vi.stubGlobal('localStorage', { getItem: (k) => store[k] ?? null, setItem: (k, v) => { store[k] = v } })
}

describe('memberColumns', () => {
	it('Zusatzfelder stehen vorn; ausgeblendete zählen nicht zur Breite', () => {
		const columns = memberColumns([{ id: 7, name: 'Status' }])
		expect(columns[0]).toMatchObject({ id: 'field-7', label: 'Status' })
		expect(memberTableWidth(columns, []) - memberTableWidth(columns, ['field-7', 'account'])).toBe(340)
	})

	it('merkt sich die ausgeblendeten Spalten', () => {
		stubStorage()
		expect(readHiddenColumns()).toEqual([])
		writeHiddenColumns(['bank'])
		expect(readHiddenColumns()).toEqual(['bank'])
	})

	it('unlesbarer oder gesperrter Speicher zählt als „nichts ausgeblendet“', () => {
		stubStorage({ [HIDDEN_COLUMNS_KEY]: '{kaputt' })
		expect(readHiddenColumns()).toEqual([])
		vi.stubGlobal('localStorage', { getItem() { throw new Error('gesperrt') } })
		expect(readHiddenColumns()).toEqual([])
	})
})
