import { describe, expect, it } from 'vitest'
import { needsAssignDialog } from './assignFlow.js'

// Konto 10 verlangt Dimension 1, Konto 11 die Dimensionen 1 und 2, Konto 12
// nichts. Wert 100 gehört zu Dimension 1, 200 zu Dimension 2.
const valuesById = { 100: { id: 100, dimensionId: 1 }, 200: { id: 200, dimensionId: 2 } }
const requiredIdsOf = (accountId) => ({ 10: [1], 11: [1, 2] })[accountId] || []
const ctx = { enabled: true, valuesById, requiredIdsOf }

describe('needsAssignDialog (Issue #429)', () => {
	it('ohne Kostenstellen-Modul nie', () => {
		expect(needsAssignDialog(10, undefined, 50, { ...ctx, enabled: false })).toBe(false)
	})
	it('Konto ohne Pflicht-Dimension nie', () => {
		expect(needsAssignDialog(12, undefined, 50, ctx)).toBe(false)
	})
	it('Pflichtkonto ohne Vorgabe: Dialog', () => {
		expect(needsAssignDialog(10, undefined, 50, ctx)).toBe(true)
		expect(needsAssignDialog(10, [], 50, ctx)).toBe(true)
	})
	it('Vorgabe deckt den ganzen Betrag: kein Dialog', () => {
		expect(needsAssignDialog(10, [{ costCenterId: 100, amount: 50 }], 50, ctx)).toBe(false)
	})
	it('Vorgabe deckt nur eine von zwei Pflicht-Dimensionen: Dialog', () => {
		expect(needsAssignDialog(11, [{ costCenterId: 100, amount: 50 }], 50, ctx)).toBe(true)
	})
	it('ohne Konto (Zuordnung aufheben) nie', () => {
		expect(needsAssignDialog(null, undefined, 50, ctx)).toBe(false)
	})
})
