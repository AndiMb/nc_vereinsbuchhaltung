import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, openApp, pickNcSelectOption, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// „Umsatz aufteilen“ mit demselben Konto in mehreren Zeilen (Issue #442).
//
// Der Nutzer denkt in Zeilen: 100 € Einkauf als 50 € auf 5200 für Jugend und
// 50 € auf 5200 für Senioren. Eine Buchung hat aber je Konto nur eine Zeile,
// die Kostenstellen-Anteile hängen an ihr. Der Dialog nimmt die Zeilen an,
// weist auf das Zusammenfassen hin und speichert eine Zeile je Konto; bleibt
// nur ein Konto, ist es eine gewöhnliche Zuordnung.

const EXPENSE_ACCOUNT = '5200' // Veranstaltungskosten
const OTHER_EXPENSE_ACCOUNT = '5900' // Sonstige Ausgaben
const YEAR = String(new Date().getFullYear())
const HINT = 'Zeilen mit demselben Konto werden zu einer Buchungszeile zusammengefasst; die Kostenstellen-Anteile bleiben einzeln erhalten.'
// Je Lauf und Versuch eigene Zahlungspartner und Zwecke: kein Vorschlag aus
// einer früheren Zuordnung belegt die erste Zeile vor, kein Umsatz kollidiert.
const RUN = Date.now().toString(36)

test.describe('Aufteilen: dasselbe Konto in mehreren Zeilen', () => {
	let expense
	let other
	let jug
	let sen

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await api.updateSettings(request, { cost_centers_enabled: '1', cost_centers_enforce_required: '0' })
		const [bank, exp, oth] = await api.accountsByNumber(request, BANK_ACCOUNT, EXPENSE_ACCOUNT, OTHER_EXPENSE_ACCOUNT)
		expense = exp
		other = oth
		await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
		const existing = await api.getJson(request, '/booking-cost-centers')
		const ensure = async (code, name) => existing.find((cc) => cc.code === code)
			?? (await api.raw(request, 'POST', '/booking-cost-centers', { expectOk: true, data: { code, name } })).json()
		jug = await ensure('JUG', 'Jugend')
		sen = await ensure('SEN', 'Senioren')
	})

	test.afterAll(async ({ request }) => {
		await api.updateSettings(request, { cost_centers_enabled: '0' })
	})

	/** Importiert einen Abgang und öffnet für ihn „Aufteilen…“. */
	async function openSplit(page, request, purpose, counterparty, amountCents, day) {
		await api.importCamtStatement(request, [{ bookingDate: `${YEAR}-03-${day}`, direction: 'DBIT', amountCents, counterparty, purpose }])
		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Zuzuordnen' }).click()
		await visibleSection(page).locator('tr', { hasText: purpose }).first().getByRole('button', { name: 'Aufteilen…' }).click()
		const dialog = page.getByRole('dialog', { name: 'Umsatz aufteilen' })
		await expect(dialog).toBeVisible()
		return dialog
	}

	/** Füllt Zeile i (ab 0): Konto, Teilbetrag, wahlweise Kostenstelle. */
	async function fillRow(dialog, i, account, amount, ccOption) {
		const part = dialog.locator('.vbh-split-row').nth(i)
		await pickNcSelectOption(part, '– Konto wählen –', account)
		await part.getByLabel(`Teilbetrag Zeile ${i + 1}`).fill(amount)
		await part.getByLabel(`Teilbetrag Zeile ${i + 1}`).blur()
		if (ccOption) { await part.getByLabel(`Kostenstelle Zeile ${i + 1}`, { exact: true }).selectOption({ label: ccOption }) }
	}

	/** Die Buchung des Umsatzes mit ihren Zeilen auf den Aufwandskonten: [Konto, Cent, [[Wert, Cent]…]]. */
	async function expenseLinesOf(request, purpose) {
		const tx = (await api.listTransactions(request)).find((t) => t.purpose === purpose)
		const entry = (await api.listJournal(request)).find((e) => e.journal.id === tx?.journalId)
		if (!entry) { return null }
		return entry.lines
			.filter((l) => l.accountId === expense.id || l.accountId === other.id)
			.map((l) => [l.accountId, l.debitCents, (l.allocations ?? []).map((a) => [a.costCenterId, Math.round(a.amount * 100)]).sort((x, y) => x[0] - y[0])])
	}

	test('zwei Zeilen auf demselben Konto mit verschiedenen Kostenstellen: eine Buchungszeile, zwei Anteile', async ({ page, request }, testInfo) => {
		const purpose = `E442 Supermarkt ${RUN}-${testInfo.retry}`
		const dialog = await openSplit(page, request, purpose, `Supermarkt ${RUN}-${testInfo.retry}`, 10000, '10')

		await fillRow(dialog, 0, EXPENSE_ACCOUNT, '50', 'JUG · Jugend')
		await expect(dialog.getByText(HINT)).toHaveCount(0)
		await fillRow(dialog, 1, EXPENSE_ACCOUNT, '50', 'SEN · Senioren')
		await expect(dialog.getByText(HINT)).toBeVisible()
		await expect(dialog.getByText('✓ geht auf')).toBeVisible()
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()

		// Eine gewöhnliche Zuordnung: der Umsatz behält sein Gegenkonto.
		await expect.poll(async () => (await api.listTransactions(request)).find((t) => t.purpose === purpose)?.status).toBe('assigned')
		const tx = (await api.listTransactions(request)).find((t) => t.purpose === purpose)
		expect(tx.contraAccountId).toBe(expense.id)
		await expect.poll(() => expenseLinesOf(request, purpose)).toEqual([
			[expense.id, 10000, [[jug.id, 5000], [sen.id, 5000]].sort((x, y) => x[0] - y[0])],
		])
	})

	test('drei Zeilen, zwei davon auf demselben Konto: Aufteilung mit zwei Buchungszeilen', async ({ page, request }, testInfo) => {
		const purpose = `E442 Vereinsfest ${RUN}-${testInfo.retry}`
		const dialog = await openSplit(page, request, purpose, `Getraenkehandel ${RUN}-${testInfo.retry}`, 10000, '11')

		await dialog.getByRole('button', { name: '+ Zeile hinzufügen' }).click()
		await expect(dialog.locator('.vbh-split-row')).toHaveCount(3)
		await fillRow(dialog, 0, EXPENSE_ACCOUNT, '30', 'JUG · Jugend')
		await fillRow(dialog, 1, OTHER_EXPENSE_ACCOUNT, '40', 'SEN · Senioren')
		await expect(dialog.getByText(HINT)).toHaveCount(0)
		await fillRow(dialog, 2, EXPENSE_ACCOUNT, '30', 'SEN · Senioren')
		await expect(dialog.getByText(HINT)).toBeVisible()
		await expect(dialog.getByText('✓ geht auf')).toBeVisible()
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()

		await expect.poll(async () => (await api.listTransactions(request)).find((t) => t.purpose === purpose)?.status).toBe('assigned')
		const lines = await expenseLinesOf(request, purpose)
		expect(lines.sort((x, y) => x[0] - y[0])).toEqual([
			[expense.id, 6000, [[jug.id, 3000], [sen.id, 3000]].sort((x, y) => x[0] - y[0])],
			[other.id, 4000, [[sen.id, 4000]]],
		].sort((x, y) => x[0] - y[0]))
	})

	// Issue #442, zweiter Teil: ein negativer Teilbetrag (Pfand, Gutschrift)
	// mit eigener Kostenstelle. Er wird auf der Gegenseite gebucht, sein Anteil
	// an der Buchungszeile ist positiv.
	test('negativer Teilbetrag mit Kostenstelle: Zeile auf der Gegenseite', async ({ page, request }, testInfo) => {
		const purpose = `E442 Pfand ${RUN}-${testInfo.retry}`
		const dialog = await openSplit(page, request, purpose, `Getraenkemarkt ${RUN}-${testInfo.retry}`, 10000, '12')

		await fillRow(dialog, 0, EXPENSE_ACCOUNT, '120', 'JUG · Jugend')
		await fillRow(dialog, 1, OTHER_EXPENSE_ACCOUNT, '-20', 'SEN · Senioren')
		await expect(dialog.getByText('Jede Kostenstelle braucht einen Betrag ungleich 0 mit dem Vorzeichen ihrer Zeile.')).toHaveCount(0)
		await expect(dialog.getByText('✓ geht auf')).toBeVisible()
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()

		await expect.poll(async () => (await api.listTransactions(request)).find((t) => t.purpose === purpose)?.status).toBe('assigned')
		const tx = (await api.listTransactions(request)).find((t) => t.purpose === purpose)
		const entry = (await api.listJournal(request)).find((e) => e.journal.id === tx.journalId)
		const sides = entry.lines
			.filter((l) => l.accountId === expense.id || l.accountId === other.id)
			.map((l) => [l.accountId, l.debitCents, l.creditCents, (l.allocations ?? []).map((a) => [a.costCenterId, Math.round(a.amount * 100)])])
			.sort((x, y) => x[0] - y[0])
		expect(sides).toEqual([
			[expense.id, 12000, 0, [[jug.id, 12000]]],
			[other.id, 0, 2000, [[sen.id, 2000]]],
		].sort((x, y) => x[0] - y[0]))
	})

	test('dasselbe Konto mit positivem und negativem Betrag wird abgewiesen', async ({ page, request }, testInfo) => {
		const purpose = `E442 Gemischt ${RUN}-${testInfo.retry}`
		const dialog = await openSplit(page, request, purpose, `Baumarkt ${RUN}-${testInfo.retry}`, 10000, '13')

		await fillRow(dialog, 0, EXPENSE_ACCOUNT, '110')
		await fillRow(dialog, 1, EXPENSE_ACCOUNT, '-10')
		await expect(dialog.getByText('✓ geht auf')).toBeVisible()
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(page.getByText('steht mit positiven und negativen Beträgen in der Aufteilung')).toBeVisible()
		await expect(dialog).toBeVisible()
		expect((await api.listTransactions(request)).find((t) => t.purpose === purpose)?.status).toBe('unassigned')
	})
})
