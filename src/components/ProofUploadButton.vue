<template>
	<span class="vbh-proofupload">
		<span v-if="file" class="vbh-proofupload-file">{{ tRaw('Ausgewählt: {file}', { file: file.name }) }}</span>
		<NcButton
			v-if="file"
			variant="primary"
			:disabled="busy"
			@click="send(file)">
			<template v-if="busy" #icon>
				<NcLoadingIcon :size="20" />
			</template>
			{{ confirmLabel }}
		</NcButton>
		<NcButton :variant="file ? 'secondary' : variant" :disabled="busy" @click="$refs.input.click()">
			<template #icon>
				<NcLoadingIcon v-if="busy && !file" :size="20" />
				<NcIconSvgWrapper v-else :path="mdiUpload" :size="20" />
			</template>
			{{ file ? t('Andere Datei wählen') : label }}
		</NcButton>
		<input
			ref="input"
			type="file"
			:accept="RECEIPT_ACCEPT"
			:aria-label="label"
			hidden
			@change="onSelected">
	</span>
</template>

<script>
import { mdiUpload } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { errMsg } from '../lib/format.js'
import { t } from '../lib/l10n.js'
import { RECEIPT_ACCEPT } from '../lib/reimbursementFiles.js'

/** Lädt eine Datei (Vorgabe: einen Ermäßigungsnachweis) sofort nach der Auswahl hoch, mit `confirmLabel` erst nach einem zweiten Klick. */
export default {
	name: 'ProofUploadButton',
	components: { NcButton, NcIconSvgWrapper, NcLoadingIcon },
	props: {
		label: { type: String, required: true },
		variant: { type: String, default: 'secondary' },
		/** Beschriftung des Knopfs, der die ausgewählte Datei absendet. */
		confirmLabel: { type: String, default: '' },
		successMessage: { type: String, default: () => t('Nachweis hochgeladen.') },
		failureMessage: { type: String, default: () => t('Nachweis konnte nicht hochgeladen werden') },
		/** Lädt die FormData hoch und liefert die Antwort des Servers. */
		upload: { type: Function, required: true },
	},

	emits: ['uploaded'],

	data() {
		return { busy: false, file: null, mdiUpload, RECEIPT_ACCEPT }
	},

	methods: {
		onSelected(event) {
			const file = event.target.files?.[0]
			// Zurücksetzen, sonst löst dieselbe Datei beim zweiten Versuch kein Ereignis aus.
			event.target.value = ''
			if (!file) { return }
			if (this.confirmLabel) {
				this.file = file
			} else {
				this.send(file)
			}
		},

		async send(file) {
			if (this.busy) { return }
			this.busy = true
			try {
				const form = new FormData()
				form.append('file', file)
				const { data } = await this.upload(form)
				this.file = null
				showSuccess(this.successMessage)
				this.$emit('uploaded', data)
			} catch (e) {
				showError(errMsg(e, this.failureMessage))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-proofupload {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 8px;
}

.vbh-proofupload-file {
	flex-basis: 100%;
	overflow-wrap: anywhere;
}
</style>
