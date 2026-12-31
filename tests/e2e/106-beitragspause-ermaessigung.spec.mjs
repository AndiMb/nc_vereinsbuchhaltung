import { runOcc } from '@nextcloud/e2e-test-server'
import { expect, test } from '@playwright/test'
import { inNextcloud } from './fixtures/girocode.mjs'
import { startMailCapture, stopMailCapture, waitForMailsTo } from './fixtures/mail-capture.mjs'
import { api, BELEG_PNG, memberPage, openAkte, openApp, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Beitragspause und Nachweis für ermäßigte Beiträge, beide Seiten im Browser
// und mit den echten Mails. Die Fristen selbst (28/14 Tage, Tageslauf an
// verschiedenen Tagen) prüfen MemberPauseServiceTest, ReductionServiceTest und
// ClaimGenerationServiceTest; hier läuft der Tageslauf einmal wirklich, die
// abgelaufene Frist wird dafür in der Datenbank gesetzt.

const suffix = Math.random().toString(36).slice(2, 8)
const REDUCED = `Studierende ${suffix}`
const NORMAL = `Vollbeitrag ${suffix}`
const PAUSER = { firstName: 'Paula', lastName: `Pause-${suffix}`, email: `paula.${suffix}@example.org` }
const STUDENT = { firstName: 'Sascha', lastName: `Studium-${suffix}`, email: `sascha.${suffix}@example.org` }

const currentMonth = () => new Date().toISOString().slice(0, 7)

function addMonths(month, count) {
	const [y, m] = month.split('-').map(Number)
	return new Date(Date.UTC(y, m - 1 + count, 1)).toISOString().slice(0, 7)
}

function monthName(month) {
	return new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${month}-01T00:00:00Z`))
}

async function runDueCycle() {
	const { stdout } = await runOcc(['background-job:list', '--output=json', '--limit=1000'])
	const job = JSON.parse(stdout).find((j) => (j.class || '').includes('ContributionDueCycleJob'))
	expect(job, 'ContributionDueCycleJob ist registriert').toBeTruthy()
	await runOcc(['background-job:execute', String(job.id), '--force-execute'])
}

async function postJson(request, path, data) {
	return (await api.raw(request, 'POST', path, { data, expectOk: true })).json()
}

test.describe.serial('Beitragspause und Ermäßigung', () => {
	let normalGroup
	let pauser
	let student
	let assignmentId

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.updateSettings(request, { self_service_enabled: '1', membership_enabled: '1', club_name: 'Testverein e.V.' })
		normalGroup = await postJson(request, '/contribution-groups', { name: NORMAL, minMonthlyAmount: 20, defaultMonthlyAmount: 20, allowedIntervals: [1, 12], defaultInterval: 1, isActive: true })
		const reduced = await postJson(request, '/contribution-groups', { name: REDUCED, minMonthlyAmount: 5, defaultMonthlyAmount: 8, allowedIntervals: [1, 12], defaultInterval: 1, isActive: true })
		pauser = await api.createMember(request, PAUSER)
		student = await api.createMember(request, STUDENT)
		await api.linkMember(request, student.id, USERS.ohneRolle)
		const validFrom = new Date().toISOString().slice(0, 10)
		await postJson(request, '/assignments', { memberId: pauser.id, groupId: normalGroup.id, intervalMonths: 1, monthlyAmount: 20, paymentMethod: 'ueberweisung', validFrom })
		assignmentId = (await postJson(request, '/assignments', { memberId: student.id, groupId: reduced.id, intervalMonths: 1, monthlyAmount: 8, paymentMethod: 'ueberweisung', validFrom })).id
		await startMailCapture()
	})

	test.afterAll(async ({ request }) => {
		await stopMailCapture()
		if (student) { await api.unlinkMember(request, student.id) }
		await api.updateSettings(request, { self_service_enabled: '0', membership_enabled: '0' })
	})

	test('Pause eintragen, Ende nachtragen, zurücknehmen und zum nächsten Monat beenden', async ({ page }) => {
		const next = addMonths(currentMonth(), 1)
		await openAkte(page, USERS.buchhalter, pauser.displayName)
		const box = memberPage(page, pauser.displayName).getByTestId('member-pause')

		// Vorgabe: ab dem nächsten Monat, Ende offen
		await box.getByRole('button', { name: 'Beitrag pausieren' }).click()
		await box.getByRole('button', { name: 'Pause eintragen' }).click()
		await expect(box.getByText(`Pause ab ${monthName(next)}, das Ende ist offen.`)).toBeVisible()
		let mails = await waitForMailsTo(PAUSER.email, { count: 1 })
		expect(mails[0].subject).toContain(monthName(next))

		// Ende nachtragen
		const end = addMonths(currentMonth(), 3)
		await box.getByRole('button', { name: 'Ende festlegen' }).click()
		await box.getByLabel('Letzter Monat ohne Beitrag').selectOption(end)
		await box.getByRole('button', { name: 'Speichern' }).click()
		await expect(box.getByText(`bis einschließlich ${monthName(end)}. Ab ${monthName(addMonths(end, 1))} läuft der Beitrag wieder.`)).toBeVisible()
		mails = await waitForMailsTo(PAUSER.email, { count: 2 })
		expect(mails[1].text).toContain(monthName(end))

		// Noch nicht begonnen: zurücknehmen
		await box.getByRole('button', { name: 'Pause zurücknehmen' }).click()
		await page.getByRole('dialog').getByRole('button', { name: 'Pause zurücknehmen' }).click()
		await expect(box.getByRole('button', { name: 'Beitrag pausieren' })).toBeVisible()

		// Ab sofort, dann zum nächsten Monat beenden
		await box.getByRole('button', { name: 'Beitrag pausieren' }).click()
		await box.getByLabel('Erster Monat ohne Beitrag').selectOption(currentMonth())
		await box.getByRole('button', { name: 'Pause eintragen' }).click()
		await box.getByRole('button', { name: 'Zum nächsten Monat beenden' }).click()
		await page.getByRole('dialog').getByRole('button', { name: 'Pause beenden' }).click()
		await expect(box.getByText(`Ab ${monthName(next)} läuft der Beitrag wieder.`)).toBeVisible()
		mails = await waitForMailsTo(PAUSER.email, { count: 5 })
		expect(mails[4].text).toContain(`Ab ${monthName(next)}`)

		// In der Liste steht die laufende Pause statt „aktiv“
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Mitglieder')
		await expect(visibleSection(page).locator('.vbh-mlist-table tr', { hasText: pauser.displayName })).toContainText('Pause bis')
	})

	test('Gruppe als ermäßigt markieren, Mitglied wird um den Nachweis gebeten', async ({ page }) => {
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		await visibleSection(page).getByRole('button', { name: 'Beitragsgruppen', exact: true }).click()
		const row = visibleSection(page).locator('tr', { hasText: REDUCED }).first()
		await row.getByRole('button', { name: 'Bearbeiten' }).click()
		const dialog = page.getByRole('dialog')
		await dialog.getByText('Ermäßigter Beitrag: Mitglieder müssen einen Nachweis hochladen').click()
		await dialog.getByLabel('Ohne gültigen Nachweis gilt').selectOption({ label: NORMAL })
		await dialog.getByLabel('Was ist ein Nachweis?').fill('Immatrikulationsbescheinigung')
		await expect(dialog.getByText('In dieser Gruppe ist schon 1 Mitglied.')).toBeVisible()
		await dialog.getByRole('button', { name: 'Speichern' }).click()
		await expect(row.getByText('ermäßigt, mit Nachweis')).toBeVisible()

		await runDueCycle()
		const [mail] = await waitForMailsTo(STUDENT.email)
		expect(mail.subject).toContain('Bitte lade')
		expect(mail.text).toContain('Immatrikulationsbescheinigung')
		expect(mail.text).toContain('20,00')
	})

	test('Mitglied lädt hoch, Verein lehnt ab, Mitglied lädt neu hoch, Verein bestätigt', async ({ page, browser }) => {
		const selfContext = await browser.newContext()
		const selfPage = await selfContext.newPage()
		await openApp(selfPage, USERS.ohneRolle)
		const card = selfPage.getByTestId('self-reduction')
		await expect(card).toContainText('fehlt noch ein Nachweis')
		await card.locator('input[type="file"]').setInputFiles({ name: 'alt.png', mimeType: 'image/png', buffer: BELEG_PNG })
		await expect(card).toContainText('ist angekommen')

		await openAkte(page, USERS.buchhalter, student.displayName)
		const box = memberPage(page, student.displayName).getByTestId('member-reduction')
		await expect(box.getByText('Nachweis wartet auf Prüfung')).toBeVisible()
		await box.getByRole('button', { name: /^Nachweis ablehnen/ }).click()
		await box.getByLabel('Warum reicht der Nachweis nicht?').fill('Das Semester ist nicht lesbar.')
		await box.getByRole('button', { name: 'Nachweis ablehnen', exact: true }).click()
		await expect(box.getByText('Nachweis abgelehnt, neuer fehlt')).toBeVisible()
		const rejected = await waitForMailsTo(STUDENT.email, { count: 2 })
		expect(rejected[1].text).toContain('Das Semester ist nicht lesbar.')

		await selfPage.reload()
		await expect(card).toContainText('Das Semester ist nicht lesbar.')
		await card.locator('input[type="file"]').setInputFiles({ name: 'neu.png', mimeType: 'image/png', buffer: BELEG_PNG })
		await expect(card).toContainText('ist angekommen')

		await page.reload()
		await expect(box.getByRole('link', { name: 'Dokument ansehen' })).toBeVisible()
		const confirmButton = box.getByRole('button', { name: 'Ermäßigung bestätigen' })
		await expect(confirmButton).toBeDisabled()
		await box.getByRole('button', { name: /^Ende Sommersemester/ }).click()
		await confirmButton.click()
		await expect(box.getByText(/anerkannt bis 30\.09\.\d{4}/)).toBeVisible()
		await waitForMailsTo(STUDENT.email, { count: 3 })

		await selfPage.reload()
		await expect(card).toContainText('gilt bis zum 30.09.')
		// Der nächste Nachweis darf auch früher kommen.
		await expect(card.getByRole('button', { name: 'Neuen Nachweis hochladen' })).toBeVisible()
		await selfContext.close()
	})

	test('Fremde Zuweisungen und Dokumente bleiben für das Mitglied unerreichbar', async ({ request }) => {
		const others = await api.getJson(request, '/assignments')
		const foreign = others.find((a) => a.memberId === pauser.id)
		const upload = await api.raw(request, 'POST', `/self/assignments/${foreign.id}/reduction-proof`, { user: USERS.ohneRolle, data: {} })
		expect(upload.status()).toBe(404)
		const [state] = await api.getJson(request, '/reductions')
		const view = await api.raw(request, 'GET', `/reduction-proofs/${state.proof.id}/view`, { user: USERS.ohneRolle })
		expect(view.status()).toBe(403)
	})

	test('Nach Ablauf der Frist gilt automatisch der normale Beitrag', async ({ request }) => {
		// Ermäßigung und Frist sind gestern abgelaufen.
		await inNextcloud(String.raw`
$yesterday = (new \DateTime('-1 day'))->format('Y-m-d');
$proofs = \OCP\Server::get(\OCA\Vereinsbuchhaltung\Db\ReductionProofMapper::class);
foreach ($proofs->findByAssignment((int)$argv[1]) as $proof) { $proof->setValidUntil($yesterday); $proofs->update($proof); }
$assignments = \OCP\Server::get(\OCA\Vereinsbuchhaltung\Db\AssignmentMapper::class);
$assignment = $assignments->find((int)$argv[1]);
$assignment->setProofDue($yesterday);
$assignments->update($assignment);
echo 'VBH-RESULT ' . json_encode(['ok' => true]);
`, [String(assignmentId)])
		await runDueCycle()

		const after = (await api.getJson(request, '/assignments')).find((a) => a.id === assignmentId)
		expect(after.groupId).toBe(normalGroup.id)
		expect(after.monthlyAmountCents).toBe(2000)
		const mails = await waitForMailsTo(STUDENT.email, { count: 4 })
		expect(mails[3].subject).toContain('Beitrag wurde umgestellt')
		expect(mails[3].text).toContain(NORMAL)
		expect(await api.getJson(request, '/reductions')).toEqual([])
	})

	test('Mitglied beantragt die Ermäßigung selbst, Verein bestätigt und die Gruppe wechselt', async ({ page, browser, request }) => {
		const selfContext = await browser.newContext()
		const selfPage = await selfContext.newPage()
		await openApp(selfPage, USERS.ohneRolle)
		const offer = selfPage.getByTestId('self-reduction-offer')
		await offer.getByRole('button', { name: 'Ermäßigung beantragen' }).click()
		await expect(offer).toContainText(REDUCED)
		await expect(offer).toContainText('8,00')
		await expect(offer).toContainText('Als Nachweis gilt: Immatrikulationsbescheinigung')
		await offer.locator('input[type="file"]').setInputFiles({ name: 'antrag.png', mimeType: 'image/png', buffer: BELEG_PNG })
		// Erst der zweite Klick stellt den Antrag.
		await expect(offer).toContainText('Ausgewählt: antrag.png')
		await offer.getByRole('button', { name: 'Antrag absenden' }).click()
		await expect(offer).toContainText('Antrag ist angekommen')
		expect((await api.getJson(request, '/assignments')).find((a) => a.id === assignmentId).groupId).toBe(normalGroup.id)

		await openAkte(page, USERS.buchhalter, student.displayName)
		const box = memberPage(page, student.displayName).getByTestId('member-reduction')
		await expect(box.getByText('Ermäßigung beantragt')).toBeVisible()
		await expect(box).toContainText(`von „${NORMAL}“ zu „${REDUCED}“`)
		const badge = page.locator('.vbh-tasks-anchor')
		await expect(badge).toHaveText(/\d/)
		const openTasks = await badge.innerText()
		await expect(box).toContainText('Bitte erst wählen, bis wann die Ermäßigung gilt.')
		await box.getByRole('button', { name: /^Ende Wintersemester/ }).click()
		await box.getByRole('button', { name: 'Ermäßigung bestätigen' }).click()
		await expect(box.getByText(/anerkannt bis 31\.03\.\d{4}/)).toBeVisible()
		// Die erledigte Aufgabe verschwindet gleich, nicht erst beim nächsten Abgleich.
		await expect(badge).not.toHaveText(openTasks, { timeout: 10000 })
		await expect(memberPage(page, student.displayName).locator('.vbh-memberfee-facts')).toContainText(REDUCED)

		const after = (await api.getJson(request, '/assignments')).find((a) => a.id === assignmentId)
		expect(after.monthlyAmountCents).toBe(800)
		const mails = await waitForMailsTo(STUDENT.email, { count: 5 })
		expect(mails[4].text).toContain(REDUCED)
		await selfPage.reload()
		await expect(selfPage.getByTestId('self-reduction')).toContainText('gilt bis zum 31.03.')
		await selfContext.close()
	})
})
