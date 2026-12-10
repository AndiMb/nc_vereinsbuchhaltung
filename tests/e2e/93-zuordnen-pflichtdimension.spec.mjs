import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, neuAnlegen, openApp, pickNcSelectOption, skipBookingTour, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Dimensionen beim Zuordnen und Pflichtangaben als Sperre (Issue #429).
//
// Wer einen Bankumsatz einem Konto mit Pflicht-Dimension zuordnet, bekommt
// den Dialog „Umsatz zuordnen“ und trägt die Angabe gleich dort ein - statt
// die Buchung danach noch einmal zu öffnen. Ohne die Einstellung
// „Pflichtangaben erzwingen“ bleibt die Pflicht eine Erinnerung (Issue #334);
// mit ihr speichern Zuordnen und Buchungsdialog nicht ohne die Angabe, und der
// Server lehnt sie ab. Automatische Buchungen (Import-Regeln) bleiben
// ausgenommen.

const REQUIRED_ACCOUNT = '5200' // Veranstaltungskosten, Kostenstelle verpflichtend
const FREE_ACCOUNT = '5000' // Raum- / Mietkosten, ohne Pflicht
// Im laufenden Geschäftsjahr: das gibt es nach resetBook() immer.
const YEAR = String(new Date().getFullYear())
const MESSAGE = /ist die Angabe „Kostenstelle“ verpflichtend/

async function setSettings(request, { module, enforce }) {
	await api.updateSettings(request, { cost_centers_enabled: module ? '1' : '0', cost_centers_enforce_required: enforce ? '1' : '0' })
}

/** Ein Abgang vom Bankkonto, erkennbar am Verwendungszweck. */
async function importExpense(request, purpose, amountCents, day) {
	await api.importCamtStatement(request, [{ bookingDate: `${YEAR}-03-${day}`, direction: 'DBIT', amountCents, counterparty: 'Stadthalle Muster', purpose }])
}

async function openUnassigned(page) {
	await openApp(page, USERS.verwalter)
	await switchTab(page, 'Buchungen')
	await visibleSection(page).getByRole('button', { name: 'Zuzuordnen' }).click()
}

/** Wählt in der Zeile des Umsatzes das Gegenkonto - so, wie man es von Hand tut. */
async function pickAccount(page, purpose, account) {
	const row = visibleSection(page).locator('tr', { hasText: purpose }).first()
	await pickNcSelectOption(row, '– nicht zugeordnet –', account)
}

test.describe('Zuordnen mit Pflicht-Dimension', () => {
	let expense
	let free
	let costCenter

	/** Verteilung der Buchungszeile auf dem Aufwandskonto über diesen Betrag, als [Wert, Cent]. */
	async function allocationsOf(request, accountId, amountCents) {
		const find = async () => (await api.listJournal(request)).find((e) => e.lines.some((l) => l.accountId === accountId && l.debitCents === amountCents))
		await expect.poll(async () => !!(await find())).toBe(true)
		const line = (await find()).lines.find((l) => l.accountId === accountId)
		return (line.allocations ?? []).map((a) => [a.costCenterId, Math.round(a.amount * 100)])
	}

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await setSettings(request, { module: true, enforce: false })
		const [bank, exp, other] = await api.accountsByNumber(request, BANK_ACCOUNT, REQUIRED_ACCOUNT, FREE_ACCOUNT)
		expense = exp
		free = other
		await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
		costCenter = await (await api.raw(request, 'POST', '/booking-cost-centers', { expectOk: true, data: { code: 'SEN', name: 'Senioren' } })).json()
		await api.updateAccount(request, expense.id, { costCenterRequired: true })
	})

	test.afterAll(async ({ request }) => {
		await setSettings(request, { module: false, enforce: false })
	})

	test('Zuordnen auf ein Pflichtkonto öffnet den Dialog; die Kostenstelle steht danach an der Buchung', async ({ page, request }) => {
		await importExpense(request, 'E429 Halle A', 12050, '01')
		await openUnassigned(page)
		await pickAccount(page, 'E429 Halle A', REQUIRED_ACCOUNT)

		const dialog = page.getByRole('dialog', { name: 'Umsatz zuordnen' })
		await expect(dialog).toBeVisible()
		// Eine Zeile über den ganzen Betrag: kein Teilbetrag, keine Restanzeige.
		await expect(dialog.locator('.vbh-split-row')).toHaveCount(1)
		await expect(dialog.getByLabel('Teilbetrag Zeile 1')).toHaveCount(0)
		await expect(dialog.locator('.vbh-alloc-required')).toContainText('120,50')
		await dialog.getByLabel('Kostenstelle Zeile 1', { exact: true }).selectOption({ label: 'SEN · Senioren' })
		await expect(dialog.locator('.vbh-alloc-required')).toHaveCount(0)
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()

		expect(await allocationsOf(request, expense.id, 12050)).toEqual([[costCenter.id, 12050]])
		// Eine einfache Zuordnung, keine Aufteilung: der Umsatz behält sein Gegenkonto.
		const tx = (await api.listTransactions(request)).find((t) => t.purpose === 'E429 Halle A')
		expect(tx.contraAccountId).toBe(expense.id)
	})

	test('ohne Sperre lässt sich der Dialog auch ohne Angabe speichern; Abbrechen ordnet nichts zu', async ({ page, request }) => {
		await importExpense(request, 'E429 Halle B', 8000, '02')
		await openUnassigned(page)

		await pickAccount(page, 'E429 Halle B', REQUIRED_ACCOUNT)
		const dialog = page.getByRole('dialog', { name: 'Umsatz zuordnen' })
		await dialog.getByRole('button', { name: 'Abbrechen', exact: true }).click()
		await expect(dialog).toBeHidden()
		expect((await api.listTransactions(request)).find((t) => t.purpose === 'E429 Halle B').status).toBe('unassigned')

		await pickAccount(page, 'E429 Halle B', REQUIRED_ACCOUNT)
		await expect(dialog.locator('.vbh-alloc-required')).toHaveClass(/vbh-hint--warning/)
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()
		expect(await allocationsOf(request, expense.id, 8000)).toEqual([])
	})

	test('ein Konto ohne Pflicht-Dimension wird wie bisher sofort zugeordnet', async ({ page, request }) => {
		await importExpense(request, 'E429 Raummiete', 1000, '03')
		await openUnassigned(page)
		await pickAccount(page, 'E429 Raummiete', FREE_ACCOUNT)

		await expect.poll(async () => (await api.listTransactions(request)).find((t) => t.purpose === 'E429 Raummiete').status).toBe('assigned')
		await expect(page.getByRole('dialog')).toHaveCount(0)
		expect(await allocationsOf(request, free.id, 1000)).toEqual([])
	})

	test.describe('mit „Pflichtangaben erzwingen“', () => {
		test.beforeAll(async ({ request }) => {
			await setSettings(request, { module: true, enforce: true })
		})

		test('der Dialog speichert erst mit der Angabe', async ({ page, request }) => {
			await importExpense(request, 'E429 Halle C', 5000, '04')
			await openUnassigned(page)
			await pickAccount(page, 'E429 Halle C', REQUIRED_ACCOUNT)

			const dialog = page.getByRole('dialog', { name: 'Umsatz zuordnen' })
			await expect(dialog.locator('.vbh-alloc-required')).toHaveClass(/vbh-hint--error/)
			await expect(dialog.locator('.vbh-alloc-required')).toContainText('verpflichtend')
			await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
			await expect(page.getByText(MESSAGE).first()).toBeVisible()
			await expect(dialog).toBeVisible()
			expect((await api.listTransactions(request)).find((t) => t.purpose === 'E429 Halle C').status).toBe('unassigned')

			await dialog.getByLabel('Kostenstelle Zeile 1', { exact: true }).selectOption({ label: 'SEN · Senioren' })
			await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
			await expect(dialog).toBeHidden()
			expect(await allocationsOf(request, expense.id, 5000)).toEqual([[costCenter.id, 5000]])
		})

		test('der Server lehnt Zuordnung und Buchung ohne Angabe ab', async ({ request }) => {
			await importExpense(request, 'E429 Halle D', 7000, '05')
			const tx = (await api.listTransactions(request)).find((t) => t.purpose === 'E429 Halle D')

			const assign = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: false, data: { contraAccountId: expense.id } })
			expect(assign.status()).toBe(400)
			expect((await assign.json()).message).toMatch(MESSAGE)
			expect((await api.listTransactions(request)).find((t) => t.purpose === 'E429 Halle D').status).toBe('unassigned')

			const bank = await api.accountByNumber(request, BANK_ACCOUNT)
			const booking = await api.raw(request, 'POST', '/journal', { expectOk: false, data: { date: `${YEAR}-03-06`, description: 'E429 ohne Angabe', debitAccountId: expense.id, creditAccountId: bank.id, amount: 33 } })
			expect(booking.status()).toBe(400)
			expect((await booking.json()).message).toMatch(MESSAGE)

			// Mit der Angabe über den ganzen Betrag geht dieselbe Zuordnung durch.
			const ok = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: true, data: { contraAccountId: expense.id, allocations: [{ costCenterId: costCenter.id, amount: 70 }] } })
			expect(ok.status()).toBe(200)
		})

		test('eine bestehende Buchung ohne Angabe: Ändern verlangt sie, „nichts gesagt“ lässt sie stehen', async ({ request }) => {
			// Entstanden, bevor die Sperre eingeschaltet wurde.
			await setSettings(request, { module: true, enforce: false })
			const bank = await api.accountByNumber(request, BANK_ACCOUNT)
			const created = await (await api.raw(request, 'POST', '/journal', { expectOk: true, data: { date: `${YEAR}-03-09`, description: 'E429 Altbuchung', debitAccountId: expense.id, creditAccountId: bank.id, amount: 21 } })).json()
			await setSettings(request, { module: true, enforce: true })
			const lines = (allocations) => [
				{ accountId: expense.id, debit: 21, credit: 0, ...(allocations === undefined ? {} : { allocations }) },
				{ accountId: bank.id, debit: 0, credit: 21 },
			]
			// updatedAt ist der Stand, den der Aufrufer kennt (sonst 409); nach jeder gelungenen Änderung der neue.
			let updatedAt = created.updatedAt
			const put = (description, allocations) => api.raw(request, 'PUT', `/journal/${created.id}`, { expectOk: false, data: { date: `${YEAR}-03-09`, description, updatedAt, lines: lines(allocations) } })

			// So schickt es der Buchungsdialog: mit dem Schlüssel, hier leer.
			const blocked = await put('E429 Altbuchung geändert', [])
			expect(blocked.status()).toBe(400)
			expect((await blocked.json()).message).toMatch(MESSAGE)
			// Ohne den Schlüssel hat der Aufrufer zur Verteilung nichts gesagt.
			const renamed = await put('E429 Altbuchung umbenannt', undefined)
			expect(renamed.status()).toBe(200)
			updatedAt = (await renamed.json()).updatedAt
			// Mit der Angabe geht die Änderung durch.
			expect((await put('E429 Altbuchung mit Angabe', [{ costCenterId: costCenter.id, amount: 21 }])).status()).toBe(200)
			expect(await allocationsOf(request, expense.id, 2100)).toEqual([[costCenter.id, 2100]])
		})

		test('der Buchungsdialog speichert erst mit der Angabe', async ({ page, request }) => {
			await openApp(page, USERS.verwalter)
			await neuAnlegen(page)
			const dialog = page.getByRole('dialog')
			await dialog.getByRole('button', { name: 'Ausgabe' }).click()
			await skipBookingTour(dialog)
			await dialog.getByLabel('Betrag (€)', { exact: true }).fill('250')
			await pickNcSelectOption(dialog, '– Kategorie wählen –', 'Veranstaltungskosten')
			await dialog.locator('input[type="date"]').fill(`${YEAR}-03-07`)
			await dialog.getByPlaceholder('z. B. Mitgliedsbeitrag Max Mustermann').fill('E429 Hallenmiete Turnier')

			await dialog.getByRole('button', { name: 'Buchen', exact: true }).click()
			await expect(page.getByText(MESSAGE).first()).toBeVisible()
			await expect(dialog).toBeVisible()
			expect((await api.listJournal(request)).some((e) => e.journal.description === 'E429 Hallenmiete Turnier')).toBe(false)

			await dialog.locator('.vbh-allocblock').getByLabel('Kostenstelle', { exact: true }).selectOption({ label: 'SEN · Senioren' })
			await dialog.getByRole('button', { name: 'Buchen', exact: true }).click()
			await expect(page.getByRole('dialog')).toBeHidden()
			expect(await allocationsOf(request, expense.id, 25000)).toEqual([[costCenter.id, 25000]])
		})

		test('eine Import-Regel ohne Vorgabe bucht trotzdem', async ({ request }) => {
			await api.createRule(request, { matchField: 'purpose', matchValue: 'E429 Regel', contraAccountId: expense.id })
			await importExpense(request, 'E429 Regel Miete', 4400, '08')

			const tx = (await api.listTransactions(request)).find((t) => t.purpose === 'E429 Regel Miete')
			expect(tx.status).toBe('assigned')
			expect(await allocationsOf(request, expense.id, 4400)).toEqual([])
		})
	})
})
