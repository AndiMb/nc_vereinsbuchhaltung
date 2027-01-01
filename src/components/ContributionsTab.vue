<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div ref="subtabs" class="vbh-subtabs">
				<button :class="{ active: contribView === 'batch' }" @click="$emit('update:contrib-view', 'batch')">
					{{ t('Einzug') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'groups' }" @click="$emit('update:contrib-view', 'groups')">
					{{ t('Beitragsgruppen') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'donations' }" @click="$emit('update:contrib-view', 'donations')">
					{{ t('Spenden') }}
				</button>
			</div>
		</div>

		<div class="vbh-sectionbody">
			<EinzugPanel
				v-show="contribView === 'batch'"
				:isMobile="isMobile"
				:canWrite="canWrite"
				:active="contribView === 'batch'" />
			<!-- Beitragsgruppen und Spenden bleiben ab Buchhalter, deshalb v-if statt v-show:
			     für einen Revisor sollen sie gar nicht erst laden (und 403en). -->
			<ContributionGroupsPanel v-if="canWrite" v-show="contribView === 'groups'" />
			<DonationPlansPanel
				v-if="canWrite"
				v-show="contribView === 'donations'"
				:isMobile="isMobile"
				@newDonor="openMember(NEW_DONOR)"
				@openMember="openMember" />
		</div>
	</div>
</template>

<script>
import ContributionGroupsPanel from './ContributionGroupsPanel.vue'
import DonationPlansPanel from './DonationPlansPanel.vue'
import EinzugPanel from './EinzugPanel.vue'
import { NEW_DONOR, useMemberPage } from '../composables/useMemberPage.js'

/**
 * Reiter „Beiträge": SEPA-Sammeleinzug, Beitragsgruppen und regelmäßige
 * Spenden. Die Mitglieder selbst stehen im Reiter „Mitglieder“
 * (MembersTab.vue, #484). Nur sichtbar, wenn das Beitragsmodul genutzt wird
 * (App.vue, membershipActive).
 *
 * Rollen (Spec §3.9): der Einzug-Unterreiter ist ab Revisor lesend sichtbar
 * (IBAN maskiert, Issue #102 – schließt die in Spec §6 notierte Lücke „revisor
 * sieht die Beiträge-Sektion gar nicht“), Beitragsgruppen und Spenden bleiben
 * ab Buchhalter (Backend-Gate in den jeweiligen Controllern); ein Revisor
 * bekommt deshalb nur „Einzug“. Rechtevergabe bleibt Verwaltern vorbehalten.
 */
export default {
	name: 'ContributionsTab',
	components: { EinzugPanel, ContributionGroupsPanel, DonationPlansPanel },
	props: {
		contribView: { type: String, required: true },
		isMobile: { type: Boolean, default: false },
		canWrite: { type: Boolean, default: false },
	},

	emits: ['update:contrib-view'],

	setup() {
		return { openMember: useMemberPage().openMember }
	},

	data() {
		return { NEW_DONOR }
	},

	watch: {
		// Ohne Schreibrecht gibt es nur den Einzug-Unterreiter: eine Adresse
		// wie /contributions/groups führt dort hin, statt in eine leere Fläche.
		contribView: {
			immediate: true,
			handler(view) {
				if (!this.canWrite && view !== 'batch') { this.$emit('update:contrib-view', 'batch') }
				this.$nextTick(this.revealActiveTab)
			},
		},
	},

	methods: {
		/** Auf dem Telefon scrollt die Leiste seitlich: der aktive Unterreiter soll zu sehen sein. */
		revealActiveTab() {
			this.$refs.subtabs?.querySelector('.active')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
		},
	},
}
</script>
