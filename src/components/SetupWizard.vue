<template>
	<NcModal
		v-if="show"
		:show="show"
		labelId="vbh-modal-title-wizard"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div v-if="step === 'start'" class="vbh-wizard">
			<h3 id="vbh-modal-title-wizard" class="vbh-modal-title">
				{{ t('Willkommen bei der Vereinsbuchhaltung!') }}
			</h3>
			<p class="vbh-hint">
				{{ t('Womit möchten Sie starten? Das lässt sich jederzeit später ändern.') }}
			</p>

			<div class="vbh-wizard-choices">
				<button class="vbh-wizard-choice" @click="$emit('choose', 'xbuc')">
					<NcIconSvgWrapper :path="mdiDatabaseImportOutline" :size="28" />
					<strong>{{ t('Ich habe Daten aus „zero Buchhaltung"') }}</strong>
					<span>{{ t('Kontenrahmen und bisherige Buchungen per .xbuc-Datei übernehmen.') }}</span>
				</button>
				<button ref="freshStart" class="vbh-wizard-choice" @click="openTemplates">
					<NcIconSvgWrapper :path="mdiPlusBoxOutline" :size="28" />
					<strong>{{ t('Ich fange neu an') }}</strong>
					<span>{{ t('Kontenrahmen passend zur Vereinsart wählen und direkt loslegen.') }}</span>
				</button>
				<button class="vbh-wizard-choice" @click="$emit('choose', 'demo')">
					<NcIconSvgWrapper :path="mdiFlaskOutline" :size="28" />
					<strong>{{ t('Erst mit Beispieldaten ausprobieren') }}</strong>
					<span>{{ t('Ein kleiner Beispielverein zum Kennenlernen – später mit einem Klick zurücksetzbar.') }}</span>
				</button>
			</div>

			<button class="vbh-wizard-skip" @click="$emit('close')">
				{{ t('Überspringen, ich schaue mich selbst um') }}
			</button>
		</div>

		<!-- Kontenrahmen-Vorlage wählen (Issue #4) -->
		<div v-else class="vbh-wizard">
			<h3
				id="vbh-modal-title-wizard"
				ref="templatesTitle"
				class="vbh-modal-title"
				tabindex="-1">
				{{ t('Welcher Kontenrahmen passt zu Ihrem Verein?') }}
			</h3>
			<p class="vbh-hint">
				{{ t('Jede Vorlage enthält den Standard-Kontenrahmen und für die Vereinsart passende Konten. Danach lassen sich Konten jederzeit umbenennen, ergänzen oder stilllegen.') }}
			</p>

			<NcLoadingIcon v-if="templatesLoading" :name="t('Vorlagen werden geladen …')" :size="32" />
			<NcNoteCard v-else-if="templatesFailed" type="warning">
				{{ t('Die Vorlagen konnten nicht geladen werden. Sie können trotzdem mit dem Standard-Kontenrahmen starten.') }}
			</NcNoteCard>
			<template v-else>
				<fieldset class="vbh-wizard-templates">
					<legend class="hidden-visually">
						{{ t('Kontenrahmen-Vorlage') }}
					</legend>
					<label
						v-for="tpl in templates"
						:key="tpl.key"
						class="vbh-wizard-choice vbh-wizard-template"
						:class="{ 'vbh-wizard-template--selected': tpl.key === selectedKey }"
						data-testid="vbh-chart-template"
						:data-template="tpl.key">
						<input
							v-model="selectedKey"
							class="vbh-wizard-template__radio"
							type="radio"
							name="vbh-chart-template"
							:value="tpl.key">
						<span class="vbh-wizard-template__text">
							<strong>{{ tpl.label }}</strong>
							<span>{{ tpl.description }}</span>
						</span>
					</label>
				</fieldset>

				<!-- Angesagt wird nur die Überschrift mit der Anzahl, nicht bei jeder
					Pfeiltaste die ganze Kontenliste. -->
				<div v-if="selectedTemplate" class="vbh-wizard-preview">
					<p id="vbh-wizard-preview-title" class="vbh-wizard-preview__title" aria-live="polite">
						{{ previewTitle }}
					</p>
					<ul
						v-if="selectedTemplate.accounts.length"
						class="vbh-wizard-preview__list"
						data-testid="vbh-chart-template-accounts"
						aria-labelledby="vbh-wizard-preview-title">
						<li v-for="account in selectedTemplate.accounts" :key="account.number">
							<span class="vbh-wizard-preview__number">{{ account.number }}</span>
							{{ account.name }}
						</li>
					</ul>
				</div>
			</template>

			<div class="vbh-wizard-actions">
				<NcButton variant="tertiary" @click="backToStart">
					{{ t('Zurück') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="vbh-chart-template-confirm"
					:disabled="templatesLoading"
					@click="confirmTemplate">
					{{ t('Kontenrahmen anlegen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { mdiDatabaseImportOutline, mdiFlaskOutline, mdiPlusBoxOutline } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import api from '../api.js'

/** Die vorgewählte Vorlage – der schlanke Standardrahmen von bisher. */
const STANDARD = 'standard'

export default {
	name: 'SetupWizard',
	components: { NcButton, NcIconSvgWrapper, NcLoadingIcon, NcModal, NcNoteCard },
	props: {
		show: { type: Boolean, default: false },
	},

	// choose(choice, template?): template nur bei 'fresh' und nur, wenn die Vorlagen geladen waren
	emits: ['choose', 'close', 'update:show'],

	data() {
		return {
			mdiDatabaseImportOutline,
			mdiPlusBoxOutline,
			mdiFlaskOutline,
			step: 'start',
			templates: [],
			templatesLoading: false,
			templatesFailed: false,
			selectedKey: STANDARD,
		}
	},

	computed: {
		selectedTemplate() {
			return this.templates.find((tpl) => tpl.key === this.selectedKey) || null
		},

		previewTitle() {
			const count = this.selectedTemplate?.accounts.length || 0
			// Die kleinste Vorlage fügt 11 Konten hinzu – eine Einzahl gibt es nicht.
			return count > 0
				? this.t('Zusätzlich zum Standard-Kontenrahmen: {n} Konten', { n: count })
				: this.t('Nur der Standard-Kontenrahmen, ohne zusätzliche Konten.')
		},
	},

	methods: {
		async openTemplates() {
			this.step = 'templates'
			this.$nextTick(() => this.$refs.templatesTitle?.focus())
			if (this.templates.length > 0) {
				return
			}
			this.templatesLoading = true
			this.templatesFailed = false
			try {
				const { data } = await api.chartTemplates()
				this.templates = Array.isArray(data) ? data : []
				this.templatesFailed = this.templates.length === 0
				if (!this.templates.some((tpl) => tpl.key === this.selectedKey)) {
					this.selectedKey = this.templates[0]?.key || STANDARD
				}
			} catch {
				// Ohne Liste bleibt der Standardrahmen – der kommt auch ohne Vorlage.
				this.templatesFailed = true
			} finally {
				this.templatesLoading = false
			}
		},

		// Zurück zum Start: der Fokus kehrt auf „Ich fange neu an" zurück, wie er
		// beim Weg nach vorn auf die Überschrift der Vorlagen springt.
		backToStart() {
			this.step = 'start'
			this.$nextTick(() => this.$refs.freshStart?.focus())
		},

		confirmTemplate() {
			this.$emit('choose', 'fresh', this.templatesFailed ? undefined : this.selectedKey)
		},
	},
}
</script>
