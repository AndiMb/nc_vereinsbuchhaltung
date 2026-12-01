<template>
	<div>
		<p class="vbh-hint">
			{{ t('Kostenstellen ordnen einzelne Beträge zu – einer Abteilung, Mannschaft oder einem Projekt. Auswertungsgruppen fassen dagegen ganze Konten zusammen.') }}
		</p>

		<section v-for="d in sortedDimensions" :key="d.id" class="vbh-dim-block">
			<div v-if="actionsOf(d).heading || canWrite" class="vbh-dim-head">
				<h4 v-if="actionsOf(d).heading" :id="'vbh-dim-' + d.id">
					{{ dimensionLabel(d, true) }}<span v-if="!d.active" class="vbh-dim-off"> ({{ t('inaktiv') }})</span>
				</h4>
				<div
					v-if="canWrite"
					class="vbh-dim-actions"
					role="group"
					:aria-labelledby="actionsOf(d).heading ? 'vbh-dim-' + d.id : undefined">
					<NcButton variant="tertiary" size="small" @click="dialogDimension = d">
						{{ t('Umbenennen') }}
					</NcButton>
					<template v-if="actionsOf(d).move">
						<NcButton
							variant="tertiary"
							size="small"
							:disabled="!canMove(d, -1)"
							@click="move(d, -1)">
							{{ t('Nach oben') }}
						</NcButton>
						<NcButton
							variant="tertiary"
							size="small"
							:disabled="!canMove(d, 1)"
							@click="move(d, 1)">
							{{ t('Nach unten') }}
						</NcButton>
					</template>
					<NcButton
						v-if="actionsOf(d).toggle"
						variant="tertiary"
						size="small"
						@click="toggleActive(d)">
						{{ d.active ? t('Deaktivieren') : t('Aktivieren') }}
					</NcButton>
					<NcButton
						v-if="actionsOf(d).remove"
						variant="error"
						size="small"
						@click="removeDimension(d)">
						{{ t('Löschen') }}
					</NcButton>
				</div>
			</div>

			<div v-if="canWrite && d.active" class="vbh-form vbh-cc-newform">
				<label>{{ t('Kürzel') }}<input
					v-model="draftOf(d).code"
					class="vbh-short"
					maxlength="8"
					:placeholder="t('z.B. SEN')"></label>
				<label class="vbh-grow">{{ t('Name') }}<input v-model="draftOf(d).name" :placeholder="t('z.B. Senioren')"></label>
				<NcButton variant="primary" :disabled="!draftOf(d).code.trim() || !draftOf(d).name.trim() || saving" @click="create(d)">
					{{ multiple ? tRaw('{singular} anlegen', { singular: dimensionLabel(d) }) : t('Anlegen') }}
				</NcButton>
			</div>

			<div v-if="valuesIn(d).length" class="vbh-tablecard">
				<table class="vbh-table vbh-stack">
					<thead>
						<tr>
							<th class="nowrap">
								{{ t('Kürzel') }}
							</th><th>{{ t('Name') }}</th><th class="nowrap">
								{{ t('Aktiv') }}
							</th><th />
						</tr>
					</thead>
					<tbody>
						<tr v-for="cc in valuesIn(d)" :key="cc.id" :class="{ 'vbh-bcc-inactive': !cc.active }">
							<td class="nowrap">
								<input
									:value="cc.code"
									class="vbh-short"
									maxlength="8"
									:disabled="!canWrite"
									:aria-label="textsOf(d).ariaCode(cc.name)"
									@change="change(cc, d, { code: $event.target.value.trim() }, $event, 'code')">
							</td>
							<td>
								<input
									:value="cc.name"
									class="vbh-rename"
									:disabled="!canWrite"
									:aria-label="textsOf(d).ariaName(cc.code)"
									@change="change(cc, d, { name: $event.target.value.trim() }, $event, 'name')">
							</td>
							<td>
								<input
									type="checkbox"
									:checked="cc.active"
									:disabled="!canWrite"
									:aria-label="textsOf(d).ariaActive(cc.code)"
									@change="change(cc, d, { active: $event.target.checked }, $event, 'active')">
							</td>
							<td class="nowrap">
								<NcButton
									v-if="canWrite"
									variant="error"
									size="small"
									:aria-label="textsOf(d).ariaDelete(cc.code)"
									@click="remove(cc, d)">
									{{ t('Löschen') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p v-else class="vbh-empty">
				{{ textsOf(d).empty() }}
			</p>
		</section>

		<div v-if="canWrite" class="vbh-dim-add">
			<NcButton :disabled="!canAddDimension" @click="dialogDimension = false">
				{{ t('Weitere Dimension anlegen') }}
			</NcButton>
			<p v-if="!canAddDimension" class="vbh-hint">
				{{ t('Mehr als {max} Dimensionen sind nicht möglich.', { max: MAX_DIMENSIONS }) }}
			</p>
		</div>

		<p v-if="bookingCostCenters.length" class="vbh-hint">
			{{ inactiveHint(dimensionState.dimensions) }}
		</p>

		<DimensionDialog
			v-if="dialogDimension !== null"
			:dimension="dialogDimension || null"
			@close="dialogDimension = null"
			@saved="dimensionSaved" />
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { reactive, toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import DimensionDialog from './DimensionDialog.vue'
import api from '../api.js'
import { useAuth } from '../composables/useAuth.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useDimensions } from '../composables/useDimensions.js'
import { dimensionActions, dimensionLabel, inactiveHint, swapWithNeighbour, valueTexts } from '../lib/dimensions.js'
import { errMsg } from '../lib/format.js'

/** Höchstzahl der Dimensionen je Bestand (wie DimensionService::MAX). */
const MAX_DIMENSIONS = 6

/**
 * Pflege der Kostenstellen an der Buchungszeile (Issue #7): anlegen,
 * umbenennen, deaktivieren, löschen. Aufgebaut wie CostCenterPanel.vue
 * (Auswertungsgruppen) – Felder speichern beim Verlassen –, geöffnet aus dem
 * Bericht „Kostenstellen" in ReportsTab.vue.
 *
 * Seit Issue #354 ein Block je Dimension (Kostenstellen, Kostenträger, ...);
 * die Dimensionen selbst legt man hier an, benennt sie um, ordnet sie,
 * deaktiviert oder löscht sie. Mit genau einer Dimension bleibt es bei der
 * bisherigen Ansicht.
 */
export default {
	name: 'BookingCostCenterPanel',
	components: { DimensionDialog, NcButton },

	emits: ['changed'],

	setup() {
		const costCenters = useBookingCostCenters()
		const dimensions = useDimensions()
		return {
			canWrite: useAuth().canWrite,
			...toRefs(costCenters.state),
			dimensionState: dimensions.state,
			multiple: dimensions.multiple,
			loadBookingCostCenterData: costCenters.loadBookingCostCenterData,
			askConfirm: useConfirm().askConfirm,
			drafts: reactive({}),
			MAX_DIMENSIONS,
			inactiveHint,
		}
	},

	data() {
		return {
			saving: false,
			// null: kein Dialog, false: neue Dimension anlegen, Objekt: diese umbenennen
			dialogDimension: null,
		}
	},

	computed: {
		sortedDimensions() {
			return [...this.dimensionState.dimensions].sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)
		},

		canAddDimension() {
			return this.dimensionState.dimensions.length < MAX_DIMENSIONS
		},
	},

	mounted() {
		this.refresh()
	},

	methods: {
		errMsg,
		dimensionLabel,

		/** Was der Kopf eines Dimensionsblocks zeigt (siehe dimensionActions). */
		actionsOf(d) {
			return dimensionActions(this.dimensionState.dimensions, d)
		},

		/** Texte für die Werte einer Dimension (siehe valueTexts). */
		textsOf(d) {
			return valueTexts(d)
		},

		/**
		 * Lädt, was der Rest der App liest: `valueCount` und die Werte je Dimension
		 * hängen an beidem. Nacheinander, nicht parallel (siehe loadBookingCostCenterData).
		 */
		async refresh() {
			await this.loadBookingCostCenterData()
		},

		/** Eingabefelder „Neuer Wert“ je Dimension. */
		draftOf(d) {
			if (!this.drafts[d.id]) { this.drafts[d.id] = { code: '', name: '' } }
			return this.drafts[d.id]
		},

		/** Werte einer Dimension; ohne Dimension (NULL) zählen sie zur Standarddimension. */
		valuesIn(d) {
			return this.bookingCostCenters.filter((cc) => (cc.dimensionId ?? (d.isDefault ? d.id : null)) === d.id)
		},

		async create(d) {
			const draft = this.draftOf(d)
			this.saving = true
			try {
				await api.createBookingCostCenter({ code: draft.code.trim(), name: draft.name.trim(), dimensionId: d.id })
				draft.code = ''
				draft.name = ''
				await this.refresh()
				this.$emit('changed')
				showSuccess(this.textsOf(d).created())
			} catch (e) { showError(this.errMsg(e, this.textsOf(d).createFailed())) } finally { this.saving = false }
		},

		/**
		 * Kürzel, Name oder Aktiv-Kennzeichen ändern (beim Verlassen des Feldes).
		 * Scheitert das Speichern, springt das Feld auf den bisherigen Wert zurück.
		 *
		 * @param {object} cc die Kostenstelle
		 * @param {object} d ihre Dimension
		 * @param {object} patch geänderte Felder
		 * @param {Event} event change-Event des Eingabefelds
		 * @param {string} field 'code', 'name' oder 'active'
		 */
		async change(cc, d, patch, event, field) {
			const next = { code: cc.code, name: cc.name, active: cc.active, ...patch }
			if (next.code === cc.code && next.name === cc.name && next.active === cc.active) { return }
			try {
				await api.updateBookingCostCenter(cc.id, next)
				await this.refresh()
				this.$emit('changed')
			} catch (e) {
				showError(this.errMsg(e, this.textsOf(d).saveFailed()))
				if (field === 'active') { event.target.checked = cc.active } else { event.target.value = cc[field] }
			}
		},

		async remove(cc, d) {
			if (!await this.askConfirm(this.textsOf(d).deleteTitle(), this.textsOf(d).deleteConfirm(cc.code, cc.name))) { return }
			try {
				await api.deleteBookingCostCenter(cc.id)
				await this.refresh()
				this.$emit('changed')
				showSuccess(this.textsOf(d).deleted())
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},

		/** Dialog „Dimension anlegen/umbenennen" wurde gespeichert. */
		async dimensionSaved() {
			this.dialogDimension = null
			await this.refresh()
			this.$emit('changed')
		},

		/**
		 * Speichert eine Dimension vollständig: der Server setzt ein fehlendes
		 * `active` auf wahr, deshalb gehen immer alle vier Felder mit.
		 *
		 * @param {object} d die Dimension
		 * @param {object} patch geänderte Felder (`active`, `sortOrder`)
		 */
		saveDimension(d, patch) {
			const next = { name: d.name, singular: d.singular, active: d.active, sortOrder: d.sortOrder, ...patch }
			return api.updateDimension(d.id, next)
		},

		async toggleActive(d) {
			try {
				await this.saveDimension(d, { active: !d.active })
				await this.refresh()
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Dimension konnte nicht gespeichert werden'))) }
		},

		canMove(d, direction) {
			return swapWithNeighbour(this.dimensionState.dimensions, d.id, direction) !== null
		},

		/** Tauscht die Reihenfolge mit dem Nachbarn (zwei Speicherungen), danach neu laden. */
		async move(d, direction) {
			const swap = swapWithNeighbour(this.dimensionState.dimensions, d.id, direction)
			if (!swap) { return }
			try {
				for (const { id, sortOrder } of swap) {
					const dimension = this.dimensionState.dimensions.find((x) => x.id === id)
					await this.saveDimension(dimension, { sortOrder })
				}
			} catch (e) { showError(this.errMsg(e, this.t('Dimension konnte nicht gespeichert werden'))) }
			// Auch nach einem Fehler neu laden: die erste Speicherung kann schon gegriffen haben.
			await this.refresh()
			this.$emit('changed')
		},

		async removeDimension(d) {
			if (!await this.askConfirm(this.t('Dimension löschen'), this.tRaw('Dimension „{name}" löschen?', { name: dimensionLabel(d, true) }))) { return }
			try {
				await api.deleteDimension(d.id)
				await this.refresh()
				this.$emit('changed')
				showSuccess(this.t('Dimension gelöscht.'))
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},
	},
}
</script>

<style scoped>
.vbh-dim-block + .vbh-dim-block { margin-top: 24px; }

.vbh-dim-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; }

.vbh-dim-head h4 { margin: 0; }

.vbh-dim-off { font-weight: normal; color: var(--color-text-maxcontrast); }

.vbh-dim-actions { display: flex; flex-wrap: wrap; gap: 4px; margin-inline-start: auto; }

.vbh-dim-add { margin-top: 24px; }

.vbh-bcc-inactive input:not([type="checkbox"]) { color: var(--color-text-maxcontrast); }
</style>
