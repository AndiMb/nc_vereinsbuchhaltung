// Auslagenerstattung (docs/specs/reimbursement-design.md): zustandslose Helfer für
// Status, Fortschritt und Historie - von der Mitglieder- und der
// Verwaltungssicht gemeinsam genutzt.
import { formatDate, formatMoney } from './format.js'
import { formatIban, normalizeIban } from './iban.js'
import { t, tRaw } from './l10n.js'
import { parseAmountQuery } from './search.js'
import { emptyTravel, missingTravelFields, travelHasContent, travelToForm } from './travelClaims.js'

/**
 * Filter der Verwaltungssicht in Arbeitsreihenfolge: erst die drei Schritte mit
 * Handlungsbedarf, dann der Rest. „Freigegeben“ steckt in `transfer` und `booking`.
 */
export const REIMBURSEMENT_FILTERS = ['todo', 'transfer', 'booking', 'all', 'submitted', 'partially_approved', 'paid', 'rejected', 'withdrawn']

export function reimbursementFilterLabel(key) {
	switch (key) {
		case 'todo': return t('Zu prüfen')
		case 'transfer': return t('Zu überweisen')
		case 'booking': return t('Wartet auf Kontoumsatz')
		case 'all': return t('Alle')
		case 'paid': return t('Bezahlt')
		default: return reimbursementStatusLabel(key)
	}
}

/**
 * Gehört der Antrag zum Filter? „Zu prüfen“ ist, was die angemeldete Person
 * voranbringen kann: freigeben oder fehlende Angaben einer Rechnung ergänzen.
 */
export function matchesReimbursementFilter(item, key, canWrite) {
	switch (key) {
		case 'all': return true
		case 'todo': return !!item.canApprove || (canWrite && !!item.openForDecision && (item.missing || []).length > 0)
		case 'transfer': return item.status === 'approved' && !item.transferredAt
		case 'booking': return item.status === 'approved' && !!item.transferredAt
		default: return item.status === key
	}
}

/** Reihenfolge beim Überweisen: was zuerst fällig ist, zuerst; ohne Fälligkeit nach Eingang. */
export function compareForTransfer(a, b) {
	return (a.dueDate || '9999').localeCompare(b.dueDate || '9999') || a.submittedAt.localeCompare(b.submittedAt)
}

/** Fälligkeit vorbei, und überwiesen ist noch nicht. */
export function isReimbursementOverdue(item, today) {
	return !!item.dueDate && item.dueDate < today && !item.transferredAt
		&& ['submitted', 'partially_approved', 'approved'].includes(item.status)
}

/** Rechnungen (#498) werden bezahlt, Auslagen und Reisekosten ausgezahlt. */
export function reimbursementStatusLabel(status, kind = 'expense') {
	if (status === 'paid' && kind === 'invoice') { return t('Bezahlt') }
	switch (status) {
		case 'submitted': return t('Eingereicht')
		case 'partially_approved': return t('Teilweise freigegeben')
		case 'approved': return t('Freigegeben')
		case 'paid': return t('Ausgezahlt')
		case 'rejected': return t('Abgelehnt')
		case 'withdrawn': return t('Zurückgezogen')
		default: return status
	}
}

/**
 * Farbklasse des Status-Tags (siehe .vbh-typetag in styles.css): erledigt grün,
 * abgelehnt rot, alles andere neutral.
 */
export function reimbursementStatusClass(status) {
	if (status === 'paid' || status === 'approved') { return 'paid' }
	if (status === 'rejected') { return 'expense' }
	return ''
}

/** Worum es geht: bei Rechnungen das Projekt samt Bemerkung, sonst der Zweck. */
export function reimbursementSubject(item) {
	return item.kind === 'invoice' ? [item.project, item.purpose].filter(Boolean).join(' – ') : item.purpose
}

/** Feldname einer Rechnung, für Historie, Hinweise und Formular. */
export function invoiceFieldLabel(field) {
	switch (field) {
		case 'amount':
		case 'amountCents': return t('Betrag')
		case 'supplier': return t('Rechnungssteller')
		case 'expenseDate': return t('Rechnungsdatum')
		case 'invoiceNumber': return t('Rechnungsnummer')
		case 'dueDate': return t('Fällig am')
		case 'iban': return t('IBAN')
		case 'accountHolder': return t('Kontoinhaber')
		case 'project': return t('Projekt')
		case 'purpose': return t('Bemerkung')
		case 'costCenterId': return t('Kostenstelle')
		default: return field
	}
}

function invoiceFieldValue(field, value) {
	if (!value) { return '–' }
	if (field === 'amountCents') { return formatMoney(value / 100) }
	if (field === 'expenseDate' || field === 'dueDate') { return formatDate(value) }
	return field === 'iban' ? formatIban(value) : String(value)
}

/** „Betrag: – → 450,00 €; Rechnungssteller: – → Stadthalle GmbH“ */
function invoiceChangesText(changes) {
	return Object.entries(changes || {}).map(([field, { from, to }]) => (field === 'costCenterId'
		? invoiceFieldLabel(field)
		: `${invoiceFieldLabel(field)}: ${invoiceFieldValue(field, from)} → ${invoiceFieldValue(field, to)}`)).join('; ')
}

/** „1 von 2 Freigaben“ - nur sinnvoll, solange über den Antrag noch entschieden wird oder er freigegeben wurde. */
export function reimbursementProgressText(item) {
	if (item.status === 'rejected' || item.status === 'withdrawn') { return '' }
	return t('{approved} von {required} Freigaben', { approved: item.progress.approved, required: item.progress.required })
}

/**
 * Zeile der Historie als Satz. `staff` zeigt Namen, die Mitgliedersicht nur
 * „ein Verwalter“ (Design §5).
 */
export function reimbursementEventText(event, staff, kind = 'expense') {
	const who = staff ? (event.actorName || event.actorUid || '') : ''
	const data = event.data || {}
	switch (event.action) {
		case 'submitted':
			return staff ? tRaw('{name} hat den Antrag eingereicht', { name: who }) : t('Antrag eingereicht')
		case 'approved':
			return (staff
				? tRaw('{name} hat freigegeben', { name: who })
				: t('Freigabe durch einen Verwalter'))
			+ (data.required ? ` (${data.count} / ${data.required})` : '')
		case 'rejected':
			return staff ? tRaw('{name} hat abgelehnt', { name: who }) : t('Antrag abgelehnt')
		case 'withdrawn':
			return t('Antrag zurückgezogen')
		case 'transferred':
			return t('Überweisung angewiesen')
		case 'transfer_revoked':
			return t('Vormerkung der Überweisung zurückgenommen')
		case 'payment_reverted':
			return t('Auszahlung zurückgenommen')
		case 'paid':
			return kind === 'invoice' ? t('Rechnung bezahlt') : t('Erstattung überwiesen')
		case 'receipt_added':
			return tRaw('Beleg hinzugefügt: {file}', { file: data.file || '' })
		case 'receipt_removed':
			return tRaw('Beleg entfernt: {file}', { file: data.file || '' })
		case 'duplicate_hint':
			return t('Hinweis: Ein Beleg liegt schon in einem anderen Antrag vor')
		case 'details_changed':
		case 'details_reset': {
			const changes = invoiceChangesText(data.changes)
			const text = staff
				? tRaw('{name} hat Angaben geändert – {changes}', { name: who, changes })
				: tRaw('Angaben durch die Verwaltung geändert – {changes}', { changes })
			return event.action === 'details_reset' ? `${text}. ${t('Frühere Freigaben sind verfallen.')}` : text
		}
		case 'amount_corrected': {
			// #353: Begründung steht als Kommentar darunter; frühere Freigaben verfallen.
			const amounts = { from: formatMoney((data.from || 0) / 100), to: formatMoney((data.to || 0) / 100) }
			return staff
				? tRaw('{name} hat den Betrag von {from} auf {to} korrigiert', { name: who, ...amounts })
				: t('Betrag durch einen Verwalter korrigiert: {from} → {to}', amounts)
		}
		default:
			return event.action
	}
}

/**
 * Passt die Auslage zum Suchtext? Gesucht wird in Zweck, Mitgliedsname, Projekt,
 * Rechnungssteller, Rechnungsnummer und Betrag (12,50 findet auch 12.5).
 */
export function matchesReimbursementSearch(item, query) {
	const q = (query || '').trim().toLowerCase()
	if (q === '') { return true }
	const haystack = [item.purpose, item.memberName, item.number, item.project, item.supplier, item.invoiceNumber, String(item.id)].join(' ').toLowerCase()
	return haystack.includes(q) || parseAmountQuery(q) === item.amountCents
}

function bookingDescription(item) {
	switch (item.kind) {
		case 'invoice': return `${item.supplier}: ${reimbursementSubject(item)}`
		case 'travel': return tRaw('Erstattung Reisekosten: {purpose} ({member})', { purpose: item.purpose, member: item.memberName })
		default: return tRaw('Erstattung Auslage: {purpose} ({member})', { purpose: item.purpose, member: item.memberName })
	}
}

/**
 * Vorbelegung des Buchungsdialogs für die Auszahlung (Design §7): Betrag,
 * Text und Beleg-Referenz, den Rest wählt der Buchende.
 */
export function reimbursementBookingPrefill(item, today) {
	return {
		date: today,
		amount: item.amountCents / 100,
		kind: 'expense',
		description: bookingDescription(item),
		documentRef: item.number || `AUSL-${item.id}`,
	}
}

// --- Antragsformular (Rechnung, Kontoverbindung, Erklärung) --------------------

/**
 * Die Felder, die jeder Antrag neu braucht - Kontoverbindung und Erklärung bleiben beim nächsten stehen.
 * `files` sind neu gewählte Dateien, `draftFiles` die schon in einem Entwurf gespeicherten Belege (#356).
 * `kind` ist `expense` (Auslage mit Rechnung) oder `travel` (Reisekostenabrechnung, #353).
 */
export function emptyReimbursementInvoice(date, kind = 'expense') {
	return { kind, amount: '', expenseDate: date, invoiceNumber: '', supplier: '', purpose: '', files: [], draftFiles: [], travel: emptyTravel() }
}

/** Ein leeres Formular; `account` (accountHolder, iban) belegt die Kontoverbindung vor. */
export function emptyReimbursementForm(date, account = {}, kind = 'expense') {
	return {
		...emptyReimbursementInvoice(date, kind),
		accountHolder: account.accountHolder || '',
		iban: account.iban || '',
		declaration: false,
	}
}

/**
 * Das Formular zu einem gespeicherten Entwurf (#356). Leere Felder des Entwurfs
 * bleiben leer; nur die Kontoverbindung fällt auf den Vorschlag zurück. Die
 * Erklärung ist nie gespeichert - sie wird beim Einreichen bestätigt.
 */
export function reimbursementDraftForm(draft, account = {}) {
	return {
		kind: draft.kind === 'travel' ? 'travel' : 'expense',
		travel: travelToForm(draft.travel),
		amount: draft.amountCents !== null && draft.amountCents !== undefined ? draft.amountCents / 100 : '',
		expenseDate: draft.expenseDate || '',
		invoiceNumber: draft.invoiceNumber || '',
		supplier: draft.supplier || '',
		purpose: draft.purpose || '',
		files: [],
		draftFiles: [...(draft.files || [])],
		accountHolder: draft.accountHolder || account.accountHolder || '',
		iban: draft.iban || account.iban || '',
		declaration: false,
	}
}

/** Hat das Formular überhaupt eine Angabe? Ein ganz leerer Entwurf lohnt das Speichern nicht. */
export function reimbursementFormHasContent(form) {
	if (form.kind === 'travel') {
		return travelHasContent(form.travel)
			|| form.purpose.trim() !== ''
			|| form.files.length > 0
			|| (form.draftFiles || []).length > 0
	}
	return Number(form.amount) > 0
		|| form.purpose.trim() !== ''
		|| form.invoiceNumber.trim() !== ''
		|| form.supplier.trim() !== ''
		|| form.files.length > 0
		|| (form.draftFiles || []).length > 0
}

/**
 * Was zum Einreichen noch fehlt, als Liste von Feldnamen - sie steht neben dem Knopf.
 * Bei Reisekosten ersetzen die Reiseangaben Betrag und Datum; Belege sind dort freiwillig.
 */
export function missingReimbursementFields(form, today = null) {
	const travel = form.kind === 'travel'
	const missing = travel ? missingTravelFields(form.travel, today) : []
	if (!travel && !(Number(form.amount) > 0)) { missing.push(t('Betrag')) }
	if (!travel && !form.expenseDate) { missing.push(t('Rechnungsdatum')) }
	if (form.purpose.trim() === '') { missing.push(t('Zweck')) }
	if (form.accountHolder.trim() === '') { missing.push(t('Kontoinhaber')) }
	if (normalizeIban(form.iban).length < 15) { missing.push(t('IBAN')) }
	if (!travel && form.files.length + (form.draftFiles || []).length === 0) { missing.push(t('Beleg')) }
	if (!form.declaration) { missing.push(t('Erklärung')) }
	return missing
}
