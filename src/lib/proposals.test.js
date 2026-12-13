import { describe, expect, it } from 'vitest'
import { formatMoney } from './format.js'
import {
	matchProposals,
	matchProposalsForRows,
	MAX_PROPOSAL_PARTS,
	PROPOSAL_DATE_WINDOW_DAYS,
	proposalAllocations,
	proposalBookingForm,
	proposalSuggestion,
} from './proposals.js'

const acc = {
	10: { id: 10, type: 'asset', active: true },
	40: { id: 40, number: '4000', type: 'income', active: true },
	41: { id: 41, number: '4010', type: 'income', active: true },
	49: { id: 49, number: '4090', type: 'income', active: false },
	60: { id: 60, number: '6000', type: 'expense', active: true },
}
const tx = { id: 1, amountCents: 124000, bookingDate: '2027-01-17' }
const p = (id, amountCents, extra = {}) => ({ id, amountCents, date: '2027-01-15', accountId: 40, costCenterId: null, group: null, source: 'Vereinsverwaltung', status: 'open', description: 'Beitrag', ...extra })

describe('Konstanten', () => {
	it('Fenster und Obergrenze', () => {
		expect(PROPOSAL_DATE_WINDOW_DAYS).toBe(7)
		expect(MAX_PROPOSAL_PARTS).toBe(49)
	})
})

describe('matchProposals', () => {
	it('einzelner Vorschlag ohne Gruppe', () => expect(matchProposals(tx, [p(1, 124000)], acc)).toMatchObject({ proposalIds: [1], source: 'Vereinsverwaltung', parts: [{ accountId: 40, amountCents: 124000, costCenters: [] }] }))
	// Ersetzt die liefernde App einen Vorschlag, während der Buchhalter ihn vor
	// sich hat, lehnt der Server das Buchen mit dem alten Stand ab (409).
	it('Text und Betrag je Vorschlag, in der Reihenfolge der Kennungen', () => {
		const m = matchProposals(tx, [
			p(2, 24000, { group: 'g', accountId: 41, description: 'Jugend', date: '2027-01-16' }),
			p(1, 100000, { group: 'g', description: 'Erwachsene' }),
		], acc)
		expect(m.items).toEqual([{ description: 'Erwachsene', amountCents: 100000 }, { description: 'Jugend', amountCents: 24000 }])
	})
	it('Stand je Vorschlag: updatedAt, wie geliefert', () => {
		const m = matchProposals(tx, [
			p(1, 100000, { group: 'g', updatedAt: '2027-01-15T08:00:00+00:00' }),
			p(2, 24000, { group: 'g', accountId: 41, updatedAt: '2027-01-15T09:30:00+00:00' }),
		], acc)
		expect(m.proposalVersions).toEqual({ 1: '2027-01-15T08:00:00+00:00', 2: '2027-01-15T09:30:00+00:00' })
	})
	it('Gruppe aus zwei Konten', () => expect(matchProposals(tx, [p(1, 100000, { group: 'lauf-42' }), p(2, 24000, { group: 'lauf-42', accountId: 41 })], acc).parts.map((x) => [x.accountId, x.amountCents])).toEqual([[40, 100000], [41, 24000]]))
	it('Summe weicht ab', () => expect(matchProposals(tx, [p(1, 100000, { group: 'g' }), p(2, 23999, { group: 'g' })], acc)).toBeNull())
	it('genau 7 Tage passt, 8 nicht', () => {
		expect(matchProposals(tx, [p(1, 124000, { date: '2027-01-10' })], acc)).not.toBeNull()
		expect(matchProposals(tx, [p(1, 124000, { date: '2027-01-09' })], acc)).toBeNull()
	})
	it('7 Tage nach dem Buchungsdatum passt, 8 nicht', () => {
		expect(matchProposals(tx, [p(1, 124000, { date: '2027-01-24' })], acc)).not.toBeNull()
		expect(matchProposals(tx, [p(1, 124000, { date: '2027-01-25' })], acc)).toBeNull()
	})
	it('Fenster über Monats- und Jahresgrenze', () => {
		expect(matchProposals({ ...tx, bookingDate: '2027-02-03' }, [p(1, 124000, { date: '2027-01-28' })], acc)).not.toBeNull()
		expect(matchProposals({ ...tx, bookingDate: '2027-02-05' }, [p(1, 124000, { date: '2027-01-28' })], acc)).toBeNull()
		expect(matchProposals({ ...tx, bookingDate: '2027-01-03' }, [p(1, 124000, { date: '2026-12-27' })], acc)).not.toBeNull()
		expect(matchProposals({ ...tx, bookingDate: '2027-01-04' }, [p(1, 124000, { date: '2026-12-27' })], acc)).toBeNull()
	})
	it('ungültiges Vorschlagsdatum passt nie', () => {
		const near = { ...tx, bookingDate: '2027-01-03' }
		for (const date of ['abc', '17.01.2027', '2027-01', '2027-13-45', '2027-02-30', null, undefined, '']) {
			expect(matchProposals(near, [p(1, 124000, { date })], acc)).toBeNull()
		}
	})
	it('ungültiges Buchungsdatum passt nie', () => {
		for (const bookingDate of ['abc', '17.01.2027', '2027-01', '2027-13-45', null]) {
			expect(matchProposals({ ...tx, bookingDate }, [p(1, 124000, { date: '2027-01-01' })], acc)).toBeNull()
		}
	})
	it('unbekanntes Konto', () => expect(matchProposals(tx, [p(1, 124000, { accountId: 999 })], acc)).toBeNull())
	it('positive Bankzeile gegen negative Summe', () => expect(matchProposals(tx, [p(1, -124000)], acc)).toBeNull())
	it('fehlendes, inaktives oder Bestandskonto', () => {
		for (const accountId of [null, 49, 10]) { expect(matchProposals(tx, [p(1, 124000, { accountId })], acc)).toBeNull() }
	})
	it('zwei passende Gruppen sind mehrdeutig', () => expect(matchProposals(tx, [p(1, 124000, { group: 'a' }), p(2, 124000, { group: 'b' })], acc)).toBeNull())
	it('Gruppe und Einzelvorschlag passen beide', () => expect(matchProposals(tx, [p(1, 124000, { group: 'a' }), p(2, 124000)], acc)).toBeNull())
	it('Teil einer Gruppe passt nicht einzeln', () => expect(matchProposals(tx, [p(1, 124000, { group: 'a' }), p(2, 5000, { group: 'a' })], acc)).toBeNull())
	it('gleiches Konto zweimal wird zusammengefasst', () => expect(matchProposals(tx, [p(1, 100000, { group: 'g', costCenterId: 11 }), p(2, 24000, { group: 'g', costCenterId: 12 })], acc).parts).toEqual([{ accountId: 40, amountCents: 124000, costCenters: [{ costCenterId: 11, amountCents: 100000 }, { costCenterId: 12, amountCents: 24000 }] }]))
	it('gleiche Kostenstelle wird addiert', () => expect(matchProposals(tx, [p(1, 100000, { group: 'g', costCenterId: 11 }), p(2, 24000, { group: 'g', costCenterId: 11 })], acc).parts[0].costCenters).toEqual([{ costCenterId: 11, amountCents: 124000 }]))
	it('gemischte Vorzeichen', () => expect(matchProposals({ ...tx, amountCents: 122000 }, [p(1, 124000, { group: 'g' }), p(2, -2000, { group: 'g', accountId: 60 })], acc)).toBeNull())
	it('Ruecklastschrift negativ', () => expect(matchProposals({ ...tx, amountCents: -3000 }, [p(1, -3000)], acc).parts[0].amountCents).toBe(3000))
	it('gebuchte und verworfene zaehlen nicht', () => expect(matchProposals(tx, [p(1, 124000, { status: 'booked' }), p(2, 124000, { status: 'dismissed' })], acc)).toBeNull())
	it('Bankzeile ueber 0', () => expect(matchProposals({ ...tx, amountCents: 0 }, [p(1, 0)], acc)).toBeNull())
	it('Reihenfolge nach Datum, dann id; Quelle des ersten', () => {
		const m = matchProposals(tx, [
			p(3, 24000, { group: 'g', accountId: 41, date: '2027-01-14', source: 'A' }),
			p(2, 100000, { group: 'g', date: '2027-01-15', source: 'B' }),
		], acc)
		expect(m.parts.map((x) => x.accountId)).toEqual([41, 40])
		expect(m.source).toBe('A')
		expect(m.proposalIds).toEqual([3, 2])
	})
	it('ohne Quelle ist source null', () => expect(matchProposals(tx, [p(1, 124000, { source: null })], acc).source).toBeNull())
	it('mehr als 49 Konten passen nicht', () => {
		const accounts = {}
		const list = []
		for (let i = 0; i < 50; i++) {
			accounts[100 + i] = { id: 100 + i, type: 'income', active: true }
			list.push(p(i + 1, 100, { group: 'g', accountId: 100 + i }))
		}
		expect(matchProposals({ ...tx, amountCents: 5000 }, list, accounts)).toBeNull()
		expect(matchProposals({ ...tx, amountCents: 4900 }, list.slice(0, 49), accounts)).not.toBeNull()
	})
})

describe('matchProposalsForRows', () => {
	const tx2 = { id: 2, amountCents: 124000, bookingDate: '2027-01-19' }
	it('ein Vorschlag, eine Zeile', () => expect(matchProposalsForRows([tx], [p(1, 124000)], acc)).toEqual({ 1: matchProposals(tx, [p(1, 124000)], acc) }))
	it('zwei Zeilen mit gleichem Betrag im Fenster: kein Chip', () => expect(matchProposalsForRows([tx, tx2], [p(1, 124000)], acc)).toEqual({}))
	it('eine der beiden Zeilen außerhalb des Fensters: Chip an der anderen', () => {
		const far = { ...tx2, bookingDate: '2027-01-30' }
		const out = matchProposalsForRows([tx, far], [p(1, 124000)], acc)
		expect(Object.keys(out)).toEqual(['1'])
		expect(out[1].proposalIds).toEqual([1])
	})
	it('Gruppe passt zu zwei Zeilen: kein Chip', () => expect(matchProposalsForRows([tx, tx2], [p(1, 100000, { group: 'g' }), p(2, 24000, { group: 'g', accountId: 41 })], acc)).toEqual({}))
	it('zwei Kandidaten, zwei Zeilen mit eigenem Datum: je ein Chip', () => {
		const far = { ...tx2, bookingDate: '2027-02-20' }
		const out = matchProposalsForRows([tx, far], [p(1, 124000), p(2, 124000, { date: '2027-02-19' })], acc)
		expect(out[1].proposalIds).toEqual([1])
		expect(out[2].proposalIds).toEqual([2])
	})
	it('mehrdeutig an einer Zeile bleibt mehrdeutig', () => expect(matchProposalsForRows([tx], [p(1, 124000), p(2, 124000)], acc)).toEqual({}))
	it('Zeile ohne Betrag oder ohne Vorschläge', () => {
		expect(matchProposalsForRows([{ ...tx, amountCents: 0 }], [p(1, 124000)], acc)).toEqual({})
		expect(matchProposalsForRows([tx], [], acc)).toEqual({})
		expect(matchProposalsForRows([tx], null, acc)).toEqual({})
	})
})

describe('proposalSuggestion', () => {
	const one = { proposalIds: [1], source: 'Vereinsverwaltung', parts: [{ accountId: 40, amountCents: 124000, costCenters: [{ costCenterId: 11, amountCents: 124000 }] }] }
	const two = { proposalIds: [1, 2], source: null, parts: [{ accountId: 40, amountCents: 100000, costCenters: [] }, { accountId: 41, amountCents: 24000, costCenters: [] }] }
	it('Label mit Quelle', () => expect(proposalSuggestion(one).label).toBe('Aufteilung laut Vereinsverwaltung'))
	it('Label ohne Quelle', () => expect(proposalSuggestion(two).label).toBe('Aufteilung laut Andere App'))
	it('ein Teil: keine Aufteilung', () => {
		const s = proposalSuggestion(one)
		expect(s.splitParts).toBeNull()
		expect(s.accountId).toBe(40)
		expect(s.costCenters).toEqual([{ costCenterId: 11, amountCents: 124000 }])
		expect(s.proposalIds).toEqual([1])
	})
	// Der Chip sagt, wofür er steht: Text und Betrag jedes Vorschlags (Titel und Beschreibung für Screenreader).
	it('Details: Text und Betrag je Vorschlag', () => {
		const s = proposalSuggestion({ ...two, items: [{ description: 'Erwachsene', amountCents: 100000 }, { description: 'Jugend', amountCents: -2400 }] })
		expect(s.details).toEqual([`Erwachsene: ${formatMoney(1000)}`, `Jugend: ${formatMoney(-24)}`])
	})
	it('Stand geht mit', () => {
		const versions = { 1: '2027-01-15T08:00:00+00:00' }
		expect(proposalSuggestion({ ...one, proposalVersions: versions }).proposalVersions).toEqual(versions)
	})
	it('zwei Teile: Aufteilung', () => {
		const s = proposalSuggestion(two)
		expect(s.splitParts).toHaveLength(2)
		expect(s.splitParts[1]).toEqual({ accountId: 41, amountCents: 24000, costCenterId: null, costCenters: [] })
		expect(s.accountId).toBe(40)
	})
})

describe('proposalAllocations', () => {
	const values = { 11: { id: 11, dimensionId: 1, active: true }, 12: { id: 12, dimensionId: 1, active: true }, 13: { id: 13, dimensionId: 1, active: false } }
	const dims = { 1: { id: 1, active: true } }
	it('zwei aktive Kostenstellen', () => expect(proposalAllocations([{ costCenterId: 11, amountCents: 100000 }, { costCenterId: 12, amountCents: 24000 }], acc[40], values, dims)).toEqual([{ costCenterId: 11, amount: 1000 }, { costCenterId: 12, amount: 240 }]))
	it('inaktive faellt weg', () => expect(proposalAllocations([{ costCenterId: 11, amountCents: 100000 }, { costCenterId: 13, amountCents: 24000 }], acc[40], values, dims)).toEqual([{ costCenterId: 11, amount: 1000 }]))
	it('Konto ohne Kostenstellen', () => expect(proposalAllocations([{ costCenterId: 11, amountCents: 100000 }], acc[10], values, dims)).toBeUndefined())
	it('leer ist undefined', () => expect(proposalAllocations([], acc[40], values, dims)).toBeUndefined())
})

describe('proposalBookingForm', () => {
	const values = { 11: { id: 11, dimensionId: 1, active: true } }
	const dims = { 1: { id: 1, active: true } }
	it('Einnahme', () => expect(proposalBookingForm(p(1, 124000), acc, 10, values, dims)).toEqual({
		fields: { kind: 'income', amount: 1240, date: '2027-01-15', description: 'Beitrag', categoryId: 40, debitAccountId: 10, creditAccountId: 40 },
		accountMismatch: false,
	}))
	it('Ruecklastschrift auf Ertragskonto', () => {
		const r = proposalBookingForm(p(1, -3000), acc, 10, values, dims)
		expect(r.fields).toEqual({ kind: 'expense', amount: 30, date: '2027-01-15', description: 'Beitrag', debitAccountId: 40, creditAccountId: 10 })
		expect(r.fields).not.toHaveProperty('categoryId')
		expect(r.accountMismatch).toBe(true)
	})
	it('inaktives Konto', () => {
		const r = proposalBookingForm(p(1, 124000, { accountId: 49 }), acc, 10, values, dims)
		expect(r.fields).toEqual({ kind: 'income', amount: 1240, date: '2027-01-15', description: 'Beitrag' })
		expect(r.accountMismatch).toBe(false)
	})
	it('Kostenstelle', () => expect(proposalBookingForm(p(1, 124000, { costCenterId: 11 }), acc, 10, values, dims).fields.allocations).toEqual({ 40: [{ costCenterId: 11, amount: 1240 }] }))
	it('Kostenstelle unbrauchbar: keine allocations', () => expect(proposalBookingForm(p(1, 124000, { costCenterId: 99 }), acc, 10, values, dims).fields).not.toHaveProperty('allocations'))
})
