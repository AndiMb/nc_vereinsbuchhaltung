<template>
	<NcModal
		:show="true"
		labelId="vbh-modal-title-dimension"
		size="normal"
		:closeOnClickOutside="!saving"
		@close="$emit('close')">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-dimension" class="vbh-modal-title">
				{{ dimension ? t('Dimension umbenennen') : t('Weitere Dimension anlegen') }}
			</h2>
			<p class="vbh-hint">
				{{ t('Eine Dimension ist eine zusätzliche, unabhängige Zuordnung für jeden Betrag – zum Beispiel neben der Abteilung auch das Projekt.') }}
			</p>
			<form class="vbh-dimension-fields" @submit.prevent="save">
				<label>{{ t('Bezeichnung (Mehrzahl)') }}<input
					ref="name"
					v-model="name"
					maxlength="64"
					:placeholder="t('Kostenträger')"></label>
				<label>{{ t('Bezeichnung (Einzahl)') }}<input v-model="singular" maxlength="64" :placeholder="t('Kostenträger')"></label>
				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" :disabled="saving" @click="$emit('close')">
						{{ t('Abbrechen') }}
					</NcButton>
					<NcButton variant="primary" type="submit" :disabled="!canSave || saving">
						{{ dimension ? t('Speichern') : t('Anlegen') }}
					</NcButton>
				</div>
			</form>
		</div>
	</NcModal>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import api from '../api.js'
import { dimensionLabel, isUnnamedDefault } from '../lib/dimensions.js'
import { errMsg } from '../lib/format.js'
import { focusOnOpen } from '../lib/modalFocus.js'

/**
 * Dimension anlegen oder umbenennen (Issue #354). Ohne `dimension` wird eine
 * neue angelegt, sonst die übergebene umbenannt; `active` und `sortOrder`
 * bleiben dabei, wie sie sind (der Server setzt ein fehlendes `active` auf
 * wahr). Eingehängt wird der Dialog per v-if.
 */
export default {
	name: 'DimensionDialog',
	components: { NcButton, NcModal },
	props: {
		dimension: { type: Object, default: null },
	},

	emits: ['close', 'saved'],

	data() {
		// Die unbenannte Standarddimension zeigt ihre bisherigen Beschriftungen zum Bearbeiten.
		return {
			name: this.dimension ? dimensionLabel(this.dimension, true) : '',
			singular: this.dimension ? dimensionLabel(this.dimension) : '',
			saving: false,
		}
	},

	computed: {
		canSave() {
			return this.name.trim() !== '' && this.singular.trim() !== ''
		},
	},

	mounted() {
		focusOnOpen(this, () => this.$refs.name)
	},

	methods: {
		async save() {
			if (!this.canSave || this.saving) { return }
			this.saving = true
			try {
				const name = this.name.trim()
				const singular = this.singular.trim()
				if (!this.dimension) {
					await api.createDimension({ name, singular })
					showSuccess(this.t('Dimension angelegt.'))
				} else {
					// Unverändert übernommene Standardtexte bleiben „unbenannt“ (null), statt als feste Texte zu gelten.
					const keep = isUnnamedDefault(this.dimension)
						&& name === dimensionLabel(this.dimension, true)
						&& singular === dimensionLabel(this.dimension)
					await api.updateDimension(this.dimension.id, {
						name: keep ? null : name,
						singular: keep ? null : singular,
						active: this.dimension.active,
						sortOrder: this.dimension.sortOrder,
					})
				}
				this.$emit('saved')
			} catch (e) {
				showError(errMsg(e, this.dimension ? this.t('Dimension konnte nicht gespeichert werden') : this.t('Dimension konnte nicht angelegt werden')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-dimension-fields { display: flex; flex-direction: column; gap: 12px; margin-top: 12px; }

.vbh-dimension-fields label { display: flex; flex-direction: column; gap: 3px; font-size: 0.85em; }

.vbh-dimension-fields input { width: 100%; box-sizing: border-box; }
</style>
