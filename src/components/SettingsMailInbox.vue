<template>
	<div class="vbh-card">
		<h3>{{ t('Rechnungseingang per E-Mail') }}</h3>
		<NcLoadingIcon v-if="!settings && !loadFailed" :size="32" :name="t('Wird geladen…')" />
		<template v-if="settings">
			<SettingsToggle
				:modelValue="form.enabled"
				:label="t('Belege aus einem E-Mail-Postfach abholen')"
				:disabled="saving || (!watchMode && !form.enabled)"
				@update:modelValue="changeEnabled">
				{{ t('Die App liest alle 15 Minuten neue Nachrichten und legt angehängte PDFs und Bilder in den Wächter-Ordner, Unterordner „E-Mail-Eingang“. Dort stehen sie im Eingangskorb; gebucht wird nie von allein. Das Postfach selbst bleibt unverändert.') }}
			</SettingsToggle>
			<p v-if="!watchMode" class="vbh-hint vbh-hint--info">
				{{ t('Dafür braucht es einen Wächter-Ordner für Belege. Bitte zuerst oben einrichten.') }}
			</p>
			<form v-if="form.enabled" @submit.prevent="save">
				<p class="vbh-hint">
					{{ t('Am besten ein eigenes Postfach nur für Rechnungen verwenden, etwa rechnungen@beispiel.de. Abgeholt wird, was nach dem Einschalten eintrifft.') }}
				</p>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('IMAP-Server') }}
						<input
							v-model="form.host"
							type="text"
							placeholder="imap.beispiel.de"
							autocomplete="off"
							spellcheck="false"
							required>
					</label>
					<label>{{ t('Verschlüsselung') }}
						<select v-model="form.security" @change="form.port = portFor(form.port, form.security)">
							<option value="tls">{{ t('SSL/TLS') }}</option>
							<option value="starttls">{{ t('STARTTLS') }}</option>
						</select>
					</label>
					<label>{{ t('Port') }}
						<input
							v-model.number="form.port"
							type="number"
							class="vbh-short"
							min="1"
							max="65535"
							required>
					</label>
				</div>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Benutzername') }}
						<input
							v-model="form.user"
							type="text"
							placeholder="rechnungen@beispiel.de"
							autocomplete="off"
							spellcheck="false"
							required>
					</label>
					<label class="vbh-grow">{{ t('Passwort') }}
						<input
							v-model="form.password"
							type="password"
							autocomplete="new-password"
							:placeholder="passwordNeeded ? '' : t('gespeichert – leer lassen')"
							:required="passwordNeeded">
					</label>
					<label>{{ t('Ordner im Postfach') }}
						<input
							v-model="form.mailbox"
							type="text"
							placeholder="INBOX"
							autocomplete="off"
							spellcheck="false">
					</label>
				</div>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Nur von diesen Absendern (optional)') }}
						<textarea v-model="form.senders" rows="3" placeholder="rechnung@lieferant.de&#10;@stadtwerke.de" />
					</label>
				</div>
				<p class="vbh-hint">
					{{ t('Eine Adresse oder Domain je Zeile; leer heißt alle. Absenderangaben lassen sich fälschen: Die Liste hält Werbung fern, ersetzt aber nicht die Prüfung jeder Rechnung.') }}
				</p>
				<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
					{{ error }}
				</p>
				<div class="vbh-form">
					<NcButton variant="primary" type="submit" :disabled="saving">
						{{ t('Verbindung prüfen und speichern') }}
					</NcButton>
					<NcButton v-if="settings.enabled" :disabled="saving || fetching || changed" @click="fetchNow">
						<template v-if="fetching" #icon>
							<NcLoadingIcon :size="20" :name="t('Wird abgerufen…')" />
						</template>
						{{ t('Jetzt abrufen') }}
					</NcButton>
				</div>
			</form>
			<p v-else-if="error" class="vbh-hint vbh-hint--error" role="alert">
				{{ error }}
			</p>
			<template v-if="settings.enabled">
				<p v-if="settings.error" class="vbh-hint vbh-hint--error" role="status">
					{{ t('Letzter Abruf fehlgeschlagen:') }} {{ settings.error }}
				</p>
				<p v-if="settings.limited" class="vbh-hint vbh-hint--warning" role="status">
					{{ t('Die Tagesgrenze ist erreicht. Die übrigen Nachrichten bleiben im Postfach und folgen ab morgen. Unerwünschtes bitte dort löschen.') }}
				</p>
				<p class="vbh-hint">
					{{ settings.lastRun ? t('Zuletzt abgerufen: {date}.', { date: dateTime(settings.lastRun) }) : t('Noch nicht abgerufen.') }}
					<template v-if="settings.lastReceived">
						{{ t('Letzter Beleg: {date}, insgesamt {n}.', { date: dateTime(settings.lastReceived), n: settings.received }) }}
					</template>
				</p>
				<p class="vbh-hint vbh-hint--info">
					{{ t('Buchhalter und Verwalter bekommen eine Nachricht, wenn Belege eintreffen. Ob als Push-Nachricht oder E-Mail, stellt jede Person selbst ein: Persönliche Einstellungen → Benachrichtigungen → Vereinsbuchhaltung.') }}
				</p>
			</template>
		</template>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import SettingsToggle from './SettingsToggle.vue'
import api from '../api.js'
import { useSettingsCardSave } from '../composables/useSettingsCardSave.js'
import { errMsg, formatDateTime } from '../lib/format.js'
import { mailInboxForm, mailInboxPayload, needsPassword, portFor } from '../lib/mailInbox.js'

/**
 * Rechnungseingang per E-Mail (#402). Speichern meldet sich am Postfach an:
 * ein falscher Zugang wird gar nicht erst gespeichert. Nur für Verwalter
 * (MailInboxController).
 */
export default {
	name: 'SettingsMailInbox',
	components: { NcButton, NcLoadingIcon, SettingsToggle },
	props: {
		/** Ist oben der Wächter-Ordner gewählt? Verbindlich prüft es der Server. */
		watchMode: { type: Boolean, required: true },
	},

	setup() {
		return useSettingsCardSave()
	},

	data() {
		return { settings: null, form: null, loadFailed: false, fetching: false }
	},

	computed: {
		passwordNeeded() {
			return needsPassword(this.form, this.settings)
		},

		changed() {
			return JSON.stringify(this.form) !== JSON.stringify(mailInboxForm(this.settings))
		},
	},

	async mounted() {
		try {
			const { data } = await api.mailInbox()
			this.apply(data)
		} catch (e) {
			this.loadFailed = true
			showError(errMsg(e, this.t('Die Einstellungen konnten nicht geladen werden')))
		}
	},

	methods: {
		portFor,

		apply(settings) {
			this.settings = settings
			this.form = mailInboxForm(settings)
		},

		dateTime(timestamp) {
			return formatDateTime(new Date(timestamp * 1000).toISOString())
		},

		save() {
			return this.run(() => null, async () => {
				const { data } = await api.saveMailInbox(mailInboxPayload(this.form))
				this.apply(data)
			})
		},

		/** Ausschalten wirkt sofort, Einschalten erst mit gültigem Zugang. */
		async changeEnabled(on) {
			this.error = ''
			if (on || !this.settings.enabled) {
				this.form.enabled = on
				return
			}
			// Mit dem gespeicherten Zugang: angefangene Eingaben sollen beim Ausschalten nicht mitgehen.
			const saved = await this.run(() => null, async () => {
				const { data } = await api.saveMailInbox(mailInboxPayload({ ...mailInboxForm(this.settings), enabled: false }))
				this.apply(data)
			})
			if (!saved) { this.form.enabled = true }
		},

		async fetchNow() {
			this.fetching = true
			this.error = ''
			try {
				const { data } = await api.fetchMailInbox()
				this.apply(data.settings)
				if (data.files > 0) {
					showSuccess(this.n('%n Beleg abgeholt.', '%n Belege abgeholt.', data.files))
				} else if (!data.settings.limited) {
					showSuccess(this.t('Keine neuen Belege.'))
				}
				if (data.problems > 0) {
					showError(this.t('{n} Anhänge oder Nachrichten konnten nicht übernommen werden. Bitte im Postfach ansehen.', { n: data.problems }))
				}
			} catch (e) {
				this.error = errMsg(e, this.t('Abruf fehlgeschlagen'))
			} finally {
				this.fetching = false
			}
		},
	},
}
</script>
