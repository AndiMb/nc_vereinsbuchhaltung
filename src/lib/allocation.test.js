import { describe, expect, it } from 'vitest'
import {
	allocatedCents,
	allocationBadges,
	allocationError,
	allocationErrorDimension,
	bookingLines,
	byDimension,
	carryingLines,
	defaultAllocation,
	dimensionOfEntry,
	firstAllocationError,
	firstRequiredGap,
	followAmount,
	isSingleFull,
	mergeDimension,
	openRemainderEuro,
	remainderEuro,
	requiredRemainder,
	syncAllocations,
	toPayload,
	withAllocations,
} from './allocation.js'

// Regeln fuer die Verteilung einer Buchungszeile auf Kostenstellen (Issue #7).
// Sie entscheiden, ob gespeichert werden darf und was das Backend bekommt.
// Ein falsch gerundeter Rest machte eine korrekte Verteilung unspeicherbar,
// eine verlorene Verteilung beim Kontowechsel fiele erst im Bericht auf.

const SEN = 3
const AJU = 5
const SOFE = 9

// Zwei Dimensionen: Kostenstellen (1) mit SEN/AJU, Kostenträger (2) mit SOFE.
const VALUES = {
	[SEN]: { dimensionId: 1, code: 'JUG', name: 'Jugend', active: true },
	[AJU]: { dimensionId: 1, code: 'AJU', name: 'Alte Jugend', active: true },
	[SOFE]: { dimensionId: 2, code: 'SOFE', name: 'Sommerfest 2026', active: true },
}
const DIMENSIONS = [
	{ id: 2, name: 'Kostenträger', singular: 'Kostenträger', sortOrder: 2, active: true },
	{ id: 1, name: 'Kostenstellen', singular: 'Kostenstelle', sortOrder: 1, active: true },
]

describe('allocatedCents / remainderEuro', () => {
	it('summiert in Cent', () => {
		// 33,33 + 33,33 + 33,34 ergibt in Gleitkomma nicht sauber 100
		const allocations = [{ costCenterId: 1, amount: 33.33 }, { costCenterId: 2, amount: 33.33 }, { costCenterId: 3, amount: 33.34 }]
		expect(allocatedCents(allocations)).toBe(10000)
		expect(remainderEuro(100, allocations)).toBe(0)
	})

	it('nennt den Rest bei Teilverteilung', () => {
		expect(remainderEuro(1000, [{ costCenterId: SEN, amount: 600 }])).toBe(400)
	})

	it('nennt einen negativen Rest bei Ueberverteilung', () => {
		expect(remainderEuro(1000, [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400.01 }])).toBe(-0.01)
	})

	it('kommt mit leeren und fehlenden Listen zurecht', () => {
		expect(allocatedCents([])).toBe(0)
		expect(allocatedCents(undefined)).toBe(0)
		expect(remainderEuro(50, undefined)).toBe(50)
	})
})

describe('allocationError', () => {
	it('laesst eine leere Liste zu', () => {
		expect(allocationError(1000, [], VALUES)).toBeNull()
		expect(allocationError(1000, undefined, VALUES)).toBeNull()
	})

	it('laesst die volle Verteilung zu', () => {
		expect(allocationError(1000, [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400 }], VALUES)).toBeNull()
	})

	it('laesst eine Teilverteilung zu', () => {
		expect(allocationError(1000, [{ costCenterId: SEN, amount: 600 }], VALUES)).toBeNull()
	})

	it('meldet exceeds bei Ueberverteilung', () => {
		expect(allocationError(1000, [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400.01 }], VALUES)).toBe('exceeds')
	})

	it('meldet duplicate bei doppelter Kostenstelle', () => {
		expect(allocationError(1000, [{ costCenterId: SEN, amount: 100 }, { costCenterId: SEN, amount: 100 }], VALUES)).toBe('duplicate')
	})

	it('meldet amount bei 0 oder negativem Betrag', () => {
		expect(allocationError(1000, [{ costCenterId: SEN, amount: 0 }], VALUES)).toBe('amount')
		expect(allocationError(1000, [{ costCenterId: SEN, amount: -5 }], VALUES)).toBe('amount')
		expect(allocationError(1000, [{ costCenterId: SEN, amount: null }], VALUES)).toBe('amount')
	})

	it('meldet missing bei Betrag ohne Kostenstelle', () => {
		expect(allocationError(1000, [{ costCenterId: null, amount: 100 }], VALUES)).toBe('missing')
	})

	// Issue #442: eine negative Zeile im Dialog „Umsatz aufteilen“ (Pfand, Gutschrift)
	it('laesst bei negativer Zeile negative Anteile zu', () => {
		expect(allocationError(-20, [{ costCenterId: SEN, amount: -20 }], VALUES)).toBeNull()
		expect(allocationError(-20, [{ costCenterId: SEN, amount: -12 }, { costCenterId: AJU, amount: -8 }], VALUES)).toBeNull()
	})

	it('meldet amount, wenn ein Anteil das Vorzeichen der Zeile nicht hat', () => {
		expect(allocationError(-20, [{ costCenterId: SEN, amount: 20 }], VALUES)).toBe('amount')
		expect(allocationError(-20, [{ costCenterId: SEN, amount: -25 }, { costCenterId: AJU, amount: 5 }], VALUES)).toBe('amount')
		expect(allocationErrorDimension(-20, [{ costCenterId: SEN, amount: 20 }], VALUES)).toBe(1)
		expect(allocationErrorDimension(-20, [{ costCenterId: SEN, amount: -20 }], VALUES)).toBeNull()
	})

	it('meldet exceeds, wenn eine negative Zeile ueberverteilt ist', () => {
		expect(allocationError(-20, [{ costCenterId: SEN, amount: -15 }, { costCenterId: AJU, amount: -5.01 }], VALUES)).toBe('exceeds')
	})

	it('uebergeht ganz leere Zeilen', () => {
		expect(allocationError(1000, [{ costCenterId: null, amount: null }, { costCenterId: SEN, amount: 100 }], VALUES)).toBeNull()
	})
})

describe('allocationError je Dimension', () => {
	it('erlaubt die volle Zuordnung in zwei Dimensionen', () => {
		expect(allocationError(100, [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }], VALUES)).toBeNull()
	})

	it('meldet exceeds, wenn eine Dimension überläuft', () => {
		expect(allocationError(100, [{ costCenterId: SEN, amount: 60 }, { costCenterId: AJU, amount: 60 }, { costCenterId: SOFE, amount: 100 }], VALUES)).toBe('exceeds')
	})

	it('wirft ohne valuesById', () => {
		expect(() => allocationError(100, [{ costCenterId: SEN, amount: 100 }])).toThrow(TypeError)
	})
})

describe('isSingleFull / followAmount', () => {
	it('erkennt die eine Kostenstelle ueber den ganzen Betrag', () => {
		expect(isSingleFull(1000, [{ costCenterId: SEN, amount: 1000 }])).toBe(true)
		expect(isSingleFull(1000, [{ costCenterId: SEN, amount: 600 }])).toBe(false)
		expect(isSingleFull(1000, [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400 }])).toBe(false)
		expect(isSingleFull(1000, [])).toBe(false)
	})

	it('zieht den Einzelbetrag mit', () => {
		expect(followAmount(1000, 1200, [{ costCenterId: SEN, amount: 1000 }], VALUES)).toEqual([{ costCenterId: SEN, amount: 1200 }])
	})

	it('laesst eine Mehrfachverteilung stehen', () => {
		const allocations = [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400 }]
		expect(followAmount(1000, 1200, allocations, VALUES)).toBe(allocations)
	})

	it('gibt bei unveraendertem Betrag dieselbe Liste zurueck', () => {
		// Eine neue Liste hiesse fuer den Dialog "geaendert" - und fuer den
		// Watcher dort eine Endlosschleife.
		const allocations = [{ costCenterId: SEN, amount: 1000 }]
		expect(followAmount(1000, 1000, allocations, VALUES)).toBe(allocations)
	})

	it('laesst eine Teilzuordnung stehen', () => {
		const allocations = [{ costCenterId: SEN, amount: 600 }]
		expect(followAmount(1000, 1200, allocations, VALUES)).toBe(allocations)
	})
})

describe('followAmount je Dimension', () => {
	it('zieht in jeder Dimension die eine volle Zuordnung mit', () => {
		expect(followAmount(100, 80, [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }], VALUES))
			.toEqual([{ costCenterId: SEN, amount: 80 }, { costCenterId: SOFE, amount: 80 }])
	})

	it('lässt eine Aufteilung in einer Dimension stehen und zieht die andere mit', () => {
		const result = followAmount(100, 80, [{ costCenterId: SEN, amount: 60 }, { costCenterId: AJU, amount: 40 }, { costCenterId: SOFE, amount: 100 }], VALUES)
		expect(result).toEqual([{ costCenterId: SEN, amount: 60 }, { costCenterId: AJU, amount: 40 }, { costCenterId: SOFE, amount: 80 }])
	})

	it('gibt bei unverändertem Betrag dieselbe Liste zurück', () => {
		const list = [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }]
		expect(followAmount(100, 100, list, VALUES)).toBe(list)
	})
})

describe('toPayload', () => {
	it('laesst leere Eintraege weg und rundet auf Cent', () => {
		expect(toPayload([
			{ costCenterId: SEN, amount: 600 },
			{ costCenterId: null, amount: null },
			{ costCenterId: AJU, amount: 0 },
			{ costCenterId: AJU, amount: 33.335 },
		])).toEqual([{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 33.34 }])
	})

	it('liefert fuer nichts eine leere Liste', () => {
		expect(toPayload(undefined)).toEqual([])
	})
})

describe('bookingLines', () => {
	it('einfache Ausgabe: Kategorie im Soll, Geldkonto im Haben', () => {
		expect(bookingLines({ kind: 'expense', categoryId: 5300, moneyAccountId: 1200, amount: 1000 }, 'simple')).toEqual([
			{ accountId: 5300, amount: 1000, side: 'debit' },
			{ accountId: 1200, amount: 1000, side: 'credit' },
		])
	})

	it('einfache Einnahme: Geldkonto im Soll, Kategorie im Haben', () => {
		expect(bookingLines({ kind: 'income', categoryId: 4000, moneyAccountId: 1200, amount: 50 }, 'simple')).toEqual([
			{ accountId: 1200, amount: 50, side: 'debit' },
			{ accountId: 4000, amount: 50, side: 'credit' },
		])
	})

	it('Experten-Modus nimmt Soll und Haben direkt', () => {
		expect(bookingLines({ debitAccountId: 5300, creditAccountId: 5400, amount: 20 }, 'expert')).toEqual([
			{ accountId: 5300, amount: 20, side: 'debit' },
			{ accountId: 5400, amount: 20, side: 'credit' },
		])
	})

	it('Aufteilung: feste Seite ueber den Gesamtbetrag, Gegenkonten mit Teilbetraegen', () => {
		const form = { kind: 'expense', moneyAccountId: 1200, amount: 500, splitMode: true, splitLines: [{ accountId: 5300, amount: 300 }, { accountId: 5400, amount: 200 }] }
		expect(bookingLines(form, 'simple')).toEqual([
			{ accountId: 1200, amount: 500, side: 'credit' },
			{ accountId: 5300, amount: 300, side: 'debit' },
			{ accountId: 5400, amount: 200, side: 'debit' },
		])
	})

	it('Aufteilung im Experten-Modus folgt splitSide', () => {
		const form = { debitAccountId: 1200, amount: 500, splitMode: true, splitSide: 'credit', splitLines: [{ accountId: 4000, amount: 500 }] }
		expect(bookingLines(form, 'expert')).toEqual([
			{ accountId: 1200, amount: 500, side: 'debit' },
			{ accountId: 4000, amount: 500, side: 'credit' },
		])
	})

	it('laesst Zeilen ohne Konto weg', () => {
		expect(bookingLines({ kind: 'expense', categoryId: null, moneyAccountId: 1200, amount: 10 }, 'simple')).toEqual([
			{ accountId: 1200, amount: 10, side: 'credit' },
		])
	})
})

describe('carryingLines', () => {
	const accountsById = { 5300: { type: 'expense' }, 4000: { type: 'income' }, 1200: { type: 'asset', isBank: true } }

	it('behaelt nur Ertrags- und Aufwandskonten', () => {
		const lines = [{ accountId: 5300, amount: 1, side: 'debit' }, { accountId: 1200, amount: 1, side: 'credit' }, { accountId: 4000, amount: 1, side: 'credit' }]
		expect(carryingLines(lines, accountsById).map((l) => l.accountId)).toEqual([5300, 4000])
	})

	it('uebergeht unbekannte Konten', () => {
		expect(carryingLines([{ accountId: 9999, amount: 1, side: 'debit' }], accountsById)).toEqual([])
	})
})

describe('syncAllocations', () => {
	const split = [{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400 }]

	it('laesst alles stehen, wenn sich nichts aendert', () => {
		const allocations = { 5300: split }
		const lines = [{ accountId: 5300, amount: 1000 }]
		expect(syncAllocations(lines, lines, allocations, VALUES)).toBe(allocations)
	})

	it('laesst die eine Kostenstelle ueber den ganzen Betrag stehen, wenn sich nichts aendert', () => {
		// Der Fall nach dem Auswaehlen im einfachen Feld: gleiche Zeile, gleicher
		// Betrag. Kaeme hier ein neues Objekt zurueck, schriebe der Dialog es ins
		// Formular, der Watcher liefe erneut - ohne Ende.
		const allocations = { 5300: [{ costCenterId: SEN, amount: 1000 }] }
		const lines = [{ accountId: 5300, amount: 1000 }]
		expect(syncAllocations(lines, [{ accountId: 5300, amount: 1000 }], allocations, VALUES)).toBe(allocations)
	})

	it('kommt nach einer Aenderung zur Ruhe', () => {
		// Zweimal hintereinander angewendet aendert der zweite Lauf nichts mehr.
		const prev = [{ accountId: 5300, amount: 1000 }]
		const next = [{ accountId: 5300, amount: 1200 }]
		const once = syncAllocations(prev, next, { 5300: [{ costCenterId: SEN, amount: 1000 }] }, VALUES)
		expect(syncAllocations(next, next, once, VALUES)).toBe(once)
	})

	it('nimmt die Verteilung beim Kontowechsel mit', () => {
		const next = syncAllocations([{ accountId: 5300, amount: 1000 }], [{ accountId: 5400, amount: 1000 }], { 5300: split }, VALUES)
		expect(next).toEqual({ 5400: split })
	})

	it('verwirft die Verteilung, wenn die Zeile keine Kostenstelle mehr traegt', () => {
		// Konto auf ein Bankkonto geaendert: die Zeile faellt aus den tragenden Zeilen
		expect(syncAllocations([{ accountId: 5300, amount: 1000 }], [], { 5300: split }, VALUES)).toEqual({})
	})

	it('zieht die Einzel-Kostenstelle bei geaendertem Betrag mit', () => {
		const next = syncAllocations([{ accountId: 5300, amount: 1000 }], [{ accountId: 5300, amount: 1200 }], { 5300: [{ costCenterId: SEN, amount: 1000 }] }, VALUES)
		expect(next).toEqual({ 5300: [{ costCenterId: SEN, amount: 1200 }] })
	})

	it('laesst die Mehrfachverteilung bei geaendertem Betrag stehen', () => {
		const allocations = { 5300: split }
		expect(syncAllocations([{ accountId: 5300, amount: 1000 }], [{ accountId: 5300, amount: 900 }], allocations, VALUES)).toBe(allocations)
	})

	it('raet nicht, wenn zwei Konten gleichzeitig wechseln', () => {
		const prev = [{ accountId: 5300, amount: 300 }, { accountId: 5400, amount: 200 }]
		const next = [{ accountId: 5500, amount: 300 }, { accountId: 5600, amount: 200 }]
		expect(syncAllocations(prev, next, { 5300: split }, VALUES)).toEqual({})
	})

	it('behaelt die Verteilung einer Zeile, wenn eine andere dazukommt', () => {
		const allocations = { 5300: split }
		expect(syncAllocations([{ accountId: 5300, amount: 1000 }], [{ accountId: 5300, amount: 1000 }, { accountId: 5400, amount: 50 }], allocations, VALUES)).toBe(allocations)
	})
})

describe('syncAllocations mit zwei Dimensionen', () => {
	const full = [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }]

	it('zieht bei geändertem Betrag beide Dimensionen mit', () => {
		const next = syncAllocations([{ accountId: 5300, amount: 100 }], [{ accountId: 5300, amount: 80 }], { 5300: full }, VALUES)
		expect(next).toEqual({ 5300: [{ costCenterId: SEN, amount: 80 }, { costCenterId: SOFE, amount: 80 }] })
	})

	it('nimmt beim Kontowechsel beide Dimensionen mit', () => {
		const next = syncAllocations([{ accountId: 5300, amount: 100 }], [{ accountId: 5400, amount: 100 }], { 5300: full }, VALUES)
		expect(next).toEqual({ 5400: full })
	})
})

describe('firstAllocationError', () => {
	it('findet den Fehler der betroffenen Zeile', () => {
		const lines = [{ accountId: 5300, amount: 300 }, { accountId: 5400, amount: 200 }]
		expect(firstAllocationError(lines, { 5400: [{ costCenterId: SEN, amount: 200.01 }] }, VALUES)).toEqual({ accountId: 5400, error: 'exceeds' })
	})

	it('liefert null ohne Fehler', () => {
		expect(firstAllocationError([{ accountId: 5300, amount: 300 }], { 5300: [{ costCenterId: SEN, amount: 300 }] }, VALUES)).toBeNull()
		expect(firstAllocationError([{ accountId: 5300, amount: 300 }], {}, VALUES)).toBeNull()
	})
})

describe('withAllocations', () => {
	it('haengt jeder Zeile ihre Verteilung an, nicht tragenden eine leere', () => {
		const payloadLines = [{ accountId: 5300, debit: 1000, credit: 0 }, { accountId: 1200, debit: 0, credit: 1000 }]
		expect(withAllocations(payloadLines, { 5300: [{ costCenterId: SEN, amount: 600 }], 1200: [{ costCenterId: AJU, amount: 1 }] }, [5300])).toEqual([
			{ accountId: 5300, debit: 1000, credit: 0, allocations: [{ costCenterId: SEN, amount: 600 }] },
			{ accountId: 1200, debit: 0, credit: 1000, allocations: [] },
		])
	})
})

describe('allocationBadges', () => {
	const one = [{ id: 1, name: 'Kostenstellen', singular: 'Kostenstelle', sortOrder: 1, active: true }]

	it('nennt bei einer Dimension das eine Kürzel', () => {
		expect(allocationBadges([{ costCenterId: SEN, amount: 1000 }], VALUES, one)).toEqual([
			{ dimensionId: 1, text: 'JUG', title: expect.stringContaining('Kostenstelle: Jugend') },
		])
	})

	it('kürzt mehrere ab', () => {
		const badges = allocationBadges([{ costCenterId: SEN, amount: 600 }, { costCenterId: AJU, amount: 400 }], VALUES, one)
		expect(badges).toHaveLength(1)
		expect(badges[0].text).toBe('JUG +1')
		expect(badges[0].title).toContain('Kostenstelle: Jugend')
		expect(badges[0].title).toContain(' · Kostenstelle: Alte Jugend')
	})

	it('ist leer ohne Verteilung', () => {
		expect(allocationBadges([], VALUES, one)).toEqual([])
		expect(allocationBadges(undefined, VALUES, one)).toEqual([])
	})

	it('liefert je Dimension einen Eintrag in sortOrder', () => {
		const badges = allocationBadges([{ costCenterId: SOFE, amount: 100 }, { costCenterId: SEN, amount: 100 }], VALUES, DIMENSIONS)
		expect(badges.map((b) => b.dimensionId)).toEqual([1, 2])
		expect(badges.map((b) => b.text)).toEqual(['JUG', 'SOFE'])
		expect(badges[1].title).toContain('Kostenträger: Sommerfest 2026')
	})

	it('lässt Dimensionen ohne Zuordnung weg', () => {
		const badges = allocationBadges([{ costCenterId: SOFE, amount: 100 }], VALUES, DIMENSIONS)
		expect(badges.map((b) => b.dimensionId)).toEqual([2])
	})

	it('fällt bei unbekannter Kostenstelle auf die Nummer zurück', () => {
		const badges = allocationBadges([{ costCenterId: 99, amount: 1 }], VALUES, one)
		expect(badges).toHaveLength(1)
		expect(badges[0].text).toBe('#99')
	})
})

describe('byDimension / mergeDimension', () => {
	it('gruppiert die Verteilung nach Dimension', () => {
		const grouped = byDimension([{ costCenterId: SEN, amount: 60 }, { costCenterId: SOFE, amount: 100 }, { costCenterId: AJU, amount: 40 }], VALUES)
		expect(grouped[1]).toEqual([{ costCenterId: SEN, amount: 60 }, { costCenterId: AJU, amount: 40 }])
		expect(grouped[2]).toEqual([{ costCenterId: SOFE, amount: 100 }])
	})

	it('legt Einträge ohne bekannten Wert unter Schlüssel 0 ab', () => {
		const grouped = byDimension([{ costCenterId: null, amount: null }, { costCenterId: 99, amount: 1 }], VALUES)
		expect(grouped[0]).toHaveLength(2)
	})

	it('ersetzt nur die Einträge der einen Dimension', () => {
		const merged = mergeDimension([{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }], 1, [{ costCenterId: AJU, amount: 100 }], VALUES)
		expect(merged).toHaveLength(2)
		expect(merged).toContainEqual({ costCenterId: AJU, amount: 100, dimensionId: 1 })
		expect(merged).toContainEqual({ costCenterId: SOFE, amount: 100 })
		expect(merged).not.toContainEqual({ costCenterId: SEN, amount: 100 })
	})

	it('lässt die übrigen Einträge in ihrer Reihenfolge', () => {
		const merged = mergeDimension([{ costCenterId: SOFE, amount: 1 }, { costCenterId: SEN, amount: 2 }, { costCenterId: 7, amount: 3 }], 1, [], { ...VALUES, 7: { dimensionId: 2 } })
		expect(merged.map((a) => a.costCenterId)).toEqual([SOFE, 7])
	})

	it('leert eine Dimension mit leerem Ausschnitt', () => {
		expect(mergeDimension([{ costCenterId: SOFE, amount: 100 }], 2, [], VALUES)).toEqual([])
	})
})

describe('leere Zeilen behalten ihre Dimension', () => {
	const blank = { costCenterId: null, amount: null }

	it('dimensionOfEntry: Wert vor Markierung vor 0', () => {
		expect(dimensionOfEntry({ costCenterId: SOFE, dimensionId: 1 }, VALUES)).toBe(2)
		expect(dimensionOfEntry({ costCenterId: null, dimensionId: 2 }, VALUES)).toBe(2)
		expect(dimensionOfEntry({ costCenterId: 99, dimensionId: 2 }, VALUES)).toBe(2)
		expect(dimensionOfEntry({ costCenterId: null }, VALUES)).toBe(0)
	})

	it('eine über mergeDimension hinzugefügte leere Zeile liegt wieder in ihrer Dimension', () => {
		const list = [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 100 }]
		const result = mergeDimension(list, 1, [...byDimension(list, VALUES)[1], blank], VALUES)
		const grouped = byDimension(result, VALUES)
		expect(grouped[1]).toHaveLength(2)
		expect(grouped[0]).toBeUndefined()
		expect(grouped[2]).toEqual([{ costCenterId: SOFE, amount: 100 }])
	})

	it('wiederholtes Zusammenführen häuft keine Zeilen an', () => {
		let list = [{ costCenterId: SOFE, amount: 100 }]
		list = mergeDimension(list, 1, [blank], VALUES)
		list = mergeDimension(list, 1, byDimension(list, VALUES)[1], VALUES)
		list = mergeDimension(list, 1, byDimension(list, VALUES)[1], VALUES)
		expect(list).toHaveLength(2)
	})

	it('behält die Objekte, die schon die richtige Markierung tragen, und die anderer Dimensionen', () => {
		const other = { costCenterId: SOFE, amount: 100 }
		const first = mergeDimension([other], 1, [blank], VALUES)
		const again = mergeDimension(first, 1, byDimension(first, VALUES)[1], VALUES)
		expect(again[0]).toBe(other)
		expect(again[1]).toBe(first[1])
	})

	it('eine halb ausgefüllte Zeile erscheint in ihrer Dimension und meldet missing', () => {
		const list = mergeDimension([], 2, [{ costCenterId: null, amount: 50 }], VALUES)
		expect(byDimension(list, VALUES)[2]).toHaveLength(1)
		expect(allocationError(100, list, VALUES)).toBe('missing')
	})

	it('der Wert schlägt die Markierung', () => {
		const list = [{ costCenterId: SOFE, amount: 100, dimensionId: 1 }]
		expect(byDimension(list, VALUES)[2]).toHaveLength(1)
		expect(byDimension(list, VALUES)[1]).toBeUndefined()
	})

	it('toPayload lässt die Markierung weg', () => {
		expect(toPayload([{ costCenterId: SEN, amount: 5, dimensionId: 1 }, { ...blank, dimensionId: 1 }])).toEqual([{ costCenterId: SEN, amount: 5 }])
		expect(Object.keys(toPayload([{ costCenterId: SEN, amount: 5, dimensionId: 1 }])[0])).toEqual(['costCenterId', 'amount'])
	})

	it('followAmount: leere Zeile neben der vollen Zuordnung verhindert das Mitziehen wie bisher', () => {
		// Gleiche Regel wie zuvor: "genau ein Eintrag" - eine zweite (leere) Zeile
		// in derselben Dimension macht aus der Zuordnung keine einzelne.
		const list = [{ costCenterId: SEN, amount: 100, dimensionId: 1 }, { ...blank, dimensionId: 1 }, { costCenterId: SOFE, amount: 100 }]
		const result = followAmount(100, 80, list, VALUES)
		expect(result.map((a) => a.amount)).toEqual([100, null, 80])
		const same = followAmount(100, 100, list, VALUES)
		expect(same).toBe(list)
		const untouched = [{ costCenterId: SEN, amount: 100, dimensionId: 1 }, { ...blank, dimensionId: 1 }]
		expect(followAmount(100, 80, untouched, VALUES)).toBe(untouched)
	})

	it('allocationError nutzt für unbekannte, markierte Werte die Markierung', () => {
		const list = [{ costCenterId: 77, amount: 60, dimensionId: 2 }, { costCenterId: 78, amount: 60, dimensionId: 2 }]
		expect(allocationError(100, list, VALUES)).toBe('exceeds')
		const split = [{ costCenterId: 77, amount: 60, dimensionId: 2 }, { costCenterId: 78, amount: 60, dimensionId: 1 }]
		expect(allocationError(100, split, VALUES)).toBeNull()
	})

	it('allocationBadges überspringt leere Zeilen', () => {
		expect(allocationBadges([{ ...blank, dimensionId: 1 }], VALUES, DIMENSIONS)).toEqual([])
	})
})

describe('defaultAllocation', () => {
	// Vorgabe-Kostenstelle einer Importregel (Issue #331) beim Uebernehmen eines
	// Vorschlags: der ganze Betrag - oder gar nichts, wenn die Vorgabe nicht
	// anwendbar ist. Der Umsatz wird dann trotzdem zugeordnet.
	const byId = { [SEN]: { id: SEN, dimensionId: 1, active: true }, [AJU]: { id: AJU, dimensionId: 1, active: false }, [SOFE]: { id: SOFE, dimensionId: 2, active: true } }
	const dims = { 1: { active: true }, 2: { active: true } }

	it('liefert die volle Zuordnung', () => {
		expect(defaultAllocation(SEN, 120, { type: 'expense' }, byId, dims)).toEqual([{ costCenterId: SEN, amount: 120 }])
	})

	it('liefert undefined bei inaktiver Kostenstelle', () => {
		expect(defaultAllocation(AJU, 120, { type: 'expense' }, byId, dims)).toBeUndefined()
	})

	it('liefert undefined bei unbekannter Kostenstelle', () => {
		expect(defaultAllocation(77, 120, { type: 'expense' }, byId, dims)).toBeUndefined()
	})

	it('liefert undefined bei einem Konto, das keine traegt', () => {
		expect(defaultAllocation(SEN, 120, { type: 'asset', isBank: true }, byId, dims)).toBeUndefined()
		expect(defaultAllocation(SEN, 120, undefined, byId, dims)).toBeUndefined()
	})

	it('liefert undefined bei inaktiver Dimension', () => {
		expect(defaultAllocation(SOFE, 100, { type: 'expense' }, byId, { ...dims, 2: { active: false } })).toBeUndefined()
	})

	it('liefert undefined, wenn die Dimension fehlt', () => {
		expect(defaultAllocation(SOFE, 100, { type: 'expense' }, byId, { 1: { active: true } })).toBeUndefined()
	})

	it('liefert undefined ohne Vorgabe', () => {
		expect(defaultAllocation(null, 120, { type: 'income' }, byId, dims)).toBeUndefined()
	})

	it('wendet die Vorgabe ohne geladene Dimensionen an wie vor Issue #354', () => {
		// /dimensions noch unterwegs oder gescheitert: die Kostenstelle der Regel
		// darf beim Uebernehmen nicht still verloren gehen.
		expect(defaultAllocation(SEN, 120, { type: 'expense' }, byId, {})).toEqual([{ costCenterId: SEN, amount: 120 }])
		expect(defaultAllocation(SEN, 120, { type: 'expense' }, byId, undefined)).toEqual([{ costCenterId: SEN, amount: 120 }])
	})

	it('prueft ohne geladene Dimensionen weiter Wert und Konto', () => {
		expect(defaultAllocation(AJU, 120, { type: 'expense' }, byId, {})).toBeUndefined()
		expect(defaultAllocation(SEN, 120, { type: 'asset' }, byId, {})).toBeUndefined()
	})

	it('liefert undefined ohne Betrag', () => {
		expect(defaultAllocation(SEN, 0, { type: 'income' }, byId, dims)).toBeUndefined()
	})
})

describe('allocationErrorDimension', () => {
	// Welche Dimension die Fehlermeldung beim Speichern nennen soll (Issue #354).
	it('nennt die Dimension, die zu viel verteilt', () => {
		expect(allocationErrorDimension(100, [{ costCenterId: SEN, amount: 100 }, { costCenterId: SOFE, amount: 120 }], VALUES)).toBe(2)
	})

	it('nennt die Dimension des Eintrags ohne Betrag oder doppelt', () => {
		expect(allocationErrorDimension(100, [{ costCenterId: SOFE, amount: 0 }], VALUES)).toBe(2)
		expect(allocationErrorDimension(100, [{ costCenterId: SEN, amount: 10 }, { costCenterId: SEN, amount: 10 }], VALUES)).toBe(1)
	})

	it('nennt bei fehlendem Wert die Dimension der markierten Zeile', () => {
		expect(allocationErrorDimension(100, [{ costCenterId: null, amount: 10, dimensionId: 2 }], VALUES)).toBe(2)
	})

	it('liefert null ohne Fehler oder ohne erkennbare Dimension', () => {
		expect(allocationErrorDimension(100, [{ costCenterId: SEN, amount: 100 }], VALUES)).toBeNull()
		expect(allocationErrorDimension(100, [{ costCenterId: null, amount: 10 }], VALUES)).toBeNull()
	})
})

describe('requiredRemainder', () => {
	// Kennzeichen "Kostenstelle verpflichtend" am Konto (Issue #334): eine
	// Erinnerung mit dem noch offenen Betrag, keine Sperre.
	const required = { type: 'expense', costCenterRequired: true }

	it('nennt den ganzen Betrag bei Pflichtkonto ohne Zuordnung', () => {
		expect(requiredRemainder(1000, [], required)).toBe(1000)
		expect(requiredRemainder(1000, undefined, required)).toBe(1000)
	})

	it('nennt den Rest bei Teilzuordnung', () => {
		expect(requiredRemainder(1000, [{ costCenterId: SEN, amount: 600 }], required)).toBe(400)
	})

	it('ist 0 bei voller Zuordnung', () => {
		expect(requiredRemainder(100, [{ costCenterId: 1, amount: 33.33 }, { costCenterId: 2, amount: 33.33 }, { costCenterId: 3, amount: 33.34 }], required)).toBe(0)
	})

	it('ist 0 ohne Kennzeichen', () => {
		expect(requiredRemainder(1000, [], { type: 'expense', costCenterRequired: false })).toBe(0)
	})

	it('ist 0 bei unbekanntem Konto', () => {
		expect(requiredRemainder(1000, [], undefined)).toBe(0)
	})

	it('ist 0 ohne Betrag', () => {
		expect(requiredRemainder(0, [], required)).toBe(0)
	})

	it('ist 0 bei Ueberverteilung', () => {
		// Das meldet allocationError; eine zweite, widerspruechliche Meldung waere nur Laerm.
		expect(requiredRemainder(1000, [{ costCenterId: SEN, amount: 1200 }], required)).toBe(0)
	})
})

// Pflichtangaben als Sperre (Issue #429): Konto 10 verlangt Dimension 1,
// Konto 11 die Dimensionen 1 und 2. Werte 100/101 gehoeren zu Dimension 1,
// 200 zu Dimension 2.
describe('openRemainderEuro', () => {
	it('ist bei positiver Zeile der Rest', () => {
		expect(openRemainderEuro(100, [{ costCenterId: SEN, amount: 30 }])).toBe(70)
	})
	it('zeigt bei negativer Zeile den offenen Betrag positiv, Ueberverteilung negativ', () => {
		expect(openRemainderEuro(-20, [{ costCenterId: SEN, amount: -5 }])).toBe(15)
		expect(openRemainderEuro(-20, [{ costCenterId: SEN, amount: -25 }])).toBe(-5)
	})
})

describe('Negative Zeilen (Issue #442)', () => {
	const required = { type: 'expense', costCenterRequired: true }
	it('requiredRemainder zaehlt den offenen Betrag einer negativen Zeile', () => {
		expect(requiredRemainder(-20, [], required)).toBe(20)
		expect(requiredRemainder(-20, [{ costCenterId: SEN, amount: -15 }], required)).toBe(5)
		expect(requiredRemainder(-20, [{ costCenterId: SEN, amount: -20 }], required)).toBe(0)
	})
	it('toPayload behaelt negative Anteile', () => {
		expect(toPayload([{ costCenterId: SEN, amount: -20 }, { costCenterId: AJU, amount: 0 }])).toEqual([{ costCenterId: SEN, amount: -20 }])
	})
})

describe('firstRequiredGap', () => {
	const values = { 100: { id: 100, dimensionId: 1 }, 101: { id: 101, dimensionId: 1 }, 200: { id: 200, dimensionId: 2 } }
	const requiredIdsOf = (accountId) => ({ 10: [1], 11: [1, 2] })[accountId] || []
	const gap = (lines) => firstRequiredGap(lines, values, requiredIdsOf)

	it('volle Abdeckung ist keine Luecke', () => {
		expect(gap([{ accountId: 10, amount: 100, allocations: [{ costCenterId: 100, amount: 40 }, { costCenterId: 101, amount: 60 }] }])).toBeNull()
	})
	it('ohne Verteilung fehlt der ganze Betrag', () => {
		expect(gap([{ accountId: 10, amount: 100 }])).toEqual({ accountId: 10, dimensionId: 1, missing: 100 })
	})
	it('teilweise Verteilung nennt den Rest', () => {
		expect(gap([{ accountId: 10, amount: 100, allocations: [{ costCenterId: 100, amount: 30 }] }])).toEqual({ accountId: 10, dimensionId: 1, missing: 70 })
	})
	it('die zweite Pflicht-Dimension fehlt', () => {
		expect(gap([{ accountId: 11, amount: 50, allocations: [{ costCenterId: 100, amount: 50 }] }])).toEqual({ accountId: 11, dimensionId: 2, missing: 50 })
	})
	it('Werte einer anderen Dimension zaehlen nicht', () => {
		expect(gap([{ accountId: 10, amount: 50, allocations: [{ costCenterId: 200, amount: 50 }] }])).toEqual({ accountId: 10, dimensionId: 1, missing: 50 })
	})
	it('Konto ohne Pflicht und Nullbetrag werden uebergangen', () => {
		expect(gap([{ accountId: 99, amount: 50 }, { accountId: 10, amount: 0 }])).toBeNull()
	})
	it('rechnet in Cent', () => {
		expect(gap([{ accountId: 10, amount: 0.3, allocations: [{ costCenterId: 100, amount: 0.1 }, { costCenterId: 101, amount: 0.2 }] }])).toBeNull()
	})
	it('negative Zeile: fehlender Betrag ohne Vorzeichen, volle Abdeckung keine Luecke', () => {
		expect(gap([{ accountId: 10, amount: -20 }])).toEqual({ accountId: 10, dimensionId: 1, missing: 20 })
		expect(gap([{ accountId: 10, amount: -20, allocations: [{ costCenterId: 100, amount: -20 }] }])).toBeNull()
	})
	it('unbekannte Standarddimension (null) zaehlt jeden Wert', () => {
		expect(firstRequiredGap([{ accountId: 10, amount: 50, allocations: [{ costCenterId: 200, amount: 50 }] }], values, () => [null])).toBeNull()
	})
})
