import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, BASE_URL, INCOME_ACCOUNT, neuAnlegen, openApp, pickNcSelectOption, skipBookingTour, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Vorgaben und Pflicht je Dimension (Issue #354, Etappe 3): Importregeln,
// Rechnungspositionen, Beitragsgruppen und der Sammelimport geben je Dimension
// einen Wert vor; „… verpflichtend“ gilt je Dimension am Konto. Wie 89 räumt
// diese Spec am Ende alles ab (resetBook() entfernt Werte und Dimensionen) und
// schaltet das Modul aus, damit die Specs 71–76 wieder eine Dimension sehen.

const KTR = 'Kostenträger'
const EXPENSE_ACCOUNT = '5200' // Veranstaltungskosten
const YEAR = new Date().getFullYear()
const TODAY = `${YEAR}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`

async function setModule(request, enabled) {
	await api.updateSettings(request, { cost_centers_enabled: enabled ? '1' : '0' })
}

const post = async (request, path, data) => (await api.raw(request, 'POST', path, { expectOk: true, data })).json()

/** Frischer Bestand mit Geldkonto, Rechnungsmodul, Mitgliederverwaltung und den Stammdaten JUG (Kostenstelle), Dimension Kostenträger mit SF26. */
async function setup(request) {
	await api.resetBook(request)
	await api.seedDefaultAccounts(request)
	const bank = await api.accountByNumber(request, BANK_ACCOUNT)
	await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
	await api.enableMembership(request)
	await api.updateSettings(request, {
		club_name: 'TSV E2E e. V.',
		club_street: 'Hauptstr. 1',
		club_postal_code: '12345',
		club_city: 'Beispielstadt',
		club_tax_number: '12/345/67890',
		invoice_module_active: '1',
		invoice_account_id: bank.id,
		invoice_tax_mode: 'kleinunternehmer',
	})
	await setModule(request, true)
	await post(request, '/dimensions', { name: KTR, singular: KTR })
	const dimensions = await api.getJson(request, '/dimensions')
	const ktr = dimensions.find((d) => d.name === KTR)
	const standard = dimensions.find((d) => d.isDefault)
	const jug = await post(request, '/booking-cost-centers', { code: 'JUG', name: 'Jugend' })
	const sf26 = await post(request, '/booking-cost-centers', { code: 'SF26', name: 'Sommerfest 2026', dimensionId: ktr.id })
	const income = await api.accountByNumber(request, INCOME_ACCOUNT)
	return { bank, income, ktr, standard, jug, sf26 }
}

/** Zuordnungen der Zeile auf einem Konto als { Wert-ID: Cent }. */
function centsByValue(line) {
	return Object.fromEntries((line?.allocations ?? []).map((a) => [a.costCenterId, Math.round(a.amount * 100)]))
}

test.describe('Vorgaben und Pflicht je Dimension', () => {
	let ctx

	test.beforeAll(async ({ request }) => {
		ctx = await setup(request)
	})

	test.afterAll(async ({ request }) => {
		try {
			await api.resetBook(request)
			await setModule(request, true)
			expect(await api.getJson(request, '/dimensions')).toHaveLength(1)
		} finally {
			await setModule(request, false)
			await api.updateSettings(request, { invoice_module_active: '0' })
		}
	})

	test('Regel mit beiden Vorgaben: der Bankimport bucht den ganzen Betrag auf beide', async ({ page, request }) => {
		const { income, standard, ktr, jug, sf26 } = ctx

		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await visibleSection(page).getByRole('button', { name: 'Regeln' }).click()
		const section = visibleSection(page)
		await section.locator('label', { hasText: /^Feld/ }).locator('select').selectOption({ label: 'Verwendungszweck' })
		await section.getByLabel('enthält (Suchtext)').fill('Tombola')
		await pickNcSelectOption(section, '– Konto wählen –', INCOME_ACCOUNT)
		await section.locator(`#vbh-rule-default-${standard.id}`).selectOption({ label: 'JUG · Jugend' })
		await section.locator(`#vbh-rule-default-${ktr.id}`).selectOption({ label: 'SF26 · Sommerfest 2026' })
		await section.getByRole('button', { name: 'Hinzufügen', exact: true }).click()

		await expect.poll(async () => (await api.listRules(request)).length).toBe(1)
		const [rule] = await api.listRules(request)
		expect([...rule.defaults].sort((a, b) => a - b)).toEqual([jug.id, sf26.id].sort((a, b) => a - b))
		// Mehrere Dimensionen: die Spalte heißt „Vorgaben“, die Kürzel stehen mit „ · “ getrennt.
		await expect(section.getByRole('columnheader', { name: 'Vorgaben' })).toBeVisible()
		await expect(section.getByRole('cell', { name: 'JUG · SF26', exact: true })).toBeVisible()

		const result = await api.importCamtStatement(request, [{ bookingDate: `${YEAR}-05-10`, direction: 'CRDT', amountCents: 5000, counterparty: 'Tombola-Kaeufer', purpose: 'Tombola Losverkauf Sommerfest' }])
		expect(result.autoAssigned).toBe(1)

		const entry = (await api.listJournal(request)).find((e) => e.journal.description.includes('Tombola'))
		expect(entry).toBeTruthy()
		const line = entry.lines.find((l) => l.accountId === income.id)
		expect(centsByValue(line)).toEqual({ [jug.id]: 5000, [sf26.id]: 5000 })
	})

	test('Rechnung: Vorgaben je Position bleiben beim Speichern, die Zahlung teilt je Dimension', async ({ page, request }) => {
		const { bank, income, ktr, jug, sf26 } = ctx
		const debtor = await post(request, '/debtors', { kind: 'organisation', name: 'Sportstudio E2E GmbH', street: 'Weg 2', postalCode: '54321', city: 'Musterstadt', email: 'info@studio-e2e.example' })
		const draft = await post(request, '/invoices', {
			debtorId: debtor.id,
			issueDate: TODAY,
			deliveryDate: TODAY,
			lines: [
				{ name: 'Startgeld Jugend', quantity: 1, unitCode: 'LS', unitPriceCents: 60000, accountId: income.id, defaults: [jug.id, sf26.id] },
				{ name: 'Startgeld Gast', quantity: 1, unitCode: 'LS', unitPriceCents: 40000, accountId: income.id, defaults: [sf26.id] },
			],
		})
		const storedDefaults = async () => (await api.getJson(request, `/invoices/${draft.id}`)).lines.map((l) => [...l.defaults].sort((a, b) => a - b))
		const expected = [[jug.id, sf26.id].sort((a, b) => a - b), [sf26.id]]
		expect(await storedDefaults()).toEqual(expected)

		// Entwurf in der Oberfläche erneut speichern, ohne die Vorgaben anzufassen.
		await openApp(page, USERS.verwalter)
		await page.goto(`${BASE_URL}/apps/vereinsbuchhaltung/invoices/${draft.id}`)
		await page.getByRole('button', { name: 'Entwurf bearbeiten', exact: true }).click()
		await expect(page.locator(`select[id^="vbh-line-"][id$="-${ktr.id}"]`).first()).toHaveValue(String(sf26.id))
		const name = page.getByLabel('Bezeichnung', { exact: true }).first()
		await expect(name).toHaveValue('Startgeld Jugend')
		await name.fill('Startgeld Jugend 2')
		const saved = page.waitForRequest((r) => r.method() === 'PUT' && r.url().includes(`/api/invoices/${draft.id}`))
		await page.getByRole('button', { name: 'Entwurf speichern', exact: true }).click()
		await saved
		await expect.poll(async () => (await api.getJson(request, `/invoices/${draft.id}`)).lines[0].name).toBe('Startgeld Jugend 2')
		expect(await storedDefaults()).toEqual(expected)

		// Festschreiben und bar bezahlen: je Dimension die Anteile der Positionen.
		const invoice = await post(request, `/invoices/${draft.id}/issue`, {})
		const paid = await post(request, `/invoices/${invoice.id}/payments/manual`, { date: TODAY, accountId: bank.id })
		expect(paid.status).toBe('paid')
		const entry = (await api.listJournal(request)).find((e) => e.journal.id === paid.payments[0].journalId)
		const line = entry.lines.find((l) => l.accountId === income.id)
		expect(centsByValue(line)).toEqual({ [jug.id]: 60000, [sf26.id]: 100000 })
	})

	test('Beitragsgruppe mit beiden Vorgaben: die Liste zeigt „JUG · SF26“', async ({ page, request }) => {
		const { standard, ktr, jug, sf26 } = ctx

		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		await visibleSection(page).getByRole('button', { name: 'Beitragsgruppen' }).click()
		await visibleSection(page).getByRole('button', { name: '+ Beitragsgruppe' }).click()
		const dialog = page.getByRole('dialog', { name: 'Neue Beitragsgruppe' })
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Name', { exact: true }).fill('Jugend Sommerfest')
		await dialog.getByLabel('Untergrenze (€/Monat)').fill('5')
		await dialog.getByLabel('Standardbeitrag (€/Monat)').fill('8')
		await dialog.locator(`#vbh-cgroup-default-${standard.id}`).selectOption({ label: 'JUG · Jugend' })
		await dialog.locator(`#vbh-cgroup-default-${ktr.id}`).selectOption({ label: 'SF26 · Sommerfest 2026' })
		await dialog.getByRole('button', { name: 'Anlegen', exact: true }).click()
		await expect(dialog).toBeHidden()

		const row = visibleSection(page).locator('tr', { hasText: 'Jugend Sommerfest' })
		// Die Vorgaben stehen unter dem Namen der Gruppe, mit „ · “ getrennt.
		await expect(row).toContainText('Vorgaben: JUG · SF26')
		const group = (await api.getJson(request, '/contribution-groups')).find((g) => g.name === 'Jugend Sommerfest')
		expect([...group.defaults].sort((a, b) => a - b)).toEqual([jug.id, sf26.id].sort((a, b) => a - b))
	})

	test('Sammelimport: die Spalte „Kostenträger“ wird zur Vorgabe der Position', async ({ request }) => {
		const { income, jug, sf26 } = ctx
		const csv = ['Name;Position;Preis;Kostenstelle;Kostenträger', 'Anna Beispiel;Teilnahme;120;JUG;SF26'].join('\n') + '\n'
		const created = await (await api.raw(request, 'POST', '/invoice-batches', {
			expectOk: true,
			multipart: { file: { name: 'stapel.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf-8') }, name: 'Sommerfest-Stapel', accountId: String(income.id) },
		})).json()
		const invoiceId = created.groups?.find((g) => g.invoiceId)?.invoiceId
		expect(invoiceId).toBeTruthy()
		const invoice = await api.getJson(request, `/invoices/${invoiceId}`)
		expect([...invoice.lines[0].defaults].sort((a, b) => a - b)).toEqual([jug.id, sf26.id].sort((a, b) => a - b))
	})

	test('Konto „Kostenträger verpflichtend“: der Buchungsdialog weist in dieser Dimension darauf hin', async ({ page, request }) => {
		const { ktr } = ctx
		const expense = await api.accountByNumber(request, EXPENSE_ACCOUNT)

		await openApp(page, USERS.verwalter)
		await page.goto(`${BASE_URL}/apps/vereinsbuchhaltung/accounts/${expense.id}/edit`)
		const accountDialog = page.getByRole('dialog')
		await accountDialog.getByText(`${KTR} verpflichtend`, { exact: true }).click()
		await accountDialog.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(page.getByRole('dialog')).toBeHidden()
		await expect.poll(async () => (await api.accountByNumber(request, EXPENSE_ACCOUNT)).requiredDimensionIds).toEqual([ktr.id])

		await neuAnlegen(page)
		const dialog = page.getByRole('dialog', { name: 'Neue Buchung' })
		await dialog.getByRole('button', { name: 'Ausgabe' }).click()
		await skipBookingTour(dialog)
		await dialog.getByLabel('Betrag (€)', { exact: true }).fill('250')
		await pickNcSelectOption(dialog, '– Kategorie wählen –', 'Veranstaltungskosten')
		await dialog.locator('input[type="date"]').fill(`${YEAR}-04-01`)
		await dialog.getByPlaceholder('z. B. Mitgliedsbeitrag Max Mustermann').fill('Hallenmiete Sommerfest')

		const hint = dialog.locator('.vbh-alloc-required')
		await expect(hint).toHaveCount(1)
		await expect(hint).toContainText(`„${KTR}“`)
		await expect(hint).toContainText('250,00')
		// Mit einem Wert in dieser Dimension verschwindet der Hinweis.
		await dialog.locator('.vbh-allocblock').getByLabel(KTR, { exact: true }).selectOption({ label: 'SF26 · Sommerfest 2026' })
		await expect(hint).toHaveCount(0)
	})
})
