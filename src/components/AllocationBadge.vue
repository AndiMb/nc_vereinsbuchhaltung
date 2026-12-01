<template>
	<template v-if="enabled">
		<span
			v-for="badge in badges"
			:key="badge.dimensionId"
			class="vbh-allocbadge"
			:title="badge.title"
			:aria-label="badge.ariaLabel">{{ badge.text }}</span>
	</template>
</template>

<script>
import { toRef } from 'vue'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useDimensions } from '../composables/useDimensions.js'
import { allocationBadges } from '../lib/allocation.js'
import { badgeAttributes } from '../lib/dimensionDisplay.js'

/**
 * Etikett an einer Buchung, die Kostenstellen trägt (Issue #7): das Kürzel,
 * bei mehreren „SEN +1"; die vollständige Aufstellung steht im Tooltip und
 * im aria-label. Bei mehreren Dimensionen (Issue #354) je Dimension mit
 * Zuordnung ein Etikett. Ohne Verteilung – und bei ausgeschaltetem Modul –
 * erscheint nichts, die Zeile sieht dann aus wie immer.
 */
export default {
	name: 'AllocationBadge',

	props: {
		// [{ costCenterId, amount }] über alle Zeilen der Buchung
		allocations: { type: Array, default: () => [] },
	},

	setup() {
		const costCenters = useBookingCostCenters()
		return {
			enabled: toRef(costCenters.state, 'enabled'),
			costCentersById: costCenters.bookingCostCentersById,
			dimensionsState: useDimensions().state,
		}
	},

	computed: {
		/** Je Kostenstelle ein Eintrag, Beträge über die Zeilen summiert. */
		perCostCenter() {
			const sums = new Map()
			for (const a of this.allocations) {
				sums.set(a.costCenterId, (sums.get(a.costCenterId) || 0) + Math.round(Number(a.amount || 0) * 100))
			}
			return [...sums].map(([costCenterId, cents]) => ({ costCenterId, amount: cents / 100 }))
		},

		/**
		 * Je Dimension mit Zuordnung ein Etikett (Issue #354); bei genau einer
		 * unbenannten Dimension das eine Etikett von früher, mit Titel und
		 * aria-label wie bisher (siehe badgeAttributes).
		 */
		badges() {
			const dimensions = this.dimensionsState.dimensions
			return allocationBadges(this.perCostCenter, this.costCentersById, dimensions)
				.map((badge) => ({ ...badge, ...badgeAttributes(badge, this.perCostCenter, this.costCentersById, dimensions) }))
		},
	},
}
</script>

<style scoped>
.vbh-allocbadge {
	display: inline-block;
	margin-inline-start: 6px;
	padding: 0 6px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-pill, 999px);
	font-size: 0.8em;
	line-height: 1.5;
	white-space: nowrap;
	color: var(--color-text-maxcontrast);
	vertical-align: baseline;
}
</style>
