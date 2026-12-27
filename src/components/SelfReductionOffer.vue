<template>
	<div class="vbh-selfoffer" data-testid="self-reduction-offer">
		<div v-if="offer.pending" class="vbh-hint vbh-hint--info">
			<p><strong>{{ t('Danke, Ihr Antrag ist angekommen.') }}</strong></p>
			<p>{{ tRaw('Sie haben die Ermäßigung „{group}“ beantragt. Der Vorstand prüft Ihren Nachweis. Sie bekommen eine Mail, bis dahin gilt Ihr bisheriger Beitrag.', { group: offer.pending.groupName }) }}</p>
			<ProofUploadButton
				:label="t('Andere Datei hochladen')"
				:upload="(form) => upload(form, offer.pending.groupId)"
				@uploaded="$emit('uploaded', $event)" />
		</div>
		<template v-else>
			<div v-if="offer.rejectReason" class="vbh-hint vbh-hint--warning">
				<p><strong>{{ t('Ihr Nachweis für die Ermäßigung reicht leider nicht aus.') }}</strong></p>
				<p>{{ tRaw('Grund: {reason}', { reason: offer.rejectReason }) }}</p>
			</div>
			<NcButton v-if="!open" variant="secondary" @click="open = true">
				{{ t('Ermäßigung beantragen') }}
			</NcButton>
			<div v-else class="vbh-selfoffer-form">
				<h6>{{ t('Ermäßigung beantragen') }}</h6>
				<fieldset v-if="offer.options.length > 1" class="vbh-fieldset-reset">
					<legend class="vbh-legend">
						{{ t('Was trifft auf Sie zu?') }}
					</legend>
					<NcCheckboxRadioSwitch
						v-for="option in offer.options"
						:key="option.groupId"
						v-model="selected"
						type="radio"
						:name="`vbh-reduction-${assignmentId}`"
						:value="String(option.groupId)">
						{{ optionLabel(option) }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<p v-else>
					<strong>{{ optionLabel(offer.options[0]) }}</strong>
				</p>
				<template v-if="chosen">
					<p v-if="chosen.proofHint">
						{{ tRaw('Als Nachweis gilt: {hint}', { hint: chosen.proofHint }) }}
					</p>
					<p class="vbh-hint">
						{{ t('PDF oder Foto, höchstens 20 MB. Der Vorstand prüft den Nachweis, erst danach ändert sich Ihr Beitrag.') }}
					</p>
				</template>
				<div class="vbh-selfoffer-actions">
					<ProofUploadButton
						v-if="chosen"
						variant="primary"
						:label="t('Nachweis auswählen')"
						:confirmLabel="t('Antrag absenden')"
						:upload="(form) => upload(form, chosen.groupId)"
						@uploaded="onUploaded" />
					<NcButton variant="tertiary" @click="open = false">
						{{ t('Abbrechen') }}
					</NcButton>
				</div>
			</div>
		</template>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import ProofUploadButton from './ProofUploadButton.vue'
import api from '../api.js'
import { amountWithUnit } from '../lib/amountBasis.js'
import { formatMoney } from '../lib/format.js'

/** „Mein Beitrag“ ohne Ermäßigung: eine beantragen, den Nachweis auswählen und absenden. */
export default {
	name: 'SelfReductionOffer',
	components: { NcButton, NcCheckboxRadioSwitch, ProofUploadButton },
	props: {
		assignmentId: { type: Number, required: true },
		/** `reductionOffer` aus GET /self/assignments */
		offer: { type: Object, required: true },
	},

	emits: ['uploaded'],

	data() {
		return { open: false, selected: '' }
	},

	computed: {
		chosen() {
			const { options } = this.offer
			return options.length === 1 ? options[0] : options.find((o) => String(o.groupId) === this.selected) ?? null
		},
	},

	methods: {
		optionLabel(option) { return `${option.groupName}: ${amountWithUnit(formatMoney(option.amountCents / 100), this.offer.annual)}` },

		upload(form, groupId) {
			form.append('groupId', groupId)
			return api.selfUploadReductionProof(this.assignmentId, form)
		},

		onUploaded(data) {
			this.open = false
			this.$emit('uploaded', data)
		},
	},
}
</script>

<style scoped>
.vbh-selfoffer {
	margin-top: 12px;
}

.vbh-selfoffer p {
	margin: 0 0 8px;
}

.vbh-selfoffer-form {
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
}

.vbh-selfoffer-form h6 {
	margin: 0 0 8px;
	font-weight: 600;
	font-size: 1em;
}

.vbh-selfoffer-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
