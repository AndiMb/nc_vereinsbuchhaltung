import { expect, test } from '@playwright/test'
import { api, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Kontenrahmen-Vorlagen je Vereinsart (Issue #4): beim Neustart über den
// Setup-Assistenten wählt der Verein eine Vorlage; jede ist der
// Standardrahmen plus Konten für die Vereinsart.
//
// Jeder Test braucht einen Bestand ohne Konten, sonst erscheint der Assistent
// nicht – deshalb resetBook() vor jedem Test (auch vor einer Wiederholung).
// Am Ende bleibt der Standardrahmen stehen, wie nach 02-setup.

const STANDARD = ['0800', '1000', '1200', '4000', '4100', '4200', '4300', '4900', '5000', '5100', '5200', '5300', '5400', '5900']
const SPORTS = ['4010', '4020', '4310', '4330', '4400', '4410', '5020', '5030', '5110', '5210', '5220', '5500', '5510', '5520', '5600', '5610', '5800']

const sorted = (numbers) => [...numbers].sort()

test.describe('Kontenrahmen-Vorlagen im Setup-Assistenten', () => {
	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
	})

	test.afterAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
	})

	test('"Sportverein" legt Standardrahmen und Sportkonten an', async ({ page, request }) => {
		await openApp(page, USERS.verwalter)
		await expect(page.getByText('Willkommen bei der Vereinsbuchhaltung!')).toBeVisible()
		await page.getByRole('button', { name: 'Ich fange neu an' }).click()

		// Vier Vorlagen, der Standard vorgewählt, ohne Zusatzkonten.
		const choices = page.getByTestId('vbh-chart-template')
		await expect(choices).toHaveCount(4)
		expect(await choices.evaluateAll((els) => els.map((el) => el.dataset.template))).toEqual(['standard', 'choir', 'orchestra', 'sports'])
		await expect(page.getByRole('radio', { name: /^Allgemein \(schlank\)/ })).toBeChecked()
		await expect(page.getByTestId('vbh-chart-template-accounts')).toHaveCount(0)

		// Eine Radiogruppe: die Pfeiltaste wählt die nächste Vorlage.
		await page.getByRole('radio', { name: /^Allgemein \(schlank\)/ }).focus()
		await page.keyboard.press('ArrowDown')
		await expect(page.getByRole('radio', { name: /^Chor/ })).toBeChecked()
		await expect(page.getByTestId('vbh-chart-template-accounts')).toContainText('Chorleitung / Honorare')

		await page.locator('[data-testid="vbh-chart-template"][data-template="sports"]').click()
		await expect(page.getByRole('radio', { name: /^Sportverein/ })).toBeChecked()
		const preview = page.getByTestId('vbh-chart-template-accounts')
		await expect(preview.locator('li')).toHaveCount(SPORTS.length)
		await expect(preview).toContainText('Übungsleiter / Trainer')
		await expect(preview).toContainText('4410')
		await expect(preview).not.toContainText('Chorleitung')
		await expect(page.locator('#vbh-wizard-preview-title')).toHaveText(`Zusätzlich zum Standard-Kontenrahmen: ${SPORTS.length} Konten`)
		await expect(page.locator('#vbh-wizard-preview-title')).toHaveAttribute('aria-live', 'polite')
		await expect(preview).not.toHaveAttribute('aria-live', /.+/)

		// „Zurück" bringt den Fokus auf „Ich fange neu an"; die Wahl bleibt erhalten.
		await page.getByRole('button', { name: 'Zurück' }).click()
		await expect(page.getByRole('button', { name: 'Ich fange neu an' })).toBeFocused()
		await page.getByRole('button', { name: 'Ich fange neu an' }).click()
		await expect(page.getByRole('radio', { name: /^Sportverein/ })).toBeChecked()

		await page.getByTestId('vbh-chart-template-confirm').click()
		await expect(page.getByText('Willkommen bei der Vereinsbuchhaltung!')).toBeHidden()

		await switchTab(page, 'Konten')
		await expect(visibleSection(page).getByText('Bankkonto').first()).toBeVisible()
		await expect(visibleSection(page).getByText('Übungsleiter / Trainer').first()).toBeVisible()

		const accounts = await api.listAccounts(request)
		expect(sorted(accounts.map((a) => a.number))).toEqual(sorted([...STANDARD, ...SPORTS]))
		const sponsoring = accounts.find((a) => a.number === '4410')
		expect(sponsoring).toMatchObject({ name: 'Werbung / Sponsoring', type: 'income', category: 'Einnahmen', sphere: 'wirtschaftlich' })
	})

	test('ohne Auswahl entsteht genau der Standardrahmen', async ({ page, request }) => {
		await openApp(page, USERS.verwalter)
		await page.getByRole('button', { name: 'Ich fange neu an' }).click()
		await expect(page.getByRole('radio', { name: /^Allgemein \(schlank\)/ })).toBeChecked()
		await page.getByTestId('vbh-chart-template-confirm').click()
		await expect(page.getByText('Willkommen bei der Vereinsbuchhaltung!')).toBeHidden()

		await expect.poll(async () => sorted((await api.listAccounts(request)).map((a) => a.number))).toEqual(sorted(STANDARD))
	})
})
