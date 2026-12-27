import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, INCOME_ACCOUNT, openApp, openSettingsPage, USERS } from './fixtures/nextcloud.mjs'

// Geschäftsjahre (Issue #8): ein Geschäftsjahr muss nicht dem Kalenderjahr
// entsprechen. Geprüft wird beides – die Festschreibung, die es schon vorher
// gab, und die Umstellung der Regel, die dafür jede Buchung neu zuordnet und
// die Buchungsnummern neu vergibt.

test.describe('Geschäftsjahr', () => {
	let bank, income

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		;[bank, income] = await api.accountsByNumber(request, BANK_ACCOUNT, INCOME_ACCOUNT)
		// Zurück auf die Vorgabe, falls ein vorheriger Lauf umgestellt hat.
		await api.setPeriodRule(request, { preset: 'calendar' })
	})

	test.afterAll(async ({ request }) => {
		await api.setPeriodRule(request, { preset: 'calendar' })
	})

	test('abweichendes Geschäftsjahr: zwei Kalenderjahre, ein Zeitraum, fortlaufende Nummern', async ({ page, request }) => {
		await api.setPeriodRule(request, { preset: 'oct-sep' })

		// Dezember und Januar gehören bei Okt–Sep in dasselbe Geschäftsjahr.
		await api.createBooking(request, {
			date: '2030-12-15',
			description: 'Vor dem Jahreswechsel',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 100,
		})
		await api.createBooking(request, {
			date: '2031-01-15',
			description: 'Nach dem Jahreswechsel',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 50,
		})

		const dezember = await api.periodIdForDate(request, '2030-12-15')
		const januar = await api.periodIdForDate(request, '2031-01-15')
		expect(januar).toBe(dezember)

		const periods = await api.listPeriods(request)
		const period = periods.find((p) => p.id === dezember)
		expect(period.startDate).toBe('2030-10-01')
		expect(period.endDate).toBe('2031-09-30')
		expect(period.label).toBe('2030/31')

		// Beide Buchungen tragen denselben Nummernkreis, lückenlos ab 1.
		const journal = await api.listJournal(request, { period })
		const nummern = journal.map((item) => item.journal.entryNo).sort((a, b) => a - b)
		expect(nummern).toEqual([1, 2])

		await openApp(page, USERS.verwalter)
		await expect(page.locator('.vbh-yearsel option', { hasText: '2030/31' })).toHaveCount(1)
	})

	test('Umstellung auf Semester teilt den Zeitraum', async ({ request }) => {
		await api.setPeriodRule(request, { preset: 'semester' })

		const dezember = await api.periodIdForDate(request, '2030-12-15')
		const periods = await api.listPeriods(request)
		const winter = periods.find((p) => p.id === dezember)
		expect(winter.startDate).toBe('2030-10-01')
		expect(winter.endDate).toBe('2031-03-31')
		expect(winter.label).toBe('2030/31-1')

		// Beide Buchungen liegen weiterhin zusammen, jetzt im Wintersemester.
		expect(winter.bookings).toBe(2)

		// Der April gehört nicht mehr dazu – genau das ist die Teilung. Den
		// Zeitraum dafür gibt es aber noch nicht: die Umstellung baut die Kette
		// nur über das, was Daten trägt, und der Rest entsteht erst mit der
		// ersten Buchung darin. Nachschlagen allein legt nichts an.
		const gebucht = await api.createBooking(request, {
			date: '2031-04-15',
			description: 'Im Sommersemester',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 20,
		})
		const april = await api.periodIdForDate(request, '2031-04-15')
		expect(april).not.toBe(dezember)
		const sommer = (await api.listPeriods(request)).find((p) => p.id === april)
		expect([sommer.startDate, sommer.endDate]).toEqual(['2031-04-01', '2031-09-30'])
		expect(sommer.label).toBe('2030/31-2')

		// Wieder wegräumen: die folgenden Tests rechnen mit den zwei Buchungen
		// aus dem ersten Test, nicht mit einer dritten im Sommersemester.
		await api.deleteBooking(request, (await gebucht.json()).id)
	})

	test('abgeschlossener Zeitraum: Schloss in der Auswahl, Buchung wird abgewiesen', async ({ page, request }) => {
		const winter = await api.periodIdForDate(request, '2030-12-15')
		await api.closePeriod(request, winter)

		await openApp(page, USERS.verwalter)
		await expect(page.locator('.vbh-yearsel option', { hasText: '2030/31-1 🔒' })).toHaveCount(1)

		const resp = await api.createBooking(request, {
			date: '2030-12-20',
			description: 'Darf nicht durchgehen',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 5,
			expectOk: false,
		})
		expect(resp.status()).toBe(423)
	})

	test('festgeschriebener Zeitraum blockiert das Umstellen der Regel', async ({ request }) => {
		const resp = await api.setPeriodRule(request, { preset: 'calendar' }, { expectOk: false })
		expect(resp.status()).toBe(423)
	})

	test('Wiedereröffnung lässt Buchungen und die Umstellung wieder zu', async ({ request }) => {
		const winter = await api.periodIdForDate(request, '2030-12-15')
		await api.reopenPeriod(request, winter)

		const gebucht = await api.createBooking(request, {
			date: '2030-12-20',
			description: 'Nach der Wiedereröffnung',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 5,
		})
		expect(gebucht.status()).toBe(201)

		// Zurück auf das Kalenderjahr: die beiden Dezember-Buchungen und die
		// Januar-Buchung liegen danach in getrennten Zeiträumen.
		await api.setPeriodRule(request, { preset: 'calendar' })
		const dezember = await api.periodIdForDate(request, '2030-12-15')
		const januar = await api.periodIdForDate(request, '2031-01-15')
		expect(januar).not.toBe(dezember)

		const periods = await api.listPeriods(request)
		expect(periods.find((p) => p.id === dezember).label).toBe('2030')
		// Der geteilte Zeitraum wird nach der Umstellung neu durchnummeriert.
		const journal = await api.listJournal(request, { period: januar })
		expect(journal.map((item) => item.journal.entryNo)).toEqual([1])
	})

	test('Grenze nach hinten verschieben: beide Zeiträume bleiben lückenlos nummeriert', async ({ request }) => {
		// Ausgangslage aus den Tests davor: 2030 trägt zwei Dezember-Buchungen,
		// 2031 die vom 15. Januar. Eine zweite im Februar, damit 2031 nach dem
		// Verschieben noch etwas behält – nur dann fiele eine Lücke auf.
		const februar = await api.createBooking(request, {
			date: '2031-02-10',
			description: 'Bleibt in 2031',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 30,
		})
		const p2030 = await api.periodIdForDate(request, '2030-12-15')
		const p2031 = await api.periodIdForDate(request, '2031-02-10')

		// Rumpfjahr-Fall aus dem Handbuch: 2030 endet erst am 31. Januar, die
		// Januar-Buchung wandert vom Folgezeitraum in den verlängerten.
		await api.updatePeriod(request, p2030, { endDate: '2031-01-31' })

		const nummern = async (period) => (await api.listJournal(request, { period }))
			.map((item) => item.journal.entryNo).sort((a, b) => a - b)
		// Der verlängerte Zeitraum zählt nach Datum durch …
		expect(await nummern(p2030)).toEqual([1, 2, 3])
		// … und der, der eine Buchung abgegeben hat, fängt wieder bei 1 an –
		// nicht bei 2, wie es eine zu frühe Nachnummerierung hinterließe.
		expect(await nummern(p2031)).toEqual([1])
		expect(await api.periodIdForDate(request, '2031-01-15')).toBe(p2030)

		// Zurück auf Kalenderjahr-Grenzen für die Tests danach.
		await api.updatePeriod(request, p2030, { endDate: '2030-12-31' })
		await api.deleteBooking(request, (await februar.json()).id)
		expect(await nummern(p2031)).toEqual([1])
	})

	// Issue #349: Die Kette beginnt mit dem Zeitraum, in dem die App zum ersten
	// Mal geöffnet wurde. Wer das Geschäftsjahr davor nachbuchen will, legt es
	// in den Einstellungen an, statt auf die Nebenwirkung der ersten Buchung
	// zu warten.
	test('vorherigen Zeitraum anlegen: die Kette wächst lückenlos nach hinten', async ({ page, request }) => {
		const erster = (periods) => periods.reduce((a, b) => (a.startDate < b.startDate ? a : b))
		const vorher = await api.listPeriods(request)
		const bisherErster = erster(vorher)

		await openSettingsPage(page, USERS.admin)
		const section = page.locator('#settings-section_geschaeftsjahr')
		await section.getByRole('button', { name: 'Vorherigen Zeitraum anlegen' }).click()

		// Kalenderjahr-Regel (siehe Test davor): das Jahr vor dem bisher ersten.
		const jahr = String(Number(bisherErster.startDate.slice(0, 4)) - 1)
		await expect(section.locator('tbody tr').last()).toContainText(jahr)

		const nachher = await api.listPeriods(request)
		expect(nachher).toHaveLength(vorher.length + 1)
		const neu = erster(nachher)
		expect([neu.startDate, neu.endDate]).toEqual([`${jahr}-01-01`, `${jahr}-12-31`])
		expect(neu.label).toBe(jahr)
		expect(neu.closedAt).toBeFalsy()

		// Eine Buchung darin landet im neuen Zeitraum und legt keinen weiteren an.
		const gebucht = await api.createBooking(request, {
			date: `${jahr}-06-15`,
			description: 'Nachgebucht im Vorjahr',
			debitAccountId: bank.id,
			creditAccountId: income.id,
			amount: 12,
		})
		expect(await api.periodIdForDate(request, `${jahr}-06-15`)).toBe(neu.id)
		expect(await api.listPeriods(request)).toHaveLength(vorher.length + 1)

		// Wieder wegräumen, damit die Kette für spätere Specs unverändert ist.
		await api.deleteBooking(request, (await gebucht.json()).id)
		await api.deletePeriod(request, neu.id)
		expect(await api.listPeriods(request)).toHaveLength(vorher.length)
	})

	test('Zeitraum anlegen: unbekannte Position wird abgewiesen, Buchhalter dürfen nicht', async ({ request }) => {
		const anzahl = (await api.listPeriods(request)).length

		const unbekannt = await api.createPeriod(request, 'sideways', { expectOk: false })
		expect(unbekannt.status()).toBe(400)

		const buchhalter = await api.createPeriod(request, 'before', { user: USERS.buchhalter, expectOk: false })
		expect(buchhalter.status()).toBe(403)

		expect(await api.listPeriods(request)).toHaveLength(anzahl)
	})

	test('nur Verwalter dürfen abschließen und umstellen', async ({ request }) => {
		const period = await api.periodIdForDate(request, '2030-12-15')
		const abschluss = await api.closePeriod(request, period, { user: USERS.buchhalter, expectOk: false })
		expect(abschluss.status()).toBe(403)

		const regel = await api.setPeriodRule(request, { preset: 'oct-sep' }, { user: USERS.buchhalter, expectOk: false })
		expect(regel.status()).toBe(403)
	})
})

// Vor dem Festschreiben nennt der Dialog, was noch offen ist; er sperrt aber nichts.
test.describe('Zeitraum abschließen: Prüfung', () => {
	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await api.setPeriodRule(request, { preset: 'calendar' })
	})

	test.afterAll(async ({ request }) => {
		await api.resetBook(request)
	})

	async function openCloseDialog(page, label) {
		await openSettingsPage(page, USERS.admin)
		const row = page.locator('#settings-section_geschaeftsjahr tbody tr').filter({ hasText: label })
		await row.getByRole('button', { name: 'Abschließen' }).click()
		return page.getByRole('dialog', { name: `Zeitraum ${label} abschließen` })
	}

	test('laufendes Jahr mit offenem Umsatz: Warnungen, Abbrechen ändert nichts, „Trotzdem abschließen“ geht', async ({ page, request }) => {
		const today = new Date().toISOString().slice(0, 10)
		const [bank, income] = await api.accountsByNumber(request, BANK_ACCOUNT, INCOME_ACCOUNT)
		await api.createBooking(request, { date: today, description: 'Ohne Beleg', debitAccountId: bank.id, creditAccountId: income.id, amount: 10 })
		await api.importCamtStatement(request, [{ bookingDate: today, direction: 'CRDT', amountCents: 1500, counterparty: 'Offen', purpose: 'Zahlung' }])
		const id = await api.periodIdForDate(request, today)
		const closedAt = async () => (await api.listPeriods(request)).find((p) => p.id === id).closedAt

		let dialog = await openCloseDialog(page, today.slice(0, 4))
		await expect(dialog.getByTestId('period-close-unassigned')).toContainText('1 Bankumsatz ist noch nicht zugeordnet')
		await expect(dialog.getByTestId('period-close-unassigned').getByRole('link')).toHaveAttribute('href', /\/bookings\/unassigned$/)
		await expect(dialog.getByTestId('period-close-running')).toBeVisible()
		await expect(dialog.getByTestId('period-close-receipts')).toContainText('1 Buchung hat keinen Beleg')
		await dialog.getByRole('button', { name: 'Abbrechen' }).click()
		await expect(dialog).toBeHidden()
		expect(await closedAt()).toBeNull()

		dialog = await openCloseDialog(page, today.slice(0, 4))
		await dialog.getByRole('button', { name: 'Trotzdem abschließen' }).click()
		await expect(dialog).toBeHidden()
		expect(await closedAt()).not.toBeNull()
	})

	test('vergangenes Jahr ohne offene Umsätze: nur der Beleghinweis', async ({ page, request }) => {
		const [bank, income] = await api.accountsByNumber(request, BANK_ACCOUNT, INCOME_ACCOUNT)
		await api.createBooking(request, { date: '2024-05-10', description: 'Ohne Beleg', debitAccountId: bank.id, creditAccountId: income.id, amount: 10 })

		const dialog = await openCloseDialog(page, '2024')
		await expect(dialog.getByTestId('period-close-receipts')).toBeVisible()
		await expect(dialog.getByTestId('period-close-unassigned')).toHaveCount(0)
		await expect(dialog.getByTestId('period-close-running')).toHaveCount(0)
		await expect(dialog.getByRole('button', { name: 'Abschließen', exact: true })).toBeEnabled()
	})
})
