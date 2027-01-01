<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div ref="subtabs" class="vbh-subtabs">
				<button :class="{ active: membersView === 'list' }" @click="showView('list')">
					{{ t('Mitgliederliste') }}
				</button>
				<button :class="{ active: membersView === 'anniversaries' }" @click="showView('anniversaries')">
					{{ t('Geburtstage und Jubiläen') }}
				</button>
				<button :class="{ active: membersView === 'statistics' }" @click="showView('statistics')">
					{{ t('Statistik') }}
				</button>
			</div>
			<div v-if="membersView === 'list' && memberPage.target === null" class="vbh-sectiontop-actions">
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
			<MembersList
				v-show="membersView === 'list'"
				ref="membersList"
				:isMobile="isMobile"
				@manageAssignments="$emit('manage-assignments')"
				@showClaims="$emit('show-claims')"
				@donorCreated="$emit('donor-created')" />
			<AnniversariesPanel v-if="membersView === 'anniversaries'" @openMember="openMember" />
			<MemberStatisticsPanel v-if="membersView === 'statistics'" :statistics="statistics" @showMembers="showFieldValue" />
		</div>
	</div>
</template>

<script>
import { mdiDownload, mdiTableArrowUp } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import AnniversariesPanel from './AnniversariesPanel.vue'
import MembersList from './MembersList.vue'
import MemberStatisticsPanel from './MemberStatisticsPanel.vue'
import { useMemberFields } from '../composables/useMemberFields.js'
import { useMemberPage } from '../composables/useMemberPage.js'
import { useMembers } from '../composables/useMembers.js'
import { clubToday } from '../lib/clubTime.js'
import { csvDataUrl } from '../lib/csv.js'
import { memberStatistics, memberStatisticsCsv } from '../lib/memberStatistics.js'

/**
 * Reiter „Mitglieder“ (#484): Mitgliederliste mit Akte, Geburtstage und
 * Jubiläen, Statistik. Beitragsgruppen, Einzug und Spenden stehen im Reiter
 * „Beiträge“ (ContributionsTab.vue). Beide gehören zum Beitragsmodul.
 *
 * Nur ab Buchhalter (App.vue, visibleTabs): Akte und Liste zeigen Kontaktdaten
 * und unmaskierte IBANs, das Backend sperrt sie für Revisoren.
 */
export default {
	name: 'MembersTab',
	components: { NcButton, NcIconSvgWrapper, MembersList, AnniversariesPanel, MemberStatisticsPanel },
	props: {
		membersView: { type: String, required: true },
		isMobile: { type: Boolean, default: false },
	},

	emits: ['update:members-view', 'manage-assignments', 'show-claims', 'donor-created'],

	setup() {
		const { state, openMember, closeMember } = useMemberPage()
		return { memberPage: state, openMember, closeMember, members: useMembers().state, memberFields: useMemberFields().state }
	},

	data() {
		return { mdiDownload, mdiTableArrowUp }
	},

	computed: {
		/** Der CSV-Knopf steht nur über einer Statistik mit Inhalt. */
		hasStatistics() {
			return this.membersView === 'statistics' && this.memberFields.memberFields.some((field) => field.showInStats)
		},

		statistics() { return memberStatistics(this.memberFields.memberFields, this.members.members) },

		statisticsCsvHref() { return csvDataUrl(memberStatisticsCsv(this.statistics)) },

		statisticsCsvName() { return `mitglieder-statistik-${clubToday()}.csv` },
	},

	watch: {
		// Der CSV-Knopf macht die Leiste schmaler.
		hasStatistics() { this.$nextTick(this.revealActiveTab) },

		membersView: {
			immediate: true,
			handler() { this.$nextTick(this.revealActiveTab) },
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
		 * „Mitgliederliste“ auf der Seite selbst fragt nach.
		 */
		showView(view) {
			if (view === this.membersView || !this.memberPage.dirty) { this.closeMember() }
			this.$emit('update:members-view', view)
		},

		/** Von einem Wert der Statistik zu den Mitgliedern dahinter. */
		async showFieldValue(fieldId, value) {
			if (!await this.closeMember()) { return }
			this.$refs.membersList.showFieldValue(fieldId, value)
			this.$emit('update:members-view', 'list')
		},
	},
}
</script>
