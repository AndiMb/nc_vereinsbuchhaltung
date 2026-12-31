<template>
	<div>
		<p class="vbh-hint">
			{{ t('Rein optionales Zusatzmodul für Vereine, die Mitgliedsbeiträge per Lastschrift einziehen. Wer das nicht braucht, kann diesen Abschnitt einfach ignorieren.') }}
		</p>

		<div class="vbh-card">
			<h4>{{ t('Beitragsmodul') }}</h4>
			<p class="vbh-hint">
				{{ t('Diese Schalter wirken sofort, ein Speichern ist nicht nötig.') }}
			</p>
			<SettingsToggle :modelValue="membershipEnabled" :label="t('Reiter „Mitglieder“ und „Beiträge“ anzeigen')" @update:modelValue="changeMembershipEnabled">
				{{ t('Mitgliederliste und Sammeleinzug in der Hauptnavigation. Ist der Schalter aus, bleibt der Reiter ausgeblendet – auch wenn bereits Mitglieder angelegt sind; die Daten bleiben erhalten.') }}
			</SettingsToggle>
			<SettingsToggle :modelValue="selfServiceEnabled" :label="t('Self-Service „Mein Beitrag“ freischalten')" @update:modelValue="changeSelfServiceEnabled">
				{{ t('Betrifft nur Mitglieder, deren Nextcloud-Konto in der Mitgliederakte verknüpft ist – sie sehen dann ihre eigenen Stammdaten, unabhängig von einer Buchhaltungsrolle.') }}
			</SettingsToggle>
			<SettingsToggle
				:modelValue="selfServiceTransferSwitchEnabled"
				:disabled="!selfServiceEnabled"
				:label="t('Umstellung auf Überweisung durch Mitglieder erlauben')"
				@update:modelValue="changeSelfServiceTransferSwitchEnabled">
				{{ t('Mitglieder stellen ihre Zahlungsart unter „Mein Beitrag“ selbst auf Überweisung um. Nur in diese Richtung: zurück zur Lastschrift stellt der Vorstand um („Beitrag ändern“). Das Mandat bleibt bestehen und wird nur nicht mehr genutzt.') }}
			</SettingsToggle>
		</div>

		<!-- Gläubiger-ID und Konto braucht nur der Sammeleinzug des Beitragsmoduls;
		     bei ausgeschaltetem Modul bleiben sie gespeichert, aber verborgen. -->
		<template v-if="membershipEnabled">
			<div v-if="!isEuro()" class="vbh-card">
				<h4>{{ t('Lastschrift') }}</h4>
				<p class="vbh-hint">
					{{ t('SEPA-Lastschrift steht nur zur Verfügung, wenn die Vereinswährung Euro ist.') }}
				</p>
			</div>
			<div v-else class="vbh-card">
				<h4>{{ t('Lastschrift: Gläubiger-ID und Konto') }}</h4>
				<p class="vbh-hint">
					{{ t('Gläubiger-ID und einziehendes Konto werden für den Sammeleinzug gebraucht. Die Gläubiger-ID vergibt die Deutsche Bundesbank auf Antrag; am einziehenden Konto muss eine IBAN hinterlegt sein.') }}
				</p>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('SEPA-Gläubiger-ID') }}
						<input v-model="sepaCreditorIdModel" placeholder="DE98ZZZ09999999999">
					</label>
					<label class="vbh-grow">{{ t('Einziehendes Konto') }}
						<select v-model="sepaDebtorAccountIdModel">
							<option :value="null">
								{{ t('– Konto wählen –') }}
							</option>
							<option v-for="a in bankAccounts" :key="a.id" :value="a.id">
								{{ a.number }} · {{ a.name }}
							</option>
						</select>
					</label>
					<NcButton variant="primary" :disabled="storageSaving" @click="saveSettings">
						{{ t('Speichern') }}
					</NcButton>
				</div>
			</div>
		</template>
	</div>
</template>

<script>
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import SettingsToggle from './SettingsToggle.vue'
import { useAccounts } from '../composables/useAccounts.js'
import { isEuro } from '../lib/clubCurrency.js'

/**
 * Die beiden Angaben, ohne die kein Sammeleinzug zustande kommt, und der Schalter
 * fuer den Reiter „Beiträge" (ContributionsTab.vue). Betrag und Turnus eines
 * Mitglieds kommen von seiner Beitragsgruppe (ContributionGroupDialog.vue), nicht
 * aus einer vereinsweiten Einstellung. Die Pflege der Mandate selbst steht
 * in MembersList.vue, wo sie zusammen mit den Beiträgen hingehört – vorher
 * lagen beide in getrennten Abschnitten, und jedes Mitglied musste zweimal
 * angelegt werden.
 *
 * Schreiben dürfen nur Verwalter (siehe SettingsController::update()).
 */
export default {
	name: 'SettingsSepaBasics',
	components: { NcButton, SettingsToggle },
	props: {
		sepaCreditorId: { type: String, default: '' },
		sepaDebtorAccountId: { type: Number, default: null },
		membershipEnabled: { type: Boolean, default: false },
		// nur lesend - zeigt an, ob der Reiter unabhaengig vom Schalter schon
		// sichtbar ist (siehe App.vue::loadStorageSettings())
		// Self-Service-Zugang (Spec §3.4): einfacher Bool-Schalter, siehe
		// SelfServiceService/SettingsController.
		selfServiceEnabled: { type: Boolean, default: false },
		// Zusatzschalter zum Self-Service: Zahlungsart selbst auf Überweisung umstellen
		// (SelfServiceService::canSwitchToTransfer()); ohne Self-Service wirkungslos.
		selfServiceTransferSwitchEnabled: { type: Boolean, default: false },
		storageSaving: { type: Boolean, default: false },
		// Speichern des Elternteils (SettingsApp.vue): saveSettings nur für
		// Gläubiger-ID und Konto, saveModule nur für die Schalter
		saveSettings: { type: Function, required: true },
		saveModule: { type: Function, required: true },
	},

	emits: ['update:membershipEnabled', 'update:selfServiceEnabled', 'update:selfServiceTransferSwitchEnabled', 'update:sepaCreditorId', 'update:sepaDebtorAccountId'],

	setup() {
		return { ...toRefs(useAccounts().state) }
	},

	computed: {
		bankAccounts() { return this.accounts.filter((a) => a.isBank) },
		sepaCreditorIdModel: {
			get() { return this.sepaCreditorId },
			set(v) { this.$emit('update:sepaCreditorId', v) },
		},

		sepaDebtorAccountIdModel: {
			get() { return this.sepaDebtorAccountId },
			set(v) { this.$emit('update:sepaDebtorAccountId', v) },
		},
	},

	methods: {
		isEuro,
		// Kein reiner v-model-Setter: der neue Wert muss noch VOR dem Speichern
		// beim Elternteil ankommen, sonst sendet saveModule() den alten.
		changeMembershipEnabled(v) {
			this.$emit('update:membershipEnabled', v)
			this.saveModule()
		},

		changeSelfServiceEnabled(v) {
			this.$emit('update:selfServiceEnabled', v)
			this.saveModule()
		},

		changeSelfServiceTransferSwitchEnabled(v) {
			this.$emit('update:selfServiceTransferSwitchEnabled', v)
			this.saveModule()
		},
	},
}
</script>
