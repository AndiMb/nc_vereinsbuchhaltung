import { describe, expect, it } from 'vitest'
import { clubCountry, setClubCountry } from './clubCountry.js'

describe('clubCountry (Issue #425)', () => {
	it('ohne Angabe Deutschland, sonst das Land des Vereins', () => {
		expect(clubCountry()).toBe('DE')
		setClubCountry('ch')
		expect(clubCountry()).toBe('CH')
		setClubCountry('Schweiz')
		expect(clubCountry()).toBe('DE')
		setClubCountry(null)
		expect(clubCountry()).toBe('DE')
	})
})
