<template>
	<NcModal
		v-if="show"
		:show="show"
		:name="isMobile ? title : ''"
		:labelId="isMobile ? undefined : 'vbh-modal-title-split'"
		:size="isMobile ? 'full' : 'normal'"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 v-if="!isMobile" id="vbh-modal-title-split" class="vbh-modal-title">
				{{ title }}
			</h2>
			<p v-if="single" class="vbh-hint vbh-hint--info">
				{{ t('Für dieses Konto sind weitere Angaben vorgesehen. Sie lassen sich hier gleich mit eintragen.') }}
			</p>
			<p v-else class="vbh-hint vbh-hint--info">
				{{ t('Der Umsatz wird auf mehrere Gegenkonten verteilt – für eine Überweisung, die mehreres zugleich enthält (z. B. Beitrag und Spende). Das Geldkonto bleibt unverändert.') }}
				{{ t('Ein negativer Teilbetrag (z. B. Pfand oder Gutschrift) wird auf der Gegenseite gebucht.') }}
			</p>

			<div v-if="tx" class="vbh-split-tx">
				<div class="vbh-split-tx-line">
					<span>{{ formatDate(tx.bookingDate) }}</span>
					<strong class="vbh-split-tx-amount">{{ formatMoney(totalEuro) }}</strong>
				</div>
				<div v-if="tx.counterparty" class="vbh-split-tx-party">
					{{ tx.counterparty }}
				</div>
				<div v-if="tx.purpose" class="vbh-split-tx-purpose">
					{{ tx.purpose }}
				</div>
			</div>

			<div class="vbh-split">
				<div v-if="!single" class="vbh-split-head">
					<span class="vbh-split-title">{{ t('Aufteilung') }}</span>
					<span class="vbh-split-rest" :class="{ ok: restOk, bad: !restOk }">
						{{ restOk ? t('✓ geht auf') : t('Rest: {amount}', { amount: formatMoney(rest) }) }}
					</span>
				</div>
				<ul class="vbh-split-list">
					<li
						v-for="(part, i) in parts"
						:key="part.uid ?? i"
						class="vbh-split-row"
						:class="{ 'vbh-split-row--alloc': carries(part) }">
						<button
							v-if="isMobile"
							type="button"
							class="vbh-fieldbtn vbh-split-acc"
							@click="openAccountPicker('splitline:' + i)">
							<span class="vbh-fieldbtn-text">
								<span class="vbh-fieldbtn-val" :class="{ placeholder: !part.accountId }">{{ part.accountId ? accountLabel(part.accountId) : t('Konto wählen…') }}</span>
							</span>
							<span class="vbh-fieldbtn-chev" aria-hidden="true">›</span>
						</button>
						<NcSelect
							v-else
							:modelValue="optionFor(i)"
							:options="accountOptions"
							:filterBy="accountFilterBy"
							:selectable="isSelectableOption"
							class="vbh-split-acc"
							label="label"
							:placeholder="t('– Konto wählen –')"
							@update:modelValue="setAccount(i, $event)" />
						<AmountInput
							v-if="!single"
							:modelValue="part.amount"
							:emptyValue="null"
							class="vbh-num vbh-split-amount"
							:aria-label="t('Teilbetrag Zeile {n}', { n: i + 1 })"
							@update:modelValue="setAmount(i, $event)" />
						<NcButton
							v-if="!single"
							variant="tertiary"
							:aria-label="t('Zeile {n} entfernen', { n: i + 1 })"
							@click="removePart(i)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" :size="14" />
							</template>
						</NcButton>
						<!-- Kostenstelle des Teils (Issue #7): nur bei eingeschaltetem Modul
						     und fuer Ertrags-/Aufwandskonten, freiwillig. -->
						<div v-if="carries(part)" class="vbh-split-alloc">
							<LineDimensions
								:modelValue="part.allocations || []"
								:lineAmount="Number(part.amount || 0)"
								:row="i + 1"
								:requiredDimensionIds="requiredIdsOf(part.accountId)"
								:idPrefix="'vbh-split-alloc-' + (part.uid ?? i)"
								@update:modelValue="patch(i, { allocations: $event })" />
						</div>
					</li>
				</ul>
				<p v-if="mergeHint" class="vbh-hint vbh-hint--info vbh-split-merge-hint" role="status">
					{{ mergeHint }}
				</p>
				<!-- Einzelzuordnung (Issue #429): von hier in die Aufteilung wechseln. -->
				<div v-if="single" class="vbh-split-actions">
					<NcButton variant="tertiary" @click="$emit('split')">
						{{ t('Aufteilen…') }}
					</NcButton>
				</div>
				<div v-else class="vbh-split-actions">
					<NcButton variant="tertiary" @click="addPart">
						{{ t('+ Zeile hinzufügen') }}
					</NcButton>
					<NcButton
						v-if="rest > 0.0049"
						variant="tertiary"
						:title="t('Den noch offenen Rest in die letzte Zeile schreiben')"
						@click="fillRest">
						{{ t('Rest übernehmen') }}
					</NcButton>
				</div>
			</div>

			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" @click="$emit('save')">
					{{ t('Zuordnen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { mdiDelete } from '@mdi/js'
import { toRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AmountInput from './AmountInput.vue'
import LineDimensions from './LineDimensions.vue'
import { useAccounts } from '../composables/useAccounts.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useDimensions } from '../composables/useDimensions.js'
import { accountFilterBy, accountLabel, accountOption } from '../lib/accountLabel.js'
import { carryingLines, followAmount } from '../lib/allocation.js'
import { requiredDimensionIdsOf } from '../lib/dimensionInput.js'
import { formatDate, formatMoney } from '../lib/format.js'
import { newUid } from '../lib/rowKeys.js'
import { isSelectableOption } from '../lib/selectOptions.js'
import { splitBalanced, splitRemainder } from '../lib/split.js'
import { sharedAccountIds } from '../lib/splitMerge.js'

/**
 * Teilt einen Bankumsatz beim Zuordnen auf mehrere Gegenkonten auf.
 *
 * Bewusst ein eigener Dialog und nicht der Buchungsdialog: hier entsteht keine
 * freie Buchung, sondern eine Zuordnung (POST /transactions/{id}/assign) - der
 * Umsatz muss danach als zugeordnet gelten. Gesamtbetrag und Geldkonto stehen
 * dabei fest, aufzuteilen ist allein die Gegenseite.
 *
 * parts gehoert App.vue (dort wird gespeichert). Aenderungen aus diesem Dialog
 * gehen per update:parts zurueck; die mobile Kontoauswahl liegt ebenfalls auf
 * App.vue-Ebene (AccountPickerSheet, geteilt mit dem Buchungsdialog) und
 * schreibt in dieselbe Liste.
 */
export default {
	name: 'SplitAssignDialog',
	components: { NcModal, NcButton, NcSelect, NcIconSvgWrapper, AmountInput, LineDimensions },
	props: {
		show: { type: Boolean, default: false },
		tx: { type: Object, default: null },
		parts: { type: Array, required: true },
		// Einzelzuordnung (Issue #429): genau eine Zeile über den ganzen Betrag,
		// nur Konto und Dimensionen sind zu wählen. App.vue bucht sie dann als
		// einfache Zuordnung, nicht als Aufteilung.
		single: { type: Boolean, default: false },
		isMobile: { type: Boolean, required: true },
		openAccountPicker: { type: Function, required: true },
	},

	emits: ['close', 'save', 'split', 'update:parts', 'update:show'],

	setup() {
		const accounts = useAccounts()
		const costCenters = useBookingCostCenters()
		return {
			accountsSorted: accounts.accountsSorted,
			accountsById: accounts.accountsById,
			defaultDimension: useDimensions().defaultDimension,
			costCentersEnabled: toRef(costCenters.state, 'enabled'),
			bookingCostCentersById: costCenters.bookingCostCentersById,
		}
	},

	data() {
		return { mdiDelete }
	},

	computed: {
		title() { return this.single ? this.t('Umsatz zuordnen') : this.t('Umsatz aufteilen') },

		/** Betrag des Umsatzes ohne Vorzeichen - aufgeteilt wird die Summe. */
		totalEuro() {
			return this.tx ? Math.abs(this.tx.amountCents || 0) / 100 : 0
		},

		rest() {
			return splitRemainder(this.totalEuro, this.parts)
		},

		restOk() {
			return splitBalanced(this.totalEuro, this.parts)
		},

		/**
		 * Hinweis, wenn ein Konto in mehreren Zeilen steht (Issue #442): sie
		 * werden eine Buchungszeile. Den Satz über die Kostenstellen gibt es
		 * nur, wenn ein solches Konto überhaupt eine trägt.
		 */
		mergeHint() {
			if (this.single) { return '' }
			const shared = sharedAccountIds(this.parts)
			if (!shared.length) { return '' }
			return shared.some((accountId) => this.carries({ accountId }))
				? this.t('Zeilen mit demselben Konto werden zu einer Buchungszeile zusammengefasst; die Kostenstellen-Anteile bleiben einzeln erhalten.')
				: this.t('Zeilen mit demselben Konto werden zu einer Buchungszeile zusammengefasst.')
		},

		/**
		 * Aktive Konten nach Kategorie gruppiert. Ein Konto darf in mehreren
		 * Zeilen stehen (Issue #442), etwa je Teilbetrag mit eigener
		 * Kostenstelle; App.vue fasst solche Zeilen beim Speichern zusammen.
		 */
		accountOptions() {
			const groups = {}
			for (const acc of this.accountsSorted) {
				if (!acc.active) { continue }
				const cat = acc.category || this.t('Sonstige')
				;(groups[cat] = groups[cat] || []).push(acc)
			}
			const opts = []
			for (const [cat, list] of Object.entries(groups)) {
				opts.push({ id: null, label: cat, $isDisabled: true })
				for (const acc of list) { opts.push(accountOption(acc)) }
			}
			return opts
		},
	},

	methods: {
		requiredIdsOf(accountId) { return requiredDimensionIdsOf(this.accountsById[accountId], this.defaultDimension) },

		formatMoney,
		formatDate,
		accountLabel(id) {
			const acc = this.accountsById[id]
			return acc ? accountLabel(acc) : `#${id}`
		},

		isSelectableOption,

		accountFilterBy,

		optionFor(index) {
			const id = this.parts[index]?.accountId
			if (id === null || id === undefined) { return null }
			const acc = this.accountsById[id]
			return acc ? accountOption(acc) : null
		},

		setAccount(index, option) {
			this.patch(index, { accountId: option ? option.id : null })
		},

		setAmount(index, value) {
			this.patch(index, { amount: (value === '' || value === null) ? null : Number(value) })
		},

		/** Traegt dieser Teil eine Kostenstelle? Nur Ertrags-/Aufwandskonten, nur bei eingeschaltetem Modul. */
		carries(part) {
			return this.costCentersEnabled && carryingLines([{ accountId: part.accountId }], this.accountsById).length > 0
		},

		/**
		 * Aendert einen Teil. Die Kostenstelle folgt dabei ihrem Teil: bei
		 * geaendertem Betrag zieht die eine Kostenstelle ueber den ganzen Betrag
		 * mit, und ein Konto, das keine Kostenstelle traegt, verliert sie.
		 */
		patch(index, values) {
			this.$emit('update:parts', this.parts.map((p, i) => {
				if (i !== index) { return p }
				const next = { ...p, ...values }
				if ('amount' in values && p.allocations?.length) { next.allocations = followAmount(Number(p.amount || 0), Number(next.amount || 0), p.allocations, this.bookingCostCentersById) }
				if ('accountId' in values && next.allocations?.length && !this.carries(next)) { next.allocations = [] }
				return next
			}))
		},

		addPart() {
			this.$emit('update:parts', [...this.parts, { uid: newUid(), accountId: null, amount: null }])
		},

		removePart(index) {
			this.$emit('update:parts', this.parts.filter((_, i) => i !== index))
		},

		/** Schreibt den offenen Rest in die letzte Zeile. */
		fillRest() {
			if (!this.parts.length) { return }
			const last = this.parts.length - 1
			const value = Math.round((Number(this.parts[last].amount || 0) + this.rest) * 100) / 100
			this.patch(last, { amount: value })
		},
	},
}
</script>
