<template>
	<div class="vbh-myarea">
		<!-- Gibt es nur einen der Inhalte, braucht es keine Unterreiter. -->
		<div v-if="views.length > 1" class="vbh-sectiontop">
			<div class="vbh-subtabs">
				<button v-if="showBeitrag" :class="{ active: view === 'beitrag' }" @click="select('beitrag')">
					{{ t('Beitrag') }}
				</button>
				<button v-if="showAuslagen" :class="{ active: view === 'auslagen' }" @click="select('auslagen')">
					{{ t('Auslagen') }}
				</button>
				<button v-if="showRechnungen" :class="{ active: view === 'rechnungen' }" @click="select('rechnungen')">
					{{ t('Rechnungen') }}
				</button>
			</div>
		</div>
		<SelfServiceTab v-if="showBeitrag" v-show="view === 'beitrag'" />
		<SelfReimbursementPanel v-if="view === 'auslagen'" />
		<SelfInvoiceSubmissionPanel v-if="view === 'rechnungen'" :showsExpenses="showAuslagen" />
	</div>
</template>

<script>
import SelfInvoiceSubmissionPanel from './SelfInvoiceSubmissionPanel.vue'
import SelfReimbursementPanel from './SelfReimbursementPanel.vue'
import SelfServiceTab from './SelfServiceTab.vue'

/**
 * „Mein Bereich“ (vorher „Mein Beitrag“): die Mitgliedersicht mit den
 * Unterreitern „Beitrag“ (Stammdaten, Beitrag, Mandat; nur mit
 * `self_service_enabled`), „Auslagen“ (nur mit der Auslagen-Einstellung) und
 * „Rechnungen“ (#498, freigeschaltete Konten, auch ohne Mitgliedschaft).
 * Ist nur einer davon verfügbar, entfällt die Leiste und der Inhalt
 * steht allein da (docs/specs/reimbursement-design.md §10).
 */
export default {
	name: 'MyAreaTab',
	components: { SelfInvoiceSubmissionPanel, SelfReimbursementPanel, SelfServiceTab },

	props: {
		showBeitrag: { type: Boolean, default: false },
		showAuslagen: { type: Boolean, default: false },
		showRechnungen: { type: Boolean, default: false },
		/** 'beitrag', 'auslagen' oder 'rechnungen', aus der Route. */
		selfView: { type: String, default: 'beitrag' },
	},

	emits: ['update:selfView'],

	computed: {
		views() {
			return [this.showBeitrag && 'beitrag', this.showAuslagen && 'auslagen', this.showRechnungen && 'rechnungen'].filter(Boolean)
		},

		view() { return this.views.includes(this.selfView) ? this.selfView : this.views[0] },
	},

	methods: {
		select(view) { this.$emit('update:selfView', view) },
	},
}
</script>
