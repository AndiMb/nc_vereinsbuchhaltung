import { describe, expect, it } from 'vitest'
import { newerMemberAddress } from './debtorAddress.js'

const debtor = { id: 1, memberId: 7, street: 'Alter Weg 1', postalCode: '12345', city: 'Altstadt', country: 'DE' }
const member = { id: 7, street: 'Neuer Weg 2', postalCode: '54321', city: 'Neustadt', country: 'DE', redactedAt: null }

describe('newerMemberAddress', () => {
	it('liefert die Adresse der Akte, wenn sie von der des Empfängers abweicht', () => {
		expect(newerMemberAddress(debtor, [member])).toEqual({ street: 'Neuer Weg 2', postalCode: '54321', city: 'Neustadt', country: 'DE' })
	})

	it('schweigt bei gleicher Adresse, auch mit anderen Leerzeichen', () => {
		expect(newerMemberAddress(debtor, [{ ...member, street: ' Alter  Weg 1 ', postalCode: '12345', city: 'Altstadt' }])).toBeNull()
	})

	it('meldet ein abweichendes Land', () => {
		const same = { ...member, street: 'Alter Weg 1', postalCode: '12345', city: 'Altstadt' }
		expect(newerMemberAddress(debtor, [{ ...same, country: 'AT' }])?.country).toBe('AT')
	})

	it('lässt das Land des Empfängers stehen, wenn die Akte keines nennt', () => {
		const same = { ...member, street: 'Alter Weg 1', postalCode: '12345', city: 'Altstadt', country: null }
		expect(newerMemberAddress({ ...debtor, country: 'CH' }, [same])).toBeNull()
		expect(newerMemberAddress({ ...debtor, country: 'CH' }, [{ ...same, city: 'Neustadt' }])).toEqual({ street: 'Alter Weg 1', postalCode: '12345', city: 'Neustadt' })
	})

	it('bietet keine unvollständige Adresse an: sie würde Angaben löschen', () => {
		for (const field of ['street', 'postalCode', 'city']) {
			expect(newerMemberAddress(debtor, [{ ...member, [field]: null }])).toBeNull()
		}
	})

	it('schweigt ohne Empfänger, ohne Mitglied und bei anonymisierten Mitgliedern', () => {
		expect(newerMemberAddress(null, [member])).toBeNull()
		expect(newerMemberAddress({ ...debtor, memberId: null }, [member])).toBeNull()
		expect(newerMemberAddress(debtor, [])).toBeNull()
		expect(newerMemberAddress(debtor, [{ ...member, redactedAt: '2026-01-01' }])).toBeNull()
	})
})
