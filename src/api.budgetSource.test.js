import { describe, expect, it, vi } from 'vitest'

// Finanzplan „Ist aus“ (#381): `source` geht nur mit, wenn ein Dimensionswert
// gewählt ist. Der Server liest jedes vorhandene `source` als Wert-ID – ein
// „source=0“ oder „source=null“ wäre ein 404 statt der bisherigen Ansicht.

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(() => Promise.resolve({ data: {} })),
		interceptors: { response: { use: vi.fn() } },
	},
}))

const { default: api } = await import('./api.js')
const { default: axios } = await import('@nextcloud/axios')

describe('Finanzplan-URLs mit und ohne Quelle', () => {
	it('lässt source ohne Auswahl weg (CSV und Druck wie bisher)', () => {
		expect(api.exportBudgetUrl(5, 4, 'plan', null)).toBe('/apps/vereinsbuchhaltung/api/export/budget?compare=4&basis=plan&period=5')
		expect(api.exportFinanzplanUrl(5, 'all', 0, 'actual', null)).toBe('/apps/vereinsbuchhaltung/api/export/finanzplan?depth=all&compare=0&basis=actual&period=5')
		expect(api.exportBudgetUrl(5)).toBe('/apps/vereinsbuchhaltung/api/export/budget?compare=0&basis=actual&period=5')
	})

	it('hängt source an, wenn ein Wert gewählt ist', () => {
		expect(api.exportBudgetUrl(5, 0, 'actual', 20)).toBe('/apps/vereinsbuchhaltung/api/export/budget?compare=0&basis=actual&period=5&source=20')
		expect(api.exportFinanzplanUrl(5, 'plan', 0, 'actual', 20)).toBe('/apps/vereinsbuchhaltung/api/export/finanzplan?depth=plan&compare=0&basis=actual&period=5&source=20')
		expect(api.exportBudgetUnallocatedUrl(5, 20)).toBe('/apps/vereinsbuchhaltung/api/export/budget-unallocated?period=5&source=20')
	})

	it('Gliederungsbericht: source nur als Zahl anhängen', () => {
		expect(api.gliederungsberichtCsvUrl('5', 3, 7)).toMatch(/template=5&period=3&source=7$/)
		expect(api.gliederungsberichtUrl('5', 3, 7)).toMatch(/template=5&period=3&source=7$/)
		expect(api.gliederungsberichtPdfUrl('5', 3, 7)).toMatch(/template=5&period=3&source=7$/)
		expect(api.gliederungsberichtPdfUrl('5', 3, null)).not.toMatch(/source=/)
		expect(api.gliederungsberichtCsvUrl('5', 3)).not.toMatch(/source=/)
	})

	it('structuredReport schickt source nur mit gewähltem Wert', async () => {
		await api.structuredReport('5', 3, 7)
		expect(axios.get).toHaveBeenLastCalledWith('/apps/vereinsbuchhaltung/api/report/structured', { params: { template: '5', period: 3, source: 7 } })
		await api.structuredReport('5', 3)
		expect(axios.get.mock.lastCall[1].params.source).toBeUndefined()
	})

	it('schickt source an /budget nur mit gewähltem Wert', async () => {
		await api.budget(5, null, 'actual', null)
		expect(axios.get).toHaveBeenLastCalledWith('/apps/vereinsbuchhaltung/api/budget', { params: { period: 5, compare: undefined, basis: 'actual', source: undefined } })
		await api.budget(5, null, 'actual', 20)
		expect(axios.get.mock.lastCall[1].params.source).toBe(20)
	})
})
