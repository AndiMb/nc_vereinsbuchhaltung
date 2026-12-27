import { expect, test } from '@playwright/test'
import { api, BASE_URL, neuAnlegen, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Beitrag und Blättern auf der Mitglieder-Seite, Spaltenauswahl der Liste und
// der Unterreiter „Geburtstage und Jubiläen“ (#320).
//
// /reset räumt Mitglieder nicht ab, deshalb eindeutige Namen.

const unique = () => Math.random().toString(36).slice(2, 8)
const iso = (date) => date.toISOString().slice(0, 10)
const inDays = (days) => new Date(Date.now() + days * 86400000)
const yearsBefore = (date, years) => `${date.getUTCFullYear() - years}${iso(date).slice(4)}`

const memberPage = (page, member) => page.getByRole('region', { name: `Mitglied: ${member.displayName}` })
const table = (page) => visibleSection(page).locator('table.vbh-mlist-table')
const row = (page, member) => table(page).locator('tr', { hasText: member.displayName })
const feeCard = (region) => region.locator('#vbh-member-beitrag')

async function openList(page) {
	await openApp(page, USERS.buchhalter)
	await switchTab(page, 'Beiträge')
}

async function openMember(page, member) {
	await row(page, member).getByRole('button', { name: 'Akte öffnen' }).click()
	const region = memberPage(page, member)
	await expect(region).toBeVisible()
	return region
}

test.beforeAll(async ({ request }) => {
	await api.resetBook(request)
	await api.seedDefaultAccounts(request)
	await api.updateSettings(request, { membership_enabled: '1' })
})

test.describe('Mitglieder: Beitrag, Blättern, Spalten', () => {
	test('Beitrag zuweisen und ändern, offene Forderung und Sprung in den Einzug', async ({ page, request }) => {
		const suffix = unique()
		const member = await api.createMember(request, { firstName: 'Bea', lastName: `Beitrag-${suffix}` })
		await api.raw(request, 'POST', '/contribution-groups', {
			expectOk: true,
			data: { name: `Aktive ${suffix}`, minMonthlyAmount: 5, defaultMonthlyAmount: 10, allowedIntervals: [1, 12], defaultInterval: 12 },
		})
		await api.raw(request, 'POST', '/claims', {
			expectOk: true,
			data: { memberId: member.id, type: 'gebuehr', amount: 17.5, label: 'Aufnahmegebühr', dueDate: iso(inDays(20)) },
		})
		await openList(page)
		const region = await openMember(page, member)
		const card = feeCard(region)
		await expect(card.getByText('Kein laufender Beitrag.')).toBeVisible()
		await expect(card.getByRole('listitem')).toHaveCount(1)
		await expect(card.getByRole('listitem')).toContainText('17,50')

		await card.getByRole('button', { name: 'Beitrag zuweisen' }).click()
		const assign = page.getByRole('dialog', { name: /Zuweisung/ })
		await assign.getByLabel('Beitragsgruppe').selectOption({ label: `Aktive ${suffix}` })
		await assign.getByRole('button', { name: /^(Anlegen|Speichern|Zuweisen)$/ }).click()
		await expect(assign).toBeHidden()
		await expect(card).toContainText(`Aktive ${suffix}`)
		await expect(card).toContainText('120,00')
		await expect(card).toContainText('jährlich')

		await card.getByRole('button', { name: 'Beitrag ändern' }).click()
		const change = page.getByRole('dialog', { name: 'Beitrag ändern' })
		await change.getByLabel('Turnus').selectOption('1')
		await change.getByRole('button', { name: 'Speichern' }).click()
		await expect(change).toBeHidden()
		await expect(card).toContainText('monatlich')

		await card.getByRole('button', { name: 'Alle Forderungen im Einzug anzeigen' }).click()
		await expect(page).toHaveURL(/\/contributions\/batch/)
		await expect(visibleSection(page).locator('.vbh-claims-table tbody tr', { hasText: member.displayName })).toContainText('Aufnahmegebühr')
	})

	test('Blättern folgt der gefilterten Liste, auch wenn ein Mitglied durch die Änderung herausfällt', async ({ page, request }) => {
		const tag = `Blatt${unique()}`
		const members = []
		for (const name of ['A', 'B', 'C']) {
			members.push(await api.createMember(request, { firstName: name, lastName: tag }))
		}
		await openList(page)
		await visibleSection(page).getByRole('searchbox', { name: 'Suchen' }).fill(tag)
		await visibleSection(page).getByText('nur Auffälligkeiten').click()
		await expect(table(page).locator('tbody tr')).toHaveCount(3)

		const first = await openMember(page, members[0])
		await expect(first.getByText('1 von 3')).toBeVisible()
		await expect(first.getByRole('button', { name: 'Vorheriges Mitglied' })).toBeDisabled()
		// Mit E-Mail ist A nicht mehr auffällig.
		await first.getByLabel('E-Mail').fill(`a.${tag}@example.org`)

		// Ungespeichert: das Blättern fragt nach.
		await first.getByRole('button', { name: 'Nächstes Mitglied' }).click()
		const leave = page.getByRole('dialog', { name: 'Änderungen verwerfen?' })
		await leave.getByRole('button', { name: 'Abbrechen' }).click()
		await expect(first).toBeVisible()
		await first.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(first.getByText('Nicht gespeicherte Änderungen')).toHaveCount(0)

		await first.getByRole('button', { name: 'Nächstes Mitglied' }).click()
		const second = memberPage(page, members[1])
		await expect(second.getByText('2 von 3')).toBeVisible()
		await second.getByRole('button', { name: 'Nächstes Mitglied' }).click()
		const third = memberPage(page, members[2])
		await expect(third.getByRole('button', { name: 'Nächstes Mitglied' })).toBeDisabled()

		await third.getByRole('button', { name: 'Zur Mitgliederliste' }).click()
		await expect(table(page).locator('tbody tr')).toHaveCount(2)
	})

	test('Spalten ausblenden, gemerkt über das Neuladen', async ({ page, request }) => {
		const member = await api.createMember(request, { firstName: 'Sven', lastName: `Spalte-${unique()}` })
		await openList(page)
		const header = table(page).getByRole('columnheader', { name: 'Bankverbindung' })
		await expect(row(page, member)).toBeVisible()
		await expect(header).toBeVisible()
		const cells = await row(page, member).locator('td').count()

		await visibleSection(page).getByRole('button', { name: 'Spalten' }).click()
		await page.getByRole('menuitemcheckbox', { name: 'Bankverbindung' }).click()
		await expect(header).toHaveCount(0)
		await expect(row(page, member).locator('td')).toHaveCount(cells - 1)

		await page.reload()
		await expect(row(page, member)).toBeVisible()
		await expect(header).toHaveCount(0)
	})

	test('Aufnahme: IBAN allein ergibt nur einen Entwurf, das Geburtsdatum wird gespeichert', async ({ page, request }) => {
		const lastName = `Aufnahme-${unique()}`
		await openApp(page, USERS.buchhalter)
		await neuAnlegen(page, 'Mitglied')
		const region = page.getByRole('region', { name: 'Mitglied aufnehmen' })
		await region.getByLabel('Vorname').fill('Gerd')
		await region.getByLabel('Nachname').fill(lastName)
		await region.getByLabel('Geburtsdatum').fill('1961-04-02')
		await region.getByLabel('IBAN', { exact: true }).fill('DE02120300000000202051')
		await region.getByRole('button', { name: 'Aufnehmen' }).click()
		await expect(region).toBeHidden()

		const member = (await api.listMembers(request)).find((m) => m.lastName === lastName)
		expect(member.birthDate).toBe('1961-04-02')
		expect((await api.mandatesByMember(request, member.id))[0].status).toBe('entwurf')
	})
})

test.describe('Geburtstage und Jubiläen', () => {
	test('zeigt Geburtstag und Jubiläum, filtert nach Anlass und öffnet die Akte', async ({ page, request }) => {
		const suffix = unique()
		const soon = inDays(10)
		const birthday = await api.createMember(request, { firstName: 'Gabi', lastName: `Geburtstag-${suffix}`, birthDate: yearsBefore(soon, 50) })
		const plain = await api.createMember(request, { firstName: 'Paul', lastName: `Unrund-${suffix}`, birthDate: yearsBefore(soon, 43) })
		const jubilee = await api.createMember(request, { firstName: 'Jule', lastName: `Jubel-${suffix}`, joinedAt: yearsBefore(soon, 25) })
		await openList(page)
		const section = visibleSection(page)
		await section.getByRole('button', { name: 'Geburtstage und Jubiläen' }).click()
		await expect(page).toHaveURL(/\/contributions\/anniversaries/)

		const entry = (member) => visibleSection(page).locator('.vbh-anniversaries tbody tr', { hasText: member.displayName })
		await expect(entry(birthday)).toContainText('wird 50 Jahre alt')
		await expect(entry(plain)).toContainText('wird 43 Jahre alt')
		await expect(entry(jubilee)).toContainText('25 Jahre Mitglied')

		await section.getByLabel('Anlass').selectOption('round')
		await expect(entry(birthday)).toBeVisible()
		await expect(entry(plain)).toHaveCount(0)
		await expect(entry(jubilee)).toHaveCount(0)

		await entry(birthday).getByRole('button', { name: 'Akte öffnen' }).click()
		await expect(memberPage(page, birthday).getByLabel('Geburtsdatum')).toHaveValue(birthday.birthDate)
		await page.goBack()
		await expect(entry(birthday)).toBeVisible()
	})

	test('auf dem Telefon ragt nichts seitlich heraus', async ({ page, request }) => {
		await api.createMember(request, { firstName: 'Mona', lastName: `Mobil-${unique()}`, birthDate: yearsBefore(inDays(5), 30) })
		await page.setViewportSize({ width: 390, height: 844 })
		await openApp(page, USERS.buchhalter)
		await page.goto(`${BASE_URL}/index.php/apps/vereinsbuchhaltung/contributions/anniversaries`)
		await expect(visibleSection(page).getByText('wird 30 Jahre alt').first()).toBeVisible()
		await expect(visibleSection(page).locator('.vbh-subtabs button.active')).toBeInViewport({ ratio: 0.95 })
		const overflow = await visibleSection(page).locator('.vbh-sectionbody').evaluate((el) => el.scrollWidth - el.clientWidth)
		expect(overflow).toBeLessThanOrEqual(0)
	})
})
