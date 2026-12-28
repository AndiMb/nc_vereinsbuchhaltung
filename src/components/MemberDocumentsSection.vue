<template>
	<section class="vbh-akte-section">
		<h3 class="vbh-modal-subtitle">
			{{ t('Dokumente') }}
		</h3>
		<p class="vbh-hint">
			{{ t('Zum Beispiel der Aufnahmeantrag, als PDF oder Bild bis 20 MB. Dokumente sehen nur Buchhalter und Verwalter; in der Datenübersicht des Mitglieds steht, welche es gibt.') }}
		</p>
		<ul v-if="documents.length" class="vbh-memberdocs">
			<li v-for="document in documents" :key="document.id">
				<div class="vbh-memberdocs-text">
					<a :href="viewUrl(document)" target="_blank" rel="noopener">{{ document.title }}</a>
					<span class="vbh-hint">{{ describe(document) }}</span>
				</div>
				<NcButton
					variant="tertiary"
					:disabled="busy"
					:aria-label="tRaw('{name} löschen', { name: document.title })"
					@click="remove(document)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDelete" :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
		<p v-else-if="loaded">
			{{ t('Noch kein Dokument abgelegt.') }}
		</p>
		<div class="vbh-form">
			<label class="vbh-grow">{{ t('Bezeichnung') }}
				<input v-model="title" maxlength="128" :placeholder="t('optional, sonst der Dateiname')">
			</label>
			<ProofUploadButton
				:label="t('Datei wählen')"
				:confirmLabel="t('Hochladen')"
				:successMessage="t('Dokument abgelegt.')"
				:failureMessage="t('Dokument konnte nicht hochgeladen werden')"
				:upload="upload"
				@uploaded="onUploaded" />
		</div>
	</section>
</template>

<script>
import { mdiDelete } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import ProofUploadButton from './ProofUploadButton.vue'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { errMsg, formatDateTime } from '../lib/format.js'

/** Dokumente eines Mitglieds in der Akte (#320). Hochladen und Löschen wirken sofort, ohne „Speichern“. */
export default {
	name: 'MemberDocumentsSection',
	components: { NcButton, NcIconSvgWrapper, ProofUploadButton },
	props: {
		memberId: { type: Number, required: true },
	},

	setup() {
		return { askConfirm: useConfirm().askConfirm }
	},

	data() {
		return { mdiDelete, documents: [], loaded: false, busy: false, title: '' }
	},

	async mounted() {
		try {
			this.documents = (await api.listMemberDocuments(this.memberId)).data
			this.loaded = true
		} catch (e) {
			showError(errMsg(e, this.t('Dokumente konnten nicht geladen werden')))
		}
	},

	methods: {
		viewUrl(document) { return api.memberDocumentUrl(document.id) },

		describe(document) {
			return [document.title === document.fileName ? '' : document.fileName, formatDateTime(document.uploadedAt)].filter(Boolean).join(' · ')
		},

		upload(form) {
			form.append('title', this.title.trim())
			return api.uploadMemberDocument(this.memberId, form)
		},

		onUploaded(document) {
			this.documents.unshift(document)
			this.title = ''
		},

		async remove(document) {
			if (!await this.askConfirm(this.t('Dokument löschen'), this.tRaw('Dokument „{name}“ endgültig löschen?', { name: document.title }))) { return }
			this.busy = true
			try {
				await api.deleteMemberDocument(document.id)
				this.documents = this.documents.filter((d) => d.id !== document.id)
				showSuccess(this.t('Dokument gelöscht.'))
			} catch (e) {
				showError(errMsg(e, this.t('Dokument konnte nicht gelöscht werden')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-memberdocs li {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.vbh-memberdocs-text {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	min-width: 0;
	overflow-wrap: anywhere;
}

.vbh-memberdocs a {
	text-decoration: underline;
}
</style>
