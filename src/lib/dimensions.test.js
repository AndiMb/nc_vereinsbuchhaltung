import { describe, expect, it } from 'vitest'
import { activeOf, dimensionActions, dimensionLabel, hasMultiple, inactiveHint, isUnnamedDefault, swapWithNeighbour, valueTexts } from './dimensions.js'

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

describe('valueTexts', () => {
	const unnamed = { id: 1, name: null, singular: null, isDefault: true }
	const projects = { id: 2, name: 'Projekte', singular: 'Projekt', isDefault: false }
	const renamedDefault = { id: 1, name: 'Abteilungen', singular: 'Abteilung', isDefault: true }

	it('behält für die unbenannte Standarddimension die bisherigen Texte', () => {
		const x = valueTexts(unnamed)
		expect(x.created()).toBe('Kostenstelle angelegt.')
		expect(x.createFailed()).toBe('Kostenstelle konnte nicht angelegt werden')
		expect(x.saveFailed()).toBe('Kostenstelle konnte nicht gespeichert werden')
		expect(x.deleteTitle()).toBe('Kostenstelle löschen')
		expect(x.deleteConfirm('SEN', 'Senioren')).toBe('Kostenstelle „SEN Senioren" löschen?')
		expect(x.deleted()).toBe('Kostenstelle gelöscht.')
		expect(x.ariaCode('Senioren')).toBe('Kürzel der Kostenstelle Senioren')
		expect(x.ariaName('SEN')).toBe('Name der Kostenstelle SEN')
		expect(x.ariaActive('SEN')).toBe('Kostenstelle SEN aktiv')
		expect(x.ariaDelete('SEN')).toBe('Kostenstelle SEN löschen')
		expect(x.empty()).toBe('Noch keine Kostenstelle angelegt.')
	})

	it('nennt bei anderen und umbenannten Dimensionen deren Bezeichnung', () => {
		for (const d of [projects, renamedDefault]) {
			const label = d.singular
			const x = valueTexts(d)
			for (const text of [x.created(), x.createFailed(), x.saveFailed(), x.deleteTitle(), x.deleteConfirm('A', 'B'), x.deleted(), x.ariaCode('B'), x.ariaName('A'), x.ariaActive('A'), x.ariaDelete('A')]) {
				expect(text).toContain(label)
				expect(text).not.toContain('Kostenstelle')
			}
		}
		expect(valueTexts(projects).deleteConfirm('P1', 'Sommerfest')).toBe('Projekt „P1 Sommerfest" löschen?')
	})
})

describe('inactiveHint', () => {
	it('bleibt beim Bestand mit nur der unbenannten Standarddimension wie bisher', () => {
		expect(inactiveHint([{ id: 1, name: null, isDefault: true }])).toContain('Eine inaktive Kostenstelle')
	})

	it('ist sonst neutral', () => {
		const text = inactiveHint([{ id: 1, name: null, isDefault: true }, { id: 2, name: 'Projekte', isDefault: false }])
		expect(text).not.toContain('Kostenstelle')
		expect(inactiveHint([{ id: 1, name: 'Abteilungen', isDefault: true }])).not.toContain('Kostenstelle')
	})
})

// Kopf eines Dimensionsblocks im Stammdatenbereich: Was wird angezeigt?
describe('dimensionActions', () => {
	const KST = { id: 1, isDefault: true, name: null, singular: null, sortOrder: 0, active: true }
	const KTR = { id: 2, isDefault: false, name: 'Kostenträger', singular: 'Kostenträger', sortOrder: 1, active: true }

	it('zeigt im Bestand mit einer aktiven unbenannten Dimension nur „Umbenennen“ (wie bisher)', () => {
		expect(dimensionActions([KST], KST)).toEqual({ heading: false, toggle: false, move: false, remove: false })
	})

	it('zeigt bei mehreren Dimensionen alles, Löschen nur außer der Standarddimension', () => {
		expect(dimensionActions([KST, KTR], KST)).toEqual({ heading: true, toggle: true, move: true, remove: false })
		expect(dimensionActions([KST, KTR], KTR)).toEqual({ heading: true, toggle: true, move: true, remove: true })
	})

	it('zeigt eine einzelne inaktive Dimension mit Überschrift (inaktiv) und „Aktivieren“ - sonst kommt man nie wieder heraus', () => {
		const off = { ...KST, active: false }
		expect(dimensionActions([off], off)).toEqual({ heading: true, toggle: true, move: false, remove: false })
	})
})
