import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const base = '/apps/vereinsbuchhaltung/api'

const url = (path) => generateUrl(base + path)

// "?a=1&b=2" aus den gesetzten Werten; ohne Werte leer.
function queryString(params) {
	const parts = Object.entries(params).filter(([, v]) => v).map(([k, v]) => `${k}=${encodeURIComponent(v)}`)
	return parts.length ? `?${parts.join('&')}` : ''
}

// Kollaboration: Zeitpunkt des letzten eigenen Schreibzugriffs, damit das
// Revision-Polling eigene Änderungen (die Handler laden selbst nach) von
// fremden unterscheiden kann.
let lastWriteTs = 0
// Empfänger für den Änderungsstand, den der Server nach einem eigenen
// Schreibzugriff mitschickt (RevisionMiddleware). useSync() registriert sich
// hier; ein Import in die Gegenrichtung wäre zirkulär.
let revisionBumpListener = null
axios.interceptors.response.use((response) => {
	const method = ((response.config && response.config.method) || 'get').toLowerCase()
	const requestUrl = (response.config && response.config.url) || ''
	if (method !== 'get' && method !== 'head' && requestUrl.includes('/apps/vereinsbuchhaltung/')) {
		lastWriteTs = Date.now()
		const headers = response.headers || {}
		const current = headers['x-vbh-revision']
		if (current !== undefined && revisionBumpListener) {
			revisionBumpListener(headers['x-vbh-revision-previous'] ?? '', current)
		}
	}
	return response
})

export default {
	// Kollaboration (Änderungsstand)
	revision: () => axios.get(url('/revision')),
	lastWriteAt: () => lastWriteTs,
	/** @param {(previous: string, current: string) => void} fn Empfänger für den Stand nach eigenen Schreibzugriffen */
	onRevisionBump: (fn) => { revisionBumpListener = fn },

	// Geschäftsjahre: Liste, Regel, Grenzen, Festschreibung.
	// `period` ist überall die Perioden-ID; fehlt sie oder ist sie 0, meint der
	// Server „alle Zeiträume" (siehe PeriodService::isSelected()).
	periods: (config) => axios.get(url('/periods'), config),
	periodRule: () => axios.get(url('/periods/rule')),
	savePeriodRule: (rule, dryRun = false) => axios.put(url('/periods/rule'), { ...rule, dryRun: dryRun ? 1 : 0 }),
	// position: 'after' hängt hinten an (Vorgabe), 'before' stellt vorne voran.
	createPeriod: (position = 'after') => axios.post(url('/periods'), { position }),
	updatePeriod: (id, data) => axios.put(url(`/periods/${id}`), data),
	deletePeriod: (id) => axios.delete(url(`/periods/${id}`)),
	periodCloseCheck: (id) => axios.get(url(`/periods/${id}/close-check`)),
	closePeriod: (id) => axios.post(url(`/periods/${id}/close`)),
	reopenPeriod: (id) => axios.delete(url(`/periods/${id}/close`)),

	// Änderungsprotokoll
	auditLog: (limit = 100, offset = 0) => axios.get(url('/audit'), { params: { limit, offset } }),

	// Konten
	listAccounts: () => axios.get(url('/accounts')),
	createAccount: (data) => axios.post(url('/accounts'), data),
	updateAccount: (id, data) => axios.put(url(`/accounts/${id}`), data),
	deleteAccount: (id) => axios.delete(url(`/accounts/${id}`)),
	// Ohne Vorlage der Standard-Kontenrahmen (Issue #4: Vorlagen je Vereinsart)
	seedAccounts: (template) => axios.post(url('/accounts/seed'), template ? { template } : {}),
	chartTemplates: () => axios.get(url('/chart-templates')),
	setOpening: (id, amount, date) => axios.post(url(`/accounts/${id}/opening`), { amount, date }),
	accountJournal: (id, includeChildren, period) => axios.get(url(`/accounts/${id}/journal`), { params: { includeChildren: includeChildren ? 1 : 0, period: period || undefined } }),

	// Buchungen (Bankumsätze)
	listTransactions: (status) => axios.get(url('/transactions'), { params: { status } }),
	// Historie, Fortschritt und Umsätze der Journal-Zeilen zu den bereits zugeordneten Umsätzen (Issue #255).
	transactionContext: (period) => axios.get(url('/transactions/context'), { params: { period } }),
	// allocations (Kostenstellen, Issue #7/#331) nur mitschicken, wenn angegeben -
	// ohne drittes Argument ist der Request wie vor der Funktion.
	// proposalVersions (#321): Stand je Vorschlag ({ id: updatedAt }); ohne ihn
	// prüft der Server den Stand nicht (etwa bei „Rückgängig“).
	assignTransaction: (id, contraAccountId, allocations, proposalIds, proposalVersions) => axios.post(url(`/transactions/${id}/assign`), {
		contraAccountId,
		...(allocations ? { allocations } : {}),
		...(proposalIds?.length ? { proposalIds } : {}),
		...(proposalIds?.length && proposalVersions ? { proposalVersions } : {}),
	}),
	// Aufteilung auf mehrere Gegenkonten: parts = [{accountId, amount}, …] in Euro
	assignTransactionParts: (id, parts, proposalIds, proposalVersions) => axios.post(url(`/transactions/${id}/assign`), {
		parts,
		...(proposalIds?.length ? { proposalIds } : {}),
		...(proposalIds?.length && proposalVersions ? { proposalVersions } : {}),
	}),
	listProposals: () => axios.get(url('/proposals')),
	dismissProposal: (id) => axios.post(url(`/proposals/${id}/dismiss`)),
	unassignTransaction: (id) => axios.delete(url(`/transactions/${id}/assign`)),
	deleteTransaction: (id) => axios.delete(url(`/transactions/${id}`)),

	// Import CSV-CAMT
	previewImport: (formData) => axios.post(url('/import/preview'), formData),
	commitImport: (formData) => axios.post(url('/import/commit'), formData),
	// Kontoabstimmung (#159): vergleicht einen Auszug mit dem Geldkonto, importiert nichts.
	reconcileAccount: (accountId, formData) => axios.post(url('/accounts/' + accountId + '/reconciliation'), formData),

	// Import zero Buchhaltung (.xbuc)
	previewXbuc: (formData) => axios.post(url('/import/xbuc/preview'), formData),
	commitXbuc: (formData) => axios.post(url('/import/xbuc'), formData),
	// Löscht vorher alle Daten – nur nach withPasswordConfirmation() aufrufen (#260).
	commitXbucWithReset: (formData) => axios.post(url('/import/xbuc/reset'), formData),
	reset: () => axios.post(url('/reset')),

	// Sicherung und Umzug (Issue #111). Alle schreibenden Aufrufe nur nach withPasswordConfirmation().
	backupStatus: () => axios.get(url('/backup/status')),
	backupExport: (password, withFiles) => axios.post(url('/backup/export'), { password, withFiles }),
	/** Adresse, unter der der Browser die eben erstellte Sicherung einmalig herunterlädt. */
	backupDownloadUrl: (token) => url('/backup/download/' + encodeURIComponent(token)),
	backupInspect: (formData) => axios.post(url('/backup/inspect'), formData),
	backupImport: (formData) => axios.post(url('/backup/import'), formData),
	backupWipe: (confirmation, clearAudit = false) => axios.post(url('/backup/wipe'), { confirmation, clearAudit }),
	seedDemo: () => axios.post(url('/demo/seed')),

	// Journal / Buchungssätze
	journal: (period) => axios.get(url('/journal'), { params: { period: period || undefined } }),
	createBooking: (data) => axios.post(url('/journal'), data),
	updateBooking: (id, data) => axios.put(url(`/journal/${id}`), data),
	deleteBooking: (id) => axios.delete(url(`/journal/${id}`)),
	// Eine Seite einer Buchung auf ein anderes Konto umbuchen (aus dem Kontoauszug)
	updateBookingComment: (id, comment, updatedAt) => axios.put(url(`/journal/${id}/comment`), { comment, updatedAt: updatedAt || null }),
	reassignBooking: (id, fromAccountId, toAccountId, updatedAt) => axios.post(url(`/journal/${id}/reassign`), { fromAccountId, toAccountId, updatedAt: updatedAt || null }),

	// Auswertung
	balances: (period) => axios.get(url('/journal/balances'), { params: { period: period || undefined } }),

	// Berichte / Kostenstellen
	costCenterReport: (period) => axios.get(url('/report/costcenters'), { params: { period: period || undefined } }),
	renameCostCenter: (code, name) => axios.put(url('/report/costcenters'), { code, name }),

	// Kostenstellen pflegen (frei definierbar)
	listCostCenters: () => axios.get(url('/costcenters')),
	createCostCenter: (code, name) => axios.post(url('/costcenters'), { code, name }),
	updateCostCenter: (id, code, name) => axios.put(url(`/costcenters/${id}`), { code, name }),
	deleteCostCenter: (id) => axios.delete(url(`/costcenters/${id}`)),
	assignCostCenter: (accountIds, costCenterId) => axios.post(url('/costcenters/assign'), { accountIds, costCenterId: costCenterId || 0 }),

	// Kostenstellen an der Buchungszeile (Issue #7) - die Routen darueber heissen
	// historisch 'costcenters', meinen aber die Auswertungsgruppen.
	bookingCostCenters: () => axios.get(url('/booking-cost-centers')),
	// data: { code, name, dimensionId? } - ohne dimensionId landet der Wert in der Standarddimension.
	createBookingCostCenter: (data) => axios.post(url('/booking-cost-centers'), data),
	updateBookingCostCenter: (id, data) => axios.put(url(`/booking-cost-centers/${id}`), data),
	deleteBookingCostCenter: (id) => axios.delete(url(`/booking-cost-centers/${id}`)),
	// `dimension`: ID der Dimension, auf die sich Bericht/Budget beziehen; ohne = Standarddimension.
	costCenterAllocationReport: (period, dimension) => axios.get(url('/report/cost-center-allocations'), { params: { period: period || undefined, dimension: dimension || undefined } }),
	// Budget je Kostenstelle (Issue #335): Planwerte eines Geschäftsjahres, Beträge beim Setzen in Euro.
	costCenterBudgets: (period, dimension) => axios.get(url('/cost-center-budgets'), { params: { period, dimension: dimension || undefined } }),

	// Dimensionen der Buchungszeile (Issue #354): Kostenstellen, Kostenträger, ...
	dimensions: () => axios.get(url('/dimensions')),
	createDimension: ({ name, singular }) => axios.post(url('/dimensions'), { name, singular }),
	/**
	 * Achtung: `active` immer mitsenden - fehlt es, setzt der Server die
	 * Dimension auf aktiv (Standardwert true) und reaktiviert damit still eine
	 * deaktivierte.
	 */
	updateDimension: (id, { name, singular, active, sortOrder }) => axios.put(url(`/dimensions/${id}`), { name, singular, active, sortOrder }),
	deleteDimension: (id) => axios.delete(url(`/dimensions/${id}`)),
	setCostCenterBudget: ({ period, costCenterId, income, expense }) => axios.put(url('/cost-center-budgets'), { period, costCenterId, income, expense }),
	sphereReport: (period) => axios.get(url('/report/spheres'), { params: { period: period || undefined } }),
	bulkSphere: (accountIds, sphere) => axios.post(url('/accounts/sphere-bulk'), { accountIds, sphere }),
	multiyearTrend: () => axios.get(url('/report/multiyear-trend')),
	reserveReport: () => axios.get(url('/report/reserves')),

	// Gliederungsbericht: Vorlagen und Auswertung
	reportTemplates: () => axios.get(url('/report-templates')),
	createReportTemplate: (name, definition) => axios.post(url('/report-templates'), { name, definition }),
	addStandardReportTemplates: () => axios.post(url('/report-templates/standard')),
	updateReportTemplate: (id, name, definition) => axios.put(url(`/report-templates/${encodeURIComponent(id)}`), { name, definition }),
	deleteReportTemplate: (id) => axios.delete(url(`/report-templates/${encodeURIComponent(id)}`)),
	// source (#381): ID eines Dimensionswerts – das Ist kommt dann aus dessen Zuordnungen (nur Zahl, sonst ohne)
	structuredReport: (template, period, source) => axios.get(url('/report/structured'), { params: { template, period: period || undefined, source: Number.isInteger(source) ? source : undefined } }),
	// asOf: 'YYYY-MM', 'current' oder null (Vorgabe des Servers)
	visualReport: (template, period, asOf) => axios.get(url('/report/structured/visual'), { params: { template, period: period || undefined, asOf: asOf || undefined } }),

	// Finanzplan / Budget
	// compare: null = Periode davor (Vorgabe des Servers), 0 = kein Vergleich, sonst Perioden-ID
	// source (#381): ID eines Dimensionswerts – das Ist kommt dann aus dessen
	// Zuordnungen über alle Buchungszeiträume. Nur mitschicken, wenn gewählt:
	// der Server liest jedes vorhandene `source` als Wert-ID.
	budget: (period, compare = null, basis = 'actual', source = null) => axios.get(url('/budget'), { params: { period: period || undefined, compare: compare ?? undefined, basis, source: source || undefined } }),
	// Die Buchungszeilen hinter „Nicht zugeordnet“ (#381)
	budgetUnallocated: (period, source) => axios.get(url('/budget/unallocated'), { params: { period: period || undefined, source } }),
	setBudget: (accountId, period, amount, note = '') => axios.post(url('/budget'), { accountId, period, amount, note }),

	// Finanzplan-Stände (Snapshots)
	budgetSnapshots: (period) => axios.get(url('/budget/snapshots'), { params: { period: period || undefined } }),
	createBudgetSnapshot: (period, label) => axios.post(url('/budget/snapshots'), { period, label }),
	budgetSnapshot: (id) => axios.get(url(`/budget/snapshots/${id}`)),
	deleteBudgetSnapshot: (id) => axios.delete(url(`/budget/snapshots/${id}`)),

	// Regeln
	listRules: () => axios.get(url('/rules')),
	createRule: (data) => axios.post(url('/rules'), data),
	updateRule: (id, data) => axios.put(url(`/rules/${id}`), data),
	deleteRule: (id) => axios.delete(url(`/rules/${id}`)),

	// Rechnungen (Epic #168)
	invoices: (params) => axios.get(url('/invoices'), { params }),
	invoiceMeta: () => axios.get(url('/invoices/meta')),
	invoiceSuggestions: () => axios.get(url('/invoices/suggestions')),
	invoice: (id) => axios.get(url(`/invoices/${id}`)),
	createInvoice: (data) => axios.post(url('/invoices'), data),
	updateInvoice: (id, data) => axios.put(url(`/invoices/${id}`), data),
	deleteInvoice: (id) => axios.delete(url(`/invoices/${id}`)),
	duplicateInvoice: (id) => axios.post(url(`/invoices/${id}/duplicate`)),
	issueInvoice: (id, issueDate) => axios.post(url(`/invoices/${id}/issue`), { issueDate: issueDate || null }),
	cancelInvoice: (id, reason) => axios.post(url(`/invoices/${id}/cancel`), { reason }),
	payInvoice: (id, bankTxId) => axios.post(url(`/invoices/${id}/payments`), { bankTxId }),
	payInvoiceManually: (id, data) => axios.post(url(`/invoices/${id}/payments/manual`), data),
	payInvoiceFromInvoice: (id, data) => axios.post(url(`/invoices/${id}/payments/transfer`), data),
	revertInvoicePayment: (id, paymentId) => axios.delete(url(`/invoices/${id}/payments/${paymentId}`)),
	invoiceMailDefaults: (id) => axios.get(url(`/invoices/${id}/mail-defaults`)),
	sendInvoice: (id, data) => axios.post(url(`/invoices/${id}/send`), data),
	// Testversand an die eigene Adresse (#216); die Adresse bestimmt der Server.
	sendInvoiceTest: (id, data) => axios.post(url(`/invoices/${id}/send-test`), data),
	createInvoiceEInvoice: (id, format) => axios.post(url(`/invoices/${id}/e-invoice`), { format }),
	invoicePdfUrl: (id, download = false) => url(`/invoices/${id}/pdf`) + (download ? '?download=1' : ''),
	invoiceDocumentUrl: (id, documentId) => url(`/invoices/${id}/documents/${documentId}`),
	invoiceDunningDefaults: (id, level) => axios.get(url(`/invoices/${id}/dunning-defaults`), { params: level ? { level } : {} }),
	dunInvoice: (id, data) => axios.post(url(`/invoices/${id}/dunning`), data),
	dunInvoiceTest: (id, data) => axios.post(url(`/invoices/${id}/dunning-test`), data),
	// Sammelrechnungen aus einer Tabelle (#243): formData mit `file`, `name` und den Vorgaben
	invoiceBatches: () => axios.get(url('/invoice-batches')),
	previewInvoiceBatch: (formData) => axios.post(url('/invoice-batches/preview'), formData),
	createInvoiceBatch: (formData) => axios.post(url('/invoice-batches'), formData),
	renameInvoiceBatch: (id, name) => axios.put(url(`/invoice-batches/${id}`), { name }),
	deleteInvoiceBatch: (id) => axios.delete(url(`/invoice-batches/${id}`)),
	invoiceTemplates: () => axios.get(url('/invoice-templates')),
	createInvoiceTemplate: (data) => axios.post(url('/invoice-templates'), data),
	updateInvoiceTemplate: (id, data) => axios.put(url(`/invoice-templates/${id}`), data),
	deleteInvoiceTemplate: (id) => axios.delete(url(`/invoice-templates/${id}`)),
	invoicePlans: () => axios.get(url('/invoice-plans')),
	createInvoicePlan: (data) => axios.post(url('/invoice-plans'), data),
	updateInvoicePlan: (id, data) => axios.put(url(`/invoice-plans/${id}`), data),
	setInvoicePlanActive: (id, active) => axios.post(url(`/invoice-plans/${id}/active`), { active }),
	deleteInvoicePlan: (id) => axios.delete(url(`/invoice-plans/${id}`)),
	runDueInvoicePlans: () => axios.post(url('/invoice-plans/run-due')),
	invoiceNumberRanges: () => axios.get(url('/invoice-number-ranges')),
	saveInvoiceNumberRange: (kind, data) => axios.put(url(`/invoice-number-ranges/${kind}`), data),
	debtors: (q) => axios.get(url('/debtors'), { params: { q: q || undefined } }),
	debtor: (id) => axios.get(url(`/debtors/${id}`)),
	createDebtor: (data) => axios.post(url('/debtors'), data),
	updateDebtor: (id, data) => axios.put(url(`/debtors/${id}`), data),
	deleteDebtor: (id) => axios.delete(url(`/debtors/${id}`)),
	debtorFromMember: (memberId) => axios.post(url(`/debtors/from-member/${memberId}`)),

	// Offene Posten
	listOpenItems: (status) => axios.get(url('/open-items'), { params: status ? { status } : {} }),
	getOpenItemCounts: () => axios.get(url('/open-items/counts')),
	createOpenItem: (data) => axios.post(url('/open-items'), data),
	markOpenItemPaid: (id, journalId) => axios.post(url(`/open-items/${id}/pay`), { journalId: journalId || undefined }),
	cancelOpenItem: (id) => axios.post(url(`/open-items/${id}/cancel`)),
	reopenOpenItem: (id) => axios.post(url(`/open-items/${id}/reopen`)),
	deleteOpenItem: (id) => axios.delete(url(`/open-items/${id}`)),

	// Zusatzfelder (#320): data = { name, type, options: [{ id?, label }], showInList }
	listMemberDocuments: (memberId) => axios.get(url(`/members/${memberId}/documents`)),
	uploadMemberDocument: (memberId, formData) => axios.post(url(`/members/${memberId}/documents`), formData),
	memberDocumentUrl: (id) => generateUrl(base + `/member-documents/${id}/view`),
	deleteMemberDocument: (id) => axios.delete(url(`/member-documents/${id}`)),
	listMemberFields: ({ usage = false } = {}) => axios.get(url('/member-fields'), { params: usage ? { usage: 1 } : {} }),
	createMemberField: (data) => axios.post(url('/member-fields'), data),
	updateMemberField: (id, data) => axios.put(url(`/member-fields/${id}`), data),
	reorderMemberFields: (ids) => axios.post(url('/member-fields/order'), { ids }),
	deleteMemberField: (id) => axios.delete(url(`/member-fields/${id}`)),

	// Mitglieder-Stammdaten (Spec §2.2, docs/specs/beitraege-sepa-modul-spec.md)
	listMembers: () => axios.get(url('/members')),
	getMember: (id) => axios.get(url(`/members/${id}`)),
	createMember: (data) => axios.post(url('/members'), data),
	updateMember: (id, data) => axios.put(url(`/members/${id}`), data),
	deleteMember: (id) => axios.delete(url(`/members/${id}`)),
	leaveMember: (id, leftAt) => axios.post(url(`/members/${id}/leave`), { leftAt }),
	reactivateMember: (id) => axios.post(url(`/members/${id}/reactivate`)),
	memberLinkSuggestions: (id) => axios.get(url(`/members/${id}/link-suggestions`)),
	allMemberLinkSuggestions: () => axios.get(url('/member-link-suggestions')),
	linkMember: (id, ncUserId) => axios.post(url(`/members/${id}/link`), { ncUserId }),
	unlinkMember: (id) => axios.post(url(`/members/${id}/unlink`)),
	resendMemberLinkConfirmation: (id) => axios.post(url(`/members/${id}/link/resend`)),
	// Bittet das Mitglied per Mail, sein SEPA-Mandat in „Mein Bereich" selbst einzurichten.
	requestMandateByMail: (id) => axios.post(url(`/members/${id}/mandate-request`)),
	// Nextcloud-Konto anlegen (Auswahlen und Rechte; das Konto selbst legt lib/nextcloudAccount.js über OCS an)
	// und die Willkommens-Mail an die Mailadresse der Akte (Vorlage in den Einstellungen).
	nextcloudAccountOptions: () => axios.get(url('/nextcloud-account/options')),
	welcomeMailTemplate: () => axios.get(url('/welcome-mail/template')),
	saveWelcomeMailTemplate: (data) => axios.put(url('/welcome-mail/template'), data),
	sendWelcomeMail: (memberId, data = {}) => axios.post(url(`/members/${memberId}/welcome-mail`), data),

	// DSGVO-Anonymisierung (Issue #78, Spec §3.8): Reife-Anzeige + manuelle,
	// irreversible Bestätigung je Mitglied.
	memberAnonymizationStatus: (id) => axios.get(url(`/members/${id}/anonymization`)),
	anonymizeMember: (id) => axios.post(url(`/members/${id}/anonymize`)),

	// Aufgaben/Störfälle
	listTasks: () => axios.get(url('/tasks')),

	// SEPA-Mandate, voller Lifecycle (Issue #66/#67); genutzt vom
	// Aufnahme-Assistenten (MemberPage.vue, Issue #69), für die Zeilen der
	// Mitgliederliste (MembersList.vue) und die Mandat-Verwaltung in der Akte.
	listMandates: () => axios.get(url('/mandates')),
	createMandate: (data) => axios.post(url('/mandates'), data),
	activateMandate: (id, signedAt) => axios.post(url(`/mandates/${id}/activate`), signedAt ? { signedAt } : {}),
	createMandateElectronic: (data) => axios.post(url('/mandates/electronic'), data),
	sendMandateActivationLink: (id) => axios.post(url(`/mandates/${id}/send-activation-link`)),
	sendMandateReconfirmationLink: (id) => axios.post(url(`/mandates/${id}/send-reconfirmation-link`)),

	// Mandat-Verwaltung in der Mitglieder-Akte (Issue #100, MandatePanel.vue):
	// gesamte Historie eines Mitglieds, Einzelansicht mit Ereignishistorie/
	// Amendments/Link-Status und die Schreibaktionen des Lifecycles.
	mandatesByMember: (memberId) => axios.get(url(`/mandates/by-member/${memberId}`)),
	getMandate: (id) => axios.get(url(`/mandates/${id}`)),
	suspendMandate: (id, note) => axios.post(url(`/mandates/${id}/suspend`), { note }),
	resumeMandate: (id, note) => axios.post(url(`/mandates/${id}/resume`), { note }),
	revokeMandate: (id) => axios.post(url(`/mandates/${id}/revoke`)),
	amendMandateBankDetails: (id, iban, bic) => axios.post(url(`/mandates/${id}/amend-bank-details`), { iban, bic: bic || null }),
	correctMandateAccountHolder: (id, accountHolder) => axios.post(url(`/mandates/${id}/correct-name`), { accountHolder }),
	replaceMandate: (id, data) => axios.post(url(`/mandates/${id}/replace`), data),
	// Issue #118: Entwurf korrigieren (ohne Amendment) bzw. mit Pflicht-Notiz verwerfen
	correctMandateDraft: (id, data) => axios.post(url(`/mandates/${id}/correct-draft`), data),
	discardMandateDraft: (id, note) => axios.post(url(`/mandates/${id}/discard-draft`), { note }),
	reopenMandateAmendment: (amendmentId) => axios.post(url(`/mandates/amendments/${amendmentId}/reopen`)),
	uploadMandateDocument: (id, formData) => axios.post(url(`/mandates/${id}/document`), formData),
	// Nachweis-Download und druckfertiges Formular: Browser-Navigation, kein Axios
	mandateDocumentUrl: (id) => generateUrl(base + `/mandates/${id}/document`),
	mandateFormUrl: (id) => generateUrl(base + `/mandates/${id}/form`),

	// Vorlage der Vorabinfo vor dem Lastschrifteinzug (#405)
	preNotificationTemplate: () => axios.get(url('/prenotification/template')),
	savePreNotificationTemplate: (data) => axios.put(url('/prenotification/template'), data),

	// Rechnungseingang per E-Mail (#402)
	mailInbox: () => axios.get(url('/mail-inbox')),
	saveMailInbox: (data) => axios.put(url('/mail-inbox'), data),
	fetchMailInbox: () => axios.post(url('/mail-inbox/fetch')),

	// Regelmäßige Spenden (#406)
	listDonationPlans: () => axios.get(url('/donation-plans')),
	createDonationPlan: (data) => axios.post(url('/donation-plans'), data),
	previewDonationPlan: (data) => axios.post(url('/donation-plans/preview'), data),
	updateDonationPlan: (id, data) => axios.put(url(`/donation-plans/${id}`), data),
	endDonationPlan: (id, validTo) => axios.post(url(`/donation-plans/${id}/end`), { validTo }),

	// Beitragsgruppen (Issue #68)
	listContributionGroups: () => axios.get(url('/contribution-groups')),
	createContributionGroup: (data) => axios.post(url('/contribution-groups'), data),
	updateContributionGroup: (id, data) => axios.put(url(`/contribution-groups/${id}`), data),
	deleteContributionGroup: (id) => axios.delete(url(`/contribution-groups/${id}`)),
	// `amount` ist { newMinMonthlyAmount } oder – bei Gruppen mit Jahresbetrag (Issue #270) – { newMinAnnualAmount }
	previewMinAmountIncrease: (id, amount) => axios.get(url(`/contribution-groups/${id}/min-amount-preview`), { params: amount }),
	applyMinAmountIncrease: (id, amount) => axios.post(url(`/contribution-groups/${id}/min-amount-increase`), amount),

	// Zuweisungen (Issue #68)
	listAssignments: (memberId) => axios.get(url('/assignments'), { params: memberId ? { memberId } : {} }),
	createAssignment: (data) => axios.post(url('/assignments'), data),
	previewNewAssignment: (data) => axios.post(url('/assignments/preview'), data),
	previewAssignmentChange: (id, data) => axios.post(url(`/assignments/${id}/preview-change`), data),
	updateAssignment: (id, data) => axios.put(url(`/assignments/${id}`), data),
	setAssignmentMinAmountOverride: (id, data) => axios.post(url(`/assignments/${id}/min-amount-override`), data),
	endAssignment: (id, validTo) => axios.post(url(`/assignments/${id}/end`), { validTo }),
	// Beitragspausen: endMonth ist der letzte Monat ohne Beitrag, null = offen
	listMemberPauses: () => axios.get(url('/member-pauses')),
	createMemberPause: (data) => axios.post(url('/member-pauses'), data),
	updateMemberPause: (id, data) => axios.put(url(`/member-pauses/${id}`), data),
	deleteMemberPause: (id) => axios.delete(url(`/member-pauses/${id}`)),
	// Ermäßigte Beiträge und ihre Nachweise
	listReductions: () => axios.get(url('/reductions')),
	uploadReductionProof: (assignmentId, formData) => axios.post(url(`/reductions/${assignmentId}/proof`), formData),
	reductionProofUrl: (id) => generateUrl(base + `/reduction-proofs/${id}/view`),
	approveReductionProof: (id, data) => axios.post(url(`/reduction-proofs/${id}/approve`), data),
	rejectReductionProof: (id, data) => axios.post(url(`/reduction-proofs/${id}/reject`), data),
	assignmentEvents: (id) => axios.get(url(`/assignments/${id}/events`)),

	// Forderungen inkl. manueller Einzelforderung (Issue #68)
	listClaims: () => axios.get(url('/claims')),
	createClaim: (data) => axios.post(url('/claims'), data),
	settleClaim: (id, settlementType, note) => axios.post(url(`/claims/${id}/settle`), { settlementType, note: note || undefined }),
	// Vermerk „Der Verein hat selbst über den Einzug informiert“ (#405)
	markClaimPrenotified: (id) => axios.post(url(`/claims/${id}/prenotified`)),
	cancelClaim: (id, reason) => axios.post(url(`/claims/${id}/cancel`), { reason }),
	deferClaim: (id, deferredUntil, reason) => axios.post(url(`/claims/${id}/defer`), { deferredUntil, reason }),
	undeferClaim: (id) => axios.post(url(`/claims/${id}/undefer`)),
	// Forderungsübersicht des Einzug-Unterreiters (Issue #104): Zustand, Mahnstand, Einzug, Rücklastschrift, Störfälle
	claimOverview: () => axios.get(url('/claims/overview')),

	// Terminplan & Einzugszyklus-Einstellungen (Issue #70)
	loadDueDateSchedule: () => axios.get(url('/due-date-schedule')),
	// Entwurf eines Turnus ({ defaultOffsetDays, overrides, year }): Termine je Periode und Verstöße, nichts gespeichert
	previewDueDateSchedule: (intervalMonths, draft) => axios.post(url(`/due-date-schedule/${intervalMonths}/preview`), draft),
	// Standard-Einzugstag und Überschreibungen eines Turnus in einem Schritt
	saveDueDateSchedule: (intervalMonths, draft) => axios.put(url(`/due-date-schedule/${intervalMonths}`), draft),
	setDueDateScheduleLeadDays: (data) => axios.post(url('/due-date-schedule/lead-days'), data),

	// Einstellungen des Beitrags-/SEPA-Moduls (Issue #101, ab Verwalter):
	// Freigabe-Vorlauf + XML-Ablage, Konten der Rücklastschrift-Verbuchung
	getDebitBatchSettings: () => axios.get(url('/debit-batches/settings')),
	saveDebitBatchSettings: (data) => axios.post(url('/debit-batches/settings'), data),
	getSepaImportSettings: () => axios.get(url('/sepa-import/settings')),
	saveSepaImportSettings: (data) => axios.post(url('/sepa-import/settings'), data),

	// Mandats-Rechtstext (Issue #101, Spec §3.11): Pflichtblock + Rahmen getrennt, neue Fassung, Verlauf
	getMandateLegalText: () => axios.get(url('/mandate-legal-text')),
	getMandateLegalTextHistory: () => axios.get(url('/mandate-legal-text/history')),
	saveMandateLegalText: (rahmen) => axios.post(url('/mandate-legal-text'), { rahmen }),
	// Erneute Bestätigung nach einer neuen Fassung: Stand und Versand der Links (höchstens 25 Mandate je Aufruf)
	getMandateReconfirmation: () => axios.get(url('/mandate-legal-text/reconfirmation')),
	sendMandateReconfirmation: (mandateIds) => axios.post(url('/mandate-legal-text/reconfirmation/send'), { mandateIds }),

	// Einzug-Unterreiter, lesend ab Revisor (Issue #102): Zeitstrahl, Vorschau
	// (Geisterkarte, vor der Freigabe existiert kein Lauf) und Läufe.
	debitTimeline: (year) => axios.get(url('/debit-batches/timeline'), { params: year ? { year } : {} }),
	debitPreview: (dueDate) => axios.get(url('/debit-batches/preview'), { params: { dueDate } }),
	listDebitBatches: () => axios.get(url('/debit-batches')),
	getDebitBatch: (id) => axios.get(url(`/debit-batches/${id}`)),

	// Freigabe, Einreichung, Verwerfen und Terminverschiebung (Issue #103, ab Buchhalter).
	// Der XML-Download ist ein per Link geöffneter GET (Browser-Navigation, kein Axios);
	// der Endpunkt trägt dafür #[NoCSRFRequired].
	releaseDebitBatch: (dueDate) => axios.post(url('/debit-batches'), { dueDate }),
	submitDebitBatch: (id, acknowledgeNonCollectible = false) => axios.post(url(`/debit-batches/${id}/submit`), { acknowledgeNonCollectible }),
	discardDebitBatch: (id, reason) => axios.post(url(`/debit-batches/${id}/discard`), { reason }),
	rescheduleDebitBatch: (id, dueDate) => axios.post(url(`/debit-batches/${id}/reschedule`), { dueDate }),
	debitBatchXmlUrl: (id) => generateUrl(base + `/debit-batches/${id}/xml`),

	// Bankabgleich im Einzug-Unterreiter (Issue #105): Arbeitsliste und Vorschau lesend ab Revisor,
	// Urteile (zuordnen, ablehnen, nicht zuordenbar), Verbuchen und Zahlungseingang ab Buchhalter.
	bankReconciliation: () => axios.get(url('/bank-reconciliation')),
	bankReconciliationPreview: (bankTxId) => axios.get(url(`/bank-reconciliation/${bankTxId}/preview`)),
	assignSepaDetail: (detailId, debitItemId) => axios.post(url(`/sepa-import/details/${detailId}/assign`), { debitItemId }),
	rejectSepaDetail: (detailId) => axios.post(url(`/sepa-import/details/${detailId}/reject`)),
	markSepaDetailUnmatched: (detailId) => axios.post(url(`/sepa-import/details/${detailId}/unmatched`)),
	settleSepaImport: (bankTxId) => axios.post(url(`/sepa-import/${bankTxId}/settle`)),
	confirmIncomingPayment: (bankTxId, openItemId) => axios.post(url(`/sepa-import/${bankTxId}/incoming-payment-suggestions/${openItemId}`)),
	rejectIncomingPayment: (bankTxId, openItemId) => axios.post(url(`/bank-reconciliation/${bankTxId}/incoming-payment-suggestions/${openItemId}/reject`)),

	// Massenanlage aus einer CSV-Liste: erst pruefen, dann anlegen
	previewMemberImport: (csv) => axios.post(url('/sepa/members/import/preview'), { csv }),
	runMemberImport: (csv, mandatesConfirmed) => axios.post(url('/sepa/members/import'), { csv, mandatesConfirmed }),

	// Self-Service ("Mein Beitrag"): eigene Stammdaten, Zugang ausschließlich
	// über die Kontoverknüpfung (siehe PermissionMiddleware/SelfController).
	selfMe: () => axios.get(url('/self/me')),
	selfUpdateMe: (data) => axios.put(url('/self/me'), data),

	// Self-Service Beitrag-Aktionen (Issue #76): Betrag/Turnus, bewusst ohne
	// groupId - Beitragsgruppe wechseln ist im Self-Service nicht erlaubt.
	selfAssignments: () => axios.get(url('/self/assignments')),
	selfPreviewAssignment: (id, data) => axios.post(url(`/self/assignments/${id}/preview`), data),
	selfUploadReductionProof: (id, formData) => axios.post(url(`/self/assignments/${id}/reduction-proof`), formData),
	selfUpdateAssignment: (id, data) => axios.put(url(`/self/assignments/${id}`), data),

	// Self-Service-Mandats-Aktionskatalog (Issue #75, Spec §3.4): keiner
	// dieser Aufrufe nimmt eine Mandats-ID entgegen - der Server löst das
	// eigene, einzige lebende Mandat selbst auf (siehe SelfServiceMandateService).
	selfMandateLegalText: () => axios.get(url('/self/mandate/legal-text')),
	selfGrantMandate: (data) => axios.post(url('/self/mandate'), data),
	selfConfirmMandate: () => axios.post(url('/self/mandate/confirm')),
	selfReconfirmMandate: () => axios.post(url('/self/mandate/reconfirm')),
	selfRequestMandateActivationLink: () => axios.post(url('/self/mandate/request-link')),
	selfChangeMandateIban: (data) => axios.post(url('/self/mandate/iban'), data),
	selfReplaceMandate: (data) => axios.post(url('/self/mandate/replace'), data),
	selfRevokeMandate: () => axios.post(url('/self/mandate/revoke')),
	selfDiscardMandateDraft: () => axios.post(url('/self/mandate/discard-draft')),

	// Eigene Rücklastschriften im Klartext (Issue #122, Spec §3.4 Pflicht-UI):
	// ohne Parameter - der Server liefert nur die des eigenen Mitglieds, nie
	// einen Rückgabecode (siehe SelfReturnedDebitService).
	selfReturnedDebits: () => axios.get(url('/self/returned-debits')),

	// Beitragsbestätigung (Issue #77, Spec §3.7): informelle Live-Ansicht -
	// die Jahresliste ist ein normaler Axios-Aufruf, die eigentliche Seite
	// wird per Browser-Navigation geöffnet (druckfertiges HTML, kein Axios).
	selfCertificateYears: () => axios.get(url('/self/certificate/years')),
	selfCertificateUrl: (year) => generateUrl(base + '/self/certificate') + (year ? `?year=${year}` : ''),
	selfCertificatePdfUrl: (year) => generateUrl(base + '/self/certificate/pdf') + (year ? `?year=${year}` : ''),

	// Eigene Zuwendungsbestätigungen (Issue #10): Liste und PDF; die ID prüft der Server.
	selfDonationReceipts: () => axios.get(url('/self/donation-receipts')),
	selfDonationReceiptPdfUrl: (id) => generateUrl(base + `/self/donation-receipts/${id}/pdf`),

	// "Datenübersicht" (Issue #78, Spec §3.8): Art.-15-DSGVO-Auskunft als
	// druckfertige Live-Ansicht, hier unter "Meine Daten".
	selfDataOverviewUrl: () => generateUrl(base + '/self/data-overview'),

	// Export (CSV-Download – Browser-Navigation, kein Axios)
	exportJournalUrl: (period) => generateUrl(base + '/export/journal') + (period ? `?period=${period}` : ''),
	// Gefilterte Buchungsliste: nur die angezeigten Buchungen. Die Filter
	// arbeiten im Browser, also gehen die IDs mit – per POST, für eine URL
	// wäre die Liste zu lang.
	exportJournalSelection: (period, ids) => axios.post(url('/export/journal'), { period: period ?? null, ids: ids.join(',') }, { responseType: 'blob' }),
	exportCostCenterAllocationsUrl: (period, dimension) => generateUrl(base + '/export/cost-center-allocations') + queryString({ period, dimension }),
	exportCostCenterAllocationsCsvUrl: (period, dimension) => generateUrl(base + '/export/cost-center-allocations-csv') + queryString({ period, dimension }),
	// Kontenblatt: Zeitraum und "inkl. Unterkonten" wie im Kontoauszug.
	accountStatementCsvUrl: (id, period, includeChildren) => generateUrl(base + `/export/account/${id}`) + `?includeChildren=${includeChildren ? 1 : 0}` + (period ? `&period=${period}` : ''),
	accountStatementPrintUrl: (id, period, includeChildren) => generateUrl(base + `/export/account/${id}/print`) + `?includeChildren=${includeChildren ? 1 : 0}` + (period ? `&period=${period}` : ''),
	exportBalancesUrl: (period) => generateUrl(base + '/export/balances') + (period ? `?period=${period}` : ''),
	exportReportUrl: (period) => generateUrl(base + '/export/report') + (period ? `?period=${period}` : ''),
	// source (#381) nur, wenn ein Dimensionswert gewählt ist – ohne bleibt die URL wie bisher.
	exportBudgetUrl: (period, compare = 0, basis = 'actual', source = null) => generateUrl(base + '/export/budget') + `?compare=${compare}&basis=${basis}` + (period ? `&period=${period}` : '') + (source ? `&source=${source}` : ''),
	exportFinanzplanUrl: (period, depth = 'plan', compare = 0, basis = 'actual', source = null) => generateUrl(base + '/export/finanzplan') + `?depth=${encodeURIComponent(depth)}&compare=${compare}&basis=${basis}` + (period ? `&period=${period}` : '') + (source ? `&source=${source}` : ''),
	exportBudgetUnallocatedUrl: (period, source) => generateUrl(base + '/export/budget-unallocated') + queryString({ period, source }),
	exportMultiyearUrl: () => generateUrl(base + '/export/multiyear'),
	gliederungsberichtUrl: (template, period, source) => generateUrl(base + '/export/gliederungsbericht') + `?template=${encodeURIComponent(template)}` + (period ? `&period=${period}` : '') + (Number.isInteger(source) ? `&source=${source}` : ''),
	gliederungsberichtPdfUrl: (template, period, source) => generateUrl(base + '/export/gliederungsbericht/pdf') + `?template=${encodeURIComponent(template)}` + (period ? `&period=${period}` : '') + (Number.isInteger(source) ? `&source=${source}` : ''),
	gliederungsberichtCsvUrl: (template, period, source) => generateUrl(base + '/export/gliederungsbericht-csv') + `?template=${encodeURIComponent(template)}` + (period ? `&period=${period}` : '') + (Number.isInteger(source) ? `&source=${source}` : ''),
	// Visuelle Ansicht (Plan gegen Ist): Stand `YYYY-MM`/`current` (leer = Vorgabe), Basis `year`/`time`.
	gliederungsberichtVisuellUrl: (template, period, asOf, basis = 'year') => generateUrl(base + '/export/gliederungsbericht-visuell') + `?template=${encodeURIComponent(template)}` + (period ? `&period=${period}` : '') + (asOf ? `&asOf=${encodeURIComponent(asOf)}` : '') + `&basis=${encodeURIComponent(basis)}`,
	gliederungsberichtVisuellPdfUrl: (template, period, asOf, basis = 'year') => generateUrl(base + '/export/gliederungsbericht-visuell/pdf') + `?template=${encodeURIComponent(template)}` + (period ? `&period=${period}` : '') + (asOf ? `&asOf=${encodeURIComponent(asOf)}` : '') + `&basis=${encodeURIComponent(basis)}`,
	kassenberichtUrl: (period) => generateUrl(base + '/export/kassenbericht') + (period ? `?period=${period}` : ''),
	// Derselbe Kassenbericht als PDF-Datei (Issue #364).
	kassenberichtPdfUrl: (period) => generateUrl(base + '/export/kassenbericht/pdf') + (period ? `?period=${period}` : ''),
	kurzberichtUrl: (since) => generateUrl(base + '/export/kurzbericht') + (since ? `?since=${since}` : ''),
	exportAttachmentsUrl: (period) => generateUrl(base + '/export/attachments') + (period ? `?period=${period}` : ''),

	// Beitragsbestätigung, Stellvertretung durch den Kassenwart über die
	// Admin-Akte (Issue #77, Spec §3.7) - dieselbe Live-Ansicht wie
	// selfCertificateUrl(), hier für ein beliebiges Mitglied.
	memberCertificateYears: (memberId) => axios.get(url(`/export/beitragsbescheinigung/${memberId}/years`)),
	memberCertificateUrl: (memberId, year) => generateUrl(base + `/export/beitragsbescheinigung/${memberId}`) + (year ? `?year=${year}` : ''),
	memberCertificatePdfUrl: (memberId, year) => generateUrl(base + `/export/beitragsbescheinigung/${memberId}/pdf`) + (year ? `?year=${year}` : ''),

	// Zuwendungsbestätigungen über Mitgliedsbeiträge (Issue #10).
	donationReceiptSettings: () => axios.get(url('/donation-receipts/settings')),
	saveDonationReceiptSettings: (data) => axios.put(url('/donation-receipts/settings'), data),
	memberDonationReceipts: (memberId) => axios.get(url(`/donation-receipts/member/${memberId}`)),
	issueDonationReceipt: (memberId, year) => axios.post(url('/donation-receipts'), { memberId, year }),
	issueDebtorDonationReceipt: (debtorId, year) => axios.post(url('/donation-receipts'), { debtorId, year }),
	// `openItemId` bei einer eingezogenen Spende (#406), sonst 0
	issueSingleDonationReceipt: (journalId, openItemId = 0) => axios.post(url('/donation-receipts/single'), { journalId, openItemId }),
	donations: (year) => axios.get(url('/donations'), { params: { year } }),
	assignDonation: (journalId, { memberId = 0, debtorId = 0, waiver = false }) => axios.put(url(`/donations/${journalId}`), { memberId, debtorId, waiver }),
	unassignDonation: (journalId) => axios.delete(url(`/donations/${journalId}`)),
	voidDonationReceipt: (id, reason) => axios.post(url(`/donation-receipts/${id}/void`), { reason }),
	donationReceiptPdfUrl: (id) => generateUrl(base + `/donation-receipts/${id}/pdf`),

	// "Datenübersicht" eines Mitglieds, Stellvertretung durch den Kassenwart
	// über die Admin-Akte (Issue #78, Spec §3.8).
	memberDataOverviewUrl: (memberId) => generateUrl(base + `/export/datenuebersicht/${memberId}`),

	// Hilfe (Handbuch als lesbare Seite, optional mit Kapitel-Anker; druckfertige Kassenprüfer-Kurzanleitung)
	handbuchUrl: (anchor) => generateUrl(base + '/help/handbuch') + (anchor ? `#${anchor}` : ''),
	pruefleitfadenUrl: () => generateUrl(base + '/help/pruefleitfaden'),

	// Was ist neu (Splash-Screen nach Updates)
	whatsNew: () => axios.get(url('/whatsnew')),
	dismissWhatsNew: (version) => axios.post(url('/whatsnew/seen'), { version }),

	// Belegablage
	// Zähler nur für Buchungen der gewählten Periode (ohne `period`: alle).
	attachmentCounts: (period) => axios.get(url('/attachments/counts'), { params: { period } }),
	listAttachments: (journalId) => axios.get(url(`/journal/${journalId}/attachments`)),
	uploadAttachment: (journalId, formData) => axios.post(url(`/journal/${journalId}/attachments`), formData),
	deleteAttachment: (id) => axios.delete(url(`/attachments/${id}`)),
	attachmentViewUrl: (id) => generateUrl(base + `/attachments/${id}/view`),
	attachmentDownloadUrl: (id) => generateUrl(base + `/attachments/${id}/download`),
	// Wächter-Ordner für Belege
	attachmentInbox: () => axios.get(url('/attachments/inbox')),
	attachmentInboxSummary: () => axios.get(url('/attachments/inbox/summary')),
	attachmentInboxViewUrl: (fileId) => generateUrl(base + `/attachments/inbox/${fileId}/view`),
	// Inhalt einer Datei als Bytes (Belegvorschau prüft PDFs vor der Anzeige);
	// viewUrl ist eine fertige Adresse, z. B. aus attachmentInboxViewUrl.
	receiptContent: (viewUrl) => axios.get(viewUrl, { responseType: 'arraybuffer' }),
	attachmentInboxMove: (fileIds, target) => axios.post(url('/attachments/inbox/move'), { fileIds, target }),
	attachmentInboxDuplicates: () => axios.get(url('/attachments/inbox/duplicates')),
	// Buchungsvorschlag aus einem Beleg im Wächter-Ordner (Belegvorbelegung)
	attachmentInboxProposal: (fileId) => axios.post(url(`/attachments/inbox/${fileId}/proposal`)),
	linkAttachment: (journalId, fileId) => axios.post(url(`/journal/${journalId}/attachments/link`), { fileId }),
	// Belegvorschläge (Wächter-Ordner): Formular, Buchungsliste, Sammelbestätigung
	receiptSuggest: (form) => axios.post(url('/attachments/suggest'), form),
	receiptSuggestions: (period) => axios.get(url('/attachments/suggestions'), { params: { period: period || undefined } }),
	linkSuggestedReceipts: (pairs) => axios.post(url('/attachments/link-suggested'), { pairs }),

	// KI-Kontovorschläge für offene Bankumsätze (#5)
	aiSuggestions: () => axios.get(url('/ai-suggestions')),
	requestAiSuggestions: (transactionIds) => axios.post(url('/ai-suggestions'), { transactionIds }),
	aiSuggestionSettings: () => axios.get(url('/ai-suggestions/settings')),
	saveAiSuggestionSettings: (data) => axios.put(url('/ai-suggestions/settings'), data),

	// Einstellungen (Belegablage)
	getSettings: (params) => axios.get(url('/settings'), { params }),
	saveSettings: (data) => axios.post(url('/settings'), data),
	listFolders: (user, path) => axios.get(url('/settings/folders'), { params: { user, path } }),

	// Corporate Design (Vereins-Logo für den Kurzbericht)
	logoUrl: () => generateUrl(base + '/settings/logo'),
	uploadLogo: (formData) => axios.post(url('/settings/logo'), formData),
	deleteLogo: () => axios.delete(url('/settings/logo')),

	// Auslagenerstattung (docs/specs/reimbursement-design.md). Mitglied: unter /self, ohne Rolle.
	selfReimbursements: () => axios.get(url('/self/reimbursements')),
	selfReimbursement: (id) => axios.get(url(`/self/reimbursements/${id}`)),
	selfSubmitReimbursement: (formData) => axios.post(url('/self/reimbursements'), formData),
	selfWithdrawReimbursement: (id) => axios.post(url(`/self/reimbursements/${id}/withdraw`)),
	selfAddReimbursementReceipt: (id, formData) => axios.post(url(`/self/reimbursements/${id}/receipts`), formData),
	selfRemoveReimbursementReceipt: (id, fileId) => axios.delete(url(`/self/reimbursements/${id}/receipts/${fileId}`)),
	selfReimbursementReceiptUrl: (id, fileId) => generateUrl(`${base}/self/reimbursements/${id}/receipts/${fileId}/view`),
	// Entwürfe (#356): nur für das Mitglied selbst.
	selfCreateReimbursementDraft: (formData) => axios.post(url('/self/reimbursement-drafts'), formData),
	selfUpdateReimbursementDraft: (id, formData) => axios.post(url(`/self/reimbursement-drafts/${id}`), formData),
	selfDeleteReimbursementDraft: (id) => axios.delete(url(`/self/reimbursement-drafts/${id}`)),
	selfSubmitReimbursementDraft: (id, formData) => axios.post(url(`/self/reimbursement-drafts/${id}/submit`), formData),
	selfReimbursementDraftFileUrl: (id, fileId) => generateUrl(`${base}/self/reimbursement-drafts/${id}/files/${fileId}/view`),
	// Rechnungen zur Zahlung durch den Verein (#498): freigeschaltete Konten, ohne Rolle.
	invoiceSubmissions: () => axios.get(url('/invoice-submissions')),
	invoiceSubmission: (id) => axios.get(url(`/invoice-submissions/${id}`)),
	submitInvoice: (formData) => axios.post(url('/invoice-submissions'), formData),
	withdrawInvoiceSubmission: (id) => axios.post(url(`/invoice-submissions/${id}/withdraw`)),
	addInvoiceSubmissionReceipt: (id, formData) => axios.post(url(`/invoice-submissions/${id}/receipts`), formData),
	invoiceSubmissionReceiptUrl: (id, fileId) => generateUrl(`${base}/invoice-submissions/${id}/receipts/${fileId}/view`),
	// Verwaltung (Buchungen -> Auslagen)
	reimbursements: () => axios.get(url('/reimbursements')),
	reimbursementsSummary: () => axios.get(url('/reimbursements/summary')),
	reimbursement: (id) => axios.get(url(`/reimbursements/${id}`)),
	// revision: der gesehene Stand; hat er sich geändert, lehnt der Server die Freigabe ab.
	approveReimbursement: (id, revision) => axios.post(url(`/reimbursements/${id}/approve`), { revision }),
	updateInvoiceDetails: (id, details) => axios.post(url(`/reimbursements/${id}/details`), details),
	invoiceSubmissionSettings: () => axios.get(url('/reimbursements/submission-settings')),
	saveInvoiceSubmissionSettings: (data) => axios.put(url('/reimbursements/submission-settings'), data),
	rejectReimbursement: (id, reason) => axios.post(url(`/reimbursements/${id}/reject`), { reason }),
	correctReimbursement: (id, amount, reason) => axios.post(url(`/reimbursements/${id}/correct`), { amount, reason }),
	reimbursementTransfer: (id) => axios.get(url(`/reimbursements/${id}/transfer`)),
	reimbursementNumberRange: () => axios.get(url('/reimbursements/number-range')),
	saveReimbursementNumberRange: (data) => axios.put(url('/reimbursements/number-range'), data),
	reimbursementSuggestions: () => axios.get(url('/reimbursements/suggestions')),
	markReimbursementTransferred: (id) => axios.post(url(`/reimbursements/${id}/transferred`)),
	unmarkReimbursementTransferred: (id) => axios.delete(url(`/reimbursements/${id}/transferred`)),
	revertReimbursementPayment: (id) => axios.post(url(`/reimbursements/${id}/revert-payment`)),
	// allocations (Verteilung auf Kostenstellen, Issue #333) geht nur mit, wenn angegeben.
	assignReimbursementTransaction: (id, bankTxId, contraAccountId, allocations) => axios.post(url(`/reimbursements/${id}/assign`), { bankTxId, contraAccountId, ...(allocations !== undefined ? { allocations } : {}) }),
	payReimbursement: (id, journalId, paidDate) => axios.post(url(`/reimbursements/${id}/pay`), { journalId, paidDate }),
	reimbursementReceiptUrl: (id, fileId) => generateUrl(`${base}/reimbursements/${id}/receipts/${fileId}/view`),

	// Berechtigungen
	me: () => axios.get(url('/permissions/me')),
	listPermissions: () => axios.get(url('/permissions')),
	listGroups: () => axios.get(url('/permissions/groups')),
	listUsers: () => axios.get(url('/permissions/users')),
	setPermission: (data) => axios.post(url('/permissions'), data),
	deletePermission: (id) => axios.delete(url(`/permissions/${id}`)),
}
