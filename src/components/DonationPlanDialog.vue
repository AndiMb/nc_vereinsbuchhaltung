<template>
	<NcModal
		:show="show"
		labelId="vbh-modal-title-donationplan"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-donationplan" class="vbh-modal-title">
				{{ title }}
			</h2>

			<template v-if="mode === 'end'">
				<p class="vbh-hint">
					{{ notStarted
						? t('Diese Spende hat noch nicht begonnen. Sie wird zurückgenommen und nie eingezogen.')
						: t('Nach dem letzten Tag entstehen keine neuen Forderungen. Schon entstandene Forderungen bleiben bestehen.') }}
				</p>
				<div v-if="!notStarted" class="vbh-form">
					<label>{{ t('Letzter Tag') }}
						<input ref="endInput" v-model="endDate" type="date">
					</label>
				</div>
			</template>

			<template v-else>
				<div v-if="mode === 'create'" class="vbh-form">
					<label class="vbh-grow">{{ t('Spender') }}
						<NcSelect
							ref="donorSelect"
							v-model="donorOption"
							:options="donorOptions"
							label="label"
							:placeholder="t('Mitglied oder externen Spender wählen …')" />
					</label>
				</div>
				<div class="vbh-form">
					<label>{{ t('Betrag je Einzug ({currency})', { currency: currencySymbol() }) }}
						<AmountInput v-model="form.amount" class="vbh-short" />
					</label>
					<label>{{ t('Turnus') }}
						<select v-model.number="form.intervalMonths">
							<option v-for="n in intervals" :key="n" :value="n">
								{{ intervalLabel(n) }}
							</option>
						</select>
					</label>
					<label>{{ t('Zahlungsart') }}
						<select v-model="form.paymentMethod">
							<option v-if="isEuro()" value="direct_debit">{{ t('Lastschrift') }}</option>
							<option value="ueberweisung">{{ t('Überweisung') }}</option>
						</select>
					</label>
				</div>
				<div v-if="groupOptions.length > 1" class="vbh-form">
					<label class="vbh-grow">{{ t('Spendengruppe') }}
						<select v-model.number="form.groupId">
							<option v-for="g in groupOptions" :key="g.id" :value="g.id">
								{{ g.name }}
							</option>
						</select>
					</label>
				</div>
				<div v-if="mode === 'create'" class="vbh-form">
					<label>{{ t('Erster Einzug') }}
						<input v-model="form.validFrom" type="date">
					</label>
					<label>{{ t('Gültig bis (optional)') }}
						<input v-model="form.validTo" type="date">
					</label>
					<NcButton v-if="feeDueDate && form.validFrom !== feeDueDate" variant="tertiary" @click="form.validFrom = feeDueDate">
						{{ t('Mit dem Beitrag am {datum}', { datum: formatDate(feeDueDate) }) }}
					</NcButton>
				</div>
				<p v-if="mode === 'create'" class="vbh-hint">
					{{ t('Der Turnus zählt ab dem ersten Einzug. Fällt er auf den Einzugstermin des Beitrags, kommen beide im selben Lauf und in einer Vorabinfo.') }}
				</p>
				<p v-if="preview" class="vbh-hint vbh-hint--info" role="status">
					{{ previewText }}
				</p>
			</template>

			<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSave || saving" @click="save">
					{{ saveLabel }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { showSuccess } from '@nextcloud/dialogs'
import { toRef, toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AmountInput from './AmountInput.vue'
import api from '../api.js'
import { useClaimOverview } from '../composables/useClaimOverview.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useMembers } from '../composables/useMembers.js'
import { currencySymbol, isEuro } from '../lib/clubCurrency.js'
import { clubToday } from '../lib/clubTime.js'
import { DONATION_INTERVALS, nextFeeDueDate } from '../lib/donationPlans.js'
import { errMsg, formatDate, formatMoney } from '../lib/format.js'
import { intervalLabel } from '../lib/frequency.js'
import { focusOnOpen } from '../lib/modalFocus.js'

/**
 * Regelmäßige Spende anlegen, ändern oder beenden (#406). Wird per v-if
 * eingehängt; der Zustand gilt je Öffnen.
 */
export default {
	name: 'DonationPlanDialog',
	components: { AmountInput, NcButton, NcModal, NcSelect },
	props: {
		show: { type: Boolean, default: false },
		/** 'create', 'edit' oder 'end' */
		mode: { type: String, required: true },
		/** Zeile aus GET /donation-plans; null beim Anlegen */
		plan: { type: Object, default: null },
	},

	emits: ['close', 'saved', 'update:show'],

	setup() {
		const members = useMembers()
		const claims = useClaimOverview()
		return {
			...toRefs(members.state),
			loadMembers: members.loadMembers,
			claimOverview: claims.state,
			loadClaimOverview: claims.load,
			donationGroups: toRef(useContributionGroups().state, 'donationGroups'),
		}
	},

	data() {
		const plan = this.plan
		return {
			form: {
				memberId: null,
				amount: plan?.intervalAmount ?? '',
				intervalMonths: plan?.intervalMonths ?? 12,
				paymentMethod: plan?.paymentMethod ?? (isEuro() ? 'direct_debit' : 'ueberweisung'),
				groupId: plan?.groupId ?? null,
				validFrom: clubToday(),
				validTo: '',
			},

			endDate: clubToday(),
			preview: null,
			error: '',
			saving: false,
		}
	},

	computed: {
		title() {
			if (this.mode === 'create') { return this.t('Neue regelmäßige Spende') }
			return this.mode === 'edit'
				? this.tRaw('Spende von {name} ändern', { name: this.plan.donorName })
				: this.tRaw('Spende von {name} beenden', { name: this.plan.donorName })
		},

		saveLabel() {
			if (this.mode === 'create') { return this.t('Anlegen') }
			if (this.mode === 'edit') { return this.t('Speichern') }
			return this.notStarted ? this.t('Zurücknehmen') : this.t('Beenden')
		},

		notStarted() { return !!this.plan && this.plan.validFrom > clubToday() },

		donorOptions() {
			return this.members
				.filter((m) => m.active && !m.redactedAt)
				.map((m) => ({ id: m.id, label: m.donorOnly ? this.tRaw('{name} (Spender)', { name: m.displayName }) : m.displayName }))
				.sort((a, b) => a.label.localeCompare(b.label))
		},

		donorOption: {
			get() { return this.donorOptions.find((o) => o.id === this.form.memberId) ?? null },
			set(v) { this.form.memberId = v ? v.id : null },
		},

		groupOptions() { return this.donationGroups.filter((g) => g.isActive || g.id === this.form.groupId) },

		/** Die Gruppe kann Turnusse ausschließen; ohne Gruppe (erste Spende) gelten alle. */
		intervals() {
			const group = this.groupOptions.find((g) => g.id === this.form.groupId) ?? this.groupOptions[0]
			return group ? group.allowedIntervals : DONATION_INTERVALS
		},

		feeDueDate() { return nextFeeDueDate(this.claimOverview.claims, this.form.memberId, clubToday()) },

		canSave() {
			if (this.mode === 'end') { return this.notStarted || this.endDate !== '' }
			return Number(this.form.amount) > 0 && (this.mode === 'edit' || (this.form.memberId !== null && this.form.validFrom !== ''))
		},

		/** Woran die Vorschau hängt; ändert es sich, wird sie neu geholt. */
		previewKey() {
			return this.mode === 'create' && Number(this.form.amount) > 0 && this.form.validFrom
				? JSON.stringify([this.form.amount, this.form.intervalMonths, this.form.validFrom, this.form.paymentMethod])
				: ''
		},

		previewText() {
			const values = { datum: formatDate(this.preview.dueDate), betrag: formatMoney(this.preview.amountCents / 100), turnus: intervalLabel(this.form.intervalMonths) }
			return this.preview.dueDate === this.preview.scheduledDueDate
				? this.t('Erste Fälligkeit: {datum} über {betrag}, danach {turnus}.', values)
				: this.t('Erste Fälligkeit: {datum} über {betrag}, danach {turnus}. Für den gewünschten Tag ist die Frist der Vorabinfo schon zu knapp.', values)
		},
	},

	watch: {
		previewKey: {
			immediate: true,
			handler(key) {
				clearTimeout(this.previewTimer)
				this.preview = null
				if (key) { this.previewTimer = setTimeout(() => this.loadPreview(key), 300) }
			},
		},

		intervals: {
			immediate: true,
			handler(allowed) {
				if (!allowed.includes(this.form.intervalMonths)) { this.form.intervalMonths = allowed[allowed.length - 1] }
			},
		},
	},

	mounted() {
		if (this.mode === 'create') {
			this.form.groupId = this.groupOptions[0]?.id ?? null
			this.loadMembers()
			this.loadClaimOverview()
		}
		focusOnOpen(this, () => (this.mode === 'end' ? this.$refs.endInput : this.$refs.donorSelect?.$el?.querySelector('input')))
	},

	beforeUnmount() {
		clearTimeout(this.previewTimer)
	},

	methods: {
		currencySymbol,
		formatDate,
		intervalLabel,
		isEuro,

		async loadPreview(key) {
			try {
				const { data } = await api.previewDonationPlan({
					amount: Number(this.form.amount),
					intervalMonths: this.form.intervalMonths,
					validFrom: this.form.validFrom,
					paymentMethod: this.form.paymentMethod,
				})
				if (key === this.previewKey) { this.preview = data }
			} catch {
				// Die Vorschau ist eine Zugabe; ungültige Angaben meldet das Speichern.
				this.preview = null
			}
		},

		async save() {
			if (!this.canSave || this.saving) { return }
			this.saving = true
			this.error = ''
			const { amount, intervalMonths, paymentMethod, groupId } = this.form
			const common = { amount: Number(amount), intervalMonths, paymentMethod, groupId }
			try {
				if (this.mode === 'create') {
					await api.createDonationPlan({ ...common, memberId: this.form.memberId, validFrom: this.form.validFrom, validTo: this.form.validTo || null })
					showSuccess(this.t('Regelmäßige Spende angelegt.'))
				} else if (this.mode === 'edit') {
					await api.updateDonationPlan(this.plan.id, common)
					showSuccess(this.t('Spende geändert.'))
				} else {
					await api.endDonationPlan(this.plan.id, this.notStarted ? clubToday() : this.endDate)
					showSuccess(this.t('Spende beendet.'))
				}
				this.$emit('saved')
			} catch (e) {
				this.error = errMsg(e, this.t('Die Spende konnte nicht gespeichert werden.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
