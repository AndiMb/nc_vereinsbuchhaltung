import { expect, test } from '@playwright/test'
import { api, BELEG_PNG, memberPage, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Dokumente in der Akte eines Mitglieds (Issue #320): ablegen, ansehen, in der Datenübersicht wiederfinden, löschen.

const unique = () => Math.random().toString(36).slice(2, 8)

test.describe('Dokumente der Mitglieder', () => {
	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.updateSettings(request, { membership_enabled: '1' })
		await api.setRole(request, USERS.buchhalter, 'buchhalter')
		await api.deleteMemberFields(request)
	})

	test('ablegen, ansehen, Auskunft, löschen', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Dora', lastName: `Dokument-${unique()}` })
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		await visibleSection(page).getByRole('button', { name: `Akte öffnen: ${member.displayName}` }).click()
		const akte = memberPage(page, member.displayName)
		await akte.getByRole('navigation', { name: 'Abschnitte' }).getByRole('link', { name: 'Dokumente' }).click()
		const card = akte.locator('#vbh-member-dokumente')
		await expect(card.getByText('Noch kein Dokument abgelegt.')).toBeVisible()

		// Mit Bezeichnung, dann ohne: dann steht der Dateiname da.
		await card.getByLabel('Bezeichnung').fill('Aufnahmeantrag')
		await card.locator('input[type=file]').setInputFiles({ name: 'scan.png', mimeType: 'image/png', buffer: BELEG_PNG })
		await card.getByRole('button', { name: 'Hochladen', exact: true }).click()
		await expect(card.getByRole('link', { name: 'Aufnahmeantrag' })).toBeVisible()
		await expect(card.getByLabel('Bezeichnung')).toHaveValue('')
		await card.locator('input[type=file]').setInputFiles({ name: 'attest.png', mimeType: 'image/png', buffer: BELEG_PNG })
		await card.getByRole('button', { name: 'Hochladen', exact: true }).click()
		await expect(card.getByRole('link')).toHaveText(['attest.png', 'Aufnahmeantrag'])
		// Wirkt sofort: an den Stammdaten ist nichts zu speichern.
		await expect(akte.getByText('Nicht gespeicherte Änderungen')).toBeHidden()

		// Falscher Dateityp: Meldung, nichts abgelegt.
		await card.locator('input[type=file]').setInputFiles({ name: 'notiz.pdf', mimeType: 'application/pdf', buffer: Buffer.from('kein PDF') })
		await card.getByRole('button', { name: 'Hochladen', exact: true }).click()
		await expect(page.getByText('Nur Bilder (JPG/PNG/GIF/WebP) und PDFs erlaubt').first()).toBeVisible()
		await expect(card.getByRole('link')).toHaveCount(2)

		const [, stored] = await api.getJson(request, `/members/${member.id}/documents`)
		const view = await api.raw(request, 'GET', `/member-documents/${stored.id}/view`, { user: USERS.buchhalter, expectOk: true })
		expect(await view.body()).toEqual(BELEG_PNG)
		expect(view.headers()['content-disposition']).toContain('inline')
		for (const path of [`/members/${member.id}/documents`, `/member-documents/${stored.id}/view`]) {
			expect((await api.raw(request, 'GET', path, { user: USERS.revisor })).status()).toBe(403)
		}

		const overview = await (await api.raw(request, 'GET', `/export/datenuebersicht/${member.id}`, { expectOk: true })).text()
		expect(overview).toContain('Aufnahmeantrag')

		await card.getByRole('button', { name: 'Aufnahmeantrag löschen' }).click()
		await page.getByRole('dialog', { name: 'Dokument löschen' }).getByRole('button', { name: /löschen/i }).click()
		await expect(card.getByRole('link')).toHaveText(['attest.png'])
		expect((await api.raw(request, 'GET', `/member-documents/${stored.id}/view`)).status()).toBe(404)

		// Mit dem Mitglied gehen auch seine Dokumente.
		const [rest] = await api.getJson(request, `/members/${member.id}/documents`)
		await api.deleteMember(request, member.id)
		expect((await api.raw(request, 'GET', `/member-documents/${rest.id}/view`)).status()).toBe(404)
	})

	test('bei der Aufnahme gibt es den Abschnitt noch nicht', async ({ page }) => {
		await openApp(page, USERS.buchhalter)
		await page.goto('/index.php/apps/vereinsbuchhaltung/contributions/members/new')
		await expect(page.getByRole('region', { name: 'Mitglied aufnehmen' })).toBeVisible()
		await expect(page.locator('#vbh-member-dokumente')).toHaveCount(0)
	})
})
