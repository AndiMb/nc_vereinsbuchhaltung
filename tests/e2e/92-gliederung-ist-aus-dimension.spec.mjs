import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, INCOME_ACCOUNT, openApp, selectPeriod, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Gliederungsbericht „Ist aus“ einem Dimensionswert (Issue #381, Teil B): wie
// im Finanzplan (Spec 91) kommt das Ist aus einem Wert wie „Budgetjahr 2028“
// über alle Buchungszeiträume; Spalten früherer Zeiträume entfallen, was der
// Zeitraum bucht, aber nicht zuordnet, steht im Block „Nicht zugeordnet“.
// Wie 91 räumt die Spec am Ende alles ab und schaltet das Modul aus.

const DIMENSION = 'Budgetjahr'
const TEMPLATE = 'Ist aus E2E'
const UNASSIGNED_TEXT = 'Beiträge ohne Zuordnung E2E'
const ASSIGNED_TEXT = 'Beiträge Budgetjahre E2E'

const post = async (request, path, data) => (await api.raw(request, 'POST', path, { expectOk: true, data })).json()

async function setModule(request, enabled) {
	await api.updateSettings(request, { cost_centers_enabled: enabled ? '1' : '0' })
}

test.describe('Gliederungsbericht: Ist aus Dimensionswert', () => {
	let period // laufender Zeitraum P: hier liegen die Buchungen
	let next // Zeitraum P+1 (für den Zeitraumwechsel)
	let value2028
	let templateId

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

		// Vorlage mit einer Spalte des Vorjahres: sie entfällt bei „Ist aus“.
		const created = await post(request, '/report-templates', {
			name: TEMPLATE,
			definition: {
				columns: [
					{ source: 'plan', periodOffset: 0 },
					{ source: 'actual', periodOffset: 0 },
					{ source: 'diff', periodOffset: 0 },
					{ source: 'actual', periodOffset: -1 },
				],
				sections: [{ levels: [{ by: 'type', footer: { label: 'Summe' } }, { by: 'account', depth: '0' }] }],
			},
		})
		templateId = created.id ?? created.template?.id
	})

	test.afterAll(async ({ request }) => {
		try {
			await api.resetBook(request)
		} finally {
			await setModule(request, false)
		}
	})

	test('API: Ist aus dem Wert, Vorjahresspalte entfällt, Nicht zugeordnet im Buchungszeitraum', async ({ request }) => {
		const income = await api.accountByNumber(request, INCOME_ACCOUNT)

		const report = await api.getJson(request, `/report/structured?template=${templateId}&period=${period}&source=${value2028.id}`)
		expect(report.columns.map((c) => c.source)).toEqual(['plan', 'actual', 'diff'])
		expect(report.hiddenColumns).toBe(1)
		expect(report.source.valueName).toBe('Budget 2028')
		const row = report.rows.find((r) => r.kind === 'account' && r.accountId === income.id)
		expect(row.values[1]).toBe(48000) // Zellen in Cent
		expect(report.unallocated.income).toBe(100)

		const plain = await api.getJson(request, `/report/structured?template=${templateId}&period=${period}`)
		expect(plain.columns).toHaveLength(4)
		expect(plain.hiddenColumns).toBe(0)
		expect(plain.source).toBeNull()
	})

	test('API: unbekannter Wert ergibt 404', async ({ request }) => {
		const resp = await api.raw(request, 'GET', `/report/structured?template=${templateId}&period=${period}&source=999999`, { expectOk: false })
		expect(resp.status()).toBe(404)
	})

	test('Oberfläche: Ist aus wählen, Hinweis, Nicht zugeordnet, CSV-Link', async ({ page }) => {
		await openApp(page, USERS.verwalter)
		const intro = page.getByRole('button', { name: 'Verstanden' })
		if (await intro.isVisible().catch(() => false)) { await intro.click() }
		await switchTab(page, 'Berichte')
		const section = visibleSection(page)
		await section.getByRole('button', { name: 'Gliederung', exact: true }).click()

		// Unsere Vorlage wählen (die Auswahl kennt auch die Standardvorlagen).
		const picker = section.locator('.vbh-structured-picker')
		await picker.locator('.vs__dropdown-toggle').click()
		await page.keyboard.type(TEMPLATE, { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: TEMPLATE }).first().waitFor()
		await page.keyboard.press('Enter')
		await expect(section.locator('.vbh-structured-table')).toBeVisible()

		const sourceSelect = section.locator('label.vbh-budget-source')
		await expect(sourceSelect).toContainText('Buchungen des Zeitraums')
		await sourceSelect.locator('.vs__dropdown-toggle').click()
		await page.keyboard.type('2028', { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: `${DIMENSION}: 2028 Budget 2028 (alle Buchungszeiträume)` }).waitFor()
		await page.keyboard.press('Enter')

		await expect(section.locator('h4', { hasText: `Ist aus ${DIMENSION}: 2028 Budget 2028` })).toBeVisible()
		await expect(section.locator('p.vbh-hint', { hasText: 'Eine Spalte eines früheren Zeitraums ist ausgeblendet.' })).toBeVisible()

		const block = section.locator('.vbh-budget-unallocated')
		await expect(block.locator('.vbh-total.pos strong')).toContainText('100,00')
		await block.locator('tr.vbh-ccrow').first().click()
		await expect(block.getByText(UNASSIGNED_TEXT)).toBeVisible()
		await expect(block.getByText(ASSIGNED_TEXT)).toHaveCount(0)

		await expect(section.getByRole('link', { name: 'CSV', exact: true })).toHaveAttribute('href', /source=\d+/)
		await expect(section.getByRole('link', { name: 'Drucken / PDF' })).toHaveAttribute('href', /source=\d+/)
	})

	test('Oberfläche: visuelle Ansicht und Zeitraumwechsel bleiben beim Buchungs-Ist', async ({ page }) => {
		await openApp(page, USERS.verwalter)
		const intro = page.getByRole('button', { name: 'Verstanden' })
		if (await intro.isVisible().catch(() => false)) { await intro.click() }
		await switchTab(page, 'Berichte')
		const section = visibleSection(page)
		await section.getByRole('button', { name: 'Gliederung', exact: true }).click()
		const picker = section.locator('.vbh-structured-picker')
		await picker.locator('.vs__dropdown-toggle').click()
		await page.keyboard.type(TEMPLATE, { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: TEMPLATE }).first().waitFor()
		await page.keyboard.press('Enter')

		const sourceSelect = section.locator('label.vbh-budget-source')
		await sourceSelect.locator('.vs__dropdown-toggle').click()
		await page.keyboard.type('2028', { delay: 20 })
		await page.locator('li.vs__dropdown-option', { hasText: '2028 Budget 2028' }).waitFor()
		await page.keyboard.press('Enter')
		await expect(section.locator('h4', { hasText: 'Ist aus ' })).toBeVisible()

		// Visuell: keine Auswahl, Druck ohne Quelle.
		await section.getByRole('button', { name: 'Visuell', exact: true }).click()
		await expect(section.locator('.vbh-budget-source')).toHaveCount(0)
		await expect(section.getByRole('link', { name: 'Drucken / PDF' })).not.toHaveAttribute('href', /source=/)

		// Zurück zur Tabelle: Auswahl wieder da.
		await section.getByRole('button', { name: 'Tabelle', exact: true }).click()
		await expect(section.locator('label.vbh-budget-source')).toBeVisible()

		// Anderer Zeitraum: zurück auf die Buchungen des Zeitraums.
		await selectPeriod(page, next.label)
		await expect(section.locator('label.vbh-budget-source')).toContainText('Buchungen des Zeitraums')
		await expect(section.locator('h4', { hasText: 'Ist aus ' })).toHaveCount(0)
		await expect(section.locator('.vbh-budget-unallocated')).toHaveCount(0)
		await expect(section.getByRole('link', { name: 'CSV', exact: true })).not.toHaveAttribute('href', /source=/)
		await expect(section.getByRole('link', { name: 'Drucken / PDF' })).not.toHaveAttribute('href', /source=/)
	})
})
