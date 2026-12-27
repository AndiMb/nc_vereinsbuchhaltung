<template>
	<NcModal
		v-if="show"
		:show="show"
		labelId="vbh-modal-title-import"
		size="normal"
		:closeOnClickOutside="true"
		:noClose="committing"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-import" class="vbh-modal-title">
				{{ t('Kontoumsätze importieren') }}
			</h2>
			<template v-if="!importDone">
				<div
					class="vbh-dropzone"
					:class="{ dragging: importDragging, 'has-file': !!selectedFile }"
					@dragover.prevent="importDragging = true"
					@dragleave.self="importDragging = false"
					@drop.prevent="onImportDrop">
					<NcIconSvgWrapper :path="mdiUpload" :size="36" class="vbh-dropzone-icon" />
					<p class="vbh-dropzone-text">
						{{ t('Kontoauszug der Bank hierher ziehen') }}<br>
						<span class="vbh-dropzone-or">{{ t('oder') }}</span>
					</p>
					<NcButton variant="secondary" @click="$refs.fileInput.click()">
						<template #icon>
							<NcIconSvgWrapper :path="mdiUpload" :size="20" />
						</template>
						{{ t('Datei wählen') }}
					</NcButton>
					<input
						ref="fileInput"
						type="file"
						accept=".csv,.xml,.sta,.txt,.zip,text/csv,text/xml,application/xml,application/zip"
						hidden
						@change="onFileSelected">
					<p v-if="selectedFile" class="vbh-filename">
						{{ selectedFile.name }}
					</p>
				</div>
				<p class="vbh-hint">
					{{ t('Erkannt werden CSV-CAMT, CAMT.052 und CAMT.053 (XML, auch als ZIP-Archiv), MT940 und PayPal-CSV – das Format wird am Inhalt bestimmt, die Dateiendung spielt keine Rolle. Nur neue Buchungen werden übernommen; bereits importierte werden automatisch erkannt (Dublettenprüfung).') }}
				</p>
				<NcCheckboxRadioSwitch v-model="applyRules">
					{{ t('Auto-Zuordnungsregeln anwenden') }}
				</NcCheckboxRadioSwitch>
				<div v-if="previewResult" class="vbh-preview">
					<p class="vbh-previewsummary">
						<span class="vbh-badge pos">{{ t('{n} neu', { n: previewResult.new }) }}</span>
						<span class="vbh-badge muted">{{ t('{n} Dubletten', { n: previewResult.duplicate }) }}</span>
						<span class="vbh-badge muted">{{ t('{n} gesamt', { n: previewResult.total }) }}</span>
						<span
							v-if="previewResult.skipped > 0"
							class="vbh-badge muted"
							data-testid="import-skipped"
							:title="t('Hinweiszeilen und Fremdwährung')">
							{{ t('{n} übersprungen', { n: previewResult.skipped }) }}
						</span>
					</p>
					<p v-if="previewResult.existingBookings > 0" class="vbh-hint">
						{{ t('Davon {n} bereits als vorhandene Buchung erkannt (z. B. aus einem XBUC-Import) und daher übersprungen.', { n: previewResult.existingBookings }) }}
					</p>
					<!-- Issue #154: Umsätze, deren eigenes Konto zu keinem Geldkonto eindeutig passt, lassen sich erst nach Eintragen der IBAN zuordnen. -->
					<NcNoteCard v-if="previewResult.unresolvedAccounts?.length" type="warning" data-testid="import-unresolved-accounts">
						<p>{{ t('Nicht jeder Umsatz lässt sich einem Geldkonto zuordnen. Die Datei wird trotzdem eingelesen; zuordnen können Sie diese Umsätze, sobald die IBAN am richtigen Geldkonto steht.') }}</p>
						<ul>
							<li v-for="item in previewResult.unresolvedAccounts" :key="item.ownAccount">
								{{ n('%n Umsatz: {message}', '%n Umsätze: {message}', item.count, { message: item.message }) }}
							</li>
						</ul>
					</NcNoteCard>
					<!-- Mehrere Geldkonten, noch keine IBAN: ohne Antwort riete die App, wohin der Auszug gehört. -->
					<fieldset v-if="question" class="vbh-import-account" data-testid="import-money-account">
						<legend>{{ t('Zu welchem Geldkonto gehört der Auszug?') }}</legend>
						<label v-for="iban in question.ibans" :key="iban">
							<span class="vbh-import-iban">{{ formatIban(iban) }}</span>
							<select v-model="moneyAccounts[iban]">
								<option :value="null">{{ t('– Geldkonto wählen –') }}</option>
								<option v-for="acc in question.accounts" :key="acc.id" :value="acc.id">{{ acc.number }} {{ acc.name }}</option>
							</select>
						</label>
						<p class="vbh-hint">
							{{ t('Die IBAN wird am gewählten Geldkonto gespeichert. Künftige Auszüge erkennt die App daran von selbst.') }}
						</p>
						<p v-if="duplicateAccount" class="vbh-hint vbh-hint--error" role="alert">
							{{ t('Jede IBAN braucht ein eigenes Geldkonto.') }}
						</p>
					</fieldset>
					<NcButton variant="primary" :disabled="busy || previewResult.new === 0 || !moneyAccountsReady" @click="commit">
						{{ t('{n} Buchungen importieren', { n: previewResult.new }) }}
					</NcButton>
					<p v-if="previewResult.new === 0" class="vbh-hint">
						{{ t('Alle Buchungen dieser Datei wurden bereits importiert.') }}
					</p>
				</div>
			</template>
			<template v-else>
				<div class="vbh-import-done">
					<NcIconSvgWrapper :path="mdiCheckCircle" :size="48" class="vbh-import-done-icon" />
					<h3>{{ t('{n} Buchungen importiert', { n: importDone.new }) }}</h3>
					<p v-if="importDone.autoAssigned > 0" class="vbh-hint">
						{{ t('{n} davon wurden automatisch zugeordnet.', { n: importDone.autoAssigned }) }}
					</p>
					<p v-if="importDone.new - importDone.autoAssigned > 0" class="vbh-hint">
						{{ t('{n} Buchungen warten auf die Zuordnung zu einem Konto.', { n: importDone.new - importDone.autoAssigned }) }}
					</p>
					<p v-if="importDone.sepaReturnsDetected > 0" class="vbh-hint vbh-hint--info">
						{{ t('{n} mögliche SEPA-Rücklastschrift(en) erkannt: bitte im Bankabgleich (Beiträge → Einzug) prüfen und verbuchen.', { n: importDone.sepaReturnsDetected }) }}
					</p>
					<div class="vbh-modal-actions">
						<NcButton variant="tertiary" @click="$emit('update:show', false)">
							{{ t('Schließen') }}
						</NcButton>
						<NcButton v-if="importDone.new - importDone.autoAssigned > 0" variant="primary" @click="$emit('go-assign')">
							{{ t('Jetzt zuordnen') }}
						</NcButton>
					</div>
				</div>
			</template>
		</div>
	</NcModal>
</template>

<script>
import { mdiCheckCircle, mdiUpload } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { formatIban } from '../lib/iban.js'
import { initialMoneyAccounts, moneyAccountsState } from '../lib/importMoneyAccount.js'

export default {
	name: 'ImportDialog',
	components: { NcModal, NcButton, NcCheckboxRadioSwitch, NcIconSvgWrapper, NcNoteCard },
	props: {
		show: { type: Boolean, default: false },
		// gemeinsames App-weites Ladeflag (.sync)
		busy: { type: Boolean, required: true },
	},

	emits: ['close', 'go-assign', 'imported', 'update:busy', 'update:show'],

	data() {
		return {
			mdiUpload,
			mdiCheckCircle,
			selectedFile: null,
			applyRules: true,
			previewResult: null,
			// Antwort auf die Frage nach dem Geldkonto: IBAN => Konto-ID (null = noch offen)
			moneyAccounts: {},
			importDragging: false,
			importDone: null,
			// Während der Übernahme lässt sich der Dialog nicht schließen: das
			// Aushängen (v-if im Elternteil) verwürfe die Ereignisse danach –
			// die App lüde nicht neu und bliebe auf "busy" stehen (#358).
			committing: false,
		}
	},

	computed: {
		question() { return this.previewResult?.new > 0 ? this.previewResult.moneyAccountQuestion : null },
		duplicateAccount() { return !!this.question && moneyAccountsState(this.moneyAccounts) === 'duplicate' },
		moneyAccountsReady() { return !this.question || moneyAccountsState(this.moneyAccounts) === 'ready' },
	},

	watch: {
		// NcModal-Inhalt bleibt beim Schließen im DOM (Vue-Instanz bleibt bestehen) -
		// Zuruecksetzen daher hier statt in einer openImport()-Methode des Elternteils.
		show(open) {
			if (open) {
				this.importDone = null
				this.previewResult = null
				this.selectedFile = null
			} else {
				this.importDragging = false
			}
		},
	},

	methods: {
		errMsg,
		formatIban,
		onImportDrop(e) {
			this.importDragging = false
			const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]
			if (f) { this.selectedFile = f; this.previewResult = null; this.preview() }
		},

		onFileSelected(e) { this.selectedFile = e.target.files[0] || null; this.previewResult = null; if (this.selectedFile) { this.preview() } },
		async preview() {
			if (!this.selectedFile) { return }
			this.$emit('update:busy', true)
			try { const fd = new FormData(); fd.append('file', this.selectedFile); const { data } = await api.previewImport(fd); this.previewResult = data; this.moneyAccounts = initialMoneyAccounts(data.moneyAccountQuestion) } catch (e) { showError(this.errMsg(e, this.t('Vorschau fehlgeschlagen'))) } finally { this.$emit('update:busy', false) }
		},

		async commit() {
			if (!this.selectedFile) { return }
			this.committing = true
			this.$emit('update:busy', true)
			try {
				const fd = new FormData(); fd.append('file', this.selectedFile); fd.append('applyRules', this.applyRules ? '1' : '0')
				if (this.question) { fd.append('moneyAccounts', JSON.stringify(this.moneyAccounts)) }
				const { data } = await api.commitImport(fd)
				showSuccess(this.t('{n} Buchungen importiert ({auto} automatisch zugeordnet).', { n: data.new, auto: data.autoAssigned }))
				this.importDone = data
				this.previewResult = null; this.selectedFile = null
				if (this.$refs.fileInput) { this.$refs.fileInput.value = '' }
				this.$emit('imported')
			} catch (e) { showError(this.errMsg(e, this.t('Import fehlgeschlagen'))) } finally { this.committing = false; this.$emit('update:busy', false) }
		},
	},
}
</script>

<style scoped>
.vbh-import-account { margin: 12px 0; padding: 12px; border: 1px solid var(--color-border-maxcontrast); border-radius: var(--border-radius-large); }

.vbh-import-account legend { padding: 0 4px; font-weight: 600; }

.vbh-import-account label { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-bottom: 8px; }

.vbh-import-iban { font-variant-numeric: tabular-nums; }

.vbh-import-account select { flex: 1 1 200px; min-width: 0; }
</style>
