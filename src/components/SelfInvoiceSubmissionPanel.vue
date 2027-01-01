<template>
	<div class="vbh-selfservice">
		<NcLoadingIcon v-if="loading" :size="32" />
		<div v-else class="vbh-card">
			<div class="vbh-invsub-header">
				<h4>{{ t('Meine eingereichten Rechnungen') }}</h4>
				<NcButton v-if="canSubmit" variant="primary" @click="openSubmit">
					{{ t('Rechnung einreichen') }}
				</NcButton>
			</div>
			<p class="vbh-hint vbh-hint--info" role="note">
				{{ t('Hier reichen Sie Rechnungen ein, die der Verein bezahlen soll. Nach der Freigabe überweist der Verein direkt an den Rechnungssteller.') }}
			</p>
			<p v-if="!canSubmit" class="vbh-hint vbh-hint--warning" role="note">
				{{ t('Neue Rechnungen lassen sich derzeit nicht einreichen. Ihre bisherigen Einreichungen sehen Sie weiterhin.') }}
			</p>

			<template v-if="items.length">
				<p class="vbh-invsub-summary">
					{{ tRaw('{open} offen · {paid} bezahlt', { open: openCount, paid: paidCount }) }}
				</p>
				<div class="vbh-tablecard">
					<table class="vbh-table vbh-stack">
						<thead>
							<tr>
								<th class="nowrap">
									{{ t('Eingereicht') }}
								</th>
								<th>{{ t('Projekt') }}</th>
								<th class="num">
									{{ t('Betrag') }}
								</th>
								<th>{{ t('Status') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="item in items"
								:key="item.id"
								class="vbh-invsub-row"
								tabindex="0"
								@click="openDetail(item.id)"
								@keydown.enter="openDetail(item.id)">
								<td class="nowrap vbh-stack-eyebrow">
									{{ formatDate(item.submittedAt) }}
								</td>
								<td class="vbh-purpose vbh-stack-title">
									<span class="vbh-clamp"><span class="vbh-invsub-number">{{ item.number }}</span> {{ subject(item) }}</span>
									<span v-if="item.supplier" class="vbh-invsub-muted">{{ tRaw('an {name}', { name: item.supplier }) }}</span>
								</td>
								<td class="num strong">
									{{ amountText(item) }}
								</td>
								<td>
									<span class="vbh-invsub-status">
										<ReimbursementStatusTag :status="item.status" kind="invoice" />
										<span class="vbh-invsub-muted">{{ stateText(item) }}</span>
									</span>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</template>
			<NcEmptyContent
				v-else
				:name="t('Noch keine Rechnungen')"
				:description="t('Mit „Rechnung einreichen“ schicken Sie die erste an den Verein.')" />
		</div>

		<!-- Einreichen: Dokument und Projekt genügen -->
		<NcModal
			v-if="submitOpen"
			:show="submitOpen"
			labelId="vbh-modal-title-invoice-submit"
			size="normal"
			:closeOnClickOutside="false"
			@close="submitOpen = false"
			@update:show="submitOpen = $event">
			<div class="vbh-modal-inner vbh-invsub-dialog">
				<h2 id="vbh-modal-title-invoice-submit" class="vbh-modal-title">
					{{ t('Rechnung einreichen') }}
				</h2>
				<p class="vbh-hint vbh-hint--info" role="note">
					{{ t('Die Rechnung darf noch nicht bezahlt sein.') }}
					{{ showsExpenses
						? t('Haben Sie sie selbst bezahlt, reichen Sie sie unter „Auslagen“ ein.')
						: t('Haben Sie sie selbst bezahlt, wenden Sie sich bitte an den Vorstand.') }}
				</p>

				<form class="vbh-invsub-form" novalidate @submit.prevent="submit">
					<div class="vbh-invsub-field">
						<span class="vbh-invsub-label">{{ t('Dokumente') }}</span>
						<span class="vbh-invsub-help">{{ t('Die Rechnung und was dazugehört, zum Beispiel Vertrag oder Angebot.') }}</span>
						<ReimbursementReceiptPicker v-model="form.files" />
					</div>
					<label class="vbh-invsub-field">
						<span class="vbh-invsub-label">{{ t('Projekt') }}</span>
						<input
							ref="project"
							v-model="form.project"
							maxlength="255"
							:placeholder="t('z. B. Sommerkonzert, Saalmiete')">
					</label>
					<label v-if="costCenters.length" class="vbh-invsub-field">
						<span class="vbh-invsub-label">{{ t('Kostenstelle (freiwillig)') }}</span>
						<select v-model="form.costCenterId">
							<option value="">{{ t('– keine –') }}</option>
							<option v-for="c in costCenters" :key="c.id" :value="c.id">{{ c.code }} {{ c.name }}</option>
						</select>
					</label>

					<details class="vbh-invsub-more">
						<summary>{{ t('Weitere Angaben (freiwillig)') }}</summary>
						<p class="vbh-invsub-help">
							{{ t('Was Sie hier freilassen, übernimmt der Verein aus dem Dokument.') }}
						</p>
						<div class="vbh-invsub-form">
							<label class="vbh-invsub-field">
								<span class="vbh-invsub-label">{{ t('Bemerkung') }}</span>
								<input v-model="form.purpose" maxlength="500">
							</label>
							<div class="vbh-invsub-row2">
								<label class="vbh-invsub-field">
									<span class="vbh-invsub-label">{{ t('Betrag ({currency})', { currency: currencySymbol() }) }}</span>
									<AmountInput v-model="form.amount" />
								</label>
								<label class="vbh-invsub-field">
									<span class="vbh-invsub-label">{{ t('Fällig am') }}</span>
									<input v-model="form.dueDate" type="date">
								</label>
							</div>
							<div class="vbh-invsub-row2">
								<label class="vbh-invsub-field">
									<span class="vbh-invsub-label">{{ t('Rechnungssteller') }}</span>
									<input v-model="form.supplier" maxlength="255">
								</label>
								<label class="vbh-invsub-field">
									<span class="vbh-invsub-label">{{ t('Rechnungsdatum') }}</span>
									<input v-model="form.expenseDate" type="date" :max="today">
								</label>
							</div>
							<label class="vbh-invsub-field">
								<span class="vbh-invsub-label">{{ t('IBAN des Rechnungsstellers') }}</span>
								<input
									v-model="form.iban"
									autocomplete="off"
									spellcheck="false"
									@blur="form.iban = formatIban(form.iban)">
								<span v-if="ibanInvalid" class="vbh-invsub-help vbh-invsub-help--warn" role="alert">{{ t('Die Prüfziffer dieser IBAN stimmt nicht – bitte noch einmal prüfen.') }}</span>
							</label>
						</div>
					</details>
				</form>

				<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
					{{ error }}
				</p>
				<div class="vbh-modal-actions vbh-invsub-actions">
					<span v-if="missing.length" class="vbh-invsub-missing">{{ t('Noch nötig: {fields}', { fields: missing.join(', ') }) }}</span>
					<NcButton variant="tertiary" @click="submitOpen = false">
						{{ t('Abbrechen') }}
					</NcButton>
					<NcButton variant="primary" :disabled="busy || missing.length > 0 || ibanInvalid" @click="submit">
						{{ busy ? t('Wird eingereicht') : t('Einreichen') }}
					</NcButton>
				</div>
			</div>
		</NcModal>

		<!-- Einzelansicht -->
		<NcModal
			v-if="detail"
			:show="!!detail"
			labelId="vbh-modal-title-invoice-own"
			size="normal"
			@close="detail = null"
			@update:show="detail = $event ? detail : null">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-invoice-own" class="vbh-modal-title">
					{{ tRaw('Rechnung {number}', { number: detail.number }) }}
				</h2>
				<p class="vbh-invsub-status vbh-invsub-status--detail">
					<ReimbursementStatusTag :status="detail.status" kind="invoice" />
					<span>{{ stateText(detail) }}</span>
				</p>
				<dl class="vbh-selfservice-fields">
					<template v-for="row in detailRows" :key="row.label">
						<dt>{{ row.label }}</dt>
						<dd>{{ row.value }}</dd>
					</template>
				</dl>

				<h4 class="vbh-selfservice-subhead">
					{{ t('Dokumente') }}
				</h4>
				<ul class="vbh-invsub-files">
					<li v-for="file in detail.files" :key="file.id">
						<a :href="receiptUrl(file)" target="_blank" rel="noopener">{{ file.fileName }}</a>
						<span class="vbh-invsub-muted">{{ formatFileSize(file.fileSize) }}</span>
					</li>
				</ul>
				<template v-if="detail.canWithdraw && canSubmit">
					<NcButton variant="secondary" :disabled="busy" @click="$refs.addInput.click()">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPlus" :size="18" />
						</template>
						{{ t('Dokument hinzufügen') }}
					</NcButton>
					<input
						ref="addInput"
						type="file"
						hidden
						:accept="receiptAccept"
						@change="addReceipt">
				</template>

				<h4 class="vbh-selfservice-subhead">
					{{ t('Verlauf') }}
				</h4>
				<ReimbursementHistory :events="detail.history" kind="invoice" />

				<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
					{{ error }}
				</p>
				<div class="vbh-modal-actions">
					<NcButton
						v-if="detail.canWithdraw"
						variant="error"
						:disabled="busy"
						@click="withdraw">
						{{ t('Rechnung zurückziehen') }}
					</NcButton>
					<NcButton variant="tertiary" @click="detail = null">
						{{ t('Schließen') }}
					</NcButton>
				</div>
			</div>
		</NcModal>
	</div>
</template>

<script>
import { mdiPlus } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import AmountInput from './AmountInput.vue'
import ReimbursementHistory from './ReimbursementHistory.vue'
import ReimbursementReceiptPicker from './ReimbursementReceiptPicker.vue'
import ReimbursementStatusTag from './ReimbursementStatusTag.vue'
import api from '../api.js'
import { currencySymbol } from '../lib/clubCurrency.js'
import { errMsg, formatDate, formatFileSize, formatMoney } from '../lib/format.js'
import { formatIban, ibanState } from '../lib/iban.js'
import { todayIso } from '../lib/invoices.js'
import { focusOnOpen } from '../lib/modalFocus.js'
import { RECEIPT_ACCEPT } from '../lib/reimbursementFiles.js'
import { invoiceFieldLabel, reimbursementSubject } from '../lib/reimbursements.js'

const OPEN = ['submitted', 'partially_approved', 'approved']

function emptyForm() {
	return { files: [], project: '', costCenterId: '', purpose: '', amount: '', dueDate: '', supplier: '', expenseDate: '', iban: '' }
}

/**
 * „Mein Bereich → Rechnungen“ (#498): Rechnungen zur Zahlung durch den Verein
 * einreichen und verfolgen. Zugang haben die vom Verwalter freigeschalteten
 * Konten, auch ohne Rolle und ohne Mitglied. Dokumente und Projekt genügen,
 * den Rest übernimmt die Verwaltung aus dem Dokument.
 */
export default {
	name: 'SelfInvoiceSubmissionPanel',
	components: { AmountInput, NcButton, NcEmptyContent, NcIconSvgWrapper, NcLoadingIcon, NcModal, ReimbursementHistory, ReimbursementReceiptPicker, ReimbursementStatusTag },

	props: {
		/** Gibt es daneben „Auslagen“? Dorthin gehört, was schon bezahlt ist. */
		showsExpenses: { type: Boolean, default: false },
	},

	data() {
		return {
			loading: true,
			canSubmit: false,
			costCenters: [],
			items: [],
			submitOpen: false,
			form: emptyForm(),
			detail: null,
			busy: false,
			error: '',
			mdiPlus,
			receiptAccept: RECEIPT_ACCEPT,
		}
	},

	computed: {
		today() { return todayIso() },

		openCount() { return this.items.filter((i) => OPEN.includes(i.status)).length },

		paidCount() { return this.items.filter((i) => i.status === 'paid').length },

		ibanInvalid() { return ibanState(this.form.iban) === 'invalid' },

		missing() {
			return [
				this.form.files.length === 0 && this.t('Dokument'),
				this.form.project.trim() === '' && this.t('Projekt'),
			].filter(Boolean)
		},

		/** Nur, was es gibt: eine niederschwellig eingereichte Rechnung hat anfangs fast nichts. */
		detailRows() {
			const d = this.detail
			const costCenter = this.costCenters.find((c) => c.id === d.costCenterId)
			return [
				['project', d.project],
				['purpose', d.purpose],
				['amount', this.amountText(d)],
				['supplier', d.supplier],
				['invoiceNumber', d.invoiceNumber],
				['expenseDate', d.expenseDate && formatDate(d.expenseDate)],
				['dueDate', d.dueDate && formatDate(d.dueDate)],
				['iban', d.ibanMasked && formatIban(d.ibanMasked)],
				['costCenterId', costCenter && `${costCenter.code} ${costCenter.name}`],
			].filter(([, value]) => value).map(([field, value]) => ({ label: invoiceFieldLabel(field), value }))
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		currencySymbol,
		formatDate,
		formatFileSize,
		formatIban,
		subject: reimbursementSubject,

		amountText(item) { return item.amountCents ? formatMoney(item.amountCents / 100) : this.t('noch offen') },

		/** Wo die Rechnung steht, in einem Satz: bezahlt oder was als Nächstes kommt. */
		stateText(item) {
			switch (item.status) {
				case 'paid': return this.t('am {date}', { date: formatDate(item.paidAt) })
				case 'approved': return item.transferredAt ? this.t('Überweisung ist unterwegs') : this.t('wird überwiesen')
				case 'rejected': return item.rejectionReason || ''
				case 'withdrawn': return ''
				default: return this.t('wartet auf Freigabe')
			}
		},

		async load() {
			try {
				const { data } = await api.invoiceSubmissions()
				this.canSubmit = !!data.canSubmit
				this.costCenters = data.costCenters || []
				this.items = data.items
			} catch (e) {
				showError(errMsg(e, this.t('Die Rechnungen konnten nicht geladen werden.')))
			} finally {
				this.loading = false
			}
		},

		openSubmit() {
			this.form = emptyForm()
			this.error = ''
			this.submitOpen = true
			focusOnOpen(this, () => this.$refs.project)
		},

		formData() {
			const { files, amount, ...fields } = this.form
			const data = new FormData()
			for (const [key, value] of Object.entries(fields)) { data.append(key, String(value).trim()) }
			data.append('amount', Number(amount) > 0 ? Number(amount).toFixed(2) : '')
			for (const file of files) { data.append('files[]', file) }
			return data
		},

		async submit() {
			if (this.busy || this.missing.length > 0 || this.ibanInvalid) { return }
			this.busy = true
			this.error = ''
			try {
				await api.submitInvoice(this.formData())
				showSuccess(this.t('Die Rechnung wurde eingereicht.'))
				this.submitOpen = false
				await this.load()
			} catch (e) {
				this.error = errMsg(e, this.t('Die Rechnung konnte nicht eingereicht werden.'))
			} finally {
				this.busy = false
			}
		},

		async openDetail(id) {
			this.error = ''
			try {
				this.detail = (await api.invoiceSubmission(id)).data
			} catch (e) {
				showError(errMsg(e, this.t('Die Rechnung konnte nicht geladen werden.')))
			}
		},

		receiptUrl(file) { return api.invoiceSubmissionReceiptUrl(this.detail.id, file.id) },

		async withdraw() {
			this.busy = true
			this.error = ''
			try {
				await api.withdrawInvoiceSubmission(this.detail.id)
				showSuccess(this.t('Die Rechnung wurde zurückgezogen.'))
				this.detail = null
				await this.load()
			} catch (e) {
				this.error = errMsg(e, this.t('Die Rechnung konnte nicht zurückgezogen werden.'))
			} finally {
				this.busy = false
			}
		},

		async addReceipt(event) {
			const file = event.target.files && event.target.files[0]
			event.target.value = ''
			if (!file) { return }
			this.busy = true
			this.error = ''
			try {
				const data = new FormData()
				data.append('file', file)
				await api.addInvoiceSubmissionReceipt(this.detail.id, data)
				await this.openDetail(this.detail.id)
			} catch (e) {
				this.error = errMsg(e, this.t('Das Dokument konnte nicht hochgeladen werden.'))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-invsub-header {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 12px;
	align-items: center;
	justify-content: space-between;
}

.vbh-invsub-summary {
	margin: 12px 0 8px;
	font-weight: 600;
}

.vbh-invsub-row {
	cursor: pointer;
}

.vbh-invsub-number {
	font-weight: 600;
	white-space: nowrap;
}

.vbh-invsub-muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.vbh-invsub-row .vbh-purpose .vbh-invsub-muted {
	display: block;
}

.vbh-invsub-status {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 4px 8px;
	align-items: center;
}

.vbh-invsub-status--detail {
	margin: 0 0 12px;
}

.vbh-invsub-dialog {
	min-width: min(560px, 100%);
}

.vbh-invsub-form {
	display: grid;
	gap: 16px;
	margin-top: 16px;
}

.vbh-invsub-field {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-width: 0;
}

.vbh-invsub-label {
	font-weight: 600;
}

.vbh-invsub-field > input,
.vbh-invsub-field > select {
	box-sizing: border-box;
	width: 100%;
	min-height: 44px;
	margin: 0;
}

.vbh-invsub-row2 {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
	gap: 16px;
}

.vbh-invsub-more summary {
	padding: 10px 0;
	font-weight: 600;
	cursor: pointer;
}

.vbh-invsub-help {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

.vbh-invsub-help--warn {
	color: var(--color-error-text);
}

.vbh-invsub-actions {
	flex-wrap: wrap;
	align-items: center;
}

.vbh-invsub-missing {
	flex: 1 0 100%;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.vbh-invsub-files {
	display: grid;
	gap: 4px;
	margin: 8px 0;
	padding: 0;
	list-style: none;
}

.vbh-invsub-files li {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 8px;
	align-items: baseline;
}

.vbh-invsub-files a {
	overflow-wrap: anywhere;
	text-decoration: underline;
}
</style>
