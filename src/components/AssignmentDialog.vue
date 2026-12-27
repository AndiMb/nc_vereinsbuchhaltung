<template>
	<NcModal
		:show="show"
		labelId="vbh-modal-title-assignment"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-assignment" class="vbh-modal-title">
				{{ t('Neue Zuweisung') }}
			</h2>

			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Mitglied') }}
					<NcSelect
						ref="memberSelect"
						v-model="memberOption"
						:options="memberOptions"
						label="label"
						:placeholder="t('Mitglied wählen …')" />
				</label>
				<NcButton variant="tertiary" @click="quickAddOpen = !quickAddOpen">
					{{ t('+ neues Mitglied') }}
				</NcButton>
			</div>

			<div v-if="quickAddOpen" class="vbh-card">
				<div class="vbh-form">
					<select v-model="quickMember.memberType">
						<option value="person">
							{{ t('Person') }}
						</option>
						<option value="organisation">
							{{ t('Organisation') }}
						</option>
					</select>
					<template v-if="quickMember.memberType === 'person'">
						<input v-model="quickMember.firstName" :placeholder="t('Vorname')">
						<input v-model="quickMember.lastName" :placeholder="t('Nachname')">
					</template>
					<input v-else v-model="quickMember.organizationName" :placeholder="t('Name der Organisation')">
				</div>
				<NcButton variant="secondary" @click="createQuickMember">
					{{ t('Mitglied anlegen') }}
				</NcButton>
			</div>

			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Beitragsgruppe') }}
					<select v-model.number="form.groupId">
						<option :value="null">
							{{ t('– Gruppe wählen –') }}
						</option>
						<option v-for="g in assignableGroups" :key="g.id" :value="g.id">
							{{ g.name }}
						</option>
					</select>
				</label>
			</div>

			<div v-if="selectedGroup" class="vbh-form">
				<label>{{ t('Turnus') }}
					<select v-model.number="form.intervalMonths">
						<option v-for="n in selectedGroup.allowedIntervals" :key="n" :value="n">
							{{ intervalLabel(n) }}
						</option>
					</select>
				</label>
				<label>{{ amountFieldLabel(annual, currencySymbol()) }}
					<AmountInput v-model="form.monthlyAmount" class="vbh-short" />
				</label>
				<label>{{ t('Zahlungsart') }}
					<select v-model="form.paymentMethod">
						<option v-if="isEuro()" value="direct_debit">{{ t('Lastschrift') }}</option>
						<option value="ueberweisung">{{ t('Überweisung') }}</option>
					</select>
				</label>
			</div>

			<div class="vbh-form">
				<label>{{ t('Gültig ab') }}
					<input v-model="form.validFrom" type="date">
				</label>
				<label>{{ t('Gültig bis (optional)') }}
					<input v-model="form.validTo" type="date">
				</label>
				<NcButton variant="secondary" :disabled="!canPreview" @click="loadPreview">
					{{ t('Vorschau') }}
				</NcButton>
			</div>

			<p v-if="preview && preview.amountCents === 0" class="vbh-hint">
				{{ t('Beitragsfrei: In dieser Zuweisung entstehen keine Forderungen, und es wird nichts eingezogen.') }}
			</p>
			<p v-else-if="preview && annual && !selectedGroup.prorate" class="vbh-hint">
				{{ t('Erste Periode: {from} bis {to} · Einzugsbetrag {amount} (voller Jahresbeitrag, diese Gruppe rechnet nicht anteilig)', { from: formatDate(preview.periodStart), to: formatDate(preview.periodEnd), amount: euro(preview.amountCents) }) }}
			</p>
			<p v-else-if="preview" class="vbh-hint">
				{{ t('Erste Periode: {from} bis {to} ({months}) · Einzugsbetrag {amount}', { from: formatDate(preview.periodStart), to: formatDate(preview.periodEnd), months: n('%n Monat', '%n Monate', preview.months), amount: euro(preview.amountCents) }) }}
			</p>

			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSave" @click="save">
					{{ t('Anlegen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AmountInput from './AmountInput.vue'
import api from '../api.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useMembers } from '../composables/useMembers.js'
import { amountFieldLabel, amountPayload, groupDefaultAmount, isAnnualGroup } from '../lib/amountBasis.js'
import { currencySymbol, isEuro } from '../lib/clubCurrency.js'
import { clubToday } from '../lib/clubTime.js'
import { errMsg, formatCurrency, formatDate } from '../lib/format.js'
import { intervalLabel } from '../lib/frequency.js'
import { focusOnOpen } from '../lib/modalFocus.js'

function emptyForm() {
	return {
		memberId: null,
		groupId: null,
		intervalMonths: 12,
		monthlyAmount: '',
		paymentMethod: isEuro() ? 'direct_debit' : 'ueberweisung',
		validFrom: clubToday(),
		validTo: '',
	}
}

function emptyQuickMember() {
	return { memberType: 'person', firstName: '', lastName: '', organizationName: '' }
}

/**
 * Zuweisung anlegen (Spec §2.2/§3.3, Issue #68). Der Mitglied-Picker greift
 * auf useMembers() zurück – da Ticket #65 noch keine eigene Mitglieder-UI
 * mitbringt (nur Entity+Mapper), gibt es hier eine schmale
 * „+ neues Mitglied"-Inline-Erfassung statt eines eigenen Dialogs.
 */
export default {
	name: 'AssignmentDialog',
	components: { NcModal, NcButton, NcSelect, AmountInput },
	props: {
		show: { type: Boolean, default: false },
		/** Mitglied, das beim Öffnen schon gewählt ist (Menü „Beitrag zuweisen“ der Mitgliederliste). */
		presetMemberId: { type: Number, default: null },
	},

	emits: ['close', 'save', 'update:show'],

	setup() {
		const members = useMembers()
		const groups = useContributionGroups()
		return { ...toRefs(members.state), ...toRefs(groups.state) }
	},

	data() {
		return { form: emptyForm(), quickAddOpen: false, quickMember: emptyQuickMember(), preview: null }
	},

	computed: {
		memberOptions() {
			return this.members.filter((m) => !m.donorOnly).map((m) => ({ id: m.id, label: m.displayName || `#${m.id}` }))
		},

		memberOption: {
			get() { return this.memberOptions.find((o) => o.id === this.form.memberId) ?? null },
			set(v) { this.form.memberId = v ? v.id : null },
		},

		selectedGroup() {
			return this.groups.find((g) => g.id === this.form.groupId) ?? null
		},

		/** Gibt die gewählte Gruppe ihre Beträge pro Jahr an (Issue #270)? Dann ist das Betragsfeld der Jahresbeitrag. */
		annual() {
			return isAnnualGroup(this.selectedGroup)
		},

		canPreview() {
			return this.form.intervalMonths && this.form.monthlyAmount !== '' && this.form.validFrom
		},

		canSave() {
			return this.form.memberId && this.form.groupId && this.form.intervalMonths && this.form.monthlyAmount !== '' && this.form.validFrom
		},
	},

	watch: {
		show(open) {
			if (open) {
				this.form = { ...emptyForm(), memberId: this.presetMemberId }
				this.quickAddOpen = false
				this.quickMember = emptyQuickMember()
				this.preview = null
				focusOnOpen(this, () => this.$refs.memberSelect?.$el?.querySelector('input'))
			}
		},

		selectedGroup(group, previous) {
			if (!group) { return }
			if (!group.allowedIntervals.includes(this.form.intervalMonths)) {
				this.form.intervalMonths = group.defaultInterval
			}
			// Wechselt die Betragsangabe (pro Monat ↔ pro Jahr, Issue #270), hätte der schon eingetragene
			// Betrag eine andere Bedeutung: dann gilt der Standardbeitrag der neuen Gruppe.
			const basisChanged = !!previous && isAnnualGroup(previous) !== isAnnualGroup(group)
			if (this.form.monthlyAmount === '' || basisChanged) {
				this.form.monthlyAmount = groupDefaultAmount(group)
			}
			this.preview = null
		},
	},

	methods: {
		isEuro,
		currencySymbol,
		amountFieldLabel,
		intervalLabel,
		formatDate,
		euro(cents) { return formatCurrency(cents / 100) },

		async createQuickMember() {
			try {
				const { data } = await api.createMember(this.quickMember)
				this.members.push(data)
				this.form.memberId = data.id
				this.quickAddOpen = false
			} catch (e) { showError(errMsg(e, this.t('Mitglied konnte nicht angelegt werden'))) }
		},

		async loadPreview() {
			try {
				const { data } = await api.previewNewAssignment({
					intervalMonths: this.form.intervalMonths,
					...amountPayload(this.annual, this.form.monthlyAmount),
					groupId: this.form.groupId,
					validFrom: this.form.validFrom,
				})
				this.preview = data
			} catch (e) {
				this.preview = null
				showError(errMsg(e, this.t('Vorschau konnte nicht geladen werden')))
			}
		},

		save() {
			// Der Betrag geht unter dem Namen seiner Betragsangabe raus (monthlyAmount oder annualAmount).
			const { monthlyAmount, ...rest } = this.form
			this.$emit('save', { ...rest, ...amountPayload(this.annual, monthlyAmount), validTo: this.form.validTo || null })
		},
	},
}
</script>
