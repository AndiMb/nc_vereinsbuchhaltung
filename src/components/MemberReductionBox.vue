<template>
	<div class="vbh-reductionbox" data-testid="member-reduction">
		<h4 class="vbh-reductionbox-title">
			{{ applied ? t('Antrag auf Ermäßigung') : t('Nachweis für die Ermäßigung') }}
		</h4>
		<p>
			<span class="vbh-status" :class="`vbh-status--${status.tone}`">{{ status.label }}</span>
			<a
				v-if="reduction.proof && !reviewing"
				class="vbh-reductionbox-file"
				:href="documentUrl"
				target="_blank"
				rel="noopener">{{ reduction.proof.fileName }}</a>
		</p>

		<p v-if="applied">
			{{ tRaw('Das Mitglied möchte von „{from}“ zu „{to}“ wechseln ({amount}). Mit dem Bestätigen ändert die App den Beitrag und schickt dem Mitglied eine Mail.', { from: reduction.normalGroupName, to: reduction.groupName, amount: reducedAmount }) }}
			<template v-if="reduction.effectiveFrom">
				{{ t('Wirkt ab {date}.', { date: formatDate(reduction.effectiveFrom) }) }}
			</template>
		</p>

		<!-- Prüfen: Dokument ansehen, Ende wählen, bestätigen. Dieselbe Maske ändert später das Ende. -->
		<div v-if="reviewing" class="vbh-reductionbox-review">
			<p v-if="reduction.proof" class="vbh-reductionbox-document">
				<NcButton variant="secondary" :href="documentUrl" target="_blank">
					{{ t('Dokument ansehen') }}
				</NcButton>
				<span class="vbh-hint">{{ reduction.proof.fileName }}</span>
			</p>
			<fieldset v-if="!rejecting" class="vbh-fieldset-reset">
				<legend class="vbh-legend">
					{{ t('Bis wann gilt die Ermäßigung?') }}
				</legend>
				<div class="vbh-reductionbox-actions">
					<NcButton
						v-for="end in suggestions"
						:key="end.date"
						size="small"
						variant="secondary"
						:pressed="!unlimited && validUntil === end.date"
						@update:pressed="chooseEnd(end.date)">
						{{ end.label }}
					</NcButton>
				</div>
				<div class="vbh-form">
					<label>{{ t('anderes Datum') }}
						<input
							v-model="validUntil"
							type="date"
							:min="today"
							:disabled="unlimited">
					</label>
					<NcCheckboxRadioSwitch v-model="unlimited" type="switch">
						{{ t('Gilt ohne Ablauf') }}
					</NcCheckboxRadioSwitch>
				</div>
			</fieldset>
			<p v-if="!rejecting && !endChosen" class="vbh-hint">
				{{ t('Bitte erst wählen, bis wann die Ermäßigung gilt.') }}
			</p>
			<div v-if="!rejecting" class="vbh-reductionbox-actions">
				<NcButton variant="primary" :disabled="busy || !endChosen" @click="approve">
					{{ t('Ermäßigung bestätigen') }}
				</NcButton>
				<NcButton v-if="pending" variant="tertiary" @click="rejecting = true">
					{{ applied ? t('Antrag ablehnen …') : t('Nachweis ablehnen …') }}
				</NcButton>
				<NcButton v-else variant="tertiary" @click="editing = false">
					{{ t('Abbrechen') }}
				</NcButton>
			</div>
			<form v-else @submit.prevent="reject">
				<label class="vbh-reductionbox-reason">{{ t('Warum reicht der Nachweis nicht?') }}
					<textarea
						v-model="reason"
						rows="2"
						maxlength="1000"
						:placeholder="t('z. B. Die Bescheinigung gilt für das letzte Semester.')" />
				</label>
				<p class="vbh-hint">
					{{ t('Das Mitglied bekommt den Grund per Mail und kann einen neuen Nachweis hochladen.') }}
				</p>
				<div class="vbh-reductionbox-actions">
					<NcButton type="submit" variant="error" :disabled="busy || !reason.trim()">
						{{ applied ? t('Antrag ablehnen') : t('Nachweis ablehnen') }}
					</NcButton>
					<NcButton variant="tertiary" @click="rejecting = false">
						{{ t('Abbrechen') }}
					</NcButton>
				</div>
			</form>
		</div>

		<template v-else>
			<p v-if="reduction.deadline" class="vbh-hint">
				{{ tRaw('Ohne neuen Nachweis gilt nach dem {date} automatisch „{group}“ ({amount}).', { date: formatDate(reduction.deadline), group: reduction.normalGroupName, amount: normalAmount }) }}
			</p>
			<p v-else-if="reduction.state === 'fehlt'" class="vbh-hint">
				{{ t('Das Mitglied wird automatisch per Mail um den Nachweis gebeten, spätestens morgen.') }}
			</p>
			<div v-if="!readonly" class="vbh-reductionbox-actions">
				<ProofUploadButton :label="t('Nachweis hochladen')" :upload="upload" @uploaded="reload" />
				<NcButton v-if="canEditEnd" variant="tertiary" @click="openEdit">
					{{ t('Ende ändern') }}
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import ProofUploadButton from './ProofUploadButton.vue'
import api from '../api.js'
import { useAssignments } from '../composables/useAssignments.js'
import { useFeeStatus } from '../composables/useFeeStatus.js'
import { amountWithUnit } from '../lib/amountBasis.js'
import { clubToday } from '../lib/clubTime.js'
import { errMsg, formatDate, formatMoney } from '../lib/format.js'
import { showMailOutcome } from '../lib/mailOutcome.js'
import { awaitsReview, endSuggestions, reductionStatus } from '../lib/reduction.js'

/** Der Ermäßigungsnachweis auf der Mitglieder-Seite: prüfen, Ende setzen, ablehnen, für das Mitglied hochladen. */
export default {
	name: 'MemberReductionBox',
	components: { NcButton, NcCheckboxRadioSwitch, ProofUploadButton },
	props: {
		/** Eintrag aus GET /reductions */
		reduction: { type: Object, required: true },
		readonly: { type: Boolean, default: false },
	},

	emits: ['changed'],

	setup() {
		return { loadFeeStatus: useFeeStatus().load, loadAssignments: useAssignments().loadAssignments }
	},

	data() {
		return { busy: false, editing: false, rejecting: false, reason: '', validUntil: '', unlimited: false }
	},

	computed: {
		status() { return reductionStatus(this.reduction) },

		/** Das Mitglied zahlt noch den normalen Beitrag und hat die Ermäßigung selbst beantragt. */
		applied() { return this.reduction.state === 'beantragt' },

		pending() { return awaitsReview(this.reduction) },

		reviewing() { return !this.readonly && (this.pending || this.editing) },

		canEditEnd() { return ['anerkannt', 'laeuft_ab'].includes(this.reduction.state) && this.reduction.proof !== null },

		documentUrl() { return this.reduction.proof ? api.reductionProofUrl(this.reduction.proof.id) : null },

		normalAmount() { return amountWithUnit(formatMoney(this.reduction.normalAmountCents / 100), this.reduction.annual) },

		reducedAmount() { return amountWithUnit(formatMoney(this.reduction.reducedAmountCents / 100), this.reduction.annual) },

		endChosen() { return this.unlimited || !!this.validUntil },

		suggestions() { return endSuggestions() },

		today() { return clubToday() },
	},

	watch: {
		'reduction.proof.id': function() { this.reset() },
		'reduction.assignmentId': function() { this.reset() },
	},

	methods: {
		formatDate,

		reset() {
			Object.assign(this, { editing: false, rejecting: false, reason: '', validUntil: '', unlimited: false })
		},

		chooseEnd(date) {
			this.unlimited = false
			this.validUntil = date
		},

		openEdit() {
			this.validUntil = this.reduction.validUntil ?? ''
			this.unlimited = this.reduction.unlimited
			this.editing = true
		},

		upload(form) { return api.uploadReductionProof(this.reduction.assignmentId, form) },

		/** Mit einem bestätigten Antrag ändern sich auch Beitragsgruppe und offene Forderungen. */
		async reload() {
			await Promise.all([this.loadFeeStatus({ force: true }), this.loadAssignments({ force: true })])
			this.$emit('changed')
		},

		approve() {
			return this.run(() => api.approveReductionProof(this.reduction.proof.id, { validUntil: this.unlimited ? null : this.validUntil, unlimited: this.unlimited }), this.t('Ermäßigung bestätigt.'))
		},

		reject() {
			return this.run(() => api.rejectReductionProof(this.reduction.proof.id, { reason: this.reason }), this.applied ? this.t('Antrag abgelehnt.') : this.t('Nachweis abgelehnt.'))
		},

		async run(request, success) {
			if (this.busy) { return }
			this.busy = true
			try {
				const { data } = await request()
				await this.reload()
				this.reset()
				showMailOutcome(data.mail, success)
			} catch (e) {
				showError(errMsg(e, this.t('Das konnte nicht gespeichert werden')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-reductionbox {
	margin-top: 16px;
}

.vbh-reductionbox-title {
	margin: 0 0 8px;
	font-weight: 600;
	font-size: 1em;
}

.vbh-reductionbox p {
	margin: 0 0 8px;
}

.vbh-reductionbox-file {
	margin-inline-start: 12px;
	text-decoration: underline;
	overflow-wrap: anywhere;
}

.vbh-reductionbox-review {
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
}

.vbh-reductionbox-document {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px;
}

.vbh-reductionbox-review .vbh-form {
	margin: 8px 0 12px;
}

.vbh-reductionbox-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.vbh-reductionbox-reason textarea {
	display: block;
	width: 100%;
	margin-top: 4px;
}
</style>
