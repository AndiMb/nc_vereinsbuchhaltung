import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, INCOME_ACCOUNT, openApp, selectPeriod, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Finanzplan „Ist aus“ einem Dimensionswert (Issue #381): das Ist kommt aus
// einem Wert wie „Budgetjahr 2028“ über alle Buchungszeiträume; was der
// Zeitraum bucht, aber nicht zuordnet, steht im Block „Nicht zugeordnet“.
// Wie 89/90 räumt die Spec am Ende alles ab und schaltet das Modul aus, damit
// die Specs 71–76 wieder genau eine Dimension sehen.

const DIMENSION = 'Budgetjahr'
const UNASSIGNED_TEXT = 'Beiträge ohne Zuordnung E2E'
const ASSIGNED_TEXT = 'Beiträge Budgetjahre E2E'

const post = async (request, path, data) => (await api.raw(request, 'POST', path, { expectOk: true, data })).json()

async function setModule(request, enabled) {
	await api.updateSettings(request, { cost_centers_enabled: enabled ? '1' : '0' })
}

test.describe('Finanzplan: Ist aus Dimensionswert', () => {
	let period // laufender Zeitraum P: hier liegen die Buchungen
	let next // Zeitraum P+1: hier liegt der Planwert
	let value2028

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await setModule(request, true)

		await post(request, '/dimensions', { name: DIMENSION, singular: DIMENSION })
		const dimension = (await api.getJson(request, '/dimensions')).find((d) => d.name === DIMENSION)
		const value2027 = await post(request, '/booking-cost-centers', { code: '2027', name: 'Budget 2027', dimensionId: dimension.id })
		value2028 = await post(request, '/booking-cost-centers', { code: '2028', name: 'Budget 2028', dimensionId: dimension.id })

		const today = new Date().toISOString().slice(0, 10)
		period = await api.periodIdForDate(request, today)
		// Der Folgezeitraum kann aus einem früheren Spec schon da sein.
		const periods = await api.listPeriods(request)
		const current = periods.find((p) => p.id === period)
		next = periods.find((p) => p.startDate > current.endDate)
		if (!next) {
			next = await (await api.raw(request, 'POST', '/periods', { expectOk: true })).json()
		}

		const [bank, income] = await api.accountsByNumber(request, BANK_ACCOUNT, INCOME_ACCOUNT)
		// 960 € Einnahme, je 480 € auf 2027 und 2028.
		await post(request, '/journal', {
			date: today,
			description: ASSIGNED_TEXT,
			lines: [
				{ accountId: bank.id, debit: 960, credit: 0 },
				{ accountId: income.id, debit: 0, credit: 960, allocations: [{ costCenterId: value2027.id, amount: 480 }, { costCenterId: value2028.id, amount: 480 }] },
			],
		})
		// 100 € Einnahme ganz ohne Zuordnung.
		await post(request, '/journal', {
			date: today,
			description: UNASSIGNED_TEXT,
			lines: [
				{ accountId: bank.id, debit: 100, credit: 0 },
				{ accountId: income.id, debit: 0, credit: 100 },
			],
		})
		await post(request, '/budget', { accountId: income.id, period: next.id, amount: 480 })
	})

	test.afterAll(async ({ request }) => {
		try {
			await api.resetBook(request)
		} finally {
			await setModule(request, false)
		}
	})

	test('API: Ist aus dem Wert über alle Zeiträume, Nicht zugeordnet im Buchungszeitraum', async ({ request }) => {
		const income = await api.accountByNumber(request, INCOME_ACCOUNT)

		const other = await api.getJson(request, `/budget?period=${next.id}&source=${value2028.id}`)
		expect(other.comparison).toBeNull()
		expect(other.source.valueName).toBe('Budget 2028')
		expect(other.source.dimensionName).toBe(DIMENSION)
		expect(other.rows.find((r) => r.accountId === income.id).actualSum).toBe(480)

		const own = await api.getJson(request, `/budget?period=${period}&source=${value2028.id}`)
		expect(own.unallocated.income).toBe(100)
		expect(own.unallocated.accounts.map((a) => [a.accountId, a.amount])).toEqual([[income.id, 100]])

		const lines = await api.getJson(request, `/budget/unallocated?period=${period}&source=${value2028.id}`)
		expect(lines.lines.map((l) => l.description)).toEqual([UNASSIGNED_TEXT])
	})

	test('API: unbekannter Wert ergibt 404', async ({ request }) => {
		const resp = await api.raw(request, 'GET', `/budget?period=${period}&source=999999`, { expectOk: false })
		expect(resp.status()).toBe(404)
	})

	test('Oberfläche: Ist aus wählen, Nicht zugeordnet aufklappen, danach beim Zeitraumwechsel zurücksetzen', async ({ page }) => {
		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Berichte')
		const section = visibleSection(page)
		await section.getByRole('button', { name: 'Finanzplan', exact: true }).click()

		const sourceSelect = section.locator('.vbh-budget-source')
		await expect(sourceSelect).toContainText('Buchungen des Zeitraums')
		// Per Tastatur wie pickNcSelectOption (kein Placeholder: erst den Umschalter öffnen, dann ins Suchfeld tippen):
		// Mausklicks auf die Option fängt je nach Version das Floating-Label-Markup ab.
		await sourceSelect.locator('.vs__dropdown-toggle').click()
		await page.keyboard.type('2028', { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: `${DIMENSION}: 2028 Budget 2028 (alle Buchungszeiträume)` }).waitFor()
		await page.keyboard.press('Enter')

		await expect(section.locator('h4', { hasText: `Ist aus ${DIMENSION}: 2028 Budget 2028` })).toBeVisible()
		const block = section.locator('.vbh-budget-unallocated')
		await expect(block.getByRole('heading', { name: /Nicht zugeordnet \(gebucht in / })).toBeVisible()
		await expect(block.locator('.vbh-total.pos strong')).toContainText('100,00')

		// Die Zeilen kommen erst beim Aufklappen des Kontos.
		await block.locator('tr.vbh-ccrow').first().click()
		await expect(block.getByText(UNASSIGNED_TEXT)).toBeVisible()
		await expect(block.getByText(ASSIGNED_TEXT)).toHaveCount(0)

		// Ohne Vergleich im Modus „Ist aus …“.
		await expect(section.locator('.vbh-budget-compare-period', { hasText: 'Vergleich mit' }).locator('.vs--disabled')).toBeVisible()

		// Anderer Zeitraum: zurück auf die Buchungen des Zeitraums.
		await selectPeriod(page, next.label)
		await expect(section.locator('.vbh-budget-unallocated')).toHaveCount(0)
		await expect(section.locator('.vbh-budget-source')).toContainText('Buchungen des Zeitraums')
		await expect(section.locator('h4', { hasText: 'Ist aus ' })).toHaveCount(0)
	})
})
