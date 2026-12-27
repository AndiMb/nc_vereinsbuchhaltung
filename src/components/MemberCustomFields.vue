<template>
	<div class="vbh-form">
		<template v-for="field in fields" :key="field.id">
			<NcSelect
				v-if="field.type === 'multiselect'"
				class="vbh-grow vbh-customfield"
				:modelValue="modelValue[field.id] ?? []"
				:options="field.options"
				:multiple="true"
				:keepOpen="true"
				:disabled="disabled"
				:reduce="(option) => option.id"
				label="label"
				:inputLabel="field.name"
				:placeholder="t('Auswählen …')"
				@update:modelValue="set(field, $event)" />
			<label v-else class="vbh-customfield" :class="{ 'vbh-grow': field.type === 'text' }">{{ field.name }}
				<select v-if="field.type === 'select' || field.type === 'boolean'" :value="modelValue[field.id] ?? ''" @change="set(field, chosen(field, $event.target.value))">
					<option value="">
						{{ t('– keine Angabe –') }}
					</option>
					<template v-if="field.type === 'boolean'">
						<option :value="true">{{ t('Ja') }}</option>
						<option :value="false">{{ t('Nein') }}</option>
					</template>
					<option
						v-for="option in field.options"
						v-else
						:key="option.id"
						:value="option.id">{{ option.label }}</option>
				</select>
				<input
					v-else
					:value="modelValue[field.id] ?? ''"
					:type="field.type === 'date' ? 'date' : 'text'"
					:inputmode="field.type === 'number' ? 'decimal' : undefined"
					:maxlength="field.type === 'text' ? 500 : undefined"
					@input="set(field, $event.target.value)">
			</label>
		</template>
	</div>
</template>

<script>
import NcSelect from '@nextcloud/vue/components/NcSelect'

/** Eingabefelder der Zusatzfelder (#320) in der Mitglieds-Akte; Werte wie in lib/memberFields.js. */
export default {
	name: 'MemberCustomFields',
	components: { NcSelect },
	props: {
		fields: { type: Array, required: true },
		/** Feld-ID → Eingabewert */
		modelValue: { type: Object, required: true },
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	methods: {
		set(field, value) {
			this.$emit('update:modelValue', { ...this.modelValue, [field.id]: value })
		},

		/** Ein <select> liefert Text; gespeichert werden Options-ID bzw. Wahrheitswert. */
		chosen(field, text) {
			if (text === '') { return '' }
			return field.type === 'boolean' ? text === 'true' : Number(text)
		},
	},
}
</script>

<style scoped>
.vbh-customfield { min-width: 160px; }
</style>
