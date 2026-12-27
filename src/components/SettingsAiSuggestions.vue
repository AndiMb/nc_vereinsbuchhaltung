<template>
	<div class="vbh-card" data-testid="settings-ai-suggestions">
		<h3>{{ t('Kontovorschläge für Bankumsätze') }}</h3>
		<SettingsToggle
			:modelValue="settings.enabled"
			:disabled="!loaded || saving || (!settings.available && !settings.enabled)"
			:label="t('KI nach Konten fragen (experimentell)')"
			@update:modelValue="toggle">
			{{ t('Unter „Zuzuordnen“ erscheint ein Knopf, der die KI nach Konten für Umsätze fragt, zu denen weder eine Regel noch eine frühere Zuordnung passt. Gefragt wird nur auf Knopfdruck, und gebucht wird erst, wenn jemand den Vorschlag übernimmt.') }}
		</SettingsToggle>
		<p v-if="loaded && !settings.available" class="vbh-hint vbh-hint--info">
			{{ t('In dieser Nextcloud ist kein KI-Anbieter für Texte eingerichtet. Das erledigt ein Nextcloud-Administrator unter Verwaltungseinstellungen → Künstliche Intelligenz.') }}
		</p>
		<p class="vbh-hint">
			{{ privacyText }}
		</p>
		<p v-if="settings.consent" class="vbh-hint">
			{{ tRaw('Eingeschaltet und Datenschutzhinweis bestätigt von {user} am {date}.', { user: settings.consent.by, date: formatDate(settings.consent.at.slice(0, 10)) }) }}
		</p>
		<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
			{{ error }}
		</p>
	</div>
</template>

<script>
import SettingsToggle from './SettingsToggle.vue'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useSettingsCardSave } from '../composables/useSettingsCardSave.js'
import { formatDate } from '../lib/format.js'

/**
 * Freigabe der KI-Kontovorschläge (Issue #5). Einschalten geht nur über die
 * Bestätigung des Datenschutzhinweises, der Server verlangt sie ebenfalls.
 */
export default {
	name: 'SettingsAiSuggestions',
	components: { SettingsToggle },

	setup() {
		const { askConfirm } = useConfirm()
		return { ...useSettingsCardSave(), askConfirm, formatDate }
	},

	data() {
		return {
			loaded: false,
			settings: { enabled: false, available: false, consent: null },
		}
	},

	computed: {
		privacyText() {
			return this.t('An den KI-Anbieter gehen Zahlungspartner, Verwendungszweck, Betrag und die Kontenliste. Darin stehen oft Namen von Mitgliedern. IBANs entfernt die App vorher. Ob der Anbieter lokal läuft oder extern ist, bestimmt der Nextcloud-Administrator. Bei einem externen Anbieter braucht der Verein eine Rechtsgrundlage und einen Vertrag zur Auftragsverarbeitung (Art. 28 DSGVO).')
		},
	},

	async mounted() {
		try {
			const { data } = await api.aiSuggestionSettings()
			this.settings = data
			this.loaded = true
		} catch {
			this.error = this.t('Die Einstellungen konnten nicht geladen werden.')
		}
	},

	methods: {
		async toggle(on) {
			if (on && !await this.askConfirm(this.t('KI-Kontovorschläge einschalten?'), this.privacyText, this.t('Bestätigen und einschalten'), 'primary')) { return }
			await this.run(() => null, async () => {
				const { data } = await api.saveAiSuggestionSettings({ enabled: on, confirmed: on })
				this.settings = data
			})
		},
	},
}
</script>
