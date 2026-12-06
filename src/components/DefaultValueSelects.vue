<template>
	<!-- Mehrere Wurzelknoten: mit genau einer Dimension entsteht dasselbe DOM wie
	     vor Issue #354 (ein Auswahlfeld, bei showLabels in seiner Beschriftung). -->
	<template v-for="d in fieldDimensions" :key="d.id ?? 'fallback'">
		<label v-if="showLabels">{{ fieldLabel(d) }}
			<select
				:id="idPrefix ? `${idPrefix}-${d.id ?? 'default'}` : undefined"
				:disabled="disabled"
				@change="choose(d, $event)">
				<option value="" :selected="selected[d.id] == null">{{ t('– keine –') }}</option>
				<option
					v-for="cc in optionsOf(d)"
					:key="cc.id"
					:value="cc.id"
					:selected="cc.id === selected[d.id]">
					{{ cc.code }} · {{ cc.name }}{{ cc.active ? '' : ' (' + t('inaktiv') + ')' }}
				</option>
			</select>
		</label>
		<select
			v-else
			:id="idPrefix ? `${idPrefix}-${d.id ?? 'default'}` : undefined"
			:disabled="disabled"
			:aria-label="labelFor ? labelFor(d) : fieldLabel(d)"
			@change="choose(d, $event)">
			<option value="" :selected="selected[d.id] == null">
				{{ t('– keine –') }}
			</option>
			<option
				v-for="cc in optionsOf(d)"
				:key="cc.id"
				:value="cc.id"
				:selected="cc.id === selected[d.id]">
				{{ cc.code }} · {{ cc.name }}{{ cc.active ? '' : ' (' + t('inaktiv') + ')' }}
			</option>
		</select>
	</template>

	<!-- Vorgaben inaktiver Dimensionen: bleiben gespeichert, lassen sich nur noch entfernen. -->
	<ul v-if="inactive.length" class="vbh-defaults-inactive">
		<li v-for="item in inactive" :key="item.value.id" class="vbh-defaults-inactive-row">
			<span>{{ item.text }}</span>
			<NcButton
				v-if="!disabled"
				variant="tertiary"
				size="small"
				:aria-label="tRaw('{value} entfernen', { value: item.value.code })"
				@click="remove(item.value.id)">
				{{ t('Entfernen') }}
			</NcButton>
		</li>
	</ul>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import { defaultsByDimension, fieldLabel, fieldOptions, inactiveDefaults, withDimensionValue } from '../lib/dimensionDefaults.js'
import { FALLBACK_DIMENSION } from '../lib/dimensionInput.js'
import { activeOf } from '../lib/dimensions.js'

/**
 * Vorgabefelder je Dimension (Issue #354): ein Auswahlfeld je aktiver
 * Dimension; Vorgaben inaktiver Dimensionen stehen darunter und lassen sich
 * nur entfernen. Wert ist die Liste der Wert-IDs (höchstens einer je Dimension).
 * Solange die Dimensionen nicht geladen sind, gibt es ein Feld mit allen
 * aktiven Werten - wie vor dem Umbau.
 */
export default {
	name: 'DefaultValueSelects',
	components: { NcButton },

	props: {
		modelValue: { type: Array, default: () => [] },
		// Alle Dimensionen (aktiv und inaktiv)
		dimensions: { type: Array, default: () => [] },
		// Alle Werte
		values: { type: Array, default: () => [] },
		valuesById: { type: Object, default: () => ({}) },
		idPrefix: { type: String, default: '' },
		// Beschriftung für Screenreader je Dimension (ohne showLabels)
		labelFor: { type: Function, default: null },
		// Sichtbare Beschriftung um jedes Feld
		showLabels: { type: Boolean, default: false },
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	computed: {
		ids() { return this.modelValue || [] },

		fieldDimensions() {
			return this.dimensions.length ? activeOf(this.dimensions) : [FALLBACK_DIMENSION]
		},

		selected() { return defaultsByDimension(this.ids, this.dimensions, this.valuesById) },

		inactive() { return inactiveDefaults(this.ids, this.dimensions, this.valuesById) },
	},

	methods: {
		fieldLabel,

		optionsOf(dimension) {
			return fieldOptions(dimension, this.values, this.valuesById, this.selected[dimension.id] ?? null)
		},

		choose(dimension, event) {
			const raw = event.target.value
			const id = raw === '' ? null : Number(raw)
			this.$emit('update:modelValue', withDimensionValue(this.ids, dimension.id, id, this.dimensions, this.valuesById))
		},

		remove(valueId) {
			this.$emit('update:modelValue', this.ids.filter((id) => id !== valueId))
		},
	},
}
</script>

<style scoped>
.vbh-defaults-inactive { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }

.vbh-defaults-inactive-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 0.9em; color: var(--color-text-maxcontrast); }
</style>
