<template>
	<div class="vbh-reimb-staff">
		<NcLoadingIcon v-if="loading" :size="32" />
		<template v-else>
			<input
				v-model="search"
				type="search"
				class="vbh-search vbh-reimb-search"
				:placeholder="t('Suche (Zweck, Projekt, Name, Betrag)…')">
			<div class="vbh-reimb-chips" role="group" :aria-label="t('Status')">
				<button
					v-for="f in filterOptions"
					:key="f.key"
					type="button"
					class="vbh-chip"
					:class="{ active: statusFilter === f.key }"
					@click="statusFilter = f.key">
					{{ f.label }}<span class="vbh-chip-count">{{ f.count }}</span>
				</button>
			</div>

			<p v-if="statusFilter === 'transfer' && filteredItems.length" class="vbh-reimb-sum">
				<strong>{{ t('Zu überweisen: {amount}', { amount: formatMoney(filteredCents / 100) }) }}</strong>
				<span v-if="overdueCount" class="vbh-reimb-overdue">{{ n('%n überfällig', '%n überfällig', overdueCount) }}</span>
			</p>

			<div v-if="filteredItems.length" class="vbh-tablecard">
				<table class="vbh-table vbh-stack">
					<thead>
						<tr>
							<th class="nowrap">
								{{ t('Eingereicht') }}
							</th>
							<th>{{ t('Eingereicht von') }}</th>
							<th>
								{{ t('Verwendungszweck') }}
							</th>
							<th class="num">
								{{ t('Betrag') }}
							</th>
							<th>{{ t('Status') }}</th>
							<th v-if="showTransferAction" />
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="item in filteredItems"
							:key="item.id"
							class="vbh-reimb-row"
							tabindex="0"
							@click="openDetail(item.id)"
							@keydown.enter="openDetail(item.id)">
							<td class="nowrap vbh-stack-eyebrow">
								{{ formatDate(item.submittedAt) }}
							</td>
							<td class="vbh-stack-title">
								{{ item.memberName }}
							</td>
							<td class="vbh-purpose vbh-stack-title">
								<span class="vbh-clamp"><span v-if="item.number" class="vbh-reimb-number">{{ item.number }}</span> <span v-if="item.kind === 'travel'" class="vbh-reimb-kind">{{ t('Reisekosten') }}</span><span v-if="item.kind === 'invoice'" class="vbh-reimb-kind">{{ t('Rechnung') }}</span> {{ subject(item) }}</span>
								<span v-if="item.kind === 'invoice' && item.supplier" class="vbh-reimb-supplier">{{ tRaw('an {name}', { name: item.supplier }) }}</span>
							</td>
							<td class="num strong">
								{{ amountText(item) }}
							</td>
							<td>
								<span class="vbh-reimb-status">
									<ReimbursementStatusTag :status="item.status" :kind="item.kind" />
									<span v-if="progressText(item)" class="vbh-reimb-progress">{{ progressText(item) }}</span>
									<span v-if="item.canApprove" class="vbh-reimb-todo">{{ t('Ihre Freigabe') }}</span>
									<span v-if="item.status === 'approved' && item.transferredAt" class="vbh-reimb-progress">{{ t('Überweisung angewiesen') }}</span>
									<span v-if="item.openForDecision && item.missing.length" class="vbh-reimb-todo">{{ t('Angaben fehlen') }}</span>
									<span v-if="item.dueDate && !item.paidAt" :class="isOverdue(item) ? 'vbh-reimb-overdue' : 'vbh-reimb-progress'">{{ isOverdue(item) ? t('überfällig seit {date}', { date: formatDate(item.dueDate) }) : t('fällig am {date}', { date: formatDate(item.dueDate) }) }}</span>
								</span>
							</td>
							<td
								v-if="showTransferAction"
								class="right"
								@click.stop
								@keydown.enter.stop>
								<NcButton
									v-if="item.ibanMasked"
									variant="primary"
									:aria-label="tRaw('{number} überweisen', { number: item.number || `#${item.id}` })"
									@click="transferId = item.id">
									{{ t('Überweisen') }}
								</NcButton>
								<NcButton
									v-else-if="item.canEditDetails"
									variant="secondary"
									:aria-label="tRaw('IBAN zu {number} ergänzen', { number: item.number || `#${item.id}` })"
									@click="openDetails(item.id)">
									{{ t('IBAN ergänzen') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<NcEmptyContent
				v-else
				:name="t('Keine Auslagen')"
				:description="items.length ? t('Mit diesem Filter gibt es keine Treffer.') : t('Sobald ein Mitglied eine Auslage einreicht, erscheint sie hier.')" />
		</template>

		<!-- Einzelansicht -->
		<NcModal
			v-if="detail"
			:show="!!detail"
			labelId="vbh-modal-title-reimb-staff"
			size="large"
			@close="detail = null"
			@update:show="detail = $event ? detail : null">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-reimb-staff" class="vbh-modal-title">
					{{ detailTitle }}
				</h2>
				<dl class="vbh-selfservice-fields">
					<dt>{{ t('Betrag') }}</dt>
					<dd>
						{{ amountText(detail) }}
						<span v-if="detail.originalAmountCents !== null && detail.originalAmountCents !== undefined" class="vbh-reimb-original">
							{{ t('(beantragt: {amount}, korrigiert)', { amount: formatMoney(detail.originalAmountCents / 100) }) }}
						</span>
					</dd>
					<template v-if="detail.kind !== 'travel'">
						<dt>{{ t('Rechnungsdatum') }}</dt>
						<dd>{{ detail.expenseDate ? formatDate(detail.expenseDate) : '–' }}</dd>
					</template>
					<template v-if="detail.dueDate">
						<dt>{{ t('Fällig am') }}</dt>
						<dd>
							{{ formatDate(detail.dueDate) }}
							<span v-if="isOverdue(detail)" class="vbh-reimb-overdue">{{ t('überfällig') }}</span>
						</dd>
					</template>
					<template v-if="detail.invoiceNumber">
						<dt>{{ t('Rechnungsnummer') }}</dt>
						<dd>{{ detail.invoiceNumber }}</dd>
					</template>
					<template v-if="detail.kind === 'invoice'">
						<dt>{{ t('Rechnungssteller') }}</dt>
						<dd>{{ detail.supplier || '–' }}</dd>
						<dt>{{ t('Projekt') }}</dt>
						<dd>{{ detail.project }}</dd>
						<template v-if="detail.purpose">
							<dt>{{ t('Bemerkung') }}</dt>
							<dd>{{ detail.purpose }}</dd>
						</template>
						<template v-if="costCenterName(detail)">
							<dt>{{ t('Kostenstelle') }}</dt>
							<dd>{{ costCenterName(detail) }}</dd>
						</template>
					</template>
					<template v-else>
						<template v-if="detail.supplier">
							<dt>{{ t('Lieferant / Shop') }}</dt>
							<dd>{{ detail.supplier }}</dd>
						</template>
						<dt>{{ t('Verwendungszweck') }}</dt>
						<dd>{{ detail.purpose }}</dd>
					</template>
					<template v-if="detail.accountHolder">
						<dt>{{ t('Kontoinhaber') }}</dt>
						<dd>{{ detail.accountHolder }}</dd>
					</template>
					<dt>{{ t('IBAN') }}</dt>
					<dd class="vbh-reimb-iban">
						{{ formatIban(detail.iban || detail.ibanMasked) || '–' }}
					</dd>
					<dt>{{ t('Status') }}</dt>
					<dd>
						<ReimbursementStatusTag :status="detail.status" :kind="detail.kind" />
						<span v-if="progressText(detail)" class="vbh-reimb-progress">{{ progressText(detail) }}</span>
					</dd>
					<template v-if="detail.rejectionReason">
						<dt>{{ t('Begründung') }}</dt>
						<dd>{{ detail.rejectionReason }}</dd>
					</template>
					<template v-if="detail.paidAt">
						<dt>{{ t('Überwiesen am') }}</dt>
						<dd>{{ formatDate(detail.paidAt) }}</dd>
					</template>
				</dl>

				<TravelClaimDetails
					v-if="detail.kind === 'travel' && detail.travel"
					:travel="detail.travel"
					:corrected="detail.originalAmountCents !== null && detail.originalAmountCents !== undefined" />

				<p v-if="detail.status === 'approved' && detail.transferredAt" class="vbh-hint vbh-hint--info" role="note">
					{{ t('Die Überweisung ist angewiesen. Sobald der Kontoumsatz da ist, ordnen Sie ihn unter Buchungen → Zuzuordnen dieser Auslage zu; dort erscheint er mit dem Hinweis auf die Auslagennummer.') }}
				</p>
				<p v-if="detail.openForDecision && detail.missing.length" class="vbh-hint vbh-hint--info" role="note">
					{{ t('Vor der Freigabe fehlen noch: {fields}. Sie stehen im Dokument und lassen sich unter „Angaben bearbeiten“ eintragen.', { fields: detail.missing.map(fieldLabel).join(', ') }) }}
				</p>
				<p v-if="detail.duplicateHint" class="vbh-hint vbh-hint--warning" role="note">
					{{ t('Mindestens ein Beleg dieses Antrags liegt schon in einem anderen Antrag vor. Bitte prüfen, ob die Auslage doppelt eingereicht wurde.') }}
				</p>
				<p v-if="detail.ownRequest && detail.openForDecision" class="vbh-hint vbh-hint--info" role="note">
					{{ t('Das ist Ihr eigener Antrag. Freigeben können ihn nur andere Verwalter.') }}
				</p>
				<p v-else-if="detail.alreadyApproved && detail.openForDecision" class="vbh-hint vbh-hint--info" role="note">
					{{ t('Sie haben diesen Antrag bereits freigegeben.') }}
				</p>

				<h4 class="vbh-selfservice-subhead">
					{{ t('Belege') }}
				</h4>
				<ul class="vbh-reimb-files">
					<li v-for="file in detail.files" :key="file.id">
						<a :href="receiptUrl(file)" target="_blank" rel="noopener">{{ file.fileName }}</a>
						<span class="vbh-reimb-progress">{{ formatFileSize(file.fileSize) }}</span>
					</li>
				</ul>

				<h4 class="vbh-selfservice-subhead">
					{{ t('Verlauf') }}
				</h4>
				<ReimbursementHistory :events="detail.history" :staff="true" :kind="detail.kind" />

				<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
					{{ error }}
				</p>
				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" @click="detail = null">
						{{ t('Schließen') }}
					</NcButton>
					<NcButton
						v-if="detail.canCorrect"
						variant="secondary"
						:disabled="busy"
						@click="openCorrect">
						{{ t('Betrag korrigieren') }}
					</NcButton>
					<NcButton
						v-if="detail.canEditDetails && canWrite"
						:variant="needsDetails ? 'primary' : 'secondary'"
						:disabled="busy"
						@click="detailsOpen = true">
						{{ t('Angaben bearbeiten') }}
					</NcButton>
					<NcButton
						v-if="detail.canReject"
						variant="error"
						:disabled="busy"
						@click="openReject">
						{{ t('Ablehnen') }}
					</NcButton>
					<NcButton
						v-if="detail.canApprove"
						variant="primary"
						:disabled="busy"
						@click="approve">
						{{ t('Freigeben') }}
					</NcButton>
					<NcButton
						v-if="detail.status === 'paid' && canWrite"
						variant="tertiary"
						:disabled="busy"
						:title="t('Löscht die Buchung der Auszahlung. Ein zugeordneter Kontoumsatz erscheint wieder unter „Zuzuordnen“.')"
						@click="revertPayment">
						{{ t('Zahlung zurücknehmen') }}
					</NcButton>
					<NcButton
						v-if="detail.canPay && canWrite && detail.transferredAt"
						variant="tertiary"
						:disabled="busy"
						@click="unmarkTransferred">
						{{ t('Vormerkung zurücknehmen') }}
					</NcButton>
					<NcButton
						v-if="detail.canPay && canWrite"
						variant="tertiary"
						:disabled="busy"
						:title="t('Für eine Barzahlung oder wenn es keinen Kontoumsatz gibt')"
						@click="requestPay">
						{{ t('Ohne Kontoumsatz buchen') }}
					</NcButton>
					<NcButton
						v-if="detail.canPay && canWrite"
						:variant="detail.transferredAt || needsDetails ? 'secondary' : 'primary'"
						:disabled="busy || needsDetails"
						@click="transferId = detail.id">
						{{ t('Überweisung vorbereiten') }}
					</NcButton>
				</div>
			</div>
		</NcModal>

		<!-- Überweisung vorbereiten: Girocode, dann Auszahlung buchen -->
		<ReimbursementTransferDialog
			v-if="transferId"
			:itemId="transferId"
			@close="transferId = null"
			@done="markTransferred" />

		<!-- Angaben einer Rechnung aus dem Dokument ergänzen (#498) -->
		<InvoiceDetailsDialog
			v-if="detailsOpen && detail"
			:item="detail"
			:isMobile="isMobile"
			@close="detailsOpen = false"
			@saved="onDetailsSaved" />

		<!-- Betrag korrigieren (#353) -->
		<NcModal
			v-if="correctOpen"
			:show="correctOpen"
			labelId="vbh-modal-title-reimb-correct"
			size="normal"
			:closeOnClickOutside="false"
			@close="correctOpen = false"
			@update:show="correctOpen = $event">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-reimb-correct" class="vbh-modal-title">
					{{ t('Betrag korrigieren') }}
				</h2>
				<p class="vbh-hint vbh-hint--info">
					{{ t('Beantragt sind {amount}. Der bisherige Betrag, der neue und Ihre Begründung bleiben im Verlauf sichtbar; das Mitglied bekommt sie per Mail. Bereits erteilte Freigaben verfallen, der Antrag muss neu freigegeben werden.', { amount: formatMoney(detail.amountCents / 100) }) }}
				</p>
				<label class="vbh-reimb-correct-field">{{ t('Neuer Betrag') }}
					<AmountInput ref="correctAmount" v-model="correctAmount" />
				</label>
				<label class="vbh-reimb-correct-field">{{ t('Begründung (Pflicht)') }}
					<textarea
						v-model="reason"
						class="vbh-note-textarea"
						rows="3"
						maxlength="500" />
				</label>
				<p v-if="error" class="vbh-hint vbh-hint--error" role="alert">
					{{ error }}
				</p>
				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" @click="correctOpen = false">
						{{ t('Abbrechen') }}
					</NcButton>
					<NcButton variant="primary" :disabled="busy || !canSubmitCorrection" @click="correct">
						{{ t('Korrigieren') }}
					</NcButton>
				</div>
			</div>
		</NcModal>

		<!-- Ablehnen -->
		<NcModal
			v-if="rejectOpen"
			:show="rejectOpen"
			labelId="vbh-modal-title-reimb-reject"
			size="normal"
			:closeOnClickOutside="false"
			@close="rejectOpen = false"
			@update:show="rejectOpen = $event">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-reimb-reject" class="vbh-modal-title">
					{{ detail.kind === 'invoice' ? t('Rechnung ablehnen') : t('Auslage ablehnen') }}
				</h2>
				<p class="vbh-hint vbh-hint--warning">
					{{ detail.kind === 'invoice'
						? t('Die Ablehnung gilt sofort und endgültig. Wer die Rechnung eingereicht hat, bekommt die Begründung per Mail.')
						: t('Die Ablehnung gilt sofort und endgültig, eine zweite Freigabe ist nicht nötig. Das Mitglied bekommt die Begründung per Mail.') }}
				</p>
				<label>{{ t('Begründung (Pflicht)') }}
					<textarea
						ref="reason"
						v-model="reason"
						class="vbh-note-textarea"
						rows="3"
						maxlength="500" />
				</label>
				<div class="vbh-modal-actions">
					<NcButton variant="tertiary" @click="rejectOpen = false">
						{{ t('Abbrechen') }}
					</NcButton>
					<NcButton variant="error" :disabled="busy || reason.trim().length < 3" @click="reject">
						{{ t('Ablehnen') }}
					</NcButton>
				</div>
			</div>
		</NcModal>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import AmountInput from './AmountInput.vue'
import InvoiceDetailsDialog from './InvoiceDetailsDialog.vue'
import ReimbursementHistory from './ReimbursementHistory.vue'
import ReimbursementStatusTag from './ReimbursementStatusTag.vue'
import ReimbursementTransferDialog from './ReimbursementTransferDialog.vue'
import TravelClaimDetails from './TravelClaimDetails.vue'
import api from '../api.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useConfirm } from '../composables/useConfirm.js'
import { errMsg, formatDate, formatFileSize, formatMoney } from '../lib/format.js'
import { formatIban } from '../lib/iban.js'
import { todayIso } from '../lib/invoices.js'
import { focusOnOpen } from '../lib/modalFocus.js'
import {
	compareForTransfer,
	invoiceFieldLabel,
	isReimbursementOverdue,
	matchesReimbursementFilter,
	matchesReimbursementSearch,
	REIMBURSEMENT_FILTERS,
	reimbursementFilterLabel,
	reimbursementProgressText,
	reimbursementSubject,
} from '../lib/reimbursements.js'

/**
 * „Buchungen → Auslagen“ (docs/specs/reimbursement-design.md §10): alle Anträge mit
 * Freigabe-Warteschlange, Auszahlung und Historie. Freigeben und Ablehnen
 * zeigt die Ansicht nur Verwaltern; ob jemand ausgerechnet diesen Antrag
 * freigeben darf (nicht den eigenen, nicht doppelt), sagt der Server mit
 * `canApprove`/`canReject`. Die Auszahlung beginnt mit „Überweisung vorbereiten“ (Girocode); gebucht wird
 * mit dem Kontoumsatz unter „Zuzuordnen“. Der Filter „Zu überweisen“ ist die Arbeitsliste des Schatzmeisters:
 * nach Fälligkeit sortiert, mit Summe und Überweisen-Knopf je Zeile (#498). Nur ohne Kontoumsatz öffnet „Ohne Kontoumsatz buchen“ den Buchungsdialog (App.vue).
 */
export default {
	name: 'ReimbursementsPanel',
	components: { NcButton, NcEmptyContent, NcLoadingIcon, NcModal, AmountInput, InvoiceDetailsDialog, ReimbursementHistory, ReimbursementStatusTag, ReimbursementTransferDialog, TravelClaimDetails },

	props: {
		canWrite: { type: Boolean, default: false },
		isMobile: { type: Boolean, default: false },
		/** Hochzählen = neu laden (z. B. nach der Auszahlungsbuchung). */
		reloadKey: { type: Number, default: 0 },
	},

	emits: ['booking-changed', 'pay'],

	setup() {
		return { askConfirm: useConfirm().askConfirm, costCentersById: useBookingCostCenters().bookingCostCentersById }
	},

	data() {
		return {
			loading: true,
			items: [],
			search: '',
			statusFilter: 'todo',
			detail: null,
			/** Antrag, dessen Überweisung gerade vorbereitet wird: aus der Zeile oder der Einzelansicht. */
			transferId: null,
			detailsOpen: false,
			busy: false,
			error: '',
			rejectOpen: false,
			correctOpen: false,
			correctAmount: '',
			reason: '',
		}
	},

	computed: {
		filterOptions() {
			return REIMBURSEMENT_FILTERS.map((key) => ({
				key,
				label: reimbursementFilterLabel(key),
				count: this.items.filter((i) => matchesReimbursementFilter(i, key, this.canWrite)).length,
			}))
		},

		detailTitle() {
			const { kind, number, id, memberName } = this.detail
			const values = { number: number || `#${id}`, name: memberName || this.t('gelöschtes Konto') }
			switch (kind) {
				case 'travel': return this.tRaw('Reisekosten {number} von {name}', values)
				case 'invoice': return this.tRaw('Rechnung {number} von {name}', values)
				default: return this.tRaw('Auslage {number} von {name}', values)
			}
		},

		/** Einer Rechnung fehlt etwas für den nächsten Schritt: die Freigabe oder, danach, die IBAN. */
		needsDetails() {
			return this.detail.canEditDetails && (this.detail.missing.length > 0 || (this.detail.status === 'approved' && !this.detail.ibanMasked))
		},

		showTransferAction() { return this.canWrite && this.statusFilter === 'transfer' },

		filteredCents() { return this.filteredItems.reduce((sum, i) => sum + i.amountCents, 0) },

		overdueCount() { return this.filteredItems.filter((i) => this.isOverdue(i)).length },

		/** Ein neuer, anderer Betrag über 0 und eine Begründung. */
		canSubmitCorrection() {
			const cents = Math.round(Number(this.correctAmount) * 100)
			return cents > 0 && cents !== this.detail?.amountCents && this.reason.trim().length >= 3
		},

		filteredItems() {
			const items = this.items.filter((item) => matchesReimbursementFilter(item, this.statusFilter, this.canWrite) && matchesReimbursementSearch(item, this.search))
			return this.statusFilter === 'transfer' ? items.sort(compareForTransfer) : items
		},
	},

	watch: {
		reloadKey() { this.load() },
	},

	async mounted() {
		await this.load()
		// Einstieg ist der erste Schritt, in dem etwas zu tun ist.
		this.statusFilter = ['todo', 'transfer'].find((key) => this.items.some((i) => matchesReimbursementFilter(i, key, this.canWrite))) || 'all'
	},

	methods: {
		formatDate,
		formatFileSize,
		formatIban,
		formatMoney,
		progressText: reimbursementProgressText,
		subject: reimbursementSubject,
		fieldLabel: invoiceFieldLabel,

		isOverdue(item) { return isReimbursementOverdue(item, todayIso()) },

		/** Der Betrag einer Rechnung kann noch offen sein. */
		amountText(item) { return item.kind === 'invoice' && !item.amountCents ? this.t('noch offen') : formatMoney(item.amountCents / 100) },

		costCenterName(item) {
			const costCenter = this.costCentersById[item.costCenterId]
			return costCenter ? `${costCenter.code} ${costCenter.name}`.trim() : ''
		},

		/** Aus der Liste direkt ins Formular, die Einzelansicht liegt dahinter. */
		async openDetails(id) {
			await this.openDetail(id)
			this.detailsOpen = !!this.detail
		},

		async onDetailsSaved(item) {
			this.detailsOpen = false
			this.detail = item
			showSuccess(this.t('Angaben gespeichert.'))
			await this.load()
		},

		async load() {
			try {
				const { data } = await api.reimbursements()
				this.items = data.items
			} catch (e) {
				showError(errMsg(e, this.t('Die Auslagen konnten nicht geladen werden.')))
			} finally {
				this.loading = false
			}
		},

		async fetchDetail(id) {
			const { data } = await api.reimbursement(id)
			return data
		},

		async openDetail(id) {
			this.error = ''
			this.detailsOpen = false
			try {
				this.detail = await this.fetchDetail(id)
			} catch (e) {
				showError(errMsg(e, this.t('Der Antrag konnte nicht geladen werden.')))
			}
		},

		receiptUrl(file) { return api.reimbursementReceiptUrl(this.detail.id, file.id) },

		/** Führt eine Entscheidung aus und zeigt danach den neuen Stand. */
		async decide(call, success, failure) {
			this.busy = true
			this.error = ''
			try {
				const { data } = await call()
				this.detail = data
				showSuccess(success)
				await this.load()
				return true
			} catch (e) {
				this.error = errMsg(e, failure)
				// Der Stand kann sich inzwischen geändert haben (zweiter Verwalter war schneller).
				await this.load()
				this.detail = await this.fetchDetail(this.detail.id).catch(() => null)
				return false
			} finally {
				this.busy = false
			}
		},

		approve() {
			return this.decide(() => api.approveReimbursement(this.detail.id, this.detail.revision), this.t('Freigabe erteilt.'), this.t('Die Freigabe war nicht möglich.'))
		},

		openCorrect() {
			this.correctAmount = this.detail.amountCents / 100
			this.reason = ''
			this.error = ''
			this.correctOpen = true
			focusOnOpen(this, () => this.$refs.correctAmount?.$el)
		},

		async correct() {
			const amount = (Math.round(Number(this.correctAmount) * 100) / 100).toFixed(2)
			const done = await this.decide(() => api.correctReimbursement(this.detail.id, amount, this.reason.trim()), this.t('Betrag korrigiert. Der Antrag braucht neue Freigaben.'), this.t('Die Korrektur war nicht möglich.'))
			if (done) { this.correctOpen = false }
		},

		openReject() {
			this.reason = ''
			this.rejectOpen = true
			focusOnOpen(this, () => this.$refs.reason)
		},

		async reject() {
			const done = await this.decide(() => api.rejectReimbursement(this.detail.id, this.reason.trim()), this.t('Antrag abgelehnt.'), this.t('Die Ablehnung war nicht möglich.'))
			if (done) { this.rejectOpen = false }
		},

		/** Die Überweisung ist angewiesen; gebucht wird mit dem Kontoumsatz (Buchungen → Zuzuordnen). */
		async markTransferred() {
			const id = this.transferId
			const failure = this.t('Die Überweisung ließ sich nicht vormerken.')
			this.transferId = null
			if (this.detail) {
				await this.decide(() => api.markReimbursementTransferred(id), this.t('Überweisung vorgemerkt.'), failure)
				return
			}
			// Aus der Liste: dort bleiben, die nächste Überweisung wartet schon.
			try {
				await api.markReimbursementTransferred(id)
				showSuccess(this.t('Überweisung vorgemerkt.'))
			} catch (e) {
				showError(errMsg(e, failure))
			}
			await this.load()
		},

		/** Falsch angeklickt: der Antrag zeigt wieder „zu überweisen“. */
		unmarkTransferred() {
			return this.decide(() => api.unmarkReimbursementTransferred(this.detail.id), this.t('Vormerkung zurückgenommen.'), this.t('Die Vormerkung ließ sich nicht zurücknehmen.'))
		},

		/** Löscht die Buchung der Auszahlung; der Antrag ist danach wieder freigegeben, ein Kontoumsatz wieder zuzuordnen. */
		async revertPayment() {
			if (!await this.askConfirm(this.t('Zahlung zurücknehmen'), this.t('Die Buchung der Auszahlung wird gelöscht. Ein zugeordneter Kontoumsatz erscheint wieder unter „Zuzuordnen“, die Auslage ist wieder freigegeben.'), this.t('Zurücknehmen'), 'primary')) { return }
			const done = await this.decide(() => api.revertReimbursementPayment(this.detail.id), this.t('Auszahlung zurückgenommen.'), this.t('Die Auszahlung ließ sich nicht zurücknehmen.'))
			// Die Buchung ist weg: Journal und Umsätze in den Buchungen müssen nachziehen.
			if (done) { this.$emit('booking-changed') }
		},

		/** Ohne Kontoumsatz (Barzahlung): der Buchungsdialog der Auszahlung. */
		requestPay() {
			const item = this.detail
			this.detail = null
			this.$emit('pay', item)
		},
	},
}
</script>

<style scoped>
.vbh-reimb-kind {
	padding: 0 6px;
	border-radius: var(--border-radius-pill);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 0.85em;
	white-space: nowrap;
}

.vbh-reimb-original {
	margin-inline-start: 6px;
	color: var(--color-text-maxcontrast);
}

.vbh-reimb-correct-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-block: 8px;
}

.vbh-reimb-search {
	width: min(360px, 100%);
	margin: 12px 0 0;
}

/* Die Filter bleiben eine Zeile, am Handy wischt man seitlich – statt dass jede Gruppe eine eigene Zeile füllt. */
.vbh-reimb-chips {
	display: flex;
	gap: 8px;
	margin: 12px 0;
	padding-bottom: 4px;
	overflow-x: auto;
	scrollbar-width: thin;
}

.vbh-reimb-chips .vbh-chip {
	flex: none;
}

.vbh-reimb-row {
	cursor: pointer;
}

.vbh-reimb-status {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 4px 8px;
	align-items: center;
	justify-content: flex-end;
}

.vbh-reimb-progress {
	margin-inline-start: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

/* Zweite Zeile unter dem Projekt: an wen das Geld geht. */
.vbh-reimb-supplier {
	display: block;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.vbh-reimb-sum {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 12px;
	align-items: baseline;
	margin: 0 0 12px;
}

.vbh-reimb-overdue {
	color: var(--color-error-text);
	font-size: 0.9em;
	font-weight: 600;
}

/* „Wartet auf Sie": auffällig genug zum Finden, aber kein Alarm. */
.vbh-reimb-todo {
	display: inline-block;
	padding: 1px 8px;
	border-radius: 10px;
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 0.82em;
	font-weight: 600;
	white-space: nowrap;
}

.vbh-reimb-number {
	font-weight: 600;
	white-space: nowrap;
}

.vbh-reimb-iban {
	font-family: var(--font-face-monospace, monospace);
}

.vbh-reimb-files {
	display: grid;
	gap: 4px;
	margin: 8px 0;
	padding: 0;
	list-style: none;
}
</style>
