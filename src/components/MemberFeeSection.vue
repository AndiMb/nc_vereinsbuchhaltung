<template>
	<section class="vbh-akte-section">
		<h3 class="vbh-modal-subtitle">
			{{ t('Beitrag') }}
		</h3>
		<p v-if="!fees.length" class="vbh-hint">
			{{ t('Kein laufender Beitrag.') }}
		</p>
		<div v-for="fee in fees" :key="fee.assignment.id" class="vbh-memberfee">
			<dl class="vbh-dl vbh-memberfee-facts">
				<div>
					<dt>{{ t('Beitragsgruppe') }}</dt>
					<dd>{{ fee.groupName }}</dd>
				</div>
				<div>
					<dt>{{ t('Betrag') }}</dt>
					<dd>{{ fee.view.free ? t('beitragsfrei') : `${formatMoney(fee.view.amount)} · ${fee.view.frequencyLabel}` }}</dd>
				</div>
				<div v-if="!fee.view.free">
					<dt>{{ t('Zahlungsart') }}</dt>
					<dd>{{ fee.assignment.paymentMethod === 'direct_debit' ? t('Lastschrift') : t('Überweisung') }}</dd>
				</div>
				<div>
					<dt>{{ t('Zustand') }}</dt>
					<dd><span class="vbh-status" :class="`vbh-status--${fee.view.statusTone}`">{{ fee.view.statusLabel }}</span></dd>
				</div>
			</dl>
			<div v-if="!member.redactedAt" class="vbh-memberfee-actions">
				<NcButton variant="secondary" @click="$emit('change-fee', fee.assignment, 'fee')">
					{{ t('Beitrag ändern') }}
				</NcButton>
				<NcButton variant="tertiary" @click="$emit('change-fee', fee.assignment, 'group')">
					{{ t('Beitragsgruppe wechseln') }}
				</NcButton>
			</div>
			<MemberReductionBox
				v-if="fee.reduction"
				:reduction="fee.reduction"
				:readonly="!!member.redactedAt"
				@changed="loadClaims" />
		</div>
		<NcButton v-if="!fees.length && !member.redactedAt" variant="secondary" @click="$emit('assign-fee')">
			{{ t('Beitrag zuweisen') }}
		</NcButton>

		<MemberPauseBox
			v-if="fees.length"
			:memberId="member.id"
			:readonly="!!member.redactedAt"
			@changed="loadClaims" />

		<h4 class="vbh-memberfee-claims">
			{{ t('Offene Forderungen') }}
		</h4>
		<p v-if="claimOverview.error" class="vbh-hint vbh-hint--warning">
			{{ claimOverview.error }}
		</p>
		<p v-else-if="claimOverview.loaded && !openClaims.length" class="vbh-hint">
			{{ t('Zurzeit ist nichts offen.') }}
		</p>
		<ul v-else class="vbh-memberfee-list">
			<li v-for="claim in openClaims" :key="claim.id">
				<span class="vbh-memberfee-what">
					{{ claim.description || claimTypeLabel(claim.type) }}
					<span v-if="claim.dueDate" class="vbh-hint">{{ claim.deferred ? t('gestundet bis {datum}', { datum: formatDate(claim.deferredUntil) }) : t('fällig {date}', { date: formatDate(claim.dueDate) }) }}</span>
				</span>
				<span class="vbh-pill" :class="claim.state === 'zurueckgegeben' ? 'vbh-pill--warning' : 'vbh-pill--quiet'">{{ claimStateLabel(claim.state) }}</span>
				<strong class="vbh-memberfee-amount">{{ formatMoney(claim.remainingCents / 100) }}</strong>
			</li>
		</ul>
		<NcButton v-if="claims.length" variant="tertiary" @click="$emit('show-claims')">
			{{ t('Alle Forderungen im Einzug anzeigen') }}
		</NcButton>
	</section>
</template>

<script>
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import MemberPauseBox from './MemberPauseBox.vue'
import MemberReductionBox from './MemberReductionBox.vue'
import { useAssignments } from '../composables/useAssignments.js'
import { useClaimOverview } from '../composables/useClaimOverview.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useFeeStatus } from '../composables/useFeeStatus.js'
import { claimTypeLabel, isUnsettled } from '../lib/claims.js'
import { clubToday } from '../lib/clubTime.js'
import { claimStateLabel } from '../lib/debitRun.js'
import { formatDate, formatMoney } from '../lib/format.js'
import { currentPause } from '../lib/memberPause.js'
import { assignmentView, isLiveAssignment } from '../lib/memberRow.js'

/**
 * Der Beitrag auf der Mitglieder-Seite: laufende und künftige Zuweisungen, dazu
 * was noch zu zahlen ist. Geladen hat alles schon die Mitgliederliste; die
 * Dialoge zum Ändern öffnet sie ebenfalls (MembersList.vue).
 */
export default {
	name: 'MemberFeeSection',
	components: { MemberPauseBox, MemberReductionBox, NcButton },
	props: {
		member: { type: Object, required: true },
	},

	emits: ['change-fee', 'assign-fee', 'show-claims'],

	setup() {
		const claimOverview = useClaimOverview()
		return {
			...toRefs(useAssignments().state),
			...toRefs(useContributionGroups().state),
			claimOverview: claimOverview.state,
			loadClaims: claimOverview.load,
			feeStatus: useFeeStatus().state,
		}
	},

	computed: {
		/** Spenden gehören nicht hierher, sie haben ihren eigenen Unterreiter. */
		fees() {
			const today = clubToday()
			const pause = currentPause(this.feeStatus.pauses.filter((p) => p.memberId === this.member.id), today.slice(0, 7))
			const donations = new Set(this.donationGroups.map((g) => g.id))
			return this.assignments
				.filter((a) => a.memberId === this.member.id && isLiveAssignment(a) && !donations.has(a.groupId))
				.sort((a, b) => a.validFrom.localeCompare(b.validFrom))
				.map((assignment) => ({
					assignment,
					view: assignmentView(assignment, today, pause),
					groupName: this.groups.find((g) => g.id === assignment.groupId)?.name ?? '–',
					reduction: this.feeStatus.reductions.find((r) => r.assignmentId === assignment.id) ?? null,
				}))
		},

		claims() { return this.claimOverview.claims.filter((c) => c.memberId === this.member.id) },

		openClaims() { return this.claims.filter(isUnsettled) },
	},

	methods: { claimStateLabel, claimTypeLabel, formatDate, formatMoney },
}
</script>

<style scoped>
.vbh-memberfee + .vbh-memberfee {
	margin-top: 16px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}

.vbh-memberfee-facts {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 12px 16px;
	margin: 0 0 12px;
}

.vbh-memberfee-facts dt {
	font-size: 0.9em;
}

.vbh-memberfee-facts dd {
	margin: 0;
}

.vbh-memberfee-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.vbh-memberfee-claims {
	margin: 20px 0 8px;
	font-weight: 600;
	font-size: 1em;
}

.vbh-memberfee-list {
	margin: 0 0 8px;
}

.vbh-memberfee-list li {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.vbh-memberfee-what {
	flex: 1 1 auto;
	min-width: 0;
	overflow-wrap: anywhere;
}

.vbh-memberfee-what .vbh-hint {
	display: block;
}

.vbh-memberfee-amount {
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}
</style>
