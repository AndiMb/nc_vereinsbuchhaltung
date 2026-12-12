// Belegvorbelegung (Stufe 1): aus dem Buchungsvorschlag des Servers
// (POST …/attachments/inbox/{fileId}/proposal) die Felder für den
// Buchungsdialog und die Angaben seiner Infozeile. Reine Funktionen, die
// Anzeige steckt in BookingDialog.vue, das Übertragen in App.vue
// (createBookingFromFile).
import { formatMoney } from './format.js'
import { t, tRaw } from './l10n.js'

/** Leere Zeichenkette gilt wie keine Angabe. */
function text(v) {
	return typeof v === 'string' && v.trim() !== '' ? v.trim() : null
}

/**
 * Vorbelegung aus einem Vorschlag.
 *
 * `fields` enthält nur, was der Beleg hergibt – Schlüssel wie in
 * `bookingForm`, das Konto als `categoryId` (im Expertenmodus setzt App.vue es
 * als Aufwandskonto ins Soll). Der Betrag ist wie in `bookingForm.amount` in
 * Euro (nicht Cent) und fehlt bei fremder Währung: dann nennt ihn nur die
 * Infozeile (`info.foreign`) zum Umrechnen.
 *
 * @param {object|null} proposal Antwort des Endpunkts
 * @return {null|{fields: object, accountSource: string|null, source: string, info: {vat: Array, iban: string|null, foreign: object|null}}}
 *   null bei `source: 'none'` oder ohne ein einziges Feld (außer einem Betrag in fremder Währung)
 */
export function prefillFromProposal(proposal) {
	if (!proposal || proposal.source === 'none') { return null }
	const fields = {}
	const hasAmount = Number.isInteger(proposal.amountCents)
	if (hasAmount && !proposal.foreignCurrency) { fields.amount = proposal.amountCents / 100 }
	const date = text(proposal.date)
	if (date) { fields.date = date }
	const vendor = text(proposal.vendor)
	const invoiceNo = text(proposal.invoiceNo)
	const description = [vendor, invoiceNo].filter(Boolean).join(' – ')
	if (description) { fields.description = description }
	if (invoiceNo) { fields.documentRef = invoiceNo }
	if (proposal.account && proposal.account.id) { fields.categoryId = proposal.account.id }

	const foreign = hasAmount && proposal.foreignCurrency
		? { amountCents: proposal.amountCents, currency: text(proposal.currency) }
		: null
	if (!Object.keys(fields).length && !foreign) { return null }
	return {
		fields,
		accountSource: fields.categoryId !== undefined ? (proposal.account.source || null) : null,
		source: proposal.source,
		info: {
			vat: Array.isArray(proposal.vat) ? proposal.vat : [],
			iban: text(proposal.iban),
			foreign,
		},
	}
}

const NUMBER = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 })

/** Betrag in der Währung des Belegs (nicht der des Vereins): „119,00 CHF“. */
function formatForeign(cents, currency) {
	if (currency) {
		try {
			return new Intl.NumberFormat('de-DE', { style: 'currency', currency, currencyDisplay: 'code' }).format(cents / 100)
		} catch { /* unbekannter Code - dann Zahl und Code wie gelesen */ }
	}
	return [new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(cents / 100), currency].filter(Boolean).join(' ')
}

/**
 * Die Zeilen der Infozeile unter dem Formular, nur lesend: Quelle, MwSt. je
 * Satz, IBAN des Rechnungsstellers und ein Betrag in fremder Währung.
 *
 * @param {object|null} prefill Ergebnis von prefillFromProposal
 * @return {string[]}
 */
export function prefillInfoLines(prefill) {
	if (!prefill) { return [] }
	const lines = [prefill.source === 'einvoice' ? t('Erkannt aus E-Rechnung') : t('Erkannt aus dem PDF-Text')]
	const vat = prefill.info.vat
		.map((v) => `${NUMBER.format(v.ratePercent)} %: ${formatMoney(v.cents / 100)}`)
		.join(', ')
	if (vat) { lines.push(t('MwSt. {rates}', { rates: vat })) }
	if (prefill.info.iban) { lines.push(tRaw('IBAN des Rechnungsstellers: {iban}', { iban: prefill.info.iban })) }
	const foreign = prefill.info.foreign
	if (foreign) { lines.push(tRaw('Betrag laut Beleg: {amount} – bitte umrechnen', { amount: formatForeign(foreign.amountCents, foreign.currency) })) }
	return lines
}

/**
 * Woher der Kontovorschlag stammt, als Text neben der Marke am Konto.
 *
 * @param {string|null} source history, bank oder rule
 * @return {string}
 */
export function accountSourceLabel(source) {
	if (source === 'history') { return t('aus früherer Buchung') }
	if (source === 'bank') { return t('aus Bankumsätzen') }
	if (source === 'rule') { return t('aus Bankregel') }
	return ''
}
