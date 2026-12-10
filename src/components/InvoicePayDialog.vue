<template>
	<NcModal
		v-if="show"
		:show="show"
		labelId="vbh-modal-title-inv-pay"
		size="normal"
		:closeOnClickOutside="false"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-inv-pay" class="vbh-modal-title">
				{{ t('Zahlung zu {number} erfassen', { number: invoice.number }) }}
			</h2>
			<p class="vbh-hint">
				{{ t('Noch offen: {amount}. Eine Teilzahlung ist möglich; sie wird anteilig auf die Erlöskonten der Positionen gebucht.', { amount: formatMoney(invoice.remainingCents / 100) }) }}
			</p>

			<div class="vbh-subtabs" role="tablist">
				<button
					role="tab"
					:aria-selected="mode === 'bank'"
					:class="{ active: mode === 'bank' }"
					@click="mode = 'bank'">
					{{ t('Bankumsatz zuordnen') }}
				</button>
				<button
					role="tab"
					:aria-selected="mode === 'cash'"
					:class="{ active: mode === 'cash' }"
					@click="mode = 'cash'">
					{{ t('Barzahlung buchen') }}
				</button>
				<button
					v-if="creditSources.length"
					role="tab"
					data-testid="invoice-pay-tab-credit"
					:aria-selected="mode === 'credit'"
					:class="{ active: mode === 'credit' }"
					@click="mode = 'credit'">
					{{ t('Zahlung übernehmen') }}
				</button>
			</div>

			<div v-if="mode === 'bank'" class="vbh-inv-pay-body">
				<NcLoadingIcon v-if="loading" :size="28" :name="t('Wird geladen…')" />
				<p v-else-if="!candidates.length" class="vbh-empty">
					{{ t('Es gibt keinen unzugeordneten Zahlungseingang. Importieren Sie zuerst den Kontoauszug.') }}
				</p>
				<ul
					v-else
					class="vbh-inv-pay-list"
					role="listbox"
					:aria-label="t('Unzugeordnete Zahlungseingänge')">
					<li
						v-for="tx in candidates"
						:key="tx.id"
						role="option"
						:aria-selected="selectedTx === tx.id"
						:class="{ selected: selectedTx === tx.id, fits: tx.amountCents === invoice.remainingCents, over: tx.amountCents > invoice.remainingCents }"
						tabindex="0"
						@click="selectedTx = tx.id"
						@keydown.enter.prevent="selectedTx = tx.id"
						@keydown.space.prevent="selectedTx = tx.id">
						<span class="vbh-inv-pay-date">{{ formatDate(tx.bookingDate) }}</span>
						<span class="vbh-inv-pay-who">
							<strong>{{ tx.counterparty }}</strong>
							<small>{{ tx.purpose }}</small>
						</span>
						<span class="vbh-inv-pay-amount">{{ formatMoney(tx.amountCents / 100) }}</span>
					</li>
				</ul>
				<p v-if="selectedOver" class="vbh-hint vbh-hint--warning">
					{{ t('Der Betrag übersteigt den offenen Rest. Teilen Sie den Umsatz in „Buchungen → Zuzuordnen“ auf und ordnen Sie den Rest einem anderen Konto zu.') }}
				</p>
				<p v-else-if="selectedPartial" class="vbh-hint vbh-hint--info">
					{{ t('Das ist eine Teilzahlung. Die Rechnung bleibt offen, bis der Rest eingeht.') }}
				</p>
			</div>

			<div v-else-if="mode === 'credit'" class="vbh-inv-pay-body">
				<ul
					class="vbh-inv-pay-list"
					role="listbox"
					:aria-label="t('Stornierte Rechnungen mit eingegangener Zahlung')">
					<li
						v-for="s in creditSources"
						:key="s.invoiceId"
						role="option"
						:aria-selected="credit.sourceId === s.invoiceId"
						:class="{ selected: credit.sourceId === s.invoiceId }"
						tabindex="0"
						@click="selectSource(s)"
						@keydown.enter.prevent="selectSource(s)"
						@keydown.space.prevent="selectSource(s)">
						<span class="vbh-inv-pay-date">{{ formatDate(s.issueDate) }}</span>
						<span class="vbh-inv-pay-who">
							<strong>{{ s.number }}</strong>
							<small>{{ t('storniert, Zahlung eingegangen') }}</small>
						</span>
						<span class="vbh-inv-pay-amount">{{ formatMoney(s.availableCents / 100) }}</span>
					</li>
				</ul>
				<div class="vbh-form">
					<label>{{ t('Datum der Umbuchung') }}
						<input v-model="credit.date" type="date">
					</label>
					<label>{{ t('Betrag') }}
						<AmountInput v-model="credit.amount" class="vbh-short" />
					</label>
				</div>
				<p class="vbh-hint">
					{{ t('Das Geld zur stornierten Rechnung ist schon eingegangen und gleicht nun diese Rechnung aus. Die ursprüngliche Zahlungsbuchung bleibt stehen; gebucht wird nur, was sich zwischen den Konten der beiden Rechnungen verschiebt, ohne Geldkonto. Der Betrag, der zur stornierten Rechnung zurückzuzahlen ist, sinkt entsprechend.') }}
				</p>
			</div>

			<div v-else class="vbh-inv-pay-body">
				<div class="vbh-form">
					<label>{{ t('Zahlungsdatum') }}
						<input v-model="cash.date" type="date">
					</label>
					<label>{{ t('Betrag') }}
						<AmountInput v-model="cash.amount" class="vbh-short" />
					</label>
					<label class="vbh-grow">{{ t('Eingegangen auf') }}
						<select v-model="cash.accountId">
							<option :value="null">{{ t('– Geldkonto wählen –') }}</option>
							<option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.number }} {{ a.name }}</option>
						</select>
					</label>
				</div>
				<p class="vbh-hint">
					{{ t('Gebucht wird: Geldkonto an die Erlöskonten der Positionen. Für Zahlungen, die über einen Kontoauszug kommen, nutzen Sie stattdessen „Bankumsatz zuordnen“.') }}
				</p>
			</div>

			<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSubmit || busy" @click="submit">
					{{ t('Zahlung buchen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import AmountInput from './AmountInput.vue'
import api from '../api.js'
import { errMsg, formatDate, formatMoney } from '../lib/format.js'
import { todayIso } from '../lib/invoices.js'

/**
 * Zahlung zu einer Rechnung erfassen (Epic #168): entweder einen
 * unzugeordneten Zahlungseingang vom Kontoauszug zuordnen oder eine
 * Barzahlung buchen – oder, wenn es eine stornierte Rechnung desselben
 * Empfängers mit eingegangener Zahlung gibt (#398), diese Zahlung übernehmen.
 * Meldet `paid` mit dem neuen Stand der Rechnung.
 */
export default {
	name: 'InvoicePayDialog',
	components: { NcModal, NcButton, NcLoadingIcon, AmountInput },
	props: {
		show: { type: Boolean, default: false },
		/** Detail der Rechnung (mit remainingCents und number). */
		invoice: { type: Object, default: null },
		/** Alle Konten; die Geldkonten davon stehen für die Barzahlung zur Wahl. */
		accounts: { type: Array, default: () => [] },
	},

	emits: ['close', 'paid', 'update:show'],

	data() {
		return {
			mode: 'bank',
			loading: false,
			busy: false,
			error: '',
			transactions: [],
			selectedTx: null,
			cash: { date: todayIso(), amount: '', accountId: null },
			credit: { sourceId: null, date: todayIso(), amount: '' },
		}
	},

	computed: {
		cashAccounts() { return this.accounts.filter((a) => a.isBank && a.active) },

		/** Stornierte Rechnungen desselben Empfängers, deren Zahlung sich übernehmen lässt (#398). */
		creditSources() { return this.invoice?.creditSources || [] },
		creditSource() { return this.creditSources.find((s) => s.invoiceId === this.credit.sourceId) || null },

		candidates() {
			// Passende zuerst: genau der offene Rest, dann alle anderen nach Datum.
			const rest = this.invoice ? this.invoice.remainingCents : 0
			return this.transactions
				.filter((tx) => tx.amountCents > 0)
				.sort((a, b) => (Number(b.amountCents === rest) - Number(a.amountCents === rest)) || String(b.bookingDate).localeCompare(String(a.bookingDate)))
		},

		selected() { return this.candidates.find((tx) => tx.id === this.selectedTx) || null },
		selectedOver() { return !!this.selected && this.selected.amountCents > this.invoice.remainingCents },
		selectedPartial() { return !!this.selected && this.selected.amountCents < this.invoice.remainingCents },

		canSubmit() {
			if (this.mode === 'bank') { return !!this.selected && !this.selectedOver }
			if (this.mode === 'credit') {
				const amount = Math.round(Number(this.credit.amount) * 100)
				return !!this.creditSource && !!this.credit.date && amount > 0 && amount <= this.invoice.remainingCents && amount <= this.creditSource.availableCents
			}
			const cents = Math.round(Number(this.cash.amount) * 100)
			return !!this.cash.date && !!this.cash.accountId && cents > 0 && cents <= this.invoice.remainingCents
		},
	},

	watch: {
		show(open) {
			if (!open) { return }
			this.mode = 'bank'
			this.error = ''
			this.selectedTx = null
			this.cash = { date: todayIso(), amount: this.invoice.remainingCents / 100, accountId: this.cashAccounts.length === 1 ? this.cashAccounts[0].id : null }
			this.credit = { sourceId: null, date: todayIso(), amount: '' }
			if (this.creditSources.length === 1) { this.selectSource(this.creditSources[0]) }
			this.loadTransactions()
		},
	},

	methods: {
		formatDate,
		formatMoney,

		async loadTransactions() {
			this.loading = true
			try {
				const { data } = await api.listTransactions('unassigned')
				this.transactions = data
			} catch (e) {
				this.error = errMsg(e, this.t('Die Umsätze konnten nicht geladen werden.'))
			} finally {
				this.loading = false
			}
		},

		/** Quelle wählen; der Betrag ist so viel wie möglich: der offene Rest, höchstens die eingegangene Zahlung. */
		selectSource(source) {
			this.credit.sourceId = source.invoiceId
			this.credit.amount = Math.min(this.invoice.remainingCents, source.availableCents) / 100
		},

		send() {
			if (this.mode === 'bank') { return api.payInvoice(this.invoice.id, this.selectedTx) }
			if (this.mode === 'credit') {
				return api.payInvoiceFromInvoice(this.invoice.id, {
					sourceInvoiceId: this.credit.sourceId,
					date: this.credit.date,
					amountCents: Math.round(Number(this.credit.amount) * 100),
				})
			}
			return api.payInvoiceManually(this.invoice.id, {
				date: this.cash.date,
				accountId: this.cash.accountId,
				amountCents: Math.round(Number(this.cash.amount) * 100),
			})
		},

		async submit() {
			this.busy = true
			this.error = ''
			try {
				const { data } = await this.send()
				this.$emit('paid', data)
			} catch (e) {
				this.error = errMsg(e, this.t('Die Zahlung konnte nicht gebucht werden.'))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-inv-pay-body { margin-top: 12px; min-height: 120px; }

.vbh-inv-pay-list { list-style: none; margin: 0; padding: 0; max-height: 280px; overflow-y: auto; border: 1px solid var(--color-border); border-radius: var(--border-radius, 6px); }

.vbh-inv-pay-list li { display: grid; grid-template-columns: 88px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 8px 10px; cursor: pointer; border-bottom: 1px solid var(--color-border); }

.vbh-inv-pay-list li:last-child { border-bottom: 0; }

.vbh-inv-pay-list li:hover, .vbh-inv-pay-list li:focus-visible { background: var(--color-background-hover); }

.vbh-inv-pay-list li.selected { background: var(--color-primary-element-light); outline: 2px solid var(--color-primary-element); outline-offset: -2px; }

.vbh-inv-pay-who { display: flex; flex-direction: column; min-width: 0; }

.vbh-inv-pay-who small { opacity: 0.7; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.vbh-inv-pay-amount { font-variant-numeric: tabular-nums; font-weight: 600; }

.vbh-inv-pay-list li.fits .vbh-inv-pay-amount { color: var(--color-success-text, inherit); }

.vbh-inv-pay-list li.over .vbh-inv-pay-amount { color: var(--color-warning-text, inherit); }
</style>
