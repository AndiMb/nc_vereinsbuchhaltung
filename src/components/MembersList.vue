<template>
	<div>
		<template v-if="memberPage.target !== null">
			<MemberPage
				v-if="openedMember || typeof memberPage.target !== 'number'"
				:key="memberPage.target"
				:member="openedMember"
				:donorPreset="memberPage.target === NEW_DONOR"
				:section="memberPage.section"
				:save="saveMember"
				:neighbours="neighbours"
				@open="openMember"
				@changeFee="(assignment, mode) => openFeeDialog(openedMember, assignment, mode)"
				@assignFee="openAssignDialog(openedMember)"
				@showClaims="showClaims(openedMember)"
				@close="closeMember"
				@changed="reload" />
			<NcLoadingIcon v-else :size="36" :name="t('Mitglied wird geladen')" />
		</template>

		<!-- v-show: Suche, Filter und Position der Liste bleiben stehen, solange die Seite offen ist. -->
		<div v-show="memberPage.target === null">
			<div class="vbh-memberfilter">
				<label class="vbh-memberfilter-search">{{ t('Suchen') }}
					<!-- Bewusst ohne v-model: gefiltert wird erst über das entprellte search (onSearchInput). -->
					<input
						ref="searchInput"
						type="search"
						:placeholder="memberFields.length ? t('Name, IBAN, Mitgliedsnummer, E-Mail oder Zusatzfeld') : t('Name, IBAN, Mitgliedsnummer oder E-Mail')"
						@input="onSearchInput">
				</label>
				<!-- Zusatzfelder (#320) mit festen Werten, z. B. Status oder Gruppe. -->
				<label v-for="filter in fieldFilters" :key="filter.field.id" class="vbh-memberfilter-field">{{ filter.field.name }}
					<select v-model="fieldFilterValues[filter.field.id]">
						<option :value="undefined">{{ t('alle') }}</option>
						<option v-for="choice in filter.choices" :key="String(choice.value)" :value="choice.value">{{ choice.label }}</option>
					</select>
				</label>
				<NcCheckboxRadioSwitch v-model="onlyProblems">
					{{ t('nur Auffälligkeiten') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-if="donorCount > 0" v-model="withDonors">
					{{ t('auch externe Spender ({anzahl})', { anzahl: donorCount }) }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-if="leftCount > 0" v-model="withLeft">
					{{ t('auch Ausgetretene ({anzahl})', { anzahl: leftCount }) }}
				</NcCheckboxRadioSwitch>
				<!-- Für Sammelmails: die Adressen der gerade gezeigten Mitglieder, also auch nur die Treffer der Suche. -->
				<NcButton
					variant="secondary"
					:disabled="!mailList.addresses.length"
					:title="t('Adressen der angezeigten Mitglieder (ohne ausgetretene), durch Semikolon getrennt – für eine Sammelmail am besten ins Feld „Bcc“ einfügen')"
					@click="copyEmails">
					<template #icon>
						<NcIconSvgWrapper :path="mdiContentCopy" :size="20" />
					</template>
					{{ t('E-Mail-Adressen kopieren') }}
				</NcButton>
				<!-- Welche Spalten die Tabelle zeigt; gemerkt je Browser (lib/memberColumns.js). -->
				<NcActions
					v-if="!isMobile"
					:menuName="t('Spalten')"
					:forceMenu="true"
					variant="secondary">
					<template #icon>
						<NcIconSvgWrapper :path="mdiTableColumn" :size="20" />
					</template>
					<NcActionCheckbox
						v-for="column in columns"
						:key="column.id"
						:modelValue="!hiddenColumns.includes(column.id)"
						@update:modelValue="(visible) => toggleColumn(column.id, visible)">
						{{ column.label }}
					</NcActionCheckbox>
				</NcActions>
			</div>

			<p v-if="rows.length" class="vbh-hint vbh-membersummary">
				{{ summaryText }}
			</p>

			<div v-if="filteredRows.length && isMobile" class="vbh-cardlist">
				<MemberCard
					v-for="row in filteredRows"
					:key="row.key"
					v-memo="[row, listFields, linkSuggestions, linkingMemberId]"
					:row="row"
					:fields="listFields"
					:suggestions="linkSuggestions[row.member.id]"
					:linkingMemberId="linkingMemberId"
					@manageAssignments="(mode) => manageFee(row.member, mode)"
					@linkAccount="linkSuggestedAccount(row.member)"
					@openMember="(section) => openMember(row.member.id, section)" />
			</div>
			<div v-else-if="filteredRows.length" class="vbh-tablecard">
				<table class="vbh-table vbh-table--wide vbh-mlist-table" :style="tableStyle">
					<thead>
						<tr>
							<th>{{ t('Mitglied') }}</th>
							<!-- Bei table-layout: fixed zählt nur die Breite der Kopfzeile (lib/memberColumns.js); der Name bekommt den Rest. -->
							<th
								v-for="column in visibleColumns"
								:key="column.id"
								:class="{ num: column.id === 'amount' }"
								:style="{ width: `${column.width}px` }">
								{{ column.label }}
							</th>
							<th class="vbh-col-rowactions" />
						</tr>
					</thead>
					<tbody>
						<!-- v-memo: Öffnen und Blättern auf der Mitglieder-Seite sollen die verborgene Tabelle nicht neu aufbauen. -->
						<tr v-for="row in filteredRows" :key="row.key" v-memo="[row, visibleColumns, linkSuggestions, linkingMemberId]">
							<td>
								<div class="vbh-namecell">
									<!-- Der Name öffnet die Akte: der eine Weg dorthin. Das Zeilenmenü führt nur zum Mandat. -->
									<button
										type="button"
										class="vbh-linkbtn"
										:aria-label="`${t('Akte öffnen')}: ${row.displayName}`"
										@click="openMember(row.member.id)">
										{{ row.displayName }}
									</button>
									<span v-if="row.member.memberNumber" class="vbh-hint">#{{ row.member.memberNumber }}</span>
									<span v-if="row.member.donorOnly" class="vbh-pill vbh-pill--quiet">{{ t('Spender') }}</span>
									<span v-if="!row.member.active" class="vbh-pill vbh-pill--muted">{{ t('ausgetreten') }}</span>
									<span v-if="row.missingText" class="vbh-pill vbh-pill--warning" :title="row.missingText">{{ t('Angabe fehlt') }}</span>
									<span v-if="row.reviewLabel" class="vbh-pill vbh-pill--warning">{{ row.reviewLabel }}</span>
									<span v-if="!row.email" class="vbh-pill vbh-pill--quiet" :title="t('keine E-Mail – keine Vorankündigung möglich')">
										<NcIconSvgWrapper :path="mdiEmailOffOutline" :size="14" inline />
										{{ t('keine E-Mail') }}
									</span>
								</div>
							</td>
							<td v-for="field in tableFields" :key="field.id">
								<span class="vbh-mlist-clamp" :title="row.fieldTexts[field.id]">{{ row.fieldTexts[field.id] || '–' }}</span>
							</td>
							<td v-if="shows('bank')">
								<template v-if="row.mandate">
									<!-- Die IBAN steht ungekürzt: eine mit … abgeschnittene Nummer ist keine. Die Marke bricht darunter um. -->
									<span class="vbh-iban">{{ row.mandate.iban }}</span>
									<span v-if="row.mandate.statusTag" class="vbh-pill vbh-pill--warning">{{ row.mandate.statusTag }}</span>
								</template>
								<span v-else-if="row.fee && row.fee.free" class="vbh-hint">–</span>
								<span v-else-if="row.fee && !row.fee.needsMandate" class="vbh-hint">{{ t('Überweisung') }}</span>
								<span v-else class="vbh-hint">{{ t('kein Mandat') }}</span>
							</td>
							<td v-if="shows('amount')" class="num nowrap">
								{{ row.fee ? (row.fee.free ? t('beitragsfrei') : formatMoney(row.fee.amount)) : '–' }}
							</td>
							<td v-if="shows('frequency')">
								{{ row.fee ? row.fee.frequencyLabel : '–' }}
								<span v-if="row.moreFees > 0" class="vbh-hint">
									{{ n('+ %n weitere Zuweisung', '+ %n weitere Zuweisungen', row.moreFees) }}
								</span>
							</td>
							<td v-if="shows('due')" class="nowrap">
								{{ row.nextDueDate ? formatDate(row.nextDueDate) : '–' }}
							</td>
							<td v-if="shows('state')">
								<span v-if="row.fee" class="vbh-status" :class="`vbh-status--${row.fee.statusTone}`">{{ row.fee.statusLabel }}</span>
								<span v-else>–</span>
							</td>
							<td v-if="shows('account')">
								<MemberAccountCell
									:member="row.member"
									:suggestions="linkSuggestions[row.member.id]"
									:busy="linkingMemberId === row.member.id"
									@link="linkSuggestedAccount(row.member)"
									@open="openMember(row.member.id)" />
							</td>
							<td class="nowrap right">
								<!-- Alles Weitere zu einem Mitglied steht im Menü (⋯), mit Namen: Mitglied, Mandat, Beitrag.
								Zuweisungen werden nicht inline bearbeitet, ihre Stelle sind die Beitragsgruppen. -->
								<MemberRowMenu
									:row="row"
									@openMember="(section) => openMember(row.member.id, section)"
									@manageAssignments="(mode) => manageFee(row.member, mode)" />
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<NcEmptyContent
				v-if="!filteredRows.length"
				:name="rows.length ? t('Kein Eintrag passt zur Suche.') : t('Noch kein Mitglied aufgenommen.')"
				:description="rows.length ? '' : t('Mit „＋ Mitglied“ oben ein erstes Mitglied anlegen, oder eine Liste als CSV einlesen.')" />
		</div>

		<!-- Beitrag verwalten, aus dem Zeilenmenü und von der Mitglieder-Seite aus. -->
		<AssignmentChangeDialog
			:show="changeDialogOpen"
			:assignment="changeAssignment"
			:groups="feeGroups"
			:memberName="changeMemberName"
			:mode="changeMode"
			@close="changeDialogOpen = false"
			@update:show="changeDialogOpen = $event"
			@saved="onFeeChanged" />
		<AssignmentDialog
			:show="assignDialogOpen"
			:presetMemberId="presetMemberId"
			@close="assignDialogOpen = false"
			@update:show="assignDialogOpen = $event"
			@save="saveNewAssignment" />

		<MemberImportDialog
			:show="importDialogOpen"
			@update:show="importDialogOpen = $event"
			@close="importDialogOpen = false"
			@imported="reload" />
	</div>
</template>

<script>
import { mdiContentCopy, mdiEmailOffOutline, mdiTableColumn } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { defineAsyncComponent, toRefs } from 'vue'
import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AssignmentChangeDialog from './AssignmentChangeDialog.vue'
import AssignmentDialog from './AssignmentDialog.vue'
import MemberAccountCell from './MemberAccountCell.vue'
import MemberCard from './MemberCard.vue'
import MemberRowMenu from './MemberRowMenu.vue'
import api from '../api.js'
import { useAssignments } from '../composables/useAssignments.js'
import { useClaimOverview } from '../composables/useClaimOverview.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useContributionGroups } from '../composables/useContributionGroups.js'
import { useEinzugRequest } from '../composables/useEinzugRequest.js'
import { useFeeStatus } from '../composables/useFeeStatus.js'
import { useMandates } from '../composables/useMandates.js'
import { useMemberFields } from '../composables/useMemberFields.js'
import { NEW_DONOR, useMemberPage } from '../composables/useMemberPage.js'
import { useMembers } from '../composables/useMembers.js'
import { usePeriods } from '../composables/usePeriods.js'
import { copyText } from '../lib/clipboard.js'
import { clubToday } from '../lib/clubTime.js'
import { deCollator } from '../lib/collator.js'
import { errMsg, formatDate, formatMoney } from '../lib/format.js'
import { createMandateForMember } from '../lib/mandateCreate.js'
import { linkConfirmText, linkMailMessage } from '../lib/memberAccount.js'
import { memberColumns, memberTableWidth, readHiddenColumns, writeHiddenColumns } from '../lib/memberColumns.js'
import { collectEmails, EMAIL_SEPARATOR } from '../lib/memberEmails.js'
import { matchesMemberField, memberFieldFilters, memberFieldText, missingMandatoryOf } from '../lib/memberFields.js'
import { listNeighbours } from '../lib/memberPaging.js'
import { currentPause } from '../lib/memberPause.js'
import { buildMemberRow, groupByMember, isLiveAssignment, nextDueDates } from '../lib/memberRow.js'
import { confirmAccountCreation, createAndLinkAccount } from '../lib/nextcloudAccount.js'
import { nextTwelveMonths, periodAmount } from '../lib/prorata.js'

// Seite und Import sind eigene Chunks. MemberPage haengt per v-if erst beim
// Oeffnen ein; MemberImportDialog bewusst nicht (v-if dort liess beim Aushaengen eine
// NcModal-Fokusfalle zurueck: der naechste Dialog meldete "fallbackFocus ... not a node").
const MemberPage = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-memberpage" */ './MemberPage.vue'))
const MemberImportDialog = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-memberimportdialog" */ './MemberImportDialog.vue'))

/**
 * Mitgliederliste (Spec §2.2/§3.1, docs/specs/beitraege-sepa-modul-spec.md): jede
 * Zeile ist ein Mitglied, angereichert um sein SEPA-Mandat, seine Zuweisung zu
 * einer Beitragsgruppe und die nächste offene Forderung, falls vorhanden – alles
 * ist unabhängig vom Mitglied selbst (siehe Migration 000137/000138/000139).
 *
 * Mandat und Beitrag kommen aus dem Mandats- und Zuweisungsmodell (Mandate/
 * Assignment – der Aufnahme-Assistent und der CSV-Import legen dort an); die
 * Normalisierung für die Anzeige steckt in lib/memberRow.js. Die „Nächste
 * Fälligkeit" kommt aus der Forderungsübersicht (GET /claims/overview, eine
 * Abfrage für die ganze Liste). Zuweisungen werden hier nicht inline
 * bearbeitet – sie führen zu den Beitragsgruppen (`manage-assignments`). Der
 * Name öffnet die Akte (der eine Weg dorthin), das Zeilenmenü springt in der
 * Akte zum Mandat.
 *
 * Frueher SettingsMembers.vue im Einstellungen-Modal, jetzt Unterreiter
 * „Mitglieder" von ContributionsTab.vue, siehe NAVIGATION-KONZEPT.md
 * Abschnitt 4. Aufnahme und Akte sind eine eigene Seite (MemberPage.vue), die
 * an die Stelle der Liste tritt; welche offen ist, haelt useMemberPage.js.
 *
 * Erreichbar ab Rolle Buchhalter (siehe MemberController) – anders als der
 * Einzug-Unterreiter *nicht* ab Revisor, weil hier unmaskierte Kontaktdaten
 * stehen (Spec §3.9).
 */
export default {
	name: 'MembersList',
	components: { NcActionCheckbox, NcActions, NcButton, NcCheckboxRadioSwitch, NcEmptyContent, NcIconSvgWrapper, NcLoadingIcon, AssignmentChangeDialog, AssignmentDialog, MemberAccountCell, MemberPage, MemberImportDialog, MemberCard, MemberRowMenu },
	props: {
		isMobile: { type: Boolean, default: false },
	},

	emits: ['manage-assignments', 'donor-created', 'show-claims'],

	setup() {
		const mandates = useMandates()
		const assignments = useAssignments()
		const members = useMembers()
		const memberFields = useMemberFields()
		const claimOverview = useClaimOverview()
		const feeStatus = useFeeStatus()
		const memberPage = useMemberPage()
		const groups = useContributionGroups()
		return {
			...toRefs(groups.state),
			selectedPeriod: usePeriods().selectedPeriod,
			loadContributionGroups: groups.loadContributionGroups,
			...toRefs(mandates.state),
			...toRefs(assignments.state),
			...toRefs(members.state),
			...toRefs(memberFields.state),
			loadMemberFields: memberFields.loadMemberFields,
			requestClaims: useEinzugRequest().requestClaims,
			claimOverview: claimOverview.state,
			loadClaimOverview: claimOverview.load,
			feeStatus: feeStatus.state,
			loadFeeStatus: feeStatus.load,
			loadMandates: mandates.loadMandates,
			loadAssignments: assignments.loadAssignments,
			loadMembers: members.loadMembers,
			memberPage: memberPage.state,
			openMember: memberPage.openMember,
			closeMember: memberPage.closeMember,
			NEW_DONOR,
			askConfirm: useConfirm().askConfirm,
		}
	},

	data() {
		return {
			search: '',
			onlyProblems: false,
			/** Externe Spender (#406) sind keine Mitglieder; ihre Akte öffnet sonst der Unterreiter „Spenden“. */
			withDonors: false,
			withLeft: true,
			/** Ausgeblendete Spalten der Tabelle (lib/memberColumns.js). */
			hiddenColumns: readHiddenColumns(),
			/**
			 * Die Mitglieder in der Reihenfolge der Liste beim Öffnen der Seite, zum Blättern. Festgehalten,
			 * weil ein Mitglied nach dem Bearbeiten aus dem Filter fallen kann („nur Auffälligkeiten“).
			 */
			pagingIds: [],
			/** Rollposition der Liste, zu der „Zurück“ führt. */
			listScrollTop: 0,
			importDialogOpen: false,
			/** Zusatzfeld-ID => gewählter Filterwert (lib/memberFields.js); fehlt = alle. */
			fieldFilterValues: {},
			changeDialogOpen: false,
			changeAssignment: null,
			changeMemberName: '',
			changeMode: 'fee',
			assignDialogOpen: false,
			assignSaving: false,
			presetMemberId: null,
			/** Mitglieds-ID => freie Nextcloud-Konten zur Mailadresse (Spalte „Nextcloud-Konto?“). */
			linkSuggestions: {},
			/** Mitglied, dessen Konto-Vorschlag gerade verknüpft wird (sperrt den Knopf). */
			linkingMemberId: null,
			mdiEmailOffOutline,
			mdiContentCopy,
			mdiTableColumn,
		}
	},

	computed: {
		/** Das Mitglied der offenen Seite; null bei der Aufnahme und solange die Liste lädt. */
		openedMember() { return this.members.find((m) => m.id === this.memberPage.target) ?? null },

		pausesByMember() { return groupByMember(this.feeStatus.pauses) },

		/** Ein Mitglied ist die Zeile; sein Mandat/Beitrag (falls vorhanden) hängt sich daran. */
		rows() {
			const dueDates = nextDueDates(this.claimOverview.claims)
			// Einmal gruppiert statt je Mitglied gesucht: sonst wächst die Liste quadratisch.
			const mandates = groupByMember(this.mandates)
			const assignments = groupByMember(this.assignments)
			const reductions = groupByMember(this.feeStatus.reductions)
			// Einmal bestimmt: der Tag des Vereins kostet je Aufruf eine Zeitzonen-Umrechnung.
			const today = clubToday()
			const mandatoryFields = this.memberFields.filter((field) => field.mandatory)
			return this.members
				.filter((member) => this.withDonors || !member.donorOnly)
				.map((member) => {
					const row = buildMemberRow(member, {
						nextDueDates: dueDates,
						mandates: mandates.get(member.id) ?? [],
						assignments: assignments.get(member.id) ?? [],
						pause: currentPause(this.pausesByMember.get(member.id) ?? [], today.slice(0, 7)),
						today,
						reductions: reductions.get(member.id) ?? [],
					})
					const fieldTexts = Object.fromEntries(this.memberFields.map((field) => [field.id, memberFieldText(field, member)]))
					const searchText = [row.displayName, row.email, member.memberNumber, row.mandate?.iban, row.mandate?.mandateReference, ...Object.values(fieldTexts)]
						.filter(Boolean).join('\n').toLowerCase()
					const missingText = missingMandatoryOf(mandatoryFields, member).map((field) => field.name).join(', ')
					return { ...row, fieldTexts, searchText, missingText }
				})
				.sort((a, b) => deCollator.compare(a.displayName, b.displayName))
		},

		/** Zusatzfelder (#320), die als Spalte in der Liste stehen. */
		listFields() { return this.memberFields.filter((field) => field.showInList) },

		columns() { return memberColumns(this.listFields) },

		visibleColumns() { return this.columns.filter((column) => this.shows(column.id)) },

		/** Die Zusatzfelder, deren Spalte nicht ausgeblendet ist. */
		tableFields() { return this.listFields.filter((field) => this.shows(`field-${field.id}`)) },

		neighbours() {
			const existing = new Set(this.members.map((m) => m.id))
			const ids = this.pagingIds.length ? this.pagingIds : this.filteredRows.map((r) => r.member.id)
			return listNeighbours(ids.filter((id) => existing.has(id)), this.memberPage.target)
		},

		fieldFilters() { return memberFieldFilters(this.memberFields) },

		/** Die Mindestbreite folgt den gezeigten Spalten; ist der Platz kleiner, scrollt die Tabelle seitlich. */
		tableStyle() {
			return { minWidth: `${memberTableWidth(this.visibleColumns)}px` }
		},

		leftCount() { return this.members.filter((m) => !m.active && !m.donorOnly).length },

		donorCount() { return this.members.filter((m) => m.donorOnly).length },

		filteredRows() {
			const suche = this.search.trim().toLowerCase()
			return this.rows.filter((r) => {
				if (!this.withLeft && !r.member.active) { return false }
				if (this.onlyProblems && !this.hasProblem(r)) { return false }
				if (!this.fieldFilters.every(({ field }) => matchesMemberField(field, r.member, this.fieldFilterValues[field.id]))) { return false }
				return r.searchText.includes(suche)
			})
		},

		/** Die Adressen der gezeigten Mitglieder für die Sammelmail (siehe lib/memberEmails.js). */
		mailList() {
			return collectEmails(this.filteredRows)
		},

		/**
		 * Beitragsaufkommen aller Mitglieder im gewählten Zeitraum, sonst in den
		 * nächsten zwölf Monaten (lib/prorata.js). Bewusst nicht je Zeile: die
		 * Zeilen beschreiben den Stand von heute, nur diese Summe folgt dem Zeitraum.
		 */
		beitragsSumme() {
			const zeitraum = this.selectedPeriod ?? nextTwelveMonths(clubToday())
			// Ob ein angebrochenes Jahr anteilig zählt, steht an der Beitragsgruppe (nur bei Jahresbeträgen von Belang, Issue #270).
			const prorate = (a) => this.groups.find((g) => g.id === a.groupId)?.prorate ?? true
			return this.assignments.reduce((summe, a) => summe + periodAmount(a, zeitraum, prorate(a), this.pausesByMember.get(a.memberId)), 0)
		},

		summaryText() {
			return this.t('{gezeigt} von {gesamt} Mitgliedern · {mitMandat} mit Mandat · Beitragsaufkommen {summe} in {zeitraum}', {
				gezeigt: this.filteredRows.length,
				gesamt: this.rows.length,
				mitMandat: this.rows.filter((r) => r.mandate).length,
				summe: formatMoney(this.beitragsSumme),
				zeitraum: this.selectedPeriod ? this.selectedPeriod.label : this.t('den nächsten zwölf Monaten'),
			})
		},
	},

	watch: {
		// Die Seite kann schon vor dem ersten Rendern dieser Liste verlangt sein (Link, Aufgaben-Flyout), daher immediate.
		'memberPage.target': {
			immediate: true,
			handler(target, previous) {
				this.ensureMember(target)
				if (typeof target !== 'number') {
					this.pagingIds = []
				} else if (!this.pagingIds.includes(target)) {
					this.pagingIds = this.filteredRows.map((r) => r.member.id)
				}
				const scroller = this.$el?.closest('.vbh-sectionbody')
				if (!scroller) { return }
				if (previous === null) { this.listScrollTop = scroller.scrollTop }
				this.$nextTick(() => { scroller.scrollTop = target === null ? this.listScrollTop : 0 })
			},
		},
	},

	beforeUnmount() {
		clearTimeout(this.searchTimer)
	},

	mounted() {
		this.loadMembers()
		this.loadMemberFields()
		this.loadMandates()
		this.loadAssignments()
		this.loadClaimOverview()
		this.loadFeeStatus()
		this.loadContributionGroups()
		this.loadLinkSuggestions()
	},

	methods: {
		errMsg,
		formatDate,

		shows(id) { return !this.hiddenColumns.includes(id) },

		toggleColumn(id, visible) {
			this.hiddenColumns = visible ? this.hiddenColumns.filter((hidden) => hidden !== id) : [...this.hiddenColumns, id]
			writeHiddenColumns(this.hiddenColumns)
		},

		/** Von der Mitglieder-Seite zu allen Forderungen des Mitglieds im Unterreiter „Einzug“. */
		showClaims(member) {
			this.requestClaims(member.id)
			this.$emit('show-claims')
		},

		// Entprellt: gefiltert wird erst, wenn die Eingabe kurz ruht. Leeren wirkt sofort.
		onSearchInput(event) {
			const v = event.target.value
			clearTimeout(this.searchTimer)
			if (!v.trim()) {
				this.search = ''
				return
			}
			this.searchTimer = setTimeout(() => { this.search = v }, 150)
		},

		formatMoney,
		/** Aus der Statistik: genau die dort gezählten Mitglieder, alle anderen Filter zurückgesetzt. */
		showFieldValue(fieldId, value) {
			clearTimeout(this.searchTimer)
			this.$refs.searchInput.value = ''
			this.search = ''
			this.onlyProblems = false
			this.withDonors = false
			this.withLeft = false
			this.fieldFilterValues = { [fieldId]: value }
		},

		/** Von der Kopfzeile in ContributionsTab.vue per $refs aufgerufen. */
		openImportDialog() { this.importDialogOpen = true },

		/**
		 * „Beitrag ändern“ und „Beitragsgruppe wechseln“ im Zeilenmenü (`mode` 'fee' oder 'group'): hat das Mitglied
		 * genau eine laufende oder künftige Zuweisung, öffnet der Dialog gleich hier; hat es keine, „Zuweisung
		 * anlegen“ mit dem Mitglied vorbelegt. Bei mehreren führt der Weg in den Reiter Beitragsgruppen, wo alle
		 * Zuweisungen nebeneinander stehen.
		 */
		manageFee(member, mode = 'fee') {
			const today = clubToday()
			const live = this.assignments.filter((a) => a.memberId === member.id && isLiveAssignment(a, today))
			if (live.length === 1) {
				this.openFeeDialog(member, live[0], mode)
			} else if (live.length === 0) {
				this.openAssignDialog(member)
			} else {
				this.$emit('manage-assignments')
			}
		},

		openFeeDialog(member, assignment, mode) {
			this.changeAssignment = assignment
			this.changeMode = mode
			this.changeMemberName = member.displayName
			this.changeDialogOpen = true
		},

		openAssignDialog(member) {
			this.presetMemberId = member.id
			this.assignDialogOpen = true
		},

		async onFeeChanged() {
			this.changeDialogOpen = false
			await this.reload()
		},

		async saveNewAssignment(form) {
			if (this.assignSaving) { return }
			this.assignSaving = true
			try {
				await api.createAssignment(form)
				this.assignDialogOpen = false
				await this.reload()
				showSuccess(this.t('Zuweisung angelegt.'))
			} catch (e) {
				showError(this.errMsg(e, this.t('Zuweisung konnte nicht angelegt werden')))
			} finally {
				this.assignSaving = false
			}
		},

		/** „E-Mail-Adressen kopieren“: sagt, wie viele es sind und wie viele Mitglieder mangels Adresse fehlen. */
		async copyEmails() {
			const { addresses, withoutEmail } = this.mailList
			if (!await copyText(addresses.join(EMAIL_SEPARATOR))) {
				showError(this.t('Die Zwischenablage ist nicht erreichbar – die Adressen ließen sich nicht kopieren.'))
				return
			}
			const copied = this.n('%n E-Mail-Adresse kopiert.', '%n E-Mail-Adressen kopiert.', addresses.length)
			showSuccess(withoutEmail > 0
				? `${copied} ${this.n('%n Mitglied ohne E-Mail fehlt.', '%n Mitglieder ohne E-Mail fehlen.', withoutEmail)}`
				: copied)
		},

		/**
		 * Lädt einmal frisch, wenn die offene Seite ein Mitglied meint, das in der Liste fehlt
		 * (eben erst angelegt, oder die Liste lädt noch). Fehlt es auch dann, ist es weg, und das
		 * wird gesagt statt still nichts zu tun.
		 */
		async ensureMember(target) {
			if (typeof target !== 'number' || this.openedMember) { return }
			await this.loadMembers({ force: true })
			if (this.memberPage.target === target && !this.openedMember) {
				this.closeMember({ force: true })
				showError(this.t('Das Mitglied wurde nicht gefunden – vielleicht wurde es inzwischen gelöscht.'))
			}
		},

		/** Was der Verwalter sehen sollte: fehlende Adresse oder Pflichtangabe, Lastschrift ohne einzugsfähiges Mandat (auch ein Entwurf oder ausgesetztes Mandat zieht nicht ein; in einer Beitragspause fehlt keines). */
		hasProblem(row) {
			if (row.fee && row.fee.active && !row.fee.paused && row.fee.needsMandate && (!row.mandate || row.mandate.statusTag)) { return true }
			return !row.email || row.missingText !== ''
		},

		/** Die Vorschläge für die Spalte „Nextcloud-Konto?“; ohne sie bleibt die Liste benutzbar (dann „Nein“), deshalb still. */
		async loadLinkSuggestions() {
			try {
				const { data } = await api.allMemberLinkSuggestions()
				this.linkSuggestions = data
			} catch {
				this.linkSuggestions = {}
			}
		},

		async reload() {
			await Promise.all([
				this.loadMembers({ force: true }),
				this.loadMandates({ force: true }),
				this.loadAssignments({ force: true }),
				this.loadClaimOverview(),
				this.loadFeeStatus({ force: true }),
				this.loadLinkSuggestions(),
			])
		},

		/**
		 * Stammdaten anlegen/ändern, dazu beim Anlegen optional ein SEPA-Mandat
		 * (papier oder elektronisch, Issue #66/#67) und eine Zuweisung zu einer
		 * Beitragsgruppe (Issue #68) in einem Zug – der dreistufige
		 * Aufnahme-Assistent aus Spec §3.1 (MemberPage.vue: Stammdaten → Mandat
		 * → Beitrag, Schritt 2/3 überspringbar). Schlägt eine spätere Stufe fehl,
		 * bleibt stehen, was schon entstanden ist – die Meldung sagt ausdrücklich,
		 * was das war, statt nur „fehlgeschlagen".
		 *
		 * Nextcloud-Konto und Willkommens-Mail sind Zusätze: scheitern sie, wird trotzdem
		 * Mandat und Beitrag angelegt, und am Ende steht, was nicht geklappt hat (beides
		 * lässt sich in der Akte nachholen).
		 *
		 * @param {object} payload Eingaben der Seite
		 * @return {Promise<boolean>} true, wenn gespeichert wurde
		 */
		async saveMember(payload) {
			if (this.openedMember) { return this.updateMember(this.openedMember.id, payload.stammdaten) }
			// Das Passwort fragt Nextcloud fürs Konto ab (Issue #150) – vor dem ersten
			// Speichern, damit ein Abbruch keine Akte ohne das gewünschte Konto hinterlässt.
			if (payload.account && !await confirmAccountCreation()) { return false }
			let createdId = null
			let stage = 'member'
			const problems = []
			try {
				const { data: member } = await api.createMember(payload.stammdaten)
				createdId = member.id
				if (payload.account) {
					try {
						await createAndLinkAccount(member.id, payload.account, payload.accountInvite ?? {})
					} catch (e) {
						problems.push(e.createdUid
							? this.tRaw('Das Nextcloud-Konto „{uid}" wurde angelegt, die Verknüpfung mit der Akte nicht.', { uid: e.createdUid })
							: this.errMsg(e, this.t('Das Nextcloud-Konto konnte nicht angelegt werden')))
					}
				}
				try {
					if (payload.mandate) {
						stage = 'mandate'
						// Schritt 2 des Assistenten (Spec §3.1): Papier entscheidet per Datum
						// aktiv/Entwurf, elektronisch verschickt den Einmal-Link (lib/mandateCreate.js).
						await createMandateForMember(member.id, payload.mandate)
					}
					if (payload.assignment) {
						stage = 'assignment'
						await api.createAssignment({ memberId: member.id, ...payload.assignment })
					}
				} finally {
					// Zuletzt, damit sie Mandat und Beitrag kennt (Schritt „Mandat einrichten"), und auch,
					// wenn eines davon scheitert: sie trägt womöglich den Passwort-Link des neuen Kontos.
					if (payload.welcomeMail) {
						try {
							const { data } = await api.sendWelcomeMail(member.id, payload.welcomeMail)
							if (data.notice) { problems.push(data.notice) }
						} catch (e) {
							problems.push(this.errMsg(e, this.t('Die Willkommens-Mail konnte nicht gesendet werden')))
						}
					}
				}
				await this.closeMember({ force: true })
				await this.reload()
				if (payload.stammdaten.donorOnly) {
					showSuccess(this.t('Spender aufgenommen.'))
					this.$emit('donor-created')
				} else {
					showSuccess(this.t('Mitglied aufgenommen.'))
				}
				return true
			} catch (e) {
				// Das Mitglied steht schon: weiter geht es in seiner Akte, ein zweites „Aufnehmen“ legte es doppelt an.
				if (createdId !== null) {
					await this.closeMember({ force: true })
					await this.reload()
					await this.openMember(createdId, stage === 'mandate' ? 'mandate' : '')
				} else {
					await this.reload()
				}
				showError(this.errMsg(e, {
					member: this.t('Mitglied konnte nicht gespeichert werden'),
					mandate: this.t('Das Mitglied wurde angelegt, das Mandat nicht'),
					assignment: this.t('Mitglied und Mandat wurden angelegt, der Beitrag nicht'),
				}[stage]))
				return false
			} finally {
				this.reportProblems(problems)
			}
		},

		async updateMember(id, data) {
			try {
				await api.updateMember(id, data)
				await this.reload()
				showSuccess(this.t('Mitglied gespeichert.'))
				return true
			} catch (e) {
				await this.reload()
				showError(this.errMsg(e, this.t('Mitglied konnte nicht gespeichert werden')))
				return false
			}
		},

		/** Was beim Aufnehmen nicht geklappt hat, obwohl das Mitglied angelegt wurde. */
		reportProblems(problems) {
			for (const problem of problems) {
				showError(this.tRaw('Das Mitglied wurde angelegt, aber: {problem} Das lässt sich in der Akte nachholen.', { problem }))
			}
		},

		/**
		 * Den Vorschlag aus der Spalte „Nextcloud-Konto?“ verknüpfen – erst nach Rückfrage: die Verknüpfung
		 * sagt „dieses Konto ist dieses Mitglied“ (Spec §3.1: Vorschlag, nie Vollzug).
		 */
		async linkSuggestedAccount(member) {
			const candidates = this.linkSuggestions[member.id] || []
			const suggestion = candidates.length === 1 ? candidates[0] : null
			if (!suggestion || this.linkingMemberId !== null) { return }
			const confirmed = await this.askConfirm(
				this.t('Mit Nextcloud-Konto verknüpfen'),
				linkConfirmText(member.displayName, suggestion),
				this.t('Verknüpfen'),
				'primary',
			)
			if (!confirmed) { return }
			this.linkingMemberId = member.id
			try {
				const { data } = await api.linkMember(member.id, suggestion.uid)
				const message = linkMailMessage(data)
				if (message.ok) { showSuccess(message.text) } else { showError(message.text) }
				await this.reload()
			} catch (e) {
				showError(this.errMsg(e, this.t('Verknüpfen fehlgeschlagen')))
			} finally { this.linkingMemberId = null }
		},
	},
}
</script>

<style scoped>
/*
 * Suche und Auffälligkeiten in einer Zeile; die Checkbox sitzt auf der Höhe des
 * Suchfelds. Bewusst nicht in einem .vbh-form: dessen `label`-Regel würde auch
 * das Etikett der NcCheckboxRadioSwitch stapeln und verkleinern.
 */
.vbh-memberfilter {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline, 4px) * 2) calc(var(--default-grid-baseline, 4px) * 4);
	margin-top: calc(var(--default-grid-baseline, 4px) * 2);
}

.vbh-memberfilter-search {
	display: flex;
	flex: 1 1 220px;
	flex-direction: column;
	gap: 3px;
	min-width: 0;
	font-size: 0.85em;
}

.vbh-memberfilter-field {
	display: flex;
	flex-direction: column;
	gap: 3px;
	max-width: 200px;
	font-size: 0.85em;
}

.vbh-memberfilter-search input {
	width: 100%;
}

/* Auf schmalen Schirmen bricht der Knopf in eine eigene Zeile um. */
.vbh-memberfilter > .button-vue {
	flex: 0 0 auto;
}

/* Lange Texte eines Zusatzfelds: drei Zeilen, der Rest steht im Tooltip und auf der Seite. */
.vbh-mlist-clamp {
	display: -webkit-box;
	overflow: hidden;
	overflow-wrap: anywhere;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 3;
	line-clamp: 3;
}

.vbh-iban {
	margin-inline-end: calc(var(--default-grid-baseline, 4px) * 1);
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

/* Die Summenzeile ist eine Fußnote zur Tabelle, kein Absatz. */
.vbh-membersummary {
	margin: calc(var(--default-grid-baseline, 4px) * 2) 0 calc(var(--default-grid-baseline, 4px) * 1);
	font-size: 0.9em;
}
</style>
