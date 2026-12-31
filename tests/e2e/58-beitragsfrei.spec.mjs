import { getContainer, runOcc } from '@nextcloud/e2e-test-server'
import { expect, test } from '@playwright/test'
import { api, E2E_TIME_ZONE, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Beitragsfreie Zuweisung (0 €): so bildet ein Verein Pausen und Passivmitgliedschaften ab, etwa mit einer
// Beitragsgruppe „Ruhend“. Für eine solche Zuweisung entstehen keine Forderungen, es wird nichts eingezogen,
// ein Mandat ist nicht nötig, und die Mitgliederliste sagt „beitragsfrei“. Die App hält die beitragsfreien
// Perioden im Hintergrund fest, damit eine spätere Betragserhöhung sie nicht rückwirkend nachfordert.

const GROUP_NAME = 'Ruhend E2E'
const PAYING_GROUP_NAME = 'Zahlend E2E'
// In der Vereinszone: der Server rechnet „heute“ dort (#263).
const today = () => new Intl.DateTimeFormat('sv-SE', { timeZone: E2E_TIME_ZONE }).format(new Date())
const suffix = () => `${Date.now() % 100000}`

async function enableMembership(request) {
	await api.updateSettings(request, { membership_enabled: '1', club_name: 'Testverein e.V.' })
}

async function ensureGroup(request) {
	const groups = await api.getJson(request, '/contribution-groups')
	let group = groups.find((g) => g.name === GROUP_NAME)
	if (!group) {
		group = await (await api.raw(request, 'POST', '/contribution-groups', {
			expectOk: true,
			data: { name: GROUP_NAME, minMonthlyAmount: 0, defaultMonthlyAmount: 0, allowedIntervals: [12], defaultInterval: 12, isActive: true },
		})).json()
	}
	return group
}

/** Der tägliche Lauf (erzeugt Forderungen, verschickt Vorabinfos), genau wie der Cron ihn ausführt. */
async function runDailyJob() {
	const container = getContainer()
	const { stdout } = await runOcc(['background-job:list', '--output', 'json'], { container })
	const job = JSON.parse(stdout).find((j) => (j.class || '').includes('ContributionDueCycleJob'))
	expect(job, 'ContributionDueCycleJob ist registriert').toBeTruthy()
	await runOcc(['background-job:execute', String(job.id), '--force-execute'], { container })
}

/** Die Forderungen dieses Mitglieds, wie die Oberfläche sie bekommt. */
async function claimsOf(request, member) {
	return (await api.getJson(request, '/claims')).filter((c) => c.memberId === member.id)
}

test.describe('Beitragsfreie Zuweisung (0 €)', () => {
	let group
	let member
	let assignment

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await enableMembership(request)
		group = await ensureGroup(request)
		// Lastschrift, aber bewusst OHNE Mandat: bei 0 € ist nichts einzuziehen, also auch kein Störfall.
		member = await api.createMember(request, { firstName: 'Pause', lastName: `Ruhend-${suffix()}`, email: `pause.ruhend-${suffix()}@example.org` })
		assignment = await (await api.raw(request, 'POST', '/assignments', {
			expectOk: true,
			data: { memberId: member.id, groupId: group.id, intervalMonths: 12, monthlyAmount: 0, paymentMethod: 'direct_debit', validFrom: today() },
		})).json()
	})

	test('der Tageslauf legt keine Forderung an und meldet keinen Störfall „Mandat fehlt“', async ({ request }) => {
		test.setTimeout(60000)
		await runDailyJob()

		expect(await claimsOf(request, member)).toEqual([])
		const openItems = await api.getJson(request, '/open-items')
		expect(openItems.filter((o) => o.memberId === member.id)).toEqual([])

		const tasks = await api.getJson(request, '/tasks', { user: USERS.buchhalter })
		expect(tasks.filter((t) => String(t.message).includes(member.displayName))).toEqual([])
	})

	// Der Lauf geht die Zuweisungen der Reihe nach durch. Scheiterte er an der beitragsfreien
	// (der Betrag 0 fehlte im INSERT), bekäme danach niemand mehr eine Forderung - und von außen
	// sähe das genauso aus wie „keine Forderung für das beitragsfreie Mitglied“.
	test('der Tageslauf legt für ein zahlendes Mitglied nach dem beitragsfreien die Forderung an', async ({ request }) => {
		test.setTimeout(60000)
		const groups = await api.getJson(request, '/contribution-groups')
		const paying = groups.find((g) => g.name === PAYING_GROUP_NAME) ?? await (await api.raw(request, 'POST', '/contribution-groups', {
			expectOk: true,
			data: { name: PAYING_GROUP_NAME, minMonthlyAmount: 1, defaultMonthlyAmount: 5, allowedIntervals: [12], defaultInterval: 12, isActive: true },
		})).json()
		const payer = await api.createMember(request, { firstName: 'Zahlt', lastName: `Weiter-${suffix()}`, email: `zahlt.weiter-${suffix()}@example.org` })
		await api.raw(request, 'POST', '/assignments', {
			expectOk: true,
			data: { memberId: payer.id, groupId: paying.id, intervalMonths: 12, monthlyAmount: 5, paymentMethod: 'ueberweisung', validFrom: today() },
		})

		await runDailyJob()

		// Ab 21 Tage vor dem Jahreswechsel legt der Lauf auch schon die Forderung der nächsten
		// Periode an (Vorwarnfenster). Gezählt wird deshalb die der laufenden.
		expect((await claimsOf(request, payer)).filter((c) => c.periodStart === today())).toHaveLength(1)
		expect(await claimsOf(request, member)).toEqual([])
	})

	test('die Mitgliederliste zeigt „beitragsfrei“ und keine Auffälligkeit, obwohl ein Mandat fehlt', async ({ page }) => {
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Mitglieder')
		const row = visibleSection(page).locator('table.vbh-table:visible tr', { hasText: member.displayName })
		await expect(row).toContainText('beitragsfrei')
		await expect(row).not.toContainText('kein Mandat')
	})

	test('eine spätere Betragserhöhung fordert die beitragsfreie Periode nicht rückwirkend nach', async ({ request }) => {
		test.setTimeout(60000)
		const resp = await api.raw(request, 'PUT', `/assignments/${assignment.id}`, { data: { monthlyAmount: 10 } })
		expect(resp.ok(), `Betrag anheben: ${resp.status()} ${await resp.text()}`).toBeTruthy()

		await runDailyJob()

		// Die laufende Periode war beitragsfrei und bleibt es. Eine Forderung für die Zeit ab Beginn der Zuweisung
		// (bis heute) darf es nicht geben; eine für das nächste Jahr wäre erst kurz vor dessen Beginn möglich.
		const rueckwirkend = (await claimsOf(request, member)).filter((c) => c.periodStart <= today())
		expect(rueckwirkend).toEqual([])
	})

	test('der CSV-Import nimmt Betrag 0 ohne IBAN, Start und Frequenz an', async ({ page, request }) => {
		test.setTimeout(90000)
		const name = `Import Ruhend-${suffix()}`
		const csv = ['Name;E-Mail;Beitragsgruppe;Betrag', `${name};import.ruhend-${suffix()}@example.org;${GROUP_NAME};0,00`].join('\r\n')

		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Mitglieder')
		await visibleSection(page).getByRole('button', { name: 'Liste einlesen', exact: true }).click()
		const dialog = page.getByRole('dialog', { name: 'Mitgliederliste einlesen' })
		await expect(dialog).toBeVisible()

		await dialog.locator('input[type="file"]').setInputFiles({ name: 'ruhend.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf-8') })
		await dialog.getByRole('button', { name: 'Prüfen', exact: true }).click()

		// Keine Fehlermeldung („Unlesbarer oder nicht positiver Betrag“ gab es früher für 0 €): die Zeile ist in Ordnung.
		const row = dialog.locator('tr', { hasText: name })
		await expect(row.getByText('nur Zuweisung', { exact: true })).toBeVisible()
		await expect(row.getByText('Fehler', { exact: true })).toHaveCount(0)
		await expect(dialog.getByText('1 von 1 Zeilen sind in Ordnung', { exact: false })).toBeVisible()

		await dialog.getByRole('button', { name: '1 Zeile übernehmen', exact: true }).click()
		await page.getByRole('dialog', { name: 'Mitglieder übernehmen' }).getByRole('button', { name: 'Übernehmen', exact: true }).click()
		await expect(dialog.getByText('1 von 1 Zeilen übernommen', { exact: false })).toBeVisible()

		const members = await api.getJson(request, '/members')
		const imported = members.find((m) => m.displayName === name)
		expect(imported, 'das Mitglied wurde angelegt').toBeTruthy()
		const assignments = (await api.getJson(request, '/assignments')).filter((a) => a.memberId === imported.id)
		expect(assignments).toHaveLength(1)
		expect(assignments[0].monthlyAmount).toBe(0)
		expect(assignments[0].validFrom).toBe(today())
	})
})
