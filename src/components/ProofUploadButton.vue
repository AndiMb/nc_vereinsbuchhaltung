<template>
	<span>
		<NcButton :variant="variant" :disabled="busy" @click="$refs.input.click()">
			<template #icon>
				<NcLoadingIcon v-if="busy" :size="20" />
				<NcIconSvgWrapper v-else :path="mdiUpload" :size="20" />
			</template>
			{{ label }}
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
import { RECEIPT_ACCEPT } from '../lib/reimbursementFiles.js'

/** Ein Klick, eine Datei: lädt den Nachweis sofort hoch. */
export default {
	name: 'ProofUploadButton',
	components: { NcButton, NcIconSvgWrapper, NcLoadingIcon },
	props: {
		label: { type: String, required: true },
		variant: { type: String, default: 'secondary' },
		/** Lädt die FormData hoch und liefert die Antwort des Servers. */
		upload: { type: Function, required: true },
	},

	emits: ['uploaded'],

	data() {
		return { busy: false, mdiUpload, RECEIPT_ACCEPT }
	},

	methods: {
		async onSelected(event) {
			const file = event.target.files?.[0]
			// Zurücksetzen, sonst löst dieselbe Datei beim zweiten Versuch kein Ereignis aus.
			event.target.value = ''
			if (!file) { return }
			this.busy = true
			try {
				const form = new FormData()
				form.append('file', file)
				const { data } = await this.upload(form)
				showSuccess(this.t('Nachweis hochgeladen.'))
				this.$emit('uploaded', data)
			} catch (e) {
				showError(errMsg(e, this.t('Nachweis konnte nicht hochgeladen werden')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>
