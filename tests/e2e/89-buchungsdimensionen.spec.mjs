import { expect, test } from '@playwright/test'
import { api, BANK_ACCOUNT, BANK_ACCOUNT_IBAN, BASE_URL, neuAnlegen, openApp, pickNcSelectOption, selectPeriod, skipBookingTour, switchTab, USERS, visibleSection, waitForAppLoaded } from './fixtures/nextcloud.mjs'

// Buchungsdimensionen (Issue #354): neben den Kostenstellen legt ein Verein
// weitere Dimensionen an, hier „Kostenträger“. Jeder Betrag einer Zeile lässt
// sich je Dimension zuordnen; der Bericht wertet über „Auswertung nach“ eine
// Dimension aus, die Journal-CSV hat je Dimension eine Spalte. Eine
// deaktivierte Dimension verschwindet aus der Eingabe, ihre Zuordnungen
// bleiben an der Buchung und im Bericht.
//
// Ein Bestand mit genau einer Dimension sieht aus wie vorher – das zeigen die
// unveränderten Specs 71–76. Diese Spec räumt deshalb am Ende alles ab
// (resetBook() löscht Buchungen, Werte und Dimensionen; der nächste Abruf legt
// die Standarddimension neu an) und schaltet das Modul aus.

const YEAR = '2033'
const EXPENSE_ACCOUNT = '5200' // Veranstaltungskosten
const OTHER_EXPENSE_ACCOUNT = '5900' // Sonstige Ausgaben
const TOMBOLA = 'Tombolapreise'
const FAHRZEUG = 'Fahrzeugmiete'
const SPLIT_PURPOSE = 'Sommerfest Getraenke und Deko'
const KTR = 'Kostenträger'
const SOFE_OPTION = 'SOFE · Sommerfest 2026'

async function setModule(request, enabled) {
	await api.updateSettings(request, { cost_centers_enabled: enabled ? '1' : '0' })
}

/** Die angelegte Dimension „Kostenträger“ (oder undefined). */
async function kostentraeger(request) {
	return (await api.getJson(request, '/dimensions')).find((d) => d.name === KTR)
}

/**
 * Stammdaten per API, soweit ein früherer Test sie nicht angelegt hat:
 * Kostenstellen JUG und ALL, Dimension Kostenträger (aktiv) mit SOFE.
 */
async function ensureStammdaten(request) {
	await setModule(request, true)
	const post = async (path, data) => (await api.raw(request, 'POST', path, { data, expectOk: true })).json()
	let ktr = await kostentraeger(request)
	if (!ktr) {
		await post('/dimensions', { name: KTR, singular: KTR })
		ktr = await kostentraeger(request)
	}
	if (!ktr.active) {
		await api.raw(request, 'PUT', `/dimensions/${ktr.id}`, { expectOk: true, data: { name: ktr.name, singular: ktr.singular, active: true, sortOrder: ktr.sortOrder } })
		ktr = await kostentraeger(request)
	}
	const existing = await api.getJson(request, '/booking-cost-centers')
	const out = { ktr }
	for (const [code, name, dimensionId] of [['JUG', 'Jugend', undefined], ['ALL', 'Allgemein', undefined], ['SOFE', 'Sommerfest 2026', ktr.id]]) {
		out[code] = existing.find((cc) => cc.code === code) ?? await post('/booking-cost-centers', { code, name, ...(dimensionId ? { dimensionId } : {}) })
	}
	return out
}

/** Die Zeile einer Buchung auf einem Konto, mit ihrer Verteilung als [Wert-ID, Cent], nach ID sortiert. */
async function lineOf(request, description, accountNumber = EXPENSE_ACCOUNT) {
	const account = await api.accountByNumber(request, accountNumber)
	const entry = (await api.listJournal(request)).find((e) => e.journal.description === description)
	if (!entry) { return null }
	const line = entry.lines.find((l) => l.accountId === account.id)
	const cents = (line?.allocations ?? []).map((a) => [a.costCenterId, Math.round(a.amount * 100)]).sort((x, y) => x[0] - y[0])
	return { entry, line, cents }
}

/** Tombola und Fahrzeugmiete per API, falls die Oberflächen-Tests sie nicht angelegt haben. */
async function ensureBookings(request) {
	const s = await ensureStammdaten(request)
	const [bank, expense] = await api.accountsByNumber(request, BANK_ACCOUNT, EXPENSE_ACCOUNT)
	for (const [description, amount, cc, day] of [[TOMBOLA, 100, s.JUG, '05-10'], [FAHRZEUG, 250, s.ALL, '05-12']]) {
		if (await lineOf(request, description)) { continue }
		await api.raw(request, 'POST', '/journal', {
			expectOk: true,
			data: {
				date: `${YEAR}-${day}`,
				description,
				lines: [
					{ accountId: expense.id, debit: amount, credit: 0, allocations: [{ costCenterId: cc.id, amount }, { costCenterId: s.SOFE.id, amount }] },
					{ accountId: bank.id, debit: 0, credit: amount },
				],
			},
		})
	}
	return s
}

/** Öffnet im Reiter Berichte den Bericht der Kostenstellen und Dimensionen. */
async function openAllocationReport(page) {
	await switchTab(page, 'Berichte')
	await visibleSection(page).getByRole('button', { name: 'Kostenstellen und Dimensionen', exact: true }).click()
}

/** Wählt in „Auswertung nach“ eine Dimension. */
async function auswertungNach(page, label) {
	await visibleSection(page).locator('.vbh-ccreport-dimension .vs__dropdown-toggle').click()
	await page.locator('li.vs__dropdown-option').filter({ hasText: new RegExp(`^\\s*${label}\\s*$`) }).click()
	await expect(selectedDimension(page)).toHaveText(label)
}

function selectedDimension(page) {
	return visibleSection(page).locator('.vbh-ccreport-dimension .vs__selected')
}

/** Der Block eines Werts im Bericht. */
function reportBlock(page, title) {
	return visibleSection(page).locator('.vbh-ccreport-block', { has: page.getByRole('heading', { name: title }) })
}

test.describe('Buchungsdimensionen: Kostenstellen und Kostenträger', () => {
	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await setModule(request, true)
	})

	test.afterAll(async ({ request }) => {
		// Buchungen, Werte und die zusätzliche Dimension gehen mit dem Bestand;
		// danach gibt es wieder genau die Standarddimension. Ausgeschaltet wird
		// das Modul auch, wenn diese Prüfung scheitert - sonst liefen die
		// folgenden Specs mit eingeschalteten Kostenstellen.
		try {
			await api.resetBook(request)
			await setModule(request, true)
			expect(await api.getJson(request, '/dimensions')).toHaveLength(1)
		} finally {
			await setModule(request, false)
		}
	})

	test('Kostenträger über die Oberfläche anlegen, mit Wert SOFE', async ({ page, request }) => {
		await setModule(request, true)
		const existing = await api.getJson(request, '/booking-cost-centers')
		for (const [code, name] of [['JUG', 'Jugend'], ['ALL', 'Allgemein']]) {
			if (!existing.some((cc) => cc.code === code)) {
				await api.raw(request, 'POST', '/booking-cost-centers', { data: { code, name }, expectOk: true })
			}
		}

		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Berichte')
		// Eine Dimension: der Bericht heißt wie bisher.
		await visibleSection(page).getByRole('button', { name: 'Kostenstellen', exact: true }).click()
		await visibleSection(page).getByRole('button', { name: 'Kostenstellen verwalten', exact: true }).click()
		const panel = page.getByRole('dialog', { name: 'Kostenstellen verwalten' })
		await expect(panel.locator(':focus')).toHaveCount(1)

		await panel.getByRole('button', { name: 'Weitere Dimension anlegen', exact: true }).click()
		const dimDialog = page.getByRole('dialog', { name: 'Weitere Dimension anlegen' })
		await expect(dimDialog.getByLabel('Bezeichnung (Mehrzahl)')).toBeFocused()
		await dimDialog.getByLabel('Bezeichnung (Mehrzahl)').fill(KTR)
		await dimDialog.getByLabel('Bezeichnung (Einzahl)').fill(KTR)
		await dimDialog.getByRole('button', { name: 'Anlegen', exact: true }).click()
		await expect(dimDialog).toBeHidden()
		// Veraltete Fokusfalle (NcModal): erst weiter, wenn der äußere Dialog den Fokus wieder hat.
		await expect(panel.locator(':focus')).toHaveCount(1)

		const block = panel.locator('section', { has: page.getByRole('heading', { name: KTR, exact: true }) })
		await block.getByPlaceholder('z.B. SEN', { exact: true }).fill('SOFE')
		await block.getByPlaceholder('z.B. Senioren', { exact: true }).fill('Sommerfest 2026')
		await block.getByRole('button', { name: `${KTR} anlegen`, exact: true }).click()
		await expect(block.getByLabel(`${KTR} SOFE aktiv`)).toBeChecked()

		const dimensions = await api.getJson(request, '/dimensions')
		expect(dimensions).toHaveLength(2)
		const ktr = dimensions.find((d) => d.name === KTR)
		expect(ktr).toMatchObject({ singular: KTR, active: true, isDefault: false })
		const values = await api.getJson(request, '/booking-cost-centers')
		expect(values.find((cc) => cc.code === 'SOFE')).toMatchObject({ name: 'Sommerfest 2026', dimensionId: ktr.id })
		const defaultId = dimensions.find((d) => d.isDefault).id
		expect(values.filter((cc) => cc.dimensionId === defaultId).map((cc) => cc.code).sort()).toEqual(['ALL', 'JUG'])
	})

	test('Buchungen: je Zeile eine Kostenstelle und ein Kostenträger', async ({ page, request }) => {
		const s = await ensureStammdaten(request)

		await openApp(page, USERS.verwalter)
		for (const [description, amount, ccOption, date] of [[TOMBOLA, '100', 'JUG · Jugend', `${YEAR}-05-10`], [FAHRZEUG, '250', 'ALL · Allgemein', `${YEAR}-05-12`]]) {
			if (await lineOf(request, description)) { continue }
			await neuAnlegen(page)
			const dialog = page.getByRole('dialog', { name: 'Neue Buchung' })
			await dialog.getByRole('button', { name: 'Ausgabe' }).click()
			await skipBookingTour(dialog)
			await dialog.getByLabel('Betrag (€)', { exact: true }).fill(amount)
			await pickNcSelectOption(dialog, '– Kategorie wählen –', 'Veranstaltungskosten')
			await dialog.locator('input[type="date"]').fill(date)
			await dialog.getByPlaceholder('z. B. Mitgliedsbeitrag Max Mustermann').fill(description)

			const block = dialog.locator('.vbh-allocblock')
			await block.getByLabel('Kostenstelle', { exact: true }).selectOption({ label: ccOption })
			await block.getByLabel(KTR, { exact: true }).selectOption({ label: SOFE_OPTION })
			await dialog.getByRole('button', { name: 'Buchen', exact: true }).click()
			await expect(page.getByRole('dialog')).toBeHidden()
		}

		// Eine Zeile auf dem Aufwandskonto, zwei Zuordnungen über je den ganzen Betrag.
		await expect.poll(async () => (await lineOf(request, TOMBOLA))?.cents).toEqual([[s.JUG.id, 10000], [s.SOFE.id, 10000]])
		await expect.poll(async () => (await lineOf(request, FAHRZEUG))?.cents).toEqual([[s.ALL.id, 25000], [s.SOFE.id, 25000]])
	})

	// Die genauen Summen gelten nur, solange dieser Test vor „Bankumsatz
	// aufteilen“ läuft: der bucht weitere Beträge auf dieselben Werte.
	test('Bericht: Auswertung nach Kostenträger (Deep-Link) und nach Kostenstellen', async ({ page, request }) => {
		const s = await ensureBookings(request)

		// Kostenträger: SOFE trägt beide Buchungen, ohne Kostenträger bleibt auf 5200 nichts.
		const byKtr = await api.getJson(request, `/report/cost-center-allocations?dimension=${s.ktr.id}`)
		expect(byKtr.dimension.id).toBe(s.ktr.id)
		expect(byKtr.centers.map((c) => [c.code, c.expenseCents])).toEqual([['SOFE', 35000]])
		expect(byKtr.unassigned.expense.find((r) => r.number === EXPENSE_ACCOUNT)?.amountCents ?? 0).toBe(0)
		expect(byKtr.reconciled).toBe(true)
		expect([...byKtr.centers, byKtr.unassigned].reduce((sum, b) => sum + b.resultCents, 0)).toBe(byKtr.total.resultCents)
		// Kostenstellen: Jugend und Allgemein.
		const byCc = await api.getJson(request, '/report/cost-center-allocations')
		expect(Object.fromEntries(byCc.centers.map((c) => [c.code, c.expenseCents]))).toEqual({ ALL: 25000, JUG: 10000 })
		expect(byCc.reconciled).toBe(true)
		expect([...byCc.centers, byCc.unassigned].reduce((sum, b) => sum + b.resultCents, 0)).toBe(byCc.total.resultCents)

		// Deep-Link direkt nach der Anmeldung: die Dimension gilt und bleibt in der URL.
		await openApp(page, USERS.verwalter)
		await page.goto(`${BASE_URL}/apps/vereinsbuchhaltung/reports/allocations?dimension=${s.ktr.id}`)
		await waitForAppLoaded(page)
		await expect(selectedDimension(page)).toHaveText(KTR)
		await expect(page).toHaveURL(new RegExp(`[?&]dimension=${s.ktr.id}(&|$)`))

		await selectPeriod(page, YEAR)
		const sofe = reportBlock(page, 'SOFE – Sommerfest 2026')
		await expect(sofe.locator('.vbh-ccreport-sum')).toContainText('350,00')
		await expect(visibleSection(page).getByRole('heading', { name: `Ohne ${KTR}` })).toHaveCount(0)
		await expect(visibleSection(page).getByText('✓ Das Ergebnis entspricht dem Ergebnis laut Kontensalden.')).toBeVisible()
		await expect(page).toHaveURL(new RegExp(`[?&]dimension=${s.ktr.id}(&|$)`))

		await auswertungNach(page, 'Kostenstellen')
		await expect(reportBlock(page, 'JUG – Jugend').locator('.vbh-ccreport-sum')).toContainText('100,00')
		await expect(reportBlock(page, 'ALL – Allgemein').locator('.vbh-ccreport-sum')).toContainText('250,00')
		await expect(visibleSection(page).getByRole('heading', { name: 'SOFE – Sommerfest 2026' })).toHaveCount(0)
		await expect(visibleSection(page).getByText('✓ Das Ergebnis entspricht dem Ergebnis laut Kontensalden.')).toBeVisible()
		// Die Standarddimension steht nicht in der URL.
		await expect(page).not.toHaveURL(/[?&]dimension=/)

		await auswertungNach(page, KTR)
		await expect(reportBlock(page, 'SOFE – Sommerfest 2026').locator('.vbh-ccreport-sum')).toContainText('350,00')
		await expect(page).toHaveURL(new RegExp(`[?&]dimension=${s.ktr.id}(&|$)`))
	})

	test('Journal-CSV: je Dimension eine Spalte', async ({ request }) => {
		await ensureBookings(request)
		const csv = await (await api.raw(request, 'GET', '/export/journal')).text()
		const rows = csv.split(/\r?\n/)
		expect(rows[0].endsWith('"Kostenstellen";"Kostenträger"')).toBe(true)
		const tombola = rows.find((r) => r.includes(TOMBOLA) && r.includes(EXPENSE_ACCOUNT))
		expect(tombola).toContain('"JUG 100,00";"SOFE 100,00"')
	})

	test('Bankumsatz aufteilen: je Teil beide Dimensionen', async ({ page, request }) => {
		const s = await ensureStammdaten(request)
		const bank = await api.accountByNumber(request, BANK_ACCOUNT)
		await api.updateAccount(request, bank.id, { iban: BANK_ACCOUNT_IBAN })
		if (!(await api.listTransactions(request)).some((tx) => (tx.purpose || '').includes(SPLIT_PURPOSE))) {
			await api.importCamtStatement(request, [{ bookingDate: `${YEAR}-06-01`, direction: 'DBIT', amountCents: 30000, counterparty: 'Getraenkemarkt Muster', purpose: SPLIT_PURPOSE }])
		}

		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await selectPeriod(page, YEAR)
		await visibleSection(page).getByRole('button', { name: 'Zuzuordnen' }).click()
		const row = visibleSection(page).locator('tr', { hasText: SPLIT_PURPOSE }).first()
		await row.getByRole('button', { name: 'Aufteilen…' }).click()

		const dialog = page.getByRole('dialog', { name: 'Umsatz aufteilen' })
		await expect(dialog.locator(':focus')).toHaveCount(1)
		const parts = dialog.locator('.vbh-split-row')
		for (const [i, account, amount, ccOption] of [[0, EXPENSE_ACCOUNT, '200', 'JUG · Jugend'], [1, OTHER_EXPENSE_ACCOUNT, '100', 'ALL · Allgemein']]) {
			const part = parts.nth(i)
			await pickNcSelectOption(part, '– Konto wählen –', account)
			await part.getByLabel(`Teilbetrag Zeile ${i + 1}`).fill(amount)
			await part.getByLabel(`Teilbetrag Zeile ${i + 1}`).blur()
			await part.getByLabel(`Kostenstelle Zeile ${i + 1}`, { exact: true }).selectOption({ label: ccOption })
			await part.getByLabel(`${KTR} Zeile ${i + 1}`, { exact: true }).selectOption({ label: SOFE_OPTION })
		}
		await expect(dialog.getByText('✓ geht auf')).toBeVisible()
		await dialog.getByRole('button', { name: 'Zuordnen', exact: true }).click()
		await expect(dialog).toBeHidden()

		const [expense, other] = await api.accountsByNumber(request, EXPENSE_ACCOUNT, OTHER_EXPENSE_ACCOUNT)
		const findEntry = async () => (await api.listJournal(request)).find((e) => e.journal.date === `${YEAR}-06-01` && e.lines.some((l) => l.accountId === other.id))
		await expect.poll(async () => !!(await findEntry())).toBe(true)
		const entry = await findEntry()
		const centsOf = (accountId) => (entry.lines.find((l) => l.accountId === accountId).allocations ?? [])
			.map((a) => [a.costCenterId, Math.round(a.amount * 100)]).sort((x, y) => x[0] - y[0])
		expect(centsOf(expense.id)).toEqual([[s.JUG.id, 20000], [s.SOFE.id, 20000]])
		expect(centsOf(other.id)).toEqual([[s.ALL.id, 10000], [s.SOFE.id, 10000]])
	})

	test('Kostenträger deaktivieren: Zuordnung bleibt beim Bearbeiten, Bericht bleibt erreichbar', async ({ page, request }) => {
		const s = await ensureBookings(request)

		await openApp(page, USERS.verwalter)
		await openAllocationReport(page)
		await visibleSection(page).getByRole('button', { name: 'Kostenstellen verwalten', exact: true }).click()
		const panel = page.getByRole('dialog', { name: 'Kostenstellen verwalten' })
		await panel.getByRole('group', { name: KTR }).getByRole('button', { name: 'Deaktivieren', exact: true }).click()
		await expect(panel.getByRole('heading', { name: `${KTR} (inaktiv)` })).toBeVisible()
		expect((await kostentraeger(request)).active).toBe(false)
		await page.keyboard.press('Escape')
		await expect(panel).toBeHidden()

		// Der Buchungsdialog fragt nicht mehr nach dem Kostenträger, zeigt aber die Zuordnung.
		await switchTab(page, 'Buchungen')
		await selectPeriod(page, YEAR)
		const row = visibleSection(page).locator('tr', { hasText: TOMBOLA }).first()
		await row.getByRole('button', { name: 'Bearbeiten', exact: true }).click()
		const dialog = page.getByRole('dialog')
		const block = dialog.locator('.vbh-allocblock')
		await expect(block.getByLabel('Kostenstelle', { exact: true })).toBeVisible()
		await expect(block.getByLabel(KTR, { exact: true })).toHaveCount(0)
		const inactiveRow = block.locator('.vbh-linedim-inactive-row')
		await expect(inactiveRow).toHaveCount(1)
		await expect(inactiveRow).toContainText(`${KTR}: ${SOFE_OPTION} 100,00`)
		await expect(inactiveRow.getByRole('button', { name: `${SOFE_OPTION} entfernen` })).toHaveText('Entfernen')

		await dialog.getByPlaceholder('z. B. Mitgliedsbeitrag Max Mustermann').fill(`${TOMBOLA} Sommerfest`)
		await dialog.getByRole('button', { name: 'Speichern', exact: true }).click()
		await expect(page.getByRole('dialog')).toBeHidden()
		await expect.poll(async () => (await lineOf(request, `${TOMBOLA} Sommerfest`))?.cents).toEqual([[s.JUG.id, 10000], [s.SOFE.id, 10000]])

		// Für die folgenden Tests zurück zum alten Text; ohne `allocations` bleibt die Verteilung.
		const { entry } = await lineOf(request, `${TOMBOLA} Sommerfest`)
		await api.raw(request, 'PUT', `/journal/${entry.journal.id}`, {
			expectOk: true,
			data: {
				date: entry.journal.date,
				description: TOMBOLA,
				updatedAt: entry.journal.updatedAt,
				lines: entry.lines.map((l) => ({ accountId: l.accountId, debit: l.debit, credit: l.credit })),
			},
		})
		expect((await lineOf(request, TOMBOLA)).cents).toEqual([[s.JUG.id, 10000], [s.SOFE.id, 10000]])

		// Auch inaktiv bleibt der Kostenträger über „Auswertung nach“ auswertbar.
		await openAllocationReport(page)
		await auswertungNach(page, KTR)
		await expect(reportBlock(page, 'SOFE – Sommerfest 2026')).toBeVisible()
	})

	test('Etikett in der Buchungsliste: je Dimension eines, auch bei inaktivem Kostenträger', async ({ page, request }) => {
		const { ktr } = await ensureBookings(request)
		// Wie nach dem vorigen Test: „mehrere Dimensionen“ zählt auch die inaktive.
		await api.raw(request, 'PUT', `/dimensions/${ktr.id}`, { expectOk: true, data: { name: ktr.name, singular: ktr.singular, active: false, sortOrder: ktr.sortOrder } })
		await openApp(page, USERS.verwalter)
		await switchTab(page, 'Buchungen')
		await selectPeriod(page, YEAR)
		const row = visibleSection(page).locator('tr', { hasText: TOMBOLA }).first()
		await expect(row.locator('.vbh-allocbadge')).toHaveText(['JUG', 'SOFE'], { timeout: 15000 })
	})
})
