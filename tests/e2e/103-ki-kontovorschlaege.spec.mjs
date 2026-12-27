import { expect, test } from '@playwright/test'
import { lastPrompt, runAiTasks, startFakeAi, stopFakeAi } from './fixtures/fake-ai.mjs'
import { api, openApp, openSettingsPage, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// KI-Kontovorschläge für offene Bankumsätze (#5):
//   - ab Werk aus, eingeschaltet wird nur mit bestätigtem Datenschutzhinweis
//   - gefragt wird auf Knopfdruck, gebucht erst nach Übernahme
//   - eine Regel entsteht nur auf Klick, eine IBAN geht nie an die KI
//   - ausgeschaltet verschwinden Knopf und Vorschläge

const IBAN = 'DE89370400440532013000'
const STATEMENT = [
	{ bookingDate: '2026-02-02', direction: 'DBIT', amountCents: 25000, counterparty: 'Hausverwaltung Süd', counterpartyIban: IBAN, purpose: `Miete Februar ${IBAN}` },
	{ bookingDate: '2026-02-03', direction: 'CRDT', amountCents: 1500, counterparty: 'Unklar GmbH', counterpartyIban: IBAN, purpose: 'Zahlung' },
]

const setEnabled = (request, enabled) => api.raw(request, 'PUT', '/ai-suggestions/settings', { data: { enabled, confirmed: enabled } })
const status = async (request) => (await api.raw(request, 'GET', '/ai-suggestions/settings')).json()

async function openUnassigned(page) {
	await openApp(page, USERS.buchhalter)
	await switchTab(page, 'Buchungen')
	const section = visibleSection(page)
	await section.getByRole('button', { name: 'Zuzuordnen' }).click()
	await expect(section.getByText('Hausverwaltung Süd').first()).toBeVisible()
	return section
}

test.describe('KI-Kontovorschläge (#5)', () => {
	test.setTimeout(90000)

	test.beforeAll(async ({ request }) => {
		await startFakeAi()
		// Nextcloud merkt sich die verfügbaren Aufgabentypen eine Weile.
		await expect.poll(async () => (await status(request)).available, { timeout: 80000, intervals: [2000] }).toBe(true)
	})

	test.beforeEach(async ({ request }) => {
		await setEnabled(request, false)
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await api.importCamtStatement(request, STATEMENT)
	})

	test.afterAll(async ({ request }) => {
		await setEnabled(request, false)
		await api.resetBook(request)
		await stopFakeAi()
	})

	test('eingeschaltet wird nur mit bestätigtem Datenschutzhinweis', async ({ page, request }) => {
		const refused = await api.raw(request, 'PUT', '/ai-suggestions/settings', { data: { enabled: true } })
		expect(refused.status()).toBe(400)

		await openSettingsPage(page, USERS.admin)
		const card = page.getByTestId('settings-ai-suggestions')
		const dialog = page.getByRole('dialog', { name: 'KI-Kontovorschläge einschalten?' })

		await card.getByText('KI nach Konten fragen').click()
		await expect(dialog).toContainText('Namen von Mitgliedern')
		await dialog.getByRole('button', { name: 'Abbrechen' }).click()
		await expect(dialog).toBeHidden()
		expect((await status(request)).enabled).toBe(false)

		await card.getByText('KI nach Konten fragen').click()
		await dialog.getByRole('button', { name: 'Bestätigen und einschalten' }).click()
		await expect(card).toContainText('Datenschutzhinweis bestätigt von admin')
		expect((await status(request)).enabled).toBe(true)
	})

	test('Vorschlag holen, übernehmen und erst auf Klick eine Regel anlegen', async ({ page, request }) => {
		await setEnabled(request, true)
		const section = await openUnassigned(page)

		await section.getByRole('button', { name: 'KI-Vorschläge holen (2 Umsätze)' }).click()
		await expect(section.getByTestId('vbh-ai-ask')).toBeHidden()
		await runAiTasks()

		const chip = section.getByRole('button', { name: /KI-Vorschlag: 5000/ })
		await expect(chip).toHaveCount(1, { timeout: 30000 })
		await expect(section.getByText('Für 1 Umsatz fand die KI kein passendes Konto.')).toBeVisible()
		expect(await api.listTransactions(request, { status: 'assigned' })).toHaveLength(0)

		const prompt = await lastPrompt()
		expect(prompt).toContain('Miete Februar [IBAN]')
		expect(prompt).not.toContain(IBAN)

		await chip.click()
		const offer = section.getByTestId('vbh-ai-rule-offer')
		await expect(offer).toContainText('Hausverwaltung Süd')
		const [assigned] = await api.listTransactions(request, { status: 'assigned' })
		expect(assigned.contraAccountId).toBe((await api.accountByNumber(request, '5000')).id)
		expect(await api.listRules(request)).toHaveLength(0)

		await offer.getByRole('button', { name: 'Regel anlegen' }).click()
		await expect(offer).toBeHidden()
		await expect.poll(async () => (await api.listRules(request)).map((r) => r.matchValue)).toEqual(['Hausverwaltung Süd'])
	})

	test('ausgeschaltet gibt es weder Knopf noch Vorschläge', async ({ page, request }) => {
		await setEnabled(request, true)
		let section = await openUnassigned(page)
		await section.getByTestId('vbh-ai-ask').click()
		await expect(section.getByTestId('vbh-ai-ask')).toBeHidden()
		await runAiTasks()
		await expect(section.getByRole('button', { name: /KI-Vorschlag: 5000/ })).toHaveCount(1, { timeout: 30000 })

		await setEnabled(request, false)
		const loaded = page.waitForResponse((r) => r.url().endsWith('/api/ai-suggestions'))
		section = await openUnassigned(page)
		await loaded
		await expect(section.getByTestId('vbh-ai-bar')).toHaveCount(0)
		await expect(section.getByRole('button', { name: /KI-Vorschlag/ })).toHaveCount(0)

		// Beim Ausschalten sind die Anfragen gelöscht: wieder an, ist alles offen.
		await setEnabled(request, true)
		const overview = await (await api.raw(request, 'GET', '/ai-suggestions', { user: USERS.buchhalter })).json()
		expect(overview).toEqual({ active: true, suggestions: {}, pending: [], unanswered: [], failed: [] })
	})

	test('Kassenprüfer dürfen die KI nicht fragen', async ({ request }) => {
		await setEnabled(request, true)
		const resp = await api.raw(request, 'POST', '/ai-suggestions', { user: USERS.revisor, data: { transactionIds: [1] } })
		expect(resp.status()).toBe(403)
	})
})
