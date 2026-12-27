import { expect, test } from '@playwright/test'
import { api, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Zusatzfelder der Mitglieder (Issue #320): anlegen, in der Akte ausfüllen, in
// der Liste sehen und filtern, per CSV einlesen, in der Datenübersicht
// wiederfinden und samt Werten löschen.
//
// /reset räumt Mitglieder und Zusatzfelder nicht ab: die Felder werden vorher
// und nachher über die API gelöscht, die Mitglieder tragen eindeutige Namen.

const unique = () => Math.random().toString(36).slice(2, 8)

async function deleteAllFields(request) {
	for (const field of await api.getJson(request, '/member-fields')) {
		await api.raw(request, 'DELETE', `/member-fields/${field.id}`, { expectOk: true })
	}
}

function memberRow(page, name) {
	return visibleSection(page).locator('table.vbh-mlist-table tr', { hasText: name })
}

async function openMembers(page) {
	await openApp(page, USERS.buchhalter)
	await switchTab(page, 'Beiträge')
}

/** Legt im offenen Dialog „Zusatzfelder“ ein Feld an. */
async function createField(page, name, type, options = []) {
	await page.getByRole('dialog', { name: 'Zusatzfelder' }).getByRole('button', { name: 'Zusatzfeld anlegen' }).click()
	const form = page.getByRole('dialog', { name: 'Zusatzfeld anlegen' })
	await form.getByLabel('Bezeichnung').fill(name)
	await form.getByRole('combobox', { name: 'Typ', exact: true }).selectOption({ label: type })
	for (const [index, option] of options.entries()) {
		if (index > 0) { await form.getByRole('button', { name: 'Auswahlmöglichkeit hinzufügen' }).click() }
		await form.getByRole('textbox', { name: `Auswahlmöglichkeit ${index + 1}`, exact: true }).fill(option)
	}
	await form.getByRole('button', { name: 'Anlegen', exact: true }).click()
	await expect(page.getByRole('dialog', { name: 'Zusatzfelder' }).getByText(name, { exact: true })).toBeVisible()
}

test.describe('Zusatzfelder der Mitglieder', () => {
	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.updateSettings(request, { membership_enabled: '1' })
		await deleteAllFields(request)
	})

	test.afterAll(async ({ request }) => {
		await deleteAllFields(request)
	})

	test('anlegen, ausfüllen, filtern, einlesen, Auskunft, löschen', async ({ page, request }) => {
		const suffix = unique()
		const anna = await api.createMember(request, { firstName: 'Zusanne', lastName: `Feldgefuellt-${suffix}` })
		const paul = await api.createMember(request, { firstName: 'Zusemil', lastName: `Feldleer-${suffix}` })

		await openMembers(page)
		await visibleSection(page).getByRole('button', { name: 'Zusatzfelder' }).click()
		await createField(page, 'Status', 'Auswahl (eine)', ['aktiv', 'passiv'])
		await createField(page, 'Funktion', 'Auswahl (mehrere)', ['Vorstand', 'Jugend', 'Trainer'])
		await createField(page, 'Prüfung am', 'Datum')
		await createField(page, 'Fotofreigabe', 'Ja/Nein')
		const list = page.getByRole('dialog', { name: 'Zusatzfelder' })
		await list.getByRole('button', { name: 'Schließen' }).last().click()

		// Akte ausfüllen
		await memberRow(page, anna.displayName).getByRole('button', { name: 'Akte öffnen' }).click()
		const akte = page.getByRole('dialog', { name: `Mitglied: ${anna.displayName}` })
		await akte.getByRole('combobox', { name: 'Status', exact: true }).selectOption({ label: 'aktiv' })
		const functions = akte.getByRole('combobox', { name: 'Funktion' })
		await functions.click()
		await page.locator('li.vs__dropdown-option', { hasText: 'Vorstand' }).click()
		await page.locator('li.vs__dropdown-option', { hasText: 'Trainer' }).click()
		await functions.press('Escape')
		await akte.getByLabel('Prüfung am').fill('2026-03-01')
		await akte.getByRole('combobox', { name: 'Fotofreigabe', exact: true }).selectOption({ label: 'Nein' })
		await akte.getByRole('button', { name: 'Speichern', exact: true }).first().click()

		await expect.poll(async () => {
			const stored = (await api.listMembers(request)).find((m) => m.id === anna.id)
			return Object.values(stored.customFields)
		}).toEqual([1, [1, 3], '2026-03-01', false])

		// Liste und Filter
		await openMembers(page)
		const row = memberRow(page, anna.displayName)
		for (const text of ['aktiv', 'Vorstand, Trainer', '01.03.2026', 'Nein']) {
			await expect(row.getByRole('cell', { name: text, exact: true }).first()).toBeVisible()
		}
		await visibleSection(page).getByRole('combobox', { name: 'Funktion', exact: true }).selectOption({ label: 'Trainer' })
		await expect(memberRow(page, paul.displayName)).toHaveCount(0)
		await expect(row).toBeVisible()
		await visibleSection(page).getByRole('combobox', { name: 'Funktion', exact: true }).selectOption({ label: 'ohne Angabe' })
		await expect(memberRow(page, paul.displayName)).toBeVisible()
		await expect(row).toHaveCount(0)
		await visibleSection(page).getByRole('combobox', { name: 'Funktion', exact: true }).selectOption({ label: 'alle' })

		// CSV-Import: eine gute Zeile, eine mit unbekanntem Status
		await visibleSection(page).getByRole('button', { name: 'Liste einlesen' }).click()
		const importDialog = page.getByRole('dialog', { name: 'Mitgliederliste einlesen' })
		const csv = ['Vorname;Nachname;Status;Funktion', `Cleo;Import-${suffix};Passiv;Jugend, Trainer`, `Dora;Fehler-${suffix};aktv;`].join('\r\n')
		await importDialog.locator('input[type=file]').setInputFiles({ name: 'mitglieder.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf-8') })
		await importDialog.getByRole('button', { name: 'Prüfen', exact: true }).click()
		await expect(importDialog.getByText('Unbekannte Auswahl für „Status“: aktv')).toBeVisible()
		await importDialog.getByRole('button', { name: '1 Zeile übernehmen', exact: true }).click()
		await page.getByRole('dialog', { name: 'Mitglieder übernehmen' }).getByRole('button', { name: 'Übernehmen', exact: true }).click()
		await expect.poll(async () => {
			const stored = (await api.listMembers(request)).find((m) => m.lastName === `Import-${suffix}`)
			return stored ? Object.values(stored.customFields) : null
		}).toEqual([2, [2, 3]])

		// Datenübersicht nach Art. 15 DSGVO
		const overview = await api.raw(request, 'GET', `/export/datenuebersicht/${anna.id}`, { expectOk: true })
		expect(await overview.text()).toContain('Vorstand, Trainer')

		// Löschen nennt die Zahl der betroffenen Mitglieder und nimmt die Werte mit
		await openMembers(page)
		await visibleSection(page).getByRole('button', { name: 'Zusatzfelder' }).click()
		await list.getByRole('button', { name: 'Status löschen' }).click()
		const confirm = page.getByRole('dialog', { name: 'Zusatzfeld löschen' })
		await expect(confirm.getByText('Die Einträge bei 2 Mitgliedern gehen dabei endgültig verloren.')).toBeVisible()
		await confirm.getByRole('button', { name: /löschen/i }).click()
		await expect(list.getByText('Status', { exact: true })).toHaveCount(0)
		const stored = (await api.listMembers(request)).find((m) => m.id === anna.id)
		expect(Object.values(stored.customFields)).toEqual([[1, 3], '2026-03-01', false])
	})

	test('Revisor kommt nicht an die Zusatzfelder', async ({ request }) => {
		const response = await api.raw(request, 'GET', '/member-fields', { user: USERS.revisor })
		expect(response.status()).toBe(403)
	})
})
