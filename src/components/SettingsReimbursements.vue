<template>
	<template v-if="loaded">
		<div class="vbh-card">
			<h4>{{ t('Auslagenerstattung') }}</h4>
			<p class="vbh-hint">
				{{ t('Mitglieder reichen privat verauslagte Ausgaben mit Beleg ein. Verwalter geben sie frei; erst wenn genügend verschiedene Verwalter zugestimmt haben, entsteht ein offener Posten zur Überweisung. Jeder Schritt steht in der Historie des Antrags.') }}
			</p>
			<SettingsToggle
				:modelValue="enabled"
				:disabled="saving"
				:label="t('Auslagenerstattung aktivieren')"
				@update:modelValue="toggle">
				{{ t('Schaltet den Unterreiter „Auslagen“ unter „Mein Bereich“ für Mitglieder und den Reiter „Auslagen“ unter „Buchungen“ für die Verwaltung ein. Ausgeschaltet können keine neuen Anträge eingereicht werden; bestehende bleiben sichtbar und lassen sich weiter bearbeiten.') }}
			</SettingsToggle>
			<div class="vbh-form">
				<label>{{ t('Nötige Freigaben') }}
					<input
						v-model.number="requiredApprovals"
						type="number"
						min="1"
						step="1"
						class="vbh-short">
				</label>
			</div>
			<p class="vbh-hint">
				{{ t('So viele verschiedene Verwalter müssen einen Antrag freigeben. Den eigenen Antrag kann niemand freigeben; deshalb braucht es mindestens eine Person mehr, als Freigaben nötig sind. Derzeit gibt es {count} Verwalter.', { count: approverCount }) }}
				{{ t('Der Schalter wirkt sofort; eine geänderte Zahl übernimmt „Speichern“.') }}
			</p>
			<p v-if="tooFew" class="vbh-hint vbh-hint--warning" role="note">
				{{ t('Für {n} Freigaben braucht es mindestens {min} Verwalter. Vergeben Sie unter „Berechtigungen“ die Rolle Verwalter an weitere Personen oder verringern Sie die Zahl.', { n: requiredApprovals, min: requiredApprovals + 1 }) }}
			</p>
			<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<div class="vbh-form">
				<NcButton variant="primary" :disabled="saving" @click="save">
					{{ t('Speichern') }}
				</NcButton>
			</div>
		</div>

		<SettingsInvoiceSubmission @active="onInvoicesActive" />

		<!-- Ausgeschaltet gibt es keine neuen Anträge und damit keine neuen
		     Nummern; die Karte erscheint wieder, sobald der Schalter an ist. -->
		<div v-if="range && (enabled || invoicesEnabled)" class="vbh-card">
			<h4>{{ t('Auslagennummern') }}</h4>
			<p class="vbh-hint">
				{{ t('Jeder Antrag bekommt beim Einreichen eine fortlaufende Nummer. Sie steht im Verwendungszweck der Überweisung und ordnet den Kontoumsatz später der Auslage zu. Platzhalter: {JJJJ} (Jahr), {JJ} (zweistelliges Jahr), {MM} (Monat) und {NNNN} (Zähler, die Zahl der N bestimmt die Stellen). Bereits vergebene Nummern bleiben unverändert.') }}
			</p>
			<NumberRangeForm
				v-model="range"
				:saving="rangeSave.saving.value"
				:error="rangeSave.error.value"
				@save="saveRange" />
		</div>
	</template>
	<NcLoadingIcon v-else :size="24" />
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NumberRangeForm from './NumberRangeForm.vue'
import SettingsInvoiceSubmission from './SettingsInvoiceSubmission.vue'
import SettingsToggle from './SettingsToggle.vue'
import api from '../api.js'
import { useSettingsCardSave } from '../composables/useSettingsCardSave.js'

/**
 * Einstellungen der Auslagenerstattung (docs/specs/reimbursement-design.md §2):
 * Schalter, Zahl der nötigen Freigaben und das Muster der Auslagennummer. Schalter und Zahl werden
 * gemeinsam gespeichert, weil der Server beim Einschalten prüft, ob es genug
 * Verwalter für N+1 gibt - die Meldung dazu steht hier in der Karte.
 *
 * Der Schalter wirkt sofort (Modulschalter, wie beim Beitragsmodul) und
 * schickt dabei die eingetragene Zahl mit; scheitert das (zu wenige
 * Verwalter), springt er zurück und der Grund steht in der Karte. Die Zahl
 * allein übernimmt der Speichern-Knopf.
 */
export default {
	name: 'SettingsReimbursements',
	components: { NcButton, NcLoadingIcon, NumberRangeForm, SettingsInvoiceSubmission, SettingsToggle },

	emits: ['active'],

	setup() {
		// Zwei Karten, zwei Speichervorgänge: Fehler und Laufzustand je Karte getrennt.
		return { ...useSettingsCardSave(), rangeSave: useSettingsCardSave() }
	},

	data() {
		return {
			loaded: false,
			enabled: false,
			/** „Rechnungen einreichen“ (#498) vergibt Nummern aus demselben Kreis. */
			invoicesEnabled: false,
			requiredApprovals: 2,
			approverCount: 0,
			range: null,
		}
	},

	computed: {
		tooFew() {
			return this.enabled && this.approverCount < Number(this.requiredApprovals) + 1
		},
	},

	async mounted() {
		try {
			const [{ data }, { data: range }] = await Promise.all([api.getSettings({ withApprovers: 1 }), api.reimbursementNumberRange()])
			this.enabled = !!data.reimbursement_enabled
			this.requiredApprovals = Number(data.reimbursement_required_approvals) || 2
			this.approverCount = Number(data.reimbursement_approver_count) || 0
			this.range = range
			this.emitActive()
		} finally {
			this.loaded = true
		}
	},

	methods: {
		saveRange() {
			return this.rangeSave.run(() => null, async () => {
				const { data } = await api.saveReimbursementNumberRange({
					prefixPattern: this.range.prefixPattern,
					resetMode: this.range.resetMode,
					nextNo: this.range.nextNo || null,
				})
				this.range = data
			})
		},

		async toggle(on) {
			this.enabled = on
			if (!await this.save()) { this.enabled = !on }
			this.emitActive()
		},

		onInvoicesActive(on) {
			this.invoicesEnabled = on
			this.emitActive()
		},

		emitActive() { this.$emit('active', this.enabled || this.invoicesEnabled) },

		save() {
			return this.run(
				() => (Number.isInteger(this.requiredApprovals) && this.requiredApprovals >= 1 ? null : this.t('Bitte eine ganze Zahl ab 1 angeben.')),
				// Scheitert das Speichern (z. B. zu wenige Verwalter), steht der Grund des Servers in der Karte.
				async () => {
					await api.saveSettings({
						reimbursement_enabled: this.enabled ? '1' : '0',
						reimbursement_required_approvals: String(this.requiredApprovals),
					})
				},
			)
		},
	},
}
</script>
