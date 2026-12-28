<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div ref="subtabs" class="vbh-subtabs">
				<button v-if="canWrite" :class="{ active: contribView === 'members' }" @click="showView('members')">
					{{ t('Mitglieder') }}
				</button>
				<button :class="{ active: contribView === 'batch' }" @click="showView('batch')">
					{{ t('Einzug') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'groups' }" @click="showView('groups')">
					{{ t('Beitragsgruppen') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'donations' }" @click="showView('donations')">
					{{ t('Spenden') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'anniversaries' }" @click="showView('anniversaries')">
					{{ t('Geburtstage und Jubiläen') }}
				</button>
				<button v-if="canWrite" :class="{ active: contribView === 'statistics' }" @click="showView('statistics')">
					{{ t('Statistik') }}
				</button>
			</div>
			<div v-if="canWrite && contribView === 'members' && memberPage.target === null" class="vbh-sectiontop-actions">
				<NcButton variant="secondary" @click="$refs.membersList.openImportDialog()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiTableArrowUp" :size="20" />
					</template>
					{{ t('Liste einlesen') }}
				</NcButton>
			</div>
			<div v-if="hasStatistics" class="vbh-sectiontop-actions">
				<a
					:href="statisticsCsvHref"
					:download="statisticsCsvName"
					class="vbh-export-btn"
					:title="t('Alle ausgewerteten Felder als CSV: nur Summen, keine Namen')"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('CSV') }}</a>
			</div>
		</div>

		<div class="vbh-sectionbody">
			<!-- Mitglieder (Personenakte, unmaskierte IBAN) und Beitragsgruppen bleiben ab Buchhalter,
			     deshalb v-if statt v-show: für einen Revisor sollen sie gar nicht erst laden (und 403en). -->
			<MembersList
				v-if="canWrite"
				v-show="contribView === 'members'"
				ref="membersList"
				:isMobile="isMobile"
				@manageAssignments="$emit('update:contrib-view', 'groups')"
				@showClaims="showView('batch')"
				@donorCreated="$emit('update:contrib-view', 'donations')" />
			<EinzugPanel
				v-show="contribView === 'batch'"
				:isMobile="isMobile"
				:canWrite="canWrite"
				:active="contribView === 'batch'" />
			<ContributionGroupsPanel v-if="canWrite" v-show="contribView === 'groups'" />
			<DonationPlansPanel
				v-if="canWrite"
				v-show="contribView === 'donations'"
				:isMobile="isMobile"
				@newDonor="openMember(NEW_DONOR)"
				@openMember="openMember" />
			<AnniversariesPanel v-if="canWrite && contribView === 'anniversaries'" @openMember="openMember" />
			<MemberStatisticsPanel v-if="canWrite && contribView === 'statistics'" :statistics="statistics" @showMembers="showFieldValue" />
		</div>
	</div>
</template>

<script>
import { mdiDownload, mdiTableArrowUp } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import AnniversariesPanel from './AnniversariesPanel.vue'
import ContributionGroupsPanel from './ContributionGroupsPanel.vue'
import DonationPlansPanel from './DonationPlansPanel.vue'
import EinzugPanel from './EinzugPanel.vue'
import MembersList from './MembersList.vue'
import MemberStatisticsPanel from './MemberStatisticsPanel.vue'
import { useMemberFields } from '../composables/useMemberFields.js'
import { NEW_DONOR, useMemberPage } from '../composables/useMemberPage.js'
import { useMembers } from '../composables/useMembers.js'
import { clubToday } from '../lib/clubTime.js'
import { csvDataUrl } from '../lib/csv.js'
import { memberStatistics, memberStatisticsCsv } from '../lib/memberStatistics.js'

/**
 * Reiter „Beiträge": Mitgliederpflege und SEPA-Sammeleinzug, vorher zwei
 * Abschnitte im Einstellungen-Modal (SettingsMembers.vue,
 * SettingsSepaExport.vue). Siehe NAVIGATION-KONZEPT.md Abschnitt 4 – das ist
 * laufende Arbeit einer fuer Finanzen verantwortlichen Person, keine
 * Einstellung, und gehoert deshalb in die Hauptnavigation statt hinters
 * Zahnrad. Nur sichtbar, wenn das Beitragsmodul genutzt wird (App.vue,
 * membershipActive).
 *
 * Rollen (Spec §3.9): der Einzug-Unterreiter ist ab Revisor lesend sichtbar
 * (IBAN maskiert, Issue #102 – schließt die in Spec §6 notierte Lücke „revisor
 * sieht die Beiträge-Sektion gar nicht“), Mitglieder, Beitragsgruppen, Spenden,
 * Jubiläen und Statistik bleiben ab Buchhalter (Backend-Gate in den jeweiligen Controllern); ein
 * Revisor bekommt deshalb nur „Einzug“. Rechtevergabe bleibt Verwaltern
 * vorbehalten.
 */
export default {
	name: 'ContributionsTab',
	components: { NcButton, NcIconSvgWrapper, MembersList, EinzugPanel, ContributionGroupsPanel, DonationPlansPanel, AnniversariesPanel, MemberStatisticsPanel },
	props: {
		contribView: { type: String, required: true },
		isMobile: { type: Boolean, default: false },
		canWrite: { type: Boolean, default: false },
	},

	emits: ['update:contrib-view'],

	setup() {
		const { state, openMember, closeMember } = useMemberPage()
		return { memberPage: state, openMember, closeMember, members: useMembers().state, memberFields: useMemberFields().state }
	},

	data() {
		return { mdiDownload, mdiTableArrowUp, NEW_DONOR }
	},

	computed: {
		/** Der CSV-Knopf steht nur über einer Statistik mit Inhalt. */
		hasStatistics() {
			return this.canWrite && this.contribView === 'statistics' && this.memberFields.memberFields.some((field) => field.showInStats)
		},

		statistics() { return memberStatistics(this.memberFields.memberFields, this.members.members) },

		statisticsCsvHref() { return csvDataUrl(memberStatisticsCsv(this.statistics)) },

		statisticsCsvName() { return `mitglieder-statistik-${clubToday()}.csv` },
	},

	watch: {
		// Der CSV-Knopf macht die Leiste schmaler.
		hasStatistics() { this.$nextTick(this.revealActiveTab) },

		// Ohne Schreibrecht gibt es nur den Einzug-Unterreiter: eine Adresse
		// wie /contributions (Vorgabe „Mitglieder“) oder /contributions/groups
		// führt dort hin, statt in eine leere Fläche.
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

		/**
		 * Unterreiter wechseln. Eine offene Mitglieder-Seite schließt sich dabei;
		 * mit ungespeicherten Eingaben bleibt sie im Hintergrund stehen, und erst
		 * „Mitglieder“ auf der Seite selbst fragt nach.
		 */
		showView(view) {
			if (view === this.contribView || !this.memberPage.dirty) { this.closeMember() }
			this.$emit('update:contrib-view', view)
		},

		/** Von einem Wert der Statistik zu den Mitgliedern dahinter. */
		async showFieldValue(fieldId, value) {
			if (!await this.closeMember()) { return }
			this.$refs.membersList.showFieldValue(fieldId, value)
			this.$emit('update:contrib-view', 'members')
		},
	},
}
</script>
