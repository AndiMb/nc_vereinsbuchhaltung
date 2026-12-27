<template>
	<NcModal
		:show="show"
		labelId="vbh-modal-title-cgroup"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-cgroup" class="vbh-modal-title">
				{{ groupEditId ? t('Beitragsgruppe bearbeiten') : t('Neue Beitragsgruppe') }}
			</h2>
			<div class="vbh-form">
				<label class="vbh-grow">{{ t('Name') }}
					<input ref="nameInput" v-model="form.name" :placeholder="t('z.B. Basisbeitrag')">
				</label>
			</div>
			<div class="vbh-form">
				<label>{{ t('Art') }}
					<select v-model="form.claimType" :disabled="basisLocked">
						<option value="beitrag">
							{{ t('Beitrag') }}
						</option>
						<option value="spende">
							{{ t('Spende') }}
						</option>
					</select>
				</label>
				<label v-if="donation" class="vbh-grow">{{ t('Erlöskonto (Ertrag)') }}
					<select v-model="form.accountId">
						<option :value="null">
							{{ t('– Standardkonto für Spenden –') }}
						</option>
						<option v-for="a in revenueAccounts" :key="a.id" :value="a.id">
							{{ a.label }}{{ a.unsuitable ? t(' (nicht geeignet)') : '' }}
						</option>
					</select>
				</label>
			</div>
			<p v-if="donation" class="vbh-hint">
				{{ t('Für regelmäßige Spenden per Lastschrift. Der Betrag steht an der einzelnen Spende (Unterreiter „Spenden“); eine Untergrenze und anteilige Beträge gibt es nicht.') }}
			</p>
			<!-- Betragsangabe (Issue #270): pro Monat (Monatsbeitrag × Turnus) oder pro Jahr (Jahresbeitrag exakt) -->
			<div v-if="!donation" class="vbh-form">
				<label>{{ t('Beträge gelten') }}
					<select v-model="form.amountBasis" :disabled="basisLocked">
						<option value="month">
							{{ t('pro Monat') }}
						</option>
						<option value="year">
							{{ t('pro Jahr') }}
						</option>
					</select>
				</label>
				<label>{{ annual ? t('Untergrenze ({currency}/Jahr)', { currency: currencySymbol() }) : t('Untergrenze ({currency}/Monat)', { currency: currencySymbol() }) }}
					<AmountInput v-model="form.minAmount" class="vbh-short" :placeholder="annual ? '25,00' : '5,00'" />
				</label>
				<label>{{ annual ? t('Standardbeitrag ({currency}/Jahr)', { currency: currencySymbol() }) : t('Standardbeitrag ({currency}/Monat)', { currency: currencySymbol() }) }}
					<AmountInput v-model="form.defaultAmount" class="vbh-short" :placeholder="annual ? '50,00' : '8,00'" />
				</label>
			</div>
			<p v-if="basisLocked" class="vbh-hint">
				{{ t('Art und Betragsangabe lassen sich nicht mehr ändern, weil die Gruppe schon Zuweisungen hat.') }}
			</p>
			<template v-if="annual">
				<p class="vbh-hint">
					{{ t('Ein volles Beitragsjahr kostet genau den Jahresbeitrag. Der Einzug ist dann nur jährlich möglich.') }}
				</p>
				<NcCheckboxRadioSwitch v-model="form.prorate" type="switch">
					{{ t('Angebrochenes Beitragsjahr anteilig berechnen') }}
				</NcCheckboxRadioSwitch>
				<p class="vbh-hint">
					{{ form.prorate
						? t('Bei Ein- oder Austritt im laufenden Jahr: Jahresbeitrag × Monate ÷ 12, auf den Cent gerundet.')
						: t('Bei Ein- oder Austritt im laufenden Jahr wird der volle Jahresbeitrag fällig.') }}
				</p>
			</template>
			<p v-if="groupEditId && !donation" class="vbh-hint">
				{{ t('Eine Erhöhung der Untergrenze läuft über die eigene Funktion „Untergrenze anheben" in der Gruppenliste – hier lässt sie sich nur absenken.') }}
			</p>
			<div v-if="!annual" class="vbh-form">
				<fieldset class="vbh-grow vbh-fieldset-reset">
					<legend class="vbh-legend">
						{{ t('Erlaubte Turnusse') }}
					</legend>
					<div class="vbh-checkrow">
						<NcCheckboxRadioSwitch
							v-for="n in intervalOptions"
							:key="n"
							:modelValue="form.allowedIntervals.includes(n)"
							@update:modelValue="setIntervalAllowed(n, $event)">
							{{ intervalLabel(n) }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>
			</div>
			<div class="vbh-form">
				<label v-if="!annual">{{ t('Standard-Turnus') }}
					<select v-model.number="form.defaultInterval">
						<option v-for="n in form.allowedIntervals" :key="n" :value="n">
							{{ intervalLabel(n) }}
						</option>
					</select>
				</label>
				<NcCheckboxRadioSwitch v-model="form.isActive" type="switch">
					{{ tc('Zustand', 'Aktiv') }}
				</NcCheckboxRadioSwitch>
			</div>
			<!-- Ermäßigter Beitrag: freiwillig, deshalb ein Schalter, der alles Weitere erst zeigt -->
			<template v-if="!donation">
				<NcCheckboxRadioSwitch
					:modelValue="reduced"
					type="switch"
					:disabled="!normalGroups.length && !reduced"
					@update:modelValue="setReduced">
					{{ t('Ermäßigter Beitrag: Mitglieder müssen einen Nachweis hochladen') }}
				</NcCheckboxRadioSwitch>
				<p v-if="!normalGroups.length && !reduced" class="vbh-hint">
					{{ t('Dafür braucht es zuerst eine Gruppe für den normalen Beitrag, mit denselben Turnussen und derselben Betragsangabe.') }}
				</p>
				<template v-if="reduced">
					<div class="vbh-form">
						<label class="vbh-grow">{{ t('Ohne gültigen Nachweis gilt') }}
							<select v-model="form.fallbackGroupId">
								<option v-for="g in normalGroups" :key="g.id" :value="g.id">
									{{ g.name }}
								</option>
							</select>
						</label>
						<label class="vbh-grow">{{ t('Was ist ein Nachweis?') }}
							<input v-model="form.proofHint" maxlength="128" :placeholder="t('z. B. Immatrikulationsbescheinigung')">
						</label>
					</div>
					<p class="vbh-hint">
						{{ t('Das Mitglied lädt den Nachweis unter „Mein Bereich“ hoch, Sie prüfen ihn und legen fest, bis wann er gilt. Vier Wochen vor dem Ende bittet die App per Mail um einen neuen. Kommt keiner, wechselt das Mitglied automatisch in den normalen Beitrag und erfährt es per Mail.') }}
					</p>
					<NcCheckboxRadioSwitch v-model="form.selfApply" type="switch">
						{{ t('Mitglieder können diese Ermäßigung selbst beantragen') }}
					</NcCheckboxRadioSwitch>
					<p v-if="form.selfApply" class="vbh-hint">
						{{ t('Wer den normalen Beitrag zahlt, sieht in „Mein Bereich“ den Knopf „Ermäßigung beantragen“ und lädt den Nachweis gleich mit hoch. Der Beitrag ändert sich erst, wenn Sie bestätigen.') }}
					</p>
					<p v-if="memberCount && !initialForm.fallbackGroupId" class="vbh-hint vbh-hint--warning">
						{{ n('In dieser Gruppe ist schon %n Mitglied. Es wird ab morgen per Mail um einen Nachweis gebeten und hat dafür vier Wochen Zeit.', 'In dieser Gruppe sind schon %n Mitglieder. Sie werden ab morgen per Mail um einen Nachweis gebeten und haben dafür vier Wochen Zeit.', memberCount) }}
					</p>
				</template>
			</template>
			<!-- Vorgabe-Kostenstelle (Issue #333): nur bei eingeschaltetem Modul -->
			<div v-if="costCentersEnabled" class="vbh-form">
				<div class="vbh-grow">
					<DefaultValueSelects
						v-model="form.defaults"
						:dimensions="dimensions"
						:values="costCentersState.bookingCostCenters"
						:valuesById="costCentersById"
						idPrefix="vbh-cgroup-default"
						showLabels />
				</div>
			</div>
			<p v-if="costCentersEnabled" class="vbh-hint">
				{{ contributionDefaultHint(defaultDimension, dimensions) }}
			</p>
			<!-- Abweichende Vorabinfo (#405), sonst gilt die Vorlage aus den Einstellungen -->
			<NcCheckboxRadioSwitch
				v-if="template"
				:modelValue="ownMail"
				type="switch"
				@update:modelValue="setOwnMail">
				{{ t('Eigene Vorabinfo zum Einzug für diese Gruppe') }}
			</NcCheckboxRadioSwitch>
			<PreNotificationFields
				v-if="template && ownMail"
				v-model:address="form.prenotification.address"
				v-model:subject="form.prenotification.subject"
				v-model:body="form.prenotification.body"
				:placeholders="template.placeholders"
				inherited />
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" @click="save">
					{{ groupEditId ? t('Speichern') : t('Anlegen') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { toRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcModal from '@nextcloud/vue/components/NcModal'
import AmountInput from './AmountInput.vue'
import DefaultValueSelects from './DefaultValueSelects.vue'
import PreNotificationFields from './PreNotificationFields.vue'
import api from '../api.js'
import { useAccounts } from '../composables/useAccounts.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useDimensions } from '../composables/useDimensions.js'
import { isAnnualGroup, isDonationGroup } from '../lib/amountBasis.js'
import { currencySymbol } from '../lib/clubCurrency.js'
import { contributionDefaultHint } from '../lib/dimensionInput.js'
import { intervalLabel } from '../lib/frequency.js'
import { focusOnOpen } from '../lib/modalFocus.js'
import { hasOwnPreNotification, ownText } from '../lib/preNotification.js'
import { accountOptions } from '../lib/sepaSettings.js'

const INTERVAL_OPTIONS = [1, 2, 3, 4, 6, 12]

function emptyForm() {
	// minAmount/defaultAmount stehen in der Betragsangabe der Gruppe: Monats- oder Jahresbeträge (Issue #270).
	return { name: '', claimType: 'beitrag', accountId: null, prenotification: { address: '', subject: '', body: '' }, amountBasis: 'month', prorate: true, minAmount: '', defaultAmount: '', allowedIntervals: [1, 12], defaultInterval: 12, isActive: true, defaults: [], fallbackGroupId: null, proofHint: '', selfApply: true }
}

/**
 * Anlegen/Bearbeiten einer Beitragsgruppe (Spec §2.2/§3.3, Issue #68). Die
 * Untergrenze lässt sich hier nur absenken - eine Erhöhung braucht die
 * eigene Vorschau (ContributionGroupsPanel::openMinAmountDialog()), weil sie
 * bestehende Zuweisungen mitzieht.
 */
export default {
	name: 'ContributionGroupDialog',
	components: { NcModal, NcButton, NcCheckboxRadioSwitch, AmountInput, DefaultValueSelects, PreNotificationFields },
	props: {
		show: { type: Boolean, default: false },
		groupEditId: { type: [Number, String], default: null },
		initialForm: { type: Object, required: true },
		/** Die Gruppe hat schon Zuweisungen: ihre Betragsangabe (pro Monat/pro Jahr) steht dann fest. */
		basisLocked: { type: Boolean, default: false },
		/** Alle Beitragsgruppen: eine davon ist der normale Beitrag zu einer Ermäßigung. */
		groups: { type: Array, default: () => [] },
		/** Mitglieder, die gerade in dieser Gruppe sind. */
		memberCount: { type: Number, default: 0 },
	},

	emits: ['close', 'save', 'update:show'],

	setup() {
		const costCenters = useBookingCostCenters()
		return {
			accounts: useAccounts().state,
			costCentersEnabled: toRef(costCenters.state, 'enabled'),
			// Vorgaben je Dimension (Issue #354)
			costCentersState: costCenters.state,
			dimensions: toRef(useDimensions().state, 'dimensions'),
			defaultDimension: useDimensions().defaultDimension,
			costCentersById: costCenters.bookingCostCentersById,
		}
	},

	data() {
		return {
			form: emptyForm(),
			intervalOptions: INTERVAL_OPTIONS,
			/** Allgemeine Vorlage der Vorabinfo: Platzhalter und Vorbelegung; ohne sie fehlt der Abschnitt. */
			template: null,
			ownMail: false,
		}
	},

	computed: {
		/** Beträge pro Jahr (Issue #270): nur der jährliche Turnus, dafür der Schalter „anteilig“. */
		annual() {
			return !this.donation && this.form.amountBasis === 'year'
		},

		reduced() { return this.form.fallbackGroupId !== null },

		/** Was als normaler Beitrag taugt; der Server prüft dasselbe (assertReductionFits). */
		normalGroups() {
			const intervals = this.annual ? [12] : this.form.allowedIntervals
			return this.groups.filter((g) => g.id !== this.groupEditId
				&& !isDonationGroup(g)
				&& !g.fallbackGroupId
				&& isAnnualGroup(g) === this.annual
				&& (g.isActive || g.id === this.form.fallbackGroupId)
				&& intervals.every((n) => g.allowedIntervals.includes(n)))
		},

		donation() { return this.form.claimType === 'spende' },

		revenueAccounts() { return accountOptions(this.accounts.accounts, 'income', this.form.accountId) },
	},

	watch: {
		show(open) {
			if (open) {
				this.form = { ...emptyForm(), ...this.initialForm }
				this.form.prenotification = { ...this.form.prenotification }
				this.ownMail = hasOwnPreNotification(this.form.prenotification)
				this.loadTemplate()
				focusOnOpen(this, () => this.$refs.nameInput)
			}
		},

		/** Passt die gewählte normale Gruppe nicht mehr (Turnus, Betragsangabe), rückt die nächste passende nach. */
		normalGroups(groups) {
			if (this.reduced && !groups.some((g) => g.id === this.form.fallbackGroupId)) {
				this.form.fallbackGroupId = groups[0]?.id ?? null
			}
		},

		'form.allowedIntervals': function(intervals) {
			if (!intervals.includes(this.form.defaultInterval) && intervals.length > 0) {
				this.form.defaultInterval = intervals[0]
			}
		},
	},

	methods: {
		contributionDefaultHint,
		currencySymbol,
		intervalLabel,

		setReduced(on) { this.form.fallbackGroupId = on ? this.normalGroups[0]?.id ?? null : null },

		/** Die Häkchen schalten je einen Turnus; die Liste bleibt aufsteigend sortiert. */
		setIntervalAllowed(months, allowed) {
			const without = this.form.allowedIntervals.filter((n) => n !== months)
			this.form.allowedIntervals = allowed ? [...without, months].sort((a, b) => a - b) : without
		},

		async loadTemplate() {
			try {
				const { data } = await api.preNotificationTemplate()
				this.template = data
				if (this.ownMail) { this.fillText() }
			} catch {
				// Ohne Vorlage bleibt der Abschnitt weg; save() lässt die gespeicherte Vorabinfo dann unverändert.
				this.template = null
			}
		},

		/** Eingeschaltet beginnt der Text mit dem, was bisher gilt. */
		setOwnMail(own) {
			this.ownMail = own
			if (own) { this.fillText() }
		},

		fillText() {
			const mail = this.form.prenotification
			if (mail.subject !== '' || mail.body !== '') { return }
			mail.subject = this.template.subject || this.template.defaults.subject
			mail.body = this.template.body || this.template.defaults.body
		},

		/** Unverändert übernommener Text wird nicht gespeichert: dann gilt weiter die allgemeine Vorlage. */
		preNotificationPayload() {
			if (!this.ownMail) { return { address: '', subject: '', body: '' } }
			const { address, subject, body } = this.form.prenotification
			if (subject.trim() === this.template.subject && body.trim() === this.template.body) { return { address, subject: '', body: '' } }
			return { address, ...ownText({ subject, body }, this.template) }
		},

		save() {
			// Die Vorgaben gehen nur bei eingeschaltetem Modul mit: fehlt
			// das Feld, lässt der Server den gespeicherten Wert stehen.
			const { defaults, minAmount, defaultAmount, amountBasis, ...common } = this.form
			delete common.prenotification
			// Eine Spendengruppe hat keine Betragsangabe; der Server setzt sie selbst.
			const fields = {
				...common,
				...(this.donation ? {} : { amountBasis }),
				...(this.template ? { prenotification: this.preNotificationPayload() } : {}),
			}
			// Die Beträge gehen unter dem Namen ihrer Betragsangabe raus; ein Jahresbetrag wird nur jährlich eingezogen.
			const rest = this.annual
				? { ...fields, minAnnualAmount: minAmount, defaultAnnualAmount: defaultAmount, allowedIntervals: [12], defaultInterval: 12 }
				: { ...fields, minMonthlyAmount: this.donation ? 0 : minAmount, defaultMonthlyAmount: this.donation ? 0 : defaultAmount }
			this.$emit('save', this.costCentersEnabled ? { ...rest, defaults } : rest)
		},
	},
}
</script>
