import { expect, test } from '@playwright/test'
import { api, openApp, openSettingsPage, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Zusatzfelder der Mitglieder (Issue #320): in den Einstellungen anlegen, auf der Mitglieder-Seite ausfüllen, in
// der Liste sehen und filtern, per CSV einlesen, in der Datenübersicht
// wiederfinden und samt Werten löschen.
//
// /reset räumt Mitglieder und Zusatzfelder nicht ab: die Felder werden vorher
// und nachher über die API gelöscht, die Mitglieder tragen eindeutige Namen.

const unique = () => Math.random().toString(36).slice(2, 8)

function memberRow(page, name) {
	return visibleSection(page).locator('table.vbh-mlist-table tr', { hasText: name })
}

async function openMembers(page) {
	await openApp(page, USERS.buchhalter)
	await switchTab(page, 'Beiträge')
}

async function openFieldSettings(page) {
	await openSettingsPage(page, USERS.admin)
	return page.locator('#settings-section_zusatzfelder')
}

async function createField(section, name, type, options = [], area = '') {
	await section.getByRole('button', { name: 'Zusatzfeld anlegen' }).click()
	await section.getByLabel('Bezeichnung').fill(name)
	await section.getByRole('combobox', { name: 'Typ', exact: true }).selectOption({ label: type })
	await section.getByLabel('Bereich').fill(area)
	for (const [index, option] of options.entries()) {
		if (index > 0) { await section.getByRole('button', { name: 'Auswahlmöglichkeit hinzufügen' }).click() }
		await section.getByRole('textbox', { name: `Auswahlmöglichkeit ${index + 1}`, exact: true }).fill(option)
	}
	await section.getByRole('button', { name: 'Anlegen', exact: true }).click()
	await expect(section.getByText(name, { exact: true })).toBeVisible()
}

test.describe('Zusatzfelder der Mitglieder', () => {
	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.updateSettings(request, { membership_enabled: '1' })
		await api.deleteMemberFields(request)
	})

	test.afterAll(async ({ request }) => {
		await api.deleteMemberFields(request)
	})

	test('anlegen, ausfüllen, filtern, einlesen, Auskunft, löschen', async ({ page, request }) => {
		const suffix = unique()
		const anna = await api.createMember(request, { firstName: 'Zusanne', lastName: `Feldgefuellt-${suffix}` })
		const paul = await api.createMember(request, { firstName: 'Zusemil', lastName: `Feldleer-${suffix}` })

		const settings = await openFieldSettings(page)
		await createField(settings, 'Status', 'Auswahl (eine)', ['aktiv', 'passiv'])
		await createField(settings, 'Funktion', 'Auswahl (mehrere)', ['Vorstand', 'Jugend', 'Trainer'])
		await createField(settings, 'Prüfung am', 'Datum')
		await createField(settings, 'Fotofreigabe', 'Ja/Nein')
		await createField(settings, 'Werdegang', 'Text (mehrzeilig)')

		// Akte ausfüllen
		await openMembers(page)
		await expect(visibleSection(page).getByRole('button', { name: 'Zusatzfelder' })).toHaveCount(0)
		await memberRow(page, anna.displayName).getByRole('button', { name: 'Akte öffnen' }).click()
		const akte = page.getByRole('region', { name: `Mitglied: ${anna.displayName}` })
		await akte.getByRole('combobox', { name: 'Status', exact: true }).selectOption({ label: 'aktiv' })
		const functions = akte.getByRole('combobox', { name: 'Funktion' })
		await functions.click()
		await page.locator('li.vs__dropdown-option', { hasText: 'Vorstand' }).click()
		await page.locator('li.vs__dropdown-option', { hasText: 'Trainer' }).click()
		await functions.press('Escape')
		await akte.getByLabel('Prüfung am').fill('2026-03-01')
		await akte.getByRole('combobox', { name: 'Fotofreigabe', exact: true }).selectOption({ label: 'Nein' })
		await akte.getByLabel('Werdegang').fill('2019 Jugend\n2024 Vorstand')
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeVisible()
		await akte.getByRole('button', { name: 'Speichern', exact: true }).click()
		// Gespeichert: die Seite bleibt offen, die Speicherleiste verschwindet.
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeHidden()
		await expect(akte).toBeVisible()

		await expect.poll(async () => {
			const stored = (await api.listMembers(request)).find((m) => m.id === anna.id)
			return Object.values(stored.customFields)
		}).toEqual([1, [1, 3], '2026-03-01', false, '2019 Jugend\n2024 Vorstand'])

		// Die Adresse der Seite führt nach dem Neuladen wieder dorthin
		await expect(page).toHaveURL(new RegExp(`/contributions/members/${anna.id}`))
		await page.reload()
		await expect(akte.getByLabel('Werdegang')).toHaveValue('2019 Jugend\n2024 Vorstand')
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeHidden()
		await akte.getByRole('button', { name: 'Zur Mitgliederliste' }).click()
		await expect(akte).toBeHidden()

		// Liste und Filter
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
		await openFieldSettings(page)
		await settings.getByRole('button', { name: 'Status löschen' }).click()
		const confirm = page.getByRole('dialog', { name: 'Zusatzfeld löschen' })
		await expect(confirm.getByText('Die Einträge bei 2 Mitgliedern gehen dabei endgültig verloren.')).toBeVisible()
		await confirm.getByRole('button', { name: /löschen/i }).click()
		await expect(settings.getByText('Status', { exact: true })).toHaveCount(0)
		const stored = (await api.listMembers(request)).find((m) => m.id === anna.id)
		expect(Object.values(stored.customFields)).toEqual([[1, 3], '2026-03-01', false, '2019 Jugend\n2024 Vorstand'])
	})

	test('Bereiche: vorgeschlagen in den Einstellungen, eigene Überschrift in Akte und Datenübersicht', async ({ page, request }) => {
		await api.deleteMemberFields(request)
		const member = await api.createMember(request, { firstName: 'Gerda', lastName: `Gurt-${unique()}` })

		const settings = await openFieldSettings(page)
		await createField(settings, 'Hobby', 'Text (einzeilig)')
		await createField(settings, 'Judo', 'Text (einzeilig)', [], 'Graduierungen')
		await createField(settings, 'Karate', 'Text (einzeilig)', [], 'graduierungen')
		await expect(settings.getByText('Bereich „Graduierungen“')).toHaveCount(2)
		await settings.getByRole('button', { name: 'Karate bearbeiten' }).click()
		await expect(settings.getByLabel('Bereich')).toHaveValue('Graduierungen')
		await expect(settings.locator('datalist option')).toHaveCount(1)

		await openMembers(page)
		await memberRow(page, member.displayName).getByRole('button', { name: 'Akte öffnen' }).click()
		const akte = page.getByRole('region', { name: `Mitglied: ${member.displayName}` })
		const card = (title) => akte.locator('section').filter({ has: page.getByRole('heading', { name: title, exact: true }) })
		await expect(card('Graduierungen').getByRole('textbox')).toHaveCount(2)
		await expect(card('Weitere Angaben').getByLabel('Hobby')).toBeVisible()
		await expect(card('Weitere Angaben').getByLabel('Judo')).toHaveCount(0)

		// Werte aus beiden Abschnitten landen in einem Speichervorgang.
		await card('Graduierungen').getByLabel('Judo').fill('1. Dan')
		await card('Weitere Angaben').getByLabel('Hobby').fill('Angeln')
		await akte.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeHidden()
		await expect.poll(async () => Object.values((await api.listMembers(request)).find((m) => m.id === member.id).customFields).sort()).toEqual(['1. Dan', 'Angeln'])

		const overview = await (await api.raw(request, 'GET', `/export/datenuebersicht/${member.id}`, { expectOk: true })).text()
		expect(overview).toMatch(/<h3>Graduierungen<\/h3><table><tr><th>Judo<\/th><td>1\. Dan</)
	})

	test('Revisor kommt nicht an die Zusatzfelder', async ({ request }) => {
		const response = await api.raw(request, 'GET', '/member-fields', { user: USERS.revisor })
		expect(response.status()).toBe(403)
	})

	test('Buchhalter liest die Zusatzfelder, festlegen darf sie nur der Verwalter', async ({ request }) => {
		expect((await api.raw(request, 'GET', '/member-fields', { user: USERS.buchhalter })).status()).toBe(200)
		const response = await api.raw(request, 'POST', '/member-fields', { user: USERS.buchhalter, data: { name: 'Hobby', type: 'text' } })
		expect(response.status()).toBe(403)
	})
})
