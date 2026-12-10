import { describe, expect, it } from 'vitest'
import { filteredBalance } from './journalBalance.js'

const accountsById = { 1: { id: 1, isBank: true }, 2: { id: 2, isBank: true }, 10: { id: 10 }, 11: { id: 11 }, 20: { id: 20 } }
function simple(debit, credit, euro) {
	return {
		debitAccountId: debit,
		creditAccountId: credit,
		amount: euro,
		isSplit: false,
		lines: [
			{ accountId: debit, debitCents: Math.round(euro * 100), creditCents: 0 },
			{ accountId: credit, debitCents: 0, creditCents: Math.round(euro * 100) },
		],
	}
}

describe('filteredBalance', () => {
	it('ohne Kontofilter: Einnahmen minus Ausgaben', () => {
		expect(filteredBalance([simple(1, 20, 120), simple(10, 1, 45)], null, accountsById)).toEqual({ cents: 7500, mode: 'flow' })
	})
	it('Umbuchung zwischen Geldkonten zaehlt 0', () => {
		expect(filteredBalance([simple(2, 1, 500)], null, accountsById).cents).toBe(0)
	})
	it('Kategoriefilter rechnet wie ohne Kontofilter', () => {
		expect(filteredBalance([simple(10, 1, 45)], { category: 'Ausgaben' }, accountsById)).toEqual({ cents: -4500, mode: 'flow' })
	})
	it('Kontofilter: Soll minus Haben auf dem Konto', () => {
		expect(filteredBalance([simple(10, 1, 45), simple(1, 10, 5)], { accountId: 10 }, accountsById)).toEqual({ cents: 4000, mode: 'account' })
	})
	it('Splitbuchung: nur der Teil auf dem gefilterten Konto', () => {
		const split = {
			debitAccountId: 10,
			creditAccountId: 1,
			amount: 100,
			isSplit: true,
			splitSide: 'debit',
			lines: [
				{ accountId: 10, debitCents: 3000, creditCents: 0 },
				{ accountId: 11, debitCents: 7000, creditCents: 0 },
				{ accountId: 1, debitCents: 0, creditCents: 10000 },
			],
		}
		expect(filteredBalance([split], { accountId: 10 }, accountsById).cents).toBe(3000)
	})
	it('inkl. Unterkonten: accountIds zaehlt', () => {
		expect(filteredBalance([simple(10, 1, 45), simple(11, 1, 5)], { accountId: 10, accountIds: new Set([10, 11]) }, accountsById).cents).toBe(5000)
	})
	it('Zeile ohne lines faellt auf Soll/Haben-Konto zurueck', () => {
		expect(filteredBalance([{ debitAccountId: 10, creditAccountId: 1, amount: 12.5 }], { accountId: 10 }, accountsById).cents).toBe(1250)
	})
	it('rechnet in Cent ohne Gleitkomma-Rest', () => {
		expect(filteredBalance([simple(1, 20, 0.1), simple(1, 20, 0.2)], null, accountsById).cents).toBe(30)
	})
	it('gemischte Splittbuchung: die Bewegung auf den Geldkonten zaehlt netto', () => {
		// Kasseneinzahlung: Bank 500 an Ertrag 450 + Kasse 50 -> 450 kamen neu herein.
		const mixed = {
			debitAccountId: 1,
			creditAccountId: 20,
			amount: 500,
			isSplit: true,
			splitSide: 'credit',
			lines: [
				{ accountId: 1, debitCents: 50000, creditCents: 0 },
				{ accountId: 20, debitCents: 0, creditCents: 45000 },
				{ accountId: 2, debitCents: 0, creditCents: 5000 },
			],
		}
		expect(filteredBalance([mixed], null, accountsById).cents).toBe(45000)
	})
	it('Eroeffnungsbuchung (Beleg EB) ist Anfangsbestand, keine Einnahme', () => {
		expect(filteredBalance([{ ...simple(1, 20, 12000), documentRef: 'EB' }, simple(10, 1, 45)], null, accountsById).cents).toBe(-4500)
	})
	it('Kontofilter zaehlt die Eroeffnungsbuchung des Kontos mit', () => {
		expect(filteredBalance([{ ...simple(1, 20, 12000), documentRef: 'EB' }], { accountId: 1 }, accountsById).cents).toBe(1200000)
	})
	it('dasselbe Konto auf beiden Seiten hebt sich auf', () => {
		expect(filteredBalance([simple(10, 10, 30)], { accountId: 10 }, accountsById).cents).toBe(0)
	})
	it('leere Liste ergibt 0', () => {
		expect(filteredBalance([], null, accountsById)).toEqual({ cents: 0, mode: 'flow' })
	})
})
