import { getContainer, runOcc } from '@nextcloud/e2e-test-server'
import { expect, test } from '@playwright/test'
import { capturedMails, clearCapturedMails, startMailCapture, stopMailCapture, waitForMailsTo } from './fixtures/mail-capture.mjs'
import { api, BANK_ACCOUNT, collectionEntry, INCOME_ACCOUNT, openApp, openSettingsPage, pickNcSelectOption, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Eigene Vorabinfo (#405) und regelmäßige Spenden (#406) von der Eingabe bis zur
// Mail und zur Zuwendungsbestätigung:
//   - Vorlage in den Einstellungen, abweichende Vorlage einer Beitragsgruppe
//   - eine Mail für mehrere Mitglieder mit demselben Konto
//   - „Vom Verein informiert“ an der Forderung: keine Mail mehr
//   - externer Spender mit Mandat, regelmäßige Spende, Einzug, Spendenkonto, Bestätigung
//
// Alle Mails gehen an einen sendmail-Ersatz im Container (fixtures/mail-capture.mjs).

const IBAN = 'DE02120300000000202051'
const DONATION_ACCOUNT = '4100'
const iso = (date) => date.toISOString().slice(0, 10)
const plusDays = (days) => iso(new Date(Date.now() + days * 86400000))
const germanDate = (isoDate) => isoDate.split('-').reverse().join('.')
const tag = Date.now().toString(36)

async function memberWithMandate(request, firstName, lastName, email, accountHolder) {
	const member = await api.createMember(request, { firstName, lastName, email })
	const mandate = await (await api.createMandate(request, { memberId: member.id, iban: IBAN, accountHolder, signedAt: '2024-01-01' })).json()
	await api.activateMandate(request, mandate.id)
	return { ...member, mandate }
}

async function claim(request, memberId, { amount, label, dueDate = plusDays(5), type = 'beitrag' }) {
	return (await api.raw(request, 'POST', '/claims', { expectOk: true, data: { memberId, type, amount, label, dueDate } })).json()
}

/** Der tägliche Lauf: Forderungen anlegen, Vorabinfos verschicken. */
async function runCycle() {
	const container = getContainer()
	const { stdout } = await runOcc(['background-job:list', '--output', 'json'], { container })
	const job = JSON.parse(stdout).find((j) => (j.class || '').includes('ContributionDueCycleJob'))
	await runOcc(['background-job:execute', String(job.id), '--force-execute'], { container })
}

const resetTemplate = (request) => api.raw(request, 'PUT', '/prenotification/template', { expectOk: true, data: { address: '', subject: '', body: '', bundle: false, changeDays: 5 } })

test.describe.serial('Vorabinfo-Vorlage und regelmäßige Spenden (#405, #406)', () => {
	test.setTimeout(90000)
	let donationAccount

	test.beforeAll(async ({ request }) => {
		await startMailCapture()
		await api.resetBook(request)
		await api.enableMembership(request, { club_street: 'Hauptstr. 1', club_postal_code: '12345', club_city: 'Beispielstadt' })
		const income = await api.accountByNumber(request, INCOME_ACCOUNT)
		donationAccount = await api.accountByNumber(request, DONATION_ACCOUNT)
		await api.raw(request, 'POST', '/sepa-import/settings', { expectOk: true, data: { contributionDefaultAccountId: income.id, donationDefaultAccountId: donationAccount.id } })
		await resetTemplate(request)
	})

	test.afterAll(async ({ request }) => {
		await resetTemplate(request)
		await api.raw(request, 'PUT', '/donation-receipts/settings', { data: { donation_receipts_enabled: false, donation_accounts: [] } })
		await stopMailCapture()
	})

	test('Einstellungen: Vorlage speichern, fehlende Positionen werden abgelehnt', async ({ page, request }) => {
		await openSettingsPage(page, USERS.admin)
		const section = page.locator('#settings-section_vorabinfo')
		const subject = section.getByRole('textbox', { name: 'Betreff', exact: true })
		const body = section.getByRole('textbox', { name: 'Text', exact: true })
		await expect(body).toHaveValue(/\{positionen\}/)

		await subject.fill('Einzug bei {verein} am {faelligkeit}')
		await body.fill('Hallo {vorname},')
		await section.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(section.getByRole('alert')).toContainText('{positionen}')

		await body.fill('Hallo {vorname},\n\nwir buchen bald ab:\n\n{positionen}\n\nÄnderungen bitte bis {aenderungsfrist}. Konto: {iban}')
		await section.getByLabel('Anrede').selectOption('du')
		await section.getByText('Eine Mail für mehrere Mitglieder mit demselben Konto').click()
		await section.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(page.getByText('Einstellungen gespeichert.').first()).toBeVisible()

		const template = await api.getJson(request, '/prenotification/template')
		expect(template).toMatchObject({ address: 'du', isDefault: false, bundle: true, changeDays: 5 })
	})

	test('Familie mit einem Konto bekommt eine Mail, wer informiert ist, keine', async ({ page, request }) => {
		const mail = `familie.${tag}@example.org`
		const anna = await memberWithMandate(request, 'Anna', `Familie${tag}`, mail, `Anna Familie${tag}`)
		const ben = await memberWithMandate(request, 'Ben', `Familie${tag}`, mail, `Anna Familie${tag}`)
		const carl = await memberWithMandate(request, 'Carl', `Informiert${tag}`, `carl.${tag}@example.org`)
		await claim(request, anna.id, { amount: 60, label: 'Erwachsene' })
		await claim(request, ben.id, { amount: 30, label: 'Kinder' })
		await claim(request, carl.id, { amount: 45, label: 'Rundbrief' })

		// „Vom Verein informiert“ an der Forderung
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		await visibleSection(page).getByRole('button', { name: 'Einzug', exact: true }).click()
		await visibleSection(page).getByRole('tab', { name: 'Forderungen', exact: true }).click()
		const row = visibleSection(page).locator('tr:visible', { hasText: `Carl Informiert${tag}` }).first()
		await row.getByRole('button', { name: /^Details zur Forderung/ }).click()
		await visibleSection(page).getByRole('button', { name: 'Vom Verein informiert' }).click()
		await page.getByRole('dialog', { name: 'Vom Verein informiert' }).getByRole('button', { name: 'Vermerken' }).click()
		await expect(visibleSection(page).getByText('Vom Verein selbst angekündigt:')).toBeVisible()

		await clearCapturedMails()
		await runCycle()

		const [sent] = await waitForMailsTo(mail)
		expect(sent.subject).toBe(`Einzug bei Testverein e.V. am ${germanDate(plusDays(5))}`)
		expect(sent.text).toContain('Hallo Anna,')
		expect(sent.text).toContain(`Anna Familie${tag} (Mandatsreferenz ${anna.mandate.mandateReference})`)
		expect(sent.text).toContain(`Ben Familie${tag} (Mandatsreferenz ${ben.mandate.mandateReference})`)
		expect(sent.text).toContain('Zusammen: 90,00 €')
		expect(sent.text).toContain(`Änderungen bitte bis ${germanDate(plusDays(0))}`)
		expect(sent.text).toContain('DE98ZZZ09999999999')
		const all = await capturedMails()
		expect(all.filter((m) => m.to.includes(mail))).toHaveLength(1)
		expect(all.filter((m) => m.to.includes(`carl.${tag}@example.org`))).toHaveLength(0)
	})

	test('Beitragsgruppe mit eigener Vorabinfo', async ({ page, request }) => {
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		await visibleSection(page).getByRole('button', { name: 'Beitragsgruppen', exact: true }).click()
		await visibleSection(page).getByRole('button', { name: '+ Beitragsgruppe' }).click()
		const dialog = page.getByRole('dialog', { name: 'Neue Beitragsgruppe' })
		await dialog.getByLabel('Name', { exact: true }).fill(`Jugend ${tag}`)
		await dialog.getByText('Eigene Vorabinfo zum Einzug für diese Gruppe').click()
		// Vorbelegt mit der allgemeinen Vorlage
		await expect(dialog.getByRole('textbox', { name: 'Betreff', exact: true })).toHaveValue('Einzug bei {verein} am {faelligkeit}')
		await dialog.getByRole('textbox', { name: 'Betreff', exact: true }).fill('Jugendbeitrag')
		await dialog.getByRole('button', { name: 'Anlegen' }).click()
		await expect(visibleSection(page).locator('tr:visible', { hasText: `Jugend ${tag}` })).toContainText('eigene Vorabinfo')

		const group = (await api.getJson(request, '/contribution-groups')).find((g) => g.name === `Jugend ${tag}`)
		expect(group.prenotification.subject).toBe('Jugendbeitrag')
		expect(group.prenotification.body).toContain('{positionen}')
	})

	test('Externer Spender: aufnehmen, regelmäßige Spende anlegen, einziehen, bestätigen', async ({ page, request }) => {
		const donor = `Dora Spenderin${tag}`
		await openApp(page, USERS.buchhalter)
		await switchTab(page, 'Beiträge')
		const section = visibleSection(page)
		await section.getByRole('button', { name: 'Spenden', exact: true }).click()
		await section.getByRole('button', { name: '+ Externer Spender' }).click()
		const admit = page.getByRole('region', { name: 'Externen Spender aufnehmen' })
		await expect(admit.getByText('Beitrag (optional)')).toHaveCount(0)
		await admit.getByLabel('Vorname').fill('Dora')
		await admit.getByLabel('Nachname').fill(`Spenderin${tag}`)
		await admit.getByLabel('E-Mail').fill(`dora.${tag}@example.org`)
		await admit.getByLabel('Straße').fill('Gartenweg 2')
		await admit.getByLabel('PLZ').fill('12345')
		await admit.getByLabel('Ort', { exact: true }).fill('Beispielstadt')
		await admit.getByLabel('IBAN', { exact: true }).fill(IBAN)
		await admit.getByLabel('Mandat unterschrieben am').fill(iso(new Date()))
		await admit.getByRole('button', { name: 'Aufnehmen' }).click()

		// Danach zurück bei den Spenden
		await expect(section.getByRole('heading', { name: 'Regelmäßige Spenden' })).toBeVisible()
		await section.getByRole('button', { name: '+ Spende', exact: true }).click()
		const dialog = page.getByRole('dialog', { name: 'Neue regelmäßige Spende' })
		await pickNcSelectOption(dialog, 'Mitglied oder externen Spender wählen …', donor)
		await dialog.getByLabel(/^Betrag je Einzug/).fill('25')
		await dialog.getByLabel('Turnus').selectOption('3')
		await dialog.getByLabel('Erster Einzug').fill(plusDays(18))
		await expect(dialog.getByRole('status')).toContainText(`${germanDate(plusDays(18))} über 25,00`)
		await dialog.getByRole('button', { name: 'Anlegen' }).click()

		const row = section.locator('tr:visible', { hasText: donor })
		await expect(row).toContainText('vierteljährlich')
		await expect(row).toContainText('extern')
		await expect(row).not.toContainText('kein Mandat')

		// Kein Mitglied: fehlt in der Liste, bis man externe Spender einblendet
		await section.getByRole('button', { name: 'Mitglieder', exact: true }).click()
		await expect(section.getByRole('button', { name: `Akte öffnen: ${donor}` })).toHaveCount(0)
		await section.getByText(/auch externe Spender/).click()
		await expect(section.getByRole('button', { name: `Akte öffnen: ${donor}` }).first()).toBeVisible()

		// Einzug: eigener Forderungstyp, eigenes Konto
		await runCycle()
		const claims = (await api.getJson(request, '/claims/overview')).claims.filter((c) => c.memberDisplayName === donor)
		expect(claims).toHaveLength(1)
		expect(claims[0]).toMatchObject({ type: 'spende', amount: 25, dueDate: plusDays(18) })

		const batch = await api.releaseAndSubmitDebitBatch(request, plusDays(18))
		const item = batch.items.find((i) => i.memberDisplayName === donor)
		expect(item).toBeTruthy()
		await api.importCamtStatement(request, [collectionEntry({ bookingDate: iso(new Date()), items: batch.items })])
		const worklist = (await api.bankReconciliation(request)).items[0]
		for (const detail of worklist.details) {
			await api.decideSepaDetail(request, detail.id, 'assign', { debitItemId: detail.candidates[0].debitItemId })
		}
		await api.settleSepaImport(request, worklist.bankTx.id)
		const journal = await api.listJournal(request)
		const bank = await api.accountByNumber(request, BANK_ACCOUNT)
		const booking = journal.find((j) => j.lines.some((l) => l.accountId === bank.id))
		expect(booking.lines.filter((l) => l.accountId === donationAccount.id).reduce((s, l) => s + l.creditCents, 0)).toBe(2500)

		// Zuwendungsbestätigung: der Spender ist schon zugeordnet
		const year = new Date().getFullYear()
		await api.raw(request, 'PUT', '/donation-receipts/settings', {
			expectOk: true,
			data: {
				donation_receipts_enabled: true,
				donation_fees_deductible: false,
				donation_basis: 'freistellung',
				donation_tax_office: 'Finanzamt Beispielstadt',
				donation_tax_number: '12/345/67890',
				donation_assessment_period: String(year - 1),
				donation_notice_date: `${year - 1}-03-01`,
				donation_purposes: 'des Sports (§ 52 Abs. 2 Satz 1 Nr. 21 AO)',
				donation_place: 'Beispielstadt',
				donation_signatory: 'Erika Muster, Kassenwartin',
				donation_accounts: [donationAccount.id],
			},
		})
		await openApp(page, 'admin')
		await switchTab(page, 'Buchungen')
		await page.locator('.vbh-subtabs').getByRole('button', { name: 'Spenden', exact: true }).click()
		const donation = page.locator('.vbh-donations tr', { hasText: donor }).first()
		await expect(donation).toContainText('25,00')
		await expect(donation.getByPlaceholder('– Spender wählen –')).toHaveCount(0)
		await donation.getByRole('button', { name: 'Einzeln bestätigen' }).click()
		await expect(donation).toContainText(/ZB-/)
	})

	test('Spende ändern und beenden', async ({ page, request }) => {
		const donor = `Dora Spenderin${tag}`
		await openApp(page, USERS.buchhalter)
		await page.goto(page.url().replace(/#.*$/, '').replace(/\/$/, '') + '/contributions/donations')
		const row = visibleSection(page).locator('tr:visible', { hasText: donor })
		await row.getByRole('button', { name: 'Aktionen' }).click()
		await page.getByRole('menuitem', { name: 'Spende ändern' }).click()
		const edit = page.getByRole('dialog', { name: `Spende von ${donor} ändern` })
		await edit.getByLabel(/^Betrag je Einzug/).fill('40')
		await edit.getByRole('button', { name: 'Speichern' }).click()
		await expect(row).toContainText('40,00')

		await row.getByRole('button', { name: 'Aktionen' }).click()
		await page.getByRole('menuitem', { name: 'Spende beenden' }).click()
		await page.getByRole('dialog', { name: `Spende von ${donor} beenden` }).getByRole('button', { name: 'Zurücknehmen' }).click()
		await expect(row).toContainText('zurückgenommen')
		expect((await api.getJson(request, '/donation-plans')).find((p) => p.donorName === donor).active).toBe(false)
	})
})
