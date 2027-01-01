import { expect, test } from '@playwright/test'
import { readFileSync } from 'fs'
import { api, memberPage, openApp, openSettingsPage, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Zusatzfelder als Pflichtfeld und in der Statistik (Issue #320): Lücken sperren Aufnahme und Stammdaten, der
// CSV-Import übernimmt sie mit Hinweis, und jede Zahl der Statistik führt zu genau den Mitgliedern dahinter.
//
// /reset räumt Mitglieder nicht ab: wie in 81-sicherung wird der Bestand hier ganz geleert, damit die Zahlen stimmen.

const row = (page, name) => visibleSection(page).locator('table.vbh-mlist-table tbody tr', { hasText: name })
const rows = (page) => visibleSection(page).locator('table.vbh-mlist-table tbody tr')

async function openMembers(page) {
	await openApp(page, USERS.buchhalter)
	await switchTab(page, 'Mitglieder')
}

test.describe('Pflichtfelder und Statistik', () => {
	test.describe.configure({ mode: 'serial' })

	let status

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.backupWipe(request)
		await api.updateSettings(request, { membership_enabled: '1' })
		await api.setRole(request, USERS.buchhalter, 'buchhalter')
		await api.setRole(request, USERS.revisor, 'revisor')
		await api.deleteMemberFields(request)
		status = await (await api.raw(request, 'POST', '/member-fields', {
			data: { name: 'Status', type: 'select', options: [{ label: 'aktiv' }, { label: 'passiv' }], showInList: false },
			expectOk: true,
		})).json()

		const data = (lastName, optionId, rest = {}) => ({ firstName: 'Test', lastName, email: `${lastName.toLowerCase()}@example.org`, customFields: optionId ? { [status.id]: optionId } : {}, ...rest })
		await api.createMember(request, data('Aktiva', 1))
		await api.createMember(request, data('Passivus', 2))
		await api.createMember(request, data('Luecke', null))
		await api.createMember(request, data('Spenderin', 2, { donorOnly: true }))
		const left = await api.createMember(request, data('Gegangen', 2, { joinedAt: '2020-01-01' }))
		await api.raw(request, 'POST', `/members/${left.id}/leave`, { data: { leftAt: '2024-12-31' }, expectOk: true })
	})

	test.afterAll(async ({ request }) => {
		await api.deleteMemberFields(request)
		await api.backupWipe(request)
		await api.resetBook(request)
	})

	test('Verwalter macht ein Feld zum Pflichtfeld und sieht vorher, wie viele Angaben fehlen', async ({ page }) => {
		await openSettingsPage(page, USERS.admin)
		const settings = page.locator('#settings-section_zusatzfelder')
		await settings.getByRole('button', { name: 'Status bearbeiten' }).click()
		await settings.getByText('Pflichtfeld', { exact: true }).click()
		await expect(settings.getByText('Bei 1 Mitglied fehlt diese Angabe.')).toBeVisible()
		await settings.getByText('In der Statistik auswerten', { exact: true }).click()
		await settings.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(settings.getByText(/Pflichtfeld · in der Statistik/)).toBeVisible()

		// Freie Texte lassen sich nicht auszählen.
		await settings.getByRole('button', { name: 'Zusatzfeld anlegen' }).click()
		await expect(settings.getByText('In der Statistik auswerten')).toHaveCount(0)
		await settings.getByText('Pflichtfeld', { exact: true }).click()
		await expect(settings.getByText('Bei allen bisherigen Mitgliedern fehlt diese Angabe noch.')).toBeVisible()
	})

	test('die Akte ist gesperrt, bis die Angabe ergänzt ist', async ({ page, request }) => {
		await openMembers(page)
		await visibleSection(page).getByText('nur Auffälligkeiten').click()
		await expect(rows(page)).toHaveCount(1)
		await expect(row(page, 'Luecke').getByText('Angabe fehlt')).toBeVisible()
		await row(page, 'Luecke').getByRole('button', { name: 'Akte öffnen' }).click()

		const akte = memberPage(page, 'Test Luecke')
		await akte.getByLabel('Telefon').fill('0123 456')
		await expect(akte.getByText('Es fehlt noch: Status')).toBeVisible()
		await expect(akte.getByRole('button', { name: 'Speichern', exact: true })).toBeDisabled()
		const select = akte.getByRole('combobox', { name: 'Status (Pflichtfeld)' })
		await expect(select.getByRole('option', { name: '– keine Angabe –' })).toHaveCount(0)

		await select.selectOption({ label: 'aktiv' })
		await akte.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeHidden()
		await akte.getByRole('button', { name: 'Zur Mitgliederliste' }).click()
		await expect(rows(page)).toHaveCount(0)

		// Der Server prüft dasselbe; externe Spender sind ausgenommen.
		const create = (data) => api.raw(request, 'POST', '/members', { data: { memberType: 'person', lastName: 'Direkt', ...data } })
		const refused = await create({})
		expect(refused.status()).toBe(400)
		expect((await refused.json()).message).toContain('Es fehlen Pflichtangaben: Status')
		const donor = await create({ donorOnly: true })
		expect(donor.ok()).toBe(true)
		await api.deleteMember(request, (await donor.json()).id)
	})

	test('die Aufnahme verlangt die Angabe', async ({ page }) => {
		await openApp(page, USERS.buchhalter)
		await page.goto('/index.php/apps/vereinsbuchhaltung/members/new')
		// Nicht über den Namen der Seite: er wechselt mit „nur Spender“.
		const form = page.locator('.vbh-memberpage')
		await form.getByLabel('Nachname').fill('Neuling')
		await expect(form.getByText('Es fehlt noch: Status')).toBeVisible()
		const save = form.getByRole('button', { name: /aufnehmen$/i })
		await expect(save).toBeDisabled()
		await form.getByText('Kein Mitglied, nur Spender').click()
		await expect(save).toBeEnabled()
		await form.getByText('Kein Mitglied, nur Spender').click()
		await form.getByRole('combobox', { name: 'Status (Pflichtfeld)' }).selectOption({ label: 'aktiv' })
		await save.click()
		await expect(row(page, 'Neuling')).toBeVisible()
	})

	test('der CSV-Import übernimmt Zeilen ohne Pflichtangabe mit Hinweis', async ({ page }) => {
		await openMembers(page)
		await visibleSection(page).getByRole('button', { name: 'Liste einlesen' }).click()
		const dialog = page.getByRole('dialog', { name: 'Mitgliederliste einlesen' })
		const csv = ['Vorname;Nachname;E-Mail;Status', 'Ida;Import;ida@example.org;', 'Falk;Falsch;falk@example.org;aktv'].join('\r\n')
		await dialog.locator('input[type=file]').setInputFiles({ name: 'mitglieder.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf-8') })
		await dialog.getByRole('button', { name: 'Prüfen', exact: true }).click()
		await expect(dialog.getByText('Bei 1 Zeile fehlt eine Pflichtangabe.')).toBeVisible()
		await expect(dialog.getByText('Angabe fehlt: Status')).toBeVisible()
		await expect(dialog.getByText('Unbekannte Auswahl für „Status“: aktv')).toBeVisible()
		await dialog.getByRole('button', { name: '1 Zeile übernehmen', exact: true }).click()
		await page.getByRole('dialog', { name: 'Mitglieder übernehmen' }).getByRole('button', { name: 'Übernehmen', exact: true }).click()
		await expect(dialog.getByText(/von 2 Zeilen übernommen/)).toBeVisible()
		await dialog.getByRole('button', { name: 'Schließen' }).last().click()
		await expect(row(page, 'Import').getByText('Angabe fehlt')).toBeVisible()
	})

	test('Statistik: Zahlen, Sprung in die Liste und CSV', async ({ page }) => {
		await openMembers(page)
		await visibleSection(page).getByRole('button', { name: 'Statistik', exact: true }).click()
		await expect(page).toHaveURL(/\/members\/statistics/)
		// Aktiva, Passivus, Luecke, Neuling, Import – ohne die Spenderin und das ausgetretene Mitglied.
		await expect(visibleSection(page).getByText('5 Mitglieder', { exact: true })).toBeVisible()
		const block = page.getByRole('region', { name: 'Status' })
		await expect(block.getByRole('listitem')).toHaveText([/aktiv\s*3 \(60,0 %\)/, /passiv\s*1 \(20,0 %\)/, /ohne Angabe\s*1 \(20,0 %\)/])

		const downloadPromise = page.waitForEvent('download')
		await visibleSection(page).getByRole('link', { name: 'CSV' }).click()
		const download = await downloadPromise
		expect(download.suggestedFilename()).toMatch(/^mitglieder-statistik-\d{4}-\d{2}-\d{2}\.csv$/)
		expect(readFileSync(await download.path(), 'utf-8')).toBe('\uFEFFFeld;Wert;Anzahl;Prozent\r\nStatus;aktiv;3;60,0\r\nStatus;passiv;1;20,0\r\nStatus;ohne Angabe;1;20,0\r\n')

		// Die Liste zeigt genau die gezählten Mitglieder, auch wenn das Feld keine Spalte ist.
		await block.getByRole('button', { name: 'passiv' }).click()
		await expect(rows(page)).toHaveCount(1)
		await expect(row(page, 'Passivus')).toBeVisible()
		await visibleSection(page).getByText('auch Ausgetretene (1)').click()
		await expect(rows(page)).toHaveCount(2)

		// Die Adresse führt nach dem Neuladen wieder zur Statistik.
		await page.goto('/index.php/apps/vereinsbuchhaltung/members/statistics')
		await expect(block).toBeVisible()
	})

	test('der Revisor sieht keine Statistik', async ({ page }) => {
		await openApp(page, USERS.revisor)
		await switchTab(page, 'Beiträge')
		await expect(visibleSection(page).getByRole('button', { name: 'Einzug', exact: true })).toBeVisible()
		await expect(visibleSection(page).getByRole('button', { name: 'Statistik', exact: true })).toHaveCount(0)
		await expect(page.locator('.vbh-tabs').getByRole('button', { name: 'Mitglieder' })).toHaveCount(0)
	})
})
