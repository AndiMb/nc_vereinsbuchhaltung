import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, INCOME_ACCOUNT } from './fixtures/nextcloud.mjs'

// Schweizer QR-Rechnung (#425): ein Verein in der Schweiz mit CH-IBAN und
// Franken bekommt auf der Rechnung den Zahlteil mit Empfangsschein. Der Text
// des PDF liegt als Glyphen vor; erkennbar ist der Zahlteil an seiner Schrift
// (Liberation Sans, von SIX vorgeschrieben), die nur er verwendet. Inhalt und
// Aufbau des Codes prüfen die Unit-Tests (SwissQrBillTest, SwissQrBillSlipTest).

const YEAR = new Date().getFullYear()
const TODAY = `${YEAR}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`
const CH_IBAN = 'CH5800791123000889012'

test.describe.serial('Schweizer QR-Rechnung', () => {
	let bank
	let income
	let debtor

	const issue = async (request) => {
		const draft = await (await api.raw(request, 'POST', '/invoices', {
			data: { debtorId: debtor.id, issueDate: TODAY, deliveryDate: TODAY, lines: [{ name: 'Hallenmiete', quantity: 1, unitCode: 'LS', unitPriceCents: 8925, accountId: income.id }] },
		})).json()
		return (await api.raw(request, 'POST', `/invoices/${draft.id}/issue`, { data: {} })).json()
	}
	const pdfOf = async (request, invoice) => {
		const response = await api.raw(request, 'GET', `/invoices/${invoice.id}/pdf`)
		expect(response.status()).toBe(200)
		return (await response.body()).toString('latin1')
	}

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		bank = await api.accountByNumber(request, BANK_ACCOUNT)
		income = await api.accountByNumber(request, INCOME_ACCOUNT)
		await api.updateAccount(request, bank.id, { ...bank, iban: CH_IBAN })
		await api.updateSettings(request, {
			club_name: 'Turnverein E2E',
			club_street: 'Bahnhofstrasse 7',
			club_postal_code: '8001',
			club_city: 'Zürich',
			club_country: 'CH',
			club_currency: 'CHF',
			club_tax_number: 'CHE-123.456.789',
			invoice_module_active: '1',
			invoice_account_id: bank.id,
			invoice_tax_mode: 'kleinunternehmer',
		})
		debtor = await (await api.raw(request, 'POST', '/debtors', {
			data: { kind: 'organisation', name: 'Sportstudio E2E AG', street: 'Marktgasse 28', postalCode: '9400', city: 'Rorschach', country: 'CH', email: 'info@studio-e2e.example' },
		})).json()
	})

	test.afterAll(async ({ request }) => {
		await api.updateAccount(request, bank.id, { ...bank, iban: BANK_ACCOUNT_IBAN })
		await api.updateSettings(request, { club_country: 'DE', club_currency: 'EUR' })
	})

	test('Rechnung in Franken trägt den Zahlteil und bleibt PDF/A-3b', async ({ request }) => {
		const issued = await issue(request)
		expect(issued.currency).toBe('CHF')

		const pdf = await pdfOf(request, issued)
		expect(pdf.startsWith('%PDF-')).toBe(true)
		expect(pdf).toContain('LiberationSans')
		expect(pdf).toContain('pdfaid:part')
	})

	test('ohne Schweizer Sitz bleibt die Rechnung ohne Zahlteil', async ({ request }) => {
		await api.updateSettings(request, { club_country: 'DE' })
		const pdf = await pdfOf(request, await issue(request))
		expect(pdf).not.toContain('LiberationSans')
	})
})
