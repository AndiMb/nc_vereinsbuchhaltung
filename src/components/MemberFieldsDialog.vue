<template>
	<NcModal
		:show="true"
		labelId="vbh-modal-title-memberfields"
		size="normal"
		:closeOnClickOutside="!editing && !saving"
		@close="$emit('close')">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-memberfields" class="vbh-modal-title">
				{{ title }}
			</h2>

			<template v-if="!editing">
				<p class="vbh-hint">
					{{ t('Eigene Angaben zu den Mitgliedern, zum Beispiel Status, Funktion, Gruppe oder Lizenz. Sie stehen in der Akte und lassen sich mit der Mitgliederliste einlesen.') }}
				</p>
				<p class="vbh-hint">
					{{ t('Mitglieder sehen ihre Zusatzfelder in der Datenübersicht (Art. 15 DSGVO). Erfassen Sie nur, was der Verein wirklich braucht.') }}
				</p>
				<ul v-if="memberFields.length" class="vbh-memberfields">
					<li v-for="(field, index) in memberFields" :key="field.id">
						<div class="vbh-memberfields-text">
							<strong>{{ field.name }}</strong>
							<span class="vbh-hint">{{ describe(field) }}</span>
						</div>
						<NcButton
							variant="tertiary"
							:disabled="saving || index === 0"
							:aria-label="tRaw('{name} nach oben', { name: field.name })"
							@click="move(index, -1)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiArrowUp" :size="20" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="saving || index === memberFields.length - 1"
							:aria-label="tRaw('{name} nach unten', { name: field.name })"
							@click="move(index, 1)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiArrowDown" :size="20" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="saving"
							:aria-label="tRaw('{name} bearbeiten', { name: field.name })"
							@click="edit(field)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" :size="20" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="saving"
							:aria-label="tRaw('{name} löschen', { name: field.name })"
							@click="remove(field)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" :size="20" />
							</template>
						</NcButton>
					</li>
				</ul>
				<p v-else>
					{{ t('Noch kein Zusatzfeld angelegt.') }}
				</p>
				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" @click="$emit('close')">
						{{ t('Schließen') }}
					</NcButton>
					<NcButton variant="primary" :disabled="saving" @click="edit(null)">
						{{ t('Zusatzfeld anlegen') }}
					</NcButton>
				</div>
			</template>

			<form v-else @submit.prevent="save">
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Bezeichnung') }}
						<input ref="name" v-model="form.name" maxlength="64">
					</label>
					<label>{{ t('Typ') }}
						<select v-model="form.type" :disabled="typeLocked">
							<option v-for="type in types" :key="type.id" :value="type.id">{{ type.label }}</option>
						</select>
					</label>
				</div>
				<p v-if="typeLocked" class="vbh-hint">
					{{ t('Der Typ steht fest, weil das Feld schon bei Mitgliedern ausgefüllt ist.') }}
				</p>

				<fieldset v-if="withOptions" class="vbh-fieldset-reset vbh-memberfields-options">
					<legend class="vbh-legend">
						{{ t('Auswahlmöglichkeiten') }}
					</legend>
					<div v-for="(option, index) in form.options" :key="option.key" class="vbh-inputgroup">
						<input
							ref="optionInputs"
							v-model="option.label"
							maxlength="64"
							:aria-label="t('Auswahlmöglichkeit {nummer}', { nummer: index + 1 })"
							@keydown.enter.prevent="addOption">
						<NcButton
							variant="tertiary"
							:aria-label="t('Auswahlmöglichkeit {nummer} entfernen', { nummer: index + 1 })"
							@click="form.options.splice(index, 1)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" :size="20" />
							</template>
						</NcButton>
					</div>
					<NcButton variant="secondary" @click="addOption">
						{{ t('Auswahlmöglichkeit hinzufügen') }}
					</NcButton>
				</fieldset>

				<NcCheckboxRadioSwitch v-model="form.showInList" type="switch">
					{{ t('In der Mitgliederliste zeigen') }}
				</NcCheckboxRadioSwitch>
				<p class="vbh-hint">
					{{ t('Als eigene Spalte; bei Ja/Nein und Auswahl zusätzlich als Filter.') }}
				</p>

				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" :disabled="saving" @click="editing = false">
						{{ t('Abbrechen') }}
					</NcButton>
					<NcButton variant="primary" type="submit" :disabled="!canSave || saving">
						{{ current ? t('Speichern') : t('Anlegen') }}
					</NcButton>
				</div>
			</form>
		</div>
	</NcModal>
</template>

<script>
import { mdiArrowDown, mdiArrowUp, mdiDelete, mdiPencil } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcModal from '@nextcloud/vue/components/NcModal'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useMemberFields } from '../composables/useMemberFields.js'
import { errMsg } from '../lib/format.js'
import { hasOptions, memberFieldTypes } from '../lib/memberFields.js'

/** Zählt die Zeilen der Auswahlmöglichkeiten durch: neue haben noch keine ID vom Server. */
let optionKey = 0

/**
 * Zusatzfelder der Mitglieder festlegen (#320): Liste und Formular in einem
 * Dialog. Eingehängt wird er per v-if. `changed` meldet, dass sich Werte an
 * den Mitgliedern geändert haben (gelöschtes Feld).
 */
export default {
	name: 'MemberFieldsDialog',
	components: { NcButton, NcCheckboxRadioSwitch, NcIconSvgWrapper, NcModal },

	emits: ['close', 'changed'],

	setup() {
		const fields = useMemberFields()
		return { ...toRefs(fields.state), loadMemberFields: fields.loadMemberFields, askConfirm: useConfirm().askConfirm }
	},

	data() {
		return {
			mdiArrowDown,
			mdiArrowUp,
			mdiDelete,
			mdiPencil,
			types: memberFieldTypes(),
			editing: false,
			/** Das bearbeitete Feld; null = neu. */
			current: null,
			form: { name: '', type: 'text', options: [], showInList: false },
			saving: false,
		}
	},

	computed: {
		title() {
			if (!this.editing) { return this.t('Zusatzfelder') }
			return this.current ? this.t('Zusatzfeld bearbeiten') : this.t('Zusatzfeld anlegen')
		},

		typeLocked() { return !!this.current && this.current.usageCount > 0 },

		withOptions() { return hasOptions(this.form.type) },

		canSave() {
			return this.form.name.trim() !== ''
				&& (!this.withOptions || this.form.options.some((o) => o.label.trim() !== ''))
		},
	},

	watch: {
		withOptions(on) {
			if (on && this.form.options.length === 0) { this.form.options.push({ key: ++optionKey, label: '' }) }
		},
	},

	mounted() {
		// Die Zahl der ausgefüllten Mitglieder soll stimmen: sie sperrt den Typ und steht in der Löschfrage.
		this.loadMemberFields({ force: true })
	},

	methods: {
		describe(field) {
			return [
				this.types.find((type) => type.id === field.type)?.label,
				field.options.map((o) => o.label).join(', '),
				field.showInList ? this.t('in der Liste') : '',
				this.n('bei %n Mitglied ausgefüllt', 'bei %n Mitgliedern ausgefüllt', field.usageCount),
			].filter(Boolean).join(' · ')
		},

		edit(field) {
			this.current = field
			this.form = {
				name: field?.name ?? '',
				type: field?.type ?? 'text',
				options: (field?.options ?? []).map((o) => ({ ...o, key: ++optionKey })),
				showInList: field?.showInList ?? true,
			}
			this.editing = true
			this.$nextTick(() => this.$refs.name?.focus())
		},

		addOption() {
			this.form.options.push({ key: ++optionKey, label: '' })
			this.$nextTick(() => this.$refs.optionInputs?.at(-1)?.focus())
		},

		async save() {
			if (!this.canSave || this.saving) { return }
			this.saving = true
			const data = {
				name: this.form.name.trim(),
				type: this.form.type,
				options: this.withOptions
					? this.form.options.filter((o) => o.label.trim() !== '').map(({ id, label }) => ({ id, label: label.trim() }))
					: [],

				showInList: this.form.showInList,
			}
			try {
				if (this.current) {
					await api.updateMemberField(this.current.id, data)
				} else {
					await api.createMemberField(data)
				}
				await this.loadMemberFields({ force: true })
				this.editing = false
				showSuccess(this.t('Zusatzfeld gespeichert.'))
			} catch (e) {
				showError(errMsg(e, this.t('Zusatzfeld konnte nicht gespeichert werden')))
			} finally {
				this.saving = false
			}
		},

		async move(index, step) {
			const ids = this.memberFields.map((f) => f.id)
			ids.splice(index + step, 0, ...ids.splice(index, 1))
			this.saving = true
			try {
				await api.reorderMemberFields(ids)
				await this.loadMemberFields({ force: true })
			} catch (e) {
				showError(errMsg(e, this.t('Die Reihenfolge konnte nicht gespeichert werden')))
			} finally {
				this.saving = false
			}
		},

		async remove(field) {
			const question = [
				this.tRaw('Zusatzfeld „{name}“ löschen?', { name: field.name }),
				field.usageCount > 0
					? this.n('Der Eintrag bei %n Mitglied geht dabei endgültig verloren.', 'Die Einträge bei %n Mitgliedern gehen dabei endgültig verloren.', field.usageCount)
					: '',
			].filter(Boolean).join(' ')
			if (!await this.askConfirm(this.t('Zusatzfeld löschen'), question)) { return }
			this.saving = true
			try {
				await api.deleteMemberField(field.id)
				await this.loadMemberFields({ force: true })
				this.$emit('changed')
				showSuccess(this.t('Zusatzfeld gelöscht.'))
			} catch (e) {
				showError(errMsg(e, this.t('Zusatzfeld konnte nicht gelöscht werden')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-memberfields {
	margin: 12px 0;
	padding: 0;
	list-style: none;
}

.vbh-memberfields li {
	display: flex;
	align-items: center;
	gap: 2px;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.vbh-memberfields-text {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	min-width: 0;
	overflow-wrap: anywhere;
}

.vbh-memberfields-options {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 6px;
	margin: 12px 0;
}

.vbh-memberfields-options .vbh-inputgroup {
	width: 100%;
}
</style>
