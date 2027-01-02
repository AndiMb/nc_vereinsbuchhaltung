<template>
	<NcModal
		:show="true"
		labelId="vbh-modal-title-invoice-details"
		size="normal"
		:closeOnClickOutside="false"
		@close="$emit('close')"
		@update:show="!$event && $emit('close')">
		<div class="vbh-modal-inner vbh-invdetails-dialog" :class="{ 'is-split': showPreview }">
			<h2 id="vbh-modal-title-invoice-details" class="vbh-modal-title">
				{{ t('Angaben bearbeiten') }}
			</h2>
			<div class="vbh-invdetails-layout">
				<div class="vbh-invdetails-main">
					<div v-if="!showPreview" class="vbh-hint vbh-hint--info" role="note">
						{{ t('Übertragen Sie die Angaben aus dem Dokument:') }}
						<span v-for="file in item.files" :key="file.id" class="vbh-invdetails-file"><a :href="fileUrl(file)" target="_blank" rel="noopener">{{ file.fileName }}</a></span>
					</div>
					<p v-if="item.progress.approved > 0" class="vbh-hint vbh-hint--warning" role="note">
						{{ t('Die Rechnung ist schon freigegeben. Ändern sich Betrag, Rechnungssteller oder Rechnungsdatum, verfallen die Freigaben.') }}
					</p>

					<form class="vbh-invdetails" novalidate @submit.prevent="save">
						<div class="vbh-invdetails-row">
							<label class="vbh-invdetails-field">{{ t('Betrag ({currency})', { currency: currencySymbol() }) }}
								<AmountInput ref="amount" v-model="form.amount" />
							</label>
							<label class="vbh-invdetails-field">{{ t('Rechnungssteller') }}
								<input v-model="form.supplier" maxlength="255">
							</label>
						</div>
						<div class="vbh-invdetails-row">
							<label class="vbh-invdetails-field">{{ t('Rechnungsdatum') }}
								<input v-model="form.expenseDate" type="date" :max="today">
							</label>
							<label class="vbh-invdetails-field">{{ t('Fällig am') }}
								<input v-model="form.dueDate" type="date">
							</label>
						</div>
						<label class="vbh-invdetails-field">{{ t('IBAN') }}
							<input
								v-model="form.iban"
								class="vbh-invdetails-iban"
								autocomplete="off"
								spellcheck="false"
								placeholder="DE00 0000 0000 0000 0000 00"
								@blur="form.iban = formatIban(form.iban)">
							<span v-if="ibanStatus === 'invalid'" class="vbh-invdetails-warn" role="alert">{{ t('Die Prüfziffer dieser IBAN stimmt nicht – bitte noch einmal prüfen.') }}</span>
							<span v-else class="vbh-invdetails-help">{{ t('Nötig erst für die Überweisung.') }}</span>
						</label>
						<div class="vbh-invdetails-row">
							<label class="vbh-invdetails-field">{{ t('Rechnungsnummer') }}
								<input v-model="form.invoiceNumber" maxlength="100">
							</label>
							<label class="vbh-invdetails-field">{{ t('Kontoinhaber') }}
								<input v-model="form.accountHolder" maxlength="255" :placeholder="t('falls abweichend')">
							</label>
						</div>
						<label class="vbh-invdetails-field">{{ t('Projekt') }}
							<input v-model="form.project" maxlength="255">
						</label>
						<label class="vbh-invdetails-field">{{ t('Bemerkung') }}
							<input v-model="form.purpose" maxlength="500">
						</label>
						<label v-if="costCentersEnabled" class="vbh-invdetails-field">{{ t('Kostenstelle') }}
							<select v-model="form.costCenterId">
								<option :value="null">{{ t('– keine –') }}</option>
								<option v-for="c in costCenters" :key="c.id" :value="c.id">{{ c.code }} {{ c.name }}</option>
							</select>
						</label>
					</form>
				</div>
				<aside v-if="showPreview" class="vbh-invdetails-preview" :aria-label="t('Dokumente')">
					<div v-if="files.length > 1" class="vbh-invdetails-tabs">
						<button
							v-for="(file, i) in files"
							:key="file.url"
							type="button"
							class="vbh-chip"
							:class="{ active: i === fileIndex }"
							:aria-pressed="i === fileIndex ? 'true' : 'false'"
							:title="file.name"
							@click="fileIndex = i">
							<span class="vbh-invdetails-tab-name">{{ file.name }}</span>
						</button>
					</div>
					<ReceiptPreview :file="files[fileIndex]" />
				</aside>
			</div>
			<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="busy || ibanStatus === 'invalid'" @click="save">
					{{ t('Speichern') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { toRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import AmountInput from './AmountInput.vue'
import ReceiptPreview from './ReceiptPreview.vue'
import api from '../api.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { currencySymbol } from '../lib/clubCurrency.js'
import { errMsg } from '../lib/format.js'
import { formatIban, ibanState, normalizeIban } from '../lib/iban.js'
import { todayIso } from '../lib/invoices.js'
import { focusOnOpen } from '../lib/modalFocus.js'

/** Die Angaben so, wie der Server sie erwartet; leere Felder heißen „noch offen“. */
function payload(form) {
	const cents = Math.round(Number(form.amount) * 100)
	return {
		amount: cents > 0 ? (cents / 100).toFixed(2) : '',
		supplier: form.supplier.trim(),
		expenseDate: form.expenseDate,
		dueDate: form.dueDate,
		iban: normalizeIban(form.iban),
		invoiceNumber: form.invoiceNumber.trim(),
		accountHolder: form.accountHolder.trim(),
		project: form.project.trim(),
		purpose: form.purpose.trim(),
		costCenterId: form.costCenterId,
	}
}

/**
 * Angaben einer eingereichten Rechnung (#498) aus dem Dokument ergänzen.
 * Am Desktop steht das Dokument daneben (ReceiptPreview.vue, Layout in
 * styles.css), auf dem Smartphone führen Links dorthin.
 *
 * Gesendet wird nur, was sich geändert hat: so überschreibt das Formular nicht,
 * was jemand anderes inzwischen an anderen Feldern eingetragen hat.
 */
export default {
	name: 'InvoiceDetailsDialog',
	components: { AmountInput, NcButton, NcModal, ReceiptPreview },

	props: {
		/** Der Antrag aus der Einzelansicht (mit `files` und voller IBAN). */
		item: { type: Object, required: true },
		isMobile: { type: Boolean, default: false },
	},

	emits: ['close', 'saved'],

	setup() {
		const costCenters = useBookingCostCenters()
		return { costCentersEnabled: toRef(costCenters.state, 'enabled'), allCostCenters: toRef(costCenters.state, 'bookingCostCenters') }
	},

	data() {
		const i = this.item
		return {
			busy: false,
			error: '',
			/** Welches Dokument die Vorschau zeigt. */
			fileIndex: 0,
			form: {
				amount: i.amountCents ? i.amountCents / 100 : '',
				supplier: i.supplier || '',
				expenseDate: i.expenseDate || '',
				dueDate: i.dueDate || '',
				iban: formatIban(i.iban || ''),
				invoiceNumber: i.invoiceNumber || '',
				accountHolder: i.accountHolder || '',
				project: i.project || '',
				purpose: i.purpose || '',
				costCenterId: i.costCenterId || null,
			},
		}
	},

	computed: {
		today() { return todayIso() },

		/** Die Dokumente im Format von ReceiptPreview. */
		files() { return this.item.files.map((f) => ({ url: this.fileUrl(f), name: f.fileName, mime: f.mimeType })) },

		showPreview() { return !this.isMobile && this.files.length > 0 },

		ibanStatus() { return ibanState(this.form.iban) },

		/** Aktive Kostenstellen; die schon gewählte bleibt wählbar, auch wenn sie inzwischen ruht. */
		costCenters() { return this.allCostCenters.filter((c) => c.active || c.id === this.item.costCenterId) },
	},

	created() {
		this.initial = payload(this.form)
	},

	mounted() {
		focusOnOpen(this, () => this.$refs.amount?.$el)
	},

	methods: {
		currencySymbol,
		formatIban,

		fileUrl(file) { return api.reimbursementReceiptUrl(this.item.id, file.id) },

		async save() {
			if (this.busy || this.ibanStatus === 'invalid') { return }
			const changed = Object.fromEntries(Object.entries(payload(this.form)).filter(([key, value]) => value !== this.initial[key]))
			this.busy = true
			this.error = ''
			try {
				const { data } = await api.updateInvoiceDetails(this.item.id, changed)
				this.$emit('saved', data)
			} catch (e) {
				this.error = errMsg(e, this.t('Die Angaben konnten nicht gespeichert werden.'))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-invdetails {
	display: grid;
	gap: 14px;
	margin-top: 12px;
}

.vbh-invdetails-row {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
	gap: 14px 16px;
}

.vbh-invdetails-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	min-width: 0;
	font-weight: 600;
}

.vbh-invdetails-field input,
.vbh-invdetails-field select {
	box-sizing: border-box;
	width: 100%;
	min-height: 44px;
	margin: 0;
	font-weight: normal;
}

.vbh-invdetails-iban {
	font-family: var(--font-face-monospace, monospace);
}

.vbh-invdetails-help,
.vbh-invdetails-warn {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
	font-weight: normal;
}

.vbh-invdetails-warn {
	color: var(--color-error-text);
}

.vbh-invdetails-file {
	display: block;
}

.vbh-invdetails-file a {
	overflow-wrap: anywhere;
	text-decoration: underline;
}
</style>
