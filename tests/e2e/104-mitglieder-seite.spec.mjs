import { expect, test } from '@playwright/test'
import { api, BASE_URL, memberPage, neuAnlegen, openApp, openSettingsPage, switchTab, tabButton, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Die Seite eines Mitglieds (MemberPage.vue): Aufnahme und Akte an der Stelle
// der Liste, mit eigener Adresse, Sprungleiste, Speicherleiste und Rückfrage bei
// ungespeicherten Eingaben. Dazu die Verwaltung der Zusatzfelder in den
// Einstellungen, soweit Spec 103 sie nicht schon im Ablauf zeigt.
//
// /reset räumt Mitglieder und Zusatzfelder nicht ab, deshalb eindeutige Namen.

const unique = () => Math.random().toString(36).slice(2, 8)
const APP = `${BASE_URL}/index.php/apps/vereinsbuchhaltung`

const row = (page, member) => visibleSection(page).locator('table.vbh-mlist-table tr', { hasText: member.displayName })
const subtab = (page, name) => visibleSection(page).locator('.vbh-subtabs').getByRole('button', { name, exact: true })
const leaveDialog = (page) => page.getByRole('dialog', { name: 'Änderungen verwerfen?' })
const unsaved = (region) => region.getByText('Nicht gespeicherte Änderungen')

async function openList(page, user = USERS.buchhalter) {
	await openApp(page, user)
	await switchTab(page, 'Mitglieder')
}

async function openMember(page, member, user = USERS.buchhalter) {
	await openList(page, user)
	await row(page, member).getByRole('button', { name: 'Akte öffnen' }).click()
	const region = memberPage(page, member.displayName)
	await expect(region.getByRole('heading', { name: member.displayName, exact: true })).toBeVisible()
	return region
}

test.beforeAll(async ({ request }) => {
	await api.resetBook(request)
	await api.seedDefaultAccounts(request) // sonst begrüßt der Einrichtungsassistent den Verwalter
	await api.updateSettings(request, { membership_enabled: '1' })
	await api.deleteMemberFields(request)
})

test.afterAll(async ({ request }) => {
	await api.deleteMemberFields(request)
})

test.describe('Mitglieder-Seite', () => {
	test('Suche der Liste bleibt stehen; Browser-Zurück und -Vor wechseln zwischen Liste und Seite', async ({ page, request }) => {
		const suffix = unique()
		const member = await api.createMember(request, { firstName: 'Lina', lastName: `Listenstand-${suffix}` })
		const other = await api.createMember(request, { firstName: 'Olaf', lastName: `Anders-${suffix}` })
		await openList(page)
		const search = visibleSection(page).getByRole('searchbox', { name: 'Suchen' })
		await search.fill(member.lastName)
		await expect(row(page, other)).toHaveCount(0)

		await row(page, member).getByRole('button', { name: 'Akte öffnen' }).click()
		const region = memberPage(page, member.displayName)
		await expect(region).toBeVisible()
		await expect(search).toBeHidden()
		await expect(page).toHaveURL(new RegExp(`/members/${member.id}`))

		await page.goBack()
		await expect(region).toBeHidden()
		await expect(search).toHaveValue(member.lastName)
		await expect(row(page, other)).toHaveCount(0)
		await page.goForward()
		await expect(region).toBeVisible()
	})

	test('Speichern schreibt die Stammdaten, Verwerfen stellt sie wieder her', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Sina', lastName: `Speichern-${unique()}`, phone: '111' })
		const region = await openMember(page, member)
		const phone = region.getByLabel('Telefon')
		await expect(region.getByRole('button', { name: 'Speichern', exact: true })).toHaveCount(0)

		await phone.fill('222')
		await region.getByRole('button', { name: 'Verwerfen' }).click()
		await leaveDialog(page).getByRole('button', { name: 'Verwerfen' }).click()
		await expect(phone).toHaveValue('111')
		await expect(unsaved(region)).toBeHidden()

		await phone.fill('333')
		await region.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(unsaved(region)).toBeHidden()
		await expect(phone).toHaveValue('333')
		expect((await api.listMembers(request)).find((m) => m.id === member.id).phone).toBe('333')

		// Ohne Nachnamen lässt sich nicht speichern, und die Leiste sagt, warum.
		await region.getByRole('textbox', { name: 'Nachname', exact: true }).fill('')
		await expect(region.getByText('Es fehlt noch der Nachname.')).toBeVisible()
		await expect(region.getByRole('button', { name: 'Speichern', exact: true })).toBeDisabled()
	})

	test('lehnt der Server das Speichern ab, bleiben die Eingaben stehen', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Fehla', lastName: `Abgelehnt-${unique()}` })
		const region = await openMember(page, member)
		await page.route(`**/api/members/${member.id}`, (route) => route.request().method() === 'PUT'
			? route.fulfill({ status: 400, contentType: 'application/json', body: JSON.stringify({ message: 'Testfehler vom Server' }) })
			: route.fallback())
		await region.getByLabel('Telefon').fill('444')
		await region.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(page.getByText('Testfehler vom Server').first()).toBeVisible()
		await expect(region.getByLabel('Telefon')).toHaveValue('444')
		await expect(unsaved(region)).toBeVisible()
	})

	test('ungespeicherte Eingaben: Entwurf übersteht den Unterreiter, die Rückkehr zur Liste fragt nach', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Enno', lastName: `Entwurf-${unique()}` })
		const region = await openMember(page, member)
		await region.getByLabel('Telefon').fill('555')

		await subtab(page, 'Statistik').click()
		await expect(region).toBeHidden()
		await subtab(page, 'Mitgliederliste').click()
		await expect(region.getByLabel('Telefon')).toHaveValue('555')

		// Auch der andere Hauptreiter verwirft nichts.
		await switchTab(page, 'Beiträge')
		await expect(region).toBeHidden()
		await switchTab(page, 'Mitglieder')
		await expect(region.getByLabel('Telefon')).toHaveValue('555')

		await region.getByRole('button', { name: 'Zur Mitgliederliste' }).click()
		await leaveDialog(page).getByRole('button', { name: 'Abbrechen' }).click()
		await expect(region.getByLabel('Telefon')).toHaveValue('555')

		await subtab(page, 'Mitgliederliste').click()
		await leaveDialog(page).getByRole('button', { name: 'Verwerfen' }).click()
		await expect(region).toBeHidden()
		await expect(row(page, member)).toBeVisible()
		expect((await api.listMembers(request)).find((m) => m.id === member.id).phone).toBeFalsy()
	})

	test('Neuladen mit ungespeicherten Eingaben: der Browser warnt', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Bea', lastName: `Browser-${unique()}` })
		const region = await openMember(page, member)
		await region.getByLabel('Telefon').pressSequentially('666')
		const warned = page.waitForEvent('dialog')
		page.reload().catch(() => {}) // Das abgelehnte Neuladen beendet Playwright mit einem Fehler.
		const dialog = await warned
		expect(dialog.type()).toBe('beforeunload')
		await dialog.dismiss()
		await expect(region.getByLabel('Telefon')).toHaveValue('666')
	})

	test('Sprungleiste führt zu den Abschnitten', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Nele', lastName: `Navigation-${unique()}` })
		const region = await openMember(page, member)
		const nav = region.getByRole('navigation', { name: 'Abschnitte' })
		await expect(nav.getByRole('link')).toHaveText(['Stammdaten', 'Beitrag', 'SEPA-Mandat', 'Nextcloud-Konto', 'Bescheinigungen', 'Dokumente', 'Datenschutz'])
		await expect(region.getByRole('heading', { name: 'Anonymisierung (Art. 17 DSGVO)' })).not.toBeInViewport()
		await nav.getByRole('link', { name: 'Datenschutz' }).click()
		await expect(region.getByRole('heading', { name: 'Anonymisierung (Art. 17 DSGVO)' })).toBeInViewport()
		await expect(nav).toBeInViewport()
	})

	test('Adresse eines unbekannten Mitglieds: Meldung und zurück zur Liste', async ({ page }) => {
		await openList(page)
		await page.goto(`${APP}/members/99999999`)
		await expect(page.getByText('Das Mitglied wurde nicht gefunden').first()).toBeVisible()
		await expect(visibleSection(page).getByRole('searchbox', { name: 'Suchen' })).toBeVisible()
		await expect(page).not.toHaveURL(/99999999/)
	})

	test('alte Adressen unter „Beiträge“ führen weiter ans Ziel (#484)', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Alma', lastName: `Altlink-${unique()}` })
		await openList(page)
		await page.goto(`${APP}/contributions/members/${member.id}?period=all`)
		await expect(memberPage(page, member.displayName)).toBeVisible()
		await expect(page).toHaveURL(new RegExp(`/members/${member.id}\\?period=all$`))
		await expect(page).not.toHaveURL(/contributions/)
		for (const [old, target] of [['members/new', 'members/new'], ['anniversaries', 'members/anniversaries'], ['statistics', 'members/statistics'], ['', 'contributions/batch']]) {
			await page.goto(`${APP}/contributions/${old}`)
			await expect(page).toHaveURL(new RegExp(`vereinsbuchhaltung/${target}(\\?|$)`))
			await expect(tabButton(page, target.startsWith('members') ? 'Mitglieder' : 'Beiträge')).toHaveClass(/active/)
		}
	})

	test('Austritt steht im Abschnitt „Mitgliedschaft“ neben dem Eintritt und lässt begonnene Eingaben stehen (#485)', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Ada', lastName: `Austritt-${unique()}` })
		const region = await openMember(page, member)
		const membership = region.locator('.vbh-akte-section', { has: page.getByRole('heading', { name: 'Mitgliedschaft', exact: true }) })
		await expect(membership.getByLabel('Eintrittsdatum')).toBeVisible()
		await region.getByLabel('Telefon').fill('777')

		await membership.getByLabel('Austrittsdatum').fill('2031-12-31')
		await membership.getByRole('button', { name: 'Austritt erklären' }).click()
		await expect(membership.getByText('Austritt zum 31.12.2031.')).toBeVisible()
		await expect(region.getByLabel('Telefon')).toHaveValue('777')
		expect((await api.listMembers(request)).find((m) => m.id === member.id)).toMatchObject({ leftAt: '2031-12-31' })

		await membership.getByRole('button', { name: 'Austritt zurücknehmen' }).click()
		await expect(membership.getByLabel('Austrittsdatum')).toBeVisible()
	})

	test('Revisor bekommt über die Adresse keine Mitglieder-Seite', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Rita', lastName: `Revision-${unique()}` })
		await openApp(page, USERS.revisor)
		await page.goto(`${APP}/members/${member.id}`)
		await expect(tabButton(page, 'Übersicht')).toHaveClass(/active/)
		await expect(tabButton(page, 'Beiträge')).toBeVisible()
		await expect(tabButton(page, 'Mitglieder')).toHaveCount(0)
		await expect(page.getByRole('region', { name: /^Mitglied: / })).toHaveCount(0)
	})

	test('externen Spender aufnehmen: eigene Adresse, ohne Beitrag, danach zurück zu den Spenden', async ({ page, request }) => {
		const lastName = `Spenderin-${unique()}`
		await openList(page)
		await page.goto(`${APP}/members/new-donor`)
		const region = page.getByRole('region', { name: 'Externen Spender aufnehmen' })
		await expect(region.getByRole('heading', { name: 'Externen Spender aufnehmen' })).toBeVisible()
		await expect(region.getByRole('heading', { name: 'Beitrag (optional)' })).toHaveCount(0)
		await region.getByRole('textbox', { name: 'Nachname', exact: true }).fill(lastName)
		await region.getByRole('button', { name: 'Aufnehmen' }).click()
		await expect(region).toBeHidden()
		await expect(page).toHaveURL(/\/contributions\/donations/)
		expect((await api.listMembers(request)).find((m) => m.lastName === lastName).donorOnly).toBe(true)
	})

	test('scheitert bei der Aufnahme das Mandat, geht es in der Akte des angelegten Mitglieds weiter', async ({ page, request }) => {
		const lastName = `Halbfertig-${unique()}`
		await openList(page)
		await neuAnlegen(page, 'Mitglied')
		const region = page.getByRole('region', { name: 'Mitglied aufnehmen' })
		await region.getByRole('textbox', { name: 'Nachname', exact: true }).fill(lastName)
		await region.getByLabel('IBAN', { exact: true }).fill('DE02120300000000202051')
		await page.route('**/api/mandates', (route) => route.request().method() === 'POST'
			? route.fulfill({ status: 400, contentType: 'application/json', body: JSON.stringify({ message: 'Testfehler Mandat' }) })
			: route.fallback())
		await region.getByRole('button', { name: 'Aufnehmen' }).click()
		const akte = page.getByRole('region', { name: `Mitglied: ${lastName}` })
		await expect(akte.locator('section.vbh-mandate-panel')).toBeInViewport()
		expect((await api.listMembers(request)).filter((m) => m.lastName === lastName)).toHaveLength(1)
	})

	test('auf dem Telefon: nichts ragt seitlich heraus, die Speicherleiste liegt über der Fußleiste', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Mobi', lastName: `Telefon-${unique()}` })
		const region = await openMember(page, member)
		await page.setViewportSize({ width: 390, height: 844 })
		await region.getByLabel('Telefon').fill('777')
		const save = region.getByRole('button', { name: 'Speichern', exact: true })
		await expect(save).toBeInViewport({ ratio: 1 })
		// Die Beschriftung der Knöpfe steht ganz da, nicht mit „…“ gekürzt.
		expect(await save.locator('.button-vue__text').evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1)
		const bar = await region.locator('.vbh-memberpage-savebar').boundingBox()
		const bottomNav = await page.locator('.vbh-bottomnav').boundingBox()
		expect(bar.y + bar.height).toBeLessThanOrEqual(bottomNav.y + 1)
		expect(await region.evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1)
		await save.click()
		await expect(unsaved(region)).toBeHidden()
	})
})

test.describe('Zusatzfelder in den Einstellungen', () => {
	const settings = (page) => page.locator('#settings-section_zusatzfelder')

	test.beforeEach(({ request }) => api.deleteMemberFields(request))

	test('nur Verwalter haben auf der Mitglieder-Seite den Weg zu den Einstellungen', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Vera', lastName: `Verwaltung-${unique()}` })
		let region = await openMember(page, member, USERS.buchhalter)
		await expect(region.getByRole('link', { name: 'Zusatzfelder verwalten' })).toHaveCount(0)
		region = await openMember(page, member, USERS.admin)
		await region.getByRole('link', { name: 'Zusatzfelder verwalten' }).click()
		await expect(settings(page).getByText('Noch kein Zusatzfeld angelegt.')).toBeVisible()
	})

	test('bearbeiten, umsortieren, Typ gesperrt, benutzte Auswahl bleibt', async ({ page, request }) => {
		const status = await (await api.raw(request, 'POST', '/member-fields', { data: { name: 'Status', type: 'select', options: [{ label: 'aktiv' }, { label: 'passiv' }] }, expectOk: true })).json()
		await api.raw(request, 'POST', '/member-fields', { data: { name: 'Lizenz', type: 'text' }, expectOk: true })
		const member = await api.createMember(request, { firstName: 'Tim', lastName: `Typ-${unique()}`, customFields: { [status.id]: 1 } })

		await openSettingsPage(page, USERS.admin)
		const section = settings(page)
		await expect(section.locator('li strong')).toHaveText(['Status', 'Lizenz'])
		await section.getByRole('button', { name: 'Lizenz nach oben' }).click()
		await expect(section.locator('li strong')).toHaveText(['Lizenz', 'Status'])
		await expect.poll(async () => (await api.getJson(request, '/member-fields')).map((f) => f.name)).toEqual(['Lizenz', 'Status'])

		await section.getByRole('button', { name: 'Status bearbeiten' }).click()
		await expect(section.getByRole('combobox', { name: 'Typ', exact: true })).toBeDisabled()
		await section.getByRole('textbox', { name: 'Auswahlmöglichkeit 1', exact: true }).fill('ordentlich')
		await section.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(section.locator('li strong')).toHaveText(['Lizenz', 'Status'])

		// „ordentlich“ ist bei einem Mitglied gewählt und lässt sich nicht entfernen.
		await section.getByRole('button', { name: 'Status bearbeiten' }).click()
		await section.getByRole('button', { name: 'Auswahlmöglichkeit 1 entfernen' }).click()
		await section.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(page.getByText('„ordentlich“ ist noch bei 1 Mitglied ausgewählt').first()).toBeVisible()
		const stored = (await api.getJson(request, '/member-fields')).find((f) => f.name === 'Status')
		expect(stored.options.map((o) => o.label)).toEqual(['ordentlich', 'passiv'])

		const region = await openMember(page, member)
		await expect(region.getByRole('combobox', { name: 'Status', exact: true }).locator('option:checked')).toHaveText('ordentlich')
	})

	test('Zahl und einzeiliger Text: ausfüllen und speichern; langer Text steht gekürzt in der Liste', async ({ page, request }) => {
		for (const field of [{ name: 'Handicap', type: 'number' }, { name: 'Lizenznummer', type: 'text' }, { name: 'Werdegang', type: 'textarea', showInList: true }]) {
			await api.raw(request, 'POST', '/member-fields', { data: field, expectOk: true })
		}
		const member = await api.createMember(request, { firstName: 'Zora', lastName: `Zahl-${unique()}` })
		const region = await openMember(page, member)
		await region.getByLabel('Handicap').fill('12.5')
		await region.getByLabel('Lizenznummer').fill('A-17')
		await region.getByLabel('Werdegang').fill(Array.from({ length: 30 }, (_, i) => `Zeile ${i + 1}`).join('\n'))
		await region.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(unsaved(region)).toBeHidden()
		const stored = (await api.listMembers(request)).find((m) => m.id === member.id)
		expect(Object.values(stored.customFields).slice(0, 2)).toEqual(['12.5', 'A-17'])

		await region.getByRole('button', { name: 'Zur Mitgliederliste' }).click()
		const cell = row(page, member).locator('.vbh-mlist-clamp', { hasText: 'Zeile 1' })
		await expect(cell).toBeVisible()
		expect((await cell.boundingBox()).height).toBeLessThan(90)
	})

	test('ohne Beitragsmodul fehlt der Abschnitt', async ({ page, request }) => {
		await api.updateSettings(request, { membership_enabled: '0' })
		try {
			await openSettingsPage(page, USERS.admin)
			await expect(settings(page).getByRole('heading')).toHaveCount(0)
		} finally {
			await api.updateSettings(request, { membership_enabled: '1' })
		}
	})
})
