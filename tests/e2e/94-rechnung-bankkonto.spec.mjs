import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, BASE_URL, INCOME_ACCOUNT, openApp, USERS } from './fixtures/nextcloud.mjs'

// Bankkonto je Rechnung (#428): ein Verein mit mehreren Geldkonten (Aktive,
// Jugend) nennt je Rechnung das passende. Ohne Wahl gilt das Konto aus den
// Einstellungen; die BIC der Einstellungen steht nur beim Standardkonto.

const YEAR = new Date().getFullYear()
const TODAY = `${YEAR}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`
const YOUTH_IBAN = 'DE02500105170137075030'
const BIC = 'BYLADEM1001'

test.describe.serial('Rechnung: Bankkonto je Rechnung', () => {
	let bank
	let youth
	let income
	let authority

	const draftBody = (extra = {}) => ({
		debtorId: authority.id,
		issueDate: TODAY,
		deliveryDate: TODAY,
		buyerReference: '04011000-1234512345-35',
		lines: [{ name: 'Jugendfreizeit', quantity: 1, unitCode: 'LS', unitPriceCents: 4500, accountId: income.id }],
		...extra,
	})

	/** Festschreiben und die dabei erzeugte XRechnung als Text. */
	const issuedXml = async (request, draft) => {
		const issued = await (await api.raw(request, 'POST', `/invoices/${draft.id}/issue`, { data: {} })).json()
		const doc = issued.documents.find((d) => d.kind === 'xrechnung_cii')
		expect(doc, 'XRechnung beim Festschreiben erzeugt').toBeTruthy()
		return (await (await api.raw(request, 'GET', `/invoices/${issued.id}/documents/${doc.id}`)).body()).toString('utf8')
	}

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		bank = await api.accountByNumber(request, BANK_ACCOUNT)
		income = await api.accountByNumber(request, INCOME_ACCOUNT)
		await api.updateAccount(request, bank.id, { ...bank, iban: BANK_ACCOUNT_IBAN })
		youth = await api.createAccount(request, { number: '1290', name: 'Jugendkonto', type: 'asset', isBank: true })
		await api.updateSettings(request, {
			club_name: 'TSV E2E e. V.',
			club_street: 'Hauptstr. 1',
			club_postal_code: '12345',
			club_city: 'Beispielstadt',
			club_tax_number: '12/345/67890',
			club_phone: '0123 456789',
			club_email: 'kasse@tsv-e2e.example',
			invoice_module_active: '1',
			invoice_account_id: bank.id,
			invoice_bic: BIC,
			invoice_tax_mode: 'kleinunternehmer',
		})
		authority = await (await api.raw(request, 'POST', '/debtors', {
			data: { kind: 'behoerde', name: 'Stadt Beispielstadt', street: 'Rathausplatz 1', postalCode: '12345', city: 'Beispielstadt', email: 'rechnung@stadt.example', leitwegId: '04011000-1234512345-35' },
		})).json()
	})

	test('ein einziges Geldkonto mit IBAN: der Editor bietet keine Auswahl an', async ({ page }) => {
		await openApp(page, USERS.verwalter)
		await page.getByRole('button', { name: 'Neu', exact: true }).click()
		await page.getByRole('menuitem', { name: 'Rechnung', exact: true }).click()
		await expect(page.getByText('Neue Rechnung', { exact: true })).toBeVisible()
		await page.getByText('Weitere Angaben', { exact: true }).click()
		await expect(page.getByLabel('Bestellnummer')).toBeVisible()
		await expect(page.getByTestId('invoice-bank-account')).toHaveCount(0)
	})

	test('ein Geldkonto ohne IBAN lässt sich nicht wählen', async ({ request }) => {
		const rejected = await api.raw(request, 'POST', '/invoices', { data: draftBody({ bankAccountId: youth.id }) })
		expect(rejected.status()).toBe(400)
		expect((await rejected.json()).message).toContain('Geldkonto mit IBAN')
	})

	test('ohne Wahl nennt die Rechnung das Standardkonto mit BIC', async ({ request }) => {
		await api.updateAccount(request, youth.id, { ...youth, iban: YOUTH_IBAN })
		const draft = await (await api.raw(request, 'POST', '/invoices', { data: draftBody() })).json()
		expect(draft.bankAccountId).toBeNull()

		const xml = await issuedXml(request, draft)
		expect(xml).toContain(BANK_ACCOUNT_IBAN)
		expect(xml).not.toContain(YOUTH_IBAN)
		expect(xml).toContain(BIC)
	})

	test('mit Wahl nennt sie die IBAN des gewählten Kontos, ohne die BIC des Standardkontos', async ({ request }) => {
		const draft = await (await api.raw(request, 'POST', '/invoices', { data: draftBody({ bankAccountId: youth.id }) })).json()
		expect(draft.bankAccountId).toBe(youth.id)
		expect(draft.checklist.find((c) => c.key === 'bank').ok).toBe(true)

		const xml = await issuedXml(request, draft)
		expect(xml).toContain(YOUTH_IBAN)
		expect(xml).not.toContain(BANK_ACCOUNT_IBAN)
		expect(xml).not.toContain(BIC)
	})

	test('Editor: ab zwei Konten steht die Auswahl unter „Weitere Angaben“ und wird gespeichert', async ({ page, request }) => {
		const draft = await (await api.raw(request, 'POST', '/invoices', { data: draftBody() })).json()

		await openApp(page, USERS.verwalter)
		await page.goto(`${BASE_URL}/apps/vereinsbuchhaltung/invoices/${draft.id}`)
		await page.getByRole('button', { name: 'Entwurf bearbeiten', exact: true }).click()
		// „Weitere Angaben“ steht schon offen: der Entwurf trägt eine Referenz.

		const select = page.getByTestId('invoice-bank-account')
		await expect(select).toBeVisible()
		await expect(select.locator('option')).toHaveCount(3)
		await expect(select.locator('option').first()).toContainText(`Standard: ${BANK_ACCOUNT}`)
		await expect(select.locator('option', { hasText: 'Jugendkonto' })).toContainText('DE02 5001 0517 0137 0750 30')

		// Wählen und speichern: der Editor schickt die Wahl mit, der Entwurf behält sie.
		const savedOn = page.waitForRequest((r) => r.method() === 'PUT' && r.url().includes(`/api/invoices/${draft.id}`))
		await select.selectOption(String(youth.id))
		await page.getByRole('button', { name: 'Entwurf speichern', exact: true }).click()
		expect((await savedOn).postDataJSON().bankAccountId).toBe(youth.id)
		await expect.poll(async () => (await api.getJson(request, `/invoices/${draft.id}`)).bankAccountId).toBe(youth.id)

		// Die Kopie übernimmt das Konto.
		const copy = await (await api.raw(request, 'POST', `/invoices/${draft.id}/duplicate`, { data: {} })).json()
		expect(copy.bankAccountId).toBe(youth.id)
	})
})
