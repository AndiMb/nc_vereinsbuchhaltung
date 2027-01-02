import { expect, test } from '@playwright/test'
import { startMailCapture, stopMailCapture, waitForMailsTo } from './fixtures/mail-capture.mjs'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, BELEG_PNG, openApp, openSettingsPage, pickNcSelectOption, skipBookingTour, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'
import { textPdf } from './fixtures/textPdf.mjs'

// Rechnungen zur Zahlung durch den Verein (#498): ein Nextcloud-Konto ohne
// Rolle und ohne Mitglied reicht Dokument und Projekt ein. Buchhaltung ergänzt
// die Angaben, ein Verwalter gibt frei, überwiesen wird an den Rechnungssteller.
//
// Einreichen dürfen test4 (ohne Rolle) und test1 (Verwalter); test5 bleibt ohne
// Freischaltung. Verwalter sind admin und test1, Buchhalter ist test2.

const SUPPLIER_IBAN = 'DE02120300000000202051'
const TODAY = new Date().toISOString().slice(0, 10)
const EMAILS = {
	[USERS.ohneRolle]: 'test4.rechnung@example.org',
	[USERS.buchhalter]: 'test2.rechnung@example.org',
	[USERS.verwalter]: 'test1.rechnung@example.org',
}
const DETAILS = { amount: '450.00', supplier: 'Stadthalle GmbH', expenseDate: '2026-01-10' }

test.describe.configure({ mode: 'serial' })

async function invoices(request) {
	return (await (await api.listReimbursements(request)).json()).items.filter((i) => i.kind === 'invoice')
}

async function invoice(request, project) {
	return (await invoices(request)).find((i) => i.project === project)
}

async function openAuslagen(page, user) {
	await openApp(page, user, { booted: true })
	await switchTab(page, 'Buchungen')
	await visibleSection(page).locator('.vbh-subtabs').getByRole('button', { name: 'Auslagen' }).click()
}

const chip = (page, name) => visibleSection(page).locator('.vbh-reimb-staff .vbh-chip', { hasText: new RegExp(`^${name}\\s*\\d`) })

test.describe('Rechnungen einreichen', () => {
	let expense
	let costCenter

	test.beforeAll(async ({ request }) => {
		test.setTimeout(120000)
		await api.resetBook(request)
		expense = (await api.seedDefaultAccounts(request)).find((a) => a.type === 'expense')
		await api.updateSettings(request, { reimbursement_enabled: '0', cost_centers_enabled: '1' })
		costCenter = await (await api.raw(request, 'POST', '/booking-cost-centers', { data: { code: 'KON', name: 'Konzerte' } })).json()
		for (const [uid, email] of Object.entries(EMAILS)) { await api.setUserEmail(request, uid, email) }
		await startMailCapture()
	})

	test.afterAll(async ({ request }) => {
		await stopMailCapture()
		await api.saveInvoiceSubmissionSettings(request, { enabled: false }, { expectOk: false })
		await api.updateSettings(request, { cost_centers_enabled: '0' }, { expectOk: false })
		await api.resetBook(request)
	})

	// --- Berechtigung --------------------------------------------------------

	test('ab Werk kommt niemand hinein, auch kein Verwalter', async ({ request }) => {
		for (const user of [USERS.ohneRolle, USERS.buchhalter, USERS.admin]) {
			expect((await api.raw(request, 'GET', '/invoice-submissions', { user })).status()).toBe(403)
			expect((await api.submitInvoice(request, { user, project: 'X', expectOk: false })).status()).toBe(403)
		}
	})

	test('nur Verwalter legen fest, wer einreichen darf', async ({ request }) => {
		for (const user of [USERS.ohneRolle, USERS.revisor, USERS.buchhalter]) {
			expect((await api.raw(request, 'GET', '/reimbursements/submission-settings', { user })).status()).toBe(403)
			expect((await api.saveInvoiceSubmissionSettings(request, { users: [user] }, { user, expectOk: false })).status()).toBe(403)
		}
		const unknown = await api.saveInvoiceSubmissionSettings(request, { users: ['gibtesnicht'] }, { expectOk: false })
		expect(unknown.status()).toBe(400)
	})

	test('der Verwalter schaltet Nutzer in den Einstellungen frei', async ({ page, request }) => {
		await api.saveInvoiceSubmissionSettings(request, { users: [USERS.verwalter] })
		await openSettingsPage(page, USERS.admin)
		const card = page.locator('#settings-section_auslagen .vbh-invsettings')
		await expect(card).toContainText('test1')
		const input = card.getByLabel('Nutzer, die einreichen dürfen')
		await input.click()
		await input.pressSequentially('test4', { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: 'test4' }).first().waitFor()
		await input.press('Enter')
		await card.getByRole('button', { name: 'Speichern' }).click()
		const password = page.getByRole('dialog').locator('input[type="password"]')
		await expect(async () => {
			if (await password.isVisible()) {
				await password.fill('admin')
				await password.press('Enter')
			}
			const saved = await api.getJson(request, '/reimbursements/submission-settings')
			expect(saved.users).toEqual([USERS.verwalter, USERS.ohneRolle])
		}).toPass({ timeout: 15000 })
	})

	// --- Einreichen ------------------------------------------------------------

	test('Dokument und Projekt genügen; ohne Rolle gibt es nur diesen Bereich', async ({ page, request }) => {
		await openApp(page, USERS.ohneRolle)
		await page.getByRole('button', { name: 'Rechnung einreichen' }).click()
		const dialog = page.getByRole('dialog', { name: 'Rechnung einreichen' })
		await expect(dialog).toContainText('darf noch nicht bezahlt sein')
		await expect(dialog.getByRole('button', { name: 'Einreichen' })).toBeDisabled()
		await dialog.getByLabel('Projekt').fill('Sommerkonzert')
		await dialog.getByLabel('Kostenstelle (freiwillig)').selectOption({ label: 'KON Konzerte' })
		await dialog.locator('input[type="file"][multiple]').setInputFiles([
			{ name: 'rechnung.png', mimeType: 'image/png', buffer: BELEG_PNG },
			{ name: 'vertrag.pdf', mimeType: 'application/pdf', buffer: textPdf(['Mietvertrag Stadthalle']) },
		])
		await dialog.getByRole('button', { name: 'Einreichen' }).click()
		await expect(dialog).toBeHidden()

		await expect(page.locator('.vbh-invsub-row', { hasText: 'Sommerkonzert' })).toContainText('wartet auf Freigabe')
		await expect(page.locator('.vbh-invsub-summary')).toHaveText('1 offen · 0 bezahlt')
		expect(await invoice(request, 'Sommerkonzert')).toMatchObject({ amountCents: 0, costCenterId: costCenter.id, missing: ['amount', 'supplier', 'expenseDate'] })

		await waitForMailsTo(EMAILS[USERS.buchhalter])
		await waitForMailsTo(EMAILS[USERS.verwalter])
	})

	test('die Freischaltung öffnet weder die Buchhaltung noch fremde Einreichungen', async ({ request }) => {
		const own = await invoice(request, 'Sommerkonzert')
		const foreign = await (await api.submitInvoice(request, { user: USERS.verwalter, project: 'Vereinsheim' })).json()
		const fileId = foreign.files[0].id
		const user = USERS.ohneRolle

		for (const path of ['/reimbursements', `/reimbursements/${own.id}`, `/reimbursements/${own.id}/transfer`, '/journal', '/accounts', '/members']) {
			expect((await api.raw(request, 'GET', path, { user })).status(), path).toBe(403)
		}
		expect((await api.updateInvoiceDetails(request, own.id, DETAILS, { user, expectOk: false })).status()).toBe(403)
		expect((await api.approveReimbursement(request, own.id, { user, expectOk: false })).status()).toBe(403)

		expect((await api.raw(request, 'GET', `/invoice-submissions/${foreign.id}`, { user })).status()).toBe(404)
		expect((await api.raw(request, 'GET', `/invoice-submissions/${foreign.id}/receipts/${fileId}/view`, { user })).status()).toBe(404)
		// Die eigene Nummer mit der Datei einer fremden Einreichung hilft auch nicht.
		expect((await api.raw(request, 'GET', `/invoice-submissions/${own.id}/receipts/${fileId}/view`, { user })).status()).toBe(404)
		expect((await api.raw(request, 'POST', `/invoice-submissions/${foreign.id}/withdraw`, { user })).status()).toBe(404)

		const list = await (await api.raw(request, 'GET', '/invoice-submissions', { user })).json()
		expect(list.items.map((i) => i.project)).toEqual(['Sommerkonzert'])
		const detail = await (await api.raw(request, 'GET', `/invoice-submissions/${own.id}`, { user })).json()
		expect(detail).not.toHaveProperty('iban')
		expect(JSON.stringify(detail.history)).not.toContain('actorUid')
	})

	// --- Ergänzen und freigeben --------------------------------------------------

	test('der Buchhalter ergänzt die Angaben, freigeben kann er nicht', async ({ page, request }) => {
		const { id } = await invoice(request, 'Sommerkonzert')
		const early = await api.approveReimbursement(request, id, { expectOk: false })
		expect(early.status()).toBe(400)

		await openAuslagen(page, USERS.buchhalter)
		await expect(chip(page, 'Zu prüfen')).toHaveClass(/active/)
		const row = visibleSection(page).locator('tr.vbh-reimb-row', { hasText: 'Sommerkonzert' })
		await expect(row).toContainText('Angaben fehlen')
		await row.click()
		const dialog = page.getByRole('dialog', { name: /Rechnung AUSL-\d{4}-\d{4} von/ })
		await expect(dialog).toContainText('Vor der Freigabe fehlen noch: Betrag, Rechnungssteller, Rechnungsdatum')
		await dialog.getByRole('button', { name: 'Angaben bearbeiten' }).click()

		const form = page.getByRole('dialog', { name: 'Angaben bearbeiten' })
		// Das Dokument steht neben den Feldern, das zweite einen Klick weiter;
		// schon Eingetragenes bleibt beim Wechsel stehen.
		const preview = form.getByRole('region', { name: 'Belegvorschau' })
		await expect(preview.getByRole('img', { name: 'rechnung.png' })).toBeVisible()
		expect(await preview.getByRole('img', { name: 'rechnung.png' }).evaluate((img) => img.naturalWidth)).toBeGreaterThan(0)
		await form.getByLabel('Fällig am').fill('2026-01-20')
		await form.getByRole('button', { name: 'vertrag.pdf' }).click()
		await expect(preview.locator('iframe[title="vertrag.pdf"]')).toHaveAttribute('src', /^blob:/)
		await expect(form.getByLabel('Fällig am')).toHaveValue('2026-01-20')
		const [field, doc] = [await form.getByLabel('Rechnungssteller').boundingBox(), await preview.boundingBox()]
		expect(doc.x).toBeGreaterThan(field.x + field.width)

		await page.setViewportSize({ width: 390, height: 800 })
		await expect(preview).toHaveCount(0)
		await expect(form.getByRole('link', { name: 'rechnung.png' })).toBeVisible()
		await page.setViewportSize({ width: 1280, height: 720 })
		await form.getByLabel(/^Betrag/).fill('450,00')
		await form.getByLabel('Rechnungssteller').fill('Stadthalle GmbH')
		await form.getByLabel('Rechnungsdatum').fill('2026-01-10')
		await form.getByLabel('Rechnungsnummer').fill('RE 4711')
		await form.getByRole('button', { name: 'Speichern' }).click()
		await expect(form).toBeHidden()

		await expect(dialog).toContainText('450,00')
		await expect(dialog).toContainText('hat Angaben geändert')
		await expect(dialog.getByRole('button', { name: 'Freigeben' })).toHaveCount(0)
		expect((await api.approveReimbursement(request, id, { user: USERS.buchhalter, expectOk: false })).status()).toBe(403)
	})

	test('niemand gibt die eigene Rechnung frei, auch kein Verwalter', async ({ request }) => {
		const { id } = await invoice(request, 'Vereinsheim')
		await api.updateInvoiceDetails(request, id, DETAILS)
		expect((await api.approveReimbursement(request, id, { user: USERS.verwalter, expectOk: false })).status()).toBe(403)
	})

	test('eine Freigabe gilt nur für den gesehenen Stand', async ({ request }) => {
		const { id } = await invoice(request, 'Vereinsheim')
		const seen = (await (await api.getReimbursement(request, id)).json()).revision
		await api.updateInvoiceDetails(request, id, { amount: '999.00' }, { user: USERS.buchhalter })

		const stale = await api.raw(request, 'POST', `/reimbursements/${id}/approve`, { data: { revision: seen } })
		expect(stale.status()).toBe(400)
		expect((await stale.json()).message).toContain('inzwischen geändert')
	})

	test('ein neuer Betrag nach der Freigabe hebt sie auf, die IBAN nicht', async ({ request }) => {
		const { id } = await invoice(request, 'Sommerkonzert')
		await api.approveReimbursement(request, id)
		const changed = await (await api.updateInvoiceDetails(request, id, { amount: '460.00' }, { user: USERS.buchhalter })).json()
		expect(changed).toMatchObject({ status: 'submitted', openItemId: null })
		expect((await api.getJson(request, '/open-items')).filter((i) => i.reimbursementId === id)).toEqual([])

		await api.approveReimbursement(request, id)
		const withIban = await (await api.updateInvoiceDetails(request, id, { iban: SUPPLIER_IBAN }, { user: USERS.buchhalter })).json()
		expect(withIban.status).toBe('approved')
		expect(JSON.stringify(withIban.history)).not.toContain(SUPPLIER_IBAN)

		const mails = await waitForMailsTo(EMAILS[USERS.ohneRolle])
		expect(mails.some((m) => /freigegeben/.test(m.subject))).toBe(true)
	})

	// --- Überweisen ----------------------------------------------------------------

	test('„Zu überweisen“ zeigt Summe und Fälligkeit, die Überweisung das Dokument', async ({ page, request }) => {
		const { id, number } = await invoice(request, 'Sommerkonzert')
		await openAuslagen(page, USERS.buchhalter)
		await chip(page, 'Zu überweisen').click()
		await expect(visibleSection(page).locator('.vbh-reimb-sum')).toContainText(/460,00.*1 überfällig/s)
		const row = visibleSection(page).locator('tr.vbh-reimb-row', { hasText: 'Sommerkonzert' })
		await expect(row).toContainText('an Stadthalle GmbH')
		await row.getByRole('button', { name: `${number} überweisen` }).click()

		const dialog = page.getByRole('dialog', { name: 'Überweisung vorbereiten' })
		await expect(dialog.getByRole('link', { name: 'rechnung.png' })).toBeVisible()
		await expect(dialog).toContainText('hat die Bankverbindung nach der Freigabe eingetragen oder geändert')
		await expect(dialog).toContainText(`Rechnung RE 4711 - ${number}`)
		await expect(dialog).not.toContainText('Sommerkonzert')
		await dialog.getByRole('button', { name: 'Überweisung abgeschlossen' }).click()
		await expect(dialog).toBeHidden()
		await expect(chip(page, 'Zu überweisen')).toContainText('0')
		await expect(chip(page, 'Wartet auf Kontoumsatz')).toContainText('1')

		expect((await api.updateInvoiceDetails(request, id, { iban: '' }, { expectOk: false })).status()).toBe(400)
	})

	test('der Kontoumsatz bezahlt sie mit vorbelegter Kostenstelle', async ({ page, request }) => {
		const { id, number } = await invoice(request, 'Sommerkonzert')
		const bank = await api.accountByNumber(request, BANK_ACCOUNT)
		await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
		await api.importCamtStatement(request, [{ bookingDate: TODAY, direction: 'DBIT', amountCents: 46000, counterparty: 'Stadthalle GmbH', counterpartyIban: SUPPLIER_IBAN, purpose: `Rechnung RE 4711 - ${number}` }])

		await openApp(page, USERS.buchhalter, { booted: true })
		await switchTab(page, 'Buchungen')
		await visibleSection(page).locator('.vbh-subtabs').getByRole('button', { name: /^Zuzuordnen/ }).click()
		await visibleSection(page).getByRole('button', { name: `✓ Auslage ${number}` }).click()
		const dialog = page.getByRole('dialog', { name: 'Umsatz einer Auslage zuordnen' })
		await pickNcSelectOption(dialog, 'Konto wählen', expense.name)
		const sent = page.waitForRequest((r) => r.method() === 'POST' && r.url().includes(`/api/reimbursements/${id}/assign`))
		await dialog.getByRole('button', { name: 'Zuordnen und buchen' }).click()
		expect((await sent).postDataJSON().allocations).toEqual([{ costCenterId: costCenter.id, amount: 460 }])
		await expect(dialog).toBeHidden()

		expect((await invoice(request, 'Sommerkonzert')).status).toBe('paid')
		const mails = await waitForMailsTo(EMAILS[USERS.ohneRolle], { count: 2 })
		expect(mails.some((m) => /bezahlt/.test(m.subject))).toBe(true)
	})

	test('ohne Kontoumsatz bezahlt sie der Buchungsdialog, ebenfalls mit Kostenstelle', async ({ page, request }) => {
		const { id } = await invoice(request, 'Vereinsheim')
		await api.updateInvoiceDetails(request, id, { costCenterId: costCenter.id })
		await api.approveReimbursement(request, id)

		await openAuslagen(page, USERS.buchhalter)
		await chip(page, 'Zu überweisen').click()
		await visibleSection(page).locator('tr.vbh-reimb-row', { hasText: 'Vereinsheim' }).click()
		await page.getByRole('dialog', { name: /Rechnung AUSL-/ }).getByRole('button', { name: 'Ohne Kontoumsatz buchen' }).click()
		const dialog = page.getByRole('dialog')
		await skipBookingTour(dialog)
		await pickNcSelectOption(dialog, '– Kategorie wählen –', expense.name)
		const sent = page.waitForRequest((r) => r.method() === 'POST' && /\/api\/journal$/.test(new URL(r.url()).pathname))
		await dialog.getByRole('button', { name: 'Buchen', exact: true }).click()
		expect(JSON.stringify((await sent).postDataJSON())).toContain(`"costCenterId":${costCenter.id}`)
		await expect(page.getByRole('dialog')).toBeHidden()
		expect((await invoice(request, 'Vereinsheim')).status).toBe('paid')
	})

	// --- Nachverfolgen --------------------------------------------------------------

	test('ohne Freischaltung bleibt nur der Blick auf die eigenen Rechnungen', async ({ page, request }) => {
		await api.saveInvoiceSubmissionSettings(request, { enabled: false, users: [USERS.verwalter, USERS.ohneRolle] })
		expect((await api.submitInvoice(request, { user: USERS.ohneRolle, project: 'Zu spät', expectOk: false })).status()).toBe(403)

		await openApp(page, USERS.ohneRolle)
		await expect(page.locator('.vbh-invsub-summary')).toHaveText('0 offen · 1 bezahlt')
		await expect(page.getByRole('button', { name: 'Rechnung einreichen' })).toHaveCount(0)
		await page.locator('.vbh-invsub-row').click()
		const dialog = page.getByRole('dialog', { name: /Rechnung AUSL-/ })
		await expect(dialog).toContainText(/Bezahlt\s*am \d/)
		await expect(dialog.getByRole('link', { name: 'vertrag.pdf' })).toBeVisible()
		await expect(dialog.getByRole('button', { name: 'Rechnung zurückziehen' })).toHaveCount(0)
	})
})
