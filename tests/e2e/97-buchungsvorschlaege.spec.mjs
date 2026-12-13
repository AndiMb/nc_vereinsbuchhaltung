import { expect, test } from '@playwright/test'
import { api, authHeaders, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, BASE_URL, INCOME_ACCOUNT, OCS_PROPOSALS_ENDPOINT, openApp, skipBookingTour, switchTab, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Buchungsvorschläge anderer Apps (#321): eine fremde App liefert über die
// öffentliche OCS-Schnittstelle, der Buchhalter bucht in „Zuzuordnen“ – als
// eigene Buchung oder als Aufteilung einer passenden Bankzeile – oder verwirft.
//
// Zugleich der erste Aufruf der OCS-Routen durch eine echte Nextcloud: Status,
// OCS-Umschlag, Rollen und Capability werden hier am Server festgestellt, nicht
// an Mocks.
//
// Vorschläge sind kein Geld: weder Geldbestand noch „offen“-Summe noch die Zahl
// der zuzuordnenden Umsätze ändern sich durch sie. Gebucht über den Chip ergibt
// dieselben Zahlen wie eine Zuordnung derselben Bankzeile ohne Vorschläge.
//
// Wiederholbar: jeder Test setzt den Bestand zurück, und Referenzen, Texte und
// Verwendungszwecke tragen Lauf-Kennung und Wiederholungsnummer.

const RUN = Date.now().toString(36)
const TODAY = new Date().toISOString().slice(0, 10)
const SOURCE = 'Vereinsverwaltung'

/** Ein Datum `days` Tage neben heute, im selben Kalenderjahr (sonst in die andere Richtung). */
function nearToday(days) {
	const shift = (d) => {
		const date = new Date(`${TODAY}T00:00:00Z`)
		date.setUTCDate(date.getUTCDate() + d)
		return date.toISOString().slice(0, 10)
	}
	const forward = shift(days)
	return forward.slice(0, 4) === TODAY.slice(0, 4) ? forward : shift(-days)
}

/** Eindeutige Kennung je Test und Versuch. */
const uid = (testInfo, tag) => `${tag}-${RUN}-${testInfo.repeatEachIndex}-${testInfo.retry}`

/** Der eine Vorschlag zu einer Referenz, über die öffentliche Schnittstelle gelesen. */
async function byRef(request, externalRef, { user = USERS.buchhalter } = {}) {
	const res = await api.ocs(request, 'GET', `/proposals?externalRef=${encodeURIComponent(externalRef)}`, { user, expectStatus: 200 })
	expect(res.data, `genau ein Vorschlag zu ${externalRef}`).toHaveLength(1)
	return res.data[0]
}

/** Vorschlag liefern, wie es die fremde App tut; erwartet 201. */
async function deliver(request, fields, { user = USERS.buchhalter } = {}) {
	const res = await api.ocs(request, 'POST', '/proposals', { user, data: { date: TODAY, source: SOURCE, ...fields }, expectStatus: 201 })
	return res.data
}

/** Die interne id eines offenen Vorschlags (die Oberfläche kennt sie, die Schnittstelle nach außen nicht). */
async function internalId(request, externalRef) {
	const hit = (await api.getJson(request, '/proposals')).find((p) => p.externalRef === externalRef)
	expect(hit, `offener Vorschlag ${externalRef} in der internen Liste`).toBeTruthy()
	return hit.id
}

/** Interne id und Stand (updatedAt) eines offenen Vorschlags, wie die Oberfläche sie lädt. */
async function internalEntry(request, externalRef) {
	const hit = (await api.getJson(request, '/proposals')).find((p) => p.externalRef === externalRef)
	expect(hit, `offener Vorschlag ${externalRef} in der internen Liste`).toBeTruthy()
	return hit
}

/** Zahl der Buchungssätze im Journal. */
async function journalCount(request) {
	return (await api.listJournal(request)).length
}

/** Status einer Bankzeile und ihr Buchungssatz. */
async function txState(request, id) {
	const tx = (await api.listTransactions(request)).find((t) => t.id === id)
	return { status: tx.status, journalId: tx.journalId ?? null }
}

/**
 * Wartet in die nächste volle Sekunde: updatedAt wird sekundengenau
 * gespeichert. Ein Ersetzen rückt den Stand zwar mindestens eine Sekunde vor;
 * die Tests warten trotzdem, damit sie zeigen, dass der Stand bei einer
 * unveränderten Lieferung auch über die Sekundengrenze hinweg bleibt und ein
 * Ersetzen nicht nur zufällig in einer neuen Sekunde liegt.
 */
async function nextSecond() {
	await new Promise((resolve) => setTimeout(resolve, 1100))
}

/** Geld-Kennzahlen: Geldbestand und „offen“ aus /journal/balances, Zahl der zuzuordnenden Umsätze. */
async function money(request) {
	const balances = await api.getJson(request, '/journal/balances')
	return {
		balance: balances.bankTotal.balance,
		open: balances.bankTotal.open,
		unassigned: (await api.listTransactions(request, { status: 'unassigned' })).length,
	}
}

/** Bankzeile per camt.053 importieren und als Umsatz zurückgeben. */
async function importCredit(request, { amountCents, bookingDate = TODAY, purpose }) {
	await api.importCamtStatement(request, [{ amountCents, direction: 'CRDT', bookingDate, counterparty: 'Sammelgutschrift', purpose }])
	const tx = (await api.listTransactions(request)).find((t) => (t.purpose || '').includes(purpose))
	expect(tx, `importierter Umsatz „${purpose}“`).toBeTruthy()
	return tx
}

/** App als `user` öffnen, Buchungen → Zuzuordnen. */
async function openZuzuordnen(page, user) {
	await openApp(page, user)
	await switchTab(page, 'Buchungen')
	// Der Reiter trägt die Zahl der offenen Umsätze im Namen („Zuzuordnen 1“).
	await visibleSection(page).locator('.vbh-subtabs').getByRole('button', { name: /^Zuzuordnen/ }).click()
}

/** Betrag so, wie ihn die Oberfläche im Browser formatiert (gleiche Intl-Implementierung, siehe 06-reports). */
function browserAmount(page, euros) {
	return page.evaluate((value) => new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value), euros)
}

test.describe('Buchungsvorschläge anderer Apps (#321)', () => {
	let accounts

	test.beforeEach(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		const [bank, income] = await api.accountsByNumber(request, BANK_ACCOUNT, INCOME_ACCOUNT)
		await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
		// Zweites Ertragskonto so, wie die fremde App es sieht: über GET /accounts.
		const offered = (await api.ocs(request, 'GET', '/accounts', { user: USERS.buchhalter, expectStatus: 200 })).data
		const second = offered.find((a) => a.type === 'income' && a.number !== INCOME_ACCOUNT)
		expect(second, 'zweites aktives Ertragskonto im Standard-Kontenrahmen').toBeTruthy()
		accounts = { bank, income, second }
	})

	test.afterAll(async ({ request }) => {
		await api.resetBook(request)
	})

	test('Vorschlag per OCS anlegen und als Buchung anlegen; Löschen der Buchung öffnet ihn wieder', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const externalRef = `vereinsverwaltung:beitrag:${uid(testInfo, 'buchung')}`
		const description = `Mitgliedsbeiträge 2027, Kategorie Erwachsene ${uid(testInfo, 'b')}`

		const created = await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef, date: TODAY, amountCents: 124000, description, accountId: accounts.income.id, source: SOURCE },
		})
		expect(created.status).toBe(201)
		expect(created.data).toMatchObject({ externalRef, status: 'open', created: true, amountCents: 124000, journalId: null })
		expect(created.data).not.toHaveProperty('id')

		await openZuzuordnen(page, USERS.buchhalter)
		const section = page.getByTestId('vbh-proposals')
		const row = section.locator(`[data-testid="vbh-proposal-row"][data-external-ref="${externalRef}"]`)
		await expect(row).toContainText(description)
		await expect(row).toContainText(await browserAmount(page, 1240))
		await expect(row).toContainText(SOURCE)

		// Abbrechen ändert nichts.
		await row.getByTestId('vbh-proposal-book').click()
		let dialog = page.getByRole('dialog', { name: 'Neue Buchung' })
		await skipBookingTour(dialog)
		await expect(dialog.getByLabel('Buchungstext')).toHaveValue(description)
		await expect(dialog.getByLabel('Betrag (€)', { exact: true })).toHaveValue(/1\.?240(,00)?/)
		await dialog.getByRole('button', { name: 'Abbrechen' }).click()
		// Die Vorbelegung zählt nicht als Eingabe: keine Rückfrage „Änderungen verwerfen?“.
		await expect(dialog).toHaveCount(0)
		await expect(page.getByText('Änderungen verwerfen?')).toHaveCount(0)
		expect((await byRef(request, externalRef)).status).toBe('open')

		// Buchen: der Vorschlag gilt als gebucht, die Buchung trägt den Text.
		await row.getByTestId('vbh-proposal-book').click()
		dialog = page.getByRole('dialog', { name: 'Neue Buchung' })
		await skipBookingTour(dialog)
		await expect(dialog.getByLabel('Buchungstext')).toHaveValue(description)
		await dialog.getByRole('button', { name: 'Buchen', exact: true }).click()
		await expect(dialog).toHaveCount(0)

		await expect.poll(async () => (await byRef(request, externalRef)).status).toBe('booked')
		const booked = await byRef(request, externalRef)
		expect(booked.journalId).toBeGreaterThan(0)
		const journal = (await api.listJournal(request)).find((e) => e.journal.id === booked.journalId)
		expect(journal?.journal.description).toBe(description)
		// Betrag und beide Konten: Einnahme auf dem vorgeschlagenen Ertragskonto,
		// Gegenbuchung auf dem vorbelegten Geldkonto – dem ersten Geldkonto des
		// Kontenrahmens (im Standard-Kontenrahmen 1000 Kasse), nicht der Bank.
		const [cash] = await api.accountsByNumber(request, '1000')
		expect(cash.isBank).toBe(true)
		expect(journal.lines).toHaveLength(2)
		const incomeLine = journal.lines.find((l) => l.accountId === accounts.income.id)
		const moneyLine = journal.lines.find((l) => l.accountId !== accounts.income.id)
		expect(incomeLine).toMatchObject({ creditCents: 124000, debitCents: 0 })
		expect(moneyLine).toMatchObject({ accountId: cash.id, debitCents: 124000, creditCents: 0 })
		await expect(section).toHaveCount(0)

		// Buchung löschen → der Vorschlag ist wieder offen und erscheint wieder.
		await api.deleteBooking(request, booked.journalId)
		const reopened = await byRef(request, externalRef)
		expect(reopened.status).toBe('open')
		expect(reopened.journalId).toBeNull()
		await openZuzuordnen(page, USERS.buchhalter)
		await expect(page.locator(`[data-testid="vbh-proposal-row"][data-external-ref="${externalRef}"]`)).toBeVisible()
	})

	test('Gruppe passt zur Bankzeile: Chip bucht beide, Geld wie bei einer Zuordnung ohne Vorschläge', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const group = `lauf-${uid(testInfo, 'g')}`
		const purpose = `SEPA Lauf ${uid(testInfo, 'p')}`
		const refs = [`vv:${group}:erwachsene`, `vv:${group}:jugend`]

		const start = await money(request)
		const tx = await importCredit(request, { amountCents: 124000, bookingDate: nearToday(2), purpose })
		const imported = await money(request)
		expect(imported.unassigned).toBe(start.unassigned + 1)

		// Vergleichswert: dieselbe Bankzeile ohne Vorschläge zuordnen und wieder lösen.
		await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: true, data: { contraAccountId: accounts.income.id } })
		const plain = await money(request)
		const unassigned = await (await api.raw(request, 'DELETE', `/transactions/${tx.id}/assign`, { expectOk: true })).json()
		expect(unassigned.reopenedProposalIds).toEqual([])
		expect(await money(request)).toEqual(imported)

		// Vorschläge liefern: kein Geld, keine weitere zuzuordnende Zeile.
		await deliver(request, { externalRef: refs[0], amountCents: 100000, description: `Beiträge Erwachsene ${group}`, accountId: accounts.income.id, group })
		await deliver(request, { externalRef: refs[1], amountCents: 24000, description: `Beiträge Jugend ${group}`, accountId: accounts.second.id, group })
		expect(await money(request)).toEqual(imported)

		await openZuzuordnen(page, USERS.buchhalter)
		const row = visibleSection(page).locator('tr', { hasText: purpose })
		const chip = row.getByTestId('vbh-suggest-chip')
		await expect(chip).toContainText(`Aufteilung laut ${SOURCE}`)
		const ids = await Promise.all(refs.map((ref) => internalId(request, ref)))
		expect((await chip.getAttribute('data-proposal-ids')).split(',').map(Number).sort()).toEqual([...ids].sort())
		await chip.click()

		const split = page.getByRole('dialog', { name: 'Umsatz aufteilen' })
		await expect(split.getByLabel('Teilbetrag Zeile 1')).toHaveValue(new RegExp(await browserAmount(page, 1000)))
		await expect(split.getByLabel('Teilbetrag Zeile 2')).toHaveValue(new RegExp(await browserAmount(page, 240)))
		await expect(split.getByText('✓ geht auf')).toBeVisible()
		await split.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(split).toHaveCount(0)

		await expect.poll(async () => (await byRef(request, refs[0])).status).toBe('booked')
		const [first, second] = [await byRef(request, refs[0]), await byRef(request, refs[1])]
		expect(second.status).toBe('booked')
		expect(second.journalId).toBe(first.journalId)
		const assignedTx = (await api.listTransactions(request)).find((t) => t.id === tx.id)
		expect(assignedTx.status).toBe('assigned')
		expect(assignedTx.journalId).toBe(first.journalId)

		// Geld: genau wie die Zuordnung ohne Vorschläge.
		const viaChip = await money(request)
		expect(viaChip).toEqual(plain)
		expect(viaChip.balance).toBeCloseTo(imported.balance + 1240, 2)
		await expect(page.getByTestId('vbh-proposals')).toHaveCount(0)

		// Zuordnung aufheben → beide wieder offen.
		const lifted = await (await api.raw(request, 'DELETE', `/transactions/${tx.id}/assign`, { expectOk: true })).json()
		expect([...lifted.reopenedProposalIds].sort()).toEqual([...ids].sort())
		for (const ref of refs) {
			expect((await byRef(request, ref)).status).toBe('open')
		}
		expect(await money(request)).toEqual(imported)
	})

	test('Konto der Bankzeile ändern behält die Vorschläge gebucht; Aufheben öffnet sie, Rückgängig bucht sie wieder', async ({ request }, testInfo) => {
		// Über die App-API: eine zugeordnete Bankzeile steht in „Zuzuordnen“ nicht
		// mehr, „Zuordnung aufheben“ und „Rückgängig“ sind dort für sie nicht
		// erreichbar. Gesendet wird, was die Oberfläche senden würde.
		const externalRef = `vv:konto:${uid(testInfo, 'k')}`
		const purpose = `Beitrag Einzel ${uid(testInfo, 'p')}`
		const tx = await importCredit(request, { amountCents: 8000, purpose })
		await deliver(request, { externalRef, amountCents: 8000, description: `Einzelbeitrag ${purpose}`, accountId: accounts.income.id })
		const id = await internalId(request, externalRef)

		await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: true, data: { contraAccountId: accounts.income.id, proposalIds: [id] } })
		const booked = await byRef(request, externalRef)
		expect(booked.status).toBe('booked')

		// Kontowechsel: neue Zuordnung derselben Zeile ohne Vorschlags-IDs.
		const moved = await (await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: true, data: { contraAccountId: accounts.second.id } })).json()
		const afterMove = await byRef(request, externalRef)
		expect(afterMove.status).toBe('booked')
		expect(afterMove.journalId).toBe(moved.journalId)
		expect(moved.contraAccountId).toBe(accounts.second.id)

		// Zuordnung aufheben nennt den Vorschlag und öffnet ihn.
		const lifted = await (await api.raw(request, 'DELETE', `/transactions/${tx.id}/assign`, { expectOk: true })).json()
		expect(lifted.reopenedProposalIds).toEqual([id])
		expect((await byRef(request, externalRef)).status).toBe('open')

		// „Rückgängig“: erneute Zuordnung mit den genannten IDs bucht ihn wieder.
		const undone = await (await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { expectOk: true, data: { contraAccountId: accounts.second.id, proposalIds: lifted.reopenedProposalIds } })).json()
		const again = await byRef(request, externalRef)
		expect(again.status).toBe('booked')
		expect(again.journalId).toBe(undone.journalId)
	})

	test('Gleiches Konto zweimal: Chip ordnet als Einzelzuordnung zu, beide gebucht', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const group = `lauf-${uid(testInfo, 'same')}`
		const purpose = `SEPA Lauf ${uid(testInfo, 'sp')}`
		const refs = [`vv:${group}:a`, `vv:${group}:b`]
		const tx = await importCredit(request, { amountCents: 124000, purpose })
		await deliver(request, { externalRef: refs[0], amountCents: 100000, description: `Beiträge A ${group}`, accountId: accounts.income.id, group })
		await deliver(request, { externalRef: refs[1], amountCents: 24000, description: `Beiträge B ${group}`, accountId: accounts.income.id, group })

		await openZuzuordnen(page, USERS.buchhalter)
		const row = visibleSection(page).locator('tr', { hasText: purpose })
		await row.getByTestId('vbh-suggest-chip').click()
		await expect(page.getByRole('dialog', { name: 'Umsatz aufteilen' })).toHaveCount(0)
		await expect.poll(async () => (await byRef(request, refs[1])).status).toBe('booked')
		expect((await byRef(request, refs[0])).status).toBe('booked')
		await expect(page.getByText('Jedes Konto darf nur einmal vorkommen')).toHaveCount(0)

		const assignedTx = (await api.listTransactions(request)).find((t) => t.id === tx.id)
		expect(assignedTx.contraAccountId).toBe(accounts.income.id)
		const journal = (await api.listJournal(request)).find((e) => e.journal.id === assignedTx.journalId)
		expect(journal.lines.find((l) => l.accountId === accounts.income.id).creditCents).toBe(124000)
	})

	test('Zwei gleich hohe Bankzeilen: kein Chip, der Vorschlag bleibt im Abschnitt', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const externalRef = `vv:doppelt:${uid(testInfo, 'd')}`
		const purposes = [`Zahlung A ${uid(testInfo, 'a')}`, `Zahlung B ${uid(testInfo, 'b')}`]
		for (const purpose of purposes) {
			await importCredit(request, { amountCents: 5000, purpose })
		}
		await deliver(request, { externalRef, amountCents: 5000, description: `Einzelbeitrag ${externalRef}`, accountId: accounts.income.id })

		await openZuzuordnen(page, USERS.buchhalter)
		for (const purpose of purposes) {
			await expect(visibleSection(page).locator('tr', { hasText: purpose })).toBeVisible()
		}
		await expect(page.locator('[data-testid="vbh-suggest-chip"][data-proposal-ids]')).toHaveCount(0)
		await expect(page.locator(`[data-testid="vbh-proposal-row"][data-external-ref="${externalRef}"]`)).toBeVisible()
		expect((await byRef(request, externalRef)).status).toBe('open')
	})

	test('Revisor sieht weder Abschnitt noch Chip', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const externalRef = `vv:revisor:${uid(testInfo, 'r')}`
		const purpose = `Beitrag Revisor ${uid(testInfo, 'p')}`
		await importCredit(request, { amountCents: 6000, purpose })
		await deliver(request, { externalRef, amountCents: 6000, description: `Einzelbeitrag ${purpose}`, accountId: accounts.income.id })

		await openZuzuordnen(page, USERS.revisor)
		await expect(visibleSection(page).locator('tr', { hasText: purpose })).toBeVisible()
		await expect(page.getByTestId('vbh-proposals')).toHaveCount(0)
		await expect(page.locator('[data-testid="vbh-suggest-chip"][data-proposal-ids]')).toHaveCount(0)

		// Gegenprobe: dieselben Daten zeigen dem Buchhalter Abschnitt und Chip.
		await page.context().clearCookies()
		await openZuzuordnen(page, USERS.buchhalter)
		await expect(page.locator(`[data-testid="vbh-proposal-row"][data-external-ref="${externalRef}"]`)).toBeVisible()
		await expect(visibleSection(page).locator('tr', { hasText: purpose }).getByTestId('vbh-suggest-chip')).toHaveAttribute('data-proposal-ids', /\d/)
	})

	test('Verwerfen mit Rückfrage', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const externalRef = `vv:verwerfen:${uid(testInfo, 'v')}`
		const description = `Zu verwerfen ${uid(testInfo, 'x')}`
		await deliver(request, { externalRef, amountCents: -4200, description })

		await openZuzuordnen(page, USERS.buchhalter)
		const row = page.locator(`[data-testid="vbh-proposal-row"][data-external-ref="${externalRef}"]`)
		await expect(row).toContainText('kein Konto vorgeschlagen')
		await row.getByTestId('vbh-proposal-dismiss').click()
		const confirm = page.getByRole('dialog', { name: 'Vorschlag verwerfen' })
		await expect(confirm).toContainText(description)
		await confirm.getByRole('button', { name: 'Verwerfen', exact: true }).click()
		await expect(row).toHaveCount(0)
		await expect(page.getByTestId('vbh-proposals')).toHaveCount(0)

		const dismissed = await byRef(request, externalRef)
		expect(dismissed.status).toBe('dismissed')
		expect(dismissed.journalId).toBeNull()
	})

	test('Doppelte Lieferung: offen ersetzt, nach Verwerfen unverändert', async ({ request }, testInfo) => {
		const externalRef = `vv:doppelt:${uid(testInfo, 'dl')}`
		await deliver(request, { externalRef, amountCents: 3000, description: 'Erste Fassung' })

		const replaced = await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef, date: TODAY, amountCents: 3500, description: 'Zweite Fassung', source: SOURCE },
		})
		expect(replaced.status).toBe(200)
		expect(replaced.data).toMatchObject({ externalRef, created: false, status: 'open', amountCents: 3500, description: 'Zweite Fassung' })
		const listed = (await api.ocs(request, 'GET', `/proposals?externalRef=${encodeURIComponent(externalRef)}`, { user: USERS.revisor, expectStatus: 200 })).data
		expect(listed).toHaveLength(1)
		expect(listed[0]).toMatchObject({ description: 'Zweite Fassung', amountCents: 3500 })
		expect(listed[0]).not.toHaveProperty('id')

		// Verworfen (wie in der Oberfläche) → erneute Lieferung bestätigt nur.
		const id = await internalId(request, externalRef)
		await api.raw(request, 'POST', `/proposals/${id}/dismiss`, { user: USERS.buchhalter, expectOk: true })
		const again = await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef, date: TODAY, amountCents: 9900, description: 'Dritte Fassung', source: SOURCE },
		})
		expect(again.status).toBe(200)
		expect(again.data).toMatchObject({ created: false, status: 'dismissed', amountCents: 3500, description: 'Zweite Fassung' })
	})

	test('Unveränderte Lieferung eines offenen Vorschlags: 200, Stand und Änderungsstand der App bleiben', async ({ request }, testInfo) => {
		const externalRef = `vv:gleich:${uid(testInfo, 'gl')}`
		const fields = { externalRef, date: TODAY, amountCents: 4100, description: `Gleich ${externalRef}`, accountId: accounts.income.id, source: SOURCE }
		const first = await api.ocs(request, 'POST', '/proposals', { user: USERS.buchhalter, data: fields, expectStatus: 201 })
		await nextSecond()
		const same = await request.fetch(`${BASE_URL}${OCS_PROPOSALS_ENDPOINT}/proposals?format=json`, { method: 'POST', headers: authHeaders(USERS.buchhalter), data: fields })
		expect(same.status()).toBe(200)
		expect((await same.json()).ocs.data).toMatchObject({ created: false, status: 'open', updatedAt: first.data.updatedAt })
		// Kein neuer Änderungsstand: die übrigen Browser laden nicht neu.
		expect(same.headers()['x-vbh-revision']).toBeUndefined()

		// Gegenprobe: ein geändertes Feld ersetzt, mit neuem Stand.
		const changed = await request.fetch(`${BASE_URL}${OCS_PROPOSALS_ENDPOINT}/proposals?format=json`, { method: 'POST', headers: authHeaders(USERS.buchhalter), data: { ...fields, amountCents: 4200 } })
		expect(changed.status()).toBe(200)
		const changedAt = (await changed.json()).ocs.data.updatedAt
		expect(changedAt).not.toBe(first.data.updatedAt)
		expect(changed.headers()['x-vbh-revision']).toBeTruthy()

		// Sofort noch einmal ersetzt, ohne Warten: der Stand rückt trotzdem vor.
		const again = await api.ocs(request, 'POST', '/proposals', { user: USERS.buchhalter, data: { ...fields, amountCents: 4300 }, expectStatus: 200 })
		expect(again.data.updatedAt).not.toBe(changedAt)
		expect(Date.parse(again.data.updatedAt)).toBeGreaterThan(Date.parse(changedAt))
	})

	test('Gebuchter Vorschlag: erneute Lieferung 200 unverändert, Zurückziehen 409', async ({ request }, testInfo) => {
		const externalRef = `vv:gebucht:${uid(testInfo, 'gb')}`
		const description = `Gebucht ${uid(testInfo, 't')}`
		await deliver(request, { externalRef, amountCents: 2500, description, accountId: accounts.income.id })
		const id = await internalId(request, externalRef)
		const booking = await (await api.raw(request, 'POST', '/journal', {
			expectOk: true,
			data: { date: TODAY, description, debitAccountId: accounts.bank.id, creditAccountId: accounts.income.id, amount: 25, proposalId: id },
		})).json()

		const again = await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef, date: TODAY, amountCents: 7700, description: 'geändert', source: SOURCE },
		})
		expect(again.status).toBe(200)
		expect(again.data).toMatchObject({ created: false, status: 'booked', journalId: booking.id, amountCents: 2500, description })

		// Auch mit Daten, die heute ungültig wären (Geldkonto statt Ertragskonto, Jahr 1999): nur Bestätigung.
		const invalid = await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef, date: '1999-12-31', amountCents: 7700, description: 'geändert', accountId: accounts.bank.id },
		})
		expect(invalid.status).toBe(200)
		expect(invalid.data).toMatchObject({ created: false, status: 'booked', amountCents: 2500 })

		const withdraw = await api.ocs(request, 'DELETE', `/proposals?externalRef=${encodeURIComponent(externalRef)}`, { user: USERS.buchhalter })
		expect(withdraw.status).toBe(409)
		expect(withdraw.meta.statuscode).toBe(409)
	})

	test('Rollen und Capability', async ({ request }, testInfo) => {
		const externalRef = `vv:rollen:${uid(testInfo, 'ro')}`
		const fields = { externalRef, date: TODAY, amountCents: 1000, description: 'Rollenprobe' }

		const revisorPost = await api.ocs(request, 'POST', '/proposals', { user: USERS.revisor, data: fields })
		expect(revisorPost.status).toBe(403)
		expect(revisorPost.meta.statuscode).toBe(403)

		const revisorAccounts = await api.ocs(request, 'GET', '/accounts', { user: USERS.revisor })
		expect(revisorAccounts.status).toBe(200)
		expect(revisorAccounts.data.length).toBeGreaterThan(0)
		expect(new Set(revisorAccounts.data.map((a) => a.type))).toEqual(new Set(['income', 'expense']))
		expect(Object.keys(revisorAccounts.data[0]).sort()).toEqual(['id', 'name', 'number', 'type'])
		expect((await api.ocs(request, 'GET', '/cost-centers', { user: USERS.revisor })).status).toBe(200)

		// Offener Vorschlag zum Zurückziehen: der Revisor darf es nicht.
		await deliver(request, fields)
		const revisorDelete = await api.ocs(request, 'DELETE', `/proposals?externalRef=${encodeURIComponent(externalRef)}`, { user: USERS.revisor })
		expect(revisorDelete.status).toBe(403)
		expect(revisorDelete.meta.statuscode).toBe(403)
		expect((await byRef(request, externalRef, { user: USERS.revisor })).status).toBe('open')

		for (const [method, path] of [['GET', '/proposals'], ['GET', '/accounts'], ['POST', '/proposals'], ['DELETE', `/proposals?externalRef=${encodeURIComponent(externalRef)}`]]) {
			const res = await api.ocs(request, method, path, { user: USERS.ohneRolle, ...(method === 'POST' ? { data: { ...fields, externalRef: `${externalRef}-x` } } : {}) })
			expect(res.status, `${method} ${path} ohne Rolle`).toBe(403)
			expect(res.meta?.statuscode, `${method} ${path} ohne Rolle`).toBe(403)
		}

		const capabilities = await api.capabilities(request, { user: USERS.ohneRolle })
		expect(capabilities.vereinsbuchhaltung).toEqual({ proposals: { apiVersion: 1, endpoint: OCS_PROPOSALS_ENDPOINT } })
		expect(OCS_PROPOSALS_ENDPOINT).toBe('/ocs/v2.php/apps/vereinsbuchhaltung/api/v1')
	})

	test('Fehler im OCS-Umschlag', async ({ request }, testInfo) => {
		const ref = uid(testInfo, 'err')
		const base = { externalRef: `vv:fehler:${ref}`, date: TODAY, amountCents: 124000, description: 'Fehlerprobe' }
		const post = (data) => api.ocs(request, 'POST', '/proposals', { user: USERS.buchhalter, data })

		const cases = [
			[{ ...base, amountCents: 1240.5 }, 'amountCents:'],
			[{ ...base, amountCents: true }, 'amountCents:'],
			[{ ...base, description: '' }, 'description:'],
			[{ ...base, date: '31.12.2026' }, 'date:'],
			[{ ...base, externalRef: 'x'.repeat(191) }, 'externalRef:'],
			[{ ...base, accountId: accounts.bank.id }, 'accountId:'],
			[{ ...base, externalRef: ` ${base.externalRef}` }, 'externalRef:'],
			[{ ...base, externalRef: `${base.externalRef} ` }, 'externalRef:'],
			[{ ...base, date: '1999-12-31' }, 'date:'],
			[{ ...base, date: '2101-01-01' }, 'date:'],
		]
		for (const [data, prefix] of cases) {
			const res = await post(data)
			expect(res.status, prefix).toBe(400)
			expect(res.meta.statuscode, prefix).toBe(400)
			expect(res.meta.message.startsWith(prefix), `${prefix} → ${res.meta.message}`).toBe(true)
		}
		// Ziffern-Zeichenkette (Formular-POST) wird angenommen.
		const digits = await post({ ...base, externalRef: `${base.externalRef}-digits`, amountCents: '124000' })
		expect(digits.status).toBe(201)
		expect(digits.data.amountCents).toBe(124000)

		// Zurückziehen: unbekannt 404, offen 200, danach weg.
		const unknown = await api.ocs(request, 'DELETE', `/proposals?externalRef=${encodeURIComponent(`vv:unbekannt:${ref}`)}`, { user: USERS.buchhalter })
		expect(unknown.status).toBe(404)
		expect(unknown.meta.statuscode).toBe(404)
		const withdrawn = await api.ocs(request, 'DELETE', `/proposals?externalRef=${encodeURIComponent(`${base.externalRef}-digits`)}`, { user: USERS.buchhalter })
		expect(withdrawn.status).toBe(200)
		expect(withdrawn.data).toEqual({ externalRef: `${base.externalRef}-digits`, withdrawn: true })
		expect((await api.ocs(request, 'GET', `/proposals?externalRef=${encodeURIComponent(`${base.externalRef}-digits`)}`, { user: USERS.buchhalter, expectStatus: 200 })).data).toEqual([])
		// Ein wiederholtes Zurückziehen findet nichts mehr: 404.
		const again = await api.ocs(request, 'DELETE', `/proposals?externalRef=${encodeURIComponent(`${base.externalRef}-digits`)}`, { user: USERS.buchhalter })
		expect(again.status).toBe(404)
		const emptyStatus = await api.ocs(request, 'GET', '/proposals?status=', { user: USERS.buchhalter })
		expect(emptyStatus.status).toBe(400)
		const badStatus = await api.ocs(request, 'GET', '/proposals?status=bogus', { user: USERS.buchhalter })
		expect(badStatus.status).toBe(400)
		expect(badStatus.meta.statuscode).toBe(400)
		// JSON auch über den Accept-Header statt ?format=json.
		const viaAccept = await request.fetch(`${BASE_URL}${OCS_PROPOSALS_ENDPOINT}/proposals?status=bogus`, { headers: { ...authHeaders(USERS.buchhalter), Accept: 'application/json' } })
		expect(viaAccept.status()).toBe(400)
		expect((await viaAccept.json()).ocs.meta).toMatchObject({ status: 'failure', statuscode: 400 })
		expect((await viaAccept.json()).ocs.meta.message.startsWith('status:')).toBe(true)

		// Ohne Header OCS-APIRequest: abgelehnt, nichts angelegt.
		const noHeaderRef = `${base.externalRef}-ohne-header`
		const headers = { ...authHeaders(USERS.buchhalter) }
		delete headers['OCS-APIREQUEST']
		const noHeader = await request.fetch(`${BASE_URL}${OCS_PROPOSALS_ENDPOINT}/proposals?format=json`, { method: 'POST', headers, data: { ...base, externalRef: noHeaderRef } })
		// Nextclouds CSRF-Prüfung greift vor dem Controller: 412, ohne OCS-Umschlag.
		expect(noHeader.status(), 'Schreibzugriff ohne OCS-APIRequest').toBe(412)
		expect(await noHeader.json()).toEqual({ message: 'CSRF check failed' })
		expect((await api.ocs(request, 'GET', `/proposals?externalRef=${encodeURIComponent(noHeaderRef)}`, { user: USERS.buchhalter, expectStatus: 200 })).data).toEqual([])

		// Festgeschriebenes Geschäftsjahr → 423.
		const periodId = await api.periodIdForDate(request, TODAY)
		await api.closePeriod(request, periodId)
		try {
			const locked = await post({ ...base, externalRef: `${base.externalRef}-gesperrt` })
			expect(locked.status).toBe(423)
			expect(locked.meta.statuscode).toBe(423)
		} finally {
			await api.reopenPeriod(request, periodId)
		}
	})

	// --- Schutz gegen Doppelbuchung am echten Server (Rücknahme der Transaktion) ---

	test('Buchung zweimal mit demselben Vorschlag: zweite 409, genau eine Buchung mehr', async ({ request }, testInfo) => {
		const externalRef = `vv:zweimal:${uid(testInfo, 'z')}`
		const description = `Zweimal ${uid(testInfo, 't')}`
		await deliver(request, { externalRef, amountCents: 2500, description, accountId: accounts.income.id })
		const id = await internalId(request, externalRef)
		const before = await journalCount(request)
		const data = { date: TODAY, description, debitAccountId: accounts.bank.id, creditAccountId: accounts.income.id, amount: 25, proposalId: id }

		const first = await api.raw(request, 'POST', '/journal', { data })
		expect(first.status()).toBe(201)
		const second = await api.raw(request, 'POST', '/journal', { data })
		expect(second.status()).toBe(409)

		expect(await journalCount(request)).toBe(before + 1)
		expect((await byRef(request, externalRef)).journalId).toBe((await first.json()).id)
	})

	test('Zuordnung mit schon gebuchtem Vorschlag: 409, Bankzeile offen, keine Buchung', async ({ request }, testInfo) => {
		const externalRef = `vv:schongebucht:${uid(testInfo, 's')}`
		const purpose = `Schon gebucht ${uid(testInfo, 'p')}`
		const tx = await importCredit(request, { amountCents: 2500, purpose })
		await deliver(request, { externalRef, amountCents: 2500, description: `Schon gebucht ${purpose}`, accountId: accounts.income.id })
		const id = await internalId(request, externalRef)
		await api.raw(request, 'POST', '/journal', {
			expectOk: true,
			data: { date: TODAY, description: 'Bar', debitAccountId: accounts.bank.id, creditAccountId: accounts.income.id, amount: 25, proposalId: id },
		})
		const before = await journalCount(request)

		const res = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { data: { contraAccountId: accounts.income.id, proposalIds: [id] } })

		expect(res.status()).toBe(409)
		expect(await txState(request, tx.id)).toEqual({ status: 'unassigned', journalId: null })
		expect(await journalCount(request)).toBe(before)
	})

	test('Zuordnung mit abweichender Summe der Vorschläge: 400, Bankzeile offen', async ({ request }, testInfo) => {
		const group = `summe-${uid(testInfo, 'g')}`
		const purpose = `Summe ${uid(testInfo, 'p')}`
		const tx = await importCredit(request, { amountCents: 124000, purpose })
		await deliver(request, { externalRef: `vv:${group}:a`, amountCents: 100000, description: `A ${group}`, accountId: accounts.income.id, group })
		await deliver(request, { externalRef: `vv:${group}:b`, amountCents: 20000, description: `B ${group}`, accountId: accounts.second.id, group })
		const ids = [await internalId(request, `vv:${group}:a`), await internalId(request, `vv:${group}:b`)]
		const before = await journalCount(request)

		const res = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { data: { contraAccountId: accounts.income.id, proposalIds: ids } })

		expect(res.status()).toBe(400)
		expect(await txState(request, tx.id)).toEqual({ status: 'unassigned', journalId: null })
		expect(await journalCount(request)).toBe(before)
		for (const ref of [`vv:${group}:a`, `vv:${group}:b`]) {
			expect((await byRef(request, ref)).status).toBe('open')
		}
	})

	test('Über die Schnittstelle ersetzt, während der Buchhalter den alten Stand hatte: 409, nichts gebucht', async ({ request }, testInfo) => {
		test.setTimeout(60000)
		const purpose = `Ersetzt ${uid(testInfo, 'p')}`
		const refs = { journal: `vv:ersetzt:j:${uid(testInfo, 'j')}`, assign: `vv:ersetzt:a:${uid(testInfo, 'a')}` }
		for (const ref of Object.values(refs)) {
			await deliver(request, { externalRef: ref, amountCents: 124000, description: `Alt ${ref}`, accountId: accounts.income.id })
		}
		// So hat der Buchhalter sie geladen: id und Stand.
		const seen = { journal: await internalEntry(request, refs.journal), assign: await internalEntry(request, refs.assign) }

		// Die liefernde App ersetzt beide (neuer Betrag, Status weiter offen).
		await nextSecond()
		for (const ref of Object.values(refs)) {
			const replaced = await api.ocs(request, 'POST', '/proposals', {
				user: USERS.buchhalter,
				data: { externalRef: ref, date: TODAY, amountCents: 130000, description: `Neu ${ref}`, accountId: accounts.income.id, source: SOURCE },
				expectStatus: 200,
			})
			expect(replaced.data.status).toBe('open')
		}
		const current = { journal: await internalEntry(request, refs.journal), assign: await internalEntry(request, refs.assign) }
		expect(current.journal.updatedAt).not.toBe(seen.journal.updatedAt)
		const before = await journalCount(request)

		// „Buchung anlegen“ mit dem alten Stand.
		const booking = { date: TODAY, description: 'Alt', debitAccountId: accounts.bank.id, creditAccountId: accounts.income.id, amount: 1240, proposalId: seen.journal.id }
		const stale = await api.raw(request, 'POST', '/journal', { data: { ...booking, proposalVersion: seen.journal.updatedAt } })
		expect(stale.status()).toBe(409)
		expect(await journalCount(request)).toBe(before)
		expect((await byRef(request, refs.journal)).status).toBe('open')

		// Chip an der Bankzeile mit dem alten Stand.
		const tx = await importCredit(request, { amountCents: 130000, purpose })
		const assignData = { contraAccountId: accounts.income.id, proposalIds: [seen.assign.id] }
		const staleAssign = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { data: { ...assignData, proposalVersions: { [seen.assign.id]: seen.assign.updatedAt } } })
		expect(staleAssign.status()).toBe(409)
		expect(await txState(request, tx.id)).toEqual({ status: 'unassigned', journalId: null })
		expect(await journalCount(request)).toBe(before)
		expect((await byRef(request, refs.assign)).status).toBe('open')

		// Gegenprobe: mit dem aktuellen Stand geht beides durch.
		const fresh = await api.raw(request, 'POST', '/journal', { data: { ...booking, amount: 1300, proposalVersion: current.journal.updatedAt } })
		expect(fresh.status()).toBe(201)
		const assigned = await api.raw(request, 'POST', `/transactions/${tx.id}/assign`, { data: { ...assignData, proposalVersions: { [seen.assign.id]: current.assign.updatedAt } } })
		expect(assigned.status()).toBe(200)
		expect((await byRef(request, refs.journal)).status).toBe('booked')
		expect((await byRef(request, refs.assign)).status).toBe('booked')
	})

	test('Aufteilungsdialog offen, Vorschlag ersetzt: Speichern gibt 409, der Dialog schließt, der neue Chip bucht', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		const group = `lauf-${uid(testInfo, 'r')}`
		const purpose = `Ersetzt im Dialog ${uid(testInfo, 'p')}`
		const refs = [`vv:${group}:a`, `vv:${group}:b`]
		await importCredit(request, { amountCents: 124000, bookingDate: nearToday(1), purpose })
		await deliver(request, { externalRef: refs[0], amountCents: 100000, description: `Alt A ${group}`, accountId: accounts.income.id, group })
		await deliver(request, { externalRef: refs[1], amountCents: 24000, description: `Alt B ${group}`, accountId: accounts.second.id, group })
		const before = await journalCount(request)

		await openZuzuordnen(page, USERS.buchhalter)
		const row = visibleSection(page).locator('tr', { hasText: purpose })
		await row.getByTestId('vbh-suggest-chip').click()
		const split = page.getByRole('dialog', { name: 'Umsatz aufteilen' })
		await expect(split.getByText('✓ geht auf')).toBeVisible()

		// Die liefernde App ersetzt einen Vorschlag (gleicher Betrag, neuer Text).
		await api.ocs(request, 'POST', '/proposals', {
			user: USERS.buchhalter,
			data: { externalRef: refs[1], date: TODAY, amountCents: 24000, description: `Neu B ${group}`, accountId: accounts.second.id, group, source: SOURCE },
			expectStatus: 200,
		})
		await split.getByRole('button', { name: 'Zuordnen', exact: true }).click()

		// 409: Dialog zu, nichts gebucht, die Zeile bietet den Chip mit neuem Stand.
		await expect(split).toHaveCount(0)
		expect(await journalCount(request)).toBe(before)
		for (const ref of refs) {
			expect((await byRef(request, ref)).status).toBe('open')
		}
		const chip = row.getByTestId('vbh-suggest-chip')
		await expect(chip).toHaveAttribute('title', new RegExp(`Neu B ${group}`))
		await chip.click()
		await split.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(split).toHaveCount(0)
		await expect.poll(async () => (await byRef(request, refs[1])).status).toBe('booked')
		expect((await byRef(request, refs[0])).status).toBe('booked')
	})

	test('Lesen ohne Header OCS-APIRequest', async ({ request }) => {
		const headers = { ...authHeaders(USERS.buchhalter) }
		delete headers['OCS-APIREQUEST']
		const res = await request.fetch(`${BASE_URL}${OCS_PROPOSALS_ENDPOINT}/proposals?format=json`, { headers })
		// Wie beim Schreiben: Nextclouds CSRF-Prüfung, 412 ohne OCS-Umschlag.
		expect(res.status()).toBe(412)
		expect(await res.json()).toEqual({ message: 'CSRF check failed' })
	})

	test('Aus der Browsersitzung einer anderen App: mit Request-Token, ohne Basic Auth', async ({ page, request }, testInfo) => {
		test.setTimeout(60000)
		const externalRef = `vv:sitzung:${uid(testInfo, 's')}`
		await openApp(page, USERS.buchhalter)
		const result = await page.evaluate(async ({ endpoint, externalRef, date }) => {
			const res = await fetch(`${endpoint}/proposals?format=json`, {
				method: 'POST',
				credentials: 'same-origin',
				// So schickt es @nextcloud/axios: das Token der Sitzung, kein OCS-APIRequest.
				headers: { 'Content-Type': 'application/json', requesttoken: window.OC.requestToken },
				body: JSON.stringify({ externalRef, date, amountCents: 1500, description: 'Aus der Sitzung' }),
			})
			return { status: res.status, body: await res.json() }
		}, { endpoint: `${BASE_URL}${OCS_PROPOSALS_ENDPOINT}`, externalRef, date: TODAY })
		expect(result.status).toBe(201)
		expect(result.body.ocs.data).toMatchObject({ externalRef, status: 'open', created: true })
		expect((await byRef(request, externalRef)).status).toBe('open')

		// Lesen ebenso: Token der Sitzung, kein OCS-APIRequest.
		const read = await page.evaluate(async ({ endpoint, externalRef }) => {
			const res = await fetch(`${endpoint}/proposals?format=json&externalRef=${encodeURIComponent(externalRef)}`, {
				credentials: 'same-origin',
				headers: { requesttoken: window.OC.requestToken },
			})
			return { status: res.status, body: await res.json() }
		}, { endpoint: `${BASE_URL}${OCS_PROPOSALS_ENDPOINT}`, externalRef })
		expect(read.status).toBe(200)
		expect(read.body.ocs.data).toHaveLength(1)
	})

	test('Gruppe auf einem Konto mit zwei Kostenstellen: Chip ordnet zu, beide Anteile in der Buchung', async ({ page, request }, testInfo) => {
		test.setTimeout(90000)
		await api.updateSettings(request, { cost_centers_enabled: '1' })
		try {
			const adults = await (await api.raw(request, 'POST', '/booking-cost-centers', { expectOk: true, data: { code: 'ERW', name: 'Erwachsene' } })).json()
			const youth = await (await api.raw(request, 'POST', '/booking-cost-centers', { expectOk: true, data: { code: 'JUG', name: 'Jugend' } })).json()
			// So sieht die liefernde App sie.
			const offered = (await api.ocs(request, 'GET', '/cost-centers', { user: USERS.buchhalter, expectStatus: 200 })).data
			expect(offered.map((c) => c.id).sort()).toEqual([adults.id, youth.id].sort())

			const group = `lauf-${uid(testInfo, 'kst')}`
			const purpose = `SEPA Lauf ${uid(testInfo, 'kp')}`
			const refs = [`vv:${group}:erwachsene`, `vv:${group}:jugend`]
			const tx = await importCredit(request, { amountCents: 160000, purpose })
			await deliver(request, { externalRef: refs[0], amountCents: 124000, description: `Beiträge Erwachsene ${group}`, accountId: accounts.income.id, costCenterId: adults.id, group })
			await deliver(request, { externalRef: refs[1], amountCents: 36000, description: `Beiträge Jugend ${group}`, accountId: accounts.income.id, costCenterId: youth.id, group })

			await openZuzuordnen(page, USERS.buchhalter)
			const chip = visibleSection(page).locator('tr', { hasText: purpose }).getByTestId('vbh-suggest-chip')
			await expect(chip).toContainText(`Aufteilung laut ${SOURCE}`)
			// Der Chip nennt, wofür er steht.
			await expect(chip).toHaveAttribute('title', new RegExp(`Beiträge Erwachsene ${group}: ${(await browserAmount(page, 1240)).replace('.', '\\.')}`))
			await expect(chip).toHaveAccessibleDescription(new RegExp(`Beiträge Jugend ${group}`))
			await chip.click()
			// Ein Konto, keine fehlende Pflichtangabe: ohne Dialog zugeordnet.
			await expect(page.getByRole('dialog', { name: 'Umsatz aufteilen' })).toHaveCount(0)

			await expect.poll(async () => (await byRef(request, refs[0])).status).toBe('booked')
			expect((await byRef(request, refs[1])).status).toBe('booked')
			const assignedTx = (await api.listTransactions(request)).find((t) => t.id === tx.id)
			expect(assignedTx.status).toBe('assigned')
			const journal = (await api.listJournal(request)).find((e) => e.journal.id === assignedTx.journalId)
			const line = journal.lines.find((l) => l.accountId === accounts.income.id)
			expect(line.creditCents).toBe(160000)
			const byCostCenter = Object.fromEntries(line.allocations.map((a) => [a.costCenterId, a.amount]))
			expect(byCostCenter).toEqual({ [adults.id]: 1240, [youth.id]: 360 })
			expect(line.allocations).toHaveLength(2)
		} finally {
			await api.updateSettings(request, { cost_centers_enabled: '0' })
		}
	})
})
