<template>
	<div class="vbh-reductionbox" data-testid="member-reduction">
		<h4 class="vbh-reductionbox-title">
			{{ t('Nachweis für die Ermäßigung') }}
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

		<!-- Prüfen: Dokument ansehen, Ende wählen, bestätigen. Dieselbe Maske ändert später das Ende. -->
		<div v-if="reviewing" class="vbh-reductionbox-review">
			<ol class="vbh-reductionbox-steps">
				<li>
					<NcButton
						v-if="reduction.proof"
						variant="secondary"
						:href="documentUrl"
						target="_blank">
						{{ t('Dokument ansehen') }}
					</NcButton>
					<span class="vbh-hint">{{ reduction.proof ? reduction.proof.fileName : '' }}</span>
				</li>
				<li>
					<fieldset class="vbh-fieldset-reset">
						<legend>{{ t('Bis wann gilt die Ermäßigung?') }}</legend>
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
				</li>
			</ol>
			<div v-if="!rejecting" class="vbh-reductionbox-actions">
				<NcButton variant="primary" :disabled="busy || (!unlimited && !validUntil)" @click="approve">
					{{ t('Ermäßigung bestätigen') }}
				</NcButton>
				<NcButton v-if="reduction.state === 'pruefen'" variant="tertiary" @click="rejecting = true">
					{{ t('Nachweis ablehnen …') }}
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
						{{ t('Nachweis ablehnen') }}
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
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import ProofUploadButton from './ProofUploadButton.vue'
import api from '../api.js'
import { useFeeStatus } from '../composables/useFeeStatus.js'
import { amountWithUnit } from '../lib/amountBasis.js'
import { clubToday } from '../lib/clubTime.js'
import { errMsg, formatDate, formatMoney } from '../lib/format.js'
import { endSuggestions, reductionStatus } from '../lib/reduction.js'

/** Der Ermäßigungsnachweis auf der Mitglieder-Seite: prüfen, Ende setzen, ablehnen, für das Mitglied hochladen. */
export default {
	name: 'MemberReductionBox',
	components: { NcButton, NcCheckboxRadioSwitch, ProofUploadButton },
	props: {
		/** Eintrag aus GET /reductions */
		reduction: { type: Object, required: true },
		readonly: { type: Boolean, default: false },
	},

	setup() {
		return { loadFeeStatus: useFeeStatus().load }
	},

	data() {
		return { busy: false, editing: false, rejecting: false, reason: '', validUntil: '', unlimited: false }
	},

	computed: {
		status() { return reductionStatus(this.reduction) },

		reviewing() { return !this.readonly && (this.reduction.state === 'pruefen' || this.editing) },

		canEditEnd() { return ['anerkannt', 'laeuft_ab'].includes(this.reduction.state) && this.reduction.proof !== null },

		documentUrl() { return this.reduction.proof ? api.reductionProofUrl(this.reduction.proof.id) : null },

		normalAmount() { return amountWithUnit(formatMoney(this.reduction.normalAmountCents / 100), this.reduction.annual) },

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

		reload() { return this.loadFeeStatus({ force: true }) },

		approve() {
			return this.run(() => api.approveReductionProof(this.reduction.proof.id, { validUntil: this.unlimited ? null : this.validUntil, unlimited: this.unlimited }), this.t('Ermäßigung bestätigt.'))
		},

		reject() {
			return this.run(() => api.rejectReductionProof(this.reduction.proof.id, { reason: this.reason }), this.t('Nachweis abgelehnt.'))
		},

		async run(request, success) {
			if (this.busy) { return }
			this.busy = true
			try {
				const { data } = await request()
				await this.reload()
				this.reset()
				if (data.mail === 'sent') {
					showSuccess(this.t('{result} Das Mitglied hat eine Mail bekommen.', { result: success }))
				} else {
					showWarning(this.t('{result} Das Mitglied hat keine Mail bekommen, bitte selbst Bescheid geben.', { result: success }))
				}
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

.vbh-reductionbox-steps {
	margin: 0 0 12px;
	padding-inline-start: 20px;
	list-style: decimal;
}

.vbh-reductionbox-steps li {
	margin-bottom: 12px;
}

.vbh-reductionbox-steps .vbh-form {
	margin-top: 8px;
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
