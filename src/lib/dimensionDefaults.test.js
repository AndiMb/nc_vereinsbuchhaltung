import { describe, expect, it } from 'vitest'
import {
	defaultsByDimension,
	defaultsCodes,
	defaultsColumnTitle,
	fieldLabel,
	fieldOptions,
	inactiveDefaults,
	withDimensionValue,
} from './dimensionDefaults.js'

// Vorgaben je Dimension (Issue #354): Hilfen fuer die Vorgabefelder an Regeln,
// Rechnungspositionen und Beitragsgruppen.

const KST = { id: 1, isDefault: true, name: null, singular: null, sortOrder: 1, active: true }
const KTR = { id: 2, isDefault: false, name: 'Kostenträger', singular: 'Kostenträger', sortOrder: 2, active: true }
const KTR_OFF = { ...KTR, active: false }

const SEN = { id: 11, dimensionId: 1, code: 'SEN', name: 'Senioren', active: true }
const ALT = { id: 12, dimensionId: null, code: 'ALT', name: 'Alt', active: true }
const OFF = { id: 13, dimensionId: 1, code: 'OFF', name: 'Weg', active: false }
const SF = { id: 21, dimensionId: 2, code: 'SF26', name: 'Sommerfest', active: true }
const VALUES = [SEN, ALT, OFF, SF]
const BY_ID = Object.fromEntries(VALUES.map((v) => [v.id, v]))

describe('defaultsByDimension', () => {
	it('ordnet Werte ihrer Dimension zu, ohne Dimension der Standarddimension', () => {
		expect(defaultsByDimension([11, 21], [KST, KTR], BY_ID)).toEqual({ 1: 11, 2: 21 })
		expect(defaultsByDimension([12], [KST, KTR], BY_ID)).toEqual({ 1: 12 })
	})

	it('ignoriert unbekannte Werte und leere Listen', () => {
		expect(defaultsByDimension([99], [KST], BY_ID)).toEqual({})
		expect(defaultsByDimension(undefined, [KST], BY_ID)).toEqual({})
	})

	it('ohne geladene Dimensionen gilt alles als eine Dimension (null), angezeigt wird der erste Wert', () => {
		expect(defaultsByDimension([11], [], BY_ID)).toEqual({ null: 11 })
		expect(defaultsByDimension([11, 21], [], BY_ID)).toEqual({ null: 11 })
	})
})

describe('withDimensionValue', () => {
	it('ersetzt den Wert der Dimension und haelt die Dimensionsreihenfolge', () => {
		expect(withDimensionValue([21], 1, 11, [KST, KTR], BY_ID)).toEqual([11, 21])
		expect(withDimensionValue([11, 21], 1, 12, [KST, KTR], BY_ID)).toEqual([12, 21])
	})

	it('entfernt mit null', () => {
		expect(withDimensionValue([11, 21], 2, null, [KST, KTR], BY_ID)).toEqual([11])
	})

	it('laesst Werte inaktiver Dimensionen unberuehrt', () => {
		expect(withDimensionValue([21], 1, 11, [KST, KTR_OFF], BY_ID)).toEqual([11, 21])
		expect(withDimensionValue([11, 21], 1, null, [KST, KTR_OFF], BY_ID)).toEqual([21])
	})

	it('ohne Dimensionen: ein Wert', () => {
		expect(withDimensionValue([11], null, 12, [], BY_ID)).toEqual([12])
	})

	it('ohne geladene Dimensionen ersetzt die Wahl nur den angezeigten Wert und behaelt die anderen', () => {
		expect(withDimensionValue([11, 21], null, 12, [], BY_ID)).toEqual([12, 21])
		expect(withDimensionValue([11, 21], null, null, [], BY_ID)).toEqual([21])
		expect(withDimensionValue([], null, 12, [], BY_ID)).toEqual([12])
	})
})

describe('fieldOptions', () => {
	it('nennt die aktiven Werte der Dimension, Altwerte zaehlen zur Standarddimension', () => {
		expect(fieldOptions(KST, VALUES, BY_ID, null)).toEqual([SEN, ALT])
		expect(fieldOptions(KTR, VALUES, BY_ID, null)).toEqual([SF])
	})

	it('haengt den gespeicherten Wert an, auch wenn inaktiv', () => {
		expect(fieldOptions(KST, VALUES, BY_ID, 13)).toEqual([SEN, ALT, OFF])
		expect(fieldOptions(KST, VALUES, BY_ID, 11)).toEqual([SEN, ALT])
	})

	it('Ersatzdimension (id null): alle aktiven Werte', () => {
		expect(fieldOptions({ id: null }, VALUES, BY_ID, null)).toEqual([SEN, ALT, SF])
	})
})

describe('inactiveDefaults', () => {
	it('liefert Vorgaben inaktiver Dimensionen mit Text', () => {
		const list = inactiveDefaults([11, 21], [KST, KTR_OFF], BY_ID)
		expect(list).toHaveLength(1)
		expect(list[0].dimension).toBe(KTR_OFF)
		expect(list[0].value).toBe(SF)
		expect(list[0].text).toBe('Kostenträger: SF26 (deaktiviert)')
	})

	it('nichts bei aktiven Dimensionen', () => {
		expect(inactiveDefaults([11, 21], [KST, KTR], BY_ID)).toEqual([])
		expect(inactiveDefaults([11], [], BY_ID)).toEqual([])
	})
})

describe('defaultsCodes', () => {
	it('verbindet die Kuerzel mit Mittelpunkt', () => {
		expect(defaultsCodes([11, 21], BY_ID)).toBe('SEN · SF26')
		expect(defaultsCodes([], BY_ID)).toBe('')
		expect(defaultsCodes([99], BY_ID)).toBe('#99')
	})

	it('folgt der Reihenfolge der Dimensionen, auch nach dem Umsortieren', () => {
		const first = { ...KTR, sortOrder: 1 }
		const second = { ...KST, sortOrder: 2 }
		expect(defaultsCodes([11, 21], BY_ID, [KST, KTR])).toBe('SEN · SF26')
		expect(defaultsCodes([11, 21], BY_ID, [second, first])).toBe('SF26 · SEN')
		// Gleiche Reihenfolge: nach ID; Werte ohne Dimension (Altwerte) zaehlen zur Standarddimension.
		expect(defaultsCodes([21, 12], BY_ID, [KST, KTR])).toBe('ALT · SF26')
		expect(defaultsCodes([21, 11], BY_ID, [{ ...KST, sortOrder: 1 }, { ...KTR, sortOrder: 1 }])).toBe('SEN · SF26')
	})
})

describe('defaultsColumnTitle', () => {
	it('bei einer Dimension der alte Titel, sonst Vorgaben', () => {
		expect(defaultsColumnTitle([KST], 'Kostenstelle')).toBe('Kostenstelle')
		expect(defaultsColumnTitle([], 'Kostenstelle')).toBe('Kostenstelle')
		expect(defaultsColumnTitle([KST, KTR], 'Kostenstelle')).toBe('Vorgaben')
	})
})

describe('fieldLabel', () => {
	it('unbenannte Standarddimension heisst Kostenstelle', () => {
		expect(fieldLabel(KST)).toBe('Kostenstelle')
		expect(fieldLabel(KTR)).toBe('Kostenträger')
		expect(fieldLabel({ id: null })).toBe('Kostenstelle')
	})
})
