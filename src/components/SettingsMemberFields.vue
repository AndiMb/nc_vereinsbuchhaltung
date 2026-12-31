<template>
	<div class="vbh-card">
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
			<div class="vbh-form">
				<NcButton variant="primary" :disabled="saving" @click="edit(null)">
					{{ t('Zusatzfeld anlegen') }}
				</NcButton>
			</div>
		</template>

		<form v-else @submit.prevent="save">
			<h4 class="vbh-memberfields-title">
				{{ current ? t('Zusatzfeld bearbeiten') : t('Zusatzfeld anlegen') }}
			</h4>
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
			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Bereich') }}
					<input
						v-model="form.section"
						maxlength="64"
						list="vbh-memberfield-sections"
						:placeholder="t('Weitere Angaben')">
				</label>
				<datalist id="vbh-memberfield-sections">
					<option v-for="section in knownSections" :key="section" :value="section" />
				</datalist>
			</div>
			<p class="vbh-hint">
				{{ t('Felder mit demselben Bereich stehen auf der Seite des Mitglieds zusammen unter dieser Überschrift, zum Beispiel „Graduierungen“. Ohne Bereich stehen sie unter „Weitere Angaben“.') }}
			</p>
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

			<template v-if="countable">
				<NcCheckboxRadioSwitch v-model="form.showInStats" type="switch">
					{{ t('In der Statistik auswerten') }}
				</NcCheckboxRadioSwitch>
				<p class="vbh-hint">
					{{ t('Zählt unter Mitglieder → Statistik, wie viele Mitglieder welche Angabe haben.') }}
				</p>
			</template>
			<NcCheckboxRadioSwitch v-model="form.mandatory" type="switch">
				{{ t('Pflichtfeld') }}
			</NcCheckboxRadioSwitch>
			<p class="vbh-hint">
				{{ t('Ohne diese Angabe lassen sich Mitglieder nicht aufnehmen und ihre Stammdaten nicht speichern. Für externe Spender gilt das nicht.') }}
			</p>
			<p v-if="mandatoryWarning" class="vbh-hint vbh-hint--warning" role="status">
				{{ mandatoryWarning }}
			</p>

			<div class="vbh-form">
				<NcButton variant="tertiary" :disabled="saving" @click="editing = false">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" type="submit" :disabled="!canSave || saving">
					{{ current ? t('Speichern') : t('Anlegen') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script>
import { mdiArrowDown, mdiArrowUp, mdiDelete, mdiPencil } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { errMsg } from '../lib/format.js'
import { hasOptions, isCountable, memberFieldSections, memberFieldTypes } from '../lib/memberFields.js'
import { moved } from '../lib/reportDefinition.js'

/** Zählt die Zeilen der Auswahlmöglichkeiten durch: neue haben noch keine ID vom Server. */
let optionKey = 0

/**
 * Zusatzfelder der Mitglieder festlegen (#320): Liste und Formular in einer
 * Karte. Ausgefüllt werden sie auf der Mitglieder-Seite (MemberCustomFields.vue).
 */
export default {
	name: 'SettingsMemberFields',
	components: { NcButton, NcCheckboxRadioSwitch, NcIconSvgWrapper },

	setup() {
		return { askConfirm: useConfirm().askConfirm }
	},

	data() {
		return {
			mdiArrowDown,
			mdiArrowUp,
			mdiDelete,
			mdiPencil,
			types: memberFieldTypes(),
			/** Anders als in useMemberFields.js samt `usageCount` (sperrt den Typ, steht in der Löschfrage) und `missingCount` (Warnung beim Pflichtfeld). */
			memberFields: [],
			editing: false,
			/** Das bearbeitete Feld; null = neu. */
			current: null,
			form: { name: '', type: 'text', section: '', options: [], showInList: false, showInStats: false, mandatory: false },
			saving: false,
		}
	},

	computed: {
		typeLocked() { return !!this.current && this.current.usageCount > 0 },

		withOptions() { return hasOptions(this.form.type) },

		countable() { return isCountable(this.form.type) },

		/** Was das Einschalten auslöst, bevor es gespeichert wird. */
		mandatoryWarning() {
			if (!this.form.mandatory || this.current?.mandatory) { return '' }
			if (!this.current) {
				return this.t('Bei allen bisherigen Mitgliedern fehlt diese Angabe noch. Ihre Stammdaten lassen sich erst wieder speichern, wenn sie ergänzt ist.')
			}
			return this.current.missingCount > 0
				? this.n('Bei %n Mitglied fehlt diese Angabe. Seine Stammdaten lassen sich erst wieder speichern, wenn sie ergänzt ist.', 'Bei %n Mitgliedern fehlt diese Angabe. Ihre Stammdaten lassen sich erst wieder speichern, wenn sie ergänzt ist.', this.current.missingCount)
				: ''
		},

		knownSections() { return memberFieldSections(this.memberFields).sections.map((section) => section.title) },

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
		this.load().catch((e) => showError(errMsg(e, this.t('Zusatzfelder konnten nicht geladen werden'))))
	},

	methods: {
		async load() {
			this.memberFields = (await api.listMemberFields({ usage: true })).data
		},

		/** Schreibt und lädt neu; false (mit Meldung), wenn es nicht geklappt hat. */
		async write(request, failure) {
			this.saving = true
			try {
				await request()
				await this.load()
				return true
			} catch (e) {
				showError(errMsg(e, failure))
				return false
			} finally {
				this.saving = false
			}
		},

		describe(field) {
			return [
				this.types.find((type) => type.id === field.type)?.label,
				field.options.map((o) => o.label).join(', '),
				field.section ? this.tRaw('Bereich „{name}“', { name: field.section }) : '',
				field.mandatory ? this.t('Pflichtfeld') : '',
				field.showInList ? this.t('in der Liste') : '',
				field.showInStats ? this.t('in der Statistik') : '',
				this.n('bei %n Mitglied ausgefüllt', 'bei %n Mitgliedern ausgefüllt', field.usageCount),
			].filter(Boolean).join(' · ')
		},

		edit(field) {
			this.current = field
			this.form = {
				name: field?.name ?? '',
				type: field?.type ?? 'text',
				section: field?.section ?? '',
				options: (field?.options ?? []).map((o) => ({ ...o, key: ++optionKey })),
				showInList: field?.showInList ?? true,
				showInStats: field?.showInStats ?? false,
				mandatory: field?.mandatory ?? false,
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
			const data = {
				name: this.form.name.trim(),
				type: this.form.type,
				section: this.form.section.trim(),
				options: this.withOptions
					? this.form.options.filter((o) => o.label.trim() !== '').map(({ id, label }) => ({ id, label: label.trim() }))
					: [],

				showInList: this.form.showInList,
				showInStats: this.countable && this.form.showInStats,
				mandatory: this.form.mandatory,
			}
			const { current } = this
			if (await this.write(
				() => current ? api.updateMemberField(current.id, data) : api.createMemberField(data),
				this.t('Zusatzfeld konnte nicht gespeichert werden'),
			)) {
				this.editing = false
				showSuccess(this.t('Zusatzfeld gespeichert.'))
			}
		},

		async move(index, step) {
			const ids = moved(this.memberFields.map((f) => f.id), index, step)
			await this.write(() => api.reorderMemberFields(ids), this.t('Die Reihenfolge konnte nicht gespeichert werden'))
		},

		async remove(field) {
			const question = [
				this.tRaw('Zusatzfeld „{name}“ löschen?', { name: field.name }),
				field.usageCount > 0
					? this.n('Der Eintrag bei %n Mitglied geht dabei endgültig verloren.', 'Die Einträge bei %n Mitgliedern gehen dabei endgültig verloren.', field.usageCount)
					: '',
			].filter(Boolean).join(' ')
			if (!await this.askConfirm(this.t('Zusatzfeld löschen'), question)) { return }
			if (await this.write(() => api.deleteMemberField(field.id), this.t('Zusatzfeld konnte nicht gelöscht werden'))) {
				showSuccess(this.t('Zusatzfeld gelöscht.'))
			}
		},
	},
}
</script>

<style scoped>
.vbh-memberfields-title {
	margin: 0 0 12px;
}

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
