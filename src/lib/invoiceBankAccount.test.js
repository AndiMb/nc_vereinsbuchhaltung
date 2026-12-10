import { describe, expect, it } from 'vitest'
import { bankAccountChoice } from './invoiceBankAccount.js'

const A = { id: 1, label: '1200 Girokonto', iban: 'DE02120300000000202051' }
const B = { id: 2, label: '1210 Jugendkonto', iban: 'DE02500105170137075030' }

describe('bankAccountChoice (Issue #428)', () => {
	it('ein einziges Geldkonto mit IBAN: keine Auswahl', () => {
		expect(bankAccountChoice({ accounts: [A], defaultId: 1 }, null).show).toBe(false)
		expect(bankAccountChoice(undefined, null).show).toBe(false)
	})

	it('ab zwei Konten steht die Auswahl da, mit dem Standardkonto benannt', () => {
		const choice = bankAccountChoice({ accounts: [A, B], defaultId: 2 }, null)
		expect(choice.show).toBe(true)
		expect(choice.defaultAccount).toEqual({ ...B, text: '1210 Jugendkonto · DE02 5001 0517 0137 0750 30' })
		expect(choice.options.map((o) => o.id)).toEqual([1, 2])
		expect(choice.options[0].text).toBe('1200 Girokonto · DE02 1203 0000 0000 2020 51')
		expect(choice.missing).toBe(false)
	})

	it('ohne Standardkonto (mehrere Konten, keines gewählt) bleibt es leer', () => {
		expect(bankAccountChoice({ accounts: [A, B], defaultId: null }, null).defaultAccount).toBeNull()
	})

	it('ein gewähltes Konto, das nicht mehr zur Wahl steht, bleibt sichtbar und abwählbar', () => {
		const choice = bankAccountChoice({ accounts: [A], defaultId: 1 }, 9)
		expect(choice.show).toBe(true)
		expect(choice.missing).toBe(true)
	})
})
