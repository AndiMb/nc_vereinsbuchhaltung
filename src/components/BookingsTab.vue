<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div class="vbh-subtabs">
				<button :class="{ active: bookingView === 'journal' }" @click="$emit('update:booking-view', 'journal')">
					{{ t('Alle Buchungen') }}
				</button>
				<button :class="{ active: bookingView === 'unassigned' }" @click="$emit('update:booking-view', 'unassigned')">
					{{ t('Zuzuordnen') }}
					<span v-if="unassignedCount > 0" class="vbh-badge vbh-badge--alert">{{ unassignedCount }}</span>
				</button>
				<button :class="{ active: bookingView === 'openitems' }" @click="$emit('update:booking-view', 'openitems')">
					{{ t('Offene Posten') }}
					<span
						v-if="overdueOpenItemsCount > 0"
						class="vbh-badge vbh-badge--alert"
						:title="n('%n überfälliger offener Posten', '%n überfällige offene Posten', overdueOpenItemsCount)">{{ overdueOpenItemsCount }}</span>
				</button>
				<button v-if="reimbursementsVisible" :class="{ active: bookingView === 'reimbursements' }" @click="$emit('update:booking-view', 'reimbursements')">
					{{ t('Auslagen') }}
				</button>
				<button v-if="canWrite && donationsVisible" :class="{ active: bookingView === 'donations' }" @click="$emit('update:booking-view', 'donations')">
					{{ t('Spenden') }}
				</button>
				<button v-if="canWrite" :class="{ active: bookingView === 'rules' }" @click="$emit('update:booking-view', 'rules')">
					{{ t('Regeln') }}
				</button>
			</div>
			<!-- Mobil teilen sich Unterreiter und Aktionen eine Zeile; CSV und
			     Import passen dort nur gesammelt in ein Menü. -->
			<div v-if="isMobile && (bookingView === 'journal' || canWrite)" class="vbh-sectiontop-actions">
				<NcActions :ariaLabel="t('Weitere Aktionen')" :forceMenu="true">
					<NcActionLink
						v-if="bookingView === 'journal'"
						:href="exportJournalUrl"
						download=""
						@click="exportJournal">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDownload" :size="20" />
						</template>
						{{ t('Journal als CSV exportieren') }}
					</NcActionLink>
					<NcActionButton v-if="canWrite" closeAfterClick @click="openImport">
						<template #icon>
							<NcIconSvgWrapper :path="mdiUpload" :size="20" />
						</template>
						{{ t('Umsätze importieren') }}
					</NcActionButton>
				</NcActions>
			</div>
			<div v-else-if="!isMobile" class="vbh-sectiontop-actions">
				<a
					v-if="bookingView === 'journal'"
					:href="exportJournalUrl"
					download
					class="vbh-export-btn"
					:title="t('Journal als CSV exportieren')"
					@click="exportJournal"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> CSV</a>
				<NcButton v-if="canWrite" variant="secondary" @click="openImport">
					<template #icon>
						<NcIconSvgWrapper :path="mdiUpload" :size="18" />
					</template>
					{{ t('Umsätze importieren') }}
				</NcButton>
			</div>
		</div>

		<!-- Die Auslagen haben ihre eigene Suche und ihre eigenen Filter (ReimbursementsPanel). -->
		<div v-if="bookingView !== 'reimbursements' && bookingView !== 'donations'" class="vbh-filterbar">
			<!-- Bewusst ohne v-model: ein reaktiver Wert würde bei jedem Tastendruck
			     die ganze Komponente samt Journal-Tabelle neu rendern. Gefiltert wird
			     erst über den entprellten bookingSearch (onSearchInput). -->
			<input
				ref="searchField"
				type="search"
				:placeholder="t('Suche (Text oder Betrag)…')"
				:title="t('Sucht in Text und Nummer; eine Zahl wie 12,50 findet auch Buchungen über genau diesen Betrag.')"
				class="vbh-search"
				@input="onSearchInput">
			<!-- Mobil: Konto und „nur ohne Beleg“ erst auf Tipp; hervorgehoben,
			     solange ein Filter greift, damit eine gefilterte Liste auffällt. -->
			<NcButton
				v-if="isMobile && bookingView === 'journal'"
				class="vbh-filter-toggle"
				:variant="journalFilterActive ? 'primary' : 'tertiary'"
				:aria-label="journalFilterActive ? t('Filter (aktiv)') : t('Filter')"
				:title="journalFilterActive ? t('Filter (aktiv)') : t('Filter')"
				:aria-expanded="String(filtersOpen)"
				@click="filtersOpen = !filtersOpen">
				<template #icon>
					<NcIconSvgWrapper :path="mdiFilterVariant" :size="20" />
				</template>
			</NcButton>
			<NcSelect
				v-if="bookingView === 'journal' && (!isMobile || filtersOpen)"
				v-model="bookingFilterAccountOption"
				:options="accountFilterOptions"
				:filterBy="accountFilterBy"
				:selectable="isSelectableOption"
				label="label"
				:clearable="true"
				:placeholder="t('Konto filtern')"
				class="vbh-filter-select"
				@search="bookingFilterSearch = $event">
				<!-- Kategorie-Überschriften sind hier echte Filter („alle Konten der
				     Kategorie“) und werden deshalb als wählbare Gruppenzeile gezeichnet.
				     NcEllipsisedOption ist die Standarddarstellung von NcSelect
				     (Ellipsis + Hervorhebung des Suchbegriffs). -->
				<template #option="opt">
					<span v-if="opt.isCategory" class="vbh-select-group">
						<NcEllipsisedOption :name="opt.label" :search="bookingFilterSearch" />
						<span class="vbh-select-group-hint">{{ t('(alle)') }}</span>
					</span>
					<NcEllipsisedOption v-else :name="opt.label" :search="bookingFilterSearch" />
				</template>
			</NcSelect>
			<!-- Nur an einem Konto mit Unterkonten: der Filter trifft sonst genau ein
			     Konto, der Gliederungsbericht rechnet ein Oberkonto aber samt
			     Unterkonten (Issue #326). -->
			<label
				v-if="bookingView === 'journal' && filterAccountHasChildren && (!isMobile || filtersOpen)"
				class="vbh-checkinline"
				:title="t('Auch die Buchungen aller Unterkonten dieses Kontos zeigen')">
				<input
					type="checkbox"
					:checked="filterIncludeSub"
					@change="$emit('update:filter-include-sub', $event.target.checked)">
				{{ t('inkl. Unterkonten') }}
			</label>
			<!-- Buchungsdatum von/bis, beide Tage eingeschlossen (Issue #328). Steht wie
			     der Kontofilter in der URL; der Sprung aus dem visuellen
			     Gliederungsbericht setzt „bis“ auf das Ende des Stand-Monats. -->
			<div
				v-if="bookingView === 'journal' && (!isMobile || filtersOpen)"
				class="vbh-filter-dates"
				role="group"
				:aria-label="t('Buchungsdatum')">
				<label class="vbh-filter-date">{{ t('Von') }}
					<input
						type="date"
						:value="filterFrom || ''"
						:max="filterTo || null"
						@change="onDateFilterInput('update:filter-from', $event.target.value)">
				</label>
				<label class="vbh-filter-date">{{ t('Bis') }}
					<input
						type="date"
						:value="filterTo || ''"
						:min="filterFrom || null"
						@change="onDateFilterInput('update:filter-to', $event.target.value)">
				</label>
				<NcButton
					v-if="filterFrom || filterTo"
					variant="tertiary"
					:aria-label="t('Datumsfilter aufheben')"
					:title="t('Datumsfilter aufheben')"
					@click="clearDateFilter">
					<template #icon>
						<NcIconSvgWrapper :path="mdiClose" :size="20" />
					</template>
				</NcButton>
			</div>
			<label v-if="bookingView === 'journal' && (!isMobile || filtersOpen)" class="vbh-checkinline" :title="t('Nur Buchungen ohne angehängten Beleg zeigen (z. B. vor der Kassenprüfung)')">
				<input v-model="journalOnlyNoAttachment" type="checkbox">
				{{ t('nur ohne Beleg') }}
			</label>
			<!-- Saldo der Treffer (Issue #427); mobil steht er in der Zählzeile
			     über den Karten, damit er auch bei zugeklappten Filtern sichtbar ist. -->
			<span
				v-if="journalBalance && !isMobile"
				class="vbh-filter-balance"
				data-testid="journal-filter-balance"
				:title="journalBalance.title">
				<span class="vbh-filter-balance-label">{{ journalBalance.label }}</span>
				<strong :class="journalBalance.cls">{{ journalBalance.text }}</strong>
				<span class="hidden-visually">{{ journalBalance.title }}</span>
			</span>
		</div>

		<div class="vbh-sectionbody vbh-sectionbody--contained">
			<!-- JOURNAL VIEW -->
			<template v-if="bookingView === 'journal'">
				<div v-if="journalNumberIssues" class="vbh-yearwarn">
					<p class="vbh-warn-inline">
						{{ tRaw('⚠ Buchungsnummern {period} nicht lückenlos:', { period: selectedPeriod ? selectedPeriod.label : '' }) }}
						<template v-if="journalNumberIssues.missing.length">
							{{ t('fehlend {list}', { list: journalNumberIssues.missing.slice(0, 20).join(', ') }) }}<template v-if="journalNumberIssues.missing.length > 20">
								…
							</template>
						</template>
						<template v-if="journalNumberIssues.missing.length && journalNumberIssues.duplicates.length">
							·
						</template>
						<template v-if="journalNumberIssues.duplicates.length">
							{{ t('doppelt {list}', { list: journalNumberIssues.duplicates.join(', ') }) }}
						</template>
					</p>
				</div>
				<div v-if="surePairs.length" class="vbh-suggest-bar">
					<NcButton variant="secondary" @click="showSuggestConfirm = true">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPaperclipCheck" :size="18" />
						</template>
						{{ n('%n Beleg zuordnen', '%n Belege zuordnen', surePairs.length) }}
					</NcButton>
				</div>
				<div v-if="filteredJournalRows.length && isMobile" class="vbh-cardlist">
					<div class="vbh-tablecount vbh-tablecount--balance">
						<span>{{ filteredJournalRows.length !== sortedJournalRows.length ? t('{n} von {total} Buchungssätze', { n: filteredJournalRows.length, total: sortedJournalRows.length }) : t('{n} Buchungssätze', { n: filteredJournalRows.length }) }}</span>
						<span
							v-if="journalBalance"
							class="vbh-filter-balance"
							data-testid="journal-filter-balance"
							:title="journalBalance.title">
							<span class="vbh-filter-balance-label">{{ journalBalance.label }}</span>
							<strong :class="journalBalance.cls">{{ journalBalance.text }}</strong>
							<span class="hidden-visually">{{ journalBalance.title }}</span>
						</span>
					</div>
					<!-- Eine flache Liste statt Monatsgruppen: v-memo wirkt nur auf
					     dem v-for selbst, nicht innerhalb eines weiteren v-for. Auf
					     <template v-for> wertet der Vue-Compiler v-memo aus (withMemo je
					     Eintrag), die ESLint-Regel kennt das nicht. -->
					<!-- eslint-disable vue/no-useless-template-attributes -->
					<template
						v-for="{ r, divider } in journalCardItems"
						:key="r.id"
						v-memo="[r, divider, attachmentCountMap[r.id]?.count, suggestionFor(r)?.level, suggestionTitleFor(r), canWrite, amountDisplay]">
						<div v-if="divider" class="vbh-monthdivider">
							{{ divider }}
						</div>
						<BookingCard
							:row="r"
							:attachmentCount="attachmentCountMap[r.id] ? attachmentCountMap[r.id].count : 0"
							:flow="cardFlow(r)"
							:tappable="canWrite || !!attachmentCountMap[r.id]"
							:suggestionLevel="suggestionFor(r)?.level || ''"
							:suggestionTitle="suggestionTitleFor(r)"
							@suggestion="editBooking(r, { folderPanel: true })"
							@open="openBookingCard(r)"
							@paperclip="clickPaperclip(r)" />
					</template>
					<!-- eslint-enable vue/no-useless-template-attributes -->
					<div v-if="remainingJournalRows" class="vbh-loadmore">
						<NcButton variant="secondary" @click="showMoreJournalRows">
							{{ t('Weitere Buchungen anzeigen ({n} verbleibend)', { n: remainingJournalRows }) }}
						</NcButton>
					</div>
				</div>
				<!-- Desktop: Gefiltert wird vor dem Begrenzen, gezeigt werden höchstens
				     journalLimit Zeilen (Issue #254), der Rest über „Weitere Buchungen
				     anzeigen“. v-memo überspringt jede Zeile, deren Daten gleich bleiben:
				     useJournal liefert unveränderte Buchungen als dasselbe Zeilenobjekt,
				     alle übrigen Abhängigkeiten sind Primitive. -->
				<div v-else-if="!isMobile && sortedJournalRows.length" class="vbh-tablecard">
					<div v-show="filteredJournalRows.length" class="vbh-tablecount">
						{{ filteredJournalRows.length !== sortedJournalRows.length ? t('{n} von {total} Buchungssätze', { n: filteredJournalRows.length, total: sortedJournalRows.length }) : t('{n} Buchungssätze', { n: filteredJournalRows.length }) }}
					</div>
					<NcEmptyContent v-if="!filteredJournalRows.length" :name="t('Keine Treffer')" :description="t('Suchfilter anpassen oder löschen.')" />
					<table v-show="filteredJournalRows.length" class="vbh-table">
						<thead>
							<tr>
								<th v-if="bulkSelectable" class="vbh-col-check">
									<input
										type="checkbox"
										:checked="allVisibleSelected"
										:indeterminate="selectedVisibleIds.length > 0 && !allVisibleSelected"
										:disabled="!selectableVisibleRows.length"
										:aria-label="t('Alle angezeigten Buchungen auswählen')"
										:title="t('Alle angezeigten Buchungen auswählen')"
										@change="selectAllVisible($event.target.checked)">
								</th>
								<th class="sortable num vbh-col-hide-sm" @click="toggleSort('journal', 'entryNo')">
									{{ t('Nr.') }}{{ sortArrow('journal', 'entryNo') }}
								</th>
								<th class="sortable nowrap" @click="toggleSort('journal', 'date')">
									{{ t('Datum') }}{{ sortArrow('journal', 'date') }}
								</th>
								<th class="sortable" @click="toggleSort('journal', 'description')">
									{{ t('Beschreibung') }}{{ sortArrow('journal', 'description') }}
								</th>
								<th class="sortable vbh-col-hide-sm" @click="toggleSort('journal', 'soll')">
									{{ t('Soll') }}{{ sortArrow('journal', 'soll') }}
								</th>
								<th class="sortable vbh-col-hide-sm" @click="toggleSort('journal', 'haben')">
									{{ t('Haben') }}{{ sortArrow('journal', 'haben') }}
								</th>
								<th class="sortable num" @click="toggleSort('journal', 'amount')">
									{{ t('Betrag') }}{{ sortArrow('journal', 'amount') }}
								</th>
								<th class="vbh-col-actions--wide" />
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="r in pagedJournalRows"
								:key="r.id"
								v-memo="[r, attachmentCountMap[r.id]?.count, attachmentCountMap[r.id]?.firstId, suggestionTitleFor(r), txByJournalId[r.id]?.id, canWrite, amountDisplay, isDateClosed(r.date), bulkSelectable, bulkSelectable && selectedJournalIds.has(r.id)]"
								:data-id="r.id">
								<td v-if="bulkSelectable" class="vbh-col-check">
									<input
										type="checkbox"
										:checked="selectedJournalIds.has(r.id)"
										:disabled="isDateClosed(r.date)"
										:aria-label="t('Buchung #{n} auswählen', { n: r.entryNo })"
										:title="isDateClosed(r.date) ? t('Geschäftsjahr abgeschlossen') : t('Mit Umschalt-Klick einen Bereich auswählen')"
										@click="onSelectClick(r.id, $event)">
								</td>
								<td class="num strong vbh-col-hide-sm">
									{{ r.entryNo }}
								</td>
								<td class="nowrap">
									{{ formatDate(r.date) }}
								</td>
								<td class="vbh-purpose" :title="r.description">
									<span class="vbh-clamp">{{ r.description }}</span>
									<AllocationBadge :allocations="r.allocations" />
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
											:title="attachmentCountMap[r.id].count === 1 ? t('Beleg anzeigen') : t('{n} Belege', { n: attachmentCountMap[r.id].count })"
											:aria-label="t('{n} Beleg(e)', { n: attachmentCountMap[r.id].count })"
											@click="clickPaperclip(r)">
											<template #icon>
												<NcIconSvgWrapper :path="mdiPaperclip" :size="16" />
											</template>
										</NcButton>
										<NcButton
											v-if="canWrite"
											variant="tertiary"
											:aria-label="t('Bearbeiten')"
											@click="editBooking(r)">
											<template #icon>
												<NcIconSvgWrapper :path="mdiPencil" :size="20" />
											</template>
										</NcButton>
										<!-- Seltener genutzte Aktionen in einem Menü statt als eigene
										     Buttons, sonst wird die Zeile durch bis zu 4 Icon-Buttons
										     zweizeilig (siehe .vbh-table thead th:empty in styles.css). -->
										<NcActions v-if="canWrite && (txByJournalId[r.id] || !isDateClosed(r.date))" :forceMenu="true">
											<NcActionButton
												v-if="txByJournalId[r.id]"
												:title="tRaw('Regel anlegen: {counterparty} künftig automatisch zuordnen', { counterparty: txByJournalId[r.id].counterparty })"
												@click="createRuleFromTx(txByJournalId[r.id])">
												<template #icon>
													<NcIconSvgWrapper :path="mdiFlash" :size="16" />
												</template>
												{{ t('Regel anlegen') }}
											</NcActionButton>
											<NcActionButton v-if="!isDateClosed(r.date)" @click="removeBooking(r)">
												<template #icon>
													<NcIconSvgWrapper :path="mdiDelete" :size="16" />
												</template>
												{{ t('Löschen') }}
											</NcActionButton>
										</NcActions>
									</div>
								</td>
							</tr>
						</tbody>
					</table>
					<div v-if="remainingJournalRows" class="vbh-loadmore">
						<NcButton variant="secondary" @click="showMoreJournalRows">
							{{ t('Weitere Buchungen anzeigen ({n} verbleibend)', { n: remainingJournalRows }) }}
						</NcButton>
					</div>
				</div>
				<NcEmptyContent v-else-if="sortedJournalRows.length" :name="t('Keine Treffer')" :description="t('Suchfilter anpassen oder löschen.')" />
				<NcEmptyContent v-else :name="t('Noch keine Buchungssätze')" :description="t('Legen Sie mit ‛Neue Buchung\' einen ersten Buchungssatz an.')">
					<template #action>
						<NcButton variant="tertiary" @click="$emit('help')">
							{{ t('Mehr dazu') }}
						</NcButton>
					</template>
				</NcEmptyContent>
				<!-- Mehrfachauswahl: hinter der Tabelle und unten angeheftet
				     (.vbh-bulkbar), damit ihr Erscheinen keine Zeile unter dem
				     Mauszeiger verschiebt. Zählt und handelt nur auf den gerade
				     sichtbaren markierten Zeilen. -->
				<div v-if="bulkSelectable && selectedVisibleIds.length" class="vbh-bulkbar">
					<span class="vbh-bulkbar-count">{{ n('%n Buchung ausgewählt', '%n Buchungen ausgewählt', selectedVisibleIds.length) }}</span>
					<NcButton variant="primary" :disabled="bulkBusy" @click="attachReceiptToSelected">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPaperclip" :size="18" />
						</template>
						{{ t('Beleg zuordnen…') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="bulkBusy" @click="clearJournalSelection">
						{{ t('Auswahl aufheben') }}
					</NcButton>
				</div>
			</template>

			<!-- TRANSACTIONS VIEW (unassigned / assigned) -->
			<template v-else-if="bookingView === 'unassigned'">
				<ProposalSection
					:proposals="openProposals"
					:canWrite="canWrite"
					:accountLabel="accountLabel"
					:isDateClosed="isDateClosed"
					@book="bookProposal"
					@dismiss="dismissProposal" />
				<div v-if="assignProgress.total > 0" class="vbh-progress">
					<span class="vbh-progress-label">{{ t('{done} von {total} Bankbuchungen zugeordnet', { done: assignProgress.done, total: assignProgress.total }) }}</span>
					<div class="vbh-progress-bar">
						<div class="vbh-progress-fill" :style="{ width: assignProgress.pct + '%' }" />
					</div>
				</div>
				<AiSuggestionBar
					v-if="canWrite"
					:askable="aiAskable"
					:accountLabel="accountLabel"
					:createRuleFromTx="createRuleFromTx" />
				<div v-if="currentTransactions.length && isMobile" class="vbh-cardlist">
					<div class="vbh-tablecount">
						{{ t('{n} Buchungen', { n: currentTransactions.length }) }}
					</div>
					<div
						v-for="tx in pagedTransactions"
						:key="'m' + tx.id"
						class="vbh-mcard"
						:class="tx.status === 'assigned' ? '' : 'open'">
						<div class="vbh-mcard-top">
							<span class="vbh-mcard-meta">{{ formatDate(tx.bookingDate) }}</span>
							<span class="vbh-mcard-amount" :class="txAmountClass(tx, true)" :title="flowLabel(txFlow(tx))">{{ formatFlowMoney(tx.amount, txFlow(tx)) }}</span>
							<NcButton
								v-if="canWrite && tx.status === 'unassigned' && !isDateClosed(tx.bookingDate)"
								variant="tertiary"
								:aria-label="t('Umsatz löschen')"
								:title="t('Umsatz löschen (z. B. Dublette)')"
								@click="removeTransaction(tx)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" :size="18" />
								</template>
							</NcButton>
						</div>
						<div class="vbh-mcard-title">
							{{ tx.counterparty }}
						</div>
						<div v-if="tx.purpose" class="vbh-mcard-purpose">
							{{ tx.purpose }}
						</div>
						<template v-if="canWrite && !isSplitAssigned(tx) && !tx.contraAccountId && !isDateClosed(tx.bookingDate)">
							<button
								v-for="s in invoiceSuggestionsFor(tx)"
								:key="'inv' + s.invoiceId"
								type="button"
								class="vbh-suggest-chip vbh-suggest-chip--invoice"
								:disabled="s.overpay || invoiceBusy === tx.id"
								:title="invoiceChipTitle(s)"
								@click="assignToInvoice(tx, s)">
								{{ invoiceChipLabel(s) }}
							</button>
						</template>
						<template v-if="canWrite && reimbursementsVisible && !isSplitAssigned(tx) && !tx.contraAccountId && !isDateClosed(tx.bookingDate)">
							<button
								v-for="s in reimbursementSuggestionsFor(tx)"
								:key="'reimb' + s.reimbursementId"
								type="button"
								class="vbh-suggest-chip vbh-suggest-chip--invoice"
								:disabled="!s.exact"
								:title="reimbursementChipTitle(s)"
								@click="assignToReimbursement(tx, s.reimbursementId)">
								{{ reimbursementChipLabel(s) }}
							</button>
							<button
								v-if="reimbursementsPayable && tx.amountCents < 0"
								type="button"
								class="vbh-suggest-chip"
								@click="assignToReimbursement(tx, null)">
								{{ t('Einer Auslage zuordnen…') }}
							</button>
						</template>
						<button
							v-if="canWrite && !isSplitAssigned(tx) && !tx.contraAccountId && suggestionsById[tx.id] && !isDateClosed(tx.bookingDate)"
							type="button"
							class="vbh-suggest-chip vbh-suggest-chip--big"
							data-testid="vbh-suggest-chip"
							:data-proposal-ids="proposalIdsAttr(tx)"
							:title="proposalChipDetails(tx, '\n')"
							:aria-describedby="proposalChipDetails(tx) ? `vbh-chip-desc-card-${tx.id}` : null"
							@click="applySuggestion(tx)">
							{{ suggestionsById[tx.id].source === 'ai' ? tRaw('✓ KI-Vorschlag übernehmen: {label}', { label: suggestionsById[tx.id].label }) : tRaw('✓ Vorschlag übernehmen: {label}', { label: suggestionsById[tx.id].label }) }}
						</button>
						<span
							v-if="canWrite && !isSplitAssigned(tx) && !tx.contraAccountId && proposalChipDetails(tx) && !isDateClosed(tx.bookingDate)"
							:id="`vbh-chip-desc-card-${tx.id}`"
							class="hidden-visually">{{ proposalChipDetails(tx) }}</span>
						<template v-if="isSplitAssigned(tx)">
							<span class="vbh-split-badge">{{ t('Aufgeteilt auf mehrere Konten') }}</span>
							<button
								v-if="canWrite && !isDateClosed(tx.bookingDate)"
								type="button"
								class="vbh-suggest-chip"
								@click="onAssign(tx, '')">
								{{ t('Zuordnung aufheben') }}
							</button>
						</template>
						<template v-else>
							<button
								type="button"
								class="vbh-fieldbtn"
								:disabled="!canWrite || isDateClosed(tx.bookingDate)"
								@click="openAccountPicker('assign', tx)">
								<span class="vbh-fieldbtn-text">
									<span class="vbh-fieldbtn-lab">{{ t('Konto / Kategorie') }}</span>
									<span class="vbh-fieldbtn-val" :class="{ placeholder: !tx.contraAccountId }">{{ tx.contraAccountId ? accountLabel(tx.contraAccountId) : t('Konto wählen…') }}</span>
								</span>
								<span class="vbh-fieldbtn-chev" aria-hidden="true">›</span>
							</button>
							<button
								v-if="canWrite && !isDateClosed(tx.bookingDate)"
								type="button"
								class="vbh-suggest-chip"
								@click="openSplitAssign(tx)">
								{{ t('Aufteilen…') }}
							</button>
							<button
								v-if="canAttachToTx(tx)"
								type="button"
								class="vbh-suggest-chip"
								@click="openFolderPickerForTx(tx)">
								{{ t('Beleg vormerken…') }}
							</button>
							<ul v-if="pendingFor(tx).length" class="vbh-txfiles">
								<li v-for="f in pendingFor(tx)" :key="f.fileId" class="vbh-txfile">
									<a
										:href="inboxViewUrl(f.fileId)"
										target="_blank"
										rel="noopener"
										class="vbh-txfile-name">{{ f.name }}</a>
									<button
										type="button"
										class="vbh-txfile-remove"
										:aria-label="tRaw('Vormerkung entfernen: {name}', { name: f.name })"
										@click="removeTxPendingFile(tx.id, f.fileId)">
										×
									</button>
								</li>
							</ul>
						</template>
					</div>
					<div v-if="remainingTransactions" class="vbh-loadmore">
						<NcButton variant="secondary" @click="showMoreTransactions">
							{{ t('Weitere Buchungen anzeigen ({n} verbleibend)', { n: remainingTransactions }) }}
						</NcButton>
					</div>
				</div>
				<div v-else-if="currentTransactions.length" class="vbh-tablecard">
					<div class="vbh-tablecount">
						{{ t('{n} Buchungen', { n: currentTransactions.length }) }}
					</div>
					<table class="vbh-table">
						<thead>
							<tr>
								<th class="sortable nowrap" @click="toggleSort('transactions', 'bookingDate')">
									{{ t('Datum') }}{{ sortArrow('transactions', 'bookingDate') }}
								</th>
								<th class="sortable" @click="toggleSort('transactions', 'counterparty')">
									{{ t('Empfänger/Zahler') }}{{ sortArrow('transactions', 'counterparty') }}
								</th>
								<th class="vbh-col-hide-sm">
									{{ t('Verwendungszweck') }}
								</th>
								<th class="sortable num" @click="toggleSort('transactions', 'amount')">
									{{ t('Betrag') }}{{ sortArrow('transactions', 'amount') }}
								</th>
								<th>{{ t('Konto / Kategorie') }}</th>
							</tr>
						</thead>
						<transition-group tag="tbody" name="vbh-row">
							<tr v-for="tx in pagedTransactions" :key="tx.id" :class="{ assigned: tx.status === 'assigned', open: tx.status !== 'assigned' }">
								<td class="nowrap">
									{{ formatDate(tx.bookingDate) }}
								</td>
								<td>{{ tx.counterparty }}</td>
								<td class="vbh-purpose vbh-col-hide-sm" :title="tx.purpose">
									<span class="vbh-clamp">{{ tx.purpose }}</span>
								</td>
								<td class="num" :class="txAmountClass(tx)" :title="flowLabel(txFlow(tx))">
									{{ formatFlowMoney(tx.amount, txFlow(tx)) }}
								</td>
								<td class="vbh-assign-cell">
									<!-- Aufgeteilter Umsatz: das Auswahlfeld fasst nur ein Konto
									     und stuende hier leer da. Die Konten selbst zeigt der
									     Kontoauszug bzw. das Journal. -->
									<div v-if="isSplitAssigned(tx)" class="vbh-assign-inner">
										<span class="vbh-split-badge">{{ t('Aufgeteilt auf mehrere Konten') }}</span>
										<button
											v-if="canWrite && !isDateClosed(tx.bookingDate)"
											class="vbh-suggest-chip"
											:title="t('Zuordnung aufheben und neu vergeben')"
											@click="onAssign(tx, '')">
											{{ t('Zuordnung aufheben') }}
										</button>
									</div>
									<div v-else class="vbh-assign-inner">
										<div class="vbh-assign-row">
											<NcSelect
												:modelValue="accountOptionFor(tx.contraAccountId)"
												:options="accountOptionsList"
												:filterBy="accountFilterBy"
												:selectable="isSelectableOption"
												:clearable="!!tx.contraAccountId"
												:disabled="!canWrite || isDateClosed(tx.bookingDate)"
												label="label"
												:placeholder="t('– nicht zugeordnet –')"
												class="vbh-assign-select"
												@update:modelValue="v => onAssign(tx, v ? v.id : '')" />
										</div>
										<div class="vbh-assign-btns">
											<template v-if="canWrite && !tx.contraAccountId && !isDateClosed(tx.bookingDate)">
												<button
													v-for="s in invoiceSuggestionsFor(tx)"
													:key="'inv' + s.invoiceId"
													type="button"
													class="vbh-suggest-chip vbh-suggest-chip--invoice"
													:disabled="s.overpay || invoiceBusy === tx.id"
													:title="invoiceChipTitle(s)"
													@click="assignToInvoice(tx, s)">
													{{ invoiceChipLabel(s) }}
												</button>
											</template>
											<template v-if="canWrite && reimbursementsVisible && !tx.contraAccountId && !isDateClosed(tx.bookingDate)">
												<button
													v-for="s in reimbursementSuggestionsFor(tx)"
													:key="'reimb' + s.reimbursementId"
													type="button"
													class="vbh-suggest-chip vbh-suggest-chip--invoice"
													:disabled="!s.exact"
													:title="reimbursementChipTitle(s)"
													@click="assignToReimbursement(tx, s.reimbursementId)">
													{{ reimbursementChipLabel(s) }}
												</button>
												<button
													v-if="reimbursementsPayable && tx.amountCents < 0"
													type="button"
													class="vbh-suggest-chip"
													@click="assignToReimbursement(tx, null)">
													{{ t('Einer Auslage zuordnen…') }}
												</button>
											</template>
											<button
												v-if="canWrite && !tx.contraAccountId && suggestionsById[tx.id] && !isDateClosed(tx.bookingDate)"
												class="vbh-suggest-chip"
												data-testid="vbh-suggest-chip"
												:data-proposal-ids="proposalIdsAttr(tx)"
												:title="[tRaw('Vorschlag übernehmen: {label}', { label: suggestionsById[tx.id].label }), proposalChipDetails(tx, '\n')].filter(Boolean).join('\n')"
												:aria-describedby="proposalChipDetails(tx) ? `vbh-chip-desc-row-${tx.id}` : null"
												@click="applySuggestion(tx)">
												{{ suggestionsById[tx.id].source === 'ai' ? tRaw('✓ KI-Vorschlag: {label}', { label: suggestionsById[tx.id].label }) : tRaw('✓ Vorschlag: {label}', { label: suggestionsById[tx.id].label }) }}
											</button>
											<span
												v-if="canWrite && !tx.contraAccountId && proposalChipDetails(tx) && !isDateClosed(tx.bookingDate)"
												:id="`vbh-chip-desc-row-${tx.id}`"
												class="hidden-visually">{{ proposalChipDetails(tx) }}</span>
											<button
												v-if="canWrite && !isDateClosed(tx.bookingDate)"
												class="vbh-suggest-chip"
												:title="t('Den Umsatz auf mehrere Gegenkonten verteilen')"
												@click="openSplitAssign(tx)">
												{{ t('Aufteilen…') }}
											</button>
											<NcButton
												v-if="canAttachToTx(tx)"
												:variant="pendingFor(tx).length ? 'secondary' : 'tertiary'"
												:aria-label="t('Beleg aus dem Wächter-Ordner vormerken')"
												:title="t('Beleg aus dem Wächter-Ordner vormerken – er wird beim Zuordnen mit der Buchung verknüpft')"
												@click="openFolderPickerForTx(tx)">
												<template #icon>
													<NcIconSvgWrapper :path="mdiPaperclip" :size="18" />
												</template>
												<template v-if="pendingFor(tx).length">
													{{ pendingFor(tx).length }}
												</template>
											</NcButton>
											<NcButton
												v-if="canWrite && !isDateClosed(tx.bookingDate)"
												variant="tertiary"
												:aria-label="t('Umsatz löschen')"
												:title="t('Umsatz löschen (z. B. Dublette)')"
												@click="removeTransaction(tx)">
												<template #icon>
													<NcIconSvgWrapper :path="mdiDelete" :size="18" />
												</template>
											</NcButton>
										</div>
										<ul v-if="pendingFor(tx).length" class="vbh-txfiles">
											<li v-for="f in pendingFor(tx)" :key="f.fileId" class="vbh-txfile">
												<a
													:href="inboxViewUrl(f.fileId)"
													target="_blank"
													rel="noopener"
													class="vbh-txfile-name">{{ f.name }}</a>
												<button
													type="button"
													class="vbh-txfile-remove"
													:aria-label="tRaw('Vormerkung entfernen: {name}', { name: f.name })"
													@click="removeTxPendingFile(tx.id, f.fileId)">
													×
												</button>
											</li>
										</ul>
									</div>
								</td>
							</tr>
						</transition-group>
					</table>
					<div v-if="remainingTransactions" class="vbh-loadmore">
						<NcButton variant="secondary" @click="showMoreTransactions">
							{{ t('Weitere Buchungen anzeigen ({n} verbleibend)', { n: remainingTransactions }) }}
						</NcButton>
					</div>
				</div>
				<NcEmptyContent v-else-if="bookingSearch" :name="t('Keine Treffer')" :description="t('Suchfilter anpassen.')" />
				<NcEmptyContent v-else :name="t('Alle Buchungen zugeordnet')" :description="t('Keine offenen Bankbuchungen – alles erledigt.')">
					<template v-if="canWrite" #action>
						<NcButton variant="secondary" @click="openImport">
							<template #icon>
								<NcIconSvgWrapper :path="mdiUpload" :size="18" />
							</template>
							{{ t('Neue Umsätze importieren') }}
						</NcButton>
					</template>
				</NcEmptyContent>
			</template>

			<!-- OFFENE POSTEN -->
			<template v-else-if="bookingView === 'openitems'">
				<div v-if="canWrite" class="vbh-card">
					<h4>{{ t('Neuer offener Posten') }}</h4>
					<div class="vbh-form">
						<label class="vbh-grow">{{ t('Debitor') }}<input v-model="openItemForm.debtor" :placeholder="t('z. B. Max Mustermann')"></label>
						<label>{{ t('Betrag ({currency})', { currency: currencySymbol() }) }}<AmountInput
							v-model="openItemForm.amount"
							class="vbh-num" /></label>
						<label>{{ t('Fällig am') }}<input v-model="openItemForm.dueDate" type="date"></label>
					</div>
					<div class="vbh-form">
						<label class="vbh-grow">{{ t('Konto (für die spätere Buchung)') }}
							<NcSelect
								v-model="openItemAccountOption"
								:options="accountOptionsList"
								:filterBy="accountFilterBy"
								:selectable="isSelectableOption"
								label="label"
								:placeholder="t('optional')"
								:clearable="true" />
						</label>
						<label class="vbh-grow">{{ t('Notiz') }}<input v-model="openItemForm.description" :placeholder="t('optional')"></label>
						<NcButton variant="primary" :disabled="!openItemForm.debtor || !openItemForm.amount" @click="createOpenItem">
							{{ t('Anlegen') }}
						</NcButton>
					</div>
				</div>

				<div class="vbh-filterbar">
					<button
						v-for="f in openItemFilterOptions"
						:key="f.key"
						type="button"
						class="vbh-chip"
						:class="{ active: activeOpenItemFilter === f.key }"
						@click="openItemFilter = f.key">
						{{ f.label }}<span class="vbh-chip-count">{{ f.count }}</span>
					</button>
				</div>

				<!-- Forderungen des Beitragsmoduls stehen hier nur zur Ansicht: ihre Regeln (Erledigungsvermerk, Storno nur vor
				     der Einreichung, Erlass statt Löschen) setzt der Einzug-Reiter durch (Issue #121). -->
				<p v-if="hasClaimRows" class="vbh-hint vbh-hint--info" role="note">
					{{ membershipActive
						? t('Forderungen an Mitglieder (Beitrag oder Gebühr) sehen Sie hier nur. Bearbeitet werden sie im Reiter „Beiträge“ unter Einzug, Segment „Forderungen“: als bezahlt vermerken, stunden, erlassen, stornieren.')
						: t('Forderungen an Mitglieder (Beitrag oder Gebühr) sehen Sie hier nur; bearbeitet werden sie im Beitragsmodul.') }}
				</p>

				<div v-if="filteredOpenItems.length" class="vbh-tablecard">
					<table class="vbh-table">
						<thead>
							<tr>
								<th>{{ t('Debitor') }}</th>
								<th class="vbh-col-hide-sm">
									{{ t('Notiz') }}
								</th>
								<th class="nowrap vbh-col-oi-due">
									{{ t('Fällig') }}
								</th>
								<th class="num vbh-col-oi-amount">
									{{ t('Betrag') }}
								</th>
								<th class="vbh-col-hide-sm vbh-col-oi-account">
									{{ t('Konto') }}
								</th>
								<th class="vbh-col-oi-status">
									{{ t('Status') }}
								</th>
								<th class="vbh-col-memberactions" />
							</tr>
						</thead>
						<tbody>
							<tr v-for="o in filteredOpenItems" :key="o.id">
								<td>
									{{ o.debtor }}
									<span v-if="isClaim(o)" class="vbh-typetag">{{ claimTypeLabel(o.type) }}</span>
									<span v-else-if="o.reimbursementId" class="vbh-typetag">{{ t('Auslage – zu überweisen') }}</span>
								</td>
								<td class="vbh-col-hide-sm vbh-purpose">
									<span class="vbh-clamp">{{ o.description }}</span>
								</td>
								<td class="nowrap">
									{{ o.dueDate ? formatDate(o.dueDate) : '–' }}
									<span v-if="o.overdue" class="vbh-warn-inline vbh-warn-inline--block">{{ t('überfällig') }}</span>
								</td>
								<td class="num strong">
									{{ formatMoney(o.amount) }}
								</td>
								<td class="vbh-col-hide-sm">
									{{ o.accountId ? accountLabel(o.accountId) : '' }}
								</td>
								<td><span class="vbh-typetag" :class="o.status">{{ openItemStatusLabel(o.status) }}</span></td>
								<td class="right nowrap">
									<div class="vbh-actions">
										<!-- Auslagen gehören dem Reiter „Auslagen“: Freigabe, Auszahlung und Historie laufen dort. -->
										<template v-if="o.reimbursementId">
											<NcButton
												v-if="reimbursementsVisible"
												variant="tertiary"
												@click="$emit('update:booking-view', 'reimbursements')">
												{{ t('Im Reiter Auslagen') }}
											</NcButton>
										</template>
										<template v-else-if="isClaim(o)">
											<NcButton
												v-if="membershipActive"
												variant="tertiary"
												:aria-label="claimLinkLabel(o)"
												@click="$emit('go-claims', o.memberId)">
												{{ canWrite ? t('Im Einzug bearbeiten') : t('Im Einzug ansehen') }}
											</NcButton>
										</template>
										<!-- Rechnungsposten gehören dem Reiter „Rechnungen“: Zahlung, Storno und
										     Statuswechsel lehnt der Server hier ab (OpenItemService, Issue #396). -->
										<template v-else-if="o.invoiceId">
											<NcButton
												v-if="invoicesActive"
												variant="tertiary"
												@click="$emit('go-invoice', o.invoiceId)">
												{{ t('Zur Rechnung') }}
											</NcButton>
										</template>
										<template v-else-if="canWrite && o.status === 'open'">
											<NcButton variant="tertiary" @click="markOpenItemPaid(o)">
												{{ t('Bezahlt') }}
											</NcButton>
											<NcButton variant="tertiary" @click="cancelOpenItem(o)">
												{{ t('Stornieren') }}
											</NcButton>
										</template>
										<NcButton v-else-if="canWrite" variant="tertiary" @click="reopenOpenItem(o)">
											{{ t('Wieder öffnen') }}
										</NcButton>
									</div>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<NcEmptyContent v-else :name="t('Keine offenen Posten')" :description="t('Legen Sie oben einen neuen offenen Posten an, z. B. einen unbezahlten Mitgliedsbeitrag.')" />
			</template>

			<!-- AUSLAGEN (Erstattung privat verauslagter Ausgaben, docs/specs/reimbursement-design.md) -->
			<template v-else-if="bookingView === 'reimbursements' && reimbursementsVisible">
				<ReimbursementsPanel
					:canWrite="canWrite"
					:isMobile="isMobile"
					:reloadKey="reimbursementsReloadKey"
					@bookingChanged="$emit('reimbursement-booking-changed')"
					@pay="$emit('pay-reimbursement', $event)" />
			</template>

			<!-- SPENDEN (Zuwendungsbestätigungen, Issue #10 Teil B) -->
			<template v-else-if="bookingView === 'donations' && canWrite && donationsVisible">
				<DonationsPanel :canWrite="canWrite" />
			</template>

			<!-- REGELN -->
			<template v-else-if="bookingView === 'rules' && canWrite">
				<RulesPanel />
			</template>
		</div>
		<ReceiptSuggestionConfirmDialog
			v-model:show="showSuggestConfirm"
			:pairs="surePairs"
			@done="onSuggestionsLinked" />
		<ReimbursementAssignDialog
			v-if="reimbursementAssign"
			:tx="reimbursementAssign.tx"
			:suggestedId="reimbursementAssign.reimbursementId"
			@close="reimbursementAssign = null"
			@assigned="onReimbursementAssigned" />
	</div>
</template>

<script>
import { mdiClose, mdiDelete, mdiDownload, mdiFilterVariant, mdiFlash, mdiPaperclip, mdiPaperclipCheck, mdiPencil, mdiUpload } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { toRefs } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEllipsisedOption from '@nextcloud/vue/components/NcEllipsisedOption'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AiSuggestionBar from './AiSuggestionBar.vue'
import AllocationBadge from './AllocationBadge.vue'
import AmountInput from './AmountInput.vue'
import BookingCard from './BookingCard.vue'
import CommentMark from './CommentMark.vue'
import DonationsPanel from './DonationsPanel.vue'
import ProposalSection from './ProposalSection.vue'
import ReceiptSuggestionConfirmDialog from './ReceiptSuggestionConfirmDialog.vue'
import ReimbursementAssignDialog from './ReimbursementAssignDialog.vue'
import ReimbursementsPanel from './ReimbursementsPanel.vue'
import RulesPanel from './RulesPanel.vue'
import api from '../api.js'
import { buildAccountOptions, useAccounts } from '../composables/useAccounts.js'
import { useAuth } from '../composables/useAuth.js'
import { useJournal } from '../composables/useJournal.js'
import { useOpenItems } from '../composables/useOpenItems.js'
import { usePeriods } from '../composables/usePeriods.js'
import { useSort } from '../composables/useSort.js'
import { accountSubtreeIds, journalRowMatchesAccountFilter } from '../lib/accountFilter.js'
import { accountFilterBy, accountLabel, accountOption } from '../lib/accountLabel.js'
import { claimTypeLabel } from '../lib/claims.js'
import { currencySymbol } from '../lib/clubCurrency.js'
import { bookingFlow, flowClass, flowLabel, formatFlowMoney, transactionFlow } from '../lib/flow.js'
import { amountClass, errMsg, formatDate, formatMoney } from '../lib/format.js'
import { filteredBalance } from '../lib/journalBalance.js'
import { dateFilterInput, journalRowInDateRange } from '../lib/journalDateFilter.js'
import { openItemStatusLabel } from '../lib/openItems.js'
import { rangeIds } from '../lib/receiptBatch.js'
import { levelIcon, suggestionTitle, sureSuggestionPairs } from '../lib/receiptSuggestions.js'
import { buildSearchIndex, journalSearch, matchesQuery, prepareQuery, transactionSearch } from '../lib/search.js'
import { isSelectableOption } from '../lib/selectOptions.js'

// So viele Buchungen zeigt das Journal auf einmal, jeder Klick auf „Weitere
// Buchungen anzeigen“ so viele mehr (Issue #254).
const JOURNAL_PAGE = 200

export default {
	name: 'BookingsTab',
	components: { NcButton, NcActions, NcActionButton, NcActionLink, NcSelect, NcEllipsisedOption, NcEmptyContent, NcIconSvgWrapper, AiSuggestionBar, AllocationBadge, AmountInput, BookingCard, CommentMark, DonationsPanel, ProposalSection, ReceiptSuggestionConfirmDialog, ReimbursementAssignDialog, ReimbursementsPanel, RulesPanel },
	props: {
		isMobile: { type: Boolean, required: true },
		// 'plain' | 'signed': Vorzeichen und Farbe am Betrag, siehe lib/flow.js
		amountDisplay: { type: String, default: 'plain' },
		bookingView: { type: String, required: true },
		// Ob der Reiter „Beiträge“ da ist - nur dann führt der Hinweis an einer Forderung dorthin (Issue #121).
		membershipActive: { type: Boolean, default: false },
		// Ob das Rechnungsmodul eingeschaltet ist - dann kommen zu Zahlungseingängen Vorschläge für offene Rechnungen (Epic #168).
		invoicesActive: { type: Boolean, default: false },
		attachmentCountMap: { type: Object, required: true },
		// Zählt Änderungen an Belegen (App.vue: afterAttachmentsChanged); Anlass, die Vorschläge nachzuladen.
		attachmentsRevision: { type: Number, default: 0 },
		// suggestionsById bleibt in App.vue berechnet (wird auch vom
		// AccountPickerSheet-Flow dort gebraucht), hier nur als Prop gelesen.
		suggestionsById: { type: Object, required: true },
		// Umsätze ohne Vorschlag, zu denen sich die KI fragen lässt (Issue #5)
		aiAskable: { type: Object, required: true },
		openImport: { type: Function, required: true },
		clickPaperclip: { type: Function, required: true },
		openBookingCard: { type: Function, required: true },
		editBooking: { type: Function, required: true },
		createRuleFromTx: { type: Function, required: true },
		removeBooking: { type: Function, required: true },
		removeTransaction: { type: Function, required: true },
		openAccountPicker: { type: Function, required: true },
		onAssign: { type: Function, required: true },
		openSplitAssign: { type: Function, required: true },
		applySuggestion: { type: Function, required: true },
		// Buchungsvorschläge anderer Apps (#321): „Buchung anlegen“ bzw.
		// „Verwerfen“ im Abschnitt über der Bankliste, siehe App.vue.
		bookProposal: { type: Function, required: true },
		dismissProposal: { type: Function, required: true },
		// Belege direkt in „Zuzuordnen“ vormerken (nur mit Wächter-Ordner), siehe
		// txPendingFiles/linkTxPendingFiles() in App.vue.
		watchMode: { type: Boolean, default: false },
		txPendingFiles: { type: Object, default: () => ({}) },
		openFolderPickerForTx: { type: Function, default: () => {} },
		removeTxPendingFile: { type: Function, default: () => {} },
		// Einen Beleg an alle markierten Buchungen des Journals (ebenfalls nur
		// mit Wächter-Ordner); löst mit true auf, wenn alles verknüpft ist,
		// siehe openFolderPickerForBookings() in App.vue.
		openFolderPickerForBookings: { type: Function, default: async () => false },
		// Hochzählen = die Auslagen neu laden (nach der Auszahlungsbuchung in App.vue).
		reimbursementsReloadKey: { type: Number, default: 0 },
		// Zuwendungsbestätigungen eingeschaltet: Unterreiter „Spenden“ (#10, Teil B).
		donationsVisible: { type: Boolean, default: false },
		// Kontofilter des Journals von außen (URL-Parameter account, Sprung aus
		// dem Gliederungsbericht). Eine Änderung in der Auswahl meldet
		// update:filter-account-id zurück; ein Kategoriefilter meldet null.
		filterAccountId: { type: Number, default: null },
		// Datumsfilter des Journals (URL-Parameter from/to, JJJJ-MM-TT, beide
		// Tage eingeschlossen); null = offen. Die Felder melden
		// update:filter-from / update:filter-to zurück.
		filterFrom: { type: String, default: null },
		filterTo: { type: String, default: null },
		// Kontofilter samt Unterkonten (URL-Parameter sub=1); wirkt nur zusammen
		// mit einem Kontofilter. Meldet update:filter-include-sub zurück.
		filterIncludeSub: { type: Boolean, default: false },
	},

	emits: ['attachments-changed', 'go-claims', 'go-invoice', 'help', 'invoice-paid', 'pay-reimbursement', 'reimbursement-booking-changed', 'update:booking-view', 'update:filter-account-id', 'update:filter-from', 'update:filter-include-sub', 'update:filter-to'],

	setup() {
		const auth = useAuth()
		const periods = usePeriods()
		const accounts = useAccounts()
		const journal = useJournal()
		const openItemsC = useOpenItems()
		return {
			canWrite: auth.canWrite,
			// Auslagenerstattung: der Reiter steht da, solange die Funktion an ist oder es Anträge gibt.
			reimbursementsVisible: auth.reimbursementsStaffVisible,
			...toRefs(periods.state),
			selectedPeriod: periods.selectedPeriod,
			isDateClosed: periods.isDateClosed,
			accountsSorted: accounts.accountsSorted,
			accountsById: accounts.accountsById,
			journalRows: journal.journalRows,
			...toRefs(journal.state),
			unassignedCount: journal.unassignedCount,
			...toRefs(openItemsC.state),
			overdueOpenItemsCount: openItemsC.overdueCount,
			loadOpenItems: openItemsC.loadOpenItems,
			isClaim: openItemsC.isClaim,
			// Sortierung aus dem gemeinsamen Zustand (dieselbe Einstellung nutzt
			// die Saldenliste im Berichte-Tab), nicht mehr als Prop aus App.vue.
			...useSort(),
		}
	},

	data() {
		return {
			mdiDownload,
			mdiClose,
			mdiFilterVariant,
			mdiUpload,
			mdiPaperclip,
			mdiPaperclipCheck,
			mdiPencil,
			mdiFlash,
			mdiDelete,
			// Der entprellte Suchtext, nach dem gefiltert wird (onSearchInput).
			bookingSearch: '',
			// null | { accountId } | { category }: Kontofilter des Journals, siehe
			// journalRowMatchesAccountFilter().
			bookingFilter: null,
			bookingFilterSearch: '',
			journalOnlyNoAttachment: false,
			// Mobil: Konto-Filter und „nur ohne Beleg“ aufgeklappt?
			filtersOpen: false,
			// Wie viele der gefilterten Buchungen gerade dargestellt werden.
			journalLimit: JOURNAL_PAGE,
			// Auch „Zuzuordnen“ zeigt nur einen Ausschnitt: jede Zeile trägt ein Konto-Auswahlfeld,
			// und nach einem ersten großen Import stünden sonst über tausend davon im Dokument.
			txLimit: JOURNAL_PAGE,
			// Belegvorschläge (#229): Antwort von GET /attachments/suggestions
			// für das gewählte Geschäftsjahr. items kann ein leeres Array sein.
			suggestionItems: {},
			suggestionNames: {},
			showSuggestConfirm: false,
			suggestionRequest: 0,
			// Mehrfachauswahl im Journal. Markierte Zeilen, die ein Filter
			// ausblendet, bleiben markiert, zählen aber erst wieder, wenn sie
			// sichtbar sind (selectedVisibleIds).
			selectedJournalIds: new Set(),
			// Anker für Umschalt-Klick (onSelectClick).
			lastSelectedId: null,
			bulkBusy: false,
			openItemForm: { debtor: '', description: '', amount: '', dueDate: '', accountId: null },
			openItemFilter: this.openItemFilterKey,
			// Umsatz-ID => Vorschläge offener Rechnungen (GET /api/invoices/suggestions)
			invoiceSuggestions: {},
			invoiceBusy: null,
			// Auslagen: Vorschläge je Umsatz, ob eine zu bezahlen ist, und der offene Zuordnungsdialog
			reimbursementSuggestions: {},
			reimbursementsPayable: false,
			reimbursementAssign: null,
		}
	},

	computed: {
		exportJournalUrl() { return api.exportJournalUrl(this.selectedPeriodId) },
		// Offene Buchungsvorschläge anderer Apps (#321), aus useJournal.
		openProposals() { return (this.proposals || []).filter((p) => p.status === 'open') },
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

		// Nur fuer den Journal-Filter: dort sind die Kategorie-Ueberschriften
		// waehlbar und meinen alle Konten der Kategorie. In den Konto-Pickern
		// (Zuordnen, Offene Posten) bleiben sie reine Trenner.
		accountFilterOptions() {
			const opts = buildAccountOptions(this.accountsSorted, this.accountUsageCounts, this.t, { selectableCategories: true })
			// Ein nicht mehr aktives Konto steht nur dann zur Wahl, wenn es von
			// außen gefiltert wurde (Gliederungsbericht) - sonst fehlte der Auswahl
			// die Anzeige des wirksamen Filters.
			const acc = this.bookingFilter?.accountId ? this.accountsById[this.bookingFilter.accountId] : null
			if (acc && !acc.active) { opts.push(accountOption(acc)) }
			return opts
		},

		// Hat das gefilterte Konto Unterkonten? Nur dann gibt es die Option.
		filterAccountHasChildren() {
			const id = this.bookingFilter?.accountId
			return !!id && this.accountsSorted.some((a) => a.parentId === id)
		},

		// Der Filter, wie er auf die Zeilen wirkt: mit „inkl. Unterkonten“ die
		// Menge aus Konto und Unterkonten, einmal je Auswahl berechnet.
		effectiveBookingFilter() {
			const f = this.bookingFilter
			if (!f?.accountId || !this.filterIncludeSub) { return f }
			return { ...f, accountIds: accountSubtreeIds(f.accountId, this.accountsSorted) }
		},

		journalFilterActive() {
			return !!this.bookingFilter || this.journalOnlyNoAttachment || !!this.filterFrom || !!this.filterTo
		},

		bookingFilterAccountOption: {
			get() {
				const f = this.bookingFilter
				if (!f) { return null }
				return this.accountFilterOptions.find((o) => (f.accountId
					? o.id === f.accountId
					: o.isCategory && o.category === f.category)) ?? null
			},

			set(v) {
				if (v && v.isCategory) {
					this.bookingFilter = { category: v.category }
				} else if (v && typeof v.id === 'number') {
					this.bookingFilter = { accountId: v.id }
				} else {
					// Leeren oder eine reine Trenner-Option (id null): kein Filter.
					this.bookingFilter = null
				}
				const accountId = this.bookingFilter?.accountId ?? null
				if (accountId !== this.filterAccountId) {
					// Ein anderes Konto ist eine neue Frage: wieder genau dieses Konto.
					if (this.filterIncludeSub) { this.$emit('update:filter-include-sub', false) }
					this.$emit('update:filter-account-id', accountId)
				}
			},
		},

		/** Sichere Paare für die Sammelbestätigung: nur Buchungen, die noch ohne Beleg sind. */
		surePairs() {
			if (!this.suggestionsActive) { return [] }
			// Festgeschriebene Geschäftsjahre lassen sich nicht mehr verknüpfen.
			const rows = this.sortedJournalRows.filter((r) => !this.attachmentCountMap[r.id] && !this.isDateClosed(r.date))
			return sureSuggestionPairs(this.suggestionItems, this.suggestionNames, rows)
		},

		suggestionsActive() { return this.canWrite && this.watchMode },

		sortedJournalRows() { return this.applySort(this.journalRows, this.sort.journal) },
		// Einmal je Datenstand statt je Tastendruck, siehe lib/search.js.
		journalSearchIndex() { return buildSearchIndex(this.journalRows, journalSearch.fields, journalSearch.cents) },
		searchQuery() { return prepareQuery(this.bookingSearch) },
		filteredJournalRows() {
			let rows = this.sortedJournalRows
			const q = this.searchQuery
			if (q) {
				const index = this.journalSearchIndex
				rows = rows.filter((r) => matchesQuery(index.get(r.id), q))
			}
			const filter = this.effectiveBookingFilter
			if (filter) {
				rows = rows.filter((r) => journalRowMatchesAccountFilter(r, filter, this.accountsById, this.t))
			}
			if (this.filterFrom || this.filterTo) {
				rows = rows.filter((r) => journalRowInDateRange(r, this.filterFrom, this.filterTo))
			}
			if (this.journalOnlyNoAttachment) {
				rows = rows.filter((r) => !this.attachmentCountMap[r.id])
			}
			return rows
		},

		// Saldo aller Treffer (Issue #427), nicht nur der dargestellten Zeilen;
		// null ohne Filter und ohne Suche. Die Rechenweise hängt am Kontofilter,
		// siehe lib/journalBalance.js; die Beschriftung nennt sie, weil der
		// Tooltip mobil und per Tastatur nicht erreichbar ist. Einnahmen minus
		// Ausgaben tragen Vorzeichen und Farbe unabhängig von der Einstellung
		// amount_display. Soll minus Haben eines Kontos bleibt ohne Farbe: ob
		// ein Sollsaldo gut oder schlecht ist, hängt an der Kontoart.
		journalBalance() {
			if (this.bookingView !== 'journal' || (!this.journalFilterActive && !this.searchQuery) || !this.filteredJournalRows.length) { return null }
			const filter = this.effectiveBookingFilter
			const { cents, mode } = filteredBalance(this.filteredJournalRows, filter, this.accountsById)
			const money = formatMoney(cents / 100)
			let title = this.t('Einnahmen minus Ausgaben der gefilterten Buchungen')
			if (mode === 'account') {
				const account = this.accountLabel(filter.accountId)
				title = filter.accountIds
					? this.tRaw('Soll minus Haben auf {account} inkl. Unterkonten', { account })
					: this.tRaw('Soll minus Haben auf {account}', { account })
			}
			return {
				label: mode === 'flow' ? this.t('Saldo') : this.t('Soll − Haben'),
				text: mode === 'flow' && cents > 0 ? '+' + money : money,
				cls: mode === 'flow' ? (cents > 0 ? 'pos' : (cents < 0 ? 'neg' : '')) : '',
				title,
			}
		},

		// Die tatsächlich dargestellten Buchungen: erst gefiltert, dann begrenzt.
		// Am Desktop in der Sortierung der Tabelle, mobil fest nach Datum
		// absteigend wie die Karten.
		pagedJournalRows() {
			const rows = this.isMobile ? this.filteredCardRows : this.filteredJournalRows
			return rows.slice(0, this.journalLimit)
		},

		remainingJournalRows() { return Math.max(0, this.filteredJournalRows.length - this.journalLimit) },

		// Mehrfachauswahl nur am Desktop und nur, solange es eine Aktion dafür
		// gibt: „Beleg zuordnen“ braucht den Wächter-Ordner.
		bulkSelectable() { return !this.isMobile && this.watchMode && this.canWrite },
		// Buchungen abgeschlossener Geschäftsjahre bekommen keinen Beleg mehr.
		// „Sichtbar“ heißt dargestellt: Alle-auswählen und Umschalt-Klick
		// erfassen keine Buchungen jenseits von „Weitere Buchungen anzeigen“.
		selectableVisibleRows() { return this.pagedJournalRows.filter((r) => !this.isDateClosed(r.date)) },
		selectedVisibleIds() { return this.selectableVisibleRows.filter((r) => this.selectedJournalIds.has(r.id)).map((r) => r.id) },
		allVisibleSelected() { return this.selectableVisibleRows.length > 0 && this.selectedVisibleIds.length === this.selectableVisibleRows.length },

		// Mobil: fest nach Datum absteigend – einmal je Datenstand sortiert,
		// filteredCardRows filtert dann nur noch.
		journalRowsByDateDesc() {
			return [...this.journalRows].sort((a, b) => String(b.date || '').localeCompare(String(a.date || '')) || (b.entryNo || 0) - (a.entryNo || 0))
		},

		// Mobil: Journal fest nach Datum absteigend, gruppiert nach Monat
		// (die Spaltenkopf-Sortierung der Tabelle entfällt auf Karten).
		//
		// Gruppiert wird bewusst nach KALENDERmonat („JJJJ-MM" aus dem Datum),
		// unabhängig davon, wann das Geschäftsjahr beginnt: die Trennlinien
		// dienen dem Blättern durch eine lange Liste, nicht der Abgrenzung des
		// Zeitraums. Das ist kein Rest der alten Jahres-Logik – bitte nicht auf
		// die Geschäftsjahr-Grenzen umstellen.
		filteredCardRows() {
			const visible = new Set(this.filteredJournalRows.map((r) => r.id))
			return this.journalRowsByDateDesc.filter((r) => visible.has(r.id))
		},

		// Die dargestellten Karten; die erste Karte eines Monats trägt die
		// Überschrift der Trennlinie davor.
		journalCardItems() {
			const names = [this.t('Januar'), this.t('Februar'), this.t('März'), this.t('April'), this.t('Mai'), this.t('Juni'), this.t('Juli'), this.t('August'), this.t('September'), this.t('Oktober'), this.t('November'), this.t('Dezember')]
			let prev = null
			return this.pagedJournalRows.map((r) => {
				const key = String(r.date || '').slice(0, 7)
				let divider = ''
				if (key !== prev) {
					const m = parseInt(key.slice(5, 7), 10)
					divider = (names[m - 1] || '?') + ' ' + key.slice(0, 4)
					prev = key
				}
				return { r, divider }
			})
		},

		// Kassenprüfung: fehlende/doppelte Buchungsnummern im gewählten Zeitraum
		// (bei „Alle Zeiträume" nicht sinnvoll, da je Geschäftsjahr nummeriert
		// wird).
		journalNumberIssues() {
			if (!this.selectedPeriodId) { return null }
			const nos = this.journalRows
				.map((r) => r.entryNo)
				.filter((n) => n !== null && n !== undefined)
				.map(Number)
				.sort((a, b) => a - b)
			if (!nos.length) { return null }
			const missing = []
			const duplicates = []
			for (let i = 1; i < nos.length; i++) {
				if (nos[i] === nos[i - 1]) { duplicates.push(nos[i]); continue }
				for (let n = nos[i - 1] + 1; n < nos[i] && missing.length <= 20; n++) { missing.push(n) }
			}
			if (!missing.length && !duplicates.length) { return null }
			return { missing, duplicates: [...new Set(duplicates)] }
		},

		// Verknüpft Journal-Zeilen mit ihrer bankstämmigen Buchung, damit in
		// "Alle Buchungen" direkt eine Zuordnungsregel angelegt werden kann.
		// Kommt fertig gefiltert vom Server (Zeitraum, Zahlungspartner, Gegenkonto).
		txByJournalId() { return this.txContext.byJournal },

		unassignedTransactions() { return this.transactions.filter((t) => t.status === 'unassigned') },
		transactionSearchIndex() { return buildSearchIndex(this.unassignedTransactions, transactionSearch.fields, transactionSearch.cents) },

		currentTransactions() {
			let txs = this.applySort(this.unassignedTransactions, this.sort.transactions)
			const q = this.searchQuery
			if (q) {
				const index = this.transactionSearchIndex
				txs = txs.filter((t) => matchesQuery(index.get(t.id), q))
			}
			return txs
		},

		pagedTransactions() { return this.currentTransactions.slice(0, this.txLimit) },

		remainingTransactions() { return Math.max(0, this.currentTransactions.length - this.txLimit) },

		assignProgress() {
			const { total, assigned: done } = this.txContext.progress
			return { total, done, pct: total ? Math.round((done / total) * 100) : 0 }
		},

		openItemAccountOption: {
			get() { return this.accountOptionFor(this.openItemForm.accountId) },
			set(v) { this.openItemForm.accountId = v ? v.id : null },
		},

		// Chips mit Zähler: „Überfällig“ (eine Teilmenge von „Offen“) und „Erlassen“
		// (nur Forderungen) erscheinen erst, wenn es sie gibt. Der Reiter-Badge zählt
		// genau die überfälligen; so lässt sich seine Zahl in der Liste nachvollziehen.
		openItemFilterOptions() {
			// Die Zähler kommen aus der Datenbank (openItemCounts), nicht aus der geladenen Liste:
			// diese enthält nur den gewählten Status.
			const c = this.openItemCounts
			return [
				{ key: 'open', label: this.t('Offen'), count: c.open },
				...(c.overdue > 0 ? [{ key: 'overdue', label: this.t('Überfällig'), count: c.overdue }] : []),
				{ key: 'paid', label: this.t('Bezahlt'), count: c.paid },
				...(c.waived > 0 ? [{ key: 'waived', label: this.t('Erlassen'), count: c.waived }] : []),
				{ key: 'cancelled', label: this.t('Storniert'), count: c.cancelled },
				{ key: 'all', label: this.t('Alle'), count: c.all },
			]
		},

		// Ein Filter, dessen Chip verschwunden ist (letzter überfälliger Posten
		// bezahlt), fällt auf „Offen“ zurück statt auf eine leere Liste.
		activeOpenItemFilter() {
			return this.openItemFilterOptions.some((f) => f.key === this.openItemFilter) ? this.openItemFilter : 'open'
		},

		filteredOpenItems() {
			const key = this.activeOpenItemFilter
			if (key === 'all') { return this.openItems }
			if (key === 'overdue') { return this.openItems.filter((o) => o.status === 'open' && o.overdue) }
			return this.openItems.filter((o) => o.status === key)
		},

		hasClaimRows() { return this.filteredOpenItems.some((o) => this.isClaim(o)) },
	},

	watch: {
		// Suchfeld beim Wechsel zwischen "Alle Buchungen"/"Zuzuordnen" leeren
		// (Original-Verhalten aus App.vue's bookingView-Watcher).
		bookingView(v) {
			clearTimeout(this.searchTimer)
			if (this.$refs.searchField) { this.$refs.searchField.value = '' }
			this.bookingSearch = ''
			this.clearJournalSelection()
			if (v === 'openitems') { this.loadOpenItems(this.activeOpenItemFilter) }
		},

		// Ein Filterwechsel lädt den gewählten Status nach (auch der Rückfall auf „Offen“,
		// wenn der gewählte Chip verschwindet). Nachladen nach Aktionen behält den Filter.
		activeOpenItemFilter(key) {
			if (this.bookingView === 'openitems') { this.loadOpenItems(key) }
		},

		// Eine Auswahl gilt für die Buchungen, die gerade auf dem Schirm sind:
		// anderer Zeitraum oder Wächter-Ordner aus, dann von vorn.
		selectedPeriodId() {
			this.clearJournalSelection()
			this.loadReceiptSuggestions()
			this.journalLimit = JOURNAL_PAGE
		},

		// Neue Auswahl, neue Liste: wieder mit den ersten JOURNAL_PAGE Buchungen.
		bookingSearch() {
			this.journalLimit = JOURNAL_PAGE
			this.txLimit = JOURNAL_PAGE
		},

		bookingFilter() { this.journalLimit = JOURNAL_PAGE },
		filterFrom() { this.journalLimit = JOURNAL_PAGE },
		filterIncludeSub() { this.journalLimit = JOURNAL_PAGE },
		filterTo() { this.journalLimit = JOURNAL_PAGE },

		filterAccountId: {
			handler() { this.applyFilterAccountId() },
			immediate: true,
		},

		// Kaltstart per Link: das Konto kann vor den Konten ankommen.
		accountsById() { this.applyFilterAccountId() },
		journalOnlyNoAttachment() { this.journalLimit = JOURNAL_PAGE },

		// Nach jeder Änderung an Belegen und beim Ein-/Ausschalten des
		// Wächter-Ordners. Nicht an attachmentCountMap: die legt jedes Nachladen
		// des Journals neu an, und jeder Abruf kostet einen Ordnerscan.
		attachmentsRevision() { this.loadReceiptSuggestions() },
		suggestionsActive() { this.loadReceiptSuggestions() },
		bulkSelectable(v) { if (!v) { this.clearJournalSelection() } },

		// Die Vorschläge für Rechnungen hängen an den unzugeordneten Umsätzen: neu holen, wenn sich die Liste ändert.
		// Nur bei geaenderter Anzahl unzugeordneter Umsaetze, nicht bei jedem Nachladen.
		unassignedCount() { this.loadInvoiceSuggestions(); this.loadReimbursementSuggestions() },
		invoicesActive() { this.loadInvoiceSuggestions() },
	},

	mounted() {
		this.loadReceiptSuggestions()
		this.loadInvoiceSuggestions()
		this.loadReimbursementSuggestions()
		if (this.bookingView === 'openitems') { this.loadOpenItems(this.activeOpenItemFilter) }
	},

	beforeUnmount() {
		clearTimeout(this.searchTimer)
	},

	methods: {
		/**
		 * CSV-Export des Journals. Ungefiltert lädt der Link selbst das ganze
		 * Journal des Zeitraums. Ist die Liste gefiltert (Konto, Zeitraum,
		 * Suche, „nur ohne Beleg“), kommen genau die angezeigten Buchungen –
		 * auch die jenseits von „Weitere Buchungen anzeigen“.
		 *
		 * @param {Event} event Klick auf den Export-Link
		 */
		async exportJournal(event) {
			if (!this.journalFilterActive && !this.searchQuery) { return }
			event.preventDefault()
			try {
				const res = await api.exportJournalSelection(this.selectedPeriodId, this.filteredJournalRows.map((r) => r.id))
				const name = /filename="?([^";]+)/.exec(res.headers['content-disposition'] || '')?.[1] || 'journal.csv'
				const link = document.createElement('a')
				link.href = URL.createObjectURL(res.data)
				link.download = name
				document.body.appendChild(link)
				link.click()
				link.remove()
				setTimeout(() => URL.revokeObjectURL(link.href), 1000)
			} catch {
				showError(this.t('Das Journal konnte nicht exportiert werden.'))
			}
		},

		currencySymbol,
		formatMoney,
		formatDate,
		levelIcon,

		// Halb getippte Jahre nicht melden, sonst leert die URL-Prüfung das Feld (#453).
		onDateFilterInput(event, value) {
			const input = dateFilterInput(value)
			if (input.commit) { this.$emit(event, input.value) }
		},

		clearDateFilter() {
			this.$emit('update:filter-from', null)
			this.$emit('update:filter-to', null)
		},

		/**
		 * Übernimmt den Kontofilter von außen (Prop filterAccountId). null hebt
		 * nur einen Konto-, keinen Kategoriefilter auf. Ein noch nicht geladenes
		 * Konto holt der Watcher auf accountsById nach.
		 */
		applyFilterAccountId() {
			const id = this.filterAccountId
			const current = this.bookingFilter?.accountId ?? null
			if (id === current) { return }
			if (id === null) {
				this.bookingFilter = null
			} else if (this.accountsById[id]) {
				this.bookingFilter = { accountId: id }
			}
		},

		// --- Belegvorschläge (#229) ---------------------------------------
		async loadReceiptSuggestions() {
			if (!this.suggestionsActive) {
				this.suggestionItems = {}
				this.suggestionNames = {}
				return
			}
			// Nur die jüngste Antwort zählt (Zeitraumwechsel, schnelle Änderungen).
			const request = ++this.suggestionRequest
			try {
				const { data } = await api.receiptSuggestions(this.selectedPeriodId)
				if (request !== this.suggestionRequest) { return }
				// items/names sind bei „keine Treffer“ leere Arrays statt Objekte.
				this.suggestionItems = data.items || {}
				this.suggestionNames = data.names || {}
			} catch {
				if (request !== this.suggestionRequest) { return }
				// Vorschläge sind eine Zugabe: ohne sie bleibt die Liste, wie sie war.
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

		onSuggestionsLinked({ linked }) {
			// Der Server hat den Änderungsstand nur bei Treffern erhöht; Zähler
			// und Vorschläge ziehen dann über App.vue nach.
			if (linked.length) { this.$emit('attachments-changed') }
			// Auch ohne Treffer neu laden: übersprungene Paare sind veraltet (zugeordnet, gesperrt, weg).
			this.loadReceiptSuggestions()
		},

		// --- Rechnungen (Epic #168) ---------------------------------------
		async loadInvoiceSuggestions() {
			if (!this.invoicesActive || !this.canWrite) {
				this.invoiceSuggestions = {}
				return
			}
			try {
				const { data } = await api.invoiceSuggestions()
				this.invoiceSuggestions = data || {}
			} catch {
				// Die Vorschläge sind eine Hilfe, kein Muss: ohne sie bleibt das Zuordnen wie gewohnt.
				this.invoiceSuggestions = {}
			}
		},

		// --- Auslagen: Kontoumsatz einer freigegebenen Auslage zuordnen ---------
		async loadReimbursementSuggestions() {
			if (!this.reimbursementsVisible || !this.canWrite) {
				this.reimbursementSuggestions = {}
				this.reimbursementsPayable = false
				return
			}
			try {
				const { data } = await api.reimbursementSuggestions()
				this.reimbursementSuggestions = data.suggestions || {}
				this.reimbursementsPayable = !!data.payable
			} catch {
				// Eine Hilfe, kein Muss: ohne sie bleibt das Zuordnen wie gewohnt.
				this.reimbursementSuggestions = {}
				this.reimbursementsPayable = false
			}
		},

		reimbursementSuggestionsFor(tx) {
			return tx.status === 'unassigned' ? (this.reimbursementSuggestions[tx.id] || []) : []
		},

		reimbursementChipLabel(s) {
			const name = s.number || `#${s.reimbursementId}`
			return s.exact ? this.t('✓ Auslage {number}', { number: name }) : this.t('Auslage {number}: Betrag weicht ab', { number: name })
		},

		reimbursementChipTitle(s) {
			return this.tRaw('{name}, {amount}', { name: s.memberName, amount: formatMoney(s.amountCents / 100) })
		},

		/** Öffnet den Zuordnungsdialog; `reimbursementId` ist die erkannte Auslage, oder null zum Selberwählen. */
		assignToReimbursement(tx, reimbursementId) {
			this.reimbursementAssign = { tx, reimbursementId }
		},

		onReimbursementAssigned() {
			this.reimbursementAssign = null
			showSuccess(this.t('Der Umsatz wurde der Auslage zugeordnet.'))
			this.$emit('reimbursement-booking-changed')
			this.loadReimbursementSuggestions()
		},

		invoiceSuggestionsFor(tx) {
			return tx.status === 'unassigned' ? (this.invoiceSuggestions[tx.id] || []) : []
		},

		invoiceChipLabel(s) {
			if (s.overpay) { return this.t('Rechnung {number}: Betrag zu hoch', { number: s.number }) }
			if (s.exact) { return this.t('✓ Rechnung {number}', { number: s.number }) }
			return this.t('Teilzahlung auf {number}', { number: s.number })
		},

		invoiceChipTitle(s) {
			const rest = this.tRaw('{name}, offen {amount}', { name: s.debtorName, amount: formatMoney(s.remainingCents / 100) })
			return `${s.text} ${rest}`
		},

		async assignToInvoice(tx, s) {
			this.invoiceBusy = tx.id
			try {
				await api.payInvoice(s.invoiceId, tx.id)
				showSuccess(this.t('Der Umsatz wurde der Rechnung {number} zugeordnet.', { number: s.number }))
				this.$emit('invoice-paid')
			} catch (e) {
				showError(errMsg(e, this.t('Die Zuordnung zur Rechnung ist fehlgeschlagen.')))
			} finally {
				this.invoiceBusy = null
			}
		},

		amountClass,
		flowClass,
		flowLabel,
		formatFlowMoney,
		transactionFlow,
		/**
		 * Zugeordnet, aber ohne einzelnes Gegenkonto = der Umsatz wurde auf
		 * mehrere verteilt. contra_account_id bleibt dann leer, siehe
		 * BookingService::doAssign().
		 */
		isSplitAssigned(tx) {
			return tx.status === 'assigned' && !tx.contraAccountId
		},

		// Entprellt: gefiltert wird erst, wenn die Eingabe kurz ruht. Leeren
		// wirkt sofort.
		onSearchInput(event) {
			const v = event.target.value
			clearTimeout(this.searchTimer)
			if (!v.trim()) {
				this.bookingSearch = ''
				return
			}
			this.searchTimer = setTimeout(() => { this.bookingSearch = v }, 150)
		},

		showMoreJournalRows() { this.journalLimit += JOURNAL_PAGE },

		showMoreTransactions() { this.txLimit += JOURNAL_PAGE },

		canAttachToTx(tx) {
			return this.watchMode && this.canWrite && !this.isDateClosed(tx.bookingDate)
		},

		/**
		 * Klick auf das Kästchen einer Zeile. Das Kästchen hat beim click schon
		 * umgeschaltet; mit Umschalttaste bekommen alle sichtbaren Zeilen
		 * zwischen dem letzten Klick und dieser denselben Zustand.
		 *
		 * @param {number} id Buchung
		 * @param {MouseEvent} event der Klick
		 */
		onSelectClick(id, event) {
			const ids = event.shiftKey ? rangeIds(this.selectableVisibleRows, this.lastSelectedId, id) : [id]
			this.setSelected(ids, event.target.checked)
			this.lastSelectedId = id
		},

		selectAllVisible(checked) {
			this.setSelected(this.selectableVisibleRows.map((r) => r.id), checked)
		},

		setSelected(ids, checked) {
			const next = new Set(this.selectedJournalIds)
			for (const id of ids) {
				if (checked) { next.add(id) } else { next.delete(id) }
			}
			this.selectedJournalIds = next
		},

		clearJournalSelection() {
			this.selectedJournalIds = new Set()
			this.lastSelectedId = null
		},

		async attachReceiptToSelected() {
			this.bulkBusy = true
			try {
				if (await this.openFolderPickerForBookings(this.selectedVisibleIds)) { this.clearJournalSelection() }
			} finally { this.bulkBusy = false }
		},

		pendingFor(tx) {
			return this.txPendingFiles[tx.id] || []
		},

		inboxViewUrl(fileId) {
			return api.attachmentInboxViewUrl(fileId)
		},

		openItemStatusLabel,
		claimTypeLabel,

		/** Zugänglicher Name des Sprung-Knopfs. Der Debitor steht nicht in einer t()-Variable (HTML-Escaping). */
		claimLinkLabel(o) {
			return `${this.canWrite ? this.t('Im Einzug bearbeiten') : this.t('Im Einzug ansehen')}: ${o.debtor}`
		},

		async createOpenItem() {
			if (!this.openItemForm.debtor || !this.openItemForm.amount) { return }
			try {
				await api.createOpenItem({
					debtor: this.openItemForm.debtor,
					description: this.openItemForm.description || null,
					amount: Number(this.openItemForm.amount),
					dueDate: this.openItemForm.dueDate || null,
					accountId: this.openItemForm.accountId,
				})
				this.openItemForm = { debtor: '', description: '', amount: '', dueDate: '', accountId: null }
				await this.loadOpenItems()
				showSuccess(this.t('Offener Posten angelegt.'))
			} catch (e) { showError(errMsg(e, this.t('Offener Posten konnte nicht angelegt werden'))) }
		},

		async markOpenItemPaid(o) {
			try { await api.markOpenItemPaid(o.id); await this.loadOpenItems(); showSuccess(this.t('Als bezahlt markiert.')) } catch (e) { showError(errMsg(e, this.t('Konnte nicht als bezahlt markiert werden'))) }
		},

		async cancelOpenItem(o) {
			try { await api.cancelOpenItem(o.id); await this.loadOpenItems(); showSuccess(this.t('Storniert.')) } catch (e) { showError(errMsg(e, this.t('Konnte nicht storniert werden'))) }
		},

		async reopenOpenItem(o) {
			try { await api.reopenOpenItem(o.id); await this.loadOpenItems(); showSuccess(this.t('Wieder geöffnet.')) } catch (e) { showError(errMsg(e, this.t('Konnte nicht wieder geöffnet werden'))) }
		},

		accountLabel(id) {
			const acc = this.accountsById[id]
			return acc ? accountLabel(acc) : `#${id}`
		},

		/**
		 * Vorschlags-IDs, für die der Chip einer Bankzeile steht (#321), als
		 * Attribut für die E2E-Tests; null lässt das Attribut weg.
		 *
		 * @param {object} tx Bankzeile
		 * @return {string|null}
		 */
		proposalIdsAttr(tx) {
			const ids = this.suggestionsById[tx.id]?.proposalIds
			return ids?.length ? ids.join(',') : null
		},

		/**
		 * Wofür ein Vorschlags-Chip steht (#321): Text und Betrag jedes
		 * Vorschlags, für Titel und Screenreader-Beschreibung. null bei Chips
		 * aus Regeln oder Verlauf.
		 *
		 * @param {object} tx Bankzeile
		 * @param {string} separator Trenner zwischen den Vorschlägen
		 * @return {string|null}
		 */
		proposalChipDetails(tx, separator = '; ') {
			const details = this.suggestionsById[tx.id]?.details
			return details?.length ? details.join(separator) : null
		},

		accountOptionFor(id) {
			return id ? (this.accountOptionsList.find((o) => o.id === id) ?? null) : null
		},

		isSelectableOption,

		accountFilterBy,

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

		/** Richtung eines Bankumsatzes; neutral ('') in der Standarddarstellung. */
		txFlow(tx) {
			return this.amountDisplay === 'signed' ? transactionFlow(tx) : ''
		},

		/**
		 * Farbklasse am Betrag eines Bankumsatzes. In der Standarddarstellung
		 * bleibt es beim Stand vor der Einstellung: der Abgang rot, am Handy
		 * zusätzlich der Eingang grün; das Vorzeichen liefert die Bank selbst.
		 */
		txAmountClass(tx, mobile = false) {
			if (this.amountDisplay === 'signed') { return flowClass(transactionFlow(tx)) }
			if (mobile) { return tx.amount < 0 ? 'neg' : 'pos' }
			return amountClass(tx.amount)
		},
	},
}
</script>
