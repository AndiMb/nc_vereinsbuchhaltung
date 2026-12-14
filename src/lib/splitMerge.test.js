import { describe, expect, it } from 'vitest'
import { allocationError } from './allocation.js'
import { mergeSplitRows, mixedSignAccountIds, sharedAccountIds } from './splitMerge.js'

// Zeilen des Dialogs „Umsatz aufteilen“ mit demselben Konto (Issue #442):
// der Nutzer denkt in Zeilen („50 hier, 50 dort“), gespeichert wird eine
// Buchungszeile je Konto mit den Kostenstellen-Anteilen nebeneinander. Ein
// falsch addierter Cent machte die Aufteilung beim Server unspeicherbar.

const ACC = 1234
const OTHER = 4711
// Standarddimension: Kostenstellen 1, 2, 3; zweite Dimension „Kostenträger“: 9.
const KST1 = 1
const KST2 = 2
const KST3 = 3
const SOFE = 9
const valuesById = {
	[KST1]: { id: KST1, dimensionId: 1 },
	[KST2]: { id: KST2, dimensionId: 1 },
	[KST3]: { id: KST3, dimensionId: 1 },
	[SOFE]: { id: SOFE, dimensionId: 2 },
}

const centsOf = (allocations) => allocations.map((a) => [a.costCenterId, Math.round(a.amount * 100)])

describe('mergeSplitRows', () => {
	it('fasst zwei Zeilen auf einem Konto mit zwei Kostenstellen zu einem Teil zusammen (Beispiel aus #442)', () => {
		const merged = mergeSplitRows([
			{ uid: 'a', accountId: ACC, amount: 50, allocations: [{ costCenterId: KST1, amount: 50 }] },
			{ uid: 'b', accountId: ACC, amount: 50, allocations: [{ costCenterId: KST2, amount: 50 }] },
		])
		expect(merged).toEqual([
			{ accountId: ACC, amount: 100, allocations: [{ costCenterId: KST1, amount: 50 }, { costCenterId: KST2, amount: 50 }] },
		])
	})

	it('addiert die Anteile derselben Kostenstelle', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 30, allocations: [{ costCenterId: KST1, amount: 30 }] },
			{ accountId: ACC, amount: 20, allocations: [{ costCenterId: KST1, amount: 15 }] },
		])
		expect(merged).toHaveLength(1)
		expect(merged[0].amount).toBe(50)
		expect(centsOf(merged[0].allocations)).toEqual([[KST1, 4500]])
	})

	it('fasst Zeilen ohne Kostenstelle zusammen', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 12.5 },
			{ accountId: ACC, amount: 7.5, allocations: [] },
		])
		expect(merged).toEqual([{ accountId: ACC, amount: 20, allocations: [] }])
	})

	it('ordnet die Teile nach dem ersten Auftreten des Kontos; ein anderes Konto bleibt unberührt', () => {
		const merged = mergeSplitRows([
			{ accountId: OTHER, amount: 10, allocations: [{ costCenterId: KST3, amount: 10 }] },
			{ accountId: ACC, amount: 40, allocations: [{ costCenterId: KST1, amount: 40 }] },
			{ accountId: OTHER, amount: 25, allocations: [{ costCenterId: KST2, amount: 5 }] },
			{ accountId: 77, amount: 25 },
		])
		expect(merged.map((p) => [p.accountId, p.amount])).toEqual([[OTHER, 35], [ACC, 40], [77, 25]])
		expect(centsOf(merged[0].allocations)).toEqual([[KST3, 1000], [KST2, 500]])
		expect(centsOf(merged[1].allocations)).toEqual([[KST1, 4000]])
		expect(merged[2].allocations).toEqual([])
	})

	it('rechnet in Cent: 0,10 + 0,20 ist 0,30', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 0.1, allocations: [{ costCenterId: KST1, amount: 0.1 }] },
			{ accountId: ACC, amount: 0.2, allocations: [{ costCenterId: KST1, amount: 0.2 }] },
		])
		expect(merged[0].amount).toBe(0.3)
		expect(merged[0].allocations[0].amount).toBe(0.3)
	})

	it('rechnet in Cent: 33,33 + 33,33 + 33,34 ist 100', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 33.33, allocations: [{ costCenterId: KST1, amount: 33.33 }] },
			{ accountId: ACC, amount: 33.33, allocations: [{ costCenterId: KST1, amount: 33.33 }] },
			{ accountId: ACC, amount: 33.34, allocations: [{ costCenterId: KST1, amount: 33.34 }] },
		])
		expect(merged).toEqual([{ accountId: ACC, amount: 100, allocations: [{ costCenterId: KST1, amount: 100 }] }])
	})

	it('führt mehrere Dimensionen getrennt zusammen', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 50, allocations: [{ costCenterId: KST1, amount: 50, dimensionId: 1 }, { costCenterId: SOFE, amount: 50, dimensionId: 2 }] },
			{ accountId: ACC, amount: 50, allocations: [{ costCenterId: KST2, amount: 50 }, { costCenterId: SOFE, amount: 50 }] },
		])
		expect(merged).toHaveLength(1)
		expect(merged[0].amount).toBe(100)
		expect(centsOf(merged[0].allocations)).toEqual([[KST1, 5000], [SOFE, 10000], [KST2, 5000]])
		expect(allocationError(merged[0].amount, merged[0].allocations, valuesById)).toBeNull()
	})

	it('lässt leere Einträge (noch keine Kostenstelle gewählt) weg', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 50, allocations: [{ costCenterId: null, amount: null, dimensionId: 1 }] },
			{ accountId: ACC, amount: 50, allocations: [{ costCenterId: KST2, amount: 50 }] },
		])
		expect(merged[0].allocations).toEqual([{ costCenterId: KST2, amount: 50 }])
	})

	it('fasst Zeilen ohne Konto nicht miteinander zusammen', () => {
		const merged = mergeSplitRows([
			{ accountId: null, amount: 10 },
			{ accountId: ACC, amount: 20 },
			{ accountId: null, amount: 30 },
			{ accountId: undefined, amount: 40 },
		])
		expect(merged.map((p) => [p.accountId ?? null, p.amount])).toEqual([[null, 10], [ACC, 20], [null, 30], [null, 40]])
	})

	it('verändert die Eingabe nicht', () => {
		const rows = [
			{ uid: 'a', accountId: ACC, amount: 50, allocations: [{ costCenterId: KST1, amount: 30 }] },
			{ uid: 'b', accountId: ACC, amount: 50, allocations: [{ costCenterId: KST1, amount: 20 }, { costCenterId: KST2, amount: 30 }] },
		]
		const before = JSON.parse(JSON.stringify(rows))
		const merged = mergeSplitRows(rows)
		merged[0].allocations[0].amount = 999
		expect(rows).toEqual(before)
	})

	it('gültige Zeilen ergeben gültige Teile: Summe je Dimension höchstens Teilbetrag', () => {
		// Jede Zeile für sich gültig (allocationError null) - dann auch der Teil.
		const rows = [
			{ accountId: ACC, amount: 40, allocations: [{ costCenterId: KST1, amount: 40 }, { costCenterId: SOFE, amount: 10 }] },
			{ accountId: ACC, amount: 35.55, allocations: [{ costCenterId: KST1, amount: 20.55 }, { costCenterId: KST2, amount: 15 }, { costCenterId: SOFE, amount: 35.55 }] },
			{ accountId: OTHER, amount: 24.45, allocations: [{ costCenterId: KST3, amount: 24.45 }] },
			{ accountId: ACC, amount: 0.01, allocations: [] },
		]
		for (const row of rows) { expect(allocationError(row.amount, row.allocations, valuesById)).toBeNull() }
		const merged = mergeSplitRows(rows)
		expect(merged.map((p) => [p.accountId, p.amount])).toEqual([[ACC, 75.56], [OTHER, 24.45]])
		for (const part of merged) { expect(allocationError(part.amount, part.allocations, valuesById)).toBeNull() }
		expect(centsOf(merged[0].allocations)).toEqual([[KST1, 6055], [SOFE, 4555], [KST2, 1500]])
	})

	it('liefert für eine leere Eingabe eine leere Liste', () => {
		expect(mergeSplitRows([])).toEqual([])
		expect(mergeSplitRows(undefined)).toEqual([])
	})
})

describe('sharedAccountIds', () => {
	it('nennt jedes mehrfach gewählte Konto einmal, nach erstem Auftreten', () => {
		expect(sharedAccountIds([{ accountId: OTHER }, { accountId: ACC }, { accountId: ACC }, { accountId: OTHER }, { accountId: ACC }])).toEqual([ACC, OTHER])
	})

	it('zählt Zeilen ohne Konto nicht', () => {
		expect(sharedAccountIds([{ accountId: null }, { accountId: null }, { accountId: ACC }])).toEqual([])
		expect(sharedAccountIds(undefined)).toEqual([])
	})
})

describe('mixedSignAccountIds', () => {
	it('nennt Konten mit positiven und negativen Zeilen', () => {
		expect(mixedSignAccountIds([
			{ accountId: ACC, amount: 120 },
			{ accountId: OTHER, amount: -20 },
			{ accountId: ACC, amount: -10 },
		])).toEqual([ACC])
	})
	it('gleiche Vorzeichen, leere Zeilen und Nullbetraege sind kein Fall', () => {
		expect(mixedSignAccountIds([
			{ accountId: ACC, amount: -10 },
			{ accountId: ACC, amount: -5 },
			{ accountId: OTHER, amount: 0 },
			{ accountId: OTHER, amount: 5 },
			{ accountId: null, amount: -3 },
		])).toEqual([])
	})
})

describe('mergeSplitRows mit negativen Zeilen (Issue #442)', () => {
	it('fasst negative Zeilen desselben Kontos samt Anteilen zusammen', () => {
		const merged = mergeSplitRows([
			{ accountId: ACC, amount: 120 },
			{ accountId: OTHER, amount: -15, allocations: [{ costCenterId: KST1, amount: -15 }] },
			{ accountId: OTHER, amount: -5, allocations: [{ costCenterId: KST2, amount: -5 }] },
		])
		expect(merged).toEqual([
			{ accountId: ACC, amount: 120, allocations: [] },
			{ accountId: OTHER, amount: -20, allocations: [{ costCenterId: KST1, amount: -15 }, { costCenterId: KST2, amount: -5 }] },
		])
		expect(allocationError(merged[1].amount, merged[1].allocations, valuesById)).toBeNull()
	})
})
