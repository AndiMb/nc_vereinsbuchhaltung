import { describe, expect, it } from 'vitest'
import { nextFeeDueDate, yearlyCents } from './donationPlans.js'

const claim = (over = {}) => ({ memberId: 7, type: 'beitrag', state: 'offen', dueDate: '2027-01-15', ...over })

describe('nextFeeDueDate', () => {
	it('nimmt den frühesten künftigen Beitragseinzug des Mitglieds', () => {
		const claims = [
			claim({ dueDate: '2027-04-15' }),
			claim(),
			claim({ dueDate: '2026-01-15' }),
			claim({ dueDate: '2027-01-02', type: 'spende' }),
			claim({ dueDate: '2027-01-03', memberId: 8 }),
			claim({ dueDate: '2027-01-04', state: 'erledigt' }),
		]
		expect(nextFeeDueDate(claims, 7, '2026-12-23')).toBe('2027-01-15')
	})

	it('ist ohne bevorstehenden Beitrag null', () => {
		expect(nextFeeDueDate([], 7, '2026-12-23')).toBeNull()
		expect(nextFeeDueDate([claim()], null, '2026-12-23')).toBeNull()
	})
})

describe('yearlyCents', () => {
	it('rechnet laufende Spenden aufs Jahr hoch', () => {
		expect(yearlyCents([
			{ active: true, intervalAmountCents: 1000, intervalMonths: 1 },
			{ active: true, intervalAmountCents: 2500, intervalMonths: 3 },
			{ active: true, intervalAmountCents: 5000, intervalMonths: 12 },
			{ active: false, intervalAmountCents: 9900, intervalMonths: 12 },
		])).toBe(12000 + 10000 + 5000)
	})
})
