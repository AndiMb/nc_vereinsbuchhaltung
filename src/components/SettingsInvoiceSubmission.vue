<template>
	<div v-if="loaded" class="vbh-card vbh-invsettings">
		<h4>{{ t('Rechnungen einreichen') }}</h4>
		<p class="vbh-hint">
			{{ t('Ausgewählte Nextcloud-Nutzer, etwa Projektverantwortliche, reichen unbezahlte Rechnungen mit Dokumenten und Projektvermerk ein. Der Verein prüft sie und überweist direkt an den Rechnungssteller. Eine Rolle oder ein Mitgliedseintrag ist dafür nicht nötig.') }}
		</p>
		<SettingsToggle
			:modelValue="form.enabled"
			:disabled="saving"
			:label="t('Rechnungen einreichen aktivieren')"
			@update:modelValue="toggle">
			{{ t('Schaltet den Unterreiter „Rechnungen“ unter „Mein Bereich“ für die ausgewählten Nutzer und den Reiter „Auslagen“ unter „Buchungen“ für die Verwaltung ein. Ausgeschaltet kommen keine neuen Rechnungen herein; bestehende bleiben sichtbar und lassen sich weiter bearbeiten.') }}
		</SettingsToggle>
		<div class="vbh-invsettings-field">
			<NcSelect
				v-model="groupSelection"
				:inputLabel="t('Gruppen, die einreichen dürfen')"
				:options="groupOptions"
				label="label"
				multiple
				:placeholder="t('Gruppen wählen')" />
		</div>
		<div class="vbh-invsettings-field">
			<NcSelect
				v-model="userSelection"
				:inputLabel="t('Nutzer, die einreichen dürfen')"
				:options="userOptions"
				label="label"
				multiple
				:placeholder="t('Nutzer wählen')" />
		</div>
		<p class="vbh-hint">
			{{ t('Sie sehen nur das Formular und ihre eigenen Einreichungen, nichts aus der Buchhaltung. Auch Verwalter und Buchhalter reichen nur ein, wenn sie hier ausgewählt sind.') }}
		</p>
		<p v-if="form.enabled && !form.users.length && !form.groups.length" class="vbh-hint vbh-hint--warning" role="note">
			{{ t('Noch darf niemand einreichen: Wählen Sie mindestens eine Gruppe oder einen Nutzer.') }}
		</p>
		<div class="vbh-form">
			<label>{{ t('Freigaben je Rechnung') }}
				<input
					v-model.number="form.requiredApprovals"
					type="number"
					min="1"
					step="1"
					class="vbh-short">
			</label>
		</div>
		<p class="vbh-hint">
			{{ t('So viele verschiedene Verwalter müssen eine Rechnung freigeben, nie die Person, die sie eingereicht hat. Deshalb braucht es mindestens einen Verwalter mehr, als Freigaben nötig sind. Derzeit gibt es {count} Verwalter.', { count: approverCount }) }}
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
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import SettingsToggle from './SettingsToggle.vue'
import api from '../api.js'
import { useSettingsCardSave } from '../composables/useSettingsCardSave.js'
import { errMsg } from '../lib/format.js'
import { withPasswordConfirmation } from '../lib/passwordGate.js'

/**
 * Wer Rechnungen zur Zahlung einreichen darf (#498). Der Schalter wirkt sofort
 * und speichert die Auswahl mit. Die Auswahl vergibt Zugriff wie die Rollen,
 * deshalb fragt Nextcloud vor dem Speichern nach dem Passwort.
 */
export default {
	name: 'SettingsInvoiceSubmission',
	components: { NcButton, NcSelect, SettingsToggle },

	emits: ['active'],

	setup() {
		return useSettingsCardSave()
	},

	data() {
		return {
			loaded: false,
			form: { enabled: false, requiredApprovals: 1, users: [], groups: [] },
			approverCount: 0,
			allUsers: [],
			allGroups: [],
		}
	},

	computed: {
		groupOptions() { return this.allGroups.map((g) => ({ id: g.id, label: g.displayName })) },
		userOptions() { return this.allUsers.map((u) => ({ id: u.id, label: `${u.displayName} (${u.id})` })) },

		groupSelection: {
			get() { return this.selected(this.form.groups, this.groupOptions) },
			set(options) { this.form.groups = options.map((o) => o.id) },
		},

		userSelection: {
			get() { return this.selected(this.form.users, this.userOptions) },
			set(options) { this.form.users = options.map((o) => o.id) },
		},
	},

	async mounted() {
		try {
			const [settings, users, groups] = await Promise.all([api.invoiceSubmissionSettings(), api.listUsers(), api.listGroups()])
			this.allUsers = users.data
			this.allGroups = groups.data
			this.apply(settings.data)
			this.loaded = true
		} catch (e) {
			showError(errMsg(e, this.t('Die Einstellungen zum Einreichen von Rechnungen konnten nicht geladen werden.')))
		}
	},

	methods: {
		/** Auch eine Kennung, die nicht in der Liste steht, bleibt sichtbar und abwählbar. */
		selected(ids, options) {
			return ids.map((id) => options.find((o) => o.id === id) ?? { id, label: id })
		},

		apply({ approverCount, ...form }) {
			this.form = form
			this.approverCount = approverCount
			this.$emit('active', form.enabled)
		},

		async toggle(on) {
			this.form.enabled = on
			if (!await this.save()) { this.form.enabled = !on }
		},

		async save() {
			try {
				if (!await withPasswordConfirmation()) { return false }
			} catch (e) {
				this.error = errMsg(e, this.t('Speichern fehlgeschlagen'))
				return false
			}
			return this.run(
				() => (Number.isInteger(this.form.requiredApprovals) && this.form.requiredApprovals >= 1 ? null : this.t('Bitte eine ganze Zahl ab 1 angeben.')),
				async () => { this.apply((await api.saveInvoiceSubmissionSettings(this.form)).data) },
			)
		},
	},
}
</script>

<style scoped>
.vbh-invsettings-field :deep(.v-select) {
	width: 100%;
}

.vbh-invsettings-field {
	max-width: 560px;
	margin-block: 12px;
}
</style>
