import { describe, expect, it } from 'vitest'
import {
	compareForTransfer,
	emptyReimbursementForm,
	emptyReimbursementInvoice,
	isReimbursementOverdue,
	matchesReimbursementFilter,
	matchesReimbursementSearch,
	missingReimbursementFields,
	reimbursementBookingPrefill,
	reimbursementDraftForm,
	reimbursementEventText,
	reimbursementFormHasContent,
	reimbursementProgressText,
	reimbursementStatusClass,
	reimbursementStatusLabel,
	reimbursementSubject,
} from './reimbursements.js'

describe('reimbursements', () => {
	it('benennt jeden Status', () => {
		expect(reimbursementStatusLabel('submitted')).toBe('Eingereicht')
		expect(reimbursementStatusLabel('partially_approved')).toBe('Teilweise freigegeben')
		expect(reimbursementStatusLabel('approved')).toBe('Freigegeben')
		expect(reimbursementStatusLabel('paid')).toBe('Ausgezahlt')
		expect(reimbursementStatusLabel('rejected')).toBe('Abgelehnt')
		expect(reimbursementStatusLabel('withdrawn')).toBe('Zurückgezogen')
	})

	it('färbt erledigte grün und abgelehnte rot', () => {
		expect(reimbursementStatusClass('paid')).toBe('paid')
		expect(reimbursementStatusClass('approved')).toBe('paid')
		expect(reimbursementStatusClass('rejected')).toBe('expense')
		expect(reimbursementStatusClass('submitted')).toBe('')
	})

	it('zeigt den Fortschritt nur, solange er etwas sagt', () => {
		const item = { status: 'partially_approved', requiredApprovals: 2, progress: { approved: 1, required: 2 } }
		expect(reimbursementProgressText(item)).toBe('1 von 2 Freigaben')
		expect(reimbursementProgressText({ ...item, status: 'rejected' })).toBe('')
		expect(reimbursementProgressText({ ...item, status: 'withdrawn' })).toBe('')
	})

	it('nennt in der Historie für Verwaltung Namen, fürs Mitglied nicht', () => {
		const event = { action: 'approved', actorName: 'Vera', actorUid: 'vera', data: { count: 1, required: 2 } }
		expect(reimbursementEventText(event, true)).toBe('Vera hat freigegeben (1 / 2)')
		const forMember = reimbursementEventText({ action: 'approved', data: { count: 1, required: 2 } }, false)
		expect(forMember).toBe('Freigabe durch einen Verwalter (1 / 2)')
		expect(forMember).not.toContain('Vera')
	})

	it('beschreibt Beleg- und Ablehnungsereignisse', () => {
		expect(reimbursementEventText({ action: 'receipt_added', data: { file: 'a.pdf' } }, false)).toBe('Beleg hinzugefügt: a.pdf')
		expect(reimbursementEventText({ action: 'rejected', actorName: 'Vera' }, true)).toBe('Vera hat abgelehnt')
		expect(reimbursementEventText({ action: 'rejected' }, false)).toBe('Antrag abgelehnt')
		expect(reimbursementEventText({ action: 'unbekannt' }, false)).toBe('unbekannt')
	})

	it('beschreibt eine Korrektur des Betrags mit beiden Beträgen (#353)', () => {
		const event = { action: 'amount_corrected', actorName: 'Vera', data: { from: 1250, to: 980 } }
		const staff = reimbursementEventText(event, true)
		expect(staff).toMatch(/^Vera hat den Betrag von 12,50\s€ auf 9,80\s€ korrigiert$/)
		const member = reimbursementEventText(event, false)
		expect(member).toMatch(/^Betrag durch einen Verwalter korrigiert: 12,50\s€ → 9,80\s€$/)
		expect(member).not.toContain('Vera')
	})

	it('sucht in Zweck, Name, Nummer und Betrag', () => {
		const item = { id: 7, purpose: 'Material Jugendfreizeit', memberName: 'Anna Musterfrau', amountCents: 1250 }
		expect(matchesReimbursementSearch(item, '')).toBe(true)
		expect(matchesReimbursementSearch(item, 'jugend')).toBe(true)
		expect(matchesReimbursementSearch(item, 'muster')).toBe(true)
		expect(matchesReimbursementSearch(item, '12,50')).toBe(true)
		expect(matchesReimbursementSearch(item, '12.5')).toBe(true)
		expect(matchesReimbursementSearch(item, '99')).toBe(false)
		expect(matchesReimbursementSearch(item, 'porto')).toBe(false)
	})

	it('belegt den Buchungsdialog für die Auszahlung vor', () => {
		const item = { id: 7, purpose: 'Material', memberName: 'Anna Musterfrau', amountCents: 1250 }
		expect(reimbursementBookingPrefill(item, '2026-11-02')).toEqual({
			date: '2026-11-02',
			amount: 12.5,
			kind: 'expense',
			description: 'Erstattung Auslage: Material (Anna Musterfrau)',
			documentRef: 'AUSL-7',
		})
	})

	it('findet eine Auslage über ihre Nummer, auch in Teilen', () => {
		const item = { id: 7, number: 'AUSL-2026-0012', purpose: 'Material', memberName: 'Anna Musterfrau', amountCents: 1250 }
		expect(matchesReimbursementSearch(item, 'AUSL-')).toBe(true)
		expect(matchesReimbursementSearch(item, 'ausl-2026-0012')).toBe(true)
		expect(matchesReimbursementSearch(item, '0012')).toBe(true)
		expect(matchesReimbursementSearch({ ...item, number: null }, 'AUSL-')).toBe(false)
	})

	it('nimmt die Auslagennummer als Belegreferenz, wenn der Antrag eine hat', () => {
		const item = { id: 7, number: 'AUSL-2026-0007', purpose: 'Material', memberName: 'Anna', amountCents: 1250 }
		expect(reimbursementBookingPrefill(item, '2026-11-02').documentRef).toBe('AUSL-2026-0007')
	})

	it('benennt die vorgemerkte Überweisung in der Historie', () => {
		expect(reimbursementEventText({ action: 'transferred' }, true)).toBe('Überweisung angewiesen')
	})

	describe('Antragsformular', () => {
		const filled = () => ({
			amount: 12.5,
			expenseDate: '2026-10-15',
			invoiceNumber: '',
			supplier: '',
			purpose: 'Noten',
			accountHolder: 'Anna Musterfrau',
			iban: 'DE89 3704 0044 0532 0130 00',
			files: [{ name: 'beleg.pdf' }],
			declaration: true,
		})

		it('beginnt mit leeren Feldern am angegebenen Tag', () => {
			const invoice = emptyReimbursementInvoice('2026-11-01')
			expect(invoice).toMatchObject({ kind: 'expense', amount: '', expenseDate: '2026-11-01', invoiceNumber: '', supplier: '', purpose: '', files: [], draftFiles: [] })
			expect(invoice.travel.items).toHaveLength(1)
			expect(emptyReimbursementInvoice('2026-11-01', 'travel').kind).toBe('travel')
		})

		it('belegt die Kontoverbindung vor und lässt die Erklärung unbestätigt', () => {
			const form = emptyReimbursementForm('2026-11-01', { accountHolder: 'Anna', iban: 'DE89' })
			expect(form).toMatchObject({ expenseDate: '2026-11-01', accountHolder: 'Anna', iban: 'DE89', declaration: false })
			expect(emptyReimbursementForm('2026-11-01')).toMatchObject({ accountHolder: '', iban: '' })
		})

		it('meldet nichts als fehlend, wenn alles ausgefüllt ist', () => {
			expect(missingReimbursementFields(filled())).toEqual([])
		})

		it('nennt alle fehlenden Angaben in der Reihenfolge des Formulars', () => {
			const form = { ...filled(), amount: '', expenseDate: '', purpose: '  ', accountHolder: ' ', iban: '', files: [], declaration: false }
			expect(missingReimbursementFields(form)).toEqual(['Betrag', 'Rechnungsdatum', 'Zweck', 'Kontoinhaber', 'IBAN', 'Beleg', 'Erklärung'])
		})

		it('verlangt Rechnungsnummer und Lieferant nicht', () => {
			expect(missingReimbursementFields({ ...filled(), invoiceNumber: '', supplier: '' })).toEqual([])
		})

		it('zählt die im Entwurf gespeicherten Belege mit (#356)', () => {
			expect(missingReimbursementFields({ ...filled(), files: [], draftFiles: [{ id: 3 }] })).toEqual([])
		})
	})

	describe('Entwürfe (#356)', () => {
		const draft = { id: 4, amountCents: 1250, expenseDate: '2026-11-10', purpose: 'Bälle', invoiceNumber: '', supplier: 'Sportladen', iban: '', accountHolder: '', files: [{ id: 3, fileName: 'a.pdf' }] }

		it('füllt das Formular aus dem Entwurf, die Kontoverbindung fällt auf den Vorschlag zurück', () => {
			const form = reimbursementDraftForm(draft, { accountHolder: 'Anna', iban: 'DE89' })
			expect(form).toMatchObject({ amount: 12.5, expenseDate: '2026-11-10', purpose: 'Bälle', supplier: 'Sportladen', accountHolder: 'Anna', iban: 'DE89', declaration: false, files: [] })
			expect(form.draftFiles).toEqual([{ id: 3, fileName: 'a.pdf' }])
		})

		it('lässt einen Entwurf ohne Betrag und Datum leer', () => {
			expect(reimbursementDraftForm({ ...draft, amountCents: null, expenseDate: null })).toMatchObject({ amount: '', expenseDate: '' })
		})

		it('erkennt ein leeres Formular', () => {
			expect(reimbursementFormHasContent(emptyReimbursementForm('2026-11-01', { accountHolder: 'Anna', iban: 'DE89' }))).toBe(false)
			expect(reimbursementFormHasContent({ ...emptyReimbursementForm('2026-11-01'), purpose: 'Bälle' })).toBe(true)
			expect(reimbursementFormHasContent({ ...emptyReimbursementForm('2026-11-01'), draftFiles: [{ id: 3 }] })).toBe(true)
		})
	})

	describe('Rechnungen (#498)', () => {
		const invoice = { id: 9, kind: 'invoice', number: 'AUSL-2026-0009', status: 'approved', project: 'Sommerkonzert', purpose: '', supplier: 'Stadthalle GmbH', invoiceNumber: 'RE 4711', amountCents: 45000, memberName: 'Petra', submittedAt: '2026-11-01 10:00:00', missing: [] }

		it('teilt „freigegeben“ in „zu überweisen“ und „wartet auf Kontoumsatz“', () => {
			const transferred = { ...invoice, transferredAt: '2026-11-02 10:00:00' }
			expect(matchesReimbursementFilter(invoice, 'transfer', true)).toBe(true)
			expect(matchesReimbursementFilter(invoice, 'booking', true)).toBe(false)
			expect(matchesReimbursementFilter(transferred, 'transfer', true)).toBe(false)
			expect(matchesReimbursementFilter(transferred, 'booking', true)).toBe(true)
		})

		it('zählt fehlende Angaben zu „zu prüfen“, aber nur für Schreibberechtigte', () => {
			const incomplete = { ...invoice, status: 'submitted', openForDecision: true, canApprove: false, missing: ['amount'] }
			expect(matchesReimbursementFilter(incomplete, 'todo', true)).toBe(true)
			expect(matchesReimbursementFilter(incomplete, 'todo', false)).toBe(false)
			expect(matchesReimbursementFilter({ ...incomplete, missing: [] }, 'todo', true)).toBe(false)
			expect(matchesReimbursementFilter({ ...incomplete, missing: [], canApprove: true }, 'todo', false)).toBe(true)
		})

		it('sortiert nach Fälligkeit, ohne Fälligkeit ans Ende', () => {
			const list = [{ ...invoice, id: 1 }, { ...invoice, id: 2, dueDate: '2026-12-01' }, { ...invoice, id: 3, dueDate: '2026-11-10' }]
			expect(list.sort(compareForTransfer).map((i) => i.id)).toEqual([3, 2, 1])
		})

		it('ist überfällig nur bis zur Überweisung', () => {
			const late = { ...invoice, dueDate: '2026-11-10' }
			expect(isReimbursementOverdue(late, '2026-11-11')).toBe(true)
			expect(isReimbursementOverdue(late, '2026-11-10')).toBe(false)
			expect(isReimbursementOverdue({ ...late, transferredAt: 'x' }, '2026-11-11')).toBe(false)
			expect(isReimbursementOverdue({ ...late, status: 'rejected' }, '2026-11-11')).toBe(false)
		})

		it('heißt „Bezahlt“ und ist über Projekt, Rechnungssteller und Rechnungsnummer zu finden', () => {
			expect(reimbursementStatusLabel('paid', 'invoice')).toBe('Bezahlt')
			expect(reimbursementSubject({ ...invoice, purpose: 'Miete' })).toBe('Sommerkonzert – Miete')
			for (const query of ['sommerk', 'stadthalle', '4711', '450']) { expect(matchesReimbursementSearch(invoice, query)).toBe(true) }
			expect(reimbursementBookingPrefill(invoice, '2026-11-05').description).toBe('Stadthalle GmbH: Sommerkonzert')
		})

		it('nennt in der Historie alte und neue Werte und verfallene Freigaben', () => {
			const event = { action: 'details_reset', actorName: 'Bert', data: { changes: { supplier: { from: null, to: 'Stadthalle' }, dueDate: { from: null, to: '2026-11-10' } } } }
			const text = reimbursementEventText(event, true, 'invoice')
			expect(text).toContain('Bert hat Angaben geändert')
			expect(text).toContain('Rechnungssteller: – → Stadthalle')
			expect(text).toContain('10.11.2026')
			expect(text).toContain('Freigaben sind verfallen')
		})
	})
})
