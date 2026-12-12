import { describe, expect, it } from 'vitest'
import { accountSourceLabel, prefillFromProposal, prefillInfoLines } from './receiptPrefill.js'

/** Vollständiger Vorschlag, wie ihn der Endpunkt …/proposal liefert. */
function proposal(patch = {}) {
	return {
		source: 'einvoice',
		amountCents: 11900,
		currency: 'EUR',
		date: '2026-10-20',
		vendor: 'Muster Sport GmbH',
		invoiceNo: 'R-2026-4711',
		vat: [{ ratePercent: 19, cents: 1900 }],
		iban: 'DE02120300000000202051',
		account: { id: 42, source: 'history' },
		foreignCurrency: false,
		...patch,
	}
}

/** Vorschlag ohne ein einziges Feld. */
const empty = { amountCents: null, currency: null, date: null, vendor: null, invoiceNo: null, vat: [], iban: null, account: null }

describe('prefillFromProposal', () => {
	it('belegt bei einem vollständigen Vorschlag alle Felder vor', () => {
		expect(prefillFromProposal(proposal())).toEqual({
			fields: {
				amount: 119,
				date: '2026-10-20',
				description: 'Muster Sport GmbH – R-2026-4711',
				documentRef: 'R-2026-4711',
				categoryId: 42,
			},
			accountSource: 'history',
			source: 'einvoice',
			info: {
				vat: [{ ratePercent: 19, cents: 1900 }],
				iban: 'DE02120300000000202051',
				foreign: null,
			},
		})
	})

	it('nimmt nur die Firma als Buchungstext, wenn die Rechnungsnummer fehlt', () => {
		const p = prefillFromProposal(proposal({ ...empty, source: 'text', vendor: 'Muster Sport GmbH' }))
		expect(p.fields).toEqual({ description: 'Muster Sport GmbH' })
		expect(p.source).toBe('text')
		expect(p.accountSource).toBeNull()
	})

	it('nimmt nur die Rechnungsnummer als Text und Belegnummer, wenn die Firma fehlt', () => {
		const p = prefillFromProposal(proposal({ ...empty, invoiceNo: 'R-2026-4711' }))
		expect(p.fields).toEqual({ description: 'R-2026-4711', documentRef: 'R-2026-4711' })
	})

	it('lässt das Datum weg, wenn der Beleg keines nennt', () => {
		expect(prefillFromProposal(proposal({ date: null })).fields).not.toHaveProperty('date')
	})

	it('ergibt nichts bei source none', () => {
		expect(prefillFromProposal(proposal({ ...empty, source: 'none' }))).toBeNull()
	})

	it('ergibt nichts ohne Vorschlag oder ohne ein einziges Feld, auch mit MwSt. und IBAN', () => {
		expect(prefillFromProposal(null)).toBeNull()
		expect(prefillFromProposal(proposal({ ...empty, vat: [{ ratePercent: 19, cents: 1900 }], iban: 'DE02120300000000202051' }))).toBeNull()
		expect(prefillFromProposal(proposal({ ...empty, vendor: '  ', invoiceNo: '' }))).toBeNull()
	})

	it('belegt bei Fremdwährung keinen Betrag vor, nennt ihn aber in der Infozeile', () => {
		const p = prefillFromProposal(proposal({ currency: 'CHF', foreignCurrency: true }))
		expect(p.fields).not.toHaveProperty('amount')
		expect(p.fields.description).toBe('Muster Sport GmbH – R-2026-4711')
		expect(p.info.foreign).toEqual({ amountCents: 11900, currency: 'CHF' })
	})

	it('zeigt einen Fremdwährungsbetrag auch dann, wenn sonst nichts erkannt wurde', () => {
		const p = prefillFromProposal(proposal({ ...empty, amountCents: 11900, currency: 'CHF', foreignCurrency: true }))
		expect(p).not.toBeNull()
		expect(p.fields).toEqual({})
		expect(p.info.foreign).toEqual({ amountCents: 11900, currency: 'CHF' })
	})
})

describe('prefillInfoLines', () => {
	// Beträge stehen mit geschütztem Leerzeichen vor dem Währungszeichen.
	const lines = (p) => prefillInfoLines(p).map((l) => l.replace(/\u00a0/g, ' '))

	it('nennt Quelle, MwSt. je Satz und die IBAN', () => {
		const p = prefillFromProposal(proposal({ vat: [{ ratePercent: 19, cents: 1900 }, { ratePercent: 7, cents: 70 }] }))
		expect(lines(p)).toEqual([
			'Erkannt aus E-Rechnung',
			'MwSt. 19 %: 19,00 €, 7 %: 0,70 €',
			'IBAN des Rechnungsstellers: DE02120300000000202051',
		])
	})

	it('nennt den PDF-Text als Quelle und den Betrag in fremder Währung', () => {
		const p = prefillFromProposal(proposal({ source: 'text', vat: [], iban: null, currency: 'CHF', foreignCurrency: true }))
		expect(lines(p)).toEqual([
			'Erkannt aus dem PDF-Text',
			'Betrag laut Beleg: 119,00 CHF – bitte umrechnen',
		])
	})

	it('schreibt einen Satz mit Nachkommastelle mit Komma', () => {
		const p = prefillFromProposal(proposal({ vat: [{ ratePercent: 5.5, cents: 55 }], iban: null }))
		expect(lines(p)[1]).toBe('MwSt. 5,5 %: 0,55 €')
	})

	it('ist ohne Vorbelegung leer', () => {
		expect(prefillInfoLines(null)).toEqual([])
	})
})

describe('accountSourceLabel', () => {
	it('benennt die Herkunft des Kontovorschlags', () => {
		expect(accountSourceLabel('history')).toBe('aus früherer Buchung')
		expect(accountSourceLabel('bank')).toBe('aus Bankumsätzen')
		expect(accountSourceLabel('rule')).toBe('aus Bankregel')
		expect(accountSourceLabel(null)).toBe('')
	})
})
