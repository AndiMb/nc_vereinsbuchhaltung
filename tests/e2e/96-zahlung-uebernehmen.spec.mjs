import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, INCOME_ACCOUNT, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Issue #398: Eine bezahlte Rechnung wird storniert und berichtigt neu
// geschrieben. Das eingegangene Geld gleicht die neue Rechnung aus, ohne dass
// die ursprüngliche Zahlungsbuchung angefasst wird; gebucht wird nur, was sich
// zwischen den Konten der beiden Rechnungen verschiebt.

const YEAR = new Date().getFullYear()
const TODAY = `${YEAR}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`

test.describe.serial('Zahlung einer stornierten Rechnung übernehmen (#398)', () => {
	let bank
	let income
	let other
	let debtor
	let cancelled
	let credit

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		bank = await api.accountByNumber(request, BANK_ACCOUNT)
		income = await api.accountByNumber(request, INCOME_ACCOUNT)
		other = await api.createAccount(request, { number: '4960', name: 'Kurse E2E', type: 'income' })
		await api.updateAccount(request, bank.id, { ...bank, iban: BANK_ACCOUNT_IBAN })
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
		debtor = await (await api.raw(request, 'POST', '/debtors', {
			data: { kind: 'organisation', name: 'Übernahme E2E GmbH', street: 'Weg 2', postalCode: '54321', city: 'Musterstadt', email: 'info@uebernahme-e2e.example' },
		})).json()
	})

	test.afterAll(async ({ request }) => {
		await api.resetBook(request)
	})

	async function issueInvoice(request, cents, accountId) {
		const draft = await (await api.raw(request, 'POST', '/invoices', {
			data: { debtorId: debtor.id, issueDate: TODAY, deliveryDate: TODAY, lines: [{ name: 'Hallenmiete', quantity: 1, unitCode: 'LS', unitPriceCents: cents, accountId }] },
		})).json()
		return (await api.raw(request, 'POST', `/invoices/${draft.id}/issue`, { data: {} })).json()
	}

	const detail = (request, id) => api.getJson(request, `/invoices/${id}`)

	test('Bezahlte Rechnung stornieren: die Stornorechnung nennt den Betrag zur Rückzahlung', async ({ request }) => {
		const invoice = await issueInvoice(request, 10000, income.id)
		const paid = await (await api.raw(request, 'POST', `/invoices/${invoice.id}/payments/manual`, { data: { date: TODAY, accountId: bank.id } })).json()
		expect(paid.status).toBe('paid')
		expect((await api.raw(request, 'POST', `/invoices/${invoice.id}/cancel`, { data: { reason: 'Falscher Betrag' } })).status()).toBe(200)

		cancelled = await detail(request, invoice.id)
		expect(cancelled.status).toBe('cancelled')
		credit = await detail(request, cancelled.creditInvoiceId)
		expect(credit.refundDueCents).toBe(10000)
	})

	test('Oberfläche: „Zahlung erfassen“ übernimmt die Zahlung in die neue Rechnung', async ({ page, request }) => {
		const replacement = await issueInvoice(request, 8000, other.id)
		expect((await detail(request, replacement.id)).creditSources).toEqual([
			{ invoiceId: cancelled.id, number: cancelled.number, issueDate: TODAY, availableCents: 10000 },
		])

		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Rechnungen')
		await visibleSection(page).locator('tbody tr', { hasText: replacement.number }).click()
		await page.getByRole('dialog').getByRole('button', { name: 'Zahlung erfassen' }).click()

		const pay = page.getByRole('dialog').filter({ hasText: `Zahlung zu ${replacement.number} erfassen` }).last()
		await pay.getByTestId('invoice-pay-tab-credit').click()
		// Die einzige Quelle ist vorgewählt, der Betrag ist der offene Rest.
		await expect(pay.getByRole('option', { name: new RegExp(cancelled.number) })).toHaveAttribute('aria-selected', 'true')
		await pay.getByRole('button', { name: 'Zahlung buchen' }).click()

		await expect(page.getByRole('dialog').getByText(`übernommen aus ${cancelled.number}`)).toBeVisible()

		const after = await detail(request, replacement.id)
		expect(after.status).toBe('paid')
		expect(after.payments).toHaveLength(1)
		expect(after.payments[0]).toMatchObject({ amountCents: 8000, bankTxId: null, sourceInvoiceId: cancelled.id, sourceNumber: cancelled.number })

		// Gebucht ist nur die Verschiebung zwischen den Erlöskonten, ohne Geldkonto.
		const journal = (await api.getJson(request, '/journal')).find((entry) => entry.journal.id === after.payments[0].journalId)
		expect(journal, 'Buchungssatz der Umbuchung').toBeTruthy()
		const lines = journal.lines.map((l) => ({ accountId: l.accountId, debitCents: l.debitCents, creditCents: l.creditCents }))
		expect(lines).toEqual([
			{ accountId: income.id, debitCents: 8000, creditCents: 0 },
			{ accountId: other.id, debitCents: 0, creditCents: 8000 },
		])

		// Zurückzuzahlen ist nur noch der Rest; beide Seiten verweisen aufeinander.
		const creditAfter = await detail(request, credit.id)
		expect(creditAfter.refundDueCents).toBe(2000)
		expect(creditAfter.transfersOut).toEqual([{ invoiceId: replacement.id, number: replacement.number, amountCents: 8000 }])
	})

	test('Die ursprüngliche Zahlung lässt sich erst nach der Übernahme zurücknehmen', async ({ request }) => {
		const original = cancelled.payments[0]
		const blocked = await api.raw(request, 'DELETE', `/invoices/${cancelled.id}/payments/${original.id}`)
		expect(blocked.status()).toBe(409)
		expect((await blocked.json()).message).toContain('gleicht inzwischen eine andere Rechnung aus')
		// Auch über die Buchung selbst nicht.
		expect((await api.raw(request, 'DELETE', `/journal/${original.journalId}`)).status()).toBe(409)
		expect((await detail(request, cancelled.id)).payments).toHaveLength(1)

		const target = (await detail(request, credit.id)).transfersOut[0]
		const transfer = (await detail(request, target.invoiceId)).payments[0]
		const reverted = await (await api.raw(request, 'DELETE', `/invoices/${target.invoiceId}/payments/${transfer.id}`)).json()
		expect(reverted.remainingCents).toBe(8000)
		expect((await detail(request, credit.id)).refundDueCents).toBe(10000)

		expect((await api.raw(request, 'DELETE', `/invoices/${cancelled.id}/payments/${original.id}`)).status()).toBe(200)
	})
})
