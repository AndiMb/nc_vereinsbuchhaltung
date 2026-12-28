<template>
	<div class="vbh-fieldgrid">
		<template v-for="field in fields" :key="field.id">
			<!-- Ein NcSelect bringt sein Eingabefeld selbst mit, deshalb eine verknüpfte statt einer umschließenden Beschriftung. -->
			<div v-if="field.type === 'multiselect'" class="vbh-field">
				<label :for="'vbh-customfield-' + field.id">{{ labelOf(field) }}</label>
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
			<label v-else-if="field.type === 'textarea'" class="vbh-span-6">{{ labelOf(field) }}
				<textarea
					:value="modelValue[field.id] ?? ''"
					rows="3"
					maxlength="5000"
					@input="set(field, $event.target.value)" />
			</label>
			<label v-else>{{ labelOf(field) }}
				<select v-if="field.type === 'select' || field.type === 'boolean'" :value="modelValue[field.id] ?? ''" @change="set(field, chosen(field, $event.target.value))">
					<option v-if="!isRequired(field)" value="">
						{{ t('– keine Angabe –') }}
					</option>
					<option v-else-if="(modelValue[field.id] ?? '') === ''" value="" disabled>
						{{ t('Bitte auswählen') }}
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
		/** Ob Pflichtfelder hier gelten (nicht bei externen Spendern). */
		enforceMandatory: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	methods: {
		isRequired(field) { return this.enforceMandatory && field.mandatory },

		labelOf(field) { return this.isRequired(field) ? this.tRaw('{name} (Pflichtfeld)', { name: field.name }) : field.name },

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
