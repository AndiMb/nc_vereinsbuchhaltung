import { describe, expect, it } from 'vitest'
import { mailInboxForm, mailInboxPayload, needsPassword, portFor } from './mailInbox.js'

const saved = { enabled: true, host: 'imap.example.org', port: 993, security: 'tls', user: 'rechnungen', mailbox: 'INBOX', senders: ['@a.de', 'x@b.de'], hasPassword: true }

describe('Rechnungseingang per E-Mail', () => {
	it('zeigt Absender je Zeile und nie ein Passwort', () => {
		const form = mailInboxForm(saved)
		expect(form.senders).toBe('@a.de\nx@b.de')
		expect(form.password).toBe('')
	})

	it('schickt Absender als Liste, egal wie sie getrennt sind', () => {
		expect(mailInboxPayload({ ...mailInboxForm(saved), senders: ' a.de, x@b.de;\n\n c.de ' }).senders).toEqual(['a.de', 'x@b.de', 'c.de'])
		expect(mailInboxPayload({ ...mailInboxForm(saved), port: '' }).port).toBe(993)
	})

	it('verlangt das Passwort nur bei geändertem Zugang', () => {
		const form = mailInboxForm(saved)
		expect(needsPassword(form, saved)).toBe(false)
		expect(needsPassword({ ...form, mailbox: 'Rechnungen', senders: '' }, saved)).toBe(false)
		expect(needsPassword({ ...form, host: 'imap.evil.example' }, saved)).toBe(true)
		expect(needsPassword({ ...form, port: 143 }, saved)).toBe(true)
		expect(needsPassword(form, { ...saved, hasPassword: false })).toBe(true)
	})

	it('zieht den Standardport mit, lässt einen eigenen stehen', () => {
		expect(portFor(993, 'starttls')).toBe(143)
		expect(portFor(143, 'tls')).toBe(993)
		expect(portFor(1993, 'starttls')).toBe(1993)
	})
})
