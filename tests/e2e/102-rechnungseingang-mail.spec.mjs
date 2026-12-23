import { getContainer, runOcc } from '@nextcloud/e2e-test-server'
import { expect, test } from '@playwright/test'
import { zugferdPdf } from './fixtures/eInvoice.mjs'
import { deliver, IMAP, startImap, stopImap } from './fixtures/imap-inbox.mjs'
import { api, dav, openApp, openSettingsPage, USERS, visibleSection } from './fixtures/nextcloud.mjs'

// Rechnungseingang per E-Mail (#402) vom Einrichten bis zur vorbelegten Buchung:
//   - falsches Passwort wird nicht gespeichert, das richtige schon
//   - „Jetzt abrufen“ holt nur Neues, der Hintergrundlauf ebenso
//   - die Rechnung steht im Eingangskorb und füllt die Buchung vor
//   - unverwertbare Anhänge stehen im Protokoll

const FOLDER = 'Mailbelege'
const OFF = { enabled: false, host: '', port: 993, security: 'tls', user: '', password: '', mailbox: 'INBOX', senders: [] }

async function runJob() {
	const container = getContainer()
	const { stdout } = await runOcc(['background-job:list', '--output', 'json'], { container })
	const job = JSON.parse(stdout).find((j) => (j.class || '').includes('MailInboxJob'))
	await runOcc(['background-job:execute', String(job.id), '--force-execute'], { container })
}

const names = async (request) => (await api.attachmentInbox(request)).files.map((f) => f.name).sort()

test.describe.serial('Rechnungseingang per E-Mail (#402)', () => {
	test.setTimeout(90000)

	test.beforeAll(async ({ request }) => {
		await api.resetBook(request)
		await api.seedDefaultAccounts(request)
		await dav.mkcol(request, 'admin', FOLDER)
		await api.updateSettings(request, { storage_mode: 'watch', storage_user: 'admin', storage_path: FOLDER })
		await startImap()
		await deliver(1, { from: 'alt@lieferant.example', attachments: [{ name: 'alt.pdf', type: 'application/pdf', content: '%PDF-1.4 alt'.padEnd(250) }] })
	})

	test.afterAll(async ({ request }) => {
		await api.raw(request, 'PUT', '/mail-inbox', { data: OFF })
		await api.resetBook(request)
		await api.updateSettings(request, { storage_mode: 'appdata', storage_user: '', storage_path: 'Vereinsbuchhaltung/Belege' })
		await dav.remove(request, 'admin', FOLDER)
		await stopImap()
	})

	test('gespeichert wird nur ein Zugang, der sich anmelden kann', async ({ page, request }) => {
		await openSettingsPage(page, USERS.admin)
		const card = page.locator('#settings-section_belege .vbh-card').filter({ hasText: 'Rechnungseingang per E-Mail' })
		await card.getByText('Belege aus einem E-Mail-Postfach abholen').click()
		await card.getByLabel('IMAP-Server').fill(IMAP.host)
		await card.getByLabel('Port').fill(String(IMAP.port))
		await card.getByLabel('Benutzername').fill(IMAP.user)
		await card.getByLabel('Passwort').fill('falsch')
		await card.getByRole('button', { name: 'Verbindung prüfen und speichern' }).click()
		await expect(card.getByRole('alert')).toContainText('lehnt die Anmeldung ab')
		expect((await (await api.raw(request, 'GET', '/mail-inbox')).json()).enabled).toBe(false)

		await card.getByLabel('Passwort').fill(IMAP.password)
		await card.getByRole('button', { name: 'Verbindung prüfen und speichern' }).click()
		await expect(card.getByText('Noch nicht abgerufen.')).toBeVisible()
		await expect(card.getByLabel('Passwort')).toHaveValue('')
		expect(JSON.stringify(await (await api.raw(request, 'GET', '/mail-inbox')).json())).not.toContain(IMAP.password)

		// Was schon im Postfach lag, bleibt dort.
		await card.getByRole('button', { name: 'Jetzt abrufen' }).click()
		await expect(page.getByText('Keine neuen Belege.').first()).toBeVisible()

		await deliver(2, { from: 'Sportbedarf <rechnung@lieferant.example>', attachments: [
			{ name: 'Rechnung Bälle.pdf', type: 'application/octet-stream', content: await zugferdPdf({ seller: 'Sportbedarf Muster GmbH', number: 'SB-402', date: '2026-06-01' }) },
			{ name: 'Rechnung.pdf', type: 'application/pdf', content: 'MZ kein PDF' },
		] })
		await card.getByRole('button', { name: 'Jetzt abrufen' }).click()
		await expect(page.getByText('1 Beleg abgeholt.').first()).toBeVisible()
		await expect(card.getByText(/insgesamt 1\./)).toBeVisible()
		expect(await names(request)).toEqual(['Rechnung Bälle.pdf'])
	})

	test('der Hintergrundlauf holt Neues, meldet Unverwertbares und holt nichts doppelt', async ({ request }) => {
		await deliver(3, { from: 'stadt@example.org', attachments: [
			{ name: 'Hallenmiete.pdf', type: 'application/pdf', content: '%PDF-1.4 Halle'.padEnd(250) },
			{ name: 'xrechnung.xml', type: 'application/xml', content: '<Invoice/>' },
		] })
		await runJob()
		await runJob()
		expect(await names(request)).toEqual(['Hallenmiete.pdf', 'Rechnung Bälle.pdf'])

		// Die Benachrichtigung selbst braucht die Aktivitäten-App, die im Testimage
		// fehlt (Inhalt und Empfänger: MailInboxNotificationTest).
		const entries = (await (await api.raw(request, 'GET', '/audit')).json()).filter((e) => e.action === 'E-Mail-Eingang')
		expect(entries[0].details).toMatchObject({ dateien: 1, namen: 'Hallenmiete.pdf', 'nicht verwertbar': 1 })
		expect(entries[0].userId).toBe('automatisch (E-Mail-Eingang)')
		// Der zweite Lauf fand nichts Neues und schreibt nichts.
		expect(entries).toHaveLength(2)
	})

	test('die Rechnung aus der Mail füllt die Buchung vor', async ({ page }) => {
		await openApp(page, USERS.buchhalter)
		await visibleSection(page).locator('.vbh-total--warn', { hasText: 'Noch keiner Buchung zugewiesen' }).getByRole('button', { name: 'Ansehen' }).click()
		await page.getByRole('dialog').locator('li', { hasText: 'Rechnung Bälle.pdf' }).last().getByRole('button', { name: 'Buchung anlegen' }).click()
		const dialog = page.getByRole('dialog')
		await expect(dialog.getByPlaceholder('z. B. Mitgliedsbeitrag Max Mustermann')).toHaveValue('Sportbedarf Muster GmbH – SB-402', { timeout: 20000 })
	})

	test('nur Verwalter kommen an die Einstellungen', async ({ request }) => {
		for (const user of [USERS.buchhalter, USERS.revisor]) {
			expect((await api.raw(request, 'GET', '/mail-inbox', { user })).status()).toBe(403)
			expect((await api.raw(request, 'PUT', '/mail-inbox', { user, data: OFF })).status()).toBe(403)
			expect((await api.raw(request, 'POST', '/mail-inbox/fetch', { user })).status()).toBe(403)
		}
	})
})
