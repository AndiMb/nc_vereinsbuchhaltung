<template>
	<div class="vbh-card">
		<p class="vbh-hint">
			{{ t('Diese Mail kündigt den Mitgliedern den nächsten Lastschrifteinzug an. Wann sie hinausgeht, legt der Vorabinfo-Vorlauf unter „Beiträge & SEPA“ fest. Einzelne Beitragsgruppen können einen eigenen Text bekommen (Beiträge → Beitragsgruppen → Bearbeiten).') }}
		</p>
		<template v-if="template">
			<PreNotificationFields
				v-model:address="form.address"
				v-model:subject="form.subject"
				v-model:body="form.body"
				:placeholders="template.placeholders" />
			<p v-if="template.isDefault" class="vbh-hint">
				{{ t('Noch keine eigene Vorlage gespeichert – es gilt der Standardtext.') }}
			</p>
			<div class="vbh-form">
				<label>{{ t('Änderungsfrist (Tage vor dem Einzug)') }}
					<input
						v-model.number="form.changeDays"
						type="number"
						class="vbh-short"
						min="0"
						max="60">
				</label>
			</div>
			<p class="vbh-hint">
				{{ t('Aus ihr berechnet sich das Datum für {platzhalter}, etwa für „Änderungen Ihrer Bankverbindung bitte bis …“.', { platzhalter: '{aenderungsfrist}' }) }}
			</p>
			<SettingsToggle v-model="form.bundle" :label="t('Eine Mail für mehrere Mitglieder mit demselben Konto')">
				{{ t('Gilt nur, wenn IBAN, Kontoinhaber und E-Mail-Adresse übereinstimmen, etwa bei Familien. Die Mail nennt die Beträge je Mitglied mit der jeweiligen Mandatsreferenz.') }}
			</SettingsToggle>
			<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<div class="vbh-form">
				<NcButton variant="primary" :disabled="saving || !changed" @click="store(form)">
					{{ t('Speichern') }}
				</NcButton>
				<NcButton variant="tertiary" :disabled="saving || template.isDefault" @click="store({ ...form, subject: '', body: '' })">
					{{ t('Standardtext wiederherstellen') }}
				</NcButton>
			</div>
		</template>
		<NcLoadingIcon v-else-if="!loadFailed" :size="32" :name="t('Wird geladen…')" />
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import PreNotificationFields from './PreNotificationFields.vue'
import SettingsToggle from './SettingsToggle.vue'
import api from '../api.js'
import { useSettingsCardSave } from '../composables/useSettingsCardSave.js'
import { errMsg } from '../lib/format.js'
import { templateForm, templatePayload } from '../lib/preNotification.js'

/**
 * Vorlage der Vorabinfo (#405): Anrede, Betreff, Text, Änderungsfrist und das
 * Bündeln nach Konto. Schreiben dürfen nur Verwalter
 * (PreNotificationController::save()).
 */
export default {
	name: 'SettingsPreNotification',
	components: { NcButton, NcLoadingIcon, PreNotificationFields, SettingsToggle },

	setup() {
		return useSettingsCardSave()
	},

	data() {
		return { template: null, form: null, loadFailed: false }
	},

	computed: {
		changed() {
			return JSON.stringify(this.form) !== JSON.stringify(templateForm(this.template))
		},
	},

	async mounted() {
		try {
			const { data } = await api.preNotificationTemplate()
			this.apply(data)
		} catch (e) {
			this.loadFailed = true
			showError(errMsg(e, this.t('Die Vorlage konnte nicht geladen werden')))
		}
	},

	methods: {
		apply(template) {
			this.template = template
			this.form = templateForm(template)
		},

		store(form) {
			return this.run(() => null, async () => {
				const { data } = await api.savePreNotificationTemplate(templatePayload(form, this.template))
				this.apply(data)
			})
		},
	},
}
</script>
