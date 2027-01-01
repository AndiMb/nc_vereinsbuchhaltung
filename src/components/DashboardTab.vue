<template>
	<div>
		<SetupChecklist
			v-if="isAdmin"
			:ready="setupReady"
			:accounts="accounts"
			:permissions="permissions"
			:hasAnyBooking="hasAnyBooking"
			:clubName="clubName"
			@navigate="$emit('navigate', $event)"
			@openWizard="$emit('open-wizard')" />

		<div v-if="balances" class="vbh-totals">
			<div class="vbh-total pos">
				<span>{{ t('Einnahmen') }}{{ selectedPeriod ? ' ' + selectedPeriod.label : '' }}</span>
				<strong>{{ formatMoney(balances.totals.income) }}</strong>
				<small v-if="kpiDeltas && kpiDeltas.income" class="vbh-total-delta" :class="kpiDeltas.income.up ? 'good' : 'bad'">{{ kpiDeltas.income.text }}</small>
			</div>
			<div class="vbh-total neg">
				<span>{{ t('Ausgaben') }}{{ selectedPeriod ? ' ' + selectedPeriod.label : '' }}</span>
				<strong>{{ formatMoney(balances.totals.expense) }}</strong>
				<small v-if="kpiDeltas && kpiDeltas.expense" class="vbh-total-delta" :class="kpiDeltas.expense.up ? 'bad' : 'good'">{{ kpiDeltas.expense.text }}</small>
			</div>
			<div class="vbh-total" :class="balances.totals.result >= 0 ? 'pos' : 'neg'">
				<span>{{ t('Ergebnis') }}{{ selectedPeriod ? ' ' + selectedPeriod.label : '' }}</span>
				<strong>{{ formatMoney(balances.totals.result) }}</strong>
				<small v-if="kpiDeltas && kpiDeltas.result" class="vbh-total-delta" :class="kpiDeltas.result.up ? 'good' : 'bad'">{{ kpiDeltas.result.text }}</small>
			</div>
			<div v-if="unassignedCount > 0" class="vbh-total vbh-total--warn">
				<span>{{ t('Nicht zugeordnet') }}</span>
				<strong>{{ t('{n} Buchungen', { n: unassignedCount }) }}</strong>
				<NcButton variant="primary" size="small" @click="$emit('go-unassigned')">
					{{ t('Jetzt zuordnen') }}
				</NcButton>
			</div>
			<!-- Auslagen, die noch nicht ausgezahlt, abgelehnt oder zurückgezogen sind -->
			<div v-if="reimbursementSummary.count > 0" class="vbh-total vbh-total--warn">
				<span>{{ t('Offene Auslagen') }}</span>
				<strong>{{ n('%n Antrag', '%n Anträge', reimbursementSummary.count) }} · {{ formatMoney(reimbursementSummary.totalCents / 100) }}</strong>
				<small>{{ reimbursementDetail }}</small>
				<small v-if="reimbursementSummary.toTransfer > 0"><b>{{ t('Zu überweisen: {amount}', { amount: formatMoney(reimbursementSummary.toTransferCents / 100) }) }}</b></small>
				<small v-if="reimbursementSummary.overdue > 0" class="vbh-total-delta bad">{{ n('%n überfällig', '%n überfällig', reimbursementSummary.overdue) }}</small>
				<NcButton variant="primary" size="small" @click="$emit('go-reimbursements')">
					{{ t('Ansehen') }}
				</NcButton>
			</div>
			<div v-if="overdueOpenItemsCount > 0" class="vbh-total vbh-total--warn">
				<span>{{ t('Überfällige offene Posten') }}</span>
				<strong>{{ overdueOpenItemsCount }}</strong>
				<NcButton variant="primary" size="small" @click="$emit('go-open-items')">
					{{ t('Ansehen') }}
				</NcButton>
			</div>
			<!-- Wächter-Ordner für Belege: was dort liegt, aber noch keine Buchung
			     hat (z. B. eine noch zu überweisende Rechnung), und Belege, deren
			     Datei in der Dateien-App verschwunden ist. -->
			<div v-if="inbox.unassigned > 0" class="vbh-total vbh-total--warn">
				<span>{{ t('Noch keiner Buchung zugewiesen') }}</span>
				<strong>{{ n('%n{plus} Dokument', '%n{plus} Dokumente', inbox.unassigned, { plus: inbox.capped ? '+' : '' }) }}</strong>
				<NcButton variant="primary" size="small" @click="$emit('open-inbox')">
					{{ t('Ansehen') }}
				</NcButton>
			</div>
			<div v-if="inbox.missing > 0" class="vbh-total vbh-total--warn">
				<span>{{ t('Belege ohne Datei') }}</span>
				<strong>{{ inbox.missing }}</strong>
				<NcButton variant="primary" size="small" @click="$emit('open-inbox')">
					{{ t('Ansehen') }}
				</NcButton>
			</div>
			<div v-if="inbox.folderMissing && isAdmin" class="vbh-total vbh-total--warn">
				<span>{{ t('Wächter-Ordner für Belege') }}</span>
				<strong>{{ t('nicht gefunden') }}</strong>
				<NcButton variant="primary" size="small" @click="$emit('navigate', 'settings:belege')">
					{{ t('Einstellungen') }}
				</NcButton>
			</div>
		</div>

		<div v-if="sphereData && sphereData.freigrenze.incomeCents > 0" class="vbh-freigrenzecard" :class="sphereData.freigrenze.level">
			<div class="vbh-freigrenzecard-text">
				<strong>{{ t('Wirtschaftlicher Geschäftsbetrieb') }}{{ selectedPeriod ? ' ' + selectedPeriod.label : '' }}:</strong>
				{{ t('{income} von {threshold} Freigrenze', { income: formatMoney(sphereData.freigrenze.income), threshold: formatMoney(sphereData.freigrenze.threshold) }) }}
				({{ Math.round(sphereData.freigrenze.ratio * 100) }} %)
				<span v-if="sphereData.freigrenze.level === 'over'"> {{ t('– Freigrenze überschritten, bitte mit Steuerberatung klären.') }}</span>
				<span v-else-if="sphereData.freigrenze.level === 'warn'"> {{ t('– nähert sich der Freigrenze.') }}</span>
			</div>
			<button
				type="button"
				class="vbh-sphere-help"
				:title="t('Was bedeutet das?')"
				@click="$emit('help', 'spheres')">
				?
			</button>
		</div>

		<template v-if="balances && balances.bankReconciliation && balances.bankReconciliation.length">
			<h4>{{ t('Geldkonten') }}</h4>
			<div v-if="!isMobile" class="vbh-tablecard">
				<table class="vbh-table">
					<thead>
						<tr>
							<th>{{ t('Konto') }}</th><th class="num">
								{{ t('Kontostand') }}
							</th><th class="num">
								{{ t('Offen (nicht zugeordnet)') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="b in balances.bankReconciliation" :key="b.accountId">
							<td>
								{{ b.number }} {{ b.name }}
								<span v-if="b.countInTotal === false" class="vbh-nocount">{{ t('(nicht im Geldbestand)') }}</span>
							</td>
							<td class="num strong">
								{{ formatMoney(b.balance) }}
							</td>
							<td class="num" :class="Math.abs(b.open) > 0.005 ? 'neg' : ''">
								{{ formatMoney(b.open) }}
							</td>
						</tr>
					</tbody>
					<!-- Erst ab zwei Geldkonten: bei einem einzigen wiederholte die
					     Summenzeile nur die Zeile darueber. Mobil steht dieselbe
					     Bedingung an der Summenkarte. -->
					<tfoot v-if="balances.bankTotal && balances.bankTotal.allCount > 1">
						<tr>
							<td><strong>{{ t('Summe') }}</strong></td>
							<td class="num strong">
								{{ formatMoney(balances.bankTotal.allBalance) }}
							</td>
							<td class="num" :class="Math.abs(balances.bankTotal.open) > 0.005 ? 'neg' : ''">
								{{ formatMoney(balances.bankTotal.open) }}
							</td>
						</tr>
						<!-- Nur wenn beide Zahlen auseinanderlaufen: sonst stünde
						     hier dieselbe Summe ein zweites Mal. Zaehlt gar kein Konto
						     mit, gibt es auch keine Kopfzeilen-Zahl, auf die sich die
						     Zeile beziehen koennte. -->
						<tr v-if="balances.bankTotal.count > 0 && balances.bankTotal.count < balances.bankTotal.allCount">
							<td>{{ t('davon Geldbestand (Kopfzeile)') }}</td>
							<td class="num">
								{{ formatMoney(balances.bankTotal.balance) }}
							</td>
							<td />
						</tr>
					</tfoot>
				</table>
			</div>
			<div v-else class="vbh-cardlist">
				<div v-for="b in balances.bankReconciliation" :key="'m' + b.accountId" class="vbh-mcard">
					<div class="vbh-mcard-top">
						<span class="vbh-mcard-title">{{ b.number }} {{ b.name }}</span>
						<span class="vbh-mcard-amount">{{ formatMoney(b.balance) }}</span>
					</div>
					<div v-if="b.countInTotal === false || Math.abs(b.open) > 0.005" class="vbh-mcard-bottom">
						<span class="vbh-mcard-accounts">
							<template v-if="b.countInTotal === false">{{ t('(nicht im Geldbestand)') }}</template>
							<template v-if="Math.abs(b.open) > 0.005">{{ t('{amount} nicht zugeordnet', { amount: formatMoney(b.open) }) }}</template>
						</span>
					</div>
				</div>
				<div v-if="balances.bankTotal && balances.bankTotal.allCount > 1" class="vbh-mcard">
					<div class="vbh-mcard-top">
						<span class="vbh-mcard-title"><strong>{{ t('Summe') }}</strong></span>
						<span class="vbh-mcard-amount"><strong>{{ formatMoney(balances.bankTotal.allBalance) }}</strong></span>
					</div>
					<div v-if="balances.bankTotal.count > 0 && balances.bankTotal.count < balances.bankTotal.allCount" class="vbh-mcard-bottom">
						<span class="vbh-mcard-accounts">{{ t('davon Geldbestand (Kopfzeile): {amount}', { amount: formatMoney(balances.bankTotal.balance) }) }}</span>
					</div>
				</div>
			</div>
		</template>

		<template v-if="recentJournal.length">
			<div class="vbh-sectionhead">
				<h4>{{ t('Letzte Buchungen') }}</h4>
				<NcButton variant="tertiary" @click="$emit('show-all-bookings')">
					{{ t('Alle anzeigen') }}
				</NcButton>
			</div>
			<div v-if="!isMobile" class="vbh-tablecard">
				<table class="vbh-table">
					<thead>
						<tr>
							<th class="num vbh-col-hide-sm">
								{{ t('Nr.') }}
							</th>
							<th class="nowrap">
								{{ t('Datum') }}
							</th>
							<th>{{ t('Beschreibung') }}</th>
							<th class="vbh-col-hide-sm">
								{{ t('Soll') }}
							</th>
							<th class="vbh-col-hide-sm">
								{{ t('Haben') }}
							</th>
							<th class="num">
								{{ t('Betrag') }}
							</th>
							<th class="vbh-col-actions" />
						</tr>
					</thead>
					<tbody>
						<tr v-for="r in recentJournal" :key="r.id">
							<td class="num vbh-col-hide-sm">
								{{ r.entryNo }}
							</td>
							<td class="nowrap">
								{{ formatDate(r.date) }}
							</td>
							<td class="vbh-purpose" :title="r.description">
								<span class="vbh-clamp">{{ r.description }}</span>
							</td>
							<td class="vbh-col-hide-sm">
								{{ r.soll }}
							</td>
							<td class="vbh-col-hide-sm">
								{{ r.haben }}
							</td>
							<td class="num strong" :class="flowClass(rowFlow(r))" :title="flowLabel(rowFlow(r))">
								{{ formatFlowMoney(r.amount, rowFlow(r)) }}
							</td>
							<td class="nowrap right">
								<div class="vbh-actions">
									<CommentMark v-if="r.comment" :text="r.comment" />
									<NcButton
										v-if="suggestionFor(r)"
										variant="tertiary"
										:class="levelIcon(suggestionFor(r).level).className"
										:title="suggestionTitleFor(r)"
										:aria-label="suggestionTitleFor(r)"
										@click="editBooking(r, { folderPanel: true })">
										<template #icon>
											<NcIconSvgWrapper :path="levelIcon(suggestionFor(r).level).path" :size="16" />
										</template>
									</NcButton>
									<NcButton
										v-if="attachmentCountMap[r.id]"
										variant="tertiary"
										:title="n('%n Beleg anzeigen', '%n Belege anzeigen', attachmentCountMap[r.id].count)"
										:aria-label="n('%n Beleg anzeigen', '%n Belege anzeigen', attachmentCountMap[r.id].count)"
										@click="clickPaperclip(r)">
										<template #icon>
											<NcIconSvgWrapper :path="mdiPaperclip" :size="16" />
										</template>
									</NcButton>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div v-else class="vbh-cardlist">
				<BookingCard
					v-for="r in recentJournal"
					:key="'m' + r.id"
					:row="r"
					:attachmentCount="attachmentCountMap[r.id] ? attachmentCountMap[r.id].count : 0"
					:flow="cardFlow(r)"
					:tappable="canWrite || !!attachmentCountMap[r.id]"
					:suggestionLevel="suggestionFor(r)?.level || ''"
					:suggestionTitle="suggestionTitleFor(r)"
					@suggestion="editBooking(r, { folderPanel: true })"
					@open="openBookingCard(r)"
					@paperclip="clickPaperclip(r)" />
			</div>
		</template>
		<NcEmptyContent v-else-if="!busy" :name="t('Noch keine Buchungen')" :description="t('Importieren Sie Kontoumsätze oder legen Sie manuell Buchungssätze an.')">
			<template #action>
				<NcButton variant="tertiary" @click="$emit('help', 'bookings')">
					{{ t('Mehr dazu') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<div class="vbh-chart-grid">
			<div class="vbh-chart-card vbh-chart-card--wide">
				<h4>{{ t('Einnahmen & Ausgaben') }}{{ selectedPeriod ? ' ' + selectedPeriod.label : '' }} {{ t('(monatlich)') }}</h4>
				<div class="vbh-chart-wrap">
					<canvas ref="monthlyChart" />
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { mdiPaperclip } from '@mdi/js'
import { toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import BookingCard from './BookingCard.vue'
import CommentMark from './CommentMark.vue'
import SetupChecklist from './SetupChecklist.vue'
import api from '../api.js'
import { useAccounts } from '../composables/useAccounts.js'
import { useAttachmentInbox } from '../composables/useAttachmentInbox.js'
import { useAuth } from '../composables/useAuth.js'
import { useBalances } from '../composables/useBalances.js'
import { useJournal } from '../composables/useJournal.js'
import { useOpenItems } from '../composables/useOpenItems.js'
import { usePeriods } from '../composables/usePeriods.js'
import { usePermissions } from '../composables/usePermissions.js'
import { loadChart } from '../lib/chartLoader.js'
import { chartTheme, onThemeChange, withAlpha } from '../lib/chartTheme.js'
import { bookingFlow, flowClass, flowLabel, formatFlowMoney } from '../lib/flow.js'
import { formatCurrency, formatCurrencyWhole, formatDate, formatMoney } from '../lib/format.js'
import { levelIcon, suggestionTitle } from '../lib/receiptSuggestions.js'

/**
 * Monatszahl 1..12 aus einem Schlüssel „JJJJ-MM" (NaN, wenn er nicht passt).
 *
 * @param {string} key Monatsschlüssel
 */
function monthOf(key) {
	return parseInt(String(key).slice(5, 7), 10)
}

export default {
	name: 'DashboardTab',
	components: { NcButton, NcEmptyContent, NcIconSvgWrapper, SetupChecklist, BookingCard, CommentMark },
	props: {
		// true, solange der Dashboard-Tab aktiv ist - steuert den Chart-Redraw
		// (Chart.js braucht bei v-show="display:none" beim ersten Rendern einen
		// erneuten Aufruf, sobald das Canvas wirklich sichtbar wird).
		isActive: { type: Boolean, required: true },
		isMobile: { type: Boolean, required: true },
		busy: { type: Boolean, required: true },
		clubName: { type: String, required: true },
		// 'plain' | 'signed': Vorzeichen und Farbe am Betrag, siehe lib/flow.js
		amountDisplay: { type: String, default: 'plain' },
		// steuert, ob die SetupChecklist schon urteilsfaehig ist (siehe SetupChecklist.vue)
		setupReady: { type: Boolean, required: true },
		attachmentCountMap: { type: Object, required: true },
		// Zählt Änderungen an Belegen (App.vue: afterAttachmentsChanged); Anlass, die Vorschläge nachzuladen.
		attachmentsRevision: { type: Number, default: 0 },
		// haengt vom Sortierzustand der Journal-Tabelle im Buchungen-Tab ab
		// (sortedJournalRows), daher weiterhin von App.vue berechnet/uebergeben.
		recentJournal: { type: Array, required: true },
		clickPaperclip: { type: Function, required: true },
		openBookingCard: { type: Function, required: true },
		// Belegvorschläge: nur im Wächter-Modus, Klick öffnet die Buchung mit „Aus Ordner wählen“.
		editBooking: { type: Function, default: null },
		watchMode: { type: Boolean, default: false },
	},

	emits: ['go-open-items', 'go-reimbursements', 'go-unassigned', 'help', 'navigate', 'open-inbox', 'open-wizard', 'show-all-bookings'],

	setup() {
		const auth = useAuth()
		const periods = usePeriods()
		const accounts = useAccounts()
		const balances = useBalances()
		const journal = useJournal()
		const permissions = usePermissions()
		const openItems = useOpenItems()
		return {
			canWrite: auth.canWrite,
			canRead: auth.canRead,
			isAdmin: auth.isAdmin,
			reimbursementsStaffVisible: auth.reimbursementsStaffVisible,
			...toRefs(periods.state),
			selectedPeriod: periods.selectedPeriod,
			previousOf: periods.previousOf,
			isDateClosed: periods.isDateClosed,
			accountsById: accounts.accountsById,
			...toRefs(accounts.state),
			...toRefs(balances.state),
			...toRefs(journal.state),
			unassignedCount: journal.unassignedCount,
			...toRefs(permissions.state),
			overdueOpenItemsCount: openItems.overdueCount,
			...toRefs(useAttachmentInbox().state),
			mdiPaperclip,
		}
	},

	data() {
		return {
			// Belegvorschläge je Buchung wie in der Buchungsliste (#229)
			suggestionItems: {},
			suggestionNames: {},
			suggestionRequest: 0,
			// Zahlen für die Kachel „Offene Auslagen“ (nur Verwaltungssicht)
			reimbursementSummary: { count: 0, totalCents: 0, awaitingApproval: 0, toTransfer: 0, toTransferCents: 0, overdue: 0, awaitingBooking: 0 },
		}
	},

	computed: {
		/** „2 warten auf Freigabe, 1 zu überweisen, 1 wartet auf den Kontoumsatz“ - nur die Teile, die es gibt. */
		reimbursementDetail() {
			const { awaitingApproval, toTransfer, awaitingBooking } = this.reimbursementSummary
			return [
				awaitingApproval > 0 && this.tRaw('{n} warten auf Freigabe', { n: awaitingApproval }),
				toTransfer > 0 && this.tRaw('{n} zu überweisen', { n: toTransfer }),
				awaitingBooking > 0 && this.tRaw('{n} warten auf den Kontoumsatz', { n: awaitingBooking }),
			].filter(Boolean).join(', ')
		},

		suggestionsActive() { return this.canWrite && this.watchMode && !!this.editBooking },

		/**
		 * Gibt es ueberhaupt eine Buchung - in irgendeinem Zeitraum?
		 *
		 * Die "Erste Schritte"-Karte hing bis 0.34.2 an journalData.length und
		 * damit am gewaehlten Geschaeftsjahr: wer auf ein leeres Jahr wechselte,
		 * sah "Erste Buchung erfassen" und "Anfangsbestand eintragen" wieder als
		 * offen (Issue #60). periods[].bookings kommt aus PeriodController::index()
		 * und zaehlt je Zeitraum.
		 *
		 * journalData.length steht bewusst als zweiter Zweig daneben, obwohl der
		 * erste bereits genuegt: loadJournal() laeuft ausnahmslos in jedem Pfad,
		 * der Buchungen anlegt, loadPeriods() muss jeder Aufrufer selbst mitnehmen.
		 * Buchungen im gewaehlten Zeitraum SIND Buchungen, der Zweig kann also nie
		 * faelschlich true liefern - er faengt nur ab, wenn kuenftig jemand das
		 * Nachladen der Zeitraeume vergisst.
		 */
		hasAnyBooking() {
			return this.periods.some((p) => p.bookings > 0) || this.journalData.length > 0
		},

		kpiDeltas() {
			if (!this.balances || !this.prevBalances || !this.selectedPeriod) { return null }
			// Verglichen wird mit dem Zeitraum davor; früher stand hier „Jahr - 1".
			// Beim ältesten Zeitraum gibt es keinen Vorgänger und damit auch
			// keinen Vergleich - dann bleibt die Kennzahl ohne Zusatz.
			const previous = this.previousOf(this.selectedPeriod)
			const mk = (key) => {
				if (!previous) { return null }
				const cur = this.balances.totals[key]
				const prev = this.prevBalances.totals[key]
				if (!prev || Math.abs(prev) < 0.005) { return null }
				const pct = Math.round(((cur - prev) / Math.abs(prev)) * 100)
				return { pct, up: pct >= 0, text: this.tRaw('{sign}{pct} % ggü. {period}', { sign: pct >= 0 ? '+' : '', pct, period: previous.label }) }
			}
			return { income: mk('income'), expense: mk('expense'), result: mk('result') }
		},

		/**
		 * Die Balken folgen dem gewählten Geschäftsjahr, nicht mehr fest Jan..Dez:
		 * bei einem Zeitraum Okt–Sep steht der Oktober vorn, ein Semester hat
		 * sechs Balken. Bei „alle Zeiträume" gibt es keine Grenzen, dort bleibt es
		 * beim Kalenderjahr und die Monate mehrerer Jahre werden aufsummiert.
		 */
		monthlyChartData() {
			const names = [this.t('Jan'), this.t('Feb'), this.t('Mär'), this.t('Apr'), this.t('Mai'), this.t('Jun'), this.t('Jul'), this.t('Aug'), this.t('Sep'), this.t('Okt'), this.t('Nov'), this.t('Dez')]
			const months = this.selectedPeriod ? this.periodMonths(this.selectedPeriod) : null
			const labels = months ? months.map((k) => names[monthOf(k) - 1] || k) : names
			// Zuordnung über „JJJJ-MM": nur so landet der Januar eines
			// Geschäftsjahres, das im Oktober begann, im richtigen Balken.
			const slotOf = {}
			if (months) { months.forEach((k, i) => { slotOf[k] = i }) }
			const income = new Array(labels.length).fill(0)
			const expense = new Array(labels.length).fill(0)
			for (const item of this.journalData) {
				const date = item.journal && item.journal.date
				if (!date) { continue }
				// Eine Eröffnungsbuchung (Belegnummer „EB“, JournalMapper::OPENING_REF)
				// ist Anfangsbestand, kein Umsatz – wie in den Summen darüber (#393).
				if (item.journal.documentRef === 'EB') { continue }
				const key = String(date).slice(0, 7)
				// Buchungen außerhalb des Zeitraums (undefined) und unbrauchbare
				// Datumsangaben (NaN) fallen über diesen Vergleich beide heraus.
				const i = months ? slotOf[key] : monthOf(key) - 1
				if (!(i >= 0 && i < labels.length)) { continue }
				for (const line of (item.lines || [])) {
					const acc = this.accountsById[line.accountId]
					if (!acc || acc.isBank || acc.type === 'equity') { continue }
					if (['income', 'liability'].includes(acc.type)) { income[i] += (line.creditCents - line.debitCents) / 100 } else { expense[i] += (line.debitCents - line.creditCents) / 100 }
				}
			}
			return { labels, income, expense }
		},
	},

	watch: {
		// Beim Zurückkehren auf die Übersicht auch die Belegvorschläge neu holen.
		isActive: {
			handler(v) {
				if (!v) { return }
				this.$nextTick(() => this.renderMonthlyChart())
				this.loadReceiptSuggestions()
				this.loadReimbursements()
			},
		},

		journalData() { if (this.isActive) { this.$nextTick(() => this.renderMonthlyChart()) } },
		// Mit dem Zeitraum wechseln auch Anzahl und Reihenfolge der Balken - das
		// haengt jetzt nicht mehr allein an den nachgeladenen Buchungen.
		selectedPeriodId() {
			if (this.isActive) { this.$nextTick(() => this.renderMonthlyChart()) }
			this.loadReceiptSuggestions()
		},

		// Nur nach Änderungen an Belegen, nicht bei jedem Nachladen des Journals.
		attachmentsRevision() { if (this.isActive) { this.loadReceiptSuggestions() } },
		suggestionsActive() { this.loadReceiptSuggestions() },
	},

	// chartInstances liegt bewusst NICHT in data(): Chart.js-Instanzen vertragen
	// sich nicht mit Vue 3s tiefer Proxy-Reaktivitaet, und die Instanzen werden
	// nirgends im Template gelesen, brauchen also keine Reaktivitaet.
	created() {
		this.chartInstances = {}
	},

	mounted() {
		if (this.isActive) { this.$nextTick(() => setTimeout(() => this.renderMonthlyChart(), 50)) }
		if (this.isActive) {
			this.loadReceiptSuggestions()
			this.loadReimbursements()
		}
		// Chart.js malt die Farben einmal ins Canvas; ohne Neuzeichnen bliebe
		// nach einem Designwechsel das alte Bild stehen.
		this.stopThemeWatch = onThemeChange(() => {
			if (this.isActive) { this.renderMonthlyChart(true) }
		})
	},

	beforeUnmount() {
		this.stopThemeWatch()
		Object.values(this.chartInstances).forEach((c) => c && c.destroy())
	},

	methods: {
		formatMoney,
		formatDate,
		levelIcon,

		async loadReimbursements() {
			if (!this.canRead || !this.reimbursementsStaffVisible) { return }
			try {
				const { data } = await api.reimbursementsSummary()
				this.reimbursementSummary = data
			} catch {
				// Die Kachel ist eine Zugabe: ohne sie bleibt die Übersicht, wie sie war.
			}
		},

		async loadReceiptSuggestions() {
			if (!this.suggestionsActive) {
				this.suggestionItems = {}
				this.suggestionNames = {}
				return
			}
			const request = ++this.suggestionRequest
			try {
				const { data } = await api.receiptSuggestions(this.selectedPeriodId)
				if (request !== this.suggestionRequest) { return }
				this.suggestionItems = data.items || {}
				this.suggestionNames = data.names || {}
			} catch {
				if (request !== this.suggestionRequest) { return }
				// Vorschläge sind eine Zugabe: ohne sie bleibt die Übersicht, wie sie war.
				this.suggestionItems = {}
				this.suggestionNames = {}
			}
		},

		/** Vorschlag für eine Buchung ohne Beleg, sonst null. */
		suggestionFor(r) {
			if (!this.suggestionsActive || this.attachmentCountMap[r.id] || this.isDateClosed(r.date)) { return null }
			const entry = this.suggestionItems[r.id]
			return entry && entry.fileIds?.length ? entry : null
		},

		suggestionTitleFor(r) {
			return suggestionTitle(this.suggestionFor(r), this.suggestionNames, this.n)
		},

		flowClass,
		flowLabel,
		formatFlowMoney,
		/**
		 * Die Monate eines Zeitraums als „JJJJ-MM", von seinem Beginn bis zu
		 * seinem Ende. Die Regel erzeugt höchstens zwölf Monate, aber der
		 * letzte Zeitraum der Kette lässt sich von Hand beliebig verlängern
		 * (Rumpf- oder Übergangsjahr beim Umstieg) – dann müssen auch der 13.
		 * und 14. Monat ins Diagramm, sonst stimmen die Balken nicht mehr mit
		 * den Kennzahlen darüber überein. Die feste Obergrenze hält die
		 * Schleife nur an, falls einmal kaputte Datumsgrenzen ankommen.
		 *
		 * @param {object} period Zeitraum mit startDate/endDate
		 */
		periodMonths(period) {
			const out = []
			let year = parseInt(String(period.startDate).slice(0, 4), 10)
			let month = parseInt(String(period.startDate).slice(5, 7), 10)
			const last = String(period.endDate).slice(0, 7)
			if (!year || !month) { return out }
			for (let i = 0; i < 120; i++) {
				const key = `${year}-${String(month).padStart(2, '0')}`
				out.push(key)
				if (key >= last) { break }
				month += 1
				if (month > 12) { month = 1; year += 1 }
			}
			return out
		},

		/** Geldrichtung der Journalzeile für Vorzeichen, Farbe und Tooltip, siehe lib/flow.js. Neutral ('') in der Standarddarstellung. */
		rowFlow(r) {
			return this.amountDisplay === 'signed' ? bookingFlow(r, this.accountsById) : ''
		},

		/**
		 * Richtung für die mobile Buchungskarte. Die Karten zeigten Vorzeichen und
		 * Farbe schon vor der Einstellung und bleiben davon unberührt: in der
		 * Standarddarstellung wie bisher (Splittbuchungen neutral), mit
		 * 'signed' mit der vollen Richtung aus lib/flow.js.
		 */
		cardFlow(r) {
			return this.amountDisplay === 'signed' || !r.isSplit ? bookingFlow(r, this.accountsById) : ''
		},

		destroyChart(key) {
			if (this.chartInstances[key]) {
				this.chartInstances[key].destroy()
				this.chartInstances[key] = null
			}
		},

		/**
		 * @param {boolean} [rebuild] Instanz neu bauen statt aktualisieren (Designwechsel: die Farben stecken in den Optionen und Zeichnungen)
		 */
		async renderMonthlyChart(rebuild = false) {
			if (!this.$refs.monthlyChart) { return }
			const Chart = await loadChart()
			// Waehrend des Nachladens kann der Tab verlassen oder ein zweiter
			// Zeichenauftrag gestartet worden sein: Zustand neu pruefen.
			const canvas = this.$refs.monthlyChart
			if (!canvas) { return }
			const { labels, income, expense } = this.monthlyChartData
			const theme = chartTheme()
			const config = {
				type: 'bar',
				data: {
					labels,
					datasets: [
						{
							label: this.t('Einnahmen'),
							data: income,
							backgroundColor: withAlpha(theme.success, 0.72),
							borderColor: theme.success,
							borderWidth: 1,
							borderRadius: 4,
						},
						{
							label: this.t('Ausgaben'),
							data: expense,
							backgroundColor: withAlpha(theme.error, 0.72),
							borderColor: theme.error,
							borderWidth: 1,
							borderRadius: 4,
						},
					],
				},

				options: {
					responsive: true,
					maintainAspectRatio: false,
					plugins: {
						legend: { labels: { color: theme.text, font: { size: 12 } } },
						tooltip: {
							callbacks: {
								label: (ctx) => ` ${ctx.dataset.label}: ${formatCurrency(ctx.raw)}`,
							},
						},
					},

					scales: {
						x: {
							ticks: { color: theme.mutedText },
							grid: { color: theme.grid },
						},

						y: {
							ticks: {
								color: theme.mutedText,
								callback: (v) => formatCurrencyWhole(v),
							},

							grid: { color: theme.grid },
						},
					},
				},
			}

			// Vorhandene Instanz nur mit neuen Daten aktualisieren (ohne Animation); neu gebaut
			// wird ohne Instanz, bei einem Designwechsel oder wenn die Zeichenfläche eine andere ist.
			const chart = this.chartInstances.monthly
			if (chart && !rebuild && chart.canvas === canvas) {
				chart.data = config.data
				chart.options = config.options
				chart.update('none')
				return
			}
			this.destroyChart('monthly')
			this.chartInstances.monthly = new Chart(canvas, config)
		},
	},
}
</script>
