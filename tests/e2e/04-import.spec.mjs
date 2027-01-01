import { expect, test } from '@playwright/test'
import { join } from 'path'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, CAMT_STATEMENT, fixture, FIXTURES_DIR, INCOME_ACCOUNT, openApp, pickNcSelectOption, selectPeriod, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Kontoauszug-Import: alle drei Formate, Dublettenerkennung (auch
// formatübergreifend) und die Zuordnung eines Umsatzes über die Oberfläche.

const N = CAMT_STATEMENT.txCount

test.describe('Kontoauszug-Import', () => {
	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
	})

	test('CSV-CAMT über den Import-Dialog: Vorschau, Übernahme, Zuordnungsliste', async ({ page, request }) => {
		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Umsätze importieren' }).click()

		const dialog = page.getByRole('dialog')
		await dialog.locator('input[type="file"]').setInputFiles(join(FIXTURES_DIR, CAMT_STATEMENT.csv))

		// Die Vorschau kommt von selbst, sobald die Datei gewählt ist.
		await expect(dialog.getByText(`${N} neu`)).toBeVisible()
		await dialog.getByRole('button', { name: `${N} Buchungen importieren` }).click()
		await dialog.getByRole('button', { name: 'Schließen' }).last().click()

		// Alle Umsätze warten auf ihre Zuordnung.
		await visibleSection(page).getByRole('button', { name: 'Zuzuordnen' }).click()
		await expect(visibleSection(page).getByText(`0 von ${N} Bankbuchungen zugeordnet`)).toBeVisible()
		await expect(visibleSection(page).getByText('Stadtwerke Musterstadt').first()).toBeVisible()

		const tx = await api.listTransactions(request)
		expect(tx).toHaveLength(N)
	})

	// Die folgenden Tests stellen ihre Vorbedingung (CSV bereits importiert)
	// selbst her: schlägt ein früherer Test fehl, startet Playwright den
	// Worker neu und beforeAll setzt den Bestand zurück – ein Test darf sich
	// deshalb nie stillschweigend auf die Daten seiner Vorgänger verlassen.
	test('derselbe Auszug noch einmal: nur Dubletten, nichts Neues (API)', async ({ request }) => {
		await api.importStatement(request, fixture(CAMT_STATEMENT.csv))
		const result = await api.importStatement(request, fixture(CAMT_STATEMENT.csv))
		expect(result.new).toBe(0)
		expect(result.duplicate).toBe(N)
	})

	test('CAMT.053 und MT940: Formaterkennung und formatübergreifende Dubletten (API)', async ({ request }) => {
		// Die drei Fixture-Dateien sind derselbe Kontoauszug in drei Formaten.
		await api.importStatement(request, fixture(CAMT_STATEMENT.csv))

		const camt = await api.importStatement(request, fixture(CAMT_STATEMENT.camt053), { filename: 'auszug.xml' })
		expect(camt.format).toBe('camt')
		expect(camt.new).toBe(0)
		expect(camt.duplicate).toBe(N)

		const mt940 = await api.importStatement(request, fixture(CAMT_STATEMENT.mt940), { filename: 'auszug.sta' })
		expect(mt940.format).toBe('mt940')
		expect(mt940.new).toBe(0)
	})

	test('Umsatz über die Oberfläche einem Konto zuordnen', async ({ page, request }) => {
		await api.importStatement(request, fixture(CAMT_STATEMENT.csv))

		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Zuzuordnen' }).click()

		// Der Mietumsatz bekommt sein Gegenkonto über das Zuordnungs-Select
		// in der Tabellenzeile.
		const row = visibleSection(page).locator('tr', { hasText: 'Stadtwerke Musterstadt' }).first()
		await pickNcSelectOption(row, '– nicht zugeordnet –', 'Mietkosten')

		// Aus dem Umsatz ist eine zugeordnete Buchung geworden.
		await expect(visibleSection(page).getByText(`von ${N} Bankbuchungen zugeordnet`)).toContainText(`1 von ${N}`)
		const assigned = await api.listTransactions(request, { status: 'assigned' })
		expect(assigned.length).toBeGreaterThanOrEqual(1)
	})
})

// Der Standard-Kontenrahmen hat Kasse und Bankkonto, beide ohne IBAN. Früher
// landete ein Auszug ohne Rückfrage in der Kasse, dem Konto mit der kleineren Nummer.
test.describe('Kontoauszug-Import: Geldkonto', () => {
	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
	})

	test('die Vorschau fragt einmal nach dem Geldkonto und merkt sich die IBAN', async ({ page, request }) => {
		const [income, bank] = await api.accountsByNumber(request, INCOME_ACCOUNT, BANK_ACCOUNT)
		await api.createRule(request, { matchField: 'purpose', matchValue: 'Mitgliedsbeitrag', contraAccountId: income.id })
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Umsätze importieren' }).click()

		const dialog = page.getByRole('dialog')
		await dialog.locator('input[type="file"]').setInputFiles(join(FIXTURES_DIR, CAMT_STATEMENT.csv))
		const question = dialog.getByTestId('import-money-account')
		await expect(question.locator('select')).toHaveValue(String(bank.id))
		await dialog.getByRole('button', { name: `${N} Buchungen importieren` }).click()
		await expect(dialog.getByText(`${N} Buchungen importiert`)).toBeVisible()

		expect((await api.accountByNumber(request, BANK_ACCOUNT)).iban).toBe(BANK_ACCOUNT_IBAN)
		// Schon die Regeln dieses Imports haben auf das Bankkonto gebucht.
		const journal = await api.listJournal(request)
		expect(journal).toHaveLength(CAMT_STATEMENT.memberFeeCount)
		for (const entry of journal) { expect(entry.lines.some((l) => l.accountId === bank.id)).toBe(true) }

		const preview = await (await api.raw(request, 'POST', '/import/preview', { data: { content: fixture(CAMT_STATEMENT.csv) } })).json()
		expect(preview.moneyAccountQuestion).toBeNull()
	})

	test('ohne Antwort geht nichts in die Kasse (API)', async ({ request }) => {
		const [income, cash] = await api.accountsByNumber(request, INCOME_ACCOUNT, '1000')
		await api.createRule(request, { matchField: 'purpose', matchValue: 'Mitgliedsbeitrag', contraAccountId: income.id })
		await api.importStatement(request, fixture(CAMT_STATEMENT.csv))

		const journal = await api.listJournal(request)
		expect(journal).toHaveLength(CAMT_STATEMENT.memberFeeCount)
		for (const entry of journal) { expect(entry.lines.some((l) => l.accountId === cash.id)).toBe(false) }
	})
})

// Issue #358: Importregeln legen beim Import Buchungen an. Die Liste
// *Alle Buchungen* hinter dem Import-Dialog muss sie sofort zeigen, ohne
// Reiterwechsel oder Neuladen.
test.describe('Kontoauszug-Import mit Regeln', () => {
	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
	})

	test('von Regeln angelegte Buchungen stehen nach dem Import sofort in der Liste', async ({ page, request }) => {
		const income = await api.accountByNumber(request, INCOME_ACCOUNT)
		await api.createRule(request, { matchField: 'purpose', matchValue: 'Mitgliedsbeitrag', contraAccountId: income.id })

		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		// Der Auszug ist von 2026, die App öffnet mit dem laufenden Jahr.
		await selectPeriod(page, 'Alle Zeiträume')
		const section = visibleSection(page)
		await expect(section.getByRole('button', { name: 'Umsätze importieren' })).toBeVisible()
		await expect(section.getByText('Mitgliedsbeitrag 2026 Max Mustermann')).toHaveCount(0)

		await section.getByRole('button', { name: 'Umsätze importieren' }).click()
		const dialog = page.getByRole('dialog')
		await dialog.locator('input[type="file"]').setInputFiles(join(FIXTURES_DIR, CAMT_STATEMENT.csv))
		await expect(dialog.getByText(`${N} neu`)).toBeVisible()
		await dialog.getByRole('button', { name: `${N} Buchungen importieren` }).click()
		await dialog.getByRole('button', { name: 'Schließen' }).last().click()

		// Kein Reiterwechsel, kein Neuladen: die Regelbuchung ist schon da.
		await expect(section.getByText('Mitgliedsbeitrag 2026 Max Mustermann').first()).toBeVisible()
	})
})

// Issue #359: CAMT.052-Tagesreports, gebündelt als ZIP. Die Fixture enthält
// denselben Auszug wie die CSV als CAMT.052-Report plus einen leeren
// Tagesreport (erzeugt mit tests/fixtures/make-camt052-zip.php).
test.describe('Kontoauszug-Import: CAMT.052 im ZIP-Archiv', () => {
	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
	})

	test('ZIP über den Import-Dialog; derselbe Auszug als CSV ist danach eine Dublette', async ({ page, request }) => {
		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Umsätze importieren' }).click()

		const dialog = page.getByRole('dialog')
		await dialog.locator('input[type="file"]').setInputFiles(join(FIXTURES_DIR, 'beispiel-camt052.zip'))
		await expect(dialog.getByText(`${N} neu`)).toBeVisible()
		await dialog.getByRole('button', { name: `${N} Buchungen importieren` }).click()
		await expect(dialog.getByText(`${N} Buchungen importiert`)).toBeVisible()

		expect(await api.listTransactions(request)).toHaveLength(N)
		const csv = await api.importStatement(request, fixture(CAMT_STATEMENT.csv))
		expect(csv.new).toBe(0)
		expect(csv.duplicate).toBe(N)
	})
})
