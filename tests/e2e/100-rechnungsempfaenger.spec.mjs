import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, INCOME_ACCOUNT, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Rechnungsempfänger ohne Umweg über eine Rechnung pflegen (#458): Liste im
// Reiter Rechnungen, und im Editor der Hinweis, wenn die Mitglieder-Akte eine
// andere Adresse nennt als der daraus angelegte Empfänger.

const unique = Date.now().toString(36)

async function json(response) {
	expect(response.ok(), await response.text()).toBeTruthy()
	return response.json()
}

async function openRecipients(page, user) {
	await openApp(page, user)
	await switchTab(page, 'Rechnungen')
	await visibleSection(page).getByRole('tab', { name: 'Empfänger', exact: true }).click()
	return visibleSection(page)
}

test.describe('Rechnungsempfänger', () => {
	let bank
	let income

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		bank = await api.accountByNumber(request, BANK_ACCOUNT)
		income = await api.accountByNumber(request, INCOME_ACCOUNT)
		await api.updateAccount(request, bank.id, { ...bank, iban: BANK_ACCOUNT_IBAN })
		await api.updateSettings(request, { membership_enabled: '1', invoice_module_active: '1', invoice_account_id: bank.id })
	})

	const createDebtor = async (request, data) => json(await api.raw(request, 'POST', '/debtors', { data: { kind: 'organisation', ...data } }))
	const createDraft = async (request, debtorId) => json(await api.raw(request, 'POST', '/invoices', {
		data: { debtorId, lines: [{ name: 'Hallenmiete', quantity: 1, unitCode: 'LS', unitPriceCents: 1000, accountId: income.id }] },
	}))

	test('Buchhalter sucht, ändert und löscht Empfänger in der Liste', async ({ page, request }) => {
		const name = `Listenstudio ${unique}`
		const debtor = await createDebtor(request, { name, street: 'Weg 2', postalCode: '54321', city: 'Musterstadt' })
		await createDebtor(request, { name: `Anderer ${unique}`, city: 'Fernort' })

		const section = await openRecipients(page, USERS.buchhalter)
		await section.getByRole('searchbox', { name: 'Empfänger durchsuchen' }).fill(name)
		const rows = section.locator('.vbh-debtor-table tbody tr')
		await expect(rows).toHaveCount(1)
		await expect(rows).toContainText('Weg 2')

		await rows.getByRole('button', { name: `${name} bearbeiten` }).click()
		const dialog = page.getByRole('dialog', { name: 'Empfänger bearbeiten' })
		await dialog.getByLabel('Straße und Hausnummer').fill('Neue Allee 9')
		await dialog.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(dialog).toBeHidden()
		await expect(rows).toContainText('Neue Allee 9')
		expect((await api.getJson(request, `/debtors/${debtor.id}`)).street).toBe('Neue Allee 9')

		await rows.getByRole('button', { name: `${name} löschen` }).click()
		await page.getByRole('dialog', { name: 'Empfänger löschen?' }).getByRole('button', { name: 'Löschen', exact: true }).click()
		await expect(rows).toHaveCount(0)
		await expect(section.getByText('Kein Empfänger passt zur Suche.')).toBeVisible()
		expect((await api.raw(request, 'GET', `/debtors/${debtor.id}`)).status()).toBe(404)
	})

	test('ein Empfänger mit Entwurf bleibt stehen, die App sagt warum', async ({ page, request }) => {
		const name = `Entwurfsstudio ${unique}`
		const debtor = await createDebtor(request, { name })
		const draft = await createDraft(request, debtor.id)

		const section = await openRecipients(page, USERS.buchhalter)
		await section.getByRole('button', { name: `${name} löschen` }).click()
		await page.getByRole('dialog', { name: 'Empfänger löschen?' }).getByRole('button', { name: 'Löschen', exact: true }).click()
		await expect(page.getByText('Der Empfänger wird noch in einem Rechnungsentwurf verwendet.')).toBeVisible()
		await expect(section.getByRole('button', { name: `${name} löschen` })).toBeVisible()
		await api.raw(request, 'DELETE', `/invoices/${draft.id}`)
	})

	test('ein Revisor sieht die Liste ohne Knöpfe zum Ändern', async ({ page, request }) => {
		const name = `Revisorstudio ${unique}`
		await createDebtor(request, { name })
		const section = await openRecipients(page, USERS.revisor)
		await expect(section.locator('.vbh-debtor-table')).toContainText(name)
		await expect(section.getByRole('button', { name: `${name} bearbeiten` })).toHaveCount(0)
		await expect(section.getByRole('button', { name: 'Neuer Empfänger' })).toHaveCount(0)
	})

	test('nach einem Umzug bietet der Editor die Adresse aus der Mitglieder-Akte an', async ({ page, request }) => {
		const member = await json(await api.raw(request, 'POST', '/members', {
			data: { memberType: 'person', firstName: 'Umzug', lastName: unique, street: 'Alter Weg 1', postalCode: '12345', city: 'Altstadt' },
		}))
		const debtor = await json(await api.raw(request, 'POST', `/debtors/from-member/${member.id}`))
		expect(debtor.street).toBe('Alter Weg 1')
		await json(await api.raw(request, 'PUT', `/members/${member.id}`, {
			data: { ...member, street: 'Neuer Weg 2', postalCode: '54321', city: 'Neustadt' },
		}))
		const draft = await createDraft(request, debtor.id)

		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Rechnungen')
		const section = visibleSection(page)
		await section.locator('.vbh-inv-row', { hasText: `Umzug ${unique}` }).click()

		const hint = section.locator('.vbh-debtor-moved')
		await expect(hint).toContainText('Neuer Weg 2 · 54321 Neustadt')
		await hint.getByRole('button', { name: 'Adresse übernehmen' }).click()
		await expect(hint).toHaveCount(0)
		await expect(section.locator('.vbh-debtor-address')).toHaveText('Neuer Weg 2 · 54321 Neustadt')
		const saved = await api.getJson(request, `/debtors/${debtor.id}`)
		expect([saved.street, saved.postalCode, saved.city]).toEqual(['Neuer Weg 2', '54321', 'Neustadt'])
		await api.raw(request, 'DELETE', `/invoices/${draft.id}`)
	})

	test('ein Entwurf zeigt seinen Empfänger, auch wenn die Liste ihn nicht enthält', async ({ page, request }) => {
		// Die Liste liefert höchstens 200 Empfänger (DebtorMapper::search). Statt 201 anzulegen, fehlt er hier in der Antwort.
		const name = `Hintenstudio ${unique}`
		const debtor = await createDebtor(request, { name, street: 'Weg 201', postalCode: '54321', city: 'Musterstadt' })
		const draft = await createDraft(request, debtor.id)
		await page.route(/\/api\/debtors(\?|$)/, async (route) => {
			const response = await route.fetch()
			await route.fulfill({ response, json: (await response.json()).filter((d) => d.id !== debtor.id) })
		})

		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Rechnungen')
		const section = visibleSection(page)
		await section.locator('.vbh-inv-row', { hasText: name }).click()
		await expect(section.locator('.vbh-debtor-address')).toHaveText('Weg 201 · 54321 Musterstadt')
		await expect(section.locator('.vbh-debtor-select')).toContainText(name)
		await api.raw(request, 'DELETE', `/invoices/${draft.id}`)
	})
})
