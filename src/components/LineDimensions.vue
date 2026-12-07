<template>
	<!-- Mehrere Wurzelknoten: bei genau einer Dimension entsteht dasselbe DOM wie
	     vor Issue #354 (Beschriftung + Editor direkt im Block des Dialogs). -->
	<template v-for="(d, i) in dimensions" :key="d.id ?? 'fallback'">
		<span
			:id="idPrefix ? `${idPrefix}-${d.id ?? 'default'}-label` : undefined"
			class="vbh-allocline-label"
			:class="{ 'vbh-linedim-next': i > 0 }">{{ labelsOf(d).visible }}</span>
		<AllocationEditor
			:modelValue="partOf(d)"
			:dimension="d"
			:lineAmount="lineAmount"
			:disabled="disabled"
			:label="labelsOf(d).aria"
			:required="requiredDimensionIds.includes(d.id)"
			@update:modelValue="update(d, $event)" />
	</template>

	<!-- Einträge inaktiver Dimensionen: bleiben an der Buchung, lassen sich aber nur noch entfernen. -->
	<ul v-if="inactive.length" class="vbh-linedim-inactive">
		<li v-for="(item, i) in inactive" :key="i" class="vbh-linedim-inactive-row">
			<span>{{ tRaw('{label}: {value} {amount}', { label: dimensionLabel(item.dimension), value: valueText(item) }, { amount: formatMoney(item.entry.amount) }) }}</span>
			<NcButton
				v-if="!disabled"
				variant="tertiary"
				size="small"
				:aria-label="tRaw('{value} entfernen', { value: valueText(item) })"
				@click="remove(item.entry)">
				{{ t('Entfernen') }}
			</NcButton>
		</li>
	</ul>
	<p
		v-for="d in overflow"
		:key="'overflow-' + d.id"
		class="vbh-hint vbh-hint--error"
		role="alert">
		{{ tRaw('{name} ist mehr zugeordnet, als die Zeile hergibt. Entfernen Sie den Eintrag, um zu speichern.', { name: dimensionLabel(d, true) }) }}
	</p>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import AllocationEditor from './AllocationEditor.vue'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useDimensions } from '../composables/useDimensions.js'
import { editorDimensions, editorPart, inactiveEntries, lineLabels, mergeEditorPart, overflowingInactive } from '../lib/dimensionInput.js'
import { dimensionLabel } from '../lib/dimensions.js'
import { formatMoney } from '../lib/format.js'

/**
 * Die Dimensionen einer Buchungszeile (Issue #354): je aktiver Dimension ein
 * AllocationEditor mit ihrem Ausschnitt der Verteilung; Einträge inaktiver
 * Dimensionen stehen darunter und lassen sich nur entfernen. Genutzt vom
 * Buchungsdialog, vom Aufteilen-Dialog und vom Auslagen-Dialog.
 *
 * Wert ist die vollständige Verteilung der Zeile über alle Dimensionen;
 * gelesen wird per editorPart (byDimension), zurückgeschrieben per
 * mergeEditorPart (mergeDimension), damit leere Zeilen in ihrer Dimension
 * bleiben. Solange die Dimensionen nicht geladen sind, gibt es ein Feld über
 * die ganze Verteilung mit allen aktiven Werten - wie vor dem Umbau.
 */
export default {
	name: 'LineDimensions',
	components: { AllocationEditor, NcButton },

	props: {
		// Vollständige Verteilung der Zeile [{ costCenterId, amount }] in Euro
		modelValue: { type: Array, default: () => [] },
		// Betrag der Zeile in Euro - Obergrenze je Dimension
		lineAmount: { type: Number, default: 0 },
		disabled: { type: Boolean, default: false },
		// Dimensionen, die das Konto verpflichtend vorsieht (requiredDimensionIdsOf)
		requiredDimensionIds: { type: Array, default: () => [] },
		// Präfix für die IDs der Beschriftungen (eindeutig je Zeile im Dialog)
		idPrefix: { type: String, default: '' },
		// Konto der Zeile, wenn die Beschriftung es nennen soll (Buchungsdialog mit mehreren Zeilen)
		account: { type: String, default: '' },
		// Zeilennummer für die Screenreader-Beschriftung (Aufteilen-Dialog)
		row: { type: Number, default: 0 },
	},

	emits: ['update:modelValue'],

	setup() {
		const costCenters = useBookingCostCenters()
		return {
			costCentersState: costCenters.state,
			costCentersById: costCenters.bookingCostCentersById,
			dimensionsState: useDimensions().state,
		}
	},

	computed: {
		allocations() { return this.modelValue || [] },

		dimensions() {
			return editorDimensions(this.dimensionsState.dimensions, this.costCentersState.bookingCostCenters, this.allocations, this.costCentersById)
		},

		inactive() { return inactiveEntries(this.dimensionsState.dimensions, this.allocations, this.costCentersById) },

		overflow() { return overflowingInactive(this.lineAmount, this.dimensionsState.dimensions, this.allocations, this.costCentersById) },
	},

	methods: {
		dimensionLabel,
		formatMoney,

		labelsOf(dimension) { return lineLabels(dimension, { account: this.account, row: this.row }) },

		partOf(dimension) { return editorPart(dimension, this.allocations, this.costCentersById) },

		update(dimension, part) {
			this.$emit('update:modelValue', mergeEditorPart(this.allocations, dimension, part, this.costCentersById))
		},

		valueText(row) {
			return row.value ? `${row.value.code} · ${row.value.name}` : `#${row.entry.costCenterId}`
		},

		remove(entry) {
			this.$emit('update:modelValue', this.allocations.filter((a) => a !== entry))
		},
	},
}
</script>

<style scoped>
.vbh-linedim-next { margin-top: 6px; }

.vbh-linedim-inactive { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }

.vbh-linedim-inactive-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 0.9em; color: var(--color-text-maxcontrast); }
</style>
