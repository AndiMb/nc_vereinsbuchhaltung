import { describe, expect, it } from 'vitest'
import { askableTransactions, canOfferRule, MAX_PER_REQUEST, pollDelay } from './aiSuggestions.js'

const tx = (id, extra = {}) => ({ id, status: 'unassigned', bookingDate: '2026-12-01', ...extra })
const open = () => false

describe('askableTransactions', () => {
	it('fragt nur nach offenen Umsaetzen ohne Vorschlag, die nicht schon warten', () => {
		const list = [tx(1), tx(2), tx(3), tx(4, { status: 'assigned' }), tx(5, { bookingDate: '2020-01-01' })]
		const closed = (date) => date < '2026'
		expect(askableTransactions(list, { 1: { accountId: 9 } }, { pending: [2], unanswered: [] }, closed)).toEqual({ ids: [3], retry: false })
	})

	it('fragt nach erfolglosen Umsaetzen erst, wenn sonst nichts uebrig ist', () => {
		const state = { pending: [], unanswered: [1] }
		expect(askableTransactions([tx(1), tx(2)], {}, state, open)).toEqual({ ids: [2], retry: false })
		expect(askableTransactions([tx(1)], {}, state, open)).toEqual({ ids: [1], retry: true })
		expect(askableTransactions([], {}, state, open)).toEqual({ ids: [], retry: false })
	})

	it('begrenzt eine Anfrage wie der Server', () => {
		const list = Array.from({ length: MAX_PER_REQUEST + 5 }, (_, i) => tx(i + 1))
		expect(askableTransactions(list, {}, { pending: [], unanswered: [] }, open).ids).toHaveLength(MAX_PER_REQUEST)
	})
})

describe('pollDelay', () => {
	it('wird seltener und hoert nach zehn Minuten auf', () => {
		expect(pollDelay(0)).toBe(4000)
		expect(pollDelay(60_000)).toBe(15_000)
		expect(pollDelay(600_000)).toBeNull()
	})
})

describe('canOfferRule', () => {
	it('braucht einen Zahlungspartner ohne eigene Regel', () => {
		const rules = [{ matchField: 'counterparty', matchValue: 'Stadtwerke' }, { matchField: 'purpose', matchValue: 'Miete' }]
		expect(canOfferRule({ counterparty: 'Miete' }, rules)).toBe(true)
		expect(canOfferRule({ counterparty: ' STADTWERKE ' }, rules)).toBe(false)
		expect(canOfferRule({ counterparty: null }, rules)).toBe(false)
	})
})
