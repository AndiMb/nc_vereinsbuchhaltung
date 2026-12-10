<template>
	<NcModal
		v-if="show"
		:show="show"
		labelId="vbh-modal-title-account"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-account" class="vbh-modal-title">
				{{ accountEditId ? t('Konto bearbeiten') : t('Neues Konto') }}
			</h2>
			<div class="vbh-form">
				<label>{{ t('Nummer') }}<input
					ref="numberInput"
					v-model="form.number"
					class="vbh-short"
					:placeholder="t('z.B. 4000')"></label>
				<label class="vbh-grow">{{ t('Bezeichnung') }}<input v-model="form.name" :placeholder="t('Kontoname')"></label>
			</div>
			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Kurzname (optional)') }}
					<input v-model="form.shortName" maxlength="64" :placeholder="t('z. B. Jugend-Events')">
				</label>
			</div>
			<p class="vbh-hint">
				{{ t('Steht in den Auswahllisten und im Journal statt der Bezeichnung – praktisch bei langen Namen. Gesucht wird weiter in beiden.') }}
			</p>
			<div class="vbh-form">
				<label>{{ t('Typ') }}
					<select v-model="form.type">
						<option value="income">{{ t('Ertrag (Einnahme)') }}</option>
						<option value="expense">{{ t('Aufwand (Ausgabe)') }}</option>
						<option value="asset">{{ t('Aktiv (Vermögen)') }}</option>
						<option value="liability">{{ t('Passiv (Verbindlichkeit)') }}</option>
						<option value="equity">{{ t('Eigenkapital') }}</option>
					</select>
				</label>
				<label class="vbh-grow">{{ t('Überkonto') }}
					<NcSelect
						v-model="accountParentOption"
						:options="accountParentOptions"
						:filterBy="accountFilterBy"
						label="label"
						:placeholder="t('– kein Überkonto –')"
						:clearable="true" />
				</label>
			</div>
			<div class="vbh-form">
				<label>{{ t('Kategorie') }}<input v-model="form.category" :placeholder="t('optional')"></label>
				<NcCheckboxRadioSwitch v-model="form.isBank">
					{{ t('Geldkonto (Bank/Kasse) – Bestand geht über Jahresgrenzen') }}
				</NcCheckboxRadioSwitch>
			</div>
			<div v-if="form.isBank" class="vbh-form">
				<label class="vbh-grow">{{ t('IBAN (optional)') }}
					<input
						v-model="form.iban"
						type="text"
						autocapitalize="characters"
						:placeholder="t('z. B. DE12 5001 0517 0648 4898 90')">
				</label>
			</div>
			<p v-if="form.isBank" class="vbh-hint">
				{{ t('Damit ordnet die App importierte Kontoauszüge dem richtigen Konto zu (bei mehreren Geldkonten), und Rechnungen nennen die Bankverbindung. Leerzeichen sind egal.') }}
			</p>
			<div v-if="form.isBank" class="vbh-form">
				<label class="vbh-grow">{{ t('PayPal-Adresse (optional)') }}
					<input
						v-model="form.paypalEmail"
						type="text"
						data-testid="account-paypal-email"
						autocapitalize="off">
				</label>
			</div>
			<p v-if="form.isBank" class="vbh-hint">
				{{ t('E-Mail-Adresse(n) des PayPal-Kontos für den PayPal-Import; mehrere durch Komma trennen.') }}
			</p>
			<div v-if="form.isBank" class="vbh-form">
				<NcCheckboxRadioSwitch v-model="form.countInTotal">
					{{ t('Zählt in den Geldbestand oben in der Kopfzeile') }}
				</NcCheckboxRadioSwitch>
			</div>
			<p v-if="form.isBank && !form.countInTotal" class="vbh-hint">
				{{ t('Dieses Konto bleibt aus der Zahl oben in der Kopfzeile heraus – sinnvoll z. B. bei einem Festgeldkonto, das nicht zum Tagesgeschäft gehört. In Kassenbericht, Vermögensübersicht und Saldenliste zählt es unverändert mit.') }}
			</p>
			<div v-if="form.type !== 'equity' && !form.isBank" class="vbh-form">
				<label class="vbh-grow">{{ t('Steuerliche Sphäre') }}
					<select v-model="form.sphere">
						<option value="">{{ t('– nicht zugeordnet –') }}</option>
						<option value="ideell">{{ t('Ideeller Bereich') }}</option>
						<option value="vermoegensverwaltung">{{ t('Vermögensverwaltung') }}</option>
						<option value="zweckbetrieb">{{ t('Zweckbetrieb') }}</option>
						<option value="wirtschaftlich">{{ t('Wirtschaftlicher Geschäftsbetrieb') }}</option>
					</select>
				</label>
				<button
					type="button"
					class="vbh-sphere-help"
					:title="t('Was bedeutet das?')"
					@click="$emit('help')">
					?
				</button>
			</div>
			<!-- Kostenstelle verpflichtend (Issue #334): nur bei eingeschaltetem Modul
			     und nur für Konten, die eine Kostenstelle tragen dürfen. -->
			<div v-if="showCostCenterRequired" class="vbh-form">
				<NcCheckboxRadioSwitch
					v-for="d in activeDimensions"
					:key="d.id"
					:modelValue="isRequired(d)"
					@update:modelValue="setRequired(d, $event)">
					{{ requiredSwitchLabel(d) }}
				</NcCheckboxRadioSwitch>
			</div>
			<p v-if="showCostCenterRequired && requiredHintText" class="vbh-hint">
				{{ requiredHintText }}
			</p>
			<div v-if="showCostCenter" class="vbh-form">
				<label class="vbh-grow">{{ t('Auswertungsgruppe') }}
					<select v-model="form.costCenterId">
						<option :value="null">{{ t('– keine Auswertungsgruppe –') }}</option>
						<option v-for="cc in costCenters" :key="cc.id" :value="cc.id">{{ cc.code }} · {{ cc.name }}</option>
					</select>
				</label>
			</div>
			<div v-if="form.type === 'equity'" class="vbh-form">
				<label class="vbh-grow">{{ t('Rücklagen-Art') }}
					<select v-model="form.reserveKind">
						<option value="">{{ t('– keine Rücklage –') }}</option>
						<option value="frei">{{ t('Freie Rücklage') }}</option>
						<option value="zweckgebunden">{{ t('Zweckgebundene Rücklage') }}</option>
						<option value="wiederbeschaffung">{{ t('Wiederbeschaffungsrücklage') }}</option>
					</select>
				</label>
			</div>
			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Beschreibung (optional)') }}
					<textarea
						v-model="form.description"
						class="vbh-note-textarea"
						rows="4"
						maxlength="10000"
						:placeholder="t('Wofür ist das Konto da, was wird hier gebucht?')" />
				</label>
			</div>
			<p class="vbh-hint">
				{{ t('Steht im Konto über den Buchungen. Markdown geht: **fett**, *kursiv*, Listen mit „-“ und Links wie [Satzung](https://…).') }}
			</p>
			<!-- Nur beim Bearbeiten: ein neues Konto ist immer aktiv. Der Weg
			     hierher fuehrt oft ueber den Loeschversuch eines bebuchten
			     Kontos, den AccountService::delete() genau hierauf verweist. -->
			<div v-if="accountEditId" class="vbh-form">
				<NcCheckboxRadioSwitch v-model="form.active" type="switch">
					{{ t('Konto aktiv') }}
				</NcCheckboxRadioSwitch>
			</div>
			<p v-if="accountEditId && !form.active" class="vbh-hint">
				{{ t('Ein inaktives Konto verschwindet aus allen Auswahllisten – bereits gebuchte Beträge, Berichte und die Historie bleiben unverändert. So werden Konten losgeworden, die sich wegen vorhandener Buchungen nicht löschen lassen.') }}
			</p>
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" @click="save">
					{{ accountEditId ? t('Speichern') : t('Anlegen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { toRef, toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { useAccounts } from '../composables/useAccounts.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useCostCenters } from '../composables/useCostCenters.js'
import { useDimensions } from '../composables/useDimensions.js'
import { accountFilterBy, accountOption } from '../lib/accountLabel.js'
import { accountRequiredHint, requiredSwitchLabel } from '../lib/dimensionInput.js'
import { focusOnOpen } from '../lib/modalFocus.js'

/**
 *
 */
function emptyForm() {
	return { number: '', name: '', shortName: '', description: '', type: 'income', category: '', isBank: false, countInTotal: true, parentId: null, sphere: '', reserveKind: '', iban: '', paypalEmail: '', costCenterId: null, requiredDimensionIds: [], active: true }
}

export default {
	name: 'AccountDialog',
	components: { NcModal, NcButton, NcSelect, NcCheckboxRadioSwitch },
	props: {
		show: { type: Boolean, default: false },
		// null = neues Konto anlegen, sonst das zu bearbeitende Konto
		accountEditId: { type: [Number, String], default: null },
		// Vorbelegung fuer ein neues Konto (aus dem aktuell gewaehlten Konto im
		// Konten-Tab abgeleitet) bzw. das zu bearbeitende Konto - Elternteil
		// bereitet dies weiterhin vor (openNewAccount/openEditAccount), da es von
		// Accounts-Tab-Kontext (selectedAccount) abhaengt, den der Dialog nicht kennt.
		initialForm: { type: Object, required: true },
		// Kostenstellen-Modus (group|account|manual): die Zuordnung am Konto
		// wird nur im Modus 'manual' ausgewertet - in den anderen waere das
		// Feld ein Bedienelement ohne Wirkung.
		costCenterMode: { type: String, default: 'group' },
	},

	emits: ['close', 'help', 'save', 'update:show'],

	setup() {
		// accountsSorted kommt direkt aus dem useAccounts-Singleton (fuer die
		// Ueberkonto-Auswahl, gleicher geteilter Zustand wie in App.vue).
		const accounts = useAccounts()
		// Kostenstellen ebenfalls aus dem geteilten Zustand: das Auswahlfeld
		// erscheint nur, wenn welche angelegt sind.
		const costCenters = useCostCenters()
		return {
			accountsSorted: accounts.accountsSorted,
			...toRefs(costCenters.state),
			bookingCostCentersEnabled: toRef(useBookingCostCenters().state, 'enabled'),
			enforceRequired: toRef(useBookingCostCenters().state, 'enforceRequired'),
			// Ein Schalter je aktiver Dimension (Issue #354)
			activeDimensions: useDimensions().activeDimensions,
		}
	},

	data() {
		return {
			// lokale Kopie statt direkter Prop-Mutation (Muster wie ruleForm in
			// SettingsRules.vue) - wird beim Oeffnen aus initialForm geklont.
			form: emptyForm(),
		}
	},

	computed: {
		// Nur wo die Zuordnung auch wirkt und zum Kontotyp passt: Geldkonten und
		// Eigenkapital tauchen in der Kostenstellen-Auswertung nicht auf
		// (Account::isResultRelevant() im Backend).
		/** „Kostenstelle verpflichtend“ (Issue #334): nur mit dem Modul und nur an Einnahmen-/Ausgabenkonten. */
		showCostCenterRequired() {
			return this.bookingCostCentersEnabled && (this.form.type === 'income' || this.form.type === 'expense')
		},

		showCostCenter() {
			return this.costCenterMode === 'manual'
				&& this.costCenters.length > 0
				&& this.form.type !== 'equity'
				&& !this.form.isBank
		},

		requiredHintText() {
			return accountRequiredHint(this.activeDimensions, this.form.requiredDimensionIds, this.enforceRequired)
		},

		parentOptions() {
			return this.accountsSorted.filter((a) => a.id !== this.accountEditId)
		},

		accountParentOptions() {
			return [
				{ id: null, label: this.t('– kein Überkonto –') },
				...this.parentOptions.map((a) => accountOption(a)),
			]
		},

		accountParentOption: {
			get() { return this.accountParentOptions.find((o) => o.id === this.form.parentId) ?? null },
			set(v) { this.form.parentId = v ? v.id : null },
		},
	},

	watch: {
		show(open) {
			if (open) {
				this.form = { ...emptyForm(), ...this.initialForm }
				focusOnOpen(this, () => this.$refs.numberInput)
			}
		},
	},

	methods: {
		requiredSwitchLabel,

		isRequired(dimension) { return this.form.requiredDimensionIds.includes(dimension.id) },

		// Eine Pflicht in einer inaktiven Dimension bleibt in der Liste und geht beim Speichern mit.
		setRequired(dimension, on) {
			const rest = this.form.requiredDimensionIds.filter((id) => id !== dimension.id)
			this.form.requiredDimensionIds = on ? [...rest, dimension.id].sort((a, b) => a - b) : rest
		},

		// Suchfilter fuer das Konto-Dropdown (Ziffern = Praefix der Kontonummer),
		// dieselbe reine Logik wie in SettingsRules.vue.
		accountFilterBy,

		save() {
			this.$emit('save', { ...this.form })
		},
	},
}
</script>
