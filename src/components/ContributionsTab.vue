<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div class="vbh-subtabs">
				<button v-if="canWrite" :class="{ active: contribView === 'members' }" @click="$emit('update:contrib-view', 'members')">
					{{ t('Mitglieder') }}
				</button>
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
			<div v-if="canWrite && contribView === 'members'" class="vbh-sectiontop-actions">
				<NcButton variant="secondary" @click="$refs.membersList.openFieldsDialog()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiFormTextbox" :size="20" />
					</template>
					{{ t('Zusatzfelder') }}
				</NcButton>
				<NcButton variant="secondary" @click="$refs.membersList.openImportDialog()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiTableArrowUp" :size="20" />
					</template>
					{{ t('Liste einlesen') }}
				</NcButton>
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
				@newDonor="newDonor"
				@openMember="openMember" />
		</div>
	</div>
</template>

<script>
import { mdiFormTextbox, mdiTableArrowUp } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import ContributionGroupsPanel from './ContributionGroupsPanel.vue'
import DonationPlansPanel from './DonationPlansPanel.vue'
import EinzugPanel from './EinzugPanel.vue'
import MembersList from './MembersList.vue'
import { useMemberAkteRequest } from '../composables/useMemberAkteRequest.js'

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
 * sieht die Beiträge-Sektion gar nicht“), Mitglieder, Beitragsgruppen und Spenden
 * bleiben ab Buchhalter (Backend-Gate in den jeweiligen Controllern); ein
 * Revisor bekommt deshalb nur „Einzug“. Rechtevergabe bleibt Verwaltern
 * vorbehalten.
 */
export default {
	name: 'ContributionsTab',
	components: { NcButton, NcIconSvgWrapper, MembersList, EinzugPanel, ContributionGroupsPanel, DonationPlansPanel },
	props: {
		contribView: { type: String, required: true },
		/** „+ → Mitglied“ im Kopf der App: `n` zählt hoch, dann öffnet sich der Aufnahme-Dialog. */
		newMemberRequest: { type: Object, default: () => ({ n: 0 }) },
		isMobile: { type: Boolean, default: false },
		canWrite: { type: Boolean, default: false },
	},

	emits: ['update:contrib-view', 'request-handled'],

	setup() {
		return { requestMemberAkte: useMemberAkteRequest().requestMemberAkte }
	},

	data() {
		return { mdiFormTextbox, mdiTableArrowUp }
	},

	watch: {
		newMemberRequest() {
			this.openPendingMemberDialog()
		},

		// Ohne Schreibrecht gibt es nur den Einzug-Unterreiter: eine Adresse
		// wie /contributions (Vorgabe „Mitglieder“) oder /contributions/groups
		// führt dort hin, statt in eine leere Fläche.
		contribView: {
			immediate: true,
			handler(view) {
				if (!this.canWrite && view !== 'batch') { this.$emit('update:contrib-view', 'batch') }
			},
		},
	},

	mounted() {
		// Der Reiter wird erst beim ersten Besuch aufgebaut: eine Anfrage, die ihn
		// erst oeffnet („+ → Mitglied“), kommt vor dem Watcher an.
		this.openPendingMemberDialog()
	},

	methods: {
		/** Akte eines Spenders: sie gehört zur Mitgliederliste, auch bei externen Spendern (#406). */
		openMember(memberId) {
			this.$emit('update:contrib-view', 'members')
			this.requestMemberAkte(memberId)
		},

		/** Der Aufnahme-Dialog (mit Mandat) gehört zur Mitgliederliste; danach geht es zurück zu den Spenden. */
		newDonor() {
			this.$emit('update:contrib-view', 'members')
			this.$nextTick(() => this.$refs.membersList?.openMemberDialog({ donorOnly: true }))
		},

		/** Einmalig: nach dem Abarbeiten meldet der Reiter die Anfrage als erledigt, ein neu aufgebauter Reiter oeffnet nichts mehr. */
		openPendingMemberDialog() {
			if (this.newMemberRequest.n <= 0) { return }
			this.$emit('request-handled')
			if (!this.canWrite) { return }
			this.$nextTick(() => this.$refs.membersList?.openMemberDialog())
		},
	},
}
</script>
