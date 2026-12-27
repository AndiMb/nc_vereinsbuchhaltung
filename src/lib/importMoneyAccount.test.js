import { describe, expect, it } from 'vitest'
import { initialMoneyAccounts, moneyAccountsState } from './importMoneyAccount.js'

describe('Geldkonto beim Import', () => {
	it('waehlt bei einer IBAN das vorgeschlagene Konto vor', () => {
		const choices = initialMoneyAccounts({ ibans: ['DE1'], suggestedId: 5 })
		expect(choices).toEqual({ DE1: 5 })
		expect(moneyAccountsState(choices)).toBe('ready')
	})

	it('raet bei mehreren IBANs nicht', () => {
		const choices = initialMoneyAccounts({ ibans: ['DE1', 'DE2'], suggestedId: 5 })
		expect(choices).toEqual({ DE1: null, DE2: null })
		expect(moneyAccountsState(choices)).toBe('open')
	})

	it('laesst ein Konto nicht fuer zwei IBANs zu', () => {
		expect(moneyAccountsState({ DE1: 5, DE2: 5 })).toBe('duplicate')
		expect(moneyAccountsState({ DE1: 5, DE2: 6 })).toBe('ready')
	})

	it('hat ohne Frage nichts zu klaeren', () => {
		expect(initialMoneyAccounts(null)).toEqual({})
	})
})
