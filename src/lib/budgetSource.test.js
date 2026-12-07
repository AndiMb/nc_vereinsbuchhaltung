import { describe, expect, it } from 'vitest'
import { budgetSourceOptions, sourceHeading, sourceValueLabel } from './budgetSource.js'

// Auswahl „Ist aus“ im Finanzplan (#381): die Buchungen des Zeitraums oder ein
// Dimensionswert über alle Buchungszeiträume.

// Platzhalter einsetzen wie t()/tRaw(), ohne Übersetzung
const t = (text, vars = {}) => text.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m))

const KST = { id: 1, name: null, singular: null, active: true, isDefault: true, sortOrder: 0 }
const BJ = { id: 2, name: 'Budgetjahre', singular: 'Budgetjahr', active: true, isDefault: false, sortOrder: 1 }
const LEER = { id: 3, name: 'Projekte', singular: 'Projekt', active: true, isDefault: false, sortOrder: 2 }

const SEN = { id: 10, code: 'SEN', name: 'Senioren', active: true, dimensionId: 1 }
const JUG = { id: 11, code: 'JUG', name: 'Jugend', active: true, dimensionId: 1 }
const B28 = { id: 20, code: '2028', name: 'Budget 2028', active: true, dimensionId: 2 }
const B27 = { id: 21, code: '2027', name: 'Budget 2027', active: false, dimensionId: 2 }

describe('budgetSourceOptions', () => {
	it('beginnt mit „Buchungen des Zeitraums“ (id null)', () => {
		const options = budgetSourceOptions([KST], [SEN], t)
		expect(options[0]).toEqual({ id: null, label: 'Buchungen des Zeitraums' })
	})

	it('ohne Werte gibt es nur den Standardeintrag', () => {
		expect(budgetSourceOptions([KST, BJ], [], t)).toEqual([{ id: null, label: 'Buchungen des Zeitraums' }])
		expect(budgetSourceOptions([], [], t)).toEqual([{ id: null, label: 'Buchungen des Zeitraums' }])
	})

	it('gruppiert nach Dimension in sortOrder, die Werte nach Kürzel', () => {
		// Dimensionen absichtlich verkehrt herum übergeben
		const options = budgetSourceOptions([{ ...BJ, sortOrder: 0 }, { ...KST, sortOrder: 5 }], [SEN, B28, JUG], t)
		expect(options.map((o) => o.id)).toEqual([null, 20, 11, 10])
		expect(options[1]).toEqual({ id: 20, label: '2028 Budget 2028 (alle Buchungszeiträume)', group: 'Budgetjahre' })
		// unbenannte Standarddimension heißt wie bisher „Kostenstellen“
		expect(options[2].group).toBe('Kostenstellen')
		expect(options[2].label).toBe('JUG Jugend (alle Buchungszeiträume)')
	})

	it('sortiert bei gleichem Kürzel nach Namen und zeigt ohne Kürzel nur den Namen', () => {
		const a = { id: 30, code: '', name: 'Zelt', active: true, dimensionId: 1 }
		const b = { id: 31, code: '', name: 'Ausflug', active: true, dimensionId: 1 }
		const options = budgetSourceOptions([KST], [a, b], t)
		expect(options.slice(1).map((o) => o.label)).toEqual(['Ausflug (alle Buchungszeiträume)', 'Zelt (alle Buchungszeiträume)'])
	})

	it('markiert inaktive Werte mit „(inaktiv)“', () => {
		const options = budgetSourceOptions([KST, BJ], [B28, B27], t)
		expect(options.find((o) => o.id === 21).label).toBe('2027 Budget 2027 (alle Buchungszeiträume) (inaktiv)')
		expect(options.find((o) => o.id === 20).label).toBe('2028 Budget 2028 (alle Buchungszeiträume)')
	})

	it('ordnet Werte ohne bekannte Dimension der Standarddimension zu', () => {
		const verwaist = { id: 40, code: 'ALT', name: 'Alt', active: true, dimensionId: 99 }
		const ohne = { id: 41, code: 'OHN', name: 'Ohne', active: true, dimensionId: null }
		const options = budgetSourceOptions([BJ, KST], [verwaist, ohne, B28], t)
		expect(options.map((o) => o.id)).toEqual([null, 40, 41, 20])
		expect(options.find((o) => o.id === 40).group).toBe('Kostenstellen')
		expect(options.find((o) => o.id === 41).group).toBe('Kostenstellen')
	})

	it('lässt Dimensionen ohne Werte weg', () => {
		const options = budgetSourceOptions([KST, BJ, LEER], [B28], t)
		expect(options.map((o) => o.group)).toEqual([undefined, 'Budgetjahre'])
	})
})

describe('sourceValueLabel und sourceHeading', () => {
	it('zeigt Kürzel und Namen, ohne Kürzel nur den Namen', () => {
		expect(sourceValueLabel({ valueCode: '2028', valueName: 'Budget 2028' })).toBe('2028 Budget 2028')
		expect(sourceValueLabel({ valueCode: '', valueName: 'Jugend' })).toBe('Jugend')
	})

	it('bildet die Überschrift, die unbenannte Dimension heißt „Kostenstellen“', () => {
		expect(sourceHeading({ valueCode: '2028', valueName: 'Budget 2028', dimensionName: null }, t, t))
			.toBe('Ist aus Kostenstellen: 2028 Budget 2028, alle Buchungszeiträume')
		expect(sourceHeading({ valueCode: '', valueName: 'Jugend', dimensionName: 'Projekte' }, t, t))
			.toBe('Ist aus Projekte: Jugend, alle Buchungszeiträume')
	})

	it('liefert ohne Quelle einen leeren Text', () => {
		expect(sourceHeading(null, t, t)).toBe('')
	})
})
