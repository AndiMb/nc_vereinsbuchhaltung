import { describe, expect, it, vi } from 'vitest'
import { addMonths, monthLabel, monthOptions } from './months.js'

vi.mock('@nextcloud/l10n', () => ({ getCanonicalLocale: () => 'de-DE' }))

describe('Kalendermonate', () => {
	it('rechnet über den Jahreswechsel', () => {
		expect(addMonths('2026-11', 3)).toBe('2027-02')
		expect(addMonths('2027-01', -1)).toBe('2026-12')
		expect(addMonths('2026-12', 0)).toBe('2026-12')
	})
	it('benennt den Monat unabhängig von der Zeitzone', () => {
		expect(monthLabel('2027-04')).toBe('April 2027')
		expect(monthLabel('2026-10', 'en')).toBe('October 2026')
	})
	it('nimmt einen gespeicherten Monat jenseits der Liste mit auf', () => {
		expect(monthOptions('2026-11', 2).map((o) => o.value)).toEqual(['2026-11', '2026-12'])
		expect(monthOptions('2026-11', 2, '2029-01').map((o) => o.value)).toEqual(['2026-11', '2026-12', '2029-01'])
		expect(monthOptions('2026-11', 2, '2026-10').map((o) => o.value)).toEqual(['2026-11', '2026-12'])
	})
})
