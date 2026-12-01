import { describe, expect, it } from 'vitest'
import { activeOf, dimensionLabel, hasMultiple, isUnnamedDefault, swapWithNeighbour } from './dimensions.js'

// Dimensionen der Buchungszeile (Issue #354): Kostenstellen, Kostenträger, ...
// Die Standarddimension heißt, solange niemand sie umbenennt, wie bisher.

describe('dimensionLabel', () => {
	const unnamed = { name: null, singular: null, isDefault: true }

	it('fällt bei der unbenannten Standarddimension auf Kostenstelle zurück', () => {
		expect(dimensionLabel(unnamed)).toBe('Kostenstelle')
		expect(dimensionLabel(unnamed, true)).toBe('Kostenstellen')
	})

	it('nimmt den Namen, wenn gesetzt', () => {
		expect(dimensionLabel({ name: 'Projekte', singular: 'Projekt' })).toBe('Projekt')
		expect(dimensionLabel({ name: 'Projekte', singular: 'Projekt' }, true)).toBe('Projekte')
	})

	it('kommt ohne Dimension zurecht', () => {
		expect(dimensionLabel(undefined)).toBe('Kostenstelle')
	})
})

describe('isUnnamedDefault', () => {
	it('erkennt die Standarddimension ohne Namen', () => {
		expect(isUnnamedDefault({ isDefault: true, name: null })).toBe(true)
		expect(isUnnamedDefault({ isDefault: true, name: 'Projekte' })).toBe(false)
		expect(isUnnamedDefault({ isDefault: false, name: null })).toBe(false)
		expect(isUnnamedDefault(undefined)).toBe(false)
	})
})

describe('hasMultiple', () => {
	it('gilt ab zwei Dimensionen', () => {
		expect(hasMultiple([])).toBe(false)
		expect(hasMultiple([{ id: 1 }])).toBe(false)
		expect(hasMultiple([{ id: 1 }, { id: 2 }])).toBe(true)
	})
})

describe('activeOf', () => {
	it('liefert nur aktive, nach sortOrder, ohne die Eingabe zu ändern', () => {
		const list = [
			{ id: 3, sortOrder: 3, active: true },
			{ id: 2, sortOrder: 2, active: false },
			{ id: 1, sortOrder: 1, active: true },
		]
		expect(activeOf(list).map((d) => d.id)).toEqual([1, 3])
		expect(list.map((d) => d.id)).toEqual([3, 2, 1])
	})
})

describe('swapWithNeighbour', () => {
	const dims = [
		{ id: 3, sortOrder: 30 },
		{ id: 1, sortOrder: 10 },
		{ id: 2, sortOrder: 20 },
	]

	it('tauscht die Reihenfolge mit dem Nachbarn nach oben', () => {
		expect(swapWithNeighbour(dims, 2, -1)).toEqual([{ id: 2, sortOrder: 10 }, { id: 1, sortOrder: 20 }])
	})

	it('tauscht die Reihenfolge mit dem Nachbarn nach unten', () => {
		expect(swapWithNeighbour(dims, 2, 1)).toEqual([{ id: 2, sortOrder: 30 }, { id: 3, sortOrder: 20 }])
	})

	it('liefert null am Rand der Liste und bei unbekannter Dimension', () => {
		expect(swapWithNeighbour(dims, 1, -1)).toBeNull()
		expect(swapWithNeighbour(dims, 3, 1)).toBeNull()
		expect(swapWithNeighbour(dims, 99, 1)).toBeNull()
	})

	it('trennt zwei Dimensionen mit gleichem sortOrder', () => {
		const same = [{ id: 1, sortOrder: 0 }, { id: 2, sortOrder: 0 }]
		const [moved, other] = swapWithNeighbour(same, 2, -1)
		expect(moved.sortOrder).toBeLessThan(other.sortOrder)
	})
})
