<template>
	<NcModal
		:show="show"
		labelId="vbh-modal-title-member"
		size="large"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-member" class="vbh-modal-title">
				{{ isEdit ? (member.donorOnly ? t('Externer Spender') : t('Mitglied')) + ': ' + member.displayName : (form.donorOnly ? t('Externen Spender aufnehmen') : t('Mitglied aufnehmen')) }}
			</h2>

			<fieldset class="vbh-fieldset-reset" :disabled="isRedacted">
				<div class="vbh-form">
					<label>{{ t('Mitgliedstyp') }}
						<select v-model="form.memberType">
							<option value="person">{{ t('Person') }}</option>
							<option value="organisation">{{ t('Organisation') }}</option>
						</select>
					</label>
				</div>
				<NcCheckboxRadioSwitch v-model="form.donorOnly" type="switch" :disabled="isRedacted">
					{{ t('Kein Mitglied, nur Spender') }}
				</NcCheckboxRadioSwitch>
				<p v-if="form.donorOnly" class="vbh-hint">
					{{ t('Für Menschen und Organisationen, die per Lastschrift spenden, ohne Mitglied zu sein. Sie bekommen keinen Beitrag und kein Nextcloud-Konto und zählen nicht als Mitglied. Die Spende selbst legen Sie unter „Spenden“ an.') }}
				</p>
				<div v-if="form.memberType === 'person'" class="vbh-form">
					<label class="vbh-grow">{{ t('Vorname') }}
						<input ref="nameInput" v-model="form.firstName" :placeholder="t('optional')">
					</label>
					<label class="vbh-grow">{{ t('Nachname') }}
						<input v-model="form.lastName">
					</label>
				</div>
				<div v-else class="vbh-form">
					<label class="vbh-grow">{{ t('Name der Organisation') }}
						<input ref="orgInput" v-model="form.organizationName">
					</label>
				</div>

				<div class="vbh-form">
					<label class="vbh-grow">{{ t('E-Mail') }}
						<input v-model="form.email" type="email" :placeholder="t('Voraussetzung für Lastschrift')">
					</label>
					<label>{{ t('Telefon') }}
						<input v-model="form.phone">
					</label>
				</div>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Straße') }}
						<input v-model="form.street">
					</label>
					<label>{{ t('PLZ') }}
						<input v-model="form.postalCode" class="vbh-short">
					</label>
					<label>{{ t('Ort') }}
						<input v-model="form.city">
					</label>
				</div>
				<div class="vbh-form">
					<label>{{ t('Land') }}
						<CountrySelect v-model="form.country" />
					</label>
				</div>
				<div v-if="!form.donorOnly" class="vbh-form">
					<label>{{ t('Mitgliedsnummer') }}
						<input v-model="form.memberNumber" :placeholder="t('optional')">
					</label>
					<label>{{ t('Beigetreten am') }}
						<input v-model="form.joinedAt" type="date">
					</label>
				</div>
				<!-- Zusatzfelder (#320), vom Verein selbst festgelegt. -->
				<MemberCustomFields
					v-if="memberFields.length"
					v-model="form.customFields"
					:fields="memberFields"
					:disabled="isRedacted" />
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Interne Notiz') }}
						<textarea v-model="form.internalNote" rows="2" :placeholder="t('nicht im Self-Service sichtbar')" />
					</label>
				</div>
			</fieldset>

			<!-- In der Akte gehört „Speichern“ zu den Stammdaten darüber – alle anderen Abschnitte wirken sofort.
				Die Leiste steht deshalb gleich unter dem Formular, nicht am Ende eines langen Stapels. -->
			<div v-if="isEdit" class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSave || saving" @click="save">
					{{ t('Speichern') }}
				</NcButton>
			</div>

			<template v-if="!isEdit">
				<h3 class="vbh-modal-subtitle">
					{{ t('SEPA-Mandat (optional)') }}
				</h3>
				<p v-if="!form.donorOnly" class="vbh-hint">
					{{ t('Beides lässt sich auch später in der Akte ergänzen.') }}
				</p>
				<div class="vbh-form">
					<label>{{ t('Art der Unterschrift') }}
						<select v-model="form.signatureType">
							<option value="papier">
								{{ t('Papier') }}
							</option>
							<option value="elektronisch" :disabled="!hasEmail">
								{{ t('Elektronisch (Einmal-Link per Mail)') }}
							</option>
						</select>
					</label>
					<label class="vbh-grow">{{ t('IBAN') }}
						<input v-model="form.iban" placeholder="DE12 5001 0517 0648 4898 90">
					</label>
					<label>{{ t('BIC') }}
						<input v-model="form.bic" class="vbh-short" :placeholder="t('optional')">
					</label>
				</div>
				<div class="vbh-form">
					<label class="vbh-grow">{{ t('Kontoinhaber') }}
						<input v-model="form.accountHolder" :placeholder="t('sonst Anzeigename des Mitglieds')">
					</label>
					<label>{{ t('Mandatsreferenz') }}
						<input v-model="form.mandateReference" maxlength="35" :placeholder="t('sonst automatisch vergeben')">
					</label>
					<label v-if="form.signatureType === 'papier'">{{ t('Mandat unterschrieben am') }}
						<input v-model="form.signedDate" type="date">
					</label>
				</div>
				<p v-if="form.iban.trim() && form.signatureType === 'papier' && !form.signedDate" class="vbh-hint">
					{{ t('Ohne Unterschriftsdatum bleibt das Mandat ein Entwurf – erst das Datum aktiviert es sofort.') }}
				</p>
				<p v-if="form.iban.trim() && form.signatureType === 'elektronisch'" class="vbh-hint">
					{{ t('Nach dem Anlegen geht sofort ein Einmal-Link an die Mailadresse des Mitglieds – die Zustimmung dort aktiviert das Mandat.') }}
				</p>

				<h3 v-if="!form.donorOnly" class="vbh-modal-subtitle">
					{{ t('Beitrag (optional)') }}
				</h3>
				<div v-if="!form.donorOnly" class="vbh-form">
					<label class="vbh-grow">{{ t('Beitragsgruppe') }}
						<select v-model.number="form.groupId">
							<option :value="null">
								{{ t('– keine Zuweisung –') }}
							</option>
							<option v-for="g in feeGroups" :key="g.id" :value="g.id">
								{{ g.name }}
							</option>
						</select>
					</label>
				</div>
				<div v-if="selectedGroup" class="vbh-form">
					<label>{{ t('Turnus') }}
						<select v-model.number="form.intervalMonths">
							<option v-for="n in selectedGroup.allowedIntervals" :key="n" :value="n">
								{{ intervalLabel(n) }}
							</option>
						</select>
					</label>
					<label>{{ amountFieldLabel(isAnnualGroup(selectedGroup), currencySymbol()) }}
						<AmountInput v-model="form.monthlyAmount" class="vbh-short" />
					</label>
					<label>{{ t('Zahlungsart') }}
						<select v-model="form.paymentMethod" :disabled="!hasEmail">
							<option v-if="isEuro()" value="direct_debit">
								{{ t('Lastschrift') }}
							</option>
							<option value="ueberweisung">
								{{ t('Überweisung') }}
							</option>
						</select>
					</label>
				</div>
				<p v-if="selectedGroup && !hasEmail" class="vbh-hint">
					{{ t('Ohne Mailadresse ist keine Vorabinformation und kein Lastschrifteinzug möglich – Zahlungsart wird auf Überweisung gesetzt.') }}
				</p>
				<div v-if="selectedGroup" class="vbh-form">
					<label>{{ t('Gültig ab') }}
						<input v-model="form.validFrom" type="date">
					</label>
					<NcButton variant="secondary" :disabled="!canPreviewAssignment" @click="loadAssignmentPreview">
						{{ t('Vorschau') }}
					</NcButton>
				</div>
				<p v-if="assignmentPreview" class="vbh-hint">
					{{ t('Erste Periode: {from} bis {to} ({months}) · Einzugsbetrag {amount} · voraussichtlicher Einzugstermin {due}', {
						from: formatDate(assignmentPreview.periodStart),
						to: formatDate(assignmentPreview.periodEnd),
						months: n('%n Monat', '%n Monate', assignmentPreview.months),
						amount: euro(assignmentPreview.amountCents),
						due: formatDate(assignmentPreview.dueDate),
					}) }}
				</p>
				<p v-if="assignmentPreview && assignmentPreview.scheduledDueDate !== assignmentPreview.dueDate" class="vbh-hint">
					{{ t('Für einen Einzug am {scheduled} ist die Frist für die Vorabinformation schon zu knapp. Der erste Beitrag wird deshalb mit dem nächsten Termin am {due} eingezogen.', {
						scheduled: formatDate(assignmentPreview.scheduledDueDate),
						due: formatDate(assignmentPreview.dueDate),
					}) }}
				</p>

				<!-- Nextcloud-Konto: nur, wer in Nextcloud Konten anlegen darf (Administrator, delegierter oder Gruppen-Administrator). -->
				<template v-if="accountOptions && accountOptions.canCreate && !form.donorOnly">
					<h3 class="vbh-modal-subtitle">
						{{ t('Nextcloud-Konto (optional)') }}
					</h3>
					<NcCheckboxRadioSwitch v-model="form.createAccount" type="switch">
						{{ t('Nextcloud-Konto für dieses Mitglied anlegen') }}
					</NcCheckboxRadioSwitch>
					<NextcloudAccountFields
						v-if="form.createAccount"
						v-model:account="form.account"
						:options="accountOptions" />
				</template>

				<h3 v-if="!form.donorOnly" class="vbh-modal-subtitle">
					{{ t('Willkommens-Mail (optional)') }}
				</h3>
				<NcCheckboxRadioSwitch
					v-if="!form.donorOnly"
					v-model="form.sendWelcome"
					type="switch"
					:disabled="!hasEmail || !welcomeTemplate">
					{{ t('Willkommens-Mail an die Adresse des Mitglieds senden') }}
				</NcCheckboxRadioSwitch>
				<p v-if="!hasEmail && !form.donorOnly" class="vbh-hint">
					{{ t('Dafür wird eine E-Mail-Adresse gebraucht.') }}
				</p>
				<p v-else-if="!form.donorOnly" class="vbh-hint">
					{{ t('Unabhängig davon, ob das Mitglied ein Nextcloud-Konto bekommt. Die Vorlage steht in den Einstellungen unter „Willkommens-Mail“.') }}
				</p>
				<template v-if="form.sendWelcome && welcomeTemplate">
					<NcButton
						variant="tertiary"
						:aria-expanded="welcomeOpen ? 'true' : 'false'"
						@click="welcomeOpen = !welcomeOpen">
						{{ welcomeOpen ? t('Vorlage ausblenden') : t('Vorlage anzeigen und für dieses Mitglied anpassen') }}
					</NcButton>
					<WelcomeMailFields
						v-show="welcomeOpen"
						v-model:subject="form.welcomeSubject"
						v-model:body="form.welcomeBody"
						:placeholders="welcomeTemplate.placeholders" />
				</template>
			</template>

			<template v-else>
				<p v-if="member.redactedAt" class="vbh-hint vbh-hint--warning">
					{{ t('Diese Mitgliedsakte wurde am {datum} DSGVO-anonymisiert. Name, Kontaktdaten und personenbezogene Freitexte sind unwiderruflich entfernt; Stammdaten können nicht mehr bearbeitet werden.', { datum: formatDate(member.redactedAt) }) }}
				</p>

				<!-- Mandat-Verwaltung (Issue #100): eigene Komponente, die Akte reicht nur `changed` weiter.
					NcModal hält seinen Inhalt per v-show dauerhaft im DOM – `v-if="show"` + `:key` lässt das Panel
					bei jedem Öffnen (und jedem anderen Mitglied) neu laden statt den Stand der letzten Akte zu zeigen. -->
				<MandatePanel
					v-if="show && isEuro()"
					ref="mandatePanel"
					:key="member.id"
					:member="member"
					:readonly="isRedacted"
					@changed="$emit('changed')" />

				<!-- Die übrigen Abschnitte der Akte: je eine Trennlinie, dieselbe Überschrift, ein Satz Erläuterung höchstens. -->
				<section v-if="!member.donorOnly" class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Nextcloud-Konto') }}
					</h3>
					<div v-if="member.ncUserId" class="vbh-form vbh-form--center">
						<span v-if="member.ncLinkConfirmed">{{ linkedAccountText(member.ncUserId) }}</span>
						<span v-else>{{ pendingAccountText(member.ncUserId) }}</span>
						<NcButton
							v-if="!member.ncLinkConfirmed && !member.redactedAt"
							variant="secondary"
							:disabled="linking || !member.email"
							@click="doResendLink">
							{{ t('Bestätigungslink erneut senden') }}
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="linking"
							@click="doUnlink">
							{{ t('Verknüpfung lösen') }}
						</NcButton>
					</div>
					<div v-else>
						<p v-if="!member.email" class="vbh-hint">
							{{ t('Ohne Mailadresse gibt es keinen Vorschlag – erst speichern, dann verknüpfen.') }}
						</p>
						<template v-else>
							<NcButton
								variant="secondary"
								:disabled="linking"
								@click="loadSuggestions">
								{{ t('Vorschläge suchen') }}
							</NcButton>
							<ul v-if="suggestions.length" class="vbh-linksuggestions">
								<li v-for="s in suggestions" :key="s.uid">
									{{ s.displayName }} <span class="vbh-hint">({{ tRaw('Benutzer-ID {uid}', { uid: s.uid }) }}, {{ s.email }})</span>
									<NcButton
										variant="primary"
										size="small"
										:disabled="linking"
										@click="doLink(s)">
										{{ t('Verknüpfen') }}
									</NcButton>
								</li>
							</ul>
							<p v-else-if="suggestionsLoaded" class="vbh-hint">
								{{ t('Kein Nextcloud-Konto mit dieser Mailadresse gefunden.') }}
							</p>
						</template>
						<NcButton
							v-if="!member.redactedAt"
							variant="tertiary"
							:disabled="linking"
							@click="accountDialogOpen = true">
							{{ t('Neues Nextcloud-Konto anlegen …') }}
						</NcButton>
					</div>
				</section>

				<section v-if="!member.redactedAt && !member.donorOnly" class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Willkommens-Mail') }}
					</h3>
					<p v-if="!member.email" class="vbh-hint">
						{{ t('Ohne Mailadresse lässt sich keine Willkommens-Mail senden.') }}
					</p>
					<NcButton
						v-else
						variant="secondary"
						@click="welcomeDialogOpen = true">
						{{ t('Willkommens-Mail senden …') }}
					</NcButton>
				</section>

				<!-- Zuwendungsbestätigung (Issue #10); ersetzt, wenn eingeschaltet, die informelle Bestätigung darunter. -->
				<DonationReceiptSection
					v-if="show"
					:key="member.id"
					:memberId="member.id"
					@replacesInformal="donationReceiptsEnabled = $event" />

				<section v-if="!donationReceiptsEnabled && !member.donorOnly" class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Beitragsbestätigung') }}
					</h3>
					<p class="vbh-hint">
						{{ t('Bestätigung der bezahlten Beiträge eines Jahres – kein amtlicher Spendennachweis nach § 10b EStG.') }}
					</p>
					<div class="vbh-form">
						<label>{{ t('Beitragsjahr') }}
							<select v-model.number="certificateYear">
								<option v-for="y in certificateYears" :key="y" :value="y">
									{{ y }}
								</option>
							</select>
						</label>
						<NcButton variant="secondary" :href="certificateUrl" target="_blank">
							<template #icon>
								<NcIconSvgWrapper :path="mdiOpenInNew" :size="20" />
							</template>
							{{ t('Öffnen') }}
						</NcButton>
						<NcButton variant="secondary" :href="certificatePdfUrl" :download="true">
							<template #icon>
								<NcIconSvgWrapper :path="mdiFilePdfBox" :size="20" />
							</template>
							{{ t('PDF') }}
						</NcButton>
					</div>
				</section>

				<section class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Datenübersicht (Art. 15 DSGVO)') }}
					</h3>
					<p class="vbh-hint">
						{{ t('Druckfertige Auskunft über alle gespeicherten Daten – kein strukturierter Export nach Art. 20 DSGVO.') }}
					</p>
					<NcButton variant="secondary" :href="dataOverviewUrl" target="_blank">
						<template #icon>
							<NcIconSvgWrapper :path="mdiOpenInNew" :size="20" />
						</template>
						{{ t('Datenübersicht öffnen') }}
					</NcButton>
				</section>

				<section class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Austritt') }}
					</h3>
					<div v-if="member.leftAt" class="vbh-form">
						<span>{{ t('Austritt zum {datum}.', { datum: formatDate(member.leftAt) }) }}</span>
						<NcButton
							variant="tertiary"
							:disabled="leaving"
							@click="doReactivate">
							{{ t('Austritt zurücknehmen') }}
						</NcButton>
					</div>
					<div v-else class="vbh-form">
						<label>{{ t('Austrittsdatum') }}
							<input v-model="leaveDate" type="date">
						</label>
						<NcButton
							variant="secondary"
							:disabled="leaving || !leaveDate"
							@click="doLeave">
							{{ t('Austritt erklären') }}
						</NcButton>
					</div>
				</section>

				<!-- Anonymisierung und Löschen sind die endgültigen Schritte: zuletzt, beide als Textknopf im Fehlerton.
					Ist die Akte schon anonymisiert, sagt das der Hinweis ganz oben – dann entfällt der Abschnitt. -->
				<section v-if="!member.redactedAt" class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Anonymisierung (Art. 17 DSGVO)') }}
					</h3>
					<p v-if="anonymizationStatus && anonymizationStatus.eligible" class="vbh-hint vbh-hint--warning">
						{{ t('Anonymisierungsreif: die letzte zugehörige Buchung liegt mehr als 10 Jahre zurück – die Bestätigung ist irreversibel.') }}
					</p>
					<p v-else-if="anonymizationStatus && anonymizationStatus.cutoffDate" class="vbh-hint">
						{{ t('Noch nicht anonymisierungsreif (frühestens ab {datum} – 10 Jahre nach der letzten zugehörigen Buchung).', { datum: formatDate(anonymizationStatus.cutoffDate) }) }}
					</p>
					<p v-else-if="anonymizationStatus" class="vbh-hint">
						{{ t('Noch keine zugehörige Buchung – die 10-Jahres-Frist läuft noch nicht.') }}
					</p>
					<NcButton
						v-if="anonymizationStatus && anonymizationStatus.eligible"
						variant="tertiary"
						class="vbh-btn-danger"
						:disabled="anonymizing"
						@click="doAnonymize">
						{{ t('Jetzt anonymisieren') }}
					</NcButton>
				</section>

				<section class="vbh-akte-section">
					<h3 class="vbh-modal-subtitle">
						{{ t('Löschen') }}
					</h3>
					<!-- Was am Mitglied hängt, als Liste statt als Fließtext; Mandate, Zuweisungen und Forderungen bleiben als Nachweis erhalten. -->
					<NcNoteCard v-if="member.blockingReasons && member.blockingReasons.length" type="warning" :heading="t('Löschen nicht möglich')">
						<p>{{ t('Es hängt noch am Mitglied:') }}</p>
						<ul class="vbh-blockers">
							<li v-for="reason in member.blockingReasons" :key="reason">
								{{ reason }}
							</li>
						</ul>
						<p>{{ t('Sie bleiben als Nachweis erhalten. Für Datenschutzfälle gibt es die Anonymisierung.') }}</p>
					</NcNoteCard>
					<NcButton
						v-else
						variant="tertiary"
						class="vbh-btn-danger"
						:disabled="deleting"
						@click="doDelete">
						{{ t('Mitglied löschen') }}
					</NcButton>
				</section>
			</template>

			<div v-if="!isEdit" class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSave || saving" @click="save">
					{{ t('Aufnehmen') }}
				</NcButton>
			</div>

			<template v-if="isEdit && !isRedacted">
				<!-- v-if: ein dauerhaft eingehängtes NcModal behält seine veraltete Fokusfalle und zieht den Fokus aus dem Passwort-Dialog (Issue #150) zurück. -->
				<NextcloudAccountDialog
					v-if="accountDialogOpen"
					:show="accountDialogOpen"
					:member="member"
					@update:show="accountDialogOpen = $event"
					@close="accountDialogOpen = false"
					@changed="$emit('changed')" />
				<WelcomeMailDialog
					:show="welcomeDialogOpen"
					:member="member"
					@update:show="welcomeDialogOpen = $event"
					@close="welcomeDialogOpen = false" />
			</template>
		</div>
	</NcModal>
</template>

<script>
import { mdiFilePdfBox, mdiOpenInNew } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import AmountInput from './AmountInput.vue'
import CountrySelect from './CountrySelect.vue'
import DonationReceiptSection from './DonationReceiptSection.vue'
import MandatePanel from './MandatePanel.vue'
import MemberCustomFields from './MemberCustomFields.vue'
import NextcloudAccountDialog from './NextcloudAccountDialog.vue'
import NextcloudAccountFields from './NextcloudAccountFields.vue'
import WelcomeMailDialog from './WelcomeMailDialog.vue'
import WelcomeMailFields from './WelcomeMailFields.vue'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useMemberFields } from '../composables/useMemberFields.js'
import { accountPayload, emptyAccount, missingAccountFields } from '../lib/accountForm.js'
import { amountFieldLabel, amountPayload, groupDefaultAmount, isAnnualGroup } from '../lib/amountBasis.js'
import { currencySymbol, isEuro } from '../lib/clubCurrency.js'
import { clubToday } from '../lib/clubTime.js'
import { defaultCountry } from '../lib/countryDefault.js'
import { errMsg, formatCurrency, formatDate } from '../lib/format.js'
import { intervalLabel } from '../lib/frequency.js'
import { linkConfirmText, linkedAccountText, linkMailMessage, pendingAccountText } from '../lib/memberAccount.js'
import { memberFieldInputs } from '../lib/memberFields.js'
import { focusOnOpen } from '../lib/modalFocus.js'

function emptyForm(member, donorOnly = false, memberFields = []) {
	return {
		memberType: member?.memberType ?? 'person',
		// Externer Spender (#406): kein Mitglied, aber mit Mandat und Spende.
		donorOnly: member?.donorOnly ?? donorOnly,
		firstName: member?.firstName ?? '',
		lastName: member?.lastName ?? '',
		organizationName: member?.organizationName ?? '',
		email: member?.email ?? '',
		phone: member?.phone ?? '',
		street: member?.street ?? '',
		postalCode: member?.postalCode ?? '',
		city: member?.city ?? '',
		// Neue Mitglieder beginnen im Land der Person, die die App bedient; ein vorhandenes
		// Mitglied behält, was gespeichert ist (auch „nichts“).
		country: member ? (member.country ?? '') : defaultCountry(),
		memberNumber: member?.memberNumber ?? '',
		joinedAt: member?.joinedAt ?? clubToday(),
		internalNote: member?.internalNote ?? '',
		customFields: memberFieldInputs(memberFields, member),
		// Nur beim Anlegen relevant (siehe Template): das optionale Mandat
		// (Schritt 2) und die optionale Zuweisung (Schritt 3) des
		// Aufnahme-Assistenten gibt es nur, wenn kein Mitglied übergeben wurde
		// (Akte bearbeitet keins).
		...(member
			? {}
			: {
					signatureType: 'papier',
					iban: '',
					bic: '',
					accountHolder: '',
					mandateReference: '',
					signedDate: clubToday(),
					groupId: null,
					intervalMonths: 12,
					// Leer: den üblichen Betrag liefert die gewählte Beitragsgruppe (Watcher selectedGroup).
					monthlyAmount: '',
					// Ohne Mailadresse (beim Öffnen leer) ist nur Überweisung möglich; sobald
					// eine eingetragen wird, schaltet der Watcher hasEmail auf Lastschrift.
					paymentMethod: 'ueberweisung',
					validFrom: clubToday(),
					// Nextcloud-Konto und Willkommens-Mail (beide optional, beide aus): die Vorbelegung der
					// Kontoangaben aus den Stammdaten übernimmt der Watcher `suggestedAccount`.
					createAccount: false,
					account: emptyAccount(),
					sendWelcome: false,
					welcomeSubject: '',
					welcomeBody: '',
				}),
	}
}

/**
 * Mitglieder-Stammdaten anlegen/bearbeiten (Spec §2.2/§3.1). Ohne `member`-Prop
 * ist es die Aufnahme (mit optionalem Mandat+Beitrag in einem Zug, wie schon
 * bisher); mit `member`-Prop ist es die Akte – Stammdaten bearbeiten,
 * NC-Kontoverknüpfung (nur Vorschlag, nie Vollzug), Austritt und die
 * Löschsperre mit erklärender Meldung statt Ausgrauen.
 *
 * Frueher aus MembersList.vue (damals SettingsMembers.vue) herausgeloest,
 * siehe NAVIGATION-KONZEPT.md Abschnitt 4.
 */
export default {
	name: 'MemberDialog',
	components: {
		NcModal,
		NcButton,
		NcCheckboxRadioSwitch,
		NcIconSvgWrapper,
		NcNoteCard,
		AmountInput,
		CountrySelect,
		DonationReceiptSection,
		MandatePanel,
		MemberCustomFields,
		NextcloudAccountDialog,
		NextcloudAccountFields,
		WelcomeMailDialog,
		WelcomeMailFields,
	},

	props: {
		show: { type: Boolean, default: false },
		saving: { type: Boolean, default: false },
		/** null = Aufnahme, sonst die zu bearbeitende Mitglied-Akte (dekoriert, inkl. blockingReasons). */
		member: { type: Object, default: null },
		/** Abschnitt der Akte, zu dem beim Öffnen gescrollt wird – bisher nur 'mandate' (Aktion „Mandat verwalten“ der Mitgliederliste). */
		section: { type: String, default: '' },
		/** Aufnahme eines externen Spenders (#406): der Schalter ist vorbelegt. */
		donorPreset: { type: Boolean, default: false },
	},

	emits: ['close', 'save', 'update:show', 'changed'],

	setup() {
		return { ...toRefs(useContributionGroups().state), ...toRefs(useMemberFields().state), askConfirm: useConfirm().askConfirm }
	},

	data() {
		return {
			mdiFilePdfBox,
			mdiOpenInNew,
			form: emptyForm(this.member, this.donorPreset, this.memberFields),
			suggestions: [],
			suggestionsLoaded: false,
			linking: false,
			leaving: false,
			deleting: false,
			leaveDate: clubToday(),
			assignmentPreview: null,
			certificateYears: [],
			certificateYear: null,
			/** Amtliche Bestätigung enthält die Beiträge und ersetzt die informelle (meldet DonationReceiptSection). */
			donationReceiptsEnabled: false,
			anonymizationStatus: null,
			anonymizing: false,
			/** Auswahlen und Rechte für „Nextcloud-Konto anlegen“; null, solange nicht geladen (oder nicht erlaubt). */
			accountOptions: null,
			/** Vorlage der Willkommens-Mail aus den Einstellungen; null, solange nicht geladen. */
			welcomeTemplate: null,
			welcomeOpen: false,
			accountDialogOpen: false,
			welcomeDialogOpen: false,
		}
	},

	computed: {
		isEdit() { return this.member !== null },

		isRedacted() { return this.isEdit && !!this.member.redactedAt },

		hasEmail() { return this.form.email.trim() !== '' },

		selectedGroup() {
			return this.groups.find((g) => g.id === this.form.groupId) ?? null
		},

		/** Die Kontoangaben, die zu den Stammdaten passen (nur Aufnahme): Kontoname, Anzeigename, E-Mail. */
		suggestedAccount() {
			return emptyAccount(this.form)
		},

		canPreviewAssignment() {
			return this.form.intervalMonths && this.form.monthlyAmount !== '' && this.form.validFrom
		},

		canSave() {
			// Nach einer DSGVO-Anonymisierung (Issue #78) ist die Bearbeitung
			// gesperrt (siehe isRedacted/Fieldset im Template und die serverseitige
			// Spiegelung in MemberService::update()) - explizit statt sich darauf
			// zu verlassen, dass Vor-/Nachname nach der Schwärzung ohnehin leer sind.
			if (this.isRedacted) { return false }
			const named = this.form.memberType === 'organisation'
				? !!this.form.organizationName.trim()
				: !!this.form.lastName.trim()
			if (!named || this.isEdit) { return named }
			// Aufnahme: die optionalen Zusätze müssen vollständig sein, sobald sie eingeschaltet sind.
			if (this.form.createAccount && this.accountOptions && missingAccountFields(this.form.account, this.accountOptions).length > 0) {
				return false
			}
			// (Der Schalter der Willkommens-Mail ist ohne Mailadresse gesperrt und fällt mit ihr von selbst zurück.)
			return !this.form.sendWelcome || (this.form.welcomeSubject.trim() !== '' && this.form.welcomeBody.trim() !== '')
		},

		/** Druckfertige Live-Ansicht der Beitragsbestätigung (Issue #77) - öffnet in neuem Tab. */
		certificateUrl() {
			return api.memberCertificateUrl(this.member.id, this.certificateYear)
		},

		/** Dieselbe Bestätigung als PDF-Datei (Issue #364). */
		certificatePdfUrl() {
			return api.memberCertificatePdfUrl(this.member.id, this.certificateYear)
		},

		/** Druckfertige "Datenübersicht" (Art. 15 DSGVO, Issue #78) - öffnet in neuem Tab. */
		dataOverviewUrl() {
			return api.memberDataOverviewUrl(this.member.id)
		},
	},

	watch: {
		// immediate: der Dialog wird per v-if erst beim Oeffnen eingehaengt
		// (und als eigener Chunk nachgeladen) - show ist dann schon true.
		show: { immediate: true, handler(open) {
			if (!open) { return }
			this.form = emptyForm(this.member, this.donorPreset, this.memberFields)
			this.suggestions = []
			this.suggestionsLoaded = false
			this.leaveDate = clubToday()
			this.assignmentPreview = null
			this.certificateYears = []
			this.certificateYear = null
			this.anonymizationStatus = null
			this.welcomeOpen = false
			if (this.isEdit) {
				this.loadCertificateYears()
				if (!this.isRedacted) { this.loadAnonymizationStatus() }
			} else {
				this.loadAccountOptions()
				this.loadWelcomeTemplate()
			}
			if (this.isEdit && this.section === 'mandate') {
				this.scrollToMandate()
			} else {
				focusOnOpen(this, () => this.$refs.nameInput || this.$refs.orgInput)
			}
		} },

		// Kontoname, Anzeigename und E-Mail folgen den Stammdaten, solange niemand sie von Hand geändert hat
		// (der Wert entspricht noch dem Vorschlag zu den vorherigen Stammdaten).
		suggestedAccount(next, previous) {
			if (this.isEdit) { return }
			for (const field of ['userId', 'displayName', 'email']) {
				if (this.form.account[field] === previous[field]) {
					this.form.account[field] = next[field]
				}
			}
		},

		// Externe Spender bekommen weder Beitrag noch Konto noch Willkommens-Mail; schon Eingetragenes darf nicht unsichtbar mitgehen.
		'form.donorOnly': function(donorOnly) {
			if (!donorOnly || this.isEdit) { return }
			this.form.groupId = null
			this.form.createAccount = false
			this.form.sendWelcome = false
		},

		// Spec §3.1: "fehlt die Mailadresse, fällt Schritt 3 sichtbar auf
		// ueberweisung zurück, sagt warum" – die Mail-Pflicht greift hier direkt
		// an Ort und Stelle, weil Stammdaten (Schritt 1) und Beitrag (Schritt 3)
		// im selben Formular stehen.
		hasEmail(has) {
			if (this.isEdit) { return } // die Akte kennt keinen Beitrag-Schritt
			// Lastschrift gibt es nur in Euro (#202).
			this.form.paymentMethod = has && isEuro() ? 'direct_debit' : 'ueberweisung'
			// Ohne Adresse geht keine Willkommens-Mail.
			if (!has) { this.form.sendWelcome = false }
		},

		selectedGroup(group, previous) {
			if (!group) { return }
			if (!group.allowedIntervals.includes(this.form.intervalMonths)) {
				this.form.intervalMonths = group.defaultInterval
			}
			// Wechselt die Betragsangabe (pro Monat ↔ pro Jahr, Issue #270), hätte der schon eingetragene
			// Betrag eine andere Bedeutung: dann gilt der Standardbeitrag der neuen Gruppe.
			const basisChanged = !!previous && isAnnualGroup(previous) !== isAnnualGroup(group)
			if (this.form.monthlyAmount === '' || basisChanged) {
				this.form.monthlyAmount = groupDefaultAmount(group)
			}
			this.assignmentPreview = null
		},
	},

	methods: {
		isEuro,
		currencySymbol,
		amountFieldLabel,
		isAnnualGroup,
		intervalLabel,
		errMsg,
		formatDate,
		linkedAccountText,
		pendingAccountText,

		/**
		 * Springt zum Mandat-Bereich (Aktion „Mandat verwalten“ der Mitgliederliste). NcModal zeigt seinen
		 * Inhalt erst nach dem Öffnen, deshalb wird bis zu einer Sekunde lang gewartet, bis der Bereich da
		 * und sichtbar ist. Zusätzlich bekommt er den Fokus: NcModals Fokusfang springt nach der
		 * Öffnen-Animation sonst zum ersten Feld und scrollt den Dialog wieder nach oben – liegt der Fokus
		 * schon im Dialog, lässt er ihn stehen.
		 */
		scrollToMandate(attempt = 0) {
			const panel = this.$refs.mandatePanel?.$el
			if (!panel || panel.offsetParent === null) {
				if (attempt < 20) { setTimeout(() => this.scrollToMandate(attempt + 1), 50) }
				return
			}
			panel.focus({ preventScroll: true })
			panel.scrollIntoView({ block: 'start' })
		},

		euro(cents) { return formatCurrency(cents / 100) },

		stammdaten() {
			return {
				memberType: this.form.memberType,
				donorOnly: this.form.donorOnly,
				firstName: this.form.memberType === 'person' ? (this.form.firstName.trim() || null) : null,
				lastName: this.form.memberType === 'person' ? this.form.lastName.trim() : null,
				organizationName: this.form.memberType === 'organisation' ? this.form.organizationName.trim() : null,
				email: this.form.email.trim() || null,
				phone: this.form.phone.trim() || null,
				street: this.form.street.trim() || null,
				postalCode: this.form.postalCode.trim() || null,
				city: this.form.city.trim() || null,
				// Leer = Land entfernen (null ließe den alten Wert stehen).
				country: this.form.country || '',
				memberNumber: this.form.memberNumber.trim() || null,
				joinedAt: this.form.joinedAt,
				internalNote: this.form.internalNote.trim() || null,
				customFields: this.form.customFields,
			}
		},

		/** Was die angemeldete Person beim Konto-Anlegen darf und auswählen kann; ohne Recht bleibt der Abschnitt weg. */
		async loadAccountOptions() {
			try {
				const { data } = await api.nextcloudAccountOptions()
				this.accountOptions = data
			} catch (e) {
				this.accountOptions = null
				showError(this.errMsg(e, this.t('Die Angaben für das Konto konnten nicht geladen werden')))
			}
		},

		/** Die Vorlage der Willkommens-Mail als Vorbelegung (für diese eine Mail anpassbar). */
		async loadWelcomeTemplate() {
			try {
				const { data } = await api.welcomeMailTemplate()
				this.welcomeTemplate = data
				this.form.welcomeSubject = data.subject
				this.form.welcomeBody = data.body
			} catch (e) {
				this.welcomeTemplate = null
				showError(this.errMsg(e, this.t('Die Vorlage konnte nicht geladen werden')))
			}
		},

		save() {
			if (!this.canSave) { return }
			const payload = { stammdaten: this.stammdaten() }
			if (!this.isEdit) {
				payload.mandate = this.form.iban.trim()
					? {
							signatureType: this.form.signatureType,
							iban: this.form.iban.trim(),
							bic: this.form.bic.trim() || null,
							accountHolder: this.form.accountHolder.trim() || null,
							mandateReference: this.form.mandateReference.trim() || null,
							signedAt: this.form.signatureType === 'papier' ? (this.form.signedDate || null) : null,
						}
					: null
				payload.assignment = this.form.groupId
					? {
							groupId: this.form.groupId,
							intervalMonths: this.form.intervalMonths,
							// Unter dem Namen der Betragsangabe der Gruppe: monthlyAmount oder annualAmount (Issue #270).
							...amountPayload(isAnnualGroup(this.selectedGroup), Number(this.form.monthlyAmount)),
							paymentMethod: this.form.paymentMethod,
							validFrom: this.form.validFrom,
						}
					: null
				payload.account = this.form.createAccount && this.accountOptions
					? accountPayload(this.form.account)
					: null
				// Geht eine Willkommensmail raus und steht kein Passwort fest, bringt sie den Link zum
				// Passwort-Festlegen mit, und Nextcloud schickt keine eigene Einladung (lib/nextcloudAccount.js).
				payload.accountInvite = payload.account
					? {
							byWelcomeMail: this.form.sendWelcome && payload.account.password === '',
							requireEmail: Boolean(this.accountOptions.requireEmail),
						}
					: null
				// Unveränderte Texte gehen als null raus: dann gilt die Vorlage so, wie sie beim Versand in den Einstellungen steht.
				const unchanged = (text, template) => (text.trim() === template ? null : text.trim())
				payload.welcomeMail = this.form.sendWelcome
					? {
							subject: unchanged(this.form.welcomeSubject, this.welcomeTemplate.subject),
							body: unchanged(this.form.welcomeBody, this.welcomeTemplate.body),
						}
					: null
			}
			this.$emit('save', payload)
		},

		/** Vorschau der ersten (Prorata-)Periode samt vorgeschlagenem Einzugstermin (Spec §3.1 Schritt 3). */
		async loadAssignmentPreview() {
			try {
				const { data } = await api.previewNewAssignment({
					intervalMonths: this.form.intervalMonths,
					...amountPayload(isAnnualGroup(this.selectedGroup), this.form.monthlyAmount),
					groupId: this.form.groupId,
					validFrom: this.form.validFrom,
					// Nur bei Lastschrift kann die Vorabinfo-Frist den Termin verschieben.
					paymentMethod: this.form.paymentMethod,
				})
				this.assignmentPreview = data
			} catch (e) {
				this.assignmentPreview = null
				showError(this.errMsg(e, this.t('Vorschau konnte nicht geladen werden')))
			}
		},

		/** Beitragsjahre für die Jahresauswahl der Beitragsbestätigung (Issue #77). */
		async loadCertificateYears() {
			try {
				const { data } = await api.memberCertificateYears(this.member.id)
				this.certificateYears = data.years
				this.certificateYear = data.years[0] ?? null
			} catch (e) {
				showError(this.errMsg(e, this.t('Beitragsjahre konnten nicht geladen werden')))
			}
		},

		/** Anonymisierungsreife für den "Jetzt anonymisieren"-Knopf (Issue #78, Spec §3.8). */
		async loadAnonymizationStatus() {
			try {
				const { data } = await api.memberAnonymizationStatus(this.member.id)
				this.anonymizationStatus = data
			} catch (e) {
				showError(this.errMsg(e, this.t('Anonymisierungsstatus konnte nicht geladen werden')))
			}
		},

		/**
		 * Manuelle, irreversible Bestätigung der DSGVO-Anonymisierung (Spec
		 * §3.8) - kein Vollautomatismus, deshalb die deutliche Rückfrage.
		 */
		async doAnonymize() {
			if (!await this.askConfirm(
				this.t('Mitglied anonymisieren'),
				this.tRaw('Name, Kontaktdaten, Bankverbindungen und personenbezogene Freitexte von „{name}" unwiderruflich schwärzen? Das lässt sich nicht rückgängig machen.', { name: this.member.displayName }),
				this.t('Jetzt anonymisieren'),
				'error',
			)) { return }
			this.anonymizing = true
			try {
				await api.anonymizeMember(this.member.id)
				showSuccess(this.t('Mitglied anonymisiert.'))
				this.$emit('changed')
				this.$emit('close')
			} catch (e) {
				showError(this.errMsg(e, this.t('Anonymisierung fehlgeschlagen')))
			} finally {
				this.anonymizing = false
			}
		},

		async loadSuggestions() {
			this.linking = true
			try {
				const { data } = await api.memberLinkSuggestions(this.member.id)
				this.suggestions = data
				this.suggestionsLoaded = true
			} catch (e) { showError(this.errMsg(e, this.t('Vorschläge konnten nicht geladen werden'))) } finally { this.linking = false }
		},

		async doLink(account) {
			if (!await this.askConfirm(this.t('Mit Nextcloud-Konto verknüpfen'), linkConfirmText(this.member.displayName, account), this.t('Verknüpfen'), 'primary')) { return }
			this.linking = true
			try {
				const { data } = await api.linkMember(this.member.id, account.uid)
				const message = linkMailMessage(data)
				if (message.ok) { showSuccess(message.text) } else { showError(message.text) }
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Verknüpfen fehlgeschlagen'))) } finally { this.linking = false }
		},

		async doResendLink() {
			this.linking = true
			try {
				const { data } = await api.resendMemberLinkConfirmation(this.member.id)
				showSuccess(this.tRaw('Bestätigungslink an {email} gesendet.', { email: data.linkMailSentTo }))
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Der Bestätigungslink konnte nicht gesendet werden'))) } finally { this.linking = false }
		},

		async doUnlink() {
			if (!await this.askConfirm(this.t('Verknüpfung lösen'), this.t('Die Verknüpfung mit dem Nextcloud-Konto lösen? Das Mitglied und seine Historie bleiben bestehen.'), this.t('Lösen'), 'primary')) { return }
			this.linking = true
			try {
				await api.unlinkMember(this.member.id)
				showSuccess(this.t('Verknüpfung gelöst.'))
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Lösen fehlgeschlagen'))) } finally { this.linking = false }
		},

		async doLeave() {
			this.leaving = true
			try {
				await api.leaveMember(this.member.id, this.leaveDate)
				showSuccess(this.t('Austritt erklärt.'))
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Speichern fehlgeschlagen'))) } finally { this.leaving = false }
		},

		async doReactivate() {
			this.leaving = true
			try {
				await api.reactivateMember(this.member.id)
				showSuccess(this.t('Austritt zurückgenommen.'))
				this.$emit('changed')
			} catch (e) { showError(this.errMsg(e, this.t('Speichern fehlgeschlagen'))) } finally { this.leaving = false }
		},

		async doDelete() {
			if (!await this.askConfirm(this.t('Mitglied löschen'), this.tRaw('Mitglied „{name}" endgültig löschen?', { name: this.member.displayName }))) { return }
			this.deleting = true
			try {
				await api.deleteMember(this.member.id)
				showSuccess(this.t('Mitglied gelöscht.'))
				this.$emit('changed')
				this.$emit('close')
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) } finally { this.deleting = false }
		},
	},
}
</script>
