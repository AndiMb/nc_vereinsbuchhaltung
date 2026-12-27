<template>
	<NcModal
		labelId="vbh-modal-title-periodclose"
		size="normal"
		:noClose="closing"
		@close="$emit('close')">
		<div class="vbh-modal-inner" data-testid="period-close-dialog">
			<h2 id="vbh-modal-title-periodclose" class="vbh-modal-title">
				{{ tRaw('Zeitraum {label} abschließen', { label: period.label }) }}
			</h2>
			<NcLoadingIcon v-if="!check && !checkFailed" :size="32" :name="t('Wird geprüft…')" />
			<template v-else>
				<NcNoteCard v-if="checkFailed" type="warning">
					{{ t('Ob noch etwas offen ist, ließ sich nicht prüfen. Bitte sehen Sie vor dem Abschließen selbst nach.') }}
				</NcNoteCard>
				<NcNoteCard v-if="check?.unassigned" type="warning" data-testid="period-close-unassigned">
					<p>{{ n('%n Bankumsatz ist noch nicht zugeordnet und fehlt im Kassenbericht. Nach dem Abschluss lässt er sich nicht mehr zuordnen.', '%n Bankumsätze sind noch nicht zugeordnet und fehlen im Kassenbericht. Nach dem Abschluss lassen sie sich nicht mehr zuordnen.', check.unassigned) }}</p>
					<p><a :href="unassignedUrl">{{ t('Zu „Zuzuordnen“') }}</a></p>
				</NcNoteCard>
				<NcNoteCard v-if="check?.running" type="warning" data-testid="period-close-running">
					{{ t('Der Zeitraum läuft noch bis {date}. Weitere Buchungen darin sind nach dem Abschluss nicht mehr möglich.', { date: formatDate(period.endDate) }) }}
				</NcNoteCard>
				<NcNoteCard v-if="check?.withoutReceipt" type="info" data-testid="period-close-receipts">
					{{ n('%n Buchung hat keinen Beleg. Nach dem Abschluss lässt sich keiner mehr anhängen.', '%n Buchungen haben keinen Beleg. Nach dem Abschluss lassen sich keine mehr anhängen.', check.withoutReceipt) }}
				</NcNoteCard>
				<NcNoteCard v-if="check && !check.unassigned && !check.running && !check.withoutReceipt" type="success">
					{{ t('Alle Bankumsätze sind zugeordnet, und jede Buchung hat einen Beleg.') }}
				</NcNoteCard>
				<p>
					{{ tRaw('Der Zeitraum {label} ({from} – {to}) wird festgeschrieben: Buchungen, Belege und Zuordnungen dieses Zeitraums können danach nicht mehr geändert werden. Ein Verwalter kann ihn bei Bedarf wiedereröffnen.', { label: period.label, from: formatDate(period.startDate), to: formatDate(period.endDate) }) }}
				</p>
			</template>
			<div class="vbh-modal-actions">
				<NcButton variant="secondary" :disabled="closing" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="closing || (!check && !checkFailed)" @click="$emit('confirm')">
					{{ hasWarning ? t('Trotzdem abschließen') : t('Abschließen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import api from '../api.js'
import { formatDate } from '../lib/format.js'

/**
 * Rückfrage vor dem Abschluss eines Geschäftsjahres: nennt, was noch offen ist
 * (PeriodCloseCheck). Verhindert nichts – offene Umsätze können Absicht sein.
 */
export default {
	name: 'PeriodCloseDialog',
	components: { NcButton, NcLoadingIcon, NcModal, NcNoteCard },
	props: {
		period: { type: Object, required: true },
		// Der Abschluss läuft: beide Knöpfe gesperrt
		closing: { type: Boolean, default: false },
	},

	emits: ['close', 'confirm'],

	data() {
		return { check: null, checkFailed: false }
	},

	computed: {
		hasWarning() { return this.checkFailed || !!this.check?.unassigned || !!this.check?.running },
		unassignedUrl() { return generateUrl('/apps/vereinsbuchhaltung/bookings/unassigned') },
	},

	async mounted() {
		try {
			const { data } = await api.periodCloseCheck(this.period.id)
			this.check = data
		} catch {
			this.checkFailed = true
		}
	},

	methods: { formatDate },
}
</script>

<style scoped>
a { text-decoration: underline; }
</style>
