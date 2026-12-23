import { describe, expect, it } from 'vitest'
import { hasOwnPreNotification, ownText, templateForm, templatePayload } from './preNotification.js'

const defaults = { subject: 'Einzug von {verein}', body: 'Guten Tag {name},\n\n{positionen}' }
const standard = { address: '', subject: '', body: '', isDefault: true, bundle: false, changeDays: 5, defaults }
const eigen = { ...standard, address: 'du', subject: 'Hallo', body: 'Hi {positionen}', isDefault: false, bundle: true }

describe('Vorlage der Vorabinfo', () => {
	it('zeigt ohne eigenen Text den Standardtext', () => {
		expect(templateForm(standard)).toEqual({ address: '', subject: defaults.subject, body: defaults.body, bundle: false, changeDays: 5 })
		expect(templateForm(eigen)).toEqual({ address: 'du', subject: 'Hallo', body: 'Hi {positionen}', bundle: true, changeDays: 5 })
	})

	it('speichert den unveränderten Standardtext nicht als eigenen', () => {
		const form = { ...templateForm(standard), bundle: true }
		expect(templatePayload(form, standard)).toEqual({ address: '', subject: '', body: '', bundle: true, changeDays: 5 })
		expect(ownText({ subject: 'Neu', body: defaults.body }, standard)).toEqual({ subject: 'Neu', body: defaults.body })
	})

	it('erkennt eine abweichende Vorlage der Gruppe', () => {
		expect(hasOwnPreNotification(undefined)).toBe(false)
		expect(hasOwnPreNotification({ address: '', subject: '', body: '' })).toBe(false)
		expect(hasOwnPreNotification({ address: 'du', subject: '', body: '' })).toBe(true)
	})
})
