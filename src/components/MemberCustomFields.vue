<template>
	<div class="vbh-fieldgrid">
		<template v-for="field in fields" :key="field.id">
			<!-- Ein NcSelect bringt sein Eingabefeld selbst mit, deshalb eine verknüpfte statt einer umschließenden Beschriftung. -->
			<div v-if="field.type === 'multiselect'" class="vbh-field">
				<label :for="'vbh-customfield-' + field.id">{{ field.name }}</label>
				<NcSelect
					:inputId="'vbh-customfield-' + field.id"
					:labelOutside="true"
					:modelValue="modelValue[field.id] ?? []"
					:options="field.options"
					:multiple="true"
					:keepOpen="true"
					:disabled="disabled"
					:reduce="(option) => option.id"
					label="label"
					:placeholder="t('Auswählen …')"
					@update:modelValue="set(field, $event)" />
			</div>
			<label v-else-if="field.type === 'textarea'" class="vbh-span-6">{{ field.name }}
				<textarea
					:value="modelValue[field.id] ?? ''"
					rows="3"
					maxlength="5000"
					@input="set(field, $event.target.value)" />
			</label>
			<label v-else>{{ field.name }}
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

/** Eingabefelder der Zusatzfelder (#320) auf der Mitglieder-Seite; Werte wie in lib/memberFields.js. */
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
