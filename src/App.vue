<template>
	<div class="vbh">
		<!-- Kopf samt Hinweisen darunter. Mobil gleitet er beim Herunterscrollen
		     weg und gibt der Liste den Platz (onMainScroll, lib/headerCollapse.js). -->
		<div class="vbh-top" :class="{ 'is-hidden': headHidden }">
			<div ref="topInner" class="vbh-top-inner">
				<header class="vbh-header">
					<div class="vbh-titlebar">
						<h2>Vereinsbuchhaltung</h2>
						<div
							v-if="cashTotal && !isMobile"
							class="vbh-bankchip"
							:class="{ warn: Math.abs(cashTotal.open) > 0.005 }"
							:title="cashTotalTitle">
							<span class="vbh-bankchip-label">{{ cashTotal.label }}</span>
							<span class="vbh-bankchip-value">{{ formatMoney(cashTotal.balance) }}</span>
							<span v-if="Math.abs(cashTotal.open) > 0.005" class="vbh-bankchip-hint">{{ t('{amount} offen', { amount: formatMoney(cashTotal.open) }) }}</span>
							<!-- Dieselbe Aufschluesselung wie im Tooltip, nur vorlesbar: ein
							     title haengt an der Maus und ist per Tastatur nicht
							     erreichbar. Als schlichter Text im Chip statt per
							     aria-describedby, weil Screenreader eine Beschreibung an
							     einem nicht fokussierbaren Element nicht verlaesslich
							     ansagen. Entfaellt, wenn die Aufschluesselung nichts
							     hinzufuegt (ein Konto, keins abgewaehlt). -->
							<span v-if="cashBreakdownLines.length > 1" class="vbh-visually-hidden">{{ cashBreakdownLines.join(', ') }}</span>
						</div>
						<NcLoadingIcon v-if="busy" :size="24" :name="t('Wird geladen…')" />
					</div>
					<div v-if="canRead || myAreaAvailable" class="vbh-navbar" :class="{ 'vbh-navbar--mobile': isMobile }">
						<nav v-if="!isMobile" class="vbh-tabs">
							<button
								v-for="tab in visibleTabs"
								:key="tab.id"
								:class="{ active: activeTab === tab.id }"
								@click="activeTab = tab.id">
								<NcIconSvgWrapper :path="tab.icon" :size="18" inline />
								{{ tab.label }}
								<span v-if="tab.id === 'bookings' && unassignedCount > 0" class="vbh-badge vbh-badge--alert">{{ unassignedCount }}</span>
							</button>
						</nav>
						<!-- Zeitraum/Buchung/Hilfe beziehen sich auf die Buchhaltung - fuer ein
						     nur per Self-Service verknuepftes Konto (kein canRead) ergeben sie
						     keinen Sinn, siehe "Mein Beitrag" (SelfServiceTab.vue). -->
						<div v-if="canRead" class="vbh-navright">
							<!-- Ein „+“ für alles, was sich von überall anlegen lässt: Buchung
							     und Rechnung. Was fehlt (Modul aus, keine
							     Berechtigung), erscheint nicht. -->
							<div v-if="canWrite && !isMobile" class="vbh-newbooking-btn vbh-newmenu">
								<NewMenu :items="newMenuItems" @select="onNewMenu" />
							</div>
							<label class="vbh-yearsel" :title="periodTitle">
								<span>{{ t('Zeitraum') }}</span>
								<!-- @change: eine bewusste Wahl zählt auch dann, wenn sie fällt,
								     bevor die Zeiträume geladen sind („Alle Zeiträume" steht von
								     Anfang an im Feld) – sonst überschriebe loadPeriods() sie
								     gleich darauf mit der Vorgabe. -->
								<select v-model="selectedPeriodId" @change="initialised = true">
									<option :value="null">{{ t('Alle Zeiträume') }}</option>
									<option v-for="p in periods" :key="p.id" :value="p.id">{{ p.label }}{{ p.closedAt ? ' 🔒' : '' }}</option>
								</select>
							</label>
							<TasksFlyout v-if="canWrite && membershipActive" @navigate="onTaskNavigate" />
							<NcButton
								variant="tertiary"
								:aria-label="t('Hilfe')"
								:title="t('Hilfe')"
								@click="openHelp()">
								<template #icon>
									<NcIconSvgWrapper :path="mdiHelpCircleOutline" :size="20" />
								</template>
							</NcButton>
						</div>
					</div>
				</header>

				<div v-if="demoActive" class="vbh-demobanner">
					<span><strong>{{ t('Beispieldaten aktiv.') }}</strong> {{ t('Das ist ein Beispielverein zum Ausprobieren, keine echten Daten.') }}</span>
					<NcButton variant="secondary" :disabled="busy" @click="resetAll">
						{{ t('Zurücksetzen & mit echten Daten starten') }}
					</NcButton>
				</div>

				<div v-if="showRevisorIntro" class="vbh-revisorintro">
					<h3>{{ t('Willkommen als Kassenprüfer/in') }}</h3>
					<ul>
						<li>{{ t('Buchungen einsehen (Tab „Buchungen")') }}</li>
						<li>{{ t('Kontoauszug und Saldenliste prüfen (Tabs „Konten" und „Berichte")') }}</li>
						<li>{{ t('Kassenbericht drucken (Tab „Berichte" → Auswertung)') }}</li>
					</ul>
					<p>{{ t('Ändern ist mit dieser Rolle nicht möglich.') }}</p>
					<div class="vbh-modal-actions">
						<a
							:href="pruefleitfadenUrl"
							target="_blank"
							rel="noopener"
							class="vbh-export-btn"><NcIconSvgWrapper :path="mdiPrinter" :size="16" inline /> {{ t('Prüfleitfaden') }}</a>
						<NcButton variant="tertiary" @click="dismissRevisorIntro">
							{{ t('Verstanden') }}
						</NcButton>
					</div>
				</div>
			</div>
		</div>

		<!-- "Kein Zugriff" nur ohne jede Berechtigung: ein verknuepftes,
		     Self-Service-faehiges Konto ohne vbh-Rolle bekommt statt dessen den
		     Bereich "Mein Beitrag" weiter unten (Spec §3.4 - ersetzt dieses
		     Panel fuer genau diesen Fall). -->
		<div v-if="me && !canRead && !myAreaAvailable" class="vbh-noaccess">
			<h3>{{ t('Kein Zugriff') }}</h3>
			<p>{{ t('Sie haben keine Berechtigung für die Vereinsbuchhaltung. Bitte wenden Sie sich an eine Verwalterin oder einen Verwalter.') }}</p>
		</div>

		<!-- @scroll.capture: Scroll-Ereignisse steigen nicht auf; abgefangen
		     erreichen uns die aller Scrollbereiche der Reiter, ohne dass jeder
		     Reiter einzeln Bescheid geben muss. -->
		<main v-show="canRead || myAreaAvailable" class="vbh-main" @scroll.capture.passive="onMainScroll">
			<!-- ============ ÜBERSICHT (DASHBOARD) ============ -->
			<section
				v-if="visitedTabs.dashboard"
				v-show="activeTab === 'dashboard'"
				class="vbh-section scroll"
				:class="{ 'vbh-fadein': sectionFade }">
				<DashboardTab
					:isActive="activeTab === 'dashboard'"
					:isMobile="isMobile"
					:amountDisplay="amountDisplay"
					:busy="busy"
					:clubName="clubName"
					:setupReady="setupReady"
					:attachmentCountMap="attachmentCountMap"
					:attachmentsRevision="attachmentsRevision"
					:recentJournal="recentJournal"
					:clickPaperclip="clickPaperclip"
					:openBookingCard="openBookingCard"
					:editBooking="editBooking"
					:watchMode="watchMode"
					@navigate="onSetupNavigate"
					@openWizard="showSetupWizard = true"
					@help="openHelp"
					@goUnassigned="goToUnassigned"
					@goOpenItems="goToOpenItems"
					@goReimbursements="goToReimbursements"
					@openInbox="openInbox"
					@showAllBookings="activeTab = 'bookings'" />
			</section>

			<!-- ============ BUCHUNGEN (JOURNAL + TRANSAKTIONEN) ============ -->
			<section
				v-if="visitedTabs.bookings"
				v-show="activeTab === 'bookings'"
				class="vbh-section vbh-flex-col"
				:class="{ 'vbh-fadein': sectionFade }">
				<BookingsTab
					:isMobile="isMobile"
					:amountDisplay="amountDisplay"
					:bookingView="bookingView"
					:membershipActive="membershipActive"
					:invoicesActive="invoicesActive"
					:attachmentCountMap="attachmentCountMap"
					:attachmentsRevision="attachmentsRevision"
					:suggestionsById="suggestionsById"
					:openImport="openImport"
					:clickPaperclip="clickPaperclip"
					:openBookingCard="openBookingCard"
					:editBooking="editBooking"
					:createRuleFromTx="createRuleFromTx"
					:removeBooking="removeBooking"
					:removeTransaction="removeTransaction"
					:openAccountPicker="openAccountPicker"
					:onAssign="startAssign"
					:openSplitAssign="openSplitAssign"
					:applySuggestion="applySuggestion"
					:aiAskable="aiAskable"
					:bookProposal="createBookingFromProposal"
					:dismissProposal="dismissProposal"
					:watchMode="watchMode"
					:txPendingFiles="txPendingFiles"
					:openFolderPickerForTx="openFolderPickerForTx"
					:removeTxPendingFile="removeTxPendingFile"
					:openFolderPickerForBookings="openFolderPickerForBookings"
					:reimbursementsReloadKey="reimbursementsReloadKey"
					:donationsVisible="donationsActive"
					:filterAccountId="bookingFilterAccountId"
					:filterFrom="bookingFilterFrom"
					:filterTo="bookingFilterTo"
					:filterIncludeSub="bookingFilterSub"
					@update:filterAccountId="bookingFilterAccountId = $event"
					@update:filterFrom="bookingFilterFrom = $event"
					@update:filterTo="bookingFilterTo = $event"
					@update:filterIncludeSub="bookingFilterSub = $event"
					@payReimbursement="openBookingForReimbursement"
					@update:bookingView="bookingView = $event"
					@attachmentsChanged="afterAttachmentsChanged"
					@goClaims="goToClaims"
					@goInvoice="goToInvoice"
					@invoicePaid="onInvoicesChanged({ bookings: true })"
					@reimbursementBookingChanged="onReimbursementBookingChanged"
					@help="openHelp('bookings')" />
			</section>

			<!-- ============ RECHNUNGEN ============ -->
			<section
				v-if="visitedTabs.invoices && canRead && invoicesActive"
				v-show="activeTab === 'invoices'"
				class="vbh-section vbh-flex-col"
				:class="{ 'vbh-fadein': sectionFade }">
				<InvoicesTab
					v-model:invoiceId="selectedInvoiceId"
					:canWrite="canWrite"
					:isAdmin="isAdmin"
					:accounts="accountsSorted"
					:reloadKey="invoicesReloadKey"
					:newRequest="invoiceRequest"
					@requestHandled="invoiceRequest = { kind: null, n: 0 }"
					@editing="invoiceEditing = $event"
					@changed="onInvoicesChanged" />
			</section>

			<!-- ============ KONTEN ============ -->
			<section
				v-if="visitedTabs.accounts"
				v-show="activeTab === 'accounts'"
				class="vbh-section split"
				:class="{ 'vbh-fadein': sectionFade, 'vbh-drill': isMobile }">
				<AccountsTab
					v-model:statementIncludeChildren="statementIncludeChildren"
					v-model:openingForm="openingForm"
					v-model:reconcile="accountReconcile"
					:isMobile="isMobile"
					:selectedAccountId="selectedAccountId"
					:statement="statement"
					:attachmentCountMap="attachmentCountMap"
					:selectAccount="selectAccount"
					:closeAccountDetail="closeAccountDetail"
					:reloadStatement="reloadStatement"
					:reassignBooking="reassignBooking"
					:editBooking="editBookingFromStatement"
					:clickPaperclip="paperclipFromStatement"
					:removeBooking="removeBookingFromStatement"
					:openNewAccount="openNewAccount"
					:openEditAccount="openEditAccount"
					:deleteAccount="deleteAccount"
					:saveOpening="saveOpening"
					:seedAccounts="seedAccounts"
					@help="openHelp('accounts')" />
			</section>

			<!-- ============ BERICHTE (AUSWERTUNG + KOSTENSTELLEN + FINANZPLAN) ============ -->
			<section
				v-if="visitedTabs.reports"
				v-show="activeTab === 'reports'"
				class="vbh-section vbh-flex-col"
				:class="{ 'vbh-fadein': sectionFade }">
				<ReportsTab
					:isActive="activeTab === 'reports'"
					:isMobile="isMobile"
					:reportView="reportView"
					:reportData="reportData"
					:budgetData="budgetData"
					:budgetCompareBasis="budgetCompareBasis"
					:budgetSource="budgetSource"
					:budgetSnapshots="budgetSnapshots"
					:auditEntries="auditEntries"
					:auditLoading="auditLoading"
					:auditEnd="auditEnd"
					:selectedCCCode="selectedCCCode"
					:selectedSphereCode="selectedSphereCode"
					:ccExpanded="ccExpanded"
					:ccBookings="ccBookings"
					:renameName="renameName"
					:selectCC="selectCC"
					:isCCSelected="isCCSelected"
					:toggleCCAccount="toggleCCAccount"
					:saveRename="saveRename"
					:selectSphere="selectSphere"
					:isSphereSelected="isSphereSelected"
					:loadAudit="loadAudit"
					:openSnapshot="openSnapshot"
					:costCenterMode="costCenterMode"
					:saveCostCenterMode="saveCostCenterMode"
					:structuredRefreshKey="structuredRefreshKey"
					:structuredView="structuredView"
					:allocationDimensionId="allocationDimensionId"
					@update:allocationDimensionId="allocationDimensionId = $event"
					@update:reportView="reportView = $event"
					@update:structuredView="structuredView = $event"
					@update:selectedCCCode="selectedCCCode = $event"
					@update:selectedSphereCode="selectedSphereCode = $event"
					@update:renameName="renameName = $event"
					@update:costCenterMode="costCenterMode = $event"
					@costCentersChanged="onCostCentersChanged"
					@spheresChanged="onSpheresChanged"
					@help="openHelp"
					@openAccount="openAccountBookings"
					@budgetChanged="loadBudget"
					@budgetCompareChanged="setBudgetCompare"
					@budgetSourceChanged="setBudgetSource"
					@snapshotsChanged="loadBudgetSnapshots" />
			</section>

			<!-- ============ MITGLIEDER ============ -->
			<section
				v-if="visitedTabs.members && canWrite && membershipActive"
				v-show="activeTab === 'members'"
				class="vbh-section vbh-flex-col"
				:class="{ 'vbh-fadein': sectionFade }">
				<MembersTab
					:membersView="membersView"
					:isMobile="isMobile"
					@update:membersView="membersView = $event"
					@manageAssignments="showContributions('groups')"
					@showClaims="showMemberClaims"
					@donorCreated="showContributions('donations')" />
			</section>

			<!-- ============ BEITRÄGE (SEPA-SAMMELEINZUG, GRUPPEN, SPENDEN) ============ -->
			<section
				v-if="visitedTabs.contributions && canRead && membershipActive"
				v-show="activeTab === 'contributions'"
				class="vbh-section vbh-flex-col"
				:class="{ 'vbh-fadein': sectionFade }">
				<ContributionsTab
					:contribView="contribView"
					:isMobile="isMobile"
					:canWrite="canWrite"
					@update:contribView="contribView = $event" />
			</section>

			<!-- ============ MEIN BEREICH (SELF-SERVICE: BEITRAG + AUSLAGEN) ============ -->
			<section
				v-if="visitedTabs.self && myAreaAvailable"
				v-show="activeTab === 'self'"
				class="vbh-section scroll"
				:class="{ 'vbh-fadein': sectionFade }">
				<MyAreaTab
					:showBeitrag="selfServiceAvailable"
					:showAuslagen="reimbursementAvailable"
					:showRechnungen="invoiceSubmissionAvailable"
					:selfView="selfView"
					@update:selfView="selfView = $event" />
			</section>
		</main>

		<MobileNav
			v-if="(canRead || myAreaAvailable) && isMobile"
			:tabs="visibleTabs"
			:activeTab="activeTab"
			:unassignedCount="unassignedCount"
			:canWrite="canWrite && !editorOpen"
			:invoicesActive="invoicesActive"
			:membershipActive="membershipActive"
			@select="id => { activeTab = id }"
			@newInvoice="requestNewInvoice"
			@newMember="requestNewMember"
			@newBooking="openNewBooking" />

		<!-- ============ IMPORT-DIALOG (CSV-CAMT) ============ -->
		<ImportDialog
			v-if="showImport"
			v-model:busy="busy"
			:show="showImport"
			@update:show="showImport = $event"
			@close="closeImport"
			@goAssign="goAssignAfterImport"
			@imported="onImported" />

		<!-- ============ BUCHUNGS-DIALOG ============ -->
		<BookingDialog
			v-model:bookingForm="bookingForm"
			v-model:pendingFiles="pendingFiles"
			:show="showBooking"
			:bookingMode="bookingMode"
			:bookingLocked="bookingLocked"
			:bookingSaving="bookingSaving"
			:bookingTour="bookingTour"
			:isMobile="isMobile"
			:isWide="isWide"
			:canWrite="canWrite"
			:bookingAttachments="bookingAttachments"
			:setBookingKind="setBookingKind"
			:setBookingMode="setBookingMode"
			:openAccountPicker="openAccountPicker"
			:addPendingFiles="addPendingFiles"
			:pickFolderFiles="attachFolderFiles"
			:watchMode="watchMode"
			:forceFolderPanel="bookingForceFolderPanel"
			:prefill="bookingPrefill"
			:openViewer="openViewer"
			:attachmentDownloadUrl="attachmentDownloadUrl"
			:nextTourStep="nextTourStep"
			:endTour="endTour"
			@update:show="showBooking = $event"
			@close="closeBooking"
			@save="saveBooking"
			@delete="deleteBookingFromDialog" />

		<!-- ============ UMSATZ AUFTEILEN (ZUORDNEN) ============ -->
		<SplitAssignDialog
			:show="splitAssign.open"
			:tx="splitAssign.tx"
			:parts="splitAssign.parts"
			:single="splitAssign.single"
			:isMobile="isMobile"
			:openAccountPicker="openAccountPicker"
			@split="splitSingleAssign"
			@update:show="splitAssign.open = $event"
			@update:parts="splitAssign.parts = $event"
			@close="closeSplitAssign"
			@save="saveSplitAssign" />

		<!-- ============ WÄCHTER-ORDNER (Belegauswahl / Eingangskorb) ============ -->
		<AttachmentFolderDialog
			:show="folderDialog.open"
			:pick="folderDialog.pick"
			:heading="folderDialog.journalIds ? n('Beleg für %n Buchung wählen', 'Beleg für %n Buchungen wählen', folderDialog.journalIds.length) : ''"
			:isMobile="isMobile"
			:isWide="isWide"
			:canWrite="canWrite"
			:excludeFileIds="folderExcludeIds"
			:context="folderDialog.context"
			:creatingFileId="creatingFromFileId"
			@update:show="folderDialog.open = $event"
			@close="folderDialog.open = false"
			@pick="onFolderPick"
			@createBooking="createBookingFromFile"
			@openBooking="openBookingById" />

		<!-- ============ KONTO-DIALOG ============ -->
		<AccountDialog
			:show="showAccount"
			:accountEditId="accountEditId"
			:initialForm="newAccount"
			:costCenterMode="costCenterMode"
			@update:show="showAccount = $event"
			@close="closeAccount"
			@save="saveAccount"
			@help="openHelp('spheres')" />

		<!-- ============ PLAN-STAND DETAIL ============ -->
		<BudgetSnapshotModal
			:show="snapshotView.open"
			:snapshot="snapshotView.data"
			@update:show="snapshotView.open = $event"
			@close="closeSnapshot" />

		<!-- ============ BESTÄTIGUNGS-DIALOG ============ -->
		<!-- ============ KONTOAUSWAHL-SHEET (mobil) ============ -->
		<AccountPickerSheet
			:open="accountPicker.open"
			:title="accountPicker.title"
			:options="accountPickerOptions"
			:recent="recentAccountOptions"
			:suggestion="accountPickerSuggestion"
			:currentId="accountPickerCurrentId"
			@close="closeAccountPicker"
			@pick="onAccountPicked"
			@suggest="onAccountPickerSuggest" />

		<!-- ============ HILFE ============ -->
		<HelpModal
			v-if="showHelp"
			:show="showHelp"
			:topic="helpTopic"
			:currentVersion="whatsNewCurrentVersion"
			@close="closeHelp"
			@update:show="showHelp = $event"
			@openWhatsNew="openWhatsNewUnfiltered" />

		<!-- ============ SETUP-ASSISTENT (erster Verwalter-Login) ============ -->
		<SetupWizard
			v-if="showSetupWizard"
			:show="showSetupWizard"
			@close="closeSetupWizard"
			@update:show="showSetupWizard = $event"
			@choose="onWizardChoice" />

		<!-- ============ WAS IST NEU (Splash-Screen nach Updates) ============ -->
		<WhatsNewDialog
			v-if="whatsNewShow"
			:show="whatsNewShow"
			:entries="whatsNewEntries"
			@close="whatsNewShow = false"
			@update:show="whatsNewShow = $event"
			@dismiss="dismissWhatsNew" />

		<!-- Die Rueckfrage vor nicht umkehrbaren Aktionen. Sie steht hier, weil
			es genau eine geben soll; ausgeloest wird sie ueber useConfirm() aus
			jeder Komponente heraus. -->
		<NcDialog
			v-if="confirm.open"
			:name="confirm.title"
			:message="confirm.message"
			:noClose="true"
			:buttons="confirmButtons"
			@update:open="closeConfirm(false)" />
	</div>
</template>

<script>
import { mdiAccountCashOutline, mdiAccountGroupOutline, mdiAccountPlusOutline, mdiCardAccountDetailsOutline, mdiChartBar, mdiFileDocumentOutline, mdiFileTreeOutline, mdiHelpCircleOutline, mdiPlus, mdiPrinter, mdiSwapHorizontal, mdiViewDashboardOutline } from '@mdi/js'
import { showError, showInfo, showSuccess, showUndo } from '@nextcloud/dialogs'
import { defineAsyncComponent, toRef, toRefs } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AccountDialog from './components/AccountDialog.vue'
import AccountPickerSheet from './components/AccountPickerSheet.vue'
import AccountsTab from './components/AccountsTab.vue'
import AttachmentFolderDialog from './components/AttachmentFolderDialog.vue'
import BookingDialog from './components/BookingDialog.vue'
import BookingsTab from './components/BookingsTab.vue'
import BudgetSnapshotModal from './components/BudgetSnapshotModal.vue'
import DashboardTab from './components/DashboardTab.vue'
import MobileNav from './components/MobileNav.vue'
import NewMenu from './components/NewMenu.vue'
import SplitAssignDialog from './components/SplitAssignDialog.vue'
import TasksFlyout from './components/TasksFlyout.vue'
import api from './api.js'
import { buildAccountOptions, useAccounts } from './composables/useAccounts.js'
import { useAiSuggestions } from './composables/useAiSuggestions.js'
import { useAttachmentInbox } from './composables/useAttachmentInbox.js'
import { useAuth } from './composables/useAuth.js'
import { useBalances } from './composables/useBalances.js'
import { useBookingCostCenters } from './composables/useBookingCostCenters.js'
import { useConfirm } from './composables/useConfirm.js'
import { useCostCenters } from './composables/useCostCenters.js'
import { useDimensions } from './composables/useDimensions.js'
import { useEinzugRequest } from './composables/useEinzugRequest.js'
import { useJournal } from './composables/useJournal.js'
import { NEW_DONOR, NEW_MEMBER, useMemberPage } from './composables/useMemberPage.js'
import { useOpenItems } from './composables/useOpenItems.js'
import { usePeriods } from './composables/usePeriods.js'
import { usePermissions } from './composables/usePermissions.js'
import { useRules } from './composables/useRules.js'
import { useSort } from './composables/useSort.js'
import { useSync } from './composables/useSync.js'
import { useTasks } from './composables/useTasks.js'
import { buildWhatsNewEntries, filterWhatsNewEntries, whatsNewBootAction } from './data/whatsNew.js'
import { accountLabel, accountOption } from './lib/accountLabel.js'
import { askableTransactions, canOfferRule } from './lib/aiSuggestions.js'
import { allocationError, allocationErrorDimension, bookingLines, carryingLines, defaultAllocation, firstAllocationError, firstRequiredGap, toPayload, withAllocations } from './lib/allocation.js'
import { needsAssignDialog } from './lib/assignFlow.js'
import { takeBootState } from './lib/bootState.js'
import { setClubCountry } from './lib/clubCountry.js'
import { setClubCurrency } from './lib/clubCurrency.js'
import { clubToday, setClubTimeZone } from './lib/clubTime.js'
import { dimensionIdFromQuery, keptDimensionId } from './lib/dimensionDisplay.js'
import { activeRequiredIds, allocationProblemText, requiredDimensionIdsOf, requiredProblemText } from './lib/dimensionInput.js'
import { amountClass, budgetDiffClass, errMsg, formatDate, formatDateTime, formatMoney, typeLabel } from './lib/format.js'
import { createHeaderCollapse } from './lib/headerCollapse.js'
import { parseDateParam } from './lib/journalDateFilter.js'
import { createLatestRequest } from './lib/latestRequest.js'
import { withPasswordConfirmation } from './lib/passwordGate.js'
import { matchProposalsForRows, proposalAllocations, proposalBookingForm, proposalSuggestion } from './lib/proposals.js'
import { linkFilesToBookings } from './lib/receiptBatch.js'
import { prefillFromProposal } from './lib/receiptPrefill.js'
import { bookingsContext, txContext } from './lib/receiptPreview.js'
import { reimbursementBookingPrefill } from './lib/reimbursements.js'
import { newUid } from './lib/rowKeys.js'
import { ruleSplitSuggestion } from './lib/ruleSplit.js'
import { settingsUrl } from './lib/settingsUrl.js'
import { splitBalanced, splitRemainder, splitSideOf } from './lib/split.js'
import { mergeSplitRows, mixedSignAccountIds } from './lib/splitMerge.js'

// Selten gebrauchte Reiter und Dialoge sind eigene Webpack-Chunks und werden erst
// beim ersten Anzeigen geladen (Sichtbarkeit steuern v-if / visitedTabs).
const ReportsTab = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-reportstab" */ './components/ReportsTab.vue'))
const InvoicesTab = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-invoicestab" */ './components/InvoicesTab.vue'))
const MembersTab = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-memberstab" */ './components/MembersTab.vue'))
const ContributionsTab = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-contributionstab" */ './components/ContributionsTab.vue'))
const MyAreaTab = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-myareatab" */ './components/MyAreaTab.vue'))
const SetupWizard = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-setupwizard" */ './components/SetupWizard.vue'))
const HelpModal = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-helpmodal" */ './components/HelpModal.vue'))
const WhatsNewDialog = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-whatsnewdialog" */ './components/WhatsNewDialog.vue'))
const ImportDialog = defineAsyncComponent(() => import(/* webpackChunkName: "vbh-importdialog" */ './components/ImportDialog.vue'))

// Abstand zwischen zwei Abgleichen mit dem Server. Die Frist, in der eine
// erkannte Änderung noch als *eigene* gilt, haengt daran (siehe checkRevision):
// war sie kuerzer als dieser Abstand, meldete die App die eigene Buchung als
// "von einer anderen Person geaendert" - je nachdem, wann der Abgleich fiel.
const SYNC_INTERVALL = 20000
// Beim Fensterfokus die Wächter-Ordner-Kacheln nur nachfragen, wenn der letzte
// Abruf so lange zurückliegt – jeder Abruf kostet einen Ordnerscan.
const INBOX_FOCUS_MIN_AGE = 60000
// Nur die zuletzt gestartete Abfrage der Belegzähler schreibt (siehe loadAttachmentCounts).
const startAttachmentCountsLoad = createLatestRequest()

// Belege: Grenzen aus AttachmentController (MAX_SIZE, ALLOWED_MIMES). Die
// Oberflaeche prueft sie schon bei der Auswahl - beim Anlegen einer Buchung
// laedt der Beleg erst nach dem Speichern hoch, ein Server-Nein kaeme also
// erst, wenn die Buchung bereits steht.
const BELEG_MAX_BYTES = 20 * 1024 * 1024
const BELEG_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf']

// Deep-Linking: Gegenstück zu den Routennamen in router.js - applyRoute()
// (methods) schlägt hier den Tab/die Unter-Ansicht zu route.name nach, statt
// route.path selbst zu zerlegen (das kann der Router-Matcher schon).
const ROUTE_META = {
	dashboard: { tab: 'dashboard' },
	bookings: { tab: 'bookings', bookingView: 'journal' },
	'bookings-unassigned': { tab: 'bookings', bookingView: 'unassigned' },
	'bookings-open-items': { tab: 'bookings', bookingView: 'openitems' },
	'bookings-rules': { tab: 'bookings', bookingView: 'rules' },
	'bookings-reimbursements': { tab: 'bookings', bookingView: 'reimbursements' },
	'bookings-donations': { tab: 'bookings', bookingView: 'donations' },
	invoices: { tab: 'invoices' },
	'invoices-detail': { tab: 'invoices', hasInvoiceId: true },
	accounts: { tab: 'accounts' },
	'accounts-new': { tab: 'accounts', accountNew: true },
	'accounts-detail': { tab: 'accounts', hasAccountId: true },
	'accounts-edit': { tab: 'accounts', hasAccountId: true, accountEdit: true },
	'accounts-reconcile': { tab: 'accounts', hasAccountId: true, accountReconcile: true },
	reports: { tab: 'reports', reportView: 'summary' },
	'reports-costcenters': { tab: 'reports', reportView: 'costcenters' },
	'reports-allocations': { tab: 'reports', reportView: 'allocations' },
	'reports-spheres': { tab: 'reports', reportView: 'spheres' },
	'reports-reserves': { tab: 'reports', reportView: 'reserves' },
	'reports-budget': { tab: 'reports', reportView: 'budget' },
	'reports-structure': { tab: 'reports', reportView: 'structure' },
	'reports-audit': { tab: 'reports', reportView: 'audit' },
	members: { tab: 'members', membersView: 'list' },
	'members-new': { tab: 'members', membersView: 'list', memberTarget: NEW_MEMBER },
	'members-donor-new': { tab: 'members', membersView: 'list', memberTarget: NEW_DONOR },
	'members-detail': { tab: 'members', membersView: 'list' },
	'members-anniversaries': { tab: 'members', membersView: 'anniversaries' },
	'members-statistics': { tab: 'members', membersView: 'statistics' },
	'contributions-batch': { tab: 'contributions', contribView: 'batch' },
	'contributions-groups': { tab: 'contributions', contribView: 'groups' },
	'contributions-donations': { tab: 'contributions', contribView: 'donations' },
	self: { tab: 'self', selfView: 'beitrag' },
	'self-reimbursements': { tab: 'self', selfView: 'auslagen' },
	'self-invoices': { tab: 'self', selfView: 'rechnungen' },
}

// Tabelle oder visuelle Ansicht des Gliederungsberichts, im Browser gemerkt
const STRUCTURED_VIEW_KEY = 'vbh.structuredReport.view'

function storedStructuredView() {
	try { return localStorage.getItem(STRUCTURED_VIEW_KEY) === 'visual' ? 'visual' : 'table' } catch { return 'table' }
}

/** Erkennungsmerkmal einer Datei, um dieselbe Auswahl nicht doppelt zu sammeln. */
const dateiSchluessel = (f) => `${f.name}|${f.size}|${f.lastModified}`

export default {
	name: 'App',
	components: {
		NcButton,
		NcDialog,
		NcIconSvgWrapper,
		NcLoadingIcon,
		ImportDialog,
		AccountDialog,
		BookingDialog,
		SplitAssignDialog,
		AttachmentFolderDialog,
		BudgetSnapshotModal,
		DashboardTab,
		AccountsTab,
		BookingsTab,
		ReportsTab,
		MembersTab,
		ContributionsTab,
		InvoicesTab,
		MyAreaTab,
		MobileNav,
		NewMenu,
		AccountPickerSheet,
		HelpModal,
		SetupWizard,
		TasksFlyout,
		WhatsNewDialog,
	},

	setup() {
		const auth = useAuth()
		const periods = usePeriods()
		const accounts = useAccounts()
		const balances = useBalances()
		const journal = useJournal()
		const aiSuggestions = useAiSuggestions()
		const permissions = usePermissions()
		const sync = useSync()
		const openItems = useOpenItems()
		const attachmentInbox = useAttachmentInbox()
		const costCenters = useCostCenters()
		const bookingCostCenters = useBookingCostCenters()
		const rulesC = useRules()
		const memberPage = useMemberPage()
		const einzugRequest = useEinzugRequest()
		const tasks = useTasks()
		return {
			loadOpenItems: openItems.loadOpenItems,
			loadCostCenters: costCenters.loadCostCenters,
			setBookingCostCentersEnabled: bookingCostCenters.setBookingCostCentersEnabled,
			costCentersEnabled: toRef(bookingCostCenters.state, 'enabled'),
			enforceRequiredDimensions: toRef(bookingCostCenters.state, 'enforceRequired'),
			costCentersKnown: toRef(bookingCostCenters.state, 'known'),
			bookingCostCentersById: bookingCostCenters.bookingCostCentersById,
			// Dimensionen (Issue #354): Vorgaben greifen nur in einer aktiven Dimension
			dimensionsById: useDimensions().dimensionsById,
			bookingDimensions: toRef(useDimensions().state, 'dimensions'),
			defaultDimension: useDimensions().defaultDimension,
			loadDimensions: useDimensions().loadDimensions,
			// Regeln: geteilter Zustand (useRules.js), seit dem Umzug der Pflege
			// nach RulesPanel.vue (Unterreiter „Regeln" von BookingsTab.vue) hier
			// nur noch fuer computeSuggestion()/createRuleFromTx() gebraucht.
			...toRefs(rulesC.state),
			loadRules: rulesC.loadRules,
			// Reiter „Beiträge" (ContributionsTab.vue): MembersList.vue/
			// EinzugPanel.vue laden ihre Daten selbst beim eigenen mounted().
			...toRefs(attachmentInbox.state),
			loadInboxSummary: attachmentInbox.loadInboxSummary,
			memberPage: memberPage.state,
			openMember: memberPage.openMember,
			closeMember: memberPage.closeMember,
			requestEinzugClaims: einzugRequest.requestClaims,
			// Aufgaben-Flyout (TasksFlyout.vue): hier nur fuer refreshAfterRemoteChange().
			loadTasks: tasks.loadTasks,
			...toRefs(auth.state),
			canRead: auth.canRead,
			canWrite: auth.canWrite,
			isAdmin: auth.isAdmin,
			// eigener Name, damit App.vue seine eigene loadMe()-Methode mit
			// Zusatzlogik (Tab-Umschalten, Revisor-Hinweis) behalten kann.
			authLoadMe: auth.loadMe,
			...toRefs(periods.state),
			selectedPeriod: periods.selectedPeriod,
			periodForDate: periods.periodForDate,
			isDateClosed: periods.isDateClosed,
			loadPeriods: periods.loadPeriods,
			...toRefs(accounts.state),
			accountsById: accounts.accountsById,
			accountsSorted: accounts.accountsSorted,
			childrenOf: accounts.childrenOf,
			// eigene Namen, da App.vue-eigene loadAccounts()/seedAccounts() noch
			// das lokale openingForm nachziehen bzw. eine Erfolgsmeldung zeigen.
			accountsLoad: accounts.loadAccounts,
			accountsSeedDefaults: accounts.seedDefaults,
			...toRefs(balances.state),
			loadBalances: balances.loadBalances,
			// eigener Name, damit App.vue seine eigene loadSphereReport()-Methode
			// mit Zusatzlogik (selectedSphereCode zurücksetzen) behalten kann.
			balancesLoadSphereReport: balances.loadSphereReport,
			...toRefs(journal.state),
			journalRows: journal.journalRows,
			unassignedCount: journal.unassignedCount,
			// eigener Name, da App.vue seine eigene loadJournal()-Methode mit
			// Zusatzlogik (Beleg-Zähler nachladen) behalten kann.
			journalLoad: journal.loadJournal,
			loadTransactions: journal.loadTransactions,
			// KI-Kontovorschläge (Issue #5)
			ai: aiSuggestions.state,
			loadAiSuggestions: aiSuggestions.loadAiSuggestions,
			...toRefs(permissions.state),
			loadPermissions: permissions.loadPermissions,
			...toRefs(sync.state),
			checkRemoteRevision: sync.checkRemoteRevision,
			// Rueckfrage und Sortierung: gemeinsamer Zustand statt
			// Funktions-Props durch den ganzen Komponentenbaum.
			...useConfirm(),
			...useSort(),
		}
	},

	data() {
		return {
			activeTab: 'dashboard',
			// Reiter, die schon einmal offen waren: ihre Sektion wird erst beim ersten
			// Besuch aufgebaut (und samt Ladern angestossen), danach nur noch ein-/ausgeblendet.
			visitedTabs: { dashboard: true },
			allTabs: [
				{ id: 'dashboard', label: this.t('Übersicht'), need: 'read', icon: mdiViewDashboardOutline },
				{ id: 'bookings', label: this.t('Buchungen'), need: 'read', icon: mdiSwapHorizontal },
				// Nur sichtbar, wenn das Rechnungsmodul in den Einstellungen eingeschaltet ist
				// (visibleTabs unten, Epic #168).
				{ id: 'invoices', label: this.t('Rechnungen'), need: 'read', icon: mdiFileDocumentOutline },
				{ id: 'accounts', label: this.t('Konten'), need: 'read', icon: mdiFileTreeOutline },
				{ id: 'reports', label: this.t('Berichte'), need: 'read', icon: mdiChartBar },
				// Mitglieder und Beiträge gibt es nur, wenn das Beitragsmodul genutzt
				// wird (visibleTabs unten). Mitglieder ab Buchhalter; Beiträge ab
				// Revisor, der darin nur den Einzug-Unterreiter lesend sieht
				// (Spec §3.9, siehe ContributionsTab.vue).
				{ id: 'members', label: this.t('Mitglieder'), need: 'write', icon: mdiAccountGroupOutline },
				{ id: 'contributions', label: this.t('Beiträge'), need: 'read', icon: mdiAccountCashOutline },
				// Self-Service (Spec §3.4): additiv neben dem Buchhaltungs-Tab bei
				// Personalunion, unabhaengig von der vbh-Rolle - siehe
				// myAreaAvailable/visibleTabs unten und MyAreaTab.vue.
				{ id: 'self', label: this.t('Mein Bereich'), need: 'self', icon: mdiCardAccountDetailsOutline },
			],

			bookingView: 'journal',
			// Kontofilter des Journals (BookingsTab); in der URL als account=<id>,
			// nur auf der Route bookings. Kategoriefilter stehen nicht in der URL.
			bookingFilterAccountId: null,
			// Kontofilter samt Unterkonten; in der URL als sub=1, nur zusammen mit account.
			bookingFilterSub: false,
			// Datumsfilter des Journals (JJJJ-MM-TT, beide Tage eingeschlossen); in
			// der URL als from=/to=, ebenfalls nur auf der Route bookings.
			bookingFilterFrom: null,
			bookingFilterTo: null,
			// "Mein Bereich": Unterreiter beitrag | auslagen | rechnungen (MyAreaTab)
			selfView: 'beitrag',
			// Auslage, deren Auszahlung gerade im Buchungsdialog gebucht wird (siehe saveBooking)
			reimbursementPayment: null,
			reimbursementsReloadKey: 0,
			/** Zuwendungsbestätigungen eingeschaltet: Unterreiter „Spenden“ (#10, Teil B). */
			donationsActive: false,
			reportView: 'summary',
			// Dimension des Berichts „Kostenstellen" (Issue #354); null = Standarddimension
			// (dann steht kein ?dimension= in der URL)
			allocationDimensionId: null,
			// Gliederungsbericht laedt selbst; hochzaehlen = neu laden (fremde Aenderungen)
			structuredRefreshKey: 0,
			// 'table' | 'visual'; in der URL als view=visual (Startwert: URL,
			// sonst localStorage)
			structuredView: storedStructuredView(),
			membersView: 'list',
			contribView: 'batch',
			budgetData: null,
			// Vergleich im Finanzplan (Issue #114): null = Periode davor (wählt
			// der Server), 0 = kein Vergleich, sonst die ID der Vergleichsperiode
			budgetCompare: null,
			budgetCompareBasis: 'actual',
			// „Ist aus“ (#381): null = Buchungen des Zeitraums, sonst die ID eines
			// Dimensionswerts (Ist über alle Buchungszeiträume, ohne Vergleich)
			budgetSource: null,
			budgetSnapshots: [],
			snapshotView: { open: false, data: null },
			busy: false,
			reportData: null,
			selectedCCCode: false,
			selectedSphereCode: false,
			renameName: '',
			ccExpanded: {},
			ccBookings: {},
			newAccount: { number: '', name: '', type: 'income', category: '', isBank: false, countInTotal: true, parentId: null, sphere: '' },
			accountEditId: null,
			// Kontoabstimmung (#159) statt des Kontoblatts in der Detailansicht.
			accountReconcile: false,
			openingForm: {},
			selectedAccountId: null,
			statement: null,
			statementIncludeChildren: true,
			showBooking: false,
			// Laeuft ein Speichern (inkl. Beleg-Upload danach), bleibt der Dialog
			// gesperrt: ein zweiter Klick auf "Buchen" wuerde sonst eine zweite
			// Buchung anlegen, weil bookingForm.id noch leer ist.
			bookingSaving: false,
			showAccount: false,
			bookingMode: 'simple',
			showImport: false,
			sectionFade: true,
			bookingForm: this.emptyBookingForm(),
			mdiAccountPlusOutline,
			mdiFileDocumentOutline,
			mdiPlus,
			mdiPrinter,
			mdiSwapHorizontal,
			bookingAttachments: [],
			attachmentCountMap: {},
			// Zählt jede Änderung an Belegen (Anhängen, Verknüpfen, Lösen). Die
			// Belegvorschläge laden daran nach – nicht an attachmentCountMap, die
			// jedes Nachladen des Journals neu anlegt.
			attachmentsRevision: 0,
			// Start des letzten inbox-summary-Abrufs, für die Mindestpause beim Fensterfokus.
			lastInboxAt: 0,
			// Belegvorschlag in der Buchungsliste angeklickt: Seitenleiste des Dialogs geht auf.
			bookingForceFolderPanel: false,
			// Belegvorbelegung: was „Buchung anlegen“ im Eingangskorb aus dem Beleg
			// ins Formular übernommen hat, samt Infozeile (lib/receiptPrefill.js).
			// Der Dialog markiert damit die erkannten Felder; null ohne Vorbelegung.
			bookingPrefill: null,
			// Buchungsvorschlag einer anderen App (#321), aus dem der offene
			// Buchungsdialog vorbelegt wurde: saveBooking() schickt seine id mit,
			// damit er beim Anlegen als gebucht gilt. Getrennt von bookingPrefill
			// (Beleg-Erkennung) - dessen „erkannt“-Marken gelten hier nicht.
			bookingProposal: null,
			// Datei, deren Buchungsvorschlag gerade geholt wird - Ladezustand am
			// Knopf und Sperre gegen einen zweiten Klick.
			creatingFromFileId: null,
			// Kollaboration: Poll-Timer (Änderungsstand selbst kommt aus useSync)
			syncTimer: null,
			// Mobil-Layout (≤ 640px): schaltet Bottom-Nav, Kartenlisten etc.
			isMobile: false,
			// Mobil: App-Kopf beim Herunterscrollen ausgeblendet (onMainScroll).
			headHidden: false,
			// Breites Fenster (≥ 1500px): Belegvorschau neben der Belegliste, darunter
			// steht sie anstelle der Liste (#231).
			isWide: true,
			// Kontoauswahl-Sheet (mobil): target = category|money|debit|credit|assign|splitline:<i>
			accountPicker: { open: false, target: null, title: '', tx: null },
			// Umsatz beim Zuordnen auf mehrere Gegenkonten aufteilen
			// single: Zuordnung auf ein Konto mit Pflicht-Dimension (Issue #429) -
			// derselbe Dialog mit genau einer Zeile über den ganzen Betrag.
			// proposalIds: Vorschläge anderer Apps (#321), für die der Chip stand;
			// sie gehen mit der Zuordnung an den Server, proposalVersions (Stand
			// je Vorschlag beim Klick) ebenso.
			splitAssign: { open: false, tx: null, parts: [], single: false, proposalIds: undefined, proposalVersions: undefined },
			singleAssignSaving: false,
			// Belege, die beim Anlegen gesammelt und nach dem Speichern hochgeladen
			// werden: File-Objekte aus dem Datei-Feld oder { kind: 'link', fileId,
			// name, size } aus dem Wächter-Ordner (siehe pendingLink())
			pendingFiles: [],
			// Art der Belegablage (SettingsController), 'watch' schaltet den
			// Wächter-Ordner-Dialog frei
			storageMode: 'appdata',
			// Wächter-Ordner-Dialog: pick = Auswahl für die offene Buchung,
			// sonst der Eingangskorb von der Übersicht aus. txId: die Auswahl
			// gilt einem Bankumsatz in „Zuzuordnen“ (Vormerkung, siehe
			// txPendingFiles).
			// txId: Auswahl für einen Bankumsatz; journalIds: für die im Journal
			// markierten Buchungen (openFolderPickerForBookings).
			folderDialog: { open: false, pick: false, txId: null, journalIds: null, context: null },
			// In „Zuzuordnen“ vorgemerkte Belege je Bankumsatz:
			// { [txId]: [{ fileId, name, size }] }. Reiner UI-Zustand – verknüpft
			// wird erst, wenn der Umsatz zugeordnet ist (linkTxPendingFiles()).
			txPendingFiles: {},
			// Zuletzt im Auswahl-Sheet gewählte Konten (localStorage, max. 5)
			recentAccountIds: [],
			// Änderungsprotokoll (Berichte → Protokoll)
			auditEntries: [],
			auditLoading: false,
			auditEnd: false,
			costCenterMode: 'group',
			// Betragsdarstellung in den Buchungslisten ('plain' | 'signed'), vom
			// Verwalter in den Nextcloud-Einstellungen gewählt, siehe lib/flow.js.
			amountDisplay: 'plain',
			clubName: '',
			// Erst true, wenn alle Daten geladen sind, die SetupChecklist fuer ihre
			// "erledigt"-Haekchen braucht - verhindert das Aufblitzen der Checkliste
			// mit noch leeren/veralteten Werten waehrend des initialen Ladens.
			setupReady: false,
			// membershipActive kommt vom Backend (Schalter in den Nextcloud-
			// Einstellungen ODER bereits vorhandene Mandate/Beitraege, siehe
			// SettingsController::index()) und entscheidet, ob der Reiter
			// „Beiträge" ueberhaupt erscheint.
			membershipActive: false,
			// Rechnungsmodul eingeschaltet (Einstellung invoice_module_active), Epic #168.
			invoicesActive: false,
			selectedInvoiceId: null,
			invoicesReloadKey: 0,
			invoiceRequest: { kind: null, n: 0 },
			invoiceEditing: false,
			// Hilfe-Modal (HelpModal.vue): Kapitel folgt standardmäßig dem aktiven Tab,
			// kann aber gezielt überschrieben werden (z. B. Links aus Leerzuständen).
			showHelp: false,
			helpForcedTopic: null,
			// Einmaliger Willkommenshinweis für die Rolle „Revisor" (localStorage, dauerhaft ausblendbar)
			revisorIntroDismissed: true,
			// Geführter Setup-Assistent (SetupWizard.vue) beim allerersten Verwalter-Login
			showSetupWizard: false,
			// "Was ist neu"-Splash (WhatsNewDialog.vue): einmalig nach einem Update,
			// oder jederzeit ungefiltert über den Hilfe-Link erneut aufrufbar.
			whatsNewShow: false,
			whatsNewUnfiltered: false,
			whatsNewCurrentVersion: '',
			whatsNewLastSeenVersion: '',
			// Beispieldaten (DemoDataService) aktiv – Banner mit Zurücksetzen-Hinweis
			demoActive: false,
			// Erste-Buchung-Tour (Feld-Hervorhebung im Einfach-Modus, Desktop, einmalig)
			bookingTour: { active: false, step: 0 },
			mdiHelpCircleOutline,
		}
	},

	computed: {
		memberPageOpen() {
			return this.activeTab === 'members' && this.membersView === 'list' && this.canWrite && this.memberPage.target !== null
		},

		/** Ein Formular füllt die Seite: der schwebende „+“-Knopf läge über dessen Speicherleiste. */
		editorOpen() { return this.memberPageOpen || (this.activeTab === 'invoices' && this.invoiceEditing) },

		/** Einträge des „+ Neu“-Menüs: was Rolle und eingeschaltete Module hergeben. */
		newMenuItems() {
			const items = [{ id: 'booking', label: this.t('Buchung'), icon: mdiSwapHorizontal }]
			if (this.membershipActive) { items.push({ id: 'member', label: this.t('Mitglied'), icon: mdiAccountPlusOutline }) }
			if (this.invoicesActive) { items.push({ id: 'invoice', label: this.t('Rechnung'), icon: mdiFileDocumentOutline }) }
			return items
		},

		watchMode() { return this.storageMode === 'watch' },

		// Was schon an der offenen Buchung hängt oder wartet, soll der
		// Ordner-Dialog nicht noch einmal anbieten.
		folderExcludeIds() {
			// Für einen Bankumsatz: alles, was schon irgendwo vorgemerkt ist –
			// derselbe Beleg soll nicht versehentlich an zwei Umsätzen landen.
			if (this.folderDialog.txId) {
				return Object.values(this.txPendingFiles).flat().map((f) => f.fileId)
			}
			// Für mehrere Buchungen ist derselbe Beleg an vielen gerade gewollt;
			// was schon an einer davon hängt, übergeht linkFolderFilesToBookings().
			if (this.folderDialog.journalIds) { return [] }
			return [
				...this.bookingAttachments.map((a) => a.fileId),
				...this.pendingFiles.map((f) => f.fileId),
			].filter(Boolean)
		},

		// canRead/canWrite/isAdmin/selectedPeriod/isDateClosed kommen aus setup()
		// (useAuth/usePeriods).

		/**
		 * Beschriftung des Zeitraum-Auswahlfelds. Sie nennt die Grenzen, weil
		 * die Bezeichnung sie seit Issue #8 nicht mehr verrät: „2025/26" sagt
		 * nicht, ob das Geschäftsjahr im Oktober oder im August beginnt.
		 */
		periodTitle() {
			const p = this.selectedPeriod
			if (!p) { return this.t('Geschäftsjahr wählen') }
			const range = this.formatDate(p.startDate) + ' – ' + this.formatDate(p.endDate)
			return p.closedAt
				? this.t('{range} · abgeschlossen (festgeschrieben)', { range })
				: range
		},

		// Bearbeiten-Dialog einer Buchung aus einem abgeschlossenen Jahr → nur ansehen
		bookingLocked() { return !!(this.bookingForm.id && this.isDateClosed(this.bookingForm.date)) },
		// exportBalancesUrl/exportReportUrl/exportBudgetUrl/exportMultiyearUrl/
		// kassenberichtUrl/attachmentsZipUrl sind jetzt Teil von ReportsTab.vue.
		// pruefleitfadenUrl bleibt hier (Revisor-Willkommenshinweis braucht sie
		// ausserhalb des Berichte-Tabs).
		pruefleitfadenUrl() { return api.pruefleitfadenUrl() },
		// Die Eintraege des "Was ist neu"-Splash. Bewusst hier statt im Dialog:
		// dieselbe Liste beantwortet die Frage "ueberhaupt etwas Neues?" (Gate
		// in loadWhatsNew) und "was steht drin?" (Anzeige). Zwei Aufrufe mit
		// denselben Eingaben koennten auseinanderlaufen, einer nicht.
		whatsNewEntries() {
			// Vor der Antwort von GET /whatsnew ist die laufende Version
			// unbekannt; ohne sie fiele die Obergrenze weg und vorbereitete
			// Eintraege kuenftiger Versionen stuenden im (noch verborgenen) DOM.
			if (!this.whatsNewCurrentVersion) { return [] }
			return filterWhatsNewEntries(
				buildWhatsNewEntries(),
				this.me && this.me.role,
				// Ueber den Hilfe-Link ungefiltert: alle Eintraege der Rolle,
				// unabhaengig vom zuletzt gesehenen Stand.
				this.whatsNewUnfiltered ? '' : this.whatsNewLastSeenVersion,
				this.whatsNewCurrentVersion,
			)
		},

		visibleTabs() {
			return this.allTabs.filter((t) => {
				// Eigenes Zusatzmodul: ohne genutzte Beitragsverwaltung keine
				// eigenen Reiter, siehe NAVIGATION-KONZEPT.md Abschnitt 4.
				if (['members', 'contributions'].includes(t.id) && !this.membershipActive) { return false }
				if (t.id === 'invoices' && !this.invoicesActive) { return false }
				// "Mein Bereich" folgt der Kontoverknuepfung, nicht der vbh-Rolle
				// (Spec §3.4) - unabhaengig von canRead/canWrite/isAdmin.
				if (t.need === 'self') { return this.myAreaAvailable }
				if (t.need === 'admin') { return this.isAdmin }
				if (t.need === 'write') { return this.canWrite }
				return this.canRead
			})
		},

		// Ob der Bereich "Mein Beitrag" ueberhaupt zustande kommt: Backend prueft
		// self_service_enabled UND Kontoverknuepfung gemeinsam (SelfServiceService),
		// hier nur die vorgerechnete Auskunft aus permission#me uebernehmen.
		selfServiceAvailable() {
			return !!(this.me && this.me.selfService && this.me.selfService.available)
		},

		// Auslagenerstattung (docs/specs/reimbursement-design.md): verknuepftes Mitglied,
		// Funktion an (oder eigene Antraege vorhanden) - siehe ReimbursementAccess.
		reimbursementAvailable() {
			return !!(this.me && this.me.reimbursement && this.me.reimbursement.available)
		},

		// Rechnungen einreichen (#498): vom Verwalter freigeschaltetes Konto - siehe InvoiceSubmissionAccess.
		invoiceSubmissionAvailable() {
			return !!(this.me && this.me.invoiceSubmission && this.me.invoiceSubmission.available)
		},

		// "Mein Bereich" gibt es, sobald einer der Inhalte (Beitrag, Auslagen, Rechnungen) verfuegbar ist.
		myAreaAvailable() {
			return this.selfServiceAvailable || this.reimbursementAvailable || this.invoiceSubmissionAvailable
		},

		// Hilfe-Kapitel, das zum gerade aktiven Tab passt (HelpModal-Default)
		helpTopic() {
			if (this.helpForcedTopic) { return this.helpForcedTopic }
			const map = { dashboard: 'setup', bookings: 'bookings', accounts: 'accounts', reports: 'reports', members: 'sepa', contributions: 'sepa' }
			return map[this.activeTab] || 'setup'
		},

		showRevisorIntro() {
			return !!(this.me && this.me.role === 'revisor' && !this.revisorIntroDismissed)
		},

		// unassignedCount kommt aus setup() (useJournal).
		// currentTransactions/txByJournalId/filteredJournalRows/journalNumberIssues/
		// journalCardGroups/bookingFilterAccountOption sind jetzt Teil von
		// BookingsTab.vue.
		recentJournal() {
			return this.sortedJournalRows.slice(0, 5)
		},

		// currentTree/filteredVisibleTree/visibleTree/statementRows sind jetzt
		// Teil von AccountsTab.vue.
		// accountsById/accountsSorted/childrenOf kommen aus setup() (useAccounts).
		// parentOptions/accountParentOptions/accountParentOption sind jetzt Teil
		// von AccountDialog.vue (eigenes setup() mit useAccounts()).
		accountUsageCounts() {
			const counts = {}
			for (const item of this.journalData) {
				for (const l of (item.lines || [])) {
					counts[l.accountId] = (counts[l.accountId] || 0) + 1
				}
			}
			return counts
		},

		accountOptionsList() {
			return buildAccountOptions(this.accountsSorted, this.accountUsageCounts, this.t)
		},

		// Optionen für den Einfach-Modus des Buchungsdialogs
		simpleCategoryOptions() {
			const type = this.bookingForm.kind === 'income' ? 'income' : 'expense'
			const counts = this.accountUsageCounts
			return this.accounts
				.filter((a) => a.active && a.type === type)
				.sort((a, b) => (counts[b.id] || 0) - (counts[a.id] || 0)
					|| String(a.number).localeCompare(String(b.number), 'de', { numeric: true }))
				.map((a) => accountOption(a))
		},

		moneyAccountOptions() {
			return this.accounts
				.filter((a) => a.active && (a.isBank || a.type === 'asset'))
				.sort((a, b) => (b.isBank ? 1 : 0) - (a.isBank ? 1 : 0)
					|| String(a.number).localeCompare(String(b.number), 'de', { numeric: true }))
				.map((a) => accountOption(a))
		},

		defaultMoneyAccountId() {
			// Nur echte Geldkonten automatisch vorauswählen – sonst könnte z.B. ein
			// Durchlaufkonto unbemerkt zum Standard-Geldkonto werden.
			const bank = this.accounts.find((a) => a.active && a.isBank)
			return bank ? bank.id : null
		},

		// bookingFormCategoryOption/MoneyOption/DebitOption/CreditOption und
		// bookingModeExpert sind jetzt Teil von BookingDialog.vue.
		// Kontoauswahl-Sheet (mobil): Optionen/Vorschlag/Auswahl je nach Ziel
		accountPickerOptions() {
			const t = this.accountPicker.target
			if (t === 'category') { return this.simpleCategoryOptions }
			if (t === 'money') { return this.moneyAccountOptions }
			// Zeile einer Aufteilung: im Buchungsdialog im Einfach-Modus dieselben
			// Kategorien wie sonst auch, sonst alle Konten (auch beim Zuordnen).
			if (t && t.startsWith('splitline:')) {
				return !this.splitAssign.open && this.bookingMode === 'simple'
					? this.simpleCategoryOptions
					: this.accountOptionsList
			}
			return this.accountOptionsList
		},

		accountPickerSuggestion() {
			const p = this.accountPicker
			return (p.target === 'assign' && p.tx && this.suggestionsById[p.tx.id]) || null
		},

		recentAccountOptions() {
			const out = []
			for (const id of this.recentAccountIds) {
				const a = this.accountsById[id]
				if (a && a.active) { out.push(accountOption(a)) }
			}
			return out
		},

		accountPickerCurrentId() {
			const t = this.accountPicker.target
			const f = this.bookingForm
			if (t === 'category') { return f.categoryId }
			if (t === 'money') { return f.moneyAccountId }
			if (t === 'debit') { return f.debitAccountId }
			if (t === 'credit') { return f.creditAccountId }
			if (t === 'assign' && this.accountPicker.tx) { return this.accountPicker.tx.contraAccountId }
			if (t && t.startsWith('splitline:')) {
				const i = Number(t.slice('splitline:'.length))
				const lines = this.splitAssign.open ? this.splitAssign.parts : f.splitLines
				return lines[i] ? lines[i].accountId : null
			}
			return null
		},

		// Frühere Zuordnungen je Zahlungspartner (für Vorschläge)
		assignmentHistory() {
			// Ohne Prototyp: der Schlüssel ist der Name eines Überweisungsabsenders, und ein
			// Absender namens „__proto__“ schriebe sonst in Object.prototype.
			const map = Object.create(null)
			for (const h of this.txContext.history) {
				const key = (h.counterparty || '').trim().toLowerCase()
				if (!key) { continue }
				if (!map[key]) { map[key] = {} }
				map[key][h.contraAccountId] = (map[key][h.contraAccountId] || 0) + h.count
			}
			return map
		},

		// Zuordnungs-Vorschlag je offener Bankbuchung: passende Buchungsvorschläge
		// anderer Apps (#321) zuerst, dann Regeln, dann Historie. Die Vorschläge
		// werden über alle offenen Zeilen zugleich entschieden: passt einer zu
		// mehreren Zeilen, bekommt keine davon den Chip.
		suggestionsById() {
			const out = {}
			const open = this.transactions.filter((tx) => tx.status !== 'assigned')
			const matches = matchProposalsForRows(open, this.proposals, this.accountsById)
			for (const tx of open) {
				const match = matches[tx.id]
				const s = match ? proposalSuggestion(match) : (this.computeSuggestion(tx) ?? this.aiSuggestion(tx))
				if (s) { out[tx.id] = s }
			}
			return out
		},

		/** Umsätze, zu denen der Knopf die KI fragt (Issue #5). */
		aiAskable() {
			return askableTransactions(this.transactions, this.suggestionsById, this.ai, this.isDateClosed)
		},

		// assignProgress ist jetzt Teil von BookingsTab.vue.
		// selectedAccount bleibt hier (wird auch von openNewAccount() gebraucht,
		// das ausserhalb von AccountsTab.vue liegt).
		selectedAccount() {
			return this.selectedAccountId ? this.accountsById[this.selectedAccountId] : null
		},

		// Geldbestand fuer die Kopfzeile: eine Zahl ueber alle Geldkonten, die
		// dafuer angehakt sind. Bis 0.30.0 stand hier nur das erste Geldkonto
		// nach Kontonummer - bei Kasse (1000) und Bankkonto (1200) also
		// ausgerechnet die Barkasse, waehrend das Bankkonto unsichtbar blieb
		// (Issue #31). Gerechnet wird im Backend (LedgerAggregator::cashTotal),
		// damit Dashboard und Auswertung dieselbe Zahl zeigen.
		cashTotal() {
			const total = this.balances && this.balances.bankTotal
			// Kein einziges mitzaehlendes Geldkonto: lieber gar kein Chip als
			// eine 0,00 EUR, die es so nicht gibt.
			if (!total || !total.count) { return null }
			const counted = (this.balances.bankReconciliation || []).filter((b) => b.countInTotal !== false)
			return {
				// Bei genau einem Konto ist sein Name die genauere Auskunft als
				// das Wort "Geldbestand" - fuer Vereine mit nur einem Geldkonto
				// sieht die Kopfzeile damit aus wie bisher.
				label: counted.length === 1 ? counted[0].name : this.t('Geldbestand'),
				balance: total.balance,
				// Die gesamte noch nicht zugeordnete Summe, nicht der Anteil
				// eines einzelnen Kontos.
				open: total.open,
				breakdown: counted,
				excluded: Math.max(0, (total.allCount || 0) - total.count),
				allBalance: total.allBalance,
			}
		},

		// Aufschluesselung je Konto: ohne sie waere die eine Zahl in der
		// Kopfzeile nicht nachvollziehbar - erst recht nicht, wenn ein Konto
		// bewusst fehlt. Eigene Eigenschaft, weil sie zweimal gebraucht wird:
		// im Tooltip fuer die Maus und als vorlesbarer Text im Chip.
		cashBreakdownLines() {
			const c = this.cashTotal
			if (!c) { return [] }
			const lines = c.breakdown.map((b) => `${b.number} ${b.name}: ${formatMoney(b.balance)}`)
			if (c.excluded > 0) {
				lines.push(this.n(
					'%n Geldkonto zählt hier nicht mit – alle zusammen: {amount}',
					'%n Geldkonten zählen hier nicht mit – alle zusammen: {amount}',
					c.excluded,
					{ amount: formatMoney(c.allBalance) },
				))
			}
			return lines
		},

		// Der Tooltip nennt zusaetzlich den offenen Betrag ausgeschrieben - im
		// Chip selbst steht dafuer nur die Kurzform "X offen".
		cashTotalTitle() {
			const c = this.cashTotal
			if (!c) { return '' }
			const lines = [...this.cashBreakdownLines]
			if (Math.abs(c.open) > 0.005) {
				lines.push(this.t('{amount} noch nicht zugeordnet', { amount: formatMoney(c.open) }))
			}
			return lines.join('\n')
		},

		// journalRows kommt aus setup() (useJournal).
		// visibleTree/statementRows sind jetzt Teil von AccountsTab.vue.
		selectedCC() {
			if (this.selectedCCCode === false || !this.reportData) { return null }
			return this.reportData.costCenters.find((c) => c.code === this.selectedCCCode) || null
		},

		// selectedSphere/accountDepth/balanceRows/sortedBalances sind jetzt Teil
		// von ReportsTab.vue.
		sortedJournalRows() { return this.applySort(this.journalRows, this.sort.journal) },

		// Deep-Linking: der aktuelle Zustand als benannte Route. Gegenstück ist
		// applyRoute() (methods), das über ROUTE_META denselben Weg rückwärts geht.
		vbhRouteLocation() {
			const query = {}
			// Immer dabei (nicht nur fuer Buchungen/Berichte): ohne den Zeitraum in
			// der URL waere eine verlinkte Buchung/ein Plan-Stand fuer alle, deren
			// Vorgabe-Zeitraum ("laufendes Jahr") ein anderer ist, nicht auffindbar.
			query.period = this.selectedPeriodId === null ? 'all' : this.selectedPeriodId
			if (this.showBooking) { query.booking = this.bookingForm.id || 'new' }

			if (this.activeTab === 'bookings') {
				const names = { unassigned: 'bookings-unassigned', openitems: 'bookings-open-items', rules: 'bookings-rules', reimbursements: 'bookings-reimbursements', donations: 'bookings-donations' }
				if (this.bookingView === 'journal' && this.bookingFilterAccountId !== null) {
					query.account = this.bookingFilterAccountId
					if (this.bookingFilterSub) { query.sub = 1 }
				}
				if (this.bookingView === 'journal' && this.bookingFilterFrom) { query.from = this.bookingFilterFrom }
				if (this.bookingView === 'journal' && this.bookingFilterTo) { query.to = this.bookingFilterTo }
				return { name: names[this.bookingView] || 'bookings', query }
			}
			if (this.activeTab === 'invoices') {
				return this.selectedInvoiceId
					? { name: 'invoices-detail', params: { invoiceId: this.selectedInvoiceId }, query }
					: { name: 'invoices', query }
			}
			if (this.activeTab === 'accounts') {
				if (this.showAccount) {
					return this.accountEditId
						? { name: 'accounts-edit', params: { accountId: this.accountEditId }, query }
						: { name: 'accounts-new', query }
				}
				return this.selectedAccountId
					? { name: this.accountReconcile ? 'accounts-reconcile' : 'accounts-detail', params: { accountId: this.selectedAccountId }, query }
					: { name: 'accounts', query }
			}
			if (this.activeTab === 'reports') {
				const names = { costcenters: 'reports-costcenters', allocations: 'reports-allocations', spheres: 'reports-spheres', reserves: 'reports-reserves', budget: 'reports-budget', structure: 'reports-structure', audit: 'reports-audit' }
				if (this.reportView === 'costcenters' && this.selectedCCCode !== false) { query.cc = this.selectedCCCode }
				if (this.reportView === 'spheres' && this.selectedSphereCode !== false) { query.sphere = this.selectedSphereCode }
				if (this.reportView === 'budget' && this.snapshotView.open && this.snapshotView.data) { query.snapshot = this.snapshotView.data.id }
				if (this.reportView === 'structure' && this.structuredView === 'visual') { query.view = 'visual' }
				if (this.reportView === 'allocations' && this.allocationDimensionId !== null) { query.dimension = this.allocationDimensionId }
				return { name: names[this.reportView] || 'reports', query }
			}
			if (this.activeTab === 'members') {
				if (this.memberPageOpen) {
					if (this.memberPage.target === NEW_MEMBER) { return { name: 'members-new', query } }
					if (this.memberPage.target === NEW_DONOR) { return { name: 'members-donor-new', query } }
					return { name: 'members-detail', params: { memberId: this.memberPage.target }, query }
				}
				const names = { anniversaries: 'members-anniversaries', statistics: 'members-statistics' }
				return { name: names[this.membersView] || 'members', query }
			}
			if (this.activeTab === 'contributions') {
				const names = { groups: 'contributions-groups', donations: 'contributions-donations' }
				return { name: names[this.contribView] || 'contributions-batch', query }
			}
			if (this.activeTab === 'self') {
				const names = { auslagen: 'self-reimbursements', rechnungen: 'self-invoices' }
				return { name: names[this.selfView] || 'self', query }
			}
			return { name: 'dashboard', query }
		},
	},

	watch: {
		/** Zahlung einer eingereichten Rechnung (#498): deren Kostenstelle auf das gewählte Konto vorbelegen. */
		'bookingForm.categoryId': function(accountId) {
			const costCenterId = this.reimbursementPayment?.costCenterId
			if (!costCenterId || !accountId || !this.costCentersEnabled || Object.keys(this.bookingForm.allocations).length) { return }
			const preset = defaultAllocation(costCenterId, this.bookingForm.amount, this.accountsById[accountId], this.bookingCostCentersById, this.dimensionsById)
			if (preset) { this.bookingForm.allocations = { [accountId]: preset } }
		},

		activeTab(tab) {
			this.showHead()
			if (!this.visitedTabs[tab]) { this.visitedTabs[tab] = true }
			this.loadTab(tab)
			// Einblend-Animation der Sektion neu starten
			this.sectionFade = false
			this.$nextTick(() => requestAnimationFrame(() => { this.sectionFade = true }))
		},

		// journalData-Watcher fuer den Monatschart-Redraw ist jetzt Teil von
		// DashboardTab.vue (eigener Watcher auf sein eigenes journalData).
		// bookingSearch-Reset bei bookingView-Wechsel ist jetzt Teil von
		// BookingsTab.vue (eigener Watcher auf sein bookingView-Prop).
		transactions() {
			this.pruneTxPendingFiles()
			// Nach jedem Nachladen: neue Antworten holen, und der Server räumt
			// Anfragen zu inzwischen zugeordneten Umsätzen weg. Ist die Funktion
			// aus, bleibt es bei der einen Abfrage je Seitenaufruf.
			if (this.canWrite && this.ai.active !== false) { this.loadAiSuggestions() }
		},

		// Wie auch immer der Ordner-Dialog zugeht (Abbrechen, Esc, daneben
		// geklickt): die wartende Mehrfachauswahl erfährt, dass nichts kam.
		'folderDialog.open': function(open) { if (!open) { this.settleFolderPick(false) } },

		// Wer die Mitglieder-Seite öffnet, von wo auch immer, landet dort.
		'memberPage.openings': function() {
			this.activeTab = 'members'
			this.membersView = 'list'
		},

		bookingView(v) {
			if (v === 'journal') { this.loadJournal() }
		},

		// Nur pushen, wenn die Route tatsaechlich abweicht - sonst loest applyRoute()
		// (URL -> Zustand) hier wieder einen push aus und schaukelt sich hoch. Vor
		// dem ersten applyRoute() (routeReady) gar nicht pushen: schon das simple
		// Setzen von selectedPeriodId in loadPeriods() waehrend des Ladens macht
		// vbhRouteLocation neu, das wuerde sonst mit den Vorgabewerten (Tab
		// "dashboard" etc.) die echte Deep-Link-URL ueberschreiben, bevor
		// applyRoute() sie lesen konnte.
		vbhRouteLocation(loc) {
			if (!this.$router || !this.routeReady) { return }
			const target = this.$router.resolve(loc).fullPath
			if (target !== this.$route.fullPath) { this.$router.push(loc) }
		},

		structuredView(v) {
			try { localStorage.setItem(STRUCTURED_VIEW_KEY, v) } catch { /* voll/gesperrt – dann eben ohne */ }
		},

		/**
		 * Die im Bericht „Kostenstellen" gewählte Dimension gibt es nach dem
		 * Neuladen nicht mehr (gelöscht): zurück zur Standarddimension, damit
		 * der Bericht nicht mit der alten ID scheitert; ?dimension= fällt
		 * dabei aus der URL (Issue #354).
		 *
		 * @param {Array} dimensions alle Dimensionen
		 */
		bookingDimensions(dimensions) {
			const kept = keptDimensionId(this.allocationDimensionId, dimensions)
			if (kept !== this.allocationDimensionId) { this.allocationDimensionId = kept }
		},

		reportView(v) {
			if (v === 'allocations' && this.leaveDisabledAllocationView()) { return }
			if (v === 'summary') { this.loadBalances() } else if (v === 'costcenters') { this.loadReport() } else if (v === 'spheres') { this.loadSphereReport() } else if (v === 'budget') { this.loadBudget() } else if (v === 'audit') { this.loadAudit() }
		},

		/**
		 * Vorbelegung des Geldkontos nachtragen, sobald die Konten da sind.
		 *
		 * openNewBooking() liest defaultMoneyAccountId in dem Moment, in dem der
		 * Dialog aufgeht – wer schneller klickt, als /api/accounts antwortet,
		 * bekam ein leeres Geldkonto und beim Buchen die Pflichtfeld-Meldung,
		 * ohne dass am Feld etwas darauf hingedeutet hätte. Der Fall ist real:
		 * die Oberfläche steht, bevor die erste Datenrunde durch ist.
		 *
		 * Nur bei einer neuen Buchung und nur, solange nichts gewählt ist – ein
		 * bewusst geleertes Feld bleibt leer, und eine bearbeitete Buchung
		 * behält ihr Konto.
		 */
		defaultMoneyAccountId(id) {
			if (!id || !this.showBooking) { return }
			if (this.bookingForm.id !== null || this.bookingForm.moneyAccountId) { return }
			this.bookingForm.moneyAccountId = id
		},

		async selectedPeriodId() {
			// Jahresbezogene Caches invalidieren
			this.ccBookings = {}
			this.ccExpanded = {}
			// Ein neuer Zeitraum vergleicht wieder mit dem Zeitraum davor
			this.budgetCompare = null
			this.budgetCompareBasis = 'actual'
			// … und nimmt das Ist wieder aus seinen eigenen Buchungen (#381)
			this.budgetSource = null
			this.busy = true
			try {
				const jobs = [this.loadBalances(), this.loadJournal(), this.loadSphereReport(), this.loadTransactions(this.selectedPeriodId)]
				const tab = this.activeTab
				if (tab === 'accounts') {
					jobs.push(this.loadAccounts())
					if (this.selectedAccountId) { jobs.push(this.loadStatement(this.selectedAccountId)) }
				} else if (tab === 'reports') {
					if (this.reportView === 'costcenters') { jobs.push(this.loadReport()) } else if (this.reportView === 'budget') { jobs.push(this.loadBudget()) } else if (this.reportView === 'structure') { this.structuredRefreshKey++ }
				}
				await Promise.all(jobs)
			} finally { this.busy = false }
		},
	},

	async mounted() {
		document.addEventListener('keydown', this.onGlobalKeydown)
		// Mobil-Layout reaktiv am selben Breakpoint wie das CSS (640px)
		this.vbhMql = window.matchMedia('(max-width: 640px)')
		this.isMobile = this.vbhMql.matches
		this.onMqChange = (e) => {
			this.isMobile = e.matches
			if (!e.matches) { this.showHead() }
		}
		if (this.vbhMql.addEventListener) { this.vbhMql.addEventListener('change', this.onMqChange) } else { this.vbhMql.addListener(this.onMqChange) }
		this.vbhWideMql = window.matchMedia('(min-width: 1500px)')
		this.isWide = this.vbhWideMql.matches
		this.onWideMqChange = (e) => { this.isWide = e.matches }
		if (this.vbhWideMql.addEventListener) { this.vbhWideMql.addEventListener('change', this.onWideMqChange) } else { this.vbhWideMql.addListener(this.onWideMqChange) }
		this.loadRecentAccounts()
		await this.loadMe()
		if (this.canRead) {
			const routerReady = this.$router.isReady()
			await this.loadPeriods()
			await Promise.all([
				this.loadAccounts(),
				this.loadBalances(),
				this.loadJournal(),
				this.loadTransactions(this.selectedPeriodId),
				this.loadRules(),
				this.loadSphereReport(),
				this.loadOpenItems(),
				this.loadCostCenters(),
				// storage/demo-Status betrifft alle Leseberechtigten (Demo-Banner);
				// hier mit im ersten Schwung, damit membershipActive schon steht,
				// wenn visibleTabs zum ersten Mal berechnet wird - sonst blitzt der
				// Beitraege-Reiter erst nachtraeglich in der Navigation auf.
				this.loadStorageSettings().then(() => this.refreshInbox()),
			])
			// Erst jetzt: applyRoute() loest ein Konto/eine Buchung ueber die eben
			// geladenen Listen auf (accountsById, journalRows, ...).
			await routerReady
			await this.applyRoute(this.$route)
			this.routeReady = true
			this.unwatchRoute = this.$router.afterEach((to) => this.applyRoute(to))
			this.syncUrlAfterBoot()
			if (this.isAdmin) {
				// nicht awaiten, damit die Route/UI nicht auf die Berechtigungen wartet -
				// aber die SetupChecklist (Punkt "Berechtigungen vergeben") erst zeigen,
				// wenn sie da sind, sonst blitzt sie kurz mit falschem Zustand auf.
				this.loadPermissions().then(() => { this.setupReady = true })
				// Setup-Assistent beim allerersten Login eines Verwalters (leerer Verein, noch nicht gesehen)
				if (this.accounts.length === 0 && !this.setupWizardSeen()) { this.showSetupWizard = true }
			}
			// "Was ist neu" erst NACH dem Setup-Assistenten prüfen (this.showSetupWizard
			// steht an dieser Stelle bereits synchron fest) - beide Modals dürfen sich
			// nie überschneiden, der Setup-Assistent hat für echte Erstläufer Vorrang.
			await this.loadWhatsNew()
			// Kollaboration: Änderungen anderer Personen per Polling mitbekommen
			this.checkRevision(true)
			this.syncTimer = setInterval(() => this.checkRevision(), SYNC_INTERVALL)
			window.addEventListener('focus', this.onWindowFocus)
		}
	},

	beforeUnmount() {
		document.removeEventListener('keydown', this.onGlobalKeydown)
		if (this.vbhMql) {
			if (this.vbhMql.removeEventListener) { this.vbhMql.removeEventListener('change', this.onMqChange) } else { this.vbhMql.removeListener(this.onMqChange) }
		}
		if (this.vbhWideMql) {
			if (this.vbhWideMql.removeEventListener) { this.vbhWideMql.removeEventListener('change', this.onWideMqChange) } else { this.vbhWideMql.removeListener(this.onWideMqChange) }
		}
		if (this.syncTimer) { clearInterval(this.syncTimer) }
		window.removeEventListener('focus', this.onWindowFocus)
		if (this.unwatchRoute) { this.unwatchRoute() }
	},

	methods: {
		// --- Mobil: App-Kopf beim Scrollen ein- und ausblenden ---
		// Die Entscheidung trifft lib/headerCollapse.js; hier nur die Anbindung an
		// die Scrollbereiche der Reiter und die kurze Sperre waehrend der
		// Animation: in der Zeit verschiebt der Browser den Scrollstand womoeglich
		// selbst (der Bereich wird groesser), das ist keine Nutzerbewegung.
		onMainScroll(e) {
			if (!this.isMobile) { return }
			const el = e.target
			if (!(el instanceof Element)) { return }
			// Waagerecht scrollende Leisten (Unterreiter, breite Tabellen) zählen nicht.
			if (el.scrollHeight <= el.clientHeight + 1) { return }
			if (!this.headCollapse) { this.headCollapse = createHeaderCollapse() }
			if (el !== this.headScrollEl) {
				// Anderer Scrollbereich (Unterreiter, Konto-Detail …): neu anfangen.
				this.headScrollEl = el
				this.headCollapse.reset()
				this.headHidden = false
			}
			if (Date.now() < this.headLockUntil) {
				this.headCollapse.sync(el.scrollTop)
				return
			}
			const hidden = this.headCollapse.update({
				scrollTop: el.scrollTop,
				scrollHeight: el.scrollHeight,
				clientHeight: el.clientHeight,
				// scrollHeight statt offsetHeight: eingeklappt ist der Kopf 0 hoch,
				// sein Inhalt aber nicht.
				headerHeight: this.$refs.topInner?.scrollHeight ?? 0,
			})
			if (hidden !== this.headHidden) {
				this.headHidden = hidden
				this.headLockUntil = Date.now() + 300
			}
		},

		showHead() {
			this.headHidden = false
			this.headScrollEl = null
			this.headCollapse?.reset()
		},

		// --- Tastaturkürzel: N = neue Buchung, / = Suche fokussieren ---
		onGlobalKeydown(e) {
			if (e.ctrlKey || e.metaKey || e.altKey) { return }
			const tag = (e.target.tagName || '').toLowerCase()
			if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) { return }
			if (this.showBooking || this.showAccount || this.showImport || this.confirm.open) { return }
			if ((e.key === 'n' || e.key === 'N') && this.canWrite) {
				e.preventDefault()
				this.openNewBooking()
			} else if (e.key === '/' && this.canRead) {
				// Ohne canRead (z. B. nur Self-Service) gibt es weder Buchungen
				// noch eine Suche, die dieses Kürzel fokussieren könnte.
				e.preventDefault()
				if (this.activeTab === 'accounts') {
					this.$el.querySelector('.vbh-treesearch input')?.focus()
				} else {
					this.activeTab = 'bookings'
					this.$nextTick(() => this.$el.querySelector('.vbh-filterbar input[type=search]')?.focus())
				}
			}
		},

		async loadTab(tab) {
			const jobs = []
			if (tab === 'bookings' && this.bookingView === 'journal') { jobs.push(this.loadJournal()) } else if (tab === 'accounts') { jobs.push(this.loadAccounts(), this.loadBalances()) } else if (tab === 'reports') {
				if (this.reportView === 'summary') { jobs.push(this.loadBalances()) } else if (this.reportView === 'costcenters') { jobs.push(this.loadReport()) } else if (this.reportView === 'spheres') { jobs.push(this.loadSphereReport()) } else if (this.reportView === 'budget') { jobs.push(this.loadBudget()) } else if (this.reportView === 'audit') { jobs.push(this.loadAudit()) }
			}
			if (!jobs.length) { return }
			this.busy = true
			try { await Promise.all(jobs) } finally { this.busy = false }
		},

		/**
		 * URL -> Zustand, bei jeder Navigation (Deep-Link, Reload, Vor/Zurück).
		 * Jeder Zweig prüft zuerst, ob der Zustand nicht schon passt - sonst löste
		 * ein Klick (der selbst schon push() aufruft) über afterEach() denselben
		 * Ladevorgang ein zweites Mal aus.
		 *
		 * @param {object} route aktuelle vue-router-Route
		 */
		async applyRoute(route) {
			const query = route.query || {}
			const meta = ROUTE_META[route.name] || ROUTE_META.dashboard
			const tab = meta.tab
			const accountId = meta.hasAccountId ? Number(route.params.accountId) : null

			if (!this.visibleTabs.some((t) => t.id === tab)) {
				if (tab !== 'dashboard') { this.replaceKeepingPeriod('/') }
				return
			}

			// Zuerst der Zeitraum: journalRows/reportData/budgetSnapshots sind alle
			// darauf skaliert - eine verlinkte Buchung waere sonst nur zufällig
			// sichtbar, wenn der Vorgabe-Zeitraum ("laufendes Jahr") zufällig passt.
			if (query.period !== undefined) {
				const wantedPeriod = query.period === 'all' ? null : Number(query.period)
				const known = wantedPeriod === null || this.periods.some((p) => p.id === wantedPeriod)
				if (known && this.selectedPeriodId !== wantedPeriod) {
					this.selectedPeriodId = wantedPeriod
					// Das Setzen oben lässt den bestehenden selectedPeriodId-Watcher
					// (siehe watch weiter oben) eigenständig nachladen - nextTick()
					// abwarten, damit der zuerst startet: useJournal.loadJournal() wirft
					// überholte Antworten reihenfolgebasiert weg (journalSeq), unser
					// eigener Aufruf muss also der zuletzt gestartete sein, sonst könnte
					// gleich die Buchungssuche noch mit dem alten Zeitraum laufen.
					await this.$nextTick()
					await this.loadJournal()
				}
			}

			// Waehrend des allerersten Ladens (routeReady noch false) kann ein Klick
			// - von einer Nutzerin oder einem Test - schon einen anderen Tab gewaehlt
			// haben, bevor die Start-URL hier ausgewertet wird. Ohne echten Deep-Link
			// (tab === 'dashboard', die Vorgabe der blanken App-URL) gewinnt diese
			// bewusste Wahl - der verspaetete Erstabgleich darf sie nicht mehr
			// stillschweigend rueckgaengig machen.
			const schonWeitergeklicktVorErstemAbgleich = !this.routeReady && tab === 'dashboard' && this.activeTab !== 'dashboard'
			if (this.activeTab !== tab && !schonWeitergeklicktVorErstemAbgleich) { this.activeTab = tab }
			if (tab === 'bookings' && this.bookingView !== meta.bookingView) { this.bookingView = meta.bookingView }
			if (tab === 'bookings' && meta.bookingView === 'journal') {
				this.applyAccountQuery(route)
				this.applyDateQuery(route)
			}
			if (tab === 'reports' && this.reportView !== meta.reportView) { this.reportView = meta.reportView }
			if (tab === 'contributions' && this.contribView !== meta.contribView) { this.contribView = meta.contribView }
			if (tab === 'members' && this.membersView !== meta.membersView) { this.membersView = meta.membersView }
			if (tab === 'members' && meta.membersView === 'list') {
				const target = meta.memberTarget ?? (route.params.memberId ? Number(route.params.memberId) : null)
				if (this.memberPage.target !== target && !await (target === null ? this.closeMember() : this.openMember(target))) {
					// Zurück im Browser, aber die Eingaben sollen bleiben: die Adresse wieder auf die offene Seite stellen.
					this.$router.push(this.vbhRouteLocation)
					return
				}
			}
			if (tab === 'self' && this.selfView !== meta.selfView) { this.selfView = meta.selfView }

			if (tab === 'invoices') {
				const invoiceId = meta.hasInvoiceId ? Number(route.params.invoiceId) : null
				if (this.selectedInvoiceId !== invoiceId) { this.selectedInvoiceId = invoiceId }
			}

			if (tab === 'accounts') {
				if (meta.accountNew) {
					if (!this.showAccount || this.accountEditId !== null) { this.openNewAccount() }
				} else if (accountId) {
					const node = this.accountsById[accountId]
					if (!node) { this.replaceKeepingPeriod('/accounts'); return }
					if (meta.accountEdit) {
						if (!this.showAccount || this.accountEditId !== accountId) { this.openEditAccount(node) }
					} else if (this.selectedAccountId !== accountId) {
						await this.selectAccount(node)
					}
					// Nur Geldkonten lassen sich abstimmen; sonst bleibt es beim Kontoblatt.
					this.accountReconcile = !!meta.accountReconcile && !!node.isBank
				} else if (this.selectedAccountId !== null) {
					this.closeAccountDetail()
				}
			}

			if (tab === 'reports') {
				if (meta.reportView === 'costcenters' && query.cc !== undefined) {
					if (!this.reportData) { await this.loadReport() }
					const cc = this.reportData && this.reportData.costCenters.find((c) => String(c.code) === String(query.cc))
					if (cc && this.selectedCCCode !== cc.code) { this.selectCC(cc) }
				}
				if (meta.reportView === 'spheres' && query.sphere !== undefined) {
					if (!this.sphereData) { await this.loadSphereReport() }
					const s = this.sphereData && this.sphereData.spheres.find((sp) => String(sp.code) === String(query.sphere))
					if (s && this.selectedSphereCode !== s.code) { this.selectSphere(s) }
				}
				if (meta.reportView === 'allocations') { await this.applyDimensionQuery(route) }
				if (meta.reportView === 'budget' && query.snapshot) {
					const snapId = Number(query.snapshot)
					if (!(this.snapshotView.open && this.snapshotView.data && this.snapshotView.data.id === snapId)) {
						if (!this.budgetSnapshots.length) { await this.loadBudget() }
						const snap = this.budgetSnapshots.find((s) => s.id === snapId)
						if (snap) { await this.openSnapshot(snap) }
					}
				} else if (this.snapshotView.open && !query.snapshot) {
					this.closeSnapshot()
				}
				// Ohne view in der Start-URL gilt die gemerkte Wahl; danach (Zurück,
				// Vor, Links) steht eine URL ohne view für die Tabelle.
				if (meta.reportView === 'structure' && (this.routeReady || query.view !== undefined)) {
					const view = query.view === 'visual' ? 'visual' : 'table'
					if (this.structuredView !== view) { this.structuredView = view }
				}
			}

			if (query.booking) {
				if (query.booking === 'new') {
					if (!this.showBooking || this.bookingForm.id) { this.openNewBooking() }
				} else {
					const id = Number(query.booking)
					if (!(this.showBooking && this.bookingForm.id === id)) {
						const row = this.journalRows.find((j) => j.id === id)
						if (row) { this.editBooking(row) } else { this.replaceKeepingPeriod(route.path) }
					}
				}
			} else if (this.showBooking && this.routeReady) {
				// Nur nach dem ersten Abgleich: wer den Dialog geoeffnet hat, bevor die
				// Start-URL ausgewertet war (Klick waehrend des Ladens), behaelt ihn -
				// syncUrlAfterBoot() zieht die URL danach nach. Ein Vor/Zurueck ohne
				// ?booking= schliesst ihn weiterhin.
				this.closeBooking()
			}
		},

		/**
		 * Zieht die URL nach, wenn sich der Zustand schon vor dem ersten Abgleich
		 * geaendert hat.
		 *
		 * Waehrend des Ladens (routeReady noch false) pusht der Watcher auf
		 * vbhRouteLocation bewusst nicht - sonst ueberschriebe der Vorgabezustand
		 * die Deep-Link-URL. Klickt jemand in dieser Zeit schon einen Reiter an oder
		 * oeffnet den Buchungsdialog, bleibt die URL deshalb auf der Startseite, und
		 * das Zurueck des Browsers, ein Reload oder ein geteilter Link passten nicht
		 * zur Ansicht. Verglichen werden nur Pfad (= Reiter/Ansicht), ?booking= und
		 * ?view= (die Wahl des Gliederungsberichts kann allein aus localStorage
		 * kommen); der Zeitraum und andere Parameter hat der Erstabgleich schon
		 * aufgeloest. Fehlt nur ?view=, wird die URL ersetzt statt gepusht - sonst
		 * fuehrte Zurueck auf dieselbe Seite ohne view, also in die Tabelle.
		 */
		syncUrlAfterBoot() {
			const target = this.$router.resolve(this.vbhRouteLocation)
			const current = this.$route
			const param = (r, key) => String((r.query && r.query[key]) || '')
			if (target.path !== current.path || param(target, 'booking') !== param(current, 'booking')) {
				this.$router.push(this.vbhRouteLocation)
			} else if (param(target, 'view') !== param(current, 'view')) {
				this.$router.replace(this.vbhRouteLocation)
			}
		},

		/**
		 * Dimension des Berichts „Kostenstellen" aus ?dimension= (Issue #354).
		 * Ohne den Parameter gilt die Standarddimension. Eine unbekannte oder
		 * keine Zahl und die Standarddimension selbst gelten ebenfalls als
		 * Standarddimension und verschwinden aus der URL – per replace, ohne
		 * eigenen Verlaufseintrag.
		 *
		 * @param {object} route aktuelle vue-router-Route
		 */
		async applyDimensionQuery(route) {
			const raw = route.query.dimension
			if (raw === undefined) {
				this.allocationDimensionId = null
				return
			}
			// Beim Deep-Link kann die Liste noch unterwegs sein.
			if (!this.bookingDimensions.length && this.costCentersEnabled) { await this.loadDimensions() }
			this.allocationDimensionId = dimensionIdFromQuery(raw, this.bookingDimensions)
			if (this.allocationDimensionId === null) {
				const query = { ...route.query }
				delete query.dimension
				this.$router.replace({ name: route.name, query })
			}
		},

		/**
		 * Kontofilter des Journals aus ?account= (nur Route bookings). Ein
		 * unbekanntes Konto oder ein Wert, der keine Zahl ist, gilt nicht und
		 * verschwindet aus der URL - per replace, ohne eigenen Verlaufseintrag.
		 *
		 * @param {object} route aktuelle vue-router-Route
		 */
		applyAccountQuery(route) {
			const raw = route.query.account
			const id = raw !== undefined && /^\d+$/.test(String(raw)) ? Number(raw) : null
			if (id !== null && this.accountsById[id]) {
				this.bookingFilterAccountId = id
				// sub=1 = samt Unterkonten; jeder andere Wert gilt nicht.
				this.bookingFilterSub = String(route.query.sub ?? '') === '1'
				if (route.query.sub === undefined || this.bookingFilterSub) { return }
			} else {
				this.bookingFilterAccountId = null
				this.bookingFilterSub = false
				if (raw === undefined && route.query.sub === undefined) { return }
			}
			// Was nicht gilt, verschwindet aus der URL: ein unbekanntes Konto und
			// ein sub ohne Konto oder mit anderem Wert.
			const query = { ...route.query }
			if (this.bookingFilterAccountId === null) { delete query.account }
			delete query.sub
			this.$router.replace({ name: route.name, query })
		},

		/**
		 * Datumsfilter des Journals aus ?from= und ?to= (nur Route bookings).
		 * Was kein Kalenderdatum JJJJ-MM-TT ist, gilt nicht und verschwindet aus
		 * der URL - per replace, ohne eigenen Verlaufseintrag.
		 *
		 * @param {object} route aktuelle vue-router-Route
		 */
		applyDateQuery(route) {
			const from = parseDateParam(route.query.from)
			const to = parseDateParam(route.query.to)
			this.bookingFilterFrom = from
			this.bookingFilterTo = to
			const query = { ...route.query }
			if (query.from !== undefined && from === null) { delete query.from }
			if (query.to !== undefined && to === null) { delete query.to }
			if (Object.keys(query).length !== Object.keys(route.query).length) {
				this.$router.replace({ name: route.name, query })
			}
		},

		/**
		 * Sprung aus dem Gliederungsbericht (visuelle Ansicht): Buchungsliste der
		 * Periode, die der Bericht zeigt, auf das Konto gefiltert. Bei „alle
		 * Perioden“ rechnet der Bericht mit der laufenden Periode – die Liste
		 * nimmt dann dieselbe statt aller Jahre. Rechnet der Bericht mit einem
		 * Monat als Stand, endet die Liste am letzten Tag dieses Monats (`until`)
		 * und summiert sich damit zum angeklickten Ist; bei „Aktuell“ bleibt sie
		 * ohne Datumsfilter. push statt replace - Zurück führt in den Bericht.
		 *
		 * Ein Oberkonto rechnet der Bericht samt Unterkonten – die Liste dann
		 * ebenso (`includeSub`, Issue #326).
		 *
		 * @param {{ accountId: number, periodId: number|null, until?: string|null, includeSub?: boolean }} target Konto der angeklickten Zeile, Periode und Stand des Berichts
		 */
		openAccountBookings({ accountId, periodId, until = null, includeSub = false }) {
			const period = periodId ?? this.selectedPeriodId ?? 'all'
			this.$router.push({ name: 'bookings', query: { period, account: accountId, ...(includeSub ? { sub: 1 } : {}), ...(until ? { to: until } : {}) } })
		},

		/** Ersetzt die Route, behält aber den gewählten Zeitraum (?period=) bei. */
		replaceKeepingPeriod(path) {
			const period = this.$route.query.period
			this.$router.replace({ path, query: period !== undefined ? { period } : {} })
		},

		/**
		 * Sprung aus dem Aufgaben-Flyout (TasksFlyout.vue): je nach Ziel auf die
		 * Mitgliederliste (mit geöffneter Akte) oder in Beiträge → Einzug.
		 *
		 * @param {{ kind: 'member'|'members'|'batch', memberId?: number, section?: string }} target Ziel laut lib/tasks.js::taskTarget()
		 */
		onTaskNavigate(target) {
			if (target.kind === 'member') { this.openMember(target.memberId, target.section); return }
			if (target.kind === 'batch') { this.showContributions('batch'); return }
			this.activeTab = 'members'
			this.membersView = 'list'
		},

		/**
		 * In den Reiter „Beiträge“ wechseln.
		 *
		 * @param {'batch'|'groups'|'donations'} view Unterreiter
		 */
		showContributions(view) {
			this.activeTab = 'contributions'
			this.contribView = view
		},

		/** Von der Mitglieder-Seite zu den Forderungen; mit ungespeicherten Eingaben bleibt sie im Hintergrund stehen. */
		showMemberClaims() {
			if (!this.memberPage.dirty) { this.closeMember() }
			this.showContributions('batch')
		},

		goToUnassigned() {
			this.activeTab = 'bookings'
			this.bookingView = 'unassigned'
		},

		goToOpenItems() {
			this.activeTab = 'bookings'
			this.bookingView = 'openitems'
		},

		goToReimbursements() {
			this.activeTab = 'bookings'
			this.bookingView = 'reimbursements'
		},

		/**
		 * Sprung aus Buchungen → Offene Posten (BookingsTab.vue) von einer Forderung
		 * des Beitragsmoduls in den Einzug-Unterreiter, Segment „Forderungen“, auf
		 * die Forderungen ihres Mitglieds eingegrenzt (Issue #121): dort werden sie
		 * bearbeitet, die generische Sicht zeigt sie nur.
		 *
		 * @param {number|null} memberId Mitglied der Forderung
		 */
		goToClaims(memberId) {
			this.requestEinzugClaims(memberId)
			this.showContributions('batch')
		},

		/**
		 * Offene Posten → Reiter „Rechnungen“, Detailansicht der Rechnung: dort
		 * laufen Zahlung und Storno eines Rechnungspostens (Issue #396).
		 *
		 * @param {number} invoiceId Rechnung des Postens
		 */
		goToInvoice(invoiceId) {
			this.selectedInvoiceId = invoiceId
			this.activeTab = 'invoices'
		},

		// --- Kollaboration: Änderungen anderer Browser erkennen -------------
		onWindowFocus() {
			this.checkRevision()
			// Eine neu abgelegte Datei im Wächter-Ordner ändert den Änderungsstand
			// nicht – die Kachel soll trotzdem stimmen, wenn man zurückkommt. Der
			// Fokus wechselt aber oft (Dateidialog, Viewer, anderer Tab): höchstens
			// einmal je INBOX_FOCUS_MIN_AGE nachfragen, wie die Aufgaben in useTasks.
			if (Date.now() - this.lastInboxAt >= INBOX_FOCUS_MIN_AGE) { this.refreshInbox() }
		},

		async checkRevision(init = false) {
			if (!this.canRead) { return }
			if (!init && document.hidden) { return }
			const result = await this.checkRemoteRevision(init, this.busy)
			if (result !== 'changed') { return }
			// Eigene Schreibaktion? Dann still aktualisieren (die Handler haben schon
			// nachgeladen, aber eine zeitgleiche Fremdänderung darf nicht verloren
			// gehen). Nicht über eine feste Frist: der Abgleich läuft nur alle
			// SYNC_INTERVALL, und solange die App mit dem eigenen Schreiben beschäftigt
			// ist, verschiebt er sich weiter. Eine 15-Sekunden-Frist meldete deshalb den
			// eigenen Import als „von einer anderen Person geändert". Maßstab ist
			// stattdessen der Zeitpunkt, zu dem der eigene Stand zuletzt nachweislich
			// mit dem Server übereinstimmte: alles danach Geschriebene kann die
			// Abweichung erklären.
			const ownWrite = api.lastWriteAt() > 0 && api.lastWriteAt() >= this.syncChangedSince
			await this.refreshAfterRemoteChange()
			if (!ownWrite) { showInfo(this.t('Die Buchhaltung wurde von einer anderen Person geändert – Ansicht aktualisiert.')) }
		},

		async refreshAfterRemoteChange() {
			this.ccBookings = {}
			this.ccExpanded = {}
			// Zuerst die Zeiträume, und zwar allein: hat jemand anderes die
			// Geschäftsjahr-Regel umgestellt oder einen Import mit Zurücksetzen
			// gefahren, gibt es die gewählte Perioden-ID nicht mehr. loadPeriods()
			// korrigiert die Auswahl; liefen die übrigen Abfragen parallel dazu,
			// trügen sie noch die tote ID und meldeten reihenweise 404 – so wie
			// es mounted() aus demselben Grund schon macht.
			await this.loadPeriods()
			const jobs = [this.loadAccounts(), this.loadBalances(), this.loadJournal(), this.loadTransactions(this.selectedPeriodId), this.loadSphereReport(), this.loadOpenItems(), this.loadCostCenters()]
			this.refreshInbox()
			if (this.activeTab === 'accounts' && this.selectedAccountId) { jobs.push(this.loadStatement(this.selectedAccountId)) }
			if (this.activeTab === 'reports') {
				if (this.reportView === 'costcenters') { jobs.push(this.loadReport()) } else if (this.reportView === 'budget') { jobs.push(this.loadBudget()) } else if (this.reportView === 'structure') { this.structuredRefreshKey++ }
			}
			try { await Promise.all(jobs) } catch { /* nächster Poll versucht es erneut */ }
			// Aufgaben-Flyout (useTasks): eine Änderung anderer Personen kann Aufgaben lösen oder
			// schaffen. Das Ereignis ersetzt den früheren Fokus-Listener; useTasks hört darauf.
			window.dispatchEvent(new CustomEvent('vbh:remote-change'))
		},

		settingsUrl(section = null) { return settingsUrl(this.me, section) },

		// GET /api/settings ist ab Revisor erlaubt; App.vue braucht davon nur
		// noch, was ausserhalb der (jetzt in Nextcloud-Einstellungen
		// ausgelagerten) Einstellungsseite gebraucht wird: den Kostenstellen-
		// Modus (ReportsTab, AccountDialog), die Betragsdarstellung (DashboardTab,
		// BookingsTab), den Vereinsnamen (SetupChecklist) sowie
		// demoActive/membershipActive.
		async loadStorageSettings() {
			try {
				// Beim Start bringt die Seite die Einstellungen mit (Initial State, Issue #264).
				const data = takeBootState('settings') ?? (await api.getSettings()).data
				this.costCenterMode = data.cost_center_mode || 'group'
				this.amountDisplay = data.amount_display === 'signed' ? 'signed' : 'plain'
				this.storageMode = data.storage_mode || 'appdata'
				this.clubName = data.club_name || ''
				setClubTimeZone(data.club_time_zone)
				setClubCurrency(data.club_currency)
				setClubCountry(data.club_country)
				this.demoActive = !!data.demo_active
				this.membershipActive = !!data.membership_active
				this.invoicesActive = !!data.invoice_module_active
				this.donationsActive = !!data.donation_receipts_enabled
				// Kostenstellen an der Buchungszeile (Issue #7): standardmaessig aus;
				// ausgeschaltet gibt es den Bericht nicht, ein Deep-Link dorthin
				// faellt auf die Auswertung zurueck.
				this.setBookingCostCentersEnabled(!!data.cost_centers_enabled, !!data.cost_centers_enforce_required)
				this.leaveDisabledAllocationView()
			} catch { /* ignorieren */ }
		},

		// Schreibt nur den Kostenstellen-Modus - die uebrigen elf Felder
		// gehoeren seit dem Umzug in die Nextcloud-Einstellungen nicht mehr zu
		// App.vue, siehe SettingsController::update() (teilweise Speicherung).
		async saveCostCenterMode() {
			try {
				await api.saveSettings({ cost_center_mode: this.costCenterMode })
				showSuccess(this.t('Einstellungen gespeichert.'))
				this.reportData = null
			} catch (e) {
				const msg = (e?.response?.data?.message) || this.t('Speichern fehlgeschlagen (HTTP {status})', { status: e?.response?.status ?? this.t('Netzwerkfehler') })
				showError(msg)
			}
		},

		// loadPeriods/isDateClosed kommen aus setup() (usePeriods).
		// Abschließen und Wiedereröffnen sind Teil von SettingsPeriods.vue
		// (eigenes setup() mit usePeriods()).
		// --- Änderungsprotokoll ----------------------------------------------
		async loadAudit(more = false) {
			if (this.auditLoading) { return }
			this.auditLoading = true
			try {
				const offset = more ? this.auditEntries.length : 0
				const { data } = await api.auditLog(100, offset)
				this.auditEnd = data.length < 100
				this.auditEntries = more ? this.auditEntries.concat(data) : data
			} catch (e) {
				showError(this.errMsg(e, this.t('Protokoll konnte nicht geladen werden')))
			} finally { this.auditLoading = false }
		},

		// auditDetailText ist jetzt Teil von ReportsTab.vue.
		emptyBookingForm() {
			return {
				id: null,
				entryNo: null,
				date: clubToday(),
				documentRef: '',
				amount: null,
				debitAccountId: null,
				creditAccountId: null,
				description: '',
				kind: 'expense',
				moneyAccountId: null,
				categoryId: null,
				updatedAt: null,
				// Kommentar und sein Stand beim Oeffnen: gespeichert wird er nur,
				// wenn er sich geaendert hat (saveBookingComment).
				comment: '',
				originalComment: '',
				// Splittbuchung: eine Seite bleibt einzeilig (Geldkonto bzw. im
				// Experten-Modus die gewaehlte Seite), die andere wird zur Liste.
				// splitSide nennt die aufgeteilte Seite; im Einfach-Modus ergibt
				// sie sich aus kind, siehe splitSideForForm().
				splitMode: false,
				splitSide: 'credit',
				splitLines: [],
				// Kostenstellen (Issue #7): Verteilung je Konto der Buchung,
				// { [accountId]: [{ costCenterId, amount }] }; leer = keine.
				allocations: {},
				// Gespeicherte Belege, die im Dialog zum Lösen bzw. Löschen
				// markiert sind - ausgeführt erst beim Speichern
				// (removeMarkedAttachments), bis dahin gilt der Dialog als geändert.
				removedAttachmentIds: [],
			}
		},

		/** Die aufgeteilte Seite – Regel in ./lib/split.js. */
		splitSideForForm() {
			return splitSideOf(this.bookingForm, this.bookingMode)
		},

		/** Konto der festen (einzeiligen) Seite. */
		splitFixedAccountId() {
			const f = this.bookingForm
			if (this.bookingMode === 'simple') { return f.moneyAccountId }
			return this.splitSideForForm() === 'credit' ? f.debitAccountId : f.creditAccountId
		},

		/**
		 * Baut aus der festen Seite und der Aufteilung die Zeilen fuer die API
		 * (Betraege in Euro, wie beim einfachen Buchen auch).
		 */
		buildSplitPayloadLines() {
			const f = this.bookingForm
			const side = this.splitSideForForm()
			const total = Number(f.amount || 0)
			const fixed = side === 'credit'
				? { accountId: this.splitFixedAccountId(), debit: total, credit: 0 }
				: { accountId: this.splitFixedAccountId(), debit: 0, credit: total }
			const rest = f.splitLines.map((l) => (side === 'credit'
				? { accountId: l.accountId, debit: 0, credit: Number(l.amount) }
				: { accountId: l.accountId, debit: Number(l.amount), credit: 0 }))
			return [fixed, ...rest]
		},

		// --- Einfach-Modus: Einnahme/Ausgabe <-> Soll/Haben ---
		deriveSimpleAccounts() {
			const f = this.bookingForm
			if (!f.categoryId || !f.moneyAccountId) { return null }
			// Einnahme: Soll Geldkonto / Haben Ertragskonto — Ausgabe: Soll Aufwandskonto / Haben Geldkonto
			return f.kind === 'income'
				? { debit: f.moneyAccountId, credit: f.categoryId }
				: { debit: f.categoryId, credit: f.moneyAccountId }
		},

		mapToSimple(debitId, creditId) {
			const d = this.accountsById[debitId]
			const c = this.accountsById[creditId]
			if (!d || !c) { return null }
			const isMoney = (a) => a.isBank || a.type === 'asset'
			if (isMoney(d) && c.type === 'income') { return { kind: 'income', moneyAccountId: d.id, categoryId: c.id } }
			if (d.type === 'expense' && isMoney(c)) { return { kind: 'expense', moneyAccountId: c.id, categoryId: d.id } }
			return null
		},

		setBookingKind(kind) {
			if (this.bookingForm.kind === kind) { return }
			this.bookingForm.kind = kind
			this.bookingForm.categoryId = null
			// Bei einer Aufteilung wechseln die Gegenkonten mit der Buchungsart
			// die Seite (siehe splitSideOf) - die bisher gewaehlten Kategorien
			// gehoeren dann zur falschen Richtung.
			if (this.bookingForm.splitMode) { this.bookingForm.splitLines = this.bookingForm.splitLines.map((l) => ({ ...l, accountId: null })) }
		},

		setBookingMode(mode) {
			if (mode === this.bookingMode) { return }
			const f = this.bookingForm
			if (f.splitMode) {
				// Bei einer Aufteilung stehen Soll/Haben nicht komplett fest; es
				// wandert nur die feste Seite zwischen Geldkonto und Soll/Haben.
				const side = this.splitSideForForm()
				if (mode === 'expert') {
					f.splitSide = side
					if (side === 'credit') { f.debitAccountId = f.moneyAccountId } else { f.creditAccountId = f.moneyAccountId }
				} else {
					f.moneyAccountId = side === 'credit' ? f.debitAccountId : f.creditAccountId
					f.kind = side === 'credit' ? 'income' : 'expense'
				}
				this.bookingMode = mode
				return
			}
			if (mode === 'expert') {
				const d = this.deriveSimpleAccounts()
				if (d) { f.debitAccountId = d.debit; f.creditAccountId = d.credit }
			} else {
				const m = this.mapToSimple(f.debitAccountId, f.creditAccountId)
				if (m) { Object.assign(f, m) }
			}
			this.bookingMode = mode
		},

		// Formatier-/Label-Helfer aus ./lib/format.js (zustandslos, als Methoden
		// eingebunden, damit das Template sie unveraendert aufrufen kann).
		formatMoney,
		formatDate,
		formatDateTime,
		typeLabel,
		amountClass,
		budgetDiffClass,
		accountLabel(id) {
			const acc = this.accountsById[id]
			return acc ? accountLabel(acc) : `#${id}`
		},
		// accountOptionFor/accountFilterBy sind jetzt Teil von BookingsTab.vue
		// (nicht mehr anderswo in App.vue gebraucht).

		// --- Confirm-Dialog ---
		// askConfirm/closeConfirm kommen aus useConfirm(), Sortierung aus
		// useSort() - beide als gemeinsamer Zustand, damit sie nicht mehr als
		// Funktions-Props durch den Komponentenbaum gereicht werden muessen.

		// --- Baum: toggleExpand/expandAll/collapseAll sind jetzt Teil von
		// AccountsTab.vue. ---
		async selectAccount(node) {
			this.accountReconcile = false
			this.selectedAccountId = node.id
			this.statementIncludeChildren = true
			await this.loadStatement(node.id)
		},

		async reloadStatement() { if (this.selectedAccountId) { await this.loadStatement(this.selectedAccountId) } },
		/**
		 * Kontoauszug: eine falsch zugeordnete Buchung an Ort und Stelle auf ein
		 * anderes Konto umbuchen, ohne den Umweg über das Journal. Geändert wird
		 * nur die Kontozuordnung einer Seite – Betrag, Datum und Gegenseite
		 * bleiben, damit Soll und Haben nicht auseinanderlaufen koennen.
		 *
		 * @param {object} row Zeile des Kontoauszugs
		 * @param {number} fromAccountId Konto, das die Buchung verlaesst
		 * @param {number} toAccountId Zielkonto
		 * @return {Promise<boolean>} true, wenn umgebucht wurde
		 */
		async reassignBooking(row, fromAccountId, toAccountId) {
			if (!fromAccountId || !toAccountId || fromAccountId === toAccountId) { return false }
			try {
				await api.reassignBooking(row.journalId, fromAccountId, toAccountId, row.updatedAt)
				showSuccess(this.tRaw('Buchung #{n} auf {account} umgebucht.', { n: row.entryNo, account: this.accountLabel(toAccountId) }))
				// Eigene Buchungsänderung: Belegvorschläge mitziehen.
				this.afterOwnJournalWrite(this.attachmentsRevision)
				await Promise.all([this.reloadStatement(), this.loadBalances(), this.loadJournal(), this.loadSphereReport()])
				return true
			} catch (e) {
				if (e?.response?.status === 409) {
					showError(this.t('Diese Buchung wurde zwischenzeitlich von einer anderen Person geändert. Die Ansicht wurde aktualisiert – bitte erneut versuchen.'))
					await this.reloadStatement()
					return false
				}
				showError(this.errMsg(e, this.t('Umbuchen fehlgeschlagen')))
				return false
			}
		},

		async loadStatement(accountId) {
			try { const { data } = await api.accountJournal(accountId, this.statementIncludeChildren, this.selectedPeriodId); this.statement = data } catch (e) { showError(this.errMsg(e, this.t('Kontoauszug konnte nicht geladen werden'))) }
		},

		/**
		 * Auszugszeile → Journalzeile. Der Kontoauszug kennt je Zeile nur die
		 * journalId; der Buchungsdialog braucht die volle Journalzeile (Zeilen,
		 * Splitt-Seite, Soll-/Habenkonto). Beide Quellen laufen über denselben
		 * Jahresfilter, der Treffer ist also der Normalfall.
		 *
		 * Fehlt er doch – jemand anderes hat die Buchung angelegt, seit das
		 * Journal zuletzt geladen wurde – wird einmal nachgeladen und erneut
		 * gesucht. Dauerhaft bei jedem Reiterwechsel mitzuladen waere fuer
		 * diesen Randfall zu teuer.
		 *
		 * @param {object} row Zeile des Kontoauszugs
		 * @return {Promise<object|null>} null, wenn eine Meldung gezeigt wurde
		 */
		async statementRowToJournalRow(row) {
			const find = () => this.journalRows.find((j) => j.id === row.journalId) || null
			let hit = find()
			if (!hit) {
				await this.loadJournal()
				hit = find()
			}
			if (!hit) { showError(this.t('Diese Buchung ist nicht mehr da – die Ansicht war nicht aktuell. Bitte den Kontoauszug neu laden.')) }
			return hit
		},

		/** Kontoauszug: Buchung dieser Zeile im Buchungsdialog oeffnen. */
		async editBookingFromStatement(row) {
			const j = await this.statementRowToJournalRow(row)
			// editBooking() lehnt N:M-Splittbuchungen selbst mit Meldung ab.
			if (j) { this.editBooking(j) }
		},

		/** Kontoauszug: Beleg dieser Zeile ansehen (Schnellansicht oder Dialog). */
		async paperclipFromStatement(row) {
			const j = await this.statementRowToJournalRow(row)
			if (j) { this.clickPaperclip(j) }
		},

		/** Kontoauszug: Buchung dieser Zeile loeschen (mit Rueckfrage). */
		async removeBookingFromStatement(row) {
			const j = await this.statementRowToJournalRow(row)
			if (j) { await this.removeBooking(j) }
		},

		// --- CSV-Import (ImportDialog.vue) ---
		openImport() { this.showImport = true },
		closeImport() { this.showImport = false },
		goAssignAfterImport() {
			this.closeImport()
			this.activeTab = 'bookings'
			this.bookingView = 'unassigned'
		},

		// Importregeln legen beim Import Buchungen an (auch aufgeteilte, mit
		// Kostenstellen) – deshalb wie nach anderen eigenen Journal-Schreibvorgängen
		// Journal, Sphären, offene Posten, Kontoauszug und Belegvorschläge nachladen (#358).
		async onImported() {
			this.afterOwnJournalWrite(this.attachmentsRevision)
			await Promise.all([this.loadBalances(), this.loadTransactions(this.selectedPeriodId), this.loadJournal(), this.loadSphereReport(), this.loadOpenItems(), this.reloadStatement()])
		},

		// Zahlungen zu Rechnungen buchen und lösen Bankumsätze, Buchungen und Salden (Epic #168).
		// `info.bookings`: der Server hat dabei eine Buchung angelegt oder zurückgenommen
		// (Zahlung gebucht/zurückgenommen) – dann brauchen auch die Belegvorschläge den neuen Stand.
		/** Zuordnung oder Rücknahme einer Auszahlung: Buchungen neu laden, die Auslagenliste auch. */
		async onReimbursementBookingChanged() {
			this.reimbursementsReloadKey++
			await this.onInvoicesChanged({ bookings: true })
		},

		async onInvoicesChanged(info) {
			if (info?.bookings) { this.afterOwnJournalWrite(this.attachmentsRevision) }
			await Promise.all([this.loadTransactions(this.selectedPeriodId), this.loadBalances(), this.loadJournal(), this.loadOpenItems(), this.loadPeriods()])
		},

		async resetAll() {
			if (!await this.askConfirm(this.t('Alle Daten löschen'), this.t('Wirklich ALLE Konten, Buchungen und Importe sowie den Einzug (Läufe, Rücklastschriften, Mahnstufen) löschen? Mitglieder, Mandate, Beitragsgruppen und Zuweisungen bleiben bestehen.'))) { return }
			if (!await withPasswordConfirmation()) { return }
			this.busy = true
			try {
				await api.reset(); showSuccess(this.t('Alle Daten gelöscht.'))
				this.selectedAccountId = null; this.statement = null; this.journalData = []; this.transactions = []; this.txContext = { history: [], progress: { total: 0, assigned: 0 }, byJournal: {} }
				// Auswahl auf Anfang: loadPeriods() setzt die Vorgabe nur beim
				// ersten Mal, deshalb auch das Flag zurück – sonst bliebe nach
				// dem Löschen „alle Zeiträume" stehen.
				this.selectedPeriodId = null
				this.initialised = false
				this.demoActive = false
				await this.loadPeriods(); await Promise.all([this.loadAccounts(), this.loadBalances(), this.loadCostCenters()])
			} catch (e) { showError(this.errMsg(e, this.t('Zurücksetzen fehlgeschlagen'))) } finally { this.busy = false }
		},

		// --- Beispieldaten (Onboarding) ---
		async seedDemoData() {
			this.busy = true
			try {
				await api.seedDemo()
				this.demoActive = true
				await Promise.all([this.loadPeriods(), this.loadAccounts(), this.loadBalances(), this.loadJournal(), this.loadTransactions(this.selectedPeriodId)])
				showSuccess(this.t('Beispielverein angelegt – schauen Sie sich gern um. Zum Starten mit echten Daten: Zurücksetzen.'))
			} catch (e) { showError(this.errMsg(e, this.t('Beispieldaten konnten nicht angelegt werden'))) } finally { this.busy = false }
		},

		setupWizardSeen() {
			try { return localStorage.getItem('vbh_setup_wizard_seen') === '1' } catch { return false }
		},

		markSetupWizardSeen() {
			try { localStorage.setItem('vbh_setup_wizard_seen', '1') } catch { /* voll/gesperrt – dann eben ohne */ }
		},

		closeSetupWizard() {
			this.showSetupWizard = false
			this.markSetupWizardSeen()
		},

		// template: die im Assistenten gewählte Kontenrahmen-Vorlage (Issue #4), nur bei 'fresh'
		onWizardChoice(choice, template) {
			this.closeSetupWizard()
			if (choice === 'xbuc') { window.location.href = this.settingsUrl('daten') } else if (choice === 'fresh') { this.seedAccounts(template) } else if (choice === 'demo') { this.seedDemoData() }
		},

		// --- "Was ist neu" (WhatsNewDialog.vue) ---------------------------
		async loadWhatsNew() {
			try {
				const { data } = await api.whatsNew()
				this.whatsNewCurrentVersion = data.currentVersion
				this.whatsNewLastSeenVersion = data.lastSeenVersion
				const action = whatsNewBootAction(data, this.whatsNewEntries.length > 0)
				if (action === 'markSeen') {
					// Erstlogin oder ausgeschaltete Hinweise: still als gesehen
					// merken, kein Popup (siehe whatsNewBootAction()).
					this.whatsNewLastSeenVersion = data.currentVersion
					await api.dismissWhatsNew(data.currentVersion)
					return
				}
				if (action === 'show' && !this.showSetupWizard) {
					this.whatsNewShow = true
				}
			} catch { /* kein Blocker, still weiterarbeiten */ }
		},

		dismissWhatsNew() {
			this.whatsNewShow = false
			this.whatsNewUnfiltered = false
			if (!this.whatsNewCurrentVersion) { return }
			this.whatsNewLastSeenVersion = this.whatsNewCurrentVersion
			api.dismissWhatsNew(this.whatsNewCurrentVersion).catch(() => { /* naechster Login versucht es erneut */ })
		},

		openWhatsNewUnfiltered() {
			// Hilfe-Modal schliessen, sonst stapeln sich zwei NcModal uebereinander
			// (am 22.08.2026 per Browser-Test aufgefallen: der Link liegt im
			// Hilfe-Modal, das dabei offen bleibt).
			this.closeHelp()
			this.whatsNewUnfiltered = true
			this.whatsNewShow = true
		},

		// --- Bankbuchungen ---
		// loadTransactions kommt aus setup() (useJournal).
		// loadRules kommt aus setup() (useRules); die Pflege der Regeln selbst
		// steht in RulesPanel.vue (Unterreiter „Regeln" von BookingsTab.vue).
		async onSpheresChanged() { await Promise.all([this.loadAccounts(), this.loadSphereReport()]) },
		// Kostenstellen: die Zuordnung haengt am Konto, deshalb muessen die
		// Konten mit nachgeladen werden; der Bericht nur, wenn er offen ist.
		async onCostCentersChanged() {
			await this.loadAccounts()
			if (this.activeTab === 'reports' && this.reportView === 'costcenters') { await this.loadReport() }
		},

		/**
		 * Einstieg jeder Zuordnung von Hand (Tabelle, mobile Kontowahl,
		 * Vorschlag, Rückgängig): hat das Konto eine Pflicht-Dimension, die die
		 * mitgebrachte Verteilung nicht abdeckt, öffnet sich der Dialog zur
		 * Angabe (Issue #429); sonst wird wie bisher sofort zugeordnet.
		 *
		 * @param {object} tx Bankbuchung
		 * @param {number|string} value Gegenkonto, '' hebt die Zuordnung auf
		 * @param {Array|undefined} allocations Verteilung aus einer Regel
		 * @param {number[]|undefined} proposalIds Buchungsvorschläge (#321), für die der Chip stand
		 * @param {object|undefined} proposalVersions Stand je Vorschlag ({ id: updatedAt }), den der Chip
		 *        zeigte; der Server lehnt mit 409 ab, wenn einer inzwischen ersetzt wurde
		 * @return {Promise<boolean>|undefined}
		 */
		startAssign(tx, value, allocations = undefined, proposalIds = undefined, proposalVersions = undefined) {
			const accountId = value === '' ? null : Number(value)
			const amount = Math.abs(tx.amountCents || 0) / 100
			const ctx = {
				enabled: this.costCentersEnabled,
				valuesById: this.bookingCostCentersById,
				requiredIdsOf: (id) => this.enforceableRequiredIds(id),
			}
			if (!needsAssignDialog(accountId, allocations, amount, ctx)) { return this.onAssign(tx, value, allocations, proposalIds, proposalVersions) }
			this.splitAssign = {
				open: true,
				single: true,
				tx,
				parts: [{ uid: newUid(), accountId, amount, allocations: allocations || [] }],
				proposalIds,
				proposalVersions,
			}
			return undefined
		},

		/** Aus der Einzelzuordnung in die Aufteilung wechseln: eine zweite, leere Zeile. */
		splitSingleAssign() {
			this.splitAssign = {
				...this.splitAssign,
				single: false,
				parts: [...this.splitAssign.parts, { uid: newUid(), accountId: null, amount: null }],
			}
		},

		/**
		 * @param {object} tx Bankbuchung
		 * @param {number|string} value Gegenkonto, '' hebt die Zuordnung auf
		 * @param {Array|undefined} allocations Verteilung
		 * @param {number[]|undefined} proposalIds Buchungsvorschläge (#321), die diese Zuordnung erfüllt
		 * @param {object|undefined} proposalVersions Stand je Vorschlag, siehe startAssign()
		 * @return {Promise<boolean>} false, wenn die Zuordnung scheiterte (bereits gemeldet)
		 */
		async onAssign(tx, value, allocations = undefined, proposalIds = undefined, proposalVersions = undefined) {
			const prevContra = tx.contraAccountId
			const revision = this.attachmentsRevision
			try {
				if (value === '') {
					const { data } = await api.unassignTransaction(tx.id)
					if (prevContra) {
						// Über startAssign: ein Konto mit Pflicht-Dimension fragt die
						// Angabe erneut ab, statt ohne sie (und bei erzwungenen
						// Pflichtangaben gar nicht) wiederherzustellen. Die mit der
						// Buchung wieder geöffneten Vorschläge (#321) gehen mit,
						// damit sie wieder als gebucht gelten - ohne Stand: hier
						// wird nur die eben aufgehobene Zuordnung wiederhergestellt.
						const reopened = data?.reopenedProposalIds?.length ? data.reopenedProposalIds : undefined
						showUndo(this.t('Zuordnung entfernt'), () => this.startAssign(tx, prevContra, undefined, reopened))
					}
				} else {
					const { data } = await api.assignTransaction(tx.id, Number(value), allocations, proposalIds, proposalVersions)
					await this.linkTxPendingFiles(tx.id, data && data.journalId)
				}
				this.afterOwnJournalWrite(revision)
				// loadPeriods() muss mit: eine Zuordnung legt eine Buchung an (bzw.
				// loest sie wieder auf), und periods[].bookings speist die
				// "Erste Schritte"-Karte auf der Uebersicht (Issue #60).
				await Promise.all([this.loadTransactions(this.selectedPeriodId), this.loadBalances(), this.loadJournal(), this.loadSphereReport(), this.loadPeriods()])
				return true
			} catch (e) {
				showError(this.errMsg(e, this.t('Zuordnung fehlgeschlagen')))
				await this.reloadAfterStaleAssign(e, proposalIds)
				return false
			}
		},

		/**
		 * Nach einer gescheiterten Zuordnung: Liste und Chips neu laden, wenn der
		 * Stand auf dem Server ein anderer ist - 409 (etwa ein Vorschlag, der
		 * inzwischen gebucht, verworfen oder zurückgezogen ist) oder 400 mit
		 * Vorschlägen (#321; ein über die Schnittstelle ersetzter Vorschlag passt
		 * nicht mehr, der alte Chip schlüge sonst immer wieder fehl).
		 *
		 * Bei 409 schließt sich zudem ein offener Zuordnungs- oder
		 * Aufteilungsdialog, wie der Buchungsdialog: er hält die alte Vorbelegung
		 * und den alten Stand der Vorschläge, jedes weitere Speichern gäbe
		 * wieder 409. Auf diesen Wegen kommt 409 nur aus den Vorschlägen
		 * (gebucht, verworfen, zurückgezogen oder ersetzt); nach dem Neuladen
		 * zeigt die Zeile den aktuellen Chip oder keinen.
		 *
		 * @param {Error} e Fehler der Anfrage
		 * @param {number[]|undefined} proposalIds mitgeschickte Vorschläge
		 */
		async reloadAfterStaleAssign(e, proposalIds) {
			const status = e?.response?.status
			if (status === 409 && this.splitAssign.open) {
				this.closeSplitAssign()
			}
			if (status === 409 || (status === 400 && proposalIds?.length)) {
				await this.loadTransactions(this.selectedPeriodId)
			}
		},

		async removeTransaction(tx) {
			if (!await this.askConfirm(this.t('Umsatz löschen'), this.tRaw('Umsatz über {amount} von/an „{counterparty}" endgültig löschen?', { amount: formatMoney(tx.amount), counterparty: tx.counterparty || '' }))) { return }
			try {
				await api.deleteTransaction(tx.id)
				await Promise.all([this.loadTransactions(this.selectedPeriodId), this.loadBalances()])
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},

		/** Pflicht-Dimensionen eines Kontos, die sich angeben lassen (ohne deaktivierte). */
		enforceableRequiredIds(accountId) {
			return activeRequiredIds(requiredDimensionIdsOf(this.accountsById[accountId], this.defaultDimension), this.dimensionsById)
		},

		/**
		 * Einstellung "Pflichtangaben erzwingen" (Issue #429): fehlt einer
		 * Zeile eine Pflicht-Dimension ihres Kontos, wird das gemeldet und nicht
		 * gespeichert. Ohne die Einstellung bleibt es beim Hinweis im Feld.
		 *
		 * @param {Array<{accountId: number, amount: number, allocations?: Array}>} lines Zeilen in Euro
		 * @return {boolean} true, wenn eine Meldung gezeigt wurde
		 */
		requiredGapBlocks(lines) {
			if (!this.enforceRequiredDimensions) { return false }
			const gap = firstRequiredGap(
				lines.map((l) => ({ accountId: l.accountId, amount: Number(l.amount), allocations: l.allocations })),
				this.bookingCostCentersById,
				(accountId) => this.enforceableRequiredIds(accountId),
			)
			if (!gap) { return false }
			showError(requiredProblemText(this.accountLabel(gap.accountId), this.dimensionsById[gap.dimensionId] || null, formatMoney(gap.missing)))
			return true
		},

		// --- Umsatz aufteilen (Zuordnen) ------------------------------------
		/**
		 * @param {object} tx Bankbuchung
		 * @param {Array<{accountId: number, amountCents: number, costCenterId: number|null}>|null} preset
		 *        fertige Teile aus einer Aufteilungsregel (Issue #163) oder aus Buchungsvorschlägen
		 *        anderer Apps (#321, dann mit costCenters je Teil); der Nutzer bestaetigt sie nur noch
		 * @param {number[]|undefined} proposalIds Buchungsvorschläge (#321), für die der Chip stand
		 * @param {object|undefined} proposalVersions Stand je Vorschlag, siehe startAssign()
		 */
		openSplitAssign(tx, preset = null, proposalIds = undefined, proposalVersions = undefined) {
			if (preset) {
				const parts = preset.map((p) => {
					const amount = p.amountCents / 100
					const account = this.accountsById[p.accountId]
					// Kostenstelle des Anteils wie beim Import: der ganze Teil, nicht anwendbar heisst ohne.
					// Ein Teil aus Vorschlägen (#321) bringt seine Anteile je Kostenstelle mit.
					const allocations = p.costCenters
						? proposalAllocations(p.costCenters, account, this.bookingCostCentersById, this.dimensionsById)
						: defaultAllocation(p.costCenterId, amount, account, this.bookingCostCentersById, this.dimensionsById)
					return {
						uid: newUid(),
						accountId: p.accountId,
						amount,
						...(this.costCentersEnabled ? { allocations } : {}),
					}
				})
				this.splitAssign = { open: true, tx, parts, proposalIds, proposalVersions }
				return
			}
			// Der Vorschlag (Regel/Verlauf) landet in der ersten Zeile: bei einer
			// Aufteilung stimmt er meist fuer den groessten Teil und muss dann nur
			// noch beziffert werden.
			const suggestion = this.suggestionsById[tx.id]
			this.splitAssign = {
				open: true,
				tx,
				parts: [
					{ uid: newUid(), accountId: suggestion ? suggestion.accountId : null, amount: null },
					{ uid: newUid(), accountId: null, amount: null },
				],
			}
		},

		closeSplitAssign() {
			this.splitAssign = { open: false, tx: null, parts: [], single: false, proposalIds: undefined, proposalVersions: undefined }
		},

		async saveSplitAssign() {
			// proposalIds bleiben, auch wenn Konten oder Beträge geändert wurden:
			// der Kassierer hat die Buchung der Vorschläge bestätigt (#321).
			// Der Stand dagegen ist der beim Öffnen: hat die liefernde App einen
			// Vorschlag seitdem ersetzt, lehnt der Server mit 409 ab.
			const { tx, parts, single, proposalIds, proposalVersions } = this.splitAssign
			if (!tx) { return }
			if (single) { await this.saveSingleAssign(tx, parts[0], proposalIds, proposalVersions); return }
			const rows = parts.filter((p) => p.accountId || p.amount)
			if (rows.length < 2) { showError(this.t('Eine Aufteilung braucht mindestens zwei Zeilen.')); return }
			if (rows.some((p) => !p.accountId)) { showError(this.t('Jeder Zeile der Aufteilung fehlt noch ein Konto.')); return }
			// Negative Zeilen sind erlaubt (Issue #442, z. B. Pfand oder Gutschrift), nur 0 nicht.
			if (rows.some((p) => !(Math.abs(Number(p.amount)) >= 0.005))) { showError(this.t('Jede Zeile der Aufteilung braucht einen Betrag ungleich 0.')); return }
			const mixed = mixedSignAccountIds(rows)
			if (mixed.length) { showError(this.tRaw('Das Konto „{account}“ steht mit positiven und negativen Beträgen in der Aufteilung. Bitte in einer Zeile verrechnen.', { account: this.accountLabel(mixed[0]) })); return }
			const faulty = this.costCentersEnabled ? rows.find((p) => allocationError(Number(p.amount), p.allocations, this.bookingCostCentersById)) : null
			if (faulty) {
				const dimensionId = allocationErrorDimension(Number(faulty.amount), faulty.allocations, this.bookingCostCentersById)
				showError(allocationProblemText(this.bookingDimensions, dimensionId, 'line'))
				return
			}
			if (this.requiredGapBlocks(rows)) { return }
			const total = Math.abs(tx.amountCents || 0) / 100
			if (!splitBalanced(total, rows)) {
				const rest = splitRemainder(total, rows)
				showError(rest > 0
					? this.t('Die Aufteilung geht nicht auf – es fehlen noch {amount}.', { amount: formatMoney(rest) })
					: this.t('Die Aufteilung übersteigt den Umsatz um {amount}.', { amount: formatMoney(-rest) }))
				return
			}
			// Zeilen auf demselben Konto werden eine Buchungszeile (Issue #442); bleibt eines übrig, ist es eine Einzelzuordnung.
			const merged = mergeSplitRows(rows)
			if (merged.length === 1) { await this.saveSingleAssign(tx, merged[0], proposalIds, proposalVersions); return }
			try {
				const revision = this.attachmentsRevision
				const { data } = await api.assignTransactionParts(tx.id, merged.map((p) => ({
					accountId: p.accountId,
					amount: Number(p.amount),
					// Kostenstellen (Issue #7) nur bei eingeschaltetem Modul mitschicken.
					...(this.costCentersEnabled ? { allocations: toPayload(p.allocations) } : {}),
				})), proposalIds, proposalVersions)
				showSuccess(this.t('Umsatz aufgeteilt zugeordnet.'))
				this.closeSplitAssign()
				await this.linkTxPendingFiles(tx.id, data && data.journalId)
				this.afterOwnJournalWrite(revision)
				// loadPeriods() muss mit: die Aufteilung legt Buchungen an, und
				// periods[].bookings speist die "Erste Schritte"-Karte (Issue #60).
				await Promise.all([this.loadTransactions(this.selectedPeriodId), this.loadBalances(), this.loadJournal(), this.loadSphereReport(), this.loadPeriods()])
			} catch (e) {
				showError(this.errMsg(e, this.t('Zuordnung fehlgeschlagen')))
				await this.reloadAfterStaleAssign(e, proposalIds)
			}
		},

		/**
		 * Einzelzuordnung aus dem Dialog (Issue #429): ein Konto, der ganze
		 * Betrag, dazu die Dimensionen. Gebucht wird über die Einzelzuordnung,
		 * nicht als Aufteilung - der Umsatz behält so sein Gegenkonto.
		 *
		 * @param {object} tx Bankbuchung
		 * @param {{accountId: number|null, amount: number, allocations?: Array}} part die eine Zeile
		 * @param {number[]|undefined} proposalIds Buchungsvorschläge (#321), für die der Chip stand
		 * @param {object|undefined} proposalVersions Stand je Vorschlag, siehe startAssign()
		 */
		async saveSingleAssign(tx, part, proposalIds = undefined, proposalVersions = undefined) {
			if (!part?.accountId) { showError(this.t('Bitte ein Konto wählen.')); return }
			const problem = this.costCentersEnabled ? allocationError(Number(part.amount), part.allocations, this.bookingCostCentersById) : null
			if (problem) {
				const dimensionId = allocationErrorDimension(Number(part.amount), part.allocations, this.bookingCostCentersById)
				showError(allocationProblemText(this.bookingDimensions, dimensionId, 'line'))
				return
			}
			if (this.requiredGapBlocks([part])) { return }
			// onAssign kehrt erst nach dem Neuladen zurück; ein zweiter Klick in
			// dieser Zeit würde den Umsatz ein zweites Mal zuordnen.
			if (this.singleAssignSaving) { return }
			this.singleAssignSaving = true
			try {
				const ok = await this.onAssign(tx, part.accountId, this.costCentersEnabled ? toPayload(part.allocations) : undefined, proposalIds, proposalVersions)
				if (ok) { this.closeSplitAssign() }
			} finally {
				this.singleAssignSaving = false
			}
		},

		// Vorschlag: passende Regel, sonst häufigste frühere Zuordnung desselben Zahlungspartners
		computeSuggestion(tx) {
			for (const rule of this.rules) {
				const haystack = { counterparty: tx.counterparty, purpose: tx.purpose, iban: tx.iban }[rule.matchField]
				if (haystack && rule.matchValue && haystack.toLowerCase().includes(rule.matchValue.toLowerCase())) {
					if (rule.parts && rule.parts.length) {
						const s = this.splitSuggestion(rule, tx)
						if (s) { return s }
						continue
					}
					const acc = this.accountsById[rule.contraAccountId]
					// Die Vorgabe-Kostenstelle der Regel (Issue #331) reist mit dem Vorschlag.
					if (acc && acc.active) { return { accountId: acc.id, label: accountLabel(acc), costCenterId: rule.costCenterId ?? null } }
				}
			}
			if (tx.counterparty) {
				const hist = this.assignmentHistory[tx.counterparty.trim().toLowerCase()]
				if (hist) {
					const best = Object.entries(hist).sort((a, b) => b[1] - a[1])[0]
					const acc = this.accountsById[Number(best[0])]
					if (acc && acc.active) { return { accountId: acc.id, label: accountLabel(acc) } }
				}
			}
			return null
		},

		/** Letzte Quelle, wenn weder Regel noch Historie passt: die Antwort der KI (Issue #5). */
		aiSuggestion(tx) {
			const acc = this.ai.active ? this.accountsById[this.ai.suggestions[tx.id]] : null
			return acc?.active ? { accountId: acc.id, label: accountLabel(acc), source: 'ai' } : null
		},

		/**
		 * Vorschlag aus einer Regel mit festen Anteilen (Issue #163). null, wenn
		 * der Umsatz nicht fuer alle Anteile reicht oder ein Konto inaktiv ist –
		 * dann sucht computeSuggestion() weiter, wie bei einem inaktiven Konto.
		 */
		splitSuggestion(rule, tx) {
			const s = ruleSplitSuggestion(rule, tx.amountCents || 0)
			if (!s) { return null }
			const ids = s.splitParts ? s.splitParts.map((p) => p.accountId) : [s.accountId]
			if (ids.some((id) => !this.accountsById[id]?.active)) { return null }
			// Ein einziger Teil (Umsatz = Anteil) ist ein gewoehnlicher Vorschlag.
			if (!s.splitParts) {
				return { accountId: s.accountId, label: accountLabel(this.accountsById[s.accountId]), costCenterId: s.costCenterId }
			}
			const numbers = ids.map((id) => this.accountsById[id].number)
			return {
				accountId: s.accountId,
				label: this.tRaw('Aufteilung: {accounts}', { accounts: numbers.join(' · ') }),
				splitParts: s.splitParts,
			}
		},

		async applySuggestion(tx) {
			const s = this.suggestionsById[tx.id]
			if (!s) { return }
			if (s.source === 'ai') {
				// Ohne Bestätigung entsteht nie eine Regel: sie wird nur angeboten.
				if (await this.startAssign(tx, s.accountId) && canOfferRule(tx, this.rules)) {
					this.ai.ruleOffer = { ...tx, contraAccountId: s.accountId }
				}
				return
			}
			// Buchungsvorschläge anderer Apps (#321): ihre IDs reisen mit der
			// Zuordnung, damit die Vorschläge als gebucht gelten. Die Anteile je
			// Kostenstelle kommen aus den Vorschlägen, nicht aus einer Regel.
			if (s.proposalIds) {
				if (s.splitParts) {
					this.openSplitAssign(tx, s.splitParts, s.proposalIds, s.proposalVersions)
					return
				}
				const account = this.accountsById[s.accountId]
				const allocations = this.costCentersEnabled
					? proposalAllocations(s.costCenters, account, this.bookingCostCentersById, this.dimensionsById)
					: undefined
				this.startAssign(tx, s.accountId, allocations, s.proposalIds, s.proposalVersions)
				return
			}
			// Aufteilungsregel: den Aufteilen-Dialog vorbelegt oeffnen, gebucht
			// wird erst nach Bestaetigung.
			if (s.splitParts) {
				this.openSplitAssign(tx, s.splitParts)
				return
			}
			// Kommt der Vorschlag aus einer Regel mit Kostenstelle, gehoert ihr der
			// ganze Betrag - wie beim Import. Nicht anwendbar heisst: ohne.
			const allocations = this.costCentersEnabled
				? defaultAllocation(s.costCenterId, Math.abs(tx.amountCents || 0) / 100, this.accountsById[s.accountId], this.bookingCostCentersById, this.dimensionsById)
				: undefined
			this.startAssign(tx, s.accountId, allocations)
		},

		async createRuleFromTx(tx) {
			if (!tx.counterparty || !tx.contraAccountId) { return }
			const value = tx.counterparty.trim()
			const exists = this.rules.some((r) => r.matchField === 'counterparty' && r.matchValue.toLowerCase() === value.toLowerCase())
			if (exists) { showSuccess(this.t('Für diesen Zahlungspartner existiert bereits eine Regel.')); return }
			try {
				await api.createRule({ matchField: 'counterparty', matchValue: value, contraAccountId: tx.contraAccountId })
				await this.loadRules()
				showSuccess(this.tRaw('Regel angelegt: „{value}" wird künftig automatisch {account} zugeordnet.', { value, account: this.accountLabel(tx.contraAccountId) }))
			} catch (e) { showError(this.errMsg(e, this.t('Regel konnte nicht angelegt werden'))) }
		},

		// --- Journal ---
		// Eigener Wrapper um useJournal.loadJournal (journalLoad), da hier
		// zusätzlich die Beleg-Zähler nachgeladen werden.
		async loadJournal() {
			// Die Belegzähler hängen nicht am Journal: gleichzeitig anfragen.
			await Promise.all([this.journalLoad(), this.loadAttachmentCounts()])
		},

		async loadAttachmentCounts() {
			// Zähler hängen am Zeitraum: eine verspätete Antwort des vorigen
			// darf die des gerade gewählten nicht überschreiben.
			const isCurrent = startAttachmentCountsLoad()
			try {
				const { data } = await api.attachmentCounts(this.selectedPeriodId)
				if (isCurrent()) { this.attachmentCountMap = data }
			} catch { /* ignorieren */ }
		},

		/** Nach jedem Anhängen, Verknüpfen oder Lösen: Zähler und Übersichts-Kacheln nachziehen. */
		afterAttachmentsChanged() {
			this.attachmentsRevision++
			this.loadAttachmentCounts()
			this.refreshInbox()
		},

		/**
		 * Nach einer eigenen Buchungsänderung (Anlegen, Bearbeiten, Löschen,
		 * Umsatz zuordnen): Belegvorschläge einmal nachladen – eine neue Buchung
		 * ohne Beleg braucht ihren Vorschlag. Hat afterAttachmentsChanged() im
		 * selben Ablauf schon gezählt, nicht noch einmal. Abgleich mit fremden
		 * Änderungen und Zeitraumwechsel laufen nicht hierüber.
		 *
		 * @param {number} revisionBefore attachmentsRevision zu Beginn des Ablaufs
		 */
		afterOwnJournalWrite(revisionBefore) {
			if (this.attachmentsRevision === revisionBefore) { this.attachmentsRevision++ }
		},

		/** Die Kacheln des Wächter-Ordners – nur dort kostet der Aufruf einen Ordnerscan. */
		refreshInbox() {
			if (!this.watchMode) { return }
			this.lastInboxAt = Date.now()
			this.loadInboxSummary()
		},

		async loadAttachments(journalId) {
			if (!journalId) { this.bookingAttachments = []; return }
			try { const { data } = await api.listAttachments(journalId); this.bookingAttachments = data } catch { this.bookingAttachments = [] }
		},

		/**
		 * Filtert eine Dateiauswahl auf das, was der Server annimmt, und meldet
		 * jede abgelehnte Datei mit Namen. Der Typ wird nur geprueft, wenn der
		 * Browser einen nennt: der Server schaut ohnehin per finfo in die Datei,
		 * eine leere type-Angabe (unbekannte Endung) darf also durch.
		 *
		 * @param {File[]} files ausgewaehlte Dateien
		 * @return {File[]} die Dateien, die durchgehen
		 */
		belegeAnnehmbar(files) {
			const ok = []
			for (const file of files) {
				if (file.type && !BELEG_MIMES.includes(file.type)) {
					showError(this.tRaw('{name}: Dieser Dateityp geht nicht – erlaubt sind PDF, JPG, PNG, GIF und WebP.', { name: file.name }))
				} else if (file.size > BELEG_MAX_BYTES) {
					showError(this.tRaw('{name} ist zu groß – erlaubt sind höchstens 20 MB pro Beleg.', { name: file.name }))
				} else {
					ok.push(file)
				}
			}
			return ok
		},

		/**
		 * Löst bzw. löscht die im Dialog markierten Belege der gespeicherten
		 * Buchung. Jeder einzeln, damit ein Fehler die übrigen nicht aufhält;
		 * was nicht klappt, bleibt markiert.
		 *
		 * @return {Promise<number>} Anzahl der Belege, die nicht entfernt wurden
		 */
		async removeMarkedAttachments() {
			const ids = this.bookingForm.removedAttachmentIds || []
			if (!ids.length) { return 0 }
			const failed = []
			let lastError = null
			for (const id of ids) {
				try { await api.deleteAttachment(id) } catch (e) { failed.push(id); lastError = e }
			}
			this.bookingForm.removedAttachmentIds = failed
			this.afterAttachmentsChanged()
			if (failed.length) {
				const names = this.bookingAttachments.filter((a) => failed.includes(a.id)).map((a) => a.fileName)
				showError(this.tRaw('Die Buchung ist gespeichert, aber diese Belege ließen sich nicht entfernen: {names} ({grund}).', {
					names: names.join(', '),
					grund: this.errMsg(lastError, this.t('Beleg konnte nicht gelöscht werden')),
				}))
			}
			return failed.length
		},

		attachmentDownloadUrl(id) { return api.attachmentDownloadUrl(id) },
		openViewer(attachment) {
			if (attachment.missing) {
				showError(this.t('Die Datei zu diesem Beleg wurde nicht gefunden – in der Dateien-App gelöscht oder aus dem Wächter-Ordner verschoben?'))
				return
			}
			if (attachment.ncPath && window.OCA?.Viewer) {
				OCA.Viewer.open({ path: attachment.ncPath })
			} else {
				window.open(api.attachmentViewUrl(attachment.id), '_blank')
			}
		},

		clickPaperclip(r) {
			// Buchungen ohne Bearbeiten-Modal (N:M-Splitt aus Fremddaten) →
			// Beleg direkt öffnen; ebenso, wenn es ohnehin nur einen gibt.
			if ((r.isSplit && !r.splitSide) || this.attachmentCountMap[r.id]?.count === 1) { this.openQuickViewer(r) } else { this.editBooking(r) }
		},

		async openQuickViewer(r) {
			try {
				const { data } = await api.listAttachments(r.id)
				if (data.length) { this.openViewer(data[0]) }
			} catch { this.editBooking(r) }
		},

		// --- Wächter-Ordner für Belege ---------------------------------------
		openInbox() { this.folderDialog = { open: true, pick: false, txId: null, journalIds: null, context: null } },
		openFolderPickerForTx(tx) { this.folderDialog = { open: true, pick: true, txId: tx.id, journalIds: null, context: txContext(tx) } },

		/**
		 * Belegauswahl für die im Journal markierten Buchungen. Das Versprechen
		 * erfüllt sich, sobald der Dialog zu ist: true, wenn alles verknüpft
		 * ist – dann hebt das Journal die Auswahl auf –, sonst false.
		 *
		 * @param {number[]} journalIds markierte Buchungen
		 * @return {Promise<boolean>}
		 */
		openFolderPickerForBookings(journalIds) {
			this.settleFolderPick(false)
			this.folderDialog = { open: true, pick: true, txId: null, journalIds, context: bookingsContext(this.journalRows, journalIds) }
			return new Promise((resolve) => { this.folderPickDone = resolve })
		},

		settleFolderPick(result) {
			const done = this.folderPickDone
			this.folderPickDone = null
			done?.(result)
		},

		removeTxPendingFile(txId, fileId) {
			const rest = (this.txPendingFiles[txId] || []).filter((f) => f.fileId !== fileId)
			if (rest.length) { this.txPendingFiles[txId] = rest } else { delete this.txPendingFiles[txId] }
		},

		/**
		 * Verknüpft die in „Zuzuordnen“ vorgemerkten Belege mit der Buchung, die
		 * das Zuordnen eben angelegt hat. Schlägt eine Verknüpfung fehl, bleibt
		 * die Buchung trotzdem bestehen – der Beleg lässt sich im Buchungsdialog
		 * nachtragen; die Meldung nennt die betroffenen Dateien.
		 *
		 * @param {number} txId Bankumsatz
		 * @param {number|null} journalId die neue Buchung
		 */
		async linkTxPendingFiles(txId, journalId) {
			const files = this.txPendingFiles[txId] || []
			delete this.txPendingFiles[txId]
			if (!files.length || !journalId) { return }
			const failed = []
			for (const f of files) {
				try { await api.linkAttachment(journalId, f.fileId) } catch { failed.push(f.name) }
			}
			if (failed.length) {
				showError(this.tRaw('Buchung angelegt, aber Beleg nicht verknüpft: {names}', { names: failed.join(', ') }))
			}
			this.refreshInbox()
		},

		/**
		 * Hängt die gewählten Ordnerdateien an jede der im Journal markierten
		 * Buchungen (lib/receiptBatch.js) und meldet, was dabei herauskam.
		 *
		 * @param {Array<{fileId:number,name:string,journalIds:number[]}>} files gewählte Dateien
		 * @param {number[]} journalIds markierte Buchungen
		 * @return {Promise<boolean>} ob alles angekommen ist
		 */
		async linkFolderFilesToBookings(files, journalIds) {
			const { linked, failed, error } = await linkFilesToBookings(api.linkAttachment, files, journalIds)
			this.afterAttachmentsChanged()
			if (failed.length) {
				const entryNo = new Map(this.journalRows.map((r) => [r.id, r.entryNo]))
				showError(this.tRaw('Bei diesen Buchungen kam der Beleg nicht an: {bookings} ({grund}). Die Auswahl bleibt stehen.', {
					bookings: failed.map((id) => '#' + (entryNo.get(id) ?? id)).join(', '),
					grund: this.errMsg(error, this.t('Verknüpfen fehlgeschlagen')),
				}))
				return false
			}
			if (!linked.length) {
				showInfo(files.length === 1
					? this.t('Der Beleg hing schon an allen markierten Buchungen.')
					: this.t('Die Belege hingen schon an allen markierten Buchungen.'))
			} else {
				showSuccess(files.length === 1
					? this.n('Beleg an %n Buchung angehängt.', 'Beleg an %n Buchungen angehängt.', linked.length)
					: this.n('Belege an %n Buchung angehängt.', 'Belege an %n Buchungen angehängt.', linked.length))
			}
			return true
		},

		/** Vormerkungen für Umsätze, die nicht mehr offen sind (z. B. per Regel zugeordnet), verwerfen. */
		pruneTxPendingFiles() {
			const open = new Set(this.transactions.filter((t) => t.status === 'unassigned').map((t) => t.id))
			for (const id of Object.keys(this.txPendingFiles)) {
				if (!open.has(Number(id))) { delete this.txPendingFiles[id] }
			}
		},

		/** Eine Ordnerdatei als Eintrag der Warteliste (siehe pendingFiles in data()). */
		pendingLink(file) {
			return { kind: 'link', fileId: file.fileId, name: file.name, size: file.size }
		},

		/**
		 * Auswahl aus dem Ordner: an eine bestehende Buchung sofort verknüpfen,
		 * beim Anlegen in die Warteliste – wie bei Dateien aus dem Datei-Feld.
		 * Dubletten hält schon der Dialog fern (excludeFileIds).
		 *
		 * @param {Array<{fileId:number,name:string,size:number}>} files gewählte Dateien
		 */
		async onFolderPick(files) {
			// Vor dem Schließen abholen, sonst meldet der Watcher auf
			// folderDialog.open der Mehrfachauswahl „nichts gewählt“.
			const done = this.folderPickDone
			this.folderPickDone = null
			this.folderDialog.open = false
			const journalIds = this.folderDialog.journalIds
			if (journalIds) {
				done?.(files.length ? await this.linkFolderFilesToBookings(files, journalIds) : false)
				return
			}
			if (!files.length) { return }
			const txId = this.folderDialog.txId
			if (txId) {
				this.txPendingFiles[txId] = [...(this.txPendingFiles[txId] || []), ...files.map((f) => ({ fileId: f.fileId, name: f.name, size: f.size }))]
				return
			}
			await this.attachFolderFiles(files)
		},

		/**
		 * Ordner-Dateien an die offene Buchung – immer erst in die Warteliste,
		 * auch bei einer bestehenden Buchung: verknüpft wird beim Speichern
		 * (saveBooking), bis dahin gilt der Dialog als geändert und Schließen
		 * fragt nach. Aufgerufen aus der Belegauswahl im Buchungsdialog.
		 *
		 * @param {Array<{fileId:number,name:string,size:number}>} files gewählte Dateien
		 */
		attachFolderFiles(files) {
			this.pendingFiles.push(...files.map(this.pendingLink))
		},

		/**
		 * „Buchung anlegen“ im Eingangskorb: erst den Buchungsvorschlag aus dem
		 * Beleg holen, dann den Dialog vorbelegt öffnen. Formular, Warteliste
		 * und Vorbelegung stehen im selben Tick wie das Öffnen - so gehören sie
		 * zum Ausgangsstand des Dialogs, und Schließen ohne Eingabe fragt nicht
		 * nach (BookingDialog.vue, Watcher show). Ohne Vorschlag (Fehler, leer)
		 * öffnet der Dialog wie bisher leer mit der Datei in der Warteliste.
		 *
		 * @param {{fileId:number,name:string,size:number}} file Datei aus dem Wächter-Ordner
		 */
		async createBookingFromFile(file) {
			// Ein zweiter Klick während des Ladens öffnet keinen zweiten Dialog.
			if (this.creatingFromFileId !== null) { return }
			this.creatingFromFileId = file.fileId
			let prefill = null
			try {
				const { data } = await api.attachmentInboxProposal(file.fileId)
				prefill = prefillFromProposal(data)
			} catch { /* kein Vorschlag - der Dialog öffnet leer */ } finally {
				this.creatingFromFileId = null
			}
			// Inzwischen geschlossen: das war ein Abbruch.
			if (!this.folderDialog.open) { return }
			this.folderDialog.open = false
			this.openNewBooking()
			this.pendingFiles = [this.pendingLink(file)]
			if (prefill) { this.applyBookingPrefill(prefill) }
		},

		/**
		 * Überträgt die Vorbelegung ins frisch geöffnete Formular (Spec §5.4).
		 * Im Expertenmodus landet das Konto, wie der Einfachmodus eine Ausgabe
		 * auf Soll/Haben abbildet (deriveSimpleAccounts): Aufwandskonto im Soll,
		 * Geldkonto im Haben.
		 *
		 * @param {object} prefill Ergebnis von prefillFromProposal
		 */
		applyBookingPrefill(prefill) {
			const f = this.bookingForm
			Object.assign(f, prefill.fields, { kind: 'expense' })
			if (this.bookingMode !== 'simple' && prefill.fields.categoryId !== undefined) {
				const d = this.deriveSimpleAccounts()
				if (d) {
					f.debitAccountId = d.debit
					f.creditAccountId = d.credit
				} else {
					f.debitAccountId = prefill.fields.categoryId
				}
			}
			this.bookingPrefill = prefill
		},

		async openBookingById(journalId) {
			this.folderDialog.open = false
			const j = await this.statementRowToJournalRow({ journalId })
			if (j) { this.editBooking(j) }
		},

		/** Einträge des „+“-Menüs im Kopf: was sich von überall anlegen lässt und gerade Sinn ergibt. */
		onNewMenu(id) {
			if (id === 'booking') { this.openNewBooking() } else if (id === 'member') { this.requestNewMember() } else if (id === 'invoice') { this.requestNewInvoice('invoice') }
		},

		/** „+ → Mitglied“: zum Reiter „Mitglieder“ wechseln und dort die Aufnahme-Seite öffnen. */
		requestNewMember() {
			this.openMember(NEW_MEMBER)
		},

		/** „+ → Rechnung“: zum Reiter wechseln und dort den Editor öffnen. */
		requestNewInvoice(kind) {
			this.activeTab = 'invoices'
			this.invoiceRequest = { kind, n: this.invoiceRequest.n + 1 }
		},

		/**
		 * „Buchung anlegen“ an einem Buchungsvorschlag einer anderen App (#321):
		 * der normale Buchungsdialog, vorbelegt mit Art, Betrag, Datum, Text,
		 * Konto und Kostenstelle. Als gebucht gilt der Vorschlag erst, wenn
		 * saveBooking() die Buchung mit seiner id angelegt hat; Abbrechen
		 * ändert nichts am Server.
		 *
		 * @param {object} proposal Vorschlag aus dem Abschnitt in „Zuzuordnen“
		 */
		createBookingFromProposal(proposal) {
			this.openNewBooking()
			const valuesById = this.costCentersEnabled ? (this.bookingCostCentersById || {}) : {}
			const { fields, accountMismatch } = proposalBookingForm(proposal, this.accountsById, this.defaultMoneyAccountId, valuesById, this.dimensionsById || {})
			const { allocations, ...rest } = fields
			Object.assign(this.bookingForm, rest)
			if (allocations && this.costCentersEnabled) { this.bookingForm.allocations = allocations }
			this.bookingProposal = proposal
			if (accountMismatch && this.bookingMode === 'simple') {
				showInfo(this.tRaw('Der Vorschlag nennt das Konto {account}. Es passt nicht zur Art dieser Buchung – bitte eine Kategorie wählen oder im Expertenmodus buchen.', { account: this.accountLabel(proposal.accountId) }))
			}
		},

		/**
		 * „Verwerfen“ an einem Buchungsvorschlag (#321), mit Rückfrage. Die
		 * liefernde App sieht ihn danach als verworfen.
		 *
		 * @param {object} proposal Vorschlag aus dem Abschnitt in „Zuzuordnen“
		 */
		async dismissProposal(proposal) {
			if (!await this.askConfirm(this.t('Vorschlag verwerfen'), this.tRaw('Den Vorschlag „{description}“ über {amount} verwerfen? Die liefernde App sieht ihn danach als verworfen.', { description: proposal.description || '', amount: formatMoney(proposal.amountCents / 100) }), this.t('Verwerfen'))) { return }
			try {
				await api.dismissProposal(proposal.id)
				showSuccess(this.t('Vorschlag verworfen.'))
			} catch (e) {
				showError(this.errMsg(e, this.t('Vorschlag konnte nicht verworfen werden')))
			}
			// Auch nach einem Fehler: der Vorschlag kann inzwischen gebucht,
			// verworfen oder zurückgezogen sein (409/404).
			await this.loadTransactions(this.selectedPeriodId)
		},

		/**
		 * Auszahlung einer freigegebenen Auslage (docs/specs/reimbursement-design.md §7):
		 * der normale Buchungsdialog, vorbelegt mit Betrag, Text und Beleg-Referenz.
		 * Konto, Geldkonto und Kostenstelle waehlt, wer bucht. Nach dem Speichern
		 * vermerkt saveBooking() die Ueberweisung am Antrag.
		 *
		 * @param {object} item die Auslage aus ReimbursementsPanel
		 */
		openBookingForReimbursement(item) {
			this.openNewBooking()
			const prefill = reimbursementBookingPrefill(item, clubToday())
			Object.assign(this.bookingForm, prefill)
			this.reimbursementPayment = item
		},

		/**
		 * Vermerkt die Ueberweisung am Antrag, sobald die Buchung steht.
		 *
		 * @param {object} f das Buchungsformular (mit id der gespeicherten Buchung)
		 * @return {Promise<boolean>} true, wenn nichts zu vermerken war oder der Vermerk gelungen ist; false lässt den Dialog offen
		 */
		async recordReimbursementPayout(f) {
			if (!this.reimbursementPayment) { return true }
			try {
				await api.payReimbursement(this.reimbursementPayment.id, f.id, f.date)
				this.reimbursementPayment = null
				this.reimbursementsReloadKey++
				return true
			} catch (e) {
				showError(this.tRaw('Die Buchung steht, aber die Auszahlung ließ sich am Antrag nicht vermerken: {reason}. Mit „Speichern“ versuchen Sie es erneut.', { reason: this.errMsg(e, this.t('unbekannter Fehler')) }))
				return false
			}
		},

		openNewBooking() {
			this.reimbursementPayment = null
			this.bookingPrefill = null
			this.bookingProposal = null
			this.bookingAttachments = []
			this.pendingFiles = []
			this.bookingForm = this.emptyBookingForm()
			this.bookingForm.moneyAccountId = this.defaultMoneyAccountId
			this.showBooking = true
			this.startBookingTour()
		},

		// --- Erste-Buchung-Tour: einmalige Feld-Hervorhebung im Einfach-Modus (Desktop) ---
		startBookingTour() {
			if (this.isMobile || this.bookingMode !== 'simple') { return }
			try { if (localStorage.getItem('vbh_booking_tour_seen') === '1') { return } } catch { return }
			this.bookingTour = { active: true, step: 0 }
			try { localStorage.setItem('vbh_booking_tour_seen', '1') } catch { /* voll/gesperrt – dann eben ohne */ }
		},

		nextTourStep() {
			if (this.bookingTour.step >= 2) { this.endTour(); return }
			this.bookingTour.step++
		},

		endTour() { this.bookingTour = { active: false, step: 0 } },
		// rowFlow ist jetzt Teil von DashboardTab.vue/BookingsTab.vue.
		// --- Mobil: Kontoauswahl-Sheet -------------------------------------
		openAccountPicker(target, tx = null) {
			const titles = {
				category: this.t('Kategorie wählen'),
				money: this.t('Geldkonto wählen'),
				debit: this.t('Sollkonto wählen'),
				credit: this.t('Habenkonto wählen'),
				assign: this.t('Konto / Kategorie zuordnen'),
			}
			// splitline:<index> waehlt das Konto einer Zeile der Aufteilung.
			const title = target.startsWith('splitline:') ? this.t('Konto der Aufteilung wählen') : (titles[target] || this.t('Konto wählen'))
			this.accountPicker = { open: true, target, title, tx }
		},

		closeAccountPicker() {
			this.accountPicker = { open: false, target: null, title: '', tx: null }
		},

		onAccountPicked(opt) {
			const p = this.accountPicker
			if (p.target === 'category') { this.bookingForm.categoryId = opt.id } else if (p.target === 'money') { this.bookingForm.moneyAccountId = opt.id } else if (p.target === 'debit') { this.bookingForm.debitAccountId = opt.id } else if (p.target === 'credit') { this.bookingForm.creditAccountId = opt.id } else if (p.target === 'assign' && p.tx) { this.startAssign(p.tx, opt.id) } else if (p.target && p.target.startsWith('splitline:')) {
				const i = Number(p.target.slice('splitline:'.length))
				const lines = this.splitAssign.open ? this.splitAssign.parts : this.bookingForm.splitLines
				if (lines[i]) {
					lines[i].accountId = opt.id
					// Wie SplitAssignDialog.patch() am Desktop: ein Konto, das keine
					// Kostenstelle trägt, behält keine - sonst ginge eine unsichtbare
					// Verteilung mit und der Server lehnte sie ab.
					if (this.splitAssign.open && lines[i].allocations?.length && !carryingLines([{ accountId: opt.id }], this.accountsById).length) { lines[i].allocations = [] }
				}
			}
			this.pushRecentAccount(opt.id)
			this.closeAccountPicker()
		},

		onAccountPickerSuggest() {
			const p = this.accountPicker
			if (p.target === 'assign' && p.tx) {
				const s = this.suggestionsById[p.tx.id]
				if (s) { this.pushRecentAccount(s.id) }
				this.applySuggestion(p.tx)
			}
			this.closeAccountPicker()
		},

		loadRecentAccounts() {
			try {
				const list = JSON.parse(localStorage.getItem('vbh_recent_accounts') || '[]')
				this.recentAccountIds = Array.isArray(list) ? list : []
			} catch { this.recentAccountIds = [] }
		},

		pushRecentAccount(id) {
			if (!id) { return }
			this.recentAccountIds = [id, ...this.recentAccountIds.filter((x) => x !== id)].slice(0, 5)
			try { localStorage.setItem('vbh_recent_accounts', JSON.stringify(this.recentAccountIds)) } catch { /* voll/gesperrt – dann eben ohne */ }
		},

		// statementRowNet ist jetzt Teil von AccountsTab.vue.
		// Mobil: Konten-Drilldown zurück zur Liste
		closeAccountDetail() {
			this.accountReconcile = false
			this.selectedAccountId = null
			this.statement = null
		},

		// Belege im Buchungsdialog sammeln (mobil wie am Desktop, beim Anlegen
		// wie beim Bearbeiten), der Upload folgt erst mit Buchen/Speichern
		addPendingFiles(event) {
			const known = new Set(this.pendingFiles.map(dateiSchluessel))
			for (const file of this.belegeAnnehmbar(Array.from(event.target.files || []))) {
				// Zweimal dieselbe Datei gewaehlt: sie soll nur einmal dranhaengen.
				if (known.has(dateiSchluessel(file))) { continue }
				known.add(dateiSchluessel(file))
				this.pendingFiles.push(file)
			}
			event.target.value = ''
		},

		/**
		 * Haengt die gesammelten Belege an die eben gespeicherte Buchung. Jede Datei
		 * einzeln, damit eine abgelehnte die uebrigen nicht mitreisst; was nicht
		 * ankommt, bleibt in der Warteliste und laesst sich erneut hochladen.
		 *
		 * @param {number|null} journalId Buchung, an die die Belege gehen
		 * @return {Promise<number>} Anzahl der Dateien, die nicht angekommen sind
		 */
		async uploadPendingFiles(journalId) {
			const files = this.pendingFiles
			if (!journalId || !files.length) { this.pendingFiles = []; return 0 }
			const failed = []
			let lastError = null
			for (const file of files) {
				try {
					if (file.kind === 'link') {
						await api.linkAttachment(journalId, file.fileId)
					} else {
						const fd = new FormData()
						fd.append('file', file)
						await api.uploadAttachment(journalId, fd)
					}
				} catch (e) { failed.push(file); lastError = e }
			}
			this.pendingFiles = failed
			this.afterAttachmentsChanged()
			if (failed.length) {
				showError(this.tRaw('Die Buchung steht, aber diese Belege kamen nicht an: {names} ({grund}). Sie warten weiter im Dialog.', {
					names: failed.map((f) => f.name).join(', '),
					grund: this.errMsg(lastError, this.t('Upload fehlgeschlagen')),
				}))
			}
			return failed.length
		},

		// Mobil: Tippen auf eine Buchungskarte
		openBookingCard(r) {
			if (this.canWrite) {
				this.editBooking(r)
				return
			}
			if (this.attachmentCountMap[r.id]) { this.openQuickViewer(r) }
		},

		// Mobil: Löschen aus dem Bearbeiten-Dialog (die Karten haben keinen
		// eigenen Löschen-Knopf; am Desktop bleibt der Knopf in der Zeile).
		async deleteBookingFromDialog() {
			const id = this.bookingForm.id
			const entryNo = this.bookingForm.entryNo
			if (!id) { return }
			if (!await this.askConfirm(this.t('Buchung löschen'), this.t('Buchung #{n} löschen?', { n: entryNo }))) { return }
			try {
				await api.deleteBooking(id)
				this.closeBooking()
				this.refreshInbox()
				this.afterOwnJournalWrite(this.attachmentsRevision)
				// Umsätze mitladen – siehe removeBooking().
				// loadPeriods() wie beim Speichern: periods[].bookings speist die
				// "Erste Schritte"-Karte (Issue #60).
				await Promise.all([this.loadJournal(), this.loadTransactions(this.selectedPeriodId), this.loadBalances(), this.loadPeriods(), this.reloadStatement()])
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},

		editBooking(r, { folderPanel = false } = {}) {
			if (r.isSplit && !r.splitSide) {
				// Beide Seiten mehrzeilig: diese Form erzeugt die App nirgends
				// (siehe useJournal.js). Der Dialog bildet sie nicht ab und
				// wuerde sie beim Speichern verstuemmeln.
				showError(this.t('Diese Buchung hat auf beiden Seiten mehrere Konten – so eine Buchung kann die App nicht bearbeiten.'))
				return
			}
			this.bookingPrefill = null
			this.bookingProposal = null
			this.bookingForm = { ...this.emptyBookingForm(), id: r.id, entryNo: r.entryNo, date: r.date, documentRef: r.documentRef || '', amount: r.amount, debitAccountId: r.debitAccountId, creditAccountId: r.creditAccountId, description: r.description || '', updatedAt: r.updatedAt || null, comment: r.comment || '', originalComment: r.comment || '' }
			if (r.isSplit) {
				this.loadSplitIntoForm(r)
			} else {
				const m = this.mapToSimple(r.debitAccountId, r.creditAccountId)
				if (m) {
					Object.assign(this.bookingForm, m)
					this.bookingMode = 'simple'
				} else {
					this.bookingMode = 'expert'
				}
			}
			// Kostenstellen der Zeilen ins Formular (nur bei eingeschaltetem Modul
			// liefert das Journal sie mit).
			for (const l of r.lines || []) {
				if (l.allocations && l.allocations.length) { this.bookingForm.allocations[l.accountId] = l.allocations.map((a) => ({ ...a })) }
			}
			this.loadAttachments(r.id)
			this.bookingForceFolderPanel = folderPanel
			this.showBooking = true
		},

		/**
		 * Uebernimmt eine bestehende Splittbuchung ins Formular: die einzelne
		 * Zeile wird zur festen Seite, die mehrzeilige zur Aufteilung.
		 */
		loadSplitIntoForm(r) {
			const side = r.splitSide // 'credit' = Habenseite ist aufgeteilt
			const fixed = (r.lines || []).find((l) => (side === 'credit' ? l.debitCents : l.creditCents) > 0)
			const parts = (r.lines || []).filter((l) => (side === 'credit' ? l.creditCents : l.debitCents) > 0)
			const f = this.bookingForm
			f.splitMode = true
			f.splitSide = side
			f.splitLines = parts.map((l) => ({
				uid: newUid(),
				accountId: l.accountId,
				amount: (side === 'credit' ? l.creditCents : l.debitCents) / 100,
			}))
			// Der Einfach-Modus passt, wenn die feste Seite ein Geldkonto ist und
			// auf der Seite steht, die zur Buchungsart gehoert - sonst Experte.
			const fixedAccount = fixed ? this.accountsById[fixed.accountId] : null
			const isMoney = fixedAccount && (fixedAccount.isBank || fixedAccount.type === 'asset')
			if (isMoney) {
				this.bookingMode = 'simple'
				f.kind = side === 'credit' ? 'income' : 'expense'
				f.moneyAccountId = fixed.accountId
			} else {
				this.bookingMode = 'expert'
				if (side === 'credit') { f.debitAccountId = fixed ? fixed.accountId : null } else { f.creditAccountId = fixed ? fixed.accountId : null }
			}
		},

		closeBooking() { this.reimbursementPayment = null; this.bookingPrefill = null; this.bookingProposal = null; this.showBooking = false; this.bookingForceFolderPanel = false; this.bookingForm = this.emptyBookingForm(); this.bookingAttachments = []; this.pendingFiles = []; this.endTour() },
		/**
		 * Prueft das Formular und baut die Nutzlast der zweizeiligen Buchung.
		 *
		 * @return {object|null} null, wenn eine Meldung gezeigt wurde
		 */
		buildSimplePayload() {
			const f = this.bookingForm
			if (this.bookingMode === 'simple') {
				if (!f.date || !f.amount || !f.categoryId || !f.moneyAccountId) { showError(this.t('Datum, Betrag, Kategorie und Geldkonto sind Pflicht.')); return null }
				if (f.categoryId === f.moneyAccountId) { showError(this.t('Kategorie und Geldkonto müssen unterschiedlich sein.')); return null }
				const d = this.deriveSimpleAccounts()
				f.debitAccountId = d.debit
				f.creditAccountId = d.credit
			}
			if (!f.date || !f.debitAccountId || !f.creditAccountId || !f.amount) { showError(this.t('Datum, Soll, Haben und Betrag sind Pflicht.')); return null }
			if (f.debitAccountId === f.creditAccountId) { showError(this.t('Soll- und Habenkonto müssen unterschiedlich sein.')); return null }
			return { date: f.date, description: f.description, documentRef: f.documentRef || null, debitAccountId: f.debitAccountId, creditAccountId: f.creditAccountId, amount: Number(f.amount) }
		},

		/**
		 * Dasselbe fuer die Splittbuchung. Die Pruefungen hier sind die
		 * bedienfreundliche Vorstufe; verbindlich prueft
		 * JournalService::validateLines() im Backend.
		 *
		 * @return {object|null} null, wenn eine Meldung gezeigt wurde
		 */
		buildSplitPayload() {
			const f = this.bookingForm
			if (!f.date || !f.amount) { showError(this.t('Datum und Gesamtbetrag sind Pflicht.')); return null }
			if (!this.splitFixedAccountId()) {
				showError(this.bookingMode === 'simple' ? this.t('Das Geldkonto fehlt.') : this.t('Das Konto der festen Seite fehlt.'))
				return null
			}
			const rows = (f.splitLines || []).filter((l) => l.accountId || l.amount)
			if (rows.length < 2) { showError(this.t('Eine Aufteilung braucht mindestens zwei Zeilen.')); return null }
			if (rows.some((l) => !l.accountId)) { showError(this.t('Jeder Zeile der Aufteilung fehlt noch ein Konto.')); return null }
			if (rows.some((l) => !(Number(l.amount) > 0))) { showError(this.t('Jede Zeile der Aufteilung braucht einen Betrag größer als 0.')); return null }
			const rest = splitRemainder(f.amount, rows)
			if (!splitBalanced(f.amount, rows)) {
				showError(rest > 0
					? this.t('Die Aufteilung geht nicht auf – es fehlen noch {amount}.', { amount: formatMoney(rest) })
					: this.t('Die Aufteilung übersteigt den Gesamtbetrag um {amount}.', { amount: formatMoney(-rest) }))
				return null
			}
			f.splitLines = rows
			return {
				date: f.date,
				description: f.description,
				documentRef: f.documentRef || null,
				lines: this.buildSplitPayloadLines(),
			}
		},

		/**
		 * Der Bericht "Kostenstellen" existiert nur bei eingeschaltetem Modul.
		 * Wer per Direktlink dort landet, kommt zur Auswertung - aber erst, wenn
		 * die Einstellungen gelesen sind (vorher ist "aus" nur die Vorgabe).
		 *
		 * @return {boolean} ob die Ansicht verlassen wurde
		 */
		leaveDisabledAllocationView() {
			if (this.reportView !== 'allocations' || !this.costCentersKnown || this.costCentersEnabled) { return false }
			this.reportView = 'summary'
			return true
		},

		/**
		 * Ergaenzt die Nutzlast um die Kostenstellen (Issue #7). Bei
		 * ausgeschaltetem Modul bleibt sie exakt wie bisher - das Backend laesst
		 * eine vorhandene Verteilung dann stehen. Eingeschaltet geht immer die
		 * Zeilenform hinaus, jede Zeile mit `allocations` (auch leer = keine).
		 *
		 * @param {object} payload aus buildSimplePayload()/buildSplitPayload()
		 * @return {object|null} null, wenn eine Meldung gezeigt wurde
		 */
		withCostCenters(payload) {
			if (!this.costCentersEnabled) { return payload }
			const f = this.bookingForm
			const carrying = carryingLines(bookingLines(f, this.bookingMode), this.accountsById)
			const problem = firstAllocationError(carrying, f.allocations, this.bookingCostCentersById)
			if (problem) {
				const line = carrying.find((l) => l.accountId === problem.accountId)
				const dimensionId = allocationErrorDimension(line?.amount, (f.allocations || {})[problem.accountId], this.bookingCostCentersById)
				showError(allocationProblemText(this.bookingDimensions, dimensionId, 'section'))
				return null
			}
			if (this.requiredGapBlocks(carrying.map((l) => ({ ...l, allocations: (f.allocations || {})[l.accountId] })))) { return null }
			const lines = payload.lines ?? [
				{ accountId: payload.debitAccountId, debit: payload.amount, credit: 0 },
				{ accountId: payload.creditAccountId, debit: 0, credit: payload.amount },
			]
			return {
				date: payload.date,
				description: payload.description,
				documentRef: payload.documentRef,
				lines: withAllocations(lines, f.allocations, carrying.map((l) => l.accountId)),
			}
		},

		async saveBooking() {
			if (this.bookingSaving) { return }
			const f = this.bookingForm
			// Abgeschlossener Zeitraum: nur der Kommentar ist noch aenderbar.
			const commentOnly = this.bookingLocked
			const basePayload = commentOnly ? null : (f.splitMode ? this.buildSplitPayload() : this.buildSimplePayload())
			if (!commentOnly && !basePayload) { return }
			const payload = basePayload ? this.withCostCenters(basePayload) : null
			if (!commentOnly && !payload) { return }
			this.bookingSaving = true
			const revision = this.attachmentsRevision
			let wrote = false
			// Anlegen aus einem Buchungsvorschlag (#321): danach Vorschläge und
			// Chips neu laden; ein 409 heißt dann, der Vorschlag ist nicht mehr offen.
			const proposalCreate = !commentOnly && !f.id && !!this.bookingProposal
			try {
				if (commentOnly) {
					await this.saveBookingComment(f.id, f.updatedAt)
				} else if (f.id) {
					const { data } = await api.updateBooking(f.id, { ...payload, updatedAt: f.updatedAt || null })
					wrote = true
					// Neuer Stand sofort ins Formular: scheitert der Kommentar, soll
					// ein erneuter Klick nicht an der eigenen Aenderung (409) haengen.
					f.updatedAt = data.updatedAt || null
					f.updatedAt = await this.saveBookingComment(f.id, f.updatedAt)
					// Belege, die im Dialog angehängt oder aus dem Ordner gewählt
					// wurden, gehen erst jetzt an den Server. Was nicht ankommt,
					// bleibt in der Warteliste, der Dialog bleibt offen - ein
					// weiterer Klick auf Speichern versucht es erneut.
					// Ebenso die zum Lösen/Löschen markierten Belege.
					const removeFailed = await this.removeMarkedAttachments()
					const uploadFailed = this.pendingFiles.length ? await this.uploadPendingFiles(f.id) : 0
					if (removeFailed || uploadFailed) {
						await this.loadAttachments(f.id)
						await Promise.all([this.loadJournal(), this.loadBalances(), this.loadPeriods(), this.loadSphereReport(), this.reloadStatement()])
						return
					}
					if (!await this.recordReimbursementPayout(f)) {
						await Promise.all([this.loadJournal(), this.loadBalances(), this.loadPeriods(), this.loadSphereReport(), this.reloadStatement()])
						return
					}
				} else {
					// Aus einem Buchungsvorschlag (#321): seine id geht mit, der
					// Server markiert ihn in derselben Transaktion als gebucht.
					// Der Stand (updatedAt beim Öffnen) geht mit: hat die liefernde
					// App den Vorschlag seitdem ersetzt, antwortet der Server 409.
					const { data } = await api.createBooking(this.bookingProposal
						? { ...payload, proposalId: this.bookingProposal.id, proposalVersion: this.bookingProposal.updatedAt }
						: payload)
					wrote = true
					// Ab hier gilt der Vorschlag als gebucht; ein weiterer Klick wird
					// zum Bearbeiten (f.id) und darf die id nicht noch einmal schicken.
					this.bookingProposal = null
					// Ab hier existiert die Buchung: scheitert danach Kommentar oder
					// Beleg-Upload, macht ein erneuter Klick daraus ein Bearbeiten
					// statt einer zweiten Buchung.
					Object.assign(f, { id: data.id, entryNo: data.entryNo, updatedAt: data.updatedAt || null })
					f.updatedAt = await this.saveBookingComment(data.id, f.updatedAt)
					if (await this.uploadPendingFiles(data && data.id)) {
						// Die Buchung steht, nur die Belege fehlen: aus dem Anlegen
						// wird das Bearbeiten dieser Buchung. So legt ein weiterer
						// Klick keine zweite Buchung an und die haengengebliebenen
						// Dateien lassen sich im offenen Dialog erneut hochladen.
						this.bookingForm = { ...f }
						await this.loadAttachments(data.id)
						await Promise.all([this.loadJournal(), this.loadBalances(), this.loadPeriods(), this.loadSphereReport(), this.reloadStatement(), this.loadTransactions(this.selectedPeriodId)])
						return
					}
					// Die Buchung steht: scheitert der Vermerk am Antrag, wird aus dem Anlegen das
					// Bearbeiten dieser Buchung - ein weiterer Klick legt keine zweite an.
					if (!await this.recordReimbursementPayout(f)) {
						this.bookingForm = { ...f }
						await Promise.all([this.loadJournal(), this.loadBalances(), this.loadPeriods(), this.loadSphereReport(), this.reloadStatement(), this.loadTransactions(this.selectedPeriodId)])
						return
					}
				}
				showSuccess(this.t('Buchung gespeichert.'))
				this.closeBooking()
				// reloadStatement() muss mit: wird aus dem Kontoauszug heraus
				// bearbeitet, stuenden Beschreibung, Gegenkonto und laufender
				// Saldo dort sonst bis zum naechsten Kontowechsel veraltet da.
				// Ohne offenen Auszug tut der Aufruf nichts. loadTransactions():
				// nach dem Anlegen aus einem Vorschlag (#321) verschwindet er aus
				// dem Abschnitt und aus den Chips.
				await Promise.all([this.loadJournal(), this.loadBalances(), this.loadPeriods(), this.loadSphereReport(), this.reloadStatement(), ...(proposalCreate ? [this.loadTransactions(this.selectedPeriodId)] : [])])
			} catch (e) {
				// Die Buchung aus dem Vorschlag steht schon, gescheitert ist ein
				// späterer Schritt (etwa der Kommentar): der Vorschlag ist gebucht
				// und soll aus Abschnitt und Chips verschwinden.
				if (proposalCreate && wrote) { await this.loadTransactions(this.selectedPeriodId) }
				if (e?.response?.status === 409 && proposalCreate && !wrote) {
					// Der Vorschlag ist nicht mehr offen (inzwischen gebucht,
					// verworfen oder zurückgezogen) oder wurde über die
					// Schnittstelle ersetzt - keine Buchung angelegt.
					showError(this.errMsg(e, this.t('Buchung konnte nicht gespeichert werden')))
					this.closeBooking()
					await this.loadTransactions(this.selectedPeriodId)
					return
				}
				if (e?.response?.status === 409) {
					showError(this.t('Diese Buchung wurde zwischenzeitlich von einer anderen Person geändert. Die Ansicht wurde aktualisiert – bitte erneut bearbeiten.'))
					this.closeBooking()
					await Promise.all([this.loadJournal(), this.loadBalances(), this.reloadStatement()])
					return
				}
				showError(this.errMsg(e, this.t('Buchung konnte nicht gespeichert werden')))
			} finally {
				this.bookingSaving = false
				if (wrote) { this.afterOwnJournalWrite(revision) }
			}
		},

		/**
		 * Speichert den Kommentar der Buchung ueber seinen eigenen Endpunkt -
		 * nur wenn er sich geaendert hat. Der Endpunkt prueft den Zeitraum
		 * nicht, deshalb geht das auch im abgeschlossenen Geschaeftsjahr.
		 *
		 * @param {number} id Buchung
		 * @param {string|null} updatedAt Stand fuer das optimistische Locking
		 * @return {Promise<string|null>} neuer updatedAt-Stand
		 */
		async saveBookingComment(id, updatedAt) {
			const f = this.bookingForm
			if ((f.comment || '').trim() === (f.originalComment || '').trim()) { return updatedAt || null }
			const { data } = await api.updateBookingComment(id, f.comment || null, updatedAt)
			f.originalComment = data.comment || ''
			return data.updatedAt || null
		},

		async removeBooking(r) {
			if (!await this.askConfirm(this.t('Buchung löschen'), this.t('Buchung #{n} löschen?', { n: r.entryNo }))) { return }
			// loadTransactions() muss mit: stammte die Buchung aus einem Bankumsatz,
			// steht dieser jetzt wieder unter „Zuzuordnen" (siehe
			// JournalService::releaseBankTransaction()). Ohne das Nachladen bliebe
			// die Liste samt Zähler bis zum nächsten Neuladen veraltet.
			// loadPeriods() muss ebenfalls mit: periods[].bookings speist die
			// "Erste Schritte"-Karte, die sonst die geloeschte Buchung
			// weiterzaehlt (Issue #60).
			try { await api.deleteBooking(r.id); this.refreshInbox(); this.afterOwnJournalWrite(this.attachmentsRevision); await Promise.all([this.loadJournal(), this.loadTransactions(this.selectedPeriodId), this.loadBalances(), this.loadSphereReport(), this.loadPeriods(), this.reloadStatement()]) } catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},

		// --- Konten ---
		// Eigene Wrapper um useAccounts (accountsLoad/accountsSeedDefaults), da hier
		// zusätzlich das lokale openingForm nachgezogen bzw. eine Erfolgsmeldung gezeigt wird.
		async loadAccounts() {
			const data = await this.accountsLoad()
			if (!data) { return }
			const form = {}
			for (const acc of data) { form[acc.id] = { amount: acc.openingBalance || 0, date: acc.openingDate || '' } }
			this.openingForm = form
		},

		// template: Kontenrahmen-Vorlage aus dem Start-Assistenten (Issue #4). Der
		// Knopf im Konten-Tab ruft ohne Vorlage auf (dort käme sonst das Klick-Ereignis an).
		async seedAccounts(template) {
			const key = typeof template === 'string' && template !== 'standard' ? template : undefined
			try {
				await this.accountsSeedDefaults(key)
				await this.loadAccounts()
				showSuccess(key ? this.t('Kontenrahmen angelegt.') : this.t('Standard-Kontenrahmen angelegt.'))
			} catch (e) { showError(this.errMsg(e, this.t('Anlegen fehlgeschlagen'))) }
		},

		openNewAccount() {
			this.accountEditId = null
			const parent = this.selectedAccount
			this.newAccount = {
				number: '',
				name: '',
				shortName: '',
				description: '',
				type: parent ? parent.type : 'income',
				category: parent ? (parent.category || '') : '',
				isBank: false,
				// Ein neues Geldkonto zaehlt in die Kopfzeile, bis jemand es
				// abwaehlt - dieselbe Vorgabe wie im Backend.
				countInTotal: true,
				parentId: this.selectedAccountId || null,
				sphere: parent ? (parent.sphere || '') : '',
				reserveKind: parent ? (parent.reserveKind || '') : '',
				// IBAN wird bewusst NICHT vom Ueberkonto uebernommen: sie
				// identifiziert genau ein Bankkonto und darf nicht an zwei
				// Konten haengen.
				iban: '',
				paypalEmail: '',
				// Kostenstelle dagegen schon: ein Unterkonto gehoert in aller
				// Regel zum selben Projekt wie sein Ueberkonto.
				costCenterId: parent ? (parent.costCenterId || null) : null,
			}
			this.showAccount = true
		},

		openEditAccount(acc) {
			this.accountEditId = acc.id
			this.newAccount = {
				number: acc.number,
				name: acc.name,
				shortName: acc.shortName || '',
				description: acc.description || '',
				type: acc.type,
				category: acc.category || '',
				isBank: !!acc.isBank,
				// Altbestand ohne gesetztes Feld zaehlt mit (Spaltenvorgabe).
				countInTotal: acc.countInTotal !== false,
				requiredDimensionIds: [...requiredDimensionIdsOf(acc, this.defaultDimension)],
				parentId: acc.parentId || null,
				sphere: acc.sphere || '',
				reserveKind: acc.reserveKind || '',
				iban: acc.iban || '',
				paypalEmail: acc.paypalEmail || '',
				costCenterId: acc.costCenterId || null,
				// Altbestand ohne gesetztes Feld gilt als aktiv.
				active: acc.active !== false,
			}
			this.showAccount = true
		},

		closeAccount() { this.showAccount = false; this.accountEditId = null },
		// f kommt jetzt als @save-Payload von AccountDialog.vue (eigene lokale
		// Formularkopie dort, kein direktes Mutieren von this.newAccount mehr).
		async saveAccount(f) {
			if (!f.number || !f.name) { showError(this.t('Nummer und Bezeichnung sind Pflicht.')); return }
			try {
				if (this.accountEditId) {
					await api.updateAccount(this.accountEditId, {
						number: f.number,
						name: f.name,
						// Leerstring löscht Kurzname und Beschreibung (null hieße „unverändert“)
						shortName: f.shortName || '',
						description: f.description || '',
						type: f.type,
						// Leerstring statt null: der Controller verwirft null-Werte,
						// eine geleerte Kategorie wuerde sonst nicht geloescht (Issue #59).
						category: f.category || '',
						isBank: f.isBank,
						countInTotal: !!f.countInTotal,
						// Nur bei eingeschaltetem Modul mitschicken: der Dialog zeigt den
						// Schalter sonst nicht, und null hiesse fuer den Server "unveraendert".
						...(this.costCentersEnabled ? { requiredDimensionIds: f.requiredDimensionIds || [] } : {}),
						parentId: f.parentId || 0,
						sphere: f.sphere || '',
						reserveKind: f.reserveKind || '',
						// Leerstring statt null: der Controller verwirft null-Werte,
						// eine geleerte IBAN wuerde sonst nicht geloescht.
						iban: f.iban || '',
						// Wie bei der IBAN: Leerstring loescht die PayPal-Adresse.
						paypalEmail: f.paypalEmail || '',
						// 0 statt null aus demselben Grund: null hiesse
						// "unveraendert", 0 loest die Zuordnung.
						costCenterId: f.costCenterId || 0,
						active: !!f.active,
					})
				} else {
					// active bleibt hier aussen vor: ein neu angelegtes Konto ist
					// immer aktiv, der Schalter erscheint erst beim Bearbeiten.
					// requiredDimensionIds geht nur bei eingeschaltetem Kostenstellen-Modul
					// mit (unten), sonst bleibt der Request wie vor der Funktion.
					// eslint-disable-next-line no-unused-vars -- active und requiredDimensionIds werden bewusst nur herausdestrukturiert, um sie aus rest auszuschliessen
					const { active, requiredDimensionIds, ...rest } = f
					await api.createAccount({ ...rest, parentId: f.parentId || null, sphere: f.sphere || null, reserveKind: f.reserveKind || null, iban: f.iban || null, paypalEmail: f.paypalEmail || null, costCenterId: f.costCenterId || null, ...(this.costCentersEnabled ? { requiredDimensionIds: requiredDimensionIds || [] } : {}) })
				}
				this.showAccount = false
				this.accountEditId = null
				this.newAccount = { number: '', name: '', type: 'income', category: '', isBank: false, countInTotal: true, parentId: null, sphere: '', reserveKind: '', iban: '', paypalEmail: '', costCenterId: null }
				await Promise.all([this.loadAccounts(), this.loadBalances(), this.loadSphereReport()])
				showSuccess(this.t('Konto gespeichert.'))
			} catch (e) { showError(this.errMsg(e, this.t('Konto konnte nicht gespeichert werden'))) }
		},

		async deleteAccount(acc) {
			if (!await this.askConfirm(this.t('Konto löschen'), this.tRaw('Konto "{number} {name}" löschen?', { number: acc.number, name: acc.name }))) { return }
			try {
				await api.deleteAccount(acc.id)
				if (this.selectedAccountId === acc.id) { this.selectedAccountId = null; this.statement = null }
				await Promise.all([this.loadAccounts(), this.loadBalances(), this.loadSphereReport()])
			} catch (e) { showError(this.errMsg(e, this.t('Löschen fehlgeschlagen'))) }
		},

		async saveOpening(acc) {
			const form = this.openingForm[acc.id] || { amount: 0, date: '' }
			try {
				await api.setOpening(acc.id, Number(form.amount) || 0, form.date || null)
				await Promise.all([this.loadAccounts(), this.loadBalances(), this.loadSphereReport()])
				if (this.selectedAccountId === acc.id) { await this.loadStatement(acc.id) }
				showSuccess(this.tRaw('Eröffnungssaldo für {name} gespeichert.', { name: acc.name }))
			} catch (e) { showError(this.errMsg(e, this.t('Eröffnungssaldo konnte nicht gespeichert werden'))) }
		},

		// --- Auswertung ---
		// loadBalances kommt aus setup() (useBalances).

		// --- Berichte / Kostenstellen ---
		async loadReport() {
			try {
				const { data } = await api.costCenterReport(this.selectedPeriodId)
				this.reportData = data
				if (this.selectedCCCode !== false && !data.costCenters.some((c) => c.code === this.selectedCCCode)) { this.selectedCCCode = false }
			} catch (e) { showError(this.errMsg(e, this.t('Bericht konnte nicht geladen werden'))) }
		},

		selectCC(cc) { this.selectedCCCode = cc.code; this.renameName = cc.name; this.ccExpanded = {} },
		isCCSelected(cc) { return this.selectedCCCode !== false && cc.code === this.selectedCCCode },
		// Eigener Wrapper um useBalances.loadSphereReport (balancesLoadSphereReport),
		// da hier zusätzlich die lokale Sphären-Auswahl (Reports-Tab) zurückgesetzt wird.
		async loadSphereReport() {
			const data = await this.balancesLoadSphereReport()
			if (data && this.selectedSphereCode !== false && !data.spheres.some((s) => s.code === this.selectedSphereCode)) { this.selectedSphereCode = false }
		},

		selectSphere(s) { this.selectedSphereCode = s.code },
		isSphereSelected(s) { return this.selectedSphereCode !== false && s.code === this.selectedSphereCode },
		async toggleCCAccount(accountId) {
			if (!accountId) { return }
			const open = !this.ccExpanded[accountId]
			this.ccExpanded[accountId] = open
			if (open && !this.ccBookings[accountId]) {
				try { const { data } = await api.accountJournal(accountId, false, this.selectedPeriodId); this.ccBookings[accountId] = data.rows } catch (e) { showError(this.errMsg(e, this.t('Buchungen konnten nicht geladen werden'))) }
			}
		},

		async saveRename() {
			const cc = this.selectedCC
			if (!cc || !cc.code) { return }
			try { await api.renameCostCenter(cc.code, this.renameName); await this.loadReport(); showSuccess(this.t('Auswertungsgruppe umbenannt.')) } catch (e) { showError(this.errMsg(e, this.t('Umbenennen fehlgeschlagen'))) }
		},

		// --- Finanzplan / Budget ---
		async loadBudget() {
			// Die Quelle dieser Anfrage – die Auswahl kann sich ändern, bevor die Antwort da ist.
			const source = this.budgetSource
			try {
				const { data } = await api.budget(this.selectedPeriodId, this.budgetCompare, this.budgetCompareBasis, source)
				this.budgetData = data
				await this.loadBudgetSnapshots()
			} catch (e) {
				showError(this.errMsg(e, this.t('Finanzplan konnte nicht geladen werden')))
				// Gewählter Wert inzwischen gelöscht (404): zurück auf die
				// Buchungen des Zeitraums, statt bei jedem Laden zu scheitern.
				// Nur, wenn diese Anfrage eine Quelle hatte und sie noch gewählt
				// ist – eine späte Antwort darf keine neuere Auswahl zurücksetzen.
				if (source !== null && this.budgetSource === source && e?.response?.status === 404) {
					this.budgetSource = null
					await this.loadBudget()
				}
			}
		},

		setBudgetCompare({ compare, basis }) {
			this.budgetCompare = compare
			this.budgetCompareBasis = basis
			this.loadBudget()
		},

		setBudgetSource(source) {
			this.budgetSource = source ?? null
			this.loadBudget()
		},

		// saveBudget/toggleBudgetNote/saveBudgetSnapshot/deleteBudgetSnapshot
		// und das Anlegen des nächsten Zeitraums sind Teil von ReportsTab.vue.

		// --- Finanzplan-Stände (Snapshots) ---
		async loadBudgetSnapshots() {
			try {
				const { data } = await api.budgetSnapshots(this.selectedPeriodId)
				this.budgetSnapshots = data
			} catch (e) { showError(this.errMsg(e, this.t('Plan-Stände konnten nicht geladen werden'))) }
		},

		async openSnapshot(snap) {
			try {
				const { data } = await api.budgetSnapshot(snap.id)
				this.snapshotView = { open: true, data }
			} catch (e) { showError(this.errMsg(e, this.t('Plan-Stand konnte nicht geladen werden'))) }
		},

		closeSnapshot() { this.snapshotView = { open: false, data: null } },

		// --- Berechtigungen ---
		async loadMe() {
			const data = await this.authLoadMe()
			if (!this.visibleTabs.some((t) => t.id === this.activeTab)) {
				this.activeTab = this.visibleTabs.length ? this.visibleTabs[0].id : 'dashboard'
			}
			if (data.role === 'revisor') {
				try { this.revisorIntroDismissed = localStorage.getItem('vbh_revisor_intro_dismissed') === '1' } catch { this.revisorIntroDismissed = false }
			}
		},

		dismissRevisorIntro() {
			this.revisorIntroDismissed = true
			try { localStorage.setItem('vbh_revisor_intro_dismissed', '1') } catch { /* voll/gesperrt – dann eben ohne */ }
		},

		// --- Hilfe-Modal --------------------------------------------------
		openHelp(topic = null) {
			this.helpForcedTopic = topic
			this.showHelp = true
		},

		closeHelp() {
			this.showHelp = false
			this.helpForcedTopic = null
		},

		// --- Setup-Checkliste: Sprung zur jeweiligen Aktion ----------------
		// Ziele der Erste-Schritte-Checkliste (SetupChecklist.vue): 'settings:<id>'
		// verlaesst die App zur Nextcloud-Einstellungsseite auf dem genannten
		// Abschnitt, 'reports:<view>' wechselt in den Berichte-Tab auf die
		// genannte Auswertung - beides, weil die Zuordnung selbst seit
		// NAVIGATION-KONZEPT.md Abschnitt 4 teils nicht mehr in den Einstellungen
		// liegt (z. B. Sphären → Bericht „Sphären").
		onSetupNavigate(action) {
			if (action === 'accounts') { this.activeTab = 'accounts' } else if (action === 'booking') { this.openNewBooking() } else if (action.startsWith('settings:')) { window.location.href = this.settingsUrl(action.slice('settings:'.length)) } else if (action.startsWith('reports:')) { this.activeTab = 'reports'; this.reportView = action.slice('reports:'.length) }
		},

		errMsg,
		// Chart-Rendering (Monatschart) ist jetzt Teil von DashboardTab.vue.
	},
}
</script>
