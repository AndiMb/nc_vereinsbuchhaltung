<template>
	<div class="vbh-donationplans">
		<div class="vbh-cardhead">
			<h4>{{ t('Regelmäßige Spenden') }}</h4>
			<div class="vbh-donationplans-actions">
				<NcButton variant="secondary" @click="$emit('newDonor')">
					{{ t('+ Externer Spender') }}
				</NcButton>
				<NcButton variant="primary" @click="open('create')">
					{{ t('+ Spende') }}
				</NcButton>
			</div>
		</div>
		<p class="vbh-hint">
			{{ t('Eine regelmäßige Spende wird wie ein Beitrag per Lastschrift eingezogen, mit demselben Mandat und in derselben Vorabinfo. Eine einmalige Spende legen Sie unter „Einzug“ → „Forderungen“ als Einzelforderung an.') }}
		</p>
		<p v-if="loaded && yearly" class="vbh-hint">
			{{ t('Laufende Spenden: {summe} im Jahr', { summe: euro(yearly) }) }}
		</p>
		<NcLoadingIcon v-if="!loaded" :size="32" :name="t('Wird geladen…')" />
		<NcEmptyContent
			v-else-if="!plans.length"
			:name="t('Noch keine regelmäßige Spende angelegt.')"
			:description="t('Spenden können Mitglieder und externe Spender. Wer per Lastschrift spendet, braucht ein SEPA-Mandat.')" />

		<div v-else-if="isMobile" class="vbh-cardlist">
			<div v-for="p in plans" :key="p.id" class="vbh-mcard">
				<div class="vbh-mcard-top">
					<span class="vbh-mcard-title vbh-namecell">
						<button type="button" class="vbh-linkbtn" @click="$emit('openMember', p.memberId)">{{ p.donorName }}</button>
						<span v-if="p.donorOnly" class="vbh-pill vbh-pill--quiet">{{ t('extern') }}</span>
						<span v-if="mandateMissing(p)" class="vbh-pill vbh-pill--warning">{{ t('kein Mandat') }}</span>
					</span>
					<span class="vbh-mcard-amount">{{ euro(p.intervalAmountCents) }}</span>
				</div>
				<div class="vbh-mcard-bottom">
					<span class="vbh-mcard-accounts">{{ intervalLabel(p.intervalMonths) }} · {{ t('ab {datum}', { datum: formatDate(p.validFrom) }) }}</span>
					<span class="vbh-status" :class="`vbh-status--${statusTone(p)}`">{{ statusLabel(p) }}</span>
				</div>
				<div v-if="isLive(p)" class="vbh-mcard-actions">
					<NcButton variant="tertiary" size="small" @click="open('edit', p)">
						{{ t('Ändern') }}
					</NcButton>
					<NcButton variant="tertiary" size="small" @click="open('end', p)">
						{{ t('Beenden') }}
					</NcButton>
				</div>
			</div>
		</div>

		<div v-else class="vbh-tablecard">
			<table class="vbh-table">
				<thead>
					<tr>
						<th>{{ t('Spender') }}</th>
						<th class="num">
							{{ t('Betrag je Einzug') }}
						</th>
						<th>{{ t('Turnus') }}</th>
						<th>{{ t('Zahlungsart') }}</th>
						<th>{{ t('Erster Einzug') }}</th>
						<th>{{ t('Gültig bis') }}</th>
						<th>{{ t('Status') }}</th>
						<th class="vbh-col-rowactions" />
					</tr>
				</thead>
				<tbody>
					<tr v-for="p in plans" :key="p.id">
						<td>
							<div class="vbh-namecell">
								<button
									type="button"
									class="vbh-linkbtn"
									:aria-label="`${t('Akte öffnen')}: ${p.donorName}`"
									@click="$emit('openMember', p.memberId)">
									{{ p.donorName }}
								</button>
								<span v-if="p.donorOnly" class="vbh-pill vbh-pill--quiet">{{ t('extern') }}</span>
							</div>
							<small v-if="donationGroups.length > 1" class="vbh-hint">{{ p.groupName }}</small>
						</td>
						<td class="num nowrap">
							{{ euro(p.intervalAmountCents) }}
						</td>
						<td>{{ intervalLabel(p.intervalMonths) }}</td>
						<td>
							{{ p.paymentMethod === 'direct_debit' ? t('Lastschrift') : t('Überweisung') }}
							<span v-if="mandateMissing(p)" class="vbh-pill vbh-pill--warning" :title="t('Ohne aktives Mandat wird nichts eingezogen. Ein Klick auf den Namen öffnet die Akte.')">{{ t('kein Mandat') }}</span>
						</td>
						<td class="nowrap">
							{{ formatDate(p.validFrom) }}
						</td>
						<td class="nowrap">
							{{ p.validTo ? formatDate(p.validTo) : '–' }}
						</td>
						<td>
							<span class="vbh-status" :class="`vbh-status--${statusTone(p)}`">{{ statusLabel(p) }}</span>
						</td>
						<td class="nowrap right">
							<NcActions v-if="isLive(p)" :forceMenu="true">
								<NcActionButton closeAfterClick @click="open('edit', p)">
									<template #icon>
										<NcIconSvgWrapper :path="mdiCashEdit" :size="16" />
									</template>
									{{ t('Spende ändern') }}
								</NcActionButton>
								<NcActionButton closeAfterClick @click="open('end', p)">
									<template #icon>
										<NcIconSvgWrapper :path="mdiCalendarRemove" :size="16" />
									</template>
									{{ t('Spende beenden') }}
								</NcActionButton>
							</NcActions>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<DonationPlanDialog
			v-if="dialogMode"
			:show="dialogMode !== null"
			:mode="dialogMode"
			:plan="dialogPlan"
			@close="dialogMode = null"
			@update:show="dialogMode = $event ? dialogMode : null"
			@saved="onSaved" />
	</div>
</template>

<script>
import { mdiCalendarRemove, mdiCashEdit } from '@mdi/js'
import { toRef, toRefs } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import DonationPlanDialog from './DonationPlanDialog.vue'
import { useAssignments } from '../composables/useAssignments.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useDonationPlans } from '../composables/useDonationPlans.js'
import { yearlyCents } from '../lib/donationPlans.js'
import { formatDate, formatMoney } from '../lib/format.js'
import { intervalLabel } from '../lib/frequency.js'
import { assignmentStatusLabel, assignmentStatusTone, isLiveAssignment } from '../lib/memberRow.js'

/**
 * Unterreiter „Spenden“ (#406): regelmäßige Spenden von Mitgliedern und
 * externen Spendern. Die Akte eines Spenders (Mandat, Kontaktdaten) und seine
 * Aufnahme gehören zur Mitgliederliste, deshalb gehen `openMember` und
 * `newDonor` nach oben (ContributionsTab.vue). Bestätigungen und einzelne
 * Spendenbuchungen stehen dagegen unter „Zuwendungen“ (DonationsPanel.vue).
 */
export default {
	name: 'DonationPlansPanel',
	components: { DonationPlanDialog, NcActionButton, NcActions, NcButton, NcEmptyContent, NcIconSvgWrapper, NcLoadingIcon },
	props: {
		isMobile: { type: Boolean, default: false },
	},

	emits: ['newDonor', 'openMember'],

	setup() {
		const donations = useDonationPlans()
		const groups = useContributionGroups()
		return {
			...toRefs(donations.state),
			loadDonationPlans: donations.loadDonationPlans,
			donationGroups: toRef(groups.state, 'donationGroups'),
			loadContributionGroups: groups.loadContributionGroups,
			loadAssignments: useAssignments().loadAssignments,
		}
	},

	data() {
		return { mdiCalendarRemove, mdiCashEdit, dialogMode: null, dialogPlan: null }
	},

	computed: {
		yearly() { return yearlyCents(this.plans) },
	},

	async mounted() {
		await Promise.all([this.loadDonationPlans(), this.loadContributionGroups()])
	},

	methods: {
		formatDate,
		intervalLabel,
		euro: (cents) => formatMoney(cents / 100),
		isLive: (p) => isLiveAssignment(p),
		statusLabel: (p) => assignmentStatusLabel(p),
		statusTone: (p) => assignmentStatusTone(p),
		mandateMissing: (p) => p.missingMandate && isLiveAssignment(p),

		open(mode, plan = null) {
			this.dialogPlan = plan
			this.dialogMode = mode
		},

		/** Die erste Spende legt ihre Gruppe an, deshalb auch die Gruppen neu laden. */
		async onSaved() {
			this.dialogMode = null
			await Promise.all([
				this.loadDonationPlans({ force: true }),
				this.loadContributionGroups({ force: true }),
				this.loadAssignments({ force: true }),
			])
		},
	},
}
</script>

<style scoped>
.vbh-cardhead {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-bottom: 8px;
}

.vbh-cardhead h4 {
	margin: 0;
}

.vbh-donationplans-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
