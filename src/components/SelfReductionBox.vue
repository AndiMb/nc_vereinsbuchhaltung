<template>
	<div class="vbh-hint vbh-selfreduction" :class="needsProof ? 'vbh-hint--warning' : 'vbh-hint--info'" data-testid="self-reduction">
		<p><strong>{{ headline }}</strong></p>
		<p v-for="line in lines" :key="line">
			{{ line }}
		</p>
		<ProofUploadButton
			v-if="button"
			:variant="button.variant"
			:label="button.label"
			:upload="upload"
			@uploaded="$emit('uploaded', $event)" />
	</div>
</template>

<script>
import ProofUploadButton from './ProofUploadButton.vue'
import api from '../api.js'
import { amountWithUnit } from '../lib/amountBasis.js'
import { formatDate, formatMoney } from '../lib/format.js'

/** „Mein Beitrag“ bei einer Ermäßigung: was gilt, was zu tun ist und bis wann. */
export default {
	name: 'SelfReductionBox',
	components: { ProofUploadButton },
	props: {
		assignmentId: { type: Number, required: true },
		reduction: { type: Object, required: true },
	},

	emits: ['uploaded'],

	computed: {
		needsProof() { return ['fehlt', 'laeuft_ab', 'abgelehnt'].includes(this.reduction.state) },

		button() {
			if (this.needsProof) { return { variant: 'primary', label: this.t('Nachweis hochladen') } }
			if (this.reduction.state === 'pruefen') { return { variant: 'secondary', label: this.t('Andere Datei hochladen') } }
			// Bestätigt: wer den nächsten Nachweis schon hat, muss nicht auf die Mail warten.
			return this.reduction.unlimited ? null : { variant: 'tertiary', label: this.t('Neuen Nachweis hochladen') }
		},

		headline() {
			switch (this.reduction.state) {
				case 'pruefen': return this.t('Danke, Ihr Nachweis ist angekommen.')
				case 'abgelehnt': return this.t('Ihr Nachweis reicht leider nicht aus. Bitte laden Sie einen neuen hoch.')
				case 'laeuft_ab': return this.t('Ihre Ermäßigung läuft am {date} ab. Bitte laden Sie einen neuen Nachweis hoch.', { date: formatDate(this.reduction.validUntil) })
				case 'anerkannt': return this.reduction.unlimited
					? this.t('Ihre Ermäßigung ist bestätigt.')
					: this.t('Ihre Ermäßigung ist bestätigt und gilt bis zum {date}.', { date: formatDate(this.reduction.validUntil) })
				default: return this.t('Für Ihren ermäßigten Beitrag fehlt noch ein Nachweis.')
			}
		},

		lines() {
			if (this.reduction.state === 'pruefen') {
				return [this.t('Der Vorstand prüft ihn. Sie bekommen eine Mail, bis dahin bleibt Ihr Beitrag ermäßigt.')]
			}
			if (this.reduction.state === 'anerkannt') {
				return this.reduction.unlimited ? [] : [this.t('Sie müssen nichts tun. Rechtzeitig vorher bekommen Sie eine Mail. Haben Sie schon einen neuen Nachweis, können Sie ihn jederzeit hochladen.')]
			}
			return [
				this.reduction.rejectReason ? this.tRaw('Grund: {reason}', { reason: this.reduction.rejectReason }) : null,
				this.reduction.proofHint ? this.tRaw('Als Nachweis gilt: {hint}', { hint: this.reduction.proofHint }) : null,
				this.reduction.deadline
					? this.tRaw('Bitte bis zum {date}. Sonst gilt danach der normale Beitrag „{group}“: {amount}.', {
							date: formatDate(this.reduction.deadline),
							group: this.reduction.normalGroupName,
							amount: amountWithUnit(formatMoney(this.reduction.normalAmountCents / 100), this.reduction.annual),
						})
					: null,
				this.t('PDF oder Foto, höchstens 20 MB.'),
			].filter(Boolean)
		},
	},

	methods: {
		upload(form) { return api.selfUploadReductionProof(this.assignmentId, form) },
	},
}
</script>

<style scoped>
.vbh-selfreduction {
	margin-bottom: 12px;
}

.vbh-selfreduction p {
	margin: 0 0 8px;
}
</style>
