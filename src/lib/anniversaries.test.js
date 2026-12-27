import { describe, expect, it } from 'vitest'
import { anniversaries, anniversaryIn, anniversaryRange, isMembershipJubilee, isRoundBirthday } from './anniversaries.js'

const member = (over = {}) => ({ id: 1, displayName: 'Anna', donorOnly: false, redactedAt: null, birthDate: null, joinedAt: '2026-01-01', leftAt: null, ...over })
const list = (members, from, to) => anniversaries(members, { from, to }).map((e) => [e.kind, e.date, e.years, e.round])

describe('anniversaryRange', () => {
	it('drei Monate auch über den Jahreswechsel und in kürzere Monate', () => {
		expect(anniversaryRange('quarter', '2026-11-30')).toEqual({ from: '2026-11-30', to: '2027-02-28' })
		expect(anniversaryRange('quarter', '2026-09-15')).toEqual({ from: '2026-09-15', to: '2026-12-15' })
	})

	it('ganze Kalenderjahre', () => {
		expect(anniversaryRange('year', '2026-06-01')).toEqual({ from: '2026-01-01', to: '2026-12-31' })
		expect(anniversaryRange('nextYear', '2026-06-01')).toEqual({ from: '2027-01-01', to: '2027-12-31' })
	})
})

describe('anniversaries', () => {
	it('29. Februar fällt außerhalb von Schaltjahren auf den 28.', () => {
		expect(anniversaryIn('2000-02-29', 2027)).toBe('2027-02-28')
		expect(anniversaryIn('2000-02-29', 2028)).toBe('2028-02-29')
	})

	it('runde Geburtstage und Jubiläen', () => {
		expect([17, 18, 25, 50, 65, 70, 75].filter(isRoundBirthday)).toEqual([18, 50, 70, 75])
		expect([0, 5, 10, 15, 25, 35, 40, 75].filter(isMembershipJubilee)).toEqual([10, 25, 40, 75])
	})

	it('über den Jahreswechsel, beide Grenzen einschließlich, nach Datum', () => {
		const members = [
			member({ id: 1, birthDate: '1977-01-15', joinedAt: '2016-12-01' }),
			member({ id: 2, birthDate: '1990-02-28' }),
			member({ id: 3, birthDate: '1990-03-01' }),
		]
		expect(list(members, '2026-12-01', '2027-02-28')).toEqual([
			['membership', '2026-12-01', 10, true],
			['birthday', '2027-01-15', 50, true],
			['birthday', '2027-02-28', 37, false],
		])
	})

	it('ohne Ausgetretene, Spender, Anonymisierte und den Tag der Geburt selbst', () => {
		const birthDate = '1980-05-10'
		const members = [
			member({ birthDate, leftAt: '2026-05-09' }),
			member({ birthDate, donorOnly: true }),
			member({ birthDate, redactedAt: '2026-01-01 00:00:00' }),
			member({ birthDate: '2026-05-10' }),
		]
		expect(list(members, '2026-01-01', '2026-12-31')).toEqual([])
		expect(list([member({ birthDate, leftAt: '2026-05-10' })], '2026-01-01', '2026-12-31')).toHaveLength(1)
	})
})
