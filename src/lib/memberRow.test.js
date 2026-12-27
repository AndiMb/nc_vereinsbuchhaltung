import { describe, expect, it, vi } from 'vitest'
import { assignmentStatusLabel, assignmentStatusTone, buildMemberRow, isLiveAssignment, isWithdrawnAssignment, nextDueDates } from './memberRow.js'

// Zeilenaufbau der Mitgliederliste: Mandat und Zuweisung in die gemeinsame
// Anzeigeform, die nächste Fälligkeit aus den Forderungen. Die Datenformen
// unterscheiden sich von der Anzeige (Monatsbetrag × Turnus statt Betrag je
// Periode), genau dort liegen die Fälle.

const TODAY = '2026-09-20'
const MEMBER = { id: 1, displayName: 'Petra Aufnahme', email: 'petra@example.org' }

function build(over = {}) {
	return buildMemberRow(MEMBER, { mandates: [], assignments: [], today: TODAY, ...over })
}

function mandate(over = {}) {
	return { id: 10, memberId: 1, iban: 'DE02120300000000202051', mandateReference: 'M-1', status: 'aktiv', ...over }
}

function assignment(over = {}) {
	return {
		id: 20,
		memberId: 1,
		groupId: 3,
		intervalMonths: 12,
		monthlyAmountCents: 1000,
		paymentMethod: 'direct_debit',
		validFrom: '2026-01-01',
		validTo: null,
		active: true,
		...over,
	}
}

function claim(over = {}) {
	return { id: 30, memberId: 1, state: 'offen', dueDate: '2026-10-01', deferred: false, deferredUntil: null, ...over }
}

describe('buildMemberRow – Mandat', () => {
	it('ohne jedes Mandat: kein Mandat', () => {
		expect(build().mandate).toBeNull()
	})

	it('zeigt ein aktives Mandat ohne Marke', () => {
		const row = build({ mandates: [mandate()] })
		expect(row.mandate).toMatchObject({ iban: 'DE02120300000000202051', mandateReference: 'M-1', statusTag: null })
	})

	it('markiert Entwurf und ausgesetztes Mandat', () => {
		expect(build({ mandates: [mandate({ status: 'entwurf' })] }).mandate.statusTag).toBe('Entwurf')
		expect(build({ mandates: [mandate({ status: 'ausgesetzt' })] }).mandate.statusTag).toBe('ausgesetzt')
	})

	it('bevorzugt unter mehreren lebenden das aktive', () => {
		const row = build({ mandates: [mandate({ id: 1, status: 'ausgesetzt', iban: 'A' }), mandate({ id: 2, status: 'aktiv', iban: 'B' })] })
		expect(row.mandate.iban).toBe('B')
	})

	it('ignoriert erloschene Mandate und Mandate anderer Mitglieder', () => {
		const row = build({ mandates: [mandate({ status: 'erloschen' }), mandate({ memberId: 2 })] })
		expect(row.mandate).toBeNull()
	})
})

describe('buildMemberRow – Beitrag', () => {
	it('ohne jede Zuweisung: kein Beitrag', () => {
		expect(build().fee).toBeNull()
	})

	it('rechnet die Zuweisung auf Betrag je Periode um (Monatsbetrag × Turnus)', () => {
		const row = build({ assignments: [assignment({ intervalMonths: 3, monthlyAmountCents: 1050 })] })
		expect(row.fee).toMatchObject({
			amount: 31.5,
			frequencyLabel: 'vierteljährlich',
			active: true,
			statusLabel: 'aktiv',
			needsMandate: true,
		})
	})

	it('zeigt bei einem Jahresbetrag den Jahresbetrag, nicht 12 × den gerundeten Monatswert (Issue #270)', () => {
		const row = build({ assignments: [assignment({ intervalMonths: 12, monthlyAmountCents: 417, annualAmountCents: 5000 })] })
		expect(row.fee).toMatchObject({ amount: 50, frequencyLabel: 'jährlich', free: false })
	})

	it('schreibt ungewöhnliche Turnusse aus', () => {
		const row = build({ assignments: [assignment({ intervalMonths: 2 })] })
		expect(row.fee.frequencyLabel).toBe('alle 2 Monate')
	})

	it('beitragsfrei (0 €): kein Mandat nötig, keine Auffälligkeit', () => {
		const fee = build({ assignments: [assignment({ monthlyAmountCents: 0 })] }).fee
		expect(fee).toMatchObject({ free: true, amount: 0, needsMandate: false })
		expect(build({ assignments: [assignment({ monthlyAmountCents: 1000 })] }).fee.free).toBe(false)
	})

	it('Überweisung braucht kein Mandat', () => {
		expect(build({ assignments: [assignment({ paymentMethod: 'ueberweisung' })] }).fee.needsMandate).toBe(false)
	})

	it('mehrere aktive Zuweisungen: früheste wird gezeigt, weitere gezählt', () => {
		const row = build({
			assignments: [
				assignment({ id: 2, validFrom: '2026-05-01', monthlyAmountCents: 500, intervalMonths: 1 }),
				assignment({ id: 1, validFrom: '2026-01-01', monthlyAmountCents: 1000, intervalMonths: 12 }),
			],
		})
		expect(row.fee.amount).toBe(120)
		expect(row.moreFees).toBe(1)
	})

	it('ignoriert Zuweisungen anderer Mitglieder', () => {
		expect(build({ assignments: [assignment({ memberId: 2 })] }).fee).toBeNull()
	})

	it('eine beendete Zuweisung bleibt sichtbar', () => {
		const row = build({ assignments: [assignment({ active: false, validTo: '2026-06-30' })] })
		expect(row.fee.statusLabel).toBe('beendet 30.06.2026')
	})

	it('eine künftige Zuweisung zeigt ihr Startdatum', () => {
		const row = build({ assignments: [assignment({ active: false, validFrom: '2026-12-01' })] })
		expect(row.fee.statusLabel).toBe('ab 01.12.2026')
	})

	it('unter mehreren nicht-aktiven wird die jüngste gezeigt', () => {
		const row = build({
			assignments: [
				assignment({ id: 1, active: false, validFrom: '2024-01-01', validTo: '2024-12-31' }),
				assignment({ id: 2, active: false, validFrom: '2025-01-01', validTo: '2025-12-31' }),
			],
		})
		expect(row.fee.statusLabel).toBe('beendet 31.12.2025')
	})
})

describe('nextDueDates', () => {
	it('liefert je Mitglied das früheste Datum unter den fälligen Forderungen', () => {
		const dates = nextDueDates([
			claim({ id: 1, dueDate: '2026-12-01' }),
			claim({ id: 2, dueDate: '2026-10-01' }),
			claim({ id: 3, memberId: 2, dueDate: '2026-11-15' }),
		])
		expect(dates.get(1)).toBe('2026-10-01')
		expect(dates.get(2)).toBe('2026-11-15')
		expect(dates.has(3)).toBe(false)
	})

	it('zählt offene, im Einzug befindliche und zurückgegebene Forderungen', () => {
		for (const state of ['offen', 'im_einzug', 'zurueckgegeben']) {
			expect(nextDueDates([claim({ state })]).get(1)).toBe('2026-10-01')
		}
	})

	it('übergeht eingezogene, erledigte und stornierte Forderungen', () => {
		for (const state of ['eingezogen', 'erledigt', 'storniert']) {
			expect(nextDueDates([claim({ state })]).size).toBe(0)
		}
	})

	it('eine laufende Stundung verschiebt die Fälligkeit auf ihr Ende', () => {
		const dates = nextDueDates([
			claim({ id: 1, dueDate: '2026-09-01', deferred: true, deferredUntil: '2026-11-30' }),
			claim({ id: 2, dueDate: '2026-12-01' }),
		])
		expect(dates.get(1)).toBe('2026-11-30')
	})

	it('übergeht Forderungen ohne Fälligkeitsdatum', () => {
		expect(nextDueDates([claim({ dueDate: null })]).size).toBe(0)
	})

	it('ohne Forderungen ist die Zuordnung leer', () => {
		expect(nextDueDates([]).size).toBe(0)
	})
})

describe('buildMemberRow – Pause und Ermäßigung', () => {
	it('eine laufende Pause ersetzt den Zustand „aktiv“, eine geplante nicht', () => {
		const assignments = [{ id: 1, memberId: MEMBER.id, groupId: 1, monthlyAmountCents: 1000, intervalMonths: 1, paymentMethod: 'ueberweisung', validFrom: '2020-01-01', validTo: null, active: true }]
		expect(build({ assignments, pause: { startMonth: '2020-01', endMonth: null } }).fee.statusLabel).toBe('pausiert')
		expect(build({ assignments, pause: { startMonth: '2099-01', endMonth: null } }).fee.statusLabel).toBe('aktiv')
	})

	it('eine Pause überdeckt weder einen künftigen noch einen beendeten Beitrag', () => {
		const pause = { startMonth: '2020-01', endMonth: null }
		const ended = { active: false, validFrom: '2020-01-01', validTo: '2025-12-31' }
		expect(assignmentStatusLabel(ended, TODAY, pause)).toBe('beendet 31.12.2025')
		expect(assignmentStatusTone(ended, TODAY, pause)).toBe('muted')
	})

	it('ein eingereichter Nachweis fällt auf', () => {
		expect(build({ reductions: [{ state: 'pruefen' }] }).reviewLabel).toBe('Nachweis prüfen')
		expect(build({ reductions: [{ state: 'beantragt' }] }).reviewLabel).toBe('Ermäßigung beantragt')
		expect(build({ reductions: [{ state: 'anerkannt' }] }).reviewLabel).toBeNull()
	})
})

describe('buildMemberRow – nächste Fälligkeit', () => {
	it('übernimmt das Datum des Mitglieds aus der Zuordnung', () => {
		const row = build({ nextDueDates: new Map([[1, '2026-10-01'], [2, '2026-11-01']]) })
		expect(row.nextDueDate).toBe('2026-10-01')
	})

	it('bleibt leer, wenn zum Mitglied keine fällige Forderung bekannt ist – auch ohne Zuordnung', () => {
		expect(build({ nextDueDates: new Map([[2, '2026-11-01']]) }).nextDueDate).toBeNull()
		expect(build().nextDueDate).toBeNull()
	})
})

describe('Zustandston der Zuweisung', () => {
	it('laufend ist grün, künftig blau, beendet gedämpft – das Wort steht immer daneben', () => {
		expect(assignmentStatusTone(assignment(), TODAY)).toBe('success')
		expect(assignmentStatusTone(assignment({ active: false, validFrom: '2026-10-01' }), TODAY)).toBe('info')
		expect(assignmentStatusTone(assignment({ active: false, validTo: '2026-06-30' }), TODAY)).toBe('muted')
	})

	it('die Zeile trägt Wort und Ton zusammen', () => {
		const running = build({ assignments: [assignment()] }).fee
		expect(running).toMatchObject({ statusLabel: 'aktiv', statusTone: 'success' })
		const future = build({ assignments: [assignment({ active: false, validFrom: '2027-01-01' })] }).fee
		expect(future).toMatchObject({ statusLabel: 'ab 01.01.2027', statusTone: 'info' })
		const ended = build({ assignments: [assignment({ active: false, validTo: '2026-06-30' })] }).fee
		expect(ended).toMatchObject({ statusLabel: 'beendet 30.06.2026', statusTone: 'muted' })
	})
})

describe('zurückgenommene und künftige Zuweisungen', () => {
	const future = assignment({ active: false, validFrom: '2026-12-01', validTo: null })
	const withdrawn = assignment({ active: false, validFrom: '2026-12-01', validTo: '2026-11-30' })
	const ended = assignment({ active: false, validFrom: '2025-01-01', validTo: '2025-12-31' })

	it('erkennt eine zurückgenommene Zuweisung am Ende vor dem Beginn', () => {
		expect(isWithdrawnAssignment(withdrawn)).toBe(true)
		expect(isWithdrawnAssignment(future)).toBe(false)
		expect(isWithdrawnAssignment(ended)).toBe(false)
	})

	it('an laufenden und künftigen Zuweisungen ist noch etwas zu tun, an beendeten und zurückgenommenen nicht', () => {
		expect(isLiveAssignment(assignment(), TODAY)).toBe(true)
		expect(isLiveAssignment(future, TODAY)).toBe(true)
		expect(isLiveAssignment(ended, TODAY)).toBe(false)
		expect(isLiveAssignment(withdrawn, TODAY)).toBe(false)
	})

	it('nennt den Zustand: aktiv, ab …, beendet …, zurückgenommen', () => {
		expect(assignmentStatusLabel(assignment(), TODAY)).toBe('aktiv')
		expect(assignmentStatusLabel(future, TODAY)).toBe('ab 01.12.2026')
		expect(assignmentStatusLabel(ended, TODAY)).toBe('beendet 31.12.2025')
		expect(assignmentStatusLabel(withdrawn, TODAY)).toBe('zurückgenommen')
		expect(assignmentStatusTone(withdrawn, TODAY)).toBe('muted')
	})
})

describe('Stichtag ohne Angabe – Issue #263', () => {
	it('ist der Tag des Vereins, nicht der UTC-Tag', () => {
		vi.useFakeTimers({ toFake: ['Date'] })
		vi.setSystemTime(new Date('2026-11-01T23:30:00Z'))
		try {
			// In Berlin ist schon der 02.11. – eine bis 01.11. laufende Zuweisung ist beendet.
			expect(isLiveAssignment({ validFrom: '2026-01-01', validTo: '2026-11-01' })).toBe(false)
			expect(assignmentStatusTone({ active: false, validFrom: '2026-11-02' })).toBe('muted')
		} finally {
			vi.useRealTimers()
		}
	})
})
