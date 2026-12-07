<template>
	<div style="display: contents;">
		<div class="vbh-sectiontop">
			<div ref="subtabs" class="vbh-subtabs">
				<button :class="{ active: reportView === 'summary' }" @click="$emit('update:report-view', 'summary')">
					{{ t('Auswertung') }}
				</button>
				<button :class="{ active: reportView === 'costcenters' }" @click="$emit('update:report-view', 'costcenters')">
					{{ t('Auswertungsgruppen') }}
				</button>
				<!-- Kostenstellen an der Buchungszeile (Issue #7): nur bei eingeschaltetem Modul -->
				<button v-if="costCentersEnabled" :class="{ active: reportView === 'allocations' }" @click="$emit('update:report-view', 'allocations')">
					{{ allocationsTabName }}
				</button>
				<button :class="{ active: reportView === 'spheres' }" @click="$emit('update:report-view', 'spheres')">
					{{ t('Sphären') }}
				</button>
				<button :class="{ active: reportView === 'reserves' }" @click="$emit('update:report-view', 'reserves')">
					{{ t('Rücklagen') }}
				</button>
				<button :class="{ active: reportView === 'budget' }" @click="$emit('update:report-view', 'budget')">
					{{ t('Finanzplan') }}
				</button>
				<button :class="{ active: reportView === 'structure' }" @click="$emit('update:report-view', 'structure')">
					{{ t('Gliederung') }}
				</button>
				<button :class="{ active: reportView === 'audit' }" @click="$emit('update:report-view', 'audit')">
					{{ t('Protokoll') }}
				</button>
			</div>
			<div class="vbh-sectiontop-actions">
				<!-- Kostenstellen an der Buchungszeile (Issue #7): Druckseite und CSV -->
				<a
					v-if="costCentersEnabled && reportView === 'allocations'"
					:href="costCenterPrintUrl"
					target="_blank"
					rel="noopener"
					class="vbh-export-btn"
					:title="allocationTexts.printTitle"><NcIconSvgWrapper :path="mdiPrinter" :size="16" inline /> {{ t('Drucken') }}</a>
				<a
					v-if="costCentersEnabled && reportView === 'allocations'"
					:href="costCenterCsvUrl"
					download=""
					class="vbh-export-btn"
					:title="allocationTexts.csvTitle"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('CSV') }}</a>
				<a
					v-if="reportView === 'summary' && selectedPeriodId && !isMobile"
					:href="kassenberichtUrl"
					target="_blank"
					rel="noopener"
					class="vbh-export-btn"
					:title="t('Druckfertiger Kassenbericht für die Mitgliederversammlung (öffnet in neuem Tab, dort drucken oder als PDF speichern)')"><NcIconSvgWrapper :path="mdiPrinter" :size="16" inline /> {{ t('Kassenbericht') }}</a>
				<a
					v-if="reportView === 'summary' && selectedPeriodId && !isMobile"
					:href="kassenberichtPdfUrl"
					download=""
					class="vbh-export-btn"
					:title="t('Kassenbericht als PDF-Datei herunterladen (mit Seitenzahlen und Unterschriftsfeldern)')"><NcIconSvgWrapper :path="mdiFilePdfBox" :size="16" inline /> {{ t('PDF') }}</a>
				<span v-if="reportView === 'summary' && !isMobile" class="vbh-kurzbericht-picker">
					<input
						v-model="kurzberichtSince"
						type="date"
						class="vbh-kurzbericht-date"
						:title="t('Kurzbericht: Bewegungen seit diesem Datum')">
					<a
						:href="kurzberichtUrl"
						target="_blank"
						rel="noopener"
						class="vbh-export-btn"
						:title="t('Kurzbericht für die nächste Vorstandssitzung (öffnet in neuem Tab, dort drucken oder als PDF speichern)')"><NcIconSvgWrapper :path="mdiPrinter" :size="16" inline /> {{ t('Kurzbericht') }}</a>
				</span>
				<!-- Seltener genutzte Exporte in einem Menü statt als eigene Buttons,
				     sonst wird die Kopfzeile durch Reiter + bis zu 7 Buttons zwei-
				     bis dreizeilig (gleiches Muster wie die Zeilen-Aktionen in
				     BookingsTab.vue). Kassenbericht und Kurzbericht bleiben sichtbar,
				     das sind laut Handbuch die beiden meistgenutzten Berichte.
				     Mobil passt selbst das nicht mehr: dort lief die Zeile aus dem
				     Bild und das Menue war nicht mehr erreichbar (Issue #38), also
				     wandern auch die beiden hier hinein. -->
				<NcActions
					v-if="reportView === 'summary'"
					:menuName="t('Weitere Exporte')"
					size="small"
					:forceMenu="true">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDownload" :size="20" />
					</template>
					<NcActionLink
						v-if="isMobile && selectedPeriodId"
						:href="kassenberichtUrl"
						target="_blank"
						:title="t('Druckfertiger Kassenbericht für die Mitgliederversammlung (öffnet in neuem Tab, dort drucken oder als PDF speichern)')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPrinter" :size="16" />
						</template>
						{{ t('Kassenbericht') }}
					</NcActionLink>
					<NcActionLink
						v-if="isMobile && selectedPeriodId"
						:href="kassenberichtPdfUrl"
						download=""
						:title="t('Kassenbericht als PDF-Datei herunterladen (mit Seitenzahlen und Unterschriftsfeldern)')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiFilePdfBox" :size="16" />
						</template>
						{{ t('Kassenbericht (PDF)') }}
					</NcActionLink>
					<NcActionInput
						v-if="isMobile"
						v-model="kurzberichtSinceDate"
						type="date"
						:isNativePicker="true"
						:label="t('Bewegungen seit')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCalendarRange" :size="16" />
						</template>
					</NcActionInput>
					<NcActionLink
						v-if="isMobile"
						:href="kurzberichtUrl"
						target="_blank"
						:title="t('Kurzbericht für die nächste Vorstandssitzung (öffnet in neuem Tab, dort drucken oder als PDF speichern)')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPrinter" :size="16" />
						</template>
						{{ t('Kurzbericht') }}
					</NcActionLink>
					<NcActionLink
						v-if="selectedPeriodId"
						:href="attachmentsZipUrl"
						download=""
						:title="t('Alle Belege des Zeitraums als ZIP herunterladen (für die Kassenprüfung)')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPaperclip" :size="16" />
						</template>
						{{ t('Beleg-ZIP') }}
					</NcActionLink>
					<NcActionLink
						:href="pruefleitfadenUrl"
						target="_blank"
						:title="t('Druckfertige 1-Seiten-Kurzanleitung für Kassenprüfer/innen (öffnet in neuem Tab)')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPrinter" :size="16" />
						</template>
						{{ t('Prüfleitfaden') }}
					</NcActionLink>
					<NcActionLink
						:href="exportBalancesUrl"
						download=""
						:title="t('Saldenliste als CSV exportieren')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDownload" :size="16" />
						</template>
						{{ t('Saldenliste') }}
					</NcActionLink>
					<NcActionLink
						:href="exportReportUrl"
						download=""
						:title="t('E/A-Übersicht als CSV exportieren')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDownload" :size="16" />
						</template>
						{{ t('E/A-Übersicht') }}
					</NcActionLink>
					<NcActionLink
						:href="exportMultiyearUrl"
						download=""
						:title="t('Mehrjahresübersicht (alle Zeiträume) als CSV exportieren')">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDownload" :size="16" />
						</template>
						{{ t('Mehrjahresübersicht') }}
					</NcActionLink>
				</NcActions>
				<a
					v-if="reportView === 'budget'"
					:href="exportBudgetUrl"
					download
					class="vbh-export-btn"
					:title="t('Soll-Ist-Vergleich als CSV exportieren')"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('Soll-Ist-Vergleich') }}</a>
				<NcActions
					v-if="reportView === 'budget'"
					:menuName="t('Drucken / PDF')"
					:aria-label="t('Soll-Ist-Vergleich drucken')">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPrinter" :size="16" />
					</template>
					<NcActionLink
						v-for="d in budgetPrintDepths"
						:key="d.value"
						:href="budgetPrintUrl(d.value)"
						target="_blank"
						:closeAfterClick="true">
						{{ d.label }}
					</NcActionLink>
				</NcActions>

				<!-- Gruppierung + Pflege-Einstieg: nur in den beiden Split-Ansichten,
				     dort wo bis 0.23.1 das Pflegepanel als zweiter Block unter dem
				     Bericht stand (siehe styles.css .vbh-splitinner). Der Modus
				     entscheidet, was der Kostenstellen-Bericht ueberhaupt gruppiert,
				     gehoert also als Steuerung in die Kopfzeile statt versteckt im
				     Pflege-Modal. -->
				<span v-if="reportView === 'costcenters'" class="vbh-ccmode-picker">
					<label v-if="isAdmin" class="vbh-ccmode-label">{{ t('Gruppierung:') }}
						<select :value="costCenterMode" @change="changeCostCenterMode($event.target.value)">
							<option value="group">{{ t('2. Zahlengruppe') }}</option>
							<option value="account">{{ t('Je Konto') }}</option>
							<option value="manual">{{ t('Frei definiert') }}</option>
						</select>
					</label>
					<span v-else class="vbh-hint">{{ t('Gruppierung:') }} {{ costCenterModeLabel }}</span>
				</span>
				<NcButton
					v-if="canWrite && reportView === 'costcenters'"
					variant="secondary"
					size="small"
					@click="ccPanelOpen = true">
					{{ t('Auswertungsgruppen verwalten') }}
				</NcButton>
				<NcButton
					v-if="canWrite && costCentersEnabled && reportView === 'allocations'"
					variant="secondary"
					size="small"
					@click="bookingCcPanelOpen = true">
					{{ t('Kostenstellen verwalten') }}
				</NcButton>
				<!-- Budget je Kostenstelle (Issue #335): einen Plan gibt es je Geschäftsjahr -->
				<NcButton
					v-if="canWrite && costCentersEnabled && reportView === 'allocations' && selectedPeriodId"
					variant="secondary"
					size="small"
					@click="ccBudgetOpen = true">
					{{ t('Budget planen') }}
				</NcButton>
				<NcButton
					v-if="canWrite && reportView === 'spheres'"
					variant="secondary"
					size="small"
					@click="spherePanelOpen = true">
					{{ t('Sphären zuordnen') }}
				</NcButton>
			</div>
		</div>

		<div class="vbh-sectionbody" :class="{ 'is-split': reportView === 'costcenters' || reportView === 'spheres' }">
			<!-- AUSWERTUNG -->
			<div v-show="reportView === 'summary'">
				<div v-if="balances" class="vbh-totals">
					<div class="vbh-total pos">
						<span>{{ t('Einnahmen') }}</span><strong>{{ formatMoney(balances.totals.income) }}</strong>
					</div>
					<div class="vbh-total neg">
						<span>{{ t('Ausgaben') }}</span><strong>{{ formatMoney(balances.totals.expense) }}</strong>
					</div>
					<div class="vbh-total" :class="balances.totals.result >= 0 ? 'pos' : 'neg'">
						<span>{{ t('Ergebnis') }}</span><strong>{{ formatMoney(balances.totals.result) }}</strong>
					</div>
				</div>

				<div v-if="trendChartData.labels.length" class="vbh-chart-grid">
					<div class="vbh-chart-card vbh-chart-card--wide">
						<h4>{{ t('Mehrjahres-Trend (Einnahmen, Ausgaben, Ergebnis)') }}</h4>
						<div class="vbh-chart-wrap">
							<canvas ref="trendChart" />
						</div>
					</div>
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
									<td class="num" :class="Math.abs(b.open) > 0.005 ? 'neg' : 'pos'">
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
									<td class="num" :class="Math.abs(balances.bankTotal.open) > 0.005 ? 'neg' : 'pos'">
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

				<div class="vbh-sectionhead">
					<h4>{{ t('Saldenliste') }}</h4>
					<NcCheckboxRadioSwitch v-model="balancesIncludeChildren">
						{{ t('Werte inkl. Unterkonten') }}
					</NcCheckboxRadioSwitch>
				</div>
				<div v-if="balances && isMobile" class="vbh-cardlist">
					<div
						v-for="row in sortedBalances"
						:key="'m' + row.accountId"
						class="vbh-mcard"
						:class="{ 'vbh-mcard--parent': row.isParent }"
						:style="row.depth ? { marginLeft: (Math.min(row.depth, 3) * 14) + 'px' } : null">
						<div class="vbh-mcard-top">
							<span class="vbh-mcard-title">{{ row.number }} {{ row.name }}</span>
							<span class="vbh-mcard-amount" :class="amountClass(row.balance)">{{ formatMoney(row.balance) }}</span>
						</div>
						<div class="vbh-mcard-bottom">
							<span class="vbh-mcard-accounts">{{ tRaw('{category} · Soll {debit} · Haben {credit}', { category: row.category || typeLabel(row.type), debit: formatMoney(row.debit), credit: formatMoney(row.credit) }) }}</span>
						</div>
					</div>
				</div>
				<div v-else-if="balances" class="vbh-tablecard">
					<table class="vbh-table">
						<thead>
							<tr>
								<th class="sortable nowrap vbh-col-hide-sm" @click="toggleSort('balances', 'number')">
									{{ t('Nr.') }}{{ sortArrow('balances', 'number') }}
								</th>
								<th class="sortable" @click="toggleSort('balances', 'name')">
									{{ t('Konto') }}{{ sortArrow('balances', 'name') }}
								</th>
								<th class="sortable vbh-col-hide-sm" @click="toggleSort('balances', 'category')">
									{{ t('Kategorie') }}{{ sortArrow('balances', 'category') }}
								</th>
								<th class="sortable num vbh-col-hide-sm" @click="toggleSort('balances', 'debit')">
									{{ t('Soll') }}{{ sortArrow('balances', 'debit') }}
								</th>
								<th class="sortable num vbh-col-hide-sm" @click="toggleSort('balances', 'credit')">
									{{ t('Haben') }}{{ sortArrow('balances', 'credit') }}
								</th>
								<th class="sortable num" @click="toggleSort('balances', 'balance')">
									{{ t('Saldo') }}{{ sortArrow('balances', 'balance') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="row in sortedBalances" :key="row.accountId" :class="{ 'vbh-parentrow': row.isParent }">
								<td class="nowrap vbh-col-hide-sm">
									{{ row.number }}
								</td>
								<td :style="{ paddingLeft: (10 + (row.depth || 0) * 18) + 'px' }">
									<span v-if="row.depth" class="vbh-treeglyph">└</span>{{ row.name }}
								</td>
								<td class="vbh-col-hide-sm">
									{{ row.category }}
								</td>
								<td class="num vbh-col-hide-sm">
									{{ formatMoney(row.debit) }}
								</td>
								<td class="num vbh-col-hide-sm">
									{{ formatMoney(row.credit) }}
								</td>
								<td class="num strong">
									{{ formatMoney(row.balance) }}
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- KOSTENSTELLEN (split layout; mobil Drilldown) -->
			<div v-show="reportView === 'costcenters'" class="vbh-splitinner" :class="{ 'vbh-drill': isMobile }">
				<div v-if="!isMobile || !selectedCC" class="vbh-tree">
					<div class="vbh-treehead">
						<strong>{{ t('Auswertungsgruppen') }}</strong>
					</div>
					<div v-if="reportData" class="vbh-ccsummary">
						<span>{{ t('Gesamtergebnis') }}</span>
						<strong :class="amountClass(reportData.totals.result)">{{ formatMoney(reportData.totals.result) }}</strong>
					</div>
					<div v-if="reportData" class="vbh-treelist">
						<div
							v-for="cc in reportData.costCenters"
							:key="cc.code === null ? 'none' : cc.code"
							class="vbh-treenode"
							:class="{ selected: isCCSelected(cc) }"
							@click="selectCC(cc)">
							<span class="vbh-treenum">{{ cc.code || '–' }}</span>
							<span class="vbh-treename">{{ cc.name }}</span>
							<span class="vbh-treesaldo" :class="[amountClass(cc.result), { zero: !cc.result }]">{{ formatMoney(cc.result) }}</span>
						</div>
					</div>
					<p v-else class="vbh-hint">
						{{ t('Keine Daten. Importieren oder erfassen Sie zuerst Buchungen.') }}
					</p>
				</div>

				<div v-if="!isMobile || selectedCC" class="vbh-detail">
					<div v-if="isMobile" class="vbh-backbar">
						<button type="button" class="vbh-backbtn" @click="$emit('update:selected-c-c-code', false)">
							{{ t('‹ Auswertungsgruppen') }}
						</button>
					</div>
					<p v-if="!selectedCC" class="vbh-empty vbh-detailhint">
						{{ t('Auswertungsgruppe links auswählen.') }}
					</p>
					<template v-else>
						<div class="vbh-detailhead">
							<div><h3>{{ selectedCC.code ? selectedCC.code + ' · ' : '' }}{{ selectedCC.name }}</h3></div>
						</div>

						<div v-if="canWrite && selectedCC.code && reportData && reportData.mode !== 'account'" class="vbh-opening">
							<span>{{ t('Name:') }}</span>
							<input :value="renameName" class="vbh-rename" @input="$emit('update:rename-name', $event.target.value)">
							<NcButton variant="primary" size="small" @click="saveRename">
								{{ t('Umbenennen') }}
							</NcButton>
						</div>

						<div v-if="canWrite && !selectedCC.code" class="vbh-opening">
							<NcButton variant="secondary" size="small" @click="ccPanelOpen = true">
								{{ t('Konten zuordnen') }}
							</NcButton>
						</div>

						<div class="vbh-totals">
							<div class="vbh-total pos">
								<span>{{ t('Einnahmen') }}</span><strong>{{ formatMoney(selectedCC.income) }}</strong>
							</div>
							<div class="vbh-total neg">
								<span>{{ t('Ausgaben') }}</span><strong>{{ formatMoney(selectedCC.expense) }}</strong>
							</div>
							<div class="vbh-total" :class="selectedCC.result >= 0 ? 'pos' : 'neg'">
								<span>{{ t('Ergebnis') }}</span><strong>{{ formatMoney(selectedCC.result) }}</strong>
							</div>
						</div>

						<h4>{{ t('Beteiligte Konten') }} <span class="vbh-hint">{{ t('(Konto anklicken für Buchungen)') }}</span></h4>
						<div v-if="selectedCC.accounts.length && isMobile" class="vbh-cardlist">
							<div
								v-for="a in selectedCC.accounts"
								:key="'m' + a.accountId"
								class="vbh-mcard tappable"
								role="button"
								tabindex="0"
								@click="toggleCCAccount(a.accountId)"
								@keyup.enter="toggleCCAccount(a.accountId)">
								<div class="vbh-mcard-top">
									<span class="vbh-mcard-title"><span class="vbh-caret" :class="{ open: ccExpanded[a.accountId] }">›</span> {{ a.number }} {{ a.name }}</span>
									<span class="vbh-mcard-amount" :class="amountClass(a.balance)">{{ formatMoney(a.balance) }}</span>
								</div>
								<div v-if="ccExpanded[a.accountId]" class="vbh-cclist" @click.stop>
									<template v-if="ccBookings[a.accountId] && ccBookings[a.accountId].length">
										<div v-for="{ r, key } in ccBookingItems(a.accountId)" :key="key" class="vbh-ccbooking">
											<span class="vbh-mcard-meta">{{ formatDate(r.date) }}</span>
											<span class="vbh-ccbooking-desc">{{ r.description }}</span>
											<span class="vbh-ccbooking-amount">{{ r.debit ? formatMoney(r.debit) : formatMoney(r.credit) }}</span>
										</div>
									</template>
									<p v-else class="vbh-empty">
										{{ t('Keine Buchungen.') }}
									</p>
								</div>
							</div>
						</div>
						<div v-else-if="selectedCC.accounts.length" class="vbh-tablecard">
							<table class="vbh-table">
								<thead>
									<tr>
										<th class="nowrap">
											{{ t('Nr.') }}
										</th><th>{{ t('Konto') }}</th><th>{{ t('Art') }}</th><th class="num">
											{{ t('Betrag') }}
										</th>
									</tr>
								</thead>
								<tbody>
									<!-- :key gehoert unter Vue 3 aufs <template>, nicht mehr auf die
									     einzelnen <tr> (Muster wie beim Finanzplan unten) -->
									<template v-for="a in selectedCC.accounts" :key="a.accountId">
										<tr class="vbh-ccrow" @click="toggleCCAccount(a.accountId)">
											<td class="nowrap">
												<span class="vbh-caret" :class="{ open: ccExpanded[a.accountId] }">›</span> {{ a.number }}
											</td>
											<td>{{ a.name }}</td>
											<td><span class="vbh-typetag" :class="a.type">{{ typeLabel(a.type) }}</span></td>
											<td class="num" :class="amountClass(a.balance)">
												{{ formatMoney(a.balance) }}
											</td>
										</tr>
										<tr v-if="ccExpanded[a.accountId]" class="vbh-ccdetail">
											<td colspan="4">
												<table v-if="ccBookings[a.accountId] && ccBookings[a.accountId].length" class="vbh-table vbh-subtable">
													<thead>
														<tr>
															<th class="num vbh-col-hide-sm">
																{{ t('Nr.') }}
															</th><th class="nowrap">
																{{ t('Datum') }}
															</th><th>{{ t('Beschreibung') }}</th><th class="vbh-col-hide-sm">
																{{ t('Gegenkonto') }}
															</th><th class="num">
																{{ t('Soll') }}
															</th><th class="num">
																{{ t('Haben') }}
															</th>
														</tr>
													</thead>
													<tbody>
														<tr v-for="{ r, key } in ccBookingItems(a.accountId)" :key="key">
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
																{{ r.contra }}
															</td>
															<td class="num">
																{{ r.debit ? formatMoney(r.debit) : '' }}
															</td>
															<td class="num">
																{{ r.credit ? formatMoney(r.credit) : '' }}
															</td>
														</tr>
													</tbody>
												</table>
												<p v-else class="vbh-empty">
													{{ t('Keine Buchungen.') }}
												</p>
											</td>
										</tr>
									</template>
								</tbody>
							</table>
						</div>
						<p v-else class="vbh-empty">
							{{ t('Keine Buchungen mit Betrag in dieser Auswertungsgruppe.') }}
						</p>
					</template>
				</div>
			</div>

			<!-- SPHÄREN -->
			<div v-show="reportView === 'spheres'" class="vbh-splitinner" :class="{ 'vbh-drill': isMobile }">
				<div v-if="!isMobile || !selectedSphere" class="vbh-tree">
					<div class="vbh-treehead">
						<strong>{{ t('Sphären') }}</strong>
						<button
							type="button"
							class="vbh-sphere-help"
							:title="t('Was bedeutet das?')"
							@click="$emit('help', 'spheres')">
							?
						</button>
					</div>
					<div v-if="sphereData" class="vbh-ccsummary">
						<span>{{ t('Gesamtergebnis') }}</span>
						<strong :class="amountClass(sphereData.totals.result)">{{ formatMoney(sphereData.totals.result) }}</strong>
					</div>
					<div v-if="sphereData && sphereData.freigrenze.incomeCents > 0" class="vbh-freigrenzemini" :class="sphereData.freigrenze.level">
						{{ t('Wirtschaftlicher Geschäftsbetrieb: {income} von {threshold}', { income: formatMoney(sphereData.freigrenze.income), threshold: formatMoney(sphereData.freigrenze.threshold) }) }}
						({{ Math.round(sphereData.freigrenze.ratio * 100) }} %)
					</div>
					<div v-if="sphereData" class="vbh-treelist">
						<div
							v-for="s in sphereData.spheres"
							:key="s.code || 'none'"
							class="vbh-treenode"
							:class="{ selected: isSphereSelected(s) }"
							@click="selectSphere(s)">
							<span class="vbh-treename">{{ s.name }}</span>
							<span class="vbh-treesaldo" :class="[amountClass(s.result), { zero: !s.result }]">{{ formatMoney(s.result) }}</span>
						</div>
					</div>
					<p v-else class="vbh-hint">
						{{ t('Keine Daten. Importieren oder erfassen Sie zuerst Buchungen.') }}
					</p>
				</div>

				<div v-if="!isMobile || selectedSphere" class="vbh-detail">
					<div v-if="isMobile" class="vbh-backbar">
						<button type="button" class="vbh-backbtn" @click="$emit('update:selected-sphere-code', false)">
							{{ t('‹ Sphären') }}
						</button>
					</div>
					<p v-if="!selectedSphere" class="vbh-empty vbh-detailhint">
						{{ t('Sphäre links auswählen.') }}
					</p>
					<template v-else>
						<div class="vbh-detailhead">
							<div><h3>{{ selectedSphere.name }}</h3></div>
						</div>

						<div v-if="canWrite && !selectedSphere.code" class="vbh-opening">
							<NcButton variant="secondary" size="small" @click="spherePanelOpen = true">
								{{ t('Konten zuordnen') }}
							</NcButton>
						</div>

						<div class="vbh-totals">
							<div class="vbh-total pos">
								<span>{{ t('Einnahmen') }}</span><strong>{{ formatMoney(selectedSphere.income) }}</strong>
							</div>
							<div class="vbh-total neg">
								<span>{{ t('Ausgaben') }}</span><strong>{{ formatMoney(selectedSphere.expense) }}</strong>
							</div>
							<div class="vbh-total" :class="selectedSphere.result >= 0 ? 'pos' : 'neg'">
								<span>{{ t('Ergebnis') }}</span><strong>{{ formatMoney(selectedSphere.result) }}</strong>
							</div>
						</div>

						<h4>{{ t('Beteiligte Konten') }}</h4>
						<div v-if="selectedSphere.accounts.length" class="vbh-tablecard">
							<table class="vbh-table">
								<thead>
									<tr>
										<th class="nowrap">
											{{ t('Nr.') }}
										</th><th>{{ t('Konto') }}</th><th>{{ t('Art') }}</th><th class="num">
											{{ t('Betrag') }}
										</th>
									</tr>
								</thead>
								<tbody>
									<tr v-for="a in selectedSphere.accounts" :key="a.accountId">
										<td class="nowrap">
											{{ a.number }}
										</td>
										<td>{{ a.name }}</td>
										<td><span class="vbh-typetag" :class="a.type">{{ typeLabel(a.type) }}</span></td>
										<td class="num" :class="amountClass(a.balance)">
											{{ formatMoney(a.balance) }}
										</td>
									</tr>
								</tbody>
							</table>
						</div>
						<p v-else class="vbh-empty">
							{{ t('Keine Buchungen mit Betrag in dieser Sphäre.') }}
						</p>
					</template>
				</div>
			</div>

			<!-- RÜCKLAGEN -->
			<div v-show="reportView === 'reserves'">
				<p class="vbh-hint">
					{{ t('Rücklagen sind Eigenkapital-Konten mit festgelegter Rücklagen-Art (§ 62 AO). Zuweisungen erfolgen als normale Buchung (Experten-Modus im Buchungsdialog, Eigenkapital-zu-Eigenkapital-Umbuchung) – hier sehen Sie nur den aktuellen Stand je Art.') }}
				</p>
				<div v-if="reserveData" class="vbh-totals">
					<div class="vbh-total" :class="reserveData.total >= 0 ? 'pos' : 'neg'">
						<span>{{ t('Rücklagen gesamt') }}</span><strong>{{ formatMoney(reserveData.total) }}</strong>
					</div>
				</div>
				<div v-if="reserveData && reserveData.reserves.some(r => r.accounts.length)" class="vbh-tablecard">
					<table class="vbh-table">
						<thead>
							<tr>
								<th>{{ t('Rücklagen-Art') }}</th><th class="num">
									{{ t('Saldo') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<template v-for="r in reserveData.reserves" :key="r.kind">
								<tr class="vbh-parentrow">
									<td><strong>{{ r.name }}</strong></td>
									<td class="num strong" :class="amountClass(r.balance)">
										{{ formatMoney(r.balance) }}
									</td>
								</tr>
								<tr v-for="a in r.accounts" :key="r.kind + '-' + a.accountId">
									<td class="nowrap" style="padding-left: 24px;">
										{{ a.number }} {{ a.name }}
									</td>
									<td class="num">
										{{ formatMoney(a.balance) }}
									</td>
								</tr>
							</template>
						</tbody>
					</table>
				</div>
				<p v-else class="vbh-empty">
					{{ t('Noch keinem Konto eine Rücklagen-Art zugewiesen. Im Konto-Dialog eines Eigenkapital-Kontos festlegen (Tab Konten).') }}
				</p>
			</div>

			<!-- FINANZPLAN -->
			<div v-show="reportView === 'budget'">
				<div class="vbh-sectionhead">
					<h4>{{ t('Finanzplan & Soll-Ist-Vergleich') }}{{ budgetData ? ' ' + budgetData.label : '' }}{{ budgetSourceHeading ? ' · ' + budgetSourceHeading : '' }}</h4>
					<!-- Bis 0.32.0 stand hier ein freies Jahreszahl-Feld, das den Wert
					     nur in die lokale Jahresliste schob. Zeiträume koennen vom
					     Kalender abweichen (Issue #8), also legt sie der Server nach
					     der eingestellten Geschaeftsjahr-Regel an. -->
					<NcButton
						v-if="canWrite"
						variant="secondary"
						:disabled="creatingPeriod"
						:title="t('Legt den Zeitraum nach dem bisher letzten an – nach der eingestellten Geschäftsjahr-Regel')"
						@click="createNextPeriod">
						{{ t('Nächsten Zeitraum anlegen') }}
					</NcButton>
				</div>
				<!-- „Ist aus“ einem Dimensionswert (#381): dann stimmt der Satz über
				     die Buchungen des Zeitraums nicht, deshalb ein eigener Hinweis. -->
				<p v-if="budgetData && budgetData.source" class="vbh-hint">
					{{ tRaw('„Ist“ zeigt alle Beträge, die {value} zugeordnet sind – unabhängig vom Buchungsdatum. Das sind keine Kassenzu- oder -abflüsse des Zeitraums.', { value: budgetSourceValueLabel }) }}
				</p>
				<p v-else class="vbh-hint">
					{{ t('Planen Sie je Konto die erwarteten Einnahmen und Ausgaben (Spalte „Plan"). Geplant wird je Zweig auf genau einer Ebene – ein Oberkonto zeigt die Summe der Pläne darunter. „Ist" zeigt die tatsächlichen Buchungen des gewählten Zeitraums einschließlich aller Unterkonten, „Differenz" den Abstand zum Plan.') }}
				</p>

				<!-- Vergleich mit einer anderen Periode (Issue #114). Angezeigt wird,
				     womit der Server tatsächlich verglichen hat – bei einem neuen
				     Zeitraum wählt er selbst den Zeitraum davor. -->
				<div v-if="budgetData" class="vbh-budget-compare">
					<!-- „Ist aus“ (#381): Buchungen des Zeitraums oder ein Dimensionswert
					     über alle Buchungszeiträume. NcSelect kennt keine Gruppen, die
					     Dimension steht deshalb vorn im Eintrag. -->
					<label v-if="showBudgetSource" class="vbh-budget-compare-period vbh-budget-source">{{ t('Ist aus') }}
						<NcSelect
							v-model="budgetSourceOption"
							:options="budgetSourceSelectOptions"
							label="label"
							:clearable="false" />
					</label>
					<label class="vbh-budget-compare-period">{{ t('Vergleich mit') }}
						<NcSelect
							v-model="budgetCompareOption"
							:options="budgetCompareOptions"
							label="label"
							:disabled="!!budgetData.source"
							:clearable="false"
							:searchable="false" />
					</label>
					<div class="vbh-budget-compare-basis" role="radiogroup" :aria-label="t('Verglichen wird')">
						<NcCheckboxRadioSwitch
							:modelValue="budgetCompareBasis"
							type="radio"
							name="vbh-budget-compare-basis"
							value="actual"
							:disabled="!budgetData.comparison"
							@update:modelValue="setCompareBasis">
							{{ t('Ist') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							:modelValue="budgetCompareBasis"
							type="radio"
							name="vbh-budget-compare-basis"
							value="plan"
							:disabled="!budgetData.comparison"
							@update:modelValue="setCompareBasis">
							{{ t('Plan') }}
						</NcCheckboxRadioSwitch>
					</div>
				</div>
				<p v-if="budgetData && budgetData.source" class="vbh-hint">
					{{ t('Im Modus „Ist aus …“ gibt es keinen Vergleich.') }}
				</p>

				<div v-if="budgetData" class="vbh-totals">
					<div class="vbh-total pos">
						<span>{{ t('Einnahmen (Plan / Ist)') }}</span>
						<strong>{{ formatMoney(budgetData.totals.planIncome) }} / {{ formatMoney(budgetData.totals.actualIncome) }}</strong>
						<small v-if="budgetData.comparison" class="vbh-total-delta" :class="trendClass('income', budgetData.totals.planIncome - budgetData.totals.compareIncome)">
							{{ compareTotalText(budgetData.totals.compareIncome, budgetData.totals.compareIncomePercent) }}
						</small>
					</div>
					<div class="vbh-total neg">
						<span>{{ t('Ausgaben (Plan / Ist)') }}</span>
						<strong>{{ formatMoney(budgetData.totals.planExpense) }} / {{ formatMoney(budgetData.totals.actualExpense) }}</strong>
						<small v-if="budgetData.comparison" class="vbh-total-delta" :class="trendClass('expense', budgetData.totals.planExpense - budgetData.totals.compareExpense)">
							{{ compareTotalText(budgetData.totals.compareExpense, budgetData.totals.compareExpensePercent) }}
						</small>
					</div>
					<div class="vbh-total" :class="budgetData.totals.actualResult >= 0 ? 'pos' : 'neg'">
						<span>{{ t('Ergebnis (Plan / Ist)') }}</span>
						<strong>{{ formatMoney(budgetData.totals.planResult) }} / {{ formatMoney(budgetData.totals.actualResult) }}</strong>
						<small v-if="budgetData.comparison" class="vbh-total-delta" :class="trendClass('income', budgetData.totals.planResult - budgetData.totals.compareResult)">
							{{ compareTotalText(budgetData.totals.compareResult, budgetData.totals.compareResultPercent) }}
						</small>
					</div>
				</div>

				<BudgetTreeTable
					v-if="budgetData && budgetData.rows.length"
					:rows="budgetData.rows"
					:canWrite="canWrite"
					:conflictCount="budgetData.conflictCount || 0"
					:resetKey="budgetData.periodId"
					:comparison="budgetData.comparison"
					@save="saveBudget" />
				<p v-else-if="budgetData" class="vbh-empty">
					{{ t('Keine Einnahmen-/Ausgabenkonten vorhanden.') }}
				</p>

				<!-- Nicht zugeordnet (#381): was der Zeitraum auf Erfolgskonten bucht,
				     ohne dass es (voll) einem Wert der gewählten Dimension zugeordnet
				     ist. Die Buchungszeilen kommen erst beim ersten Aufklappen. -->
				<div v-if="budgetData && budgetData.unallocated" class="vbh-budget-unallocated">
					<div class="vbh-sectionhead">
						<h4>{{ tRaw('Nicht zugeordnet (gebucht in {period})', { period: budgetData.label }) }}</h4>
						<a
							v-if="budgetData.unallocated.accounts.length && budgetSourceId !== null"
							:href="unallocatedCsvUrl"
							download
							class="vbh-export-btn"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('Als CSV') }}</a>
					</div>
					<template v-if="budgetData.unallocated.accounts.length">
						<div class="vbh-totals">
							<div class="vbh-total pos">
								<span>{{ t('Einnahmen') }}</span>
								<strong>{{ formatMoney(budgetData.unallocated.income) }}</strong>
							</div>
							<div class="vbh-total neg">
								<span>{{ t('Ausgaben') }}</span>
								<strong>{{ formatMoney(budgetData.unallocated.expense) }}</strong>
							</div>
						</div>
						<div class="vbh-tablecard">
							<table class="vbh-table">
								<thead>
									<tr>
										<th class="nowrap">
											{{ t('Nr.') }}
										</th><th>{{ t('Konto') }}</th><th class="num">
											{{ t('Betrag') }}
										</th>
									</tr>
								</thead>
								<tbody>
									<template v-for="a in budgetData.unallocated.accounts" :key="a.accountId">
										<tr
											class="vbh-ccrow"
											tabindex="0"
											:aria-expanded="unallocatedOpen[a.accountId] ? 'true' : 'false'"
											@click="toggleUnallocated(a.accountId)"
											@keyup.enter="toggleUnallocated(a.accountId)">
											<td class="nowrap">
												<span class="vbh-caret" :class="{ open: unallocatedOpen[a.accountId] }">›</span> {{ a.number }}
											</td>
											<td>{{ a.name }}</td>
											<td class="num">
												{{ formatMoney(a.amount) }}
											</td>
										</tr>
										<tr v-if="unallocatedOpen[a.accountId]" class="vbh-ccdetail">
											<td colspan="3">
												<table v-if="unallocatedLinesOf(a.accountId).length" class="vbh-table vbh-subtable">
													<thead>
														<tr>
															<th class="nowrap">
																{{ t('Datum') }}
															</th><th class="num vbh-col-hide-sm">
																{{ t('Nr.') }}
															</th><th>{{ t('Buchungstext') }}</th><th class="num vbh-col-hide-sm">
																{{ t('Zeilenbetrag') }}
															</th><th class="num">
																{{ t('davon ohne Zuordnung') }}
															</th>
														</tr>
													</thead>
													<tbody>
														<tr v-for="l in unallocatedLinesOf(a.accountId)" :key="l.lineId">
															<td class="nowrap">
																{{ formatDate(l.date) }}
															</td>
															<td class="num vbh-col-hide-sm">
																{{ l.entryNo }}
															</td>
															<td class="vbh-purpose" :title="l.description">
																<span class="vbh-clamp">{{ l.description }}</span>
															</td>
															<td class="num vbh-col-hide-sm">
																{{ formatMoney(l.lineAmount) }}
															</td>
															<td class="num">
																{{ formatMoney(l.rest) }}
															</td>
														</tr>
													</tbody>
												</table>
												<NcLoadingIcon v-else-if="unallocatedLoading" :name="t('Wird geladen…')" />
											</td>
										</tr>
									</template>
								</tbody>
							</table>
						</div>
					</template>
					<p v-else class="vbh-empty">
						{{ unallocatedEmptyText }}
					</p>
				</div>

				<!-- PLAN-STÄNDE (Snapshots) -->
				<div v-if="budgetData" class="vbh-snapblock">
					<div class="vbh-sectionhead">
						<h4>{{ tRaw('Plan-Stände {label}', { label: budgetData.label }) }}</h4>
						<form v-if="canWrite" class="vbh-addyear" @submit.prevent="saveBudgetSnapshot">
							<input
								v-model="newSnapshotLabel"
								type="text"
								maxlength="128"
								:placeholder="t('z.B. Beschluss MV')"
								class="vbh-snaplabel-input">
							<NcButton type="submit" variant="secondary">
								{{ t('Aktuellen Plan speichern') }}
							</NcButton>
						</form>
					</div>
					<p class="vbh-hint">
						{{ t('Frieren Sie den aktuellen Finanzplan als benannten, datierten Stand ein (z.B. den in der Mitgliederversammlung beschlossenen Haushalt). Spätere Planänderungen lassen den Stand unberührt.') }}
					</p>
					<div v-if="budgetSnapshots.length" class="vbh-tablecard">
						<table class="vbh-table vbh-stack">
							<thead>
								<tr>
									<th>{{ t('Stand') }}</th>
									<th class="nowrap vbh-col-datetime">
										{{ t('Gespeichert') }}
									</th>
									<th class="num">
										{{ t('Einnahmen') }}
									</th>
									<th class="num">
										{{ t('Ausgaben') }}
									</th>
									<th class="num">
										{{ t('Ergebnis') }}
									</th>
									<th />
								</tr>
							</thead>
							<tbody>
								<tr v-for="snap in budgetSnapshots" :key="snap.id">
									<td class="vbh-stack-title">
										<strong>{{ snap.label }}</strong>
									</td>
									<td class="nowrap">
										{{ formatDateTime(snap.createdAt) }}
									</td>
									<td class="num">
										{{ formatMoney(snap.planIncome) }}
									</td>
									<td class="num">
										{{ formatMoney(snap.planExpense) }}
									</td>
									<td class="num strong" :class="snap.planResult >= 0 ? 'good' : 'bad'">
										{{ formatMoney(snap.planResult) }}
									</td>
									<td class="right nowrap">
										<div class="vbh-actions">
											<NcButton variant="tertiary" @click="openSnapshot(snap)">
												{{ t('Ansehen') }}
											</NcButton>
											<NcButton
												v-if="canWrite"
												variant="tertiary"
												:title="t('Stand löschen')"
												@click="deleteBudgetSnapshot(snap)">
												<template #icon>
													<NcIconSvgWrapper :path="mdiDelete" :size="18" />
												</template>
											</NcButton>
										</div>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
					<p v-else class="vbh-empty">
						{{ t('Noch keine Stände für diesen Zeitraum gespeichert.') }}
					</p>
				</div>
			</div>

			<!-- GLIEDERUNGSBERICHT: lädt seine Daten selbst, deshalb erst eingehängt,
			     wenn der Reiter offen ist -->
			<StructuredReportView
				v-if="reportView === 'structure'"
				:refreshKey="structuredRefreshKey"
				:isMobile="isMobile"
				:isActive="isActive"
				:view="structuredView"
				@update:view="$emit('update:structured-view', $event)"
				@openAccount="$emit('open-account', $event)"
				@openSpheres="spherePanelOpen = true" />

			<!-- KOSTENSTELLEN an der Buchungszeile (Issue #7) -->
			<CostCenterAllocationReport
				v-if="costCentersEnabled && reportView === 'allocations'"
				:periodId="selectedPeriodId"
				:dimensionId="allocationDimensionId"
				:isActive="isActive"
				:refreshKey="allocationRefreshKey + structuredRefreshKey"
				@update:dimensionId="$emit('update:allocation-dimension-id', $event)"
				@openAccount="$emit('open-account', $event)" />

			<!-- ÄNDERUNGSPROTOKOLL -->
			<div v-show="reportView === 'audit'">
				<p class="vbh-hint">
					{{ t('Wer hat wann was geändert – z. B. für die Kassenprüfung. Das Protokoll wird automatisch geführt und bleibt auch beim Zurücksetzen aller Daten erhalten.') }}
				</p>
				<label v-if="auditEntries.length" class="vbh-checkinline">
					<input v-model="auditOnlyImports" type="checkbox">
					{{ t('nur Importe (CSV, xbuc, Wachordner)') }}
				</label>
				<div v-if="filteredAuditEntries.length" class="vbh-tablecard">
					<table class="vbh-table">
						<thead>
							<tr>
								<th class="nowrap vbh-col-datetime">
									{{ t('Zeitpunkt') }}
								</th><th>{{ t('Wer') }}</th><th>{{ t('Aktion') }}</th><th>{{ t('Details') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="a in filteredAuditEntries" :key="a.id">
								<td class="nowrap">
									{{ formatDateTime(a.ts) }}
								</td>
								<td class="nowrap">
									{{ a.userId }}
								</td>
								<td class="nowrap">
									{{ t(a.action) }}
								</td>
								<td class="vbh-purpose">
									<span class="vbh-clamp">{{ auditDetailText(a) }}</span>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<NcEmptyContent v-else-if="!auditLoading && auditOnlyImports" :name="t('Keine Importe in den geladenen Einträgen')" :description="t('Ältere Einträge laden oder den Filter ausschalten.')" />
				<NcEmptyContent v-else-if="!auditLoading" :name="t('Noch keine Protokolleinträge')" :description="t('Änderungen ab Version 0.10.41 werden hier aufgezeichnet.')">
					<template #action>
						<NcButton variant="tertiary" @click="$emit('help', 'reports')">
							{{ t('Mehr dazu') }}
						</NcButton>
					</template>
				</NcEmptyContent>
				<div v-if="auditEntries.length && !auditEnd" class="vbh-loadmore">
					<NcButton variant="secondary" :disabled="auditLoading" @click="loadAudit(true)">
						{{ t('Ältere Einträge laden') }}
					</NcButton>
				</div>
			</div>
		</div>

		<!-- Pflege-Modals: v-if statt nur :show, damit die teils langen
		     Konten-Tabellen erst beim Oeffnen mounten (siehe MembersList.vue
		     fuer dasselbe Muster bei MemberDialog/MemberImportDialog). -->
		<NcModal
			v-if="canWrite && ccPanelOpen"
			labelId="vbh-modal-title-costcenters"
			size="large"
			@close="ccPanelOpen = false">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-costcenters" class="vbh-modal-title">
					{{ t('Auswertungsgruppen verwalten') }}
				</h2>
				<CostCenterPanel :mode="costCenterMode" @changed="$emit('cost-centers-changed')" />
			</div>
		</NcModal>

		<CostCenterBudgetDialog
			v-if="canWrite && ccBudgetOpen && selectedPeriodId"
			:periodId="selectedPeriodId"
			:dimensionId="allocationDimension?.id ?? null"
			:periodLabel="(periods.find((p) => p.id === selectedPeriodId) || {}).label || ''"
			@changed="allocationRefreshKey++"
			@close="ccBudgetOpen = false" />

		<NcModal
			v-if="canWrite && bookingCcPanelOpen"
			labelId="vbh-modal-title-booking-costcenters"
			size="large"
			@close="bookingCcPanelOpen = false">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-booking-costcenters" class="vbh-modal-title">
					{{ t('Kostenstellen verwalten') }}
				</h2>
				<BookingCostCenterPanel @changed="allocationRefreshKey++" />
			</div>
		</NcModal>

		<NcModal
			v-if="canWrite && spherePanelOpen"
			labelId="vbh-modal-title-spheres"
			size="large"
			@close="spherePanelOpen = false">
			<div class="vbh-modal-inner">
				<h2 id="vbh-modal-title-spheres" class="vbh-modal-title">
					{{ t('Sphären zuordnen') }}
				</h2>
				<SphereAssignPanel @changed="$emit('spheres-changed')" @help="$emit('help', 'spheres')" />
			</div>
		</NcModal>
	</div>
</template>

<script>
import { mdiCalendarRange, mdiDelete, mdiDownload, mdiFilePdfBox, mdiPaperclip, mdiPrinter } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { toRef, toRefs } from 'vue'
import NcActionInput from '@nextcloud/vue/components/NcActionInput'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import BookingCostCenterPanel from './BookingCostCenterPanel.vue'
import BudgetTreeTable from './BudgetTreeTable.vue'
import CostCenterAllocationReport from './CostCenterAllocationReport.vue'
import CostCenterBudgetDialog from './CostCenterBudgetDialog.vue'
import CostCenterPanel from './CostCenterPanel.vue'
import SphereAssignPanel from './SphereAssignPanel.vue'
import StructuredReportView from './StructuredReportView.vue'
import api from '../api.js'
import { useAccounts } from '../composables/useAccounts.js'
import { useAuth } from '../composables/useAuth.js'
import { useBalances } from '../composables/useBalances.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useDimensions } from '../composables/useDimensions.js'
import { usePeriods } from '../composables/usePeriods.js'
import { useSort } from '../composables/useSort.js'
import { budgetSourceOptions } from '../lib/budgetSource.js'
import { loadChart } from '../lib/chartLoader.js'
import { chartTheme, onThemeChange, withAlpha } from '../lib/chartTheme.js'
import { clubToday } from '../lib/clubTime.js'
import { reportEntryName, reportTexts } from '../lib/dimensionDisplay.js'
import { amountClass, budgetDiffClass, formatCurrency, formatDate, formatDateTime, formatMoney, formatPercent, roleLabel, trendClass, typeLabel } from '../lib/format.js'
import { addDays } from '../lib/invoices.js'
import { statementRowKeys } from '../lib/rowKeys.js'

export default {
	name: 'ReportsTab',
	components: { NcButton, NcActions, NcActionInput, NcActionLink, NcCheckboxRadioSwitch, NcEmptyContent, NcIconSvgWrapper, NcLoadingIcon, NcModal, NcSelect, BookingCostCenterPanel, CostCenterBudgetDialog, BudgetTreeTable, CostCenterAllocationReport, CostCenterPanel, SphereAssignPanel, StructuredReportView },
	props: {
		// Kostenstellen-Modus (group|account|manual), gesteuert ueber den
		// Gruppierungs-Waehler in der Kopfzeile (nur reportView==='costcenters').
		// saveCostCenterMode schreibt nur dieses eine Feld - seit die
		// Einstellungsseite (SettingsApp.vue) denselben Endpunkt fuer ihre
		// eigenen elf Felder benutzt, wuerde ein vollstaendiger Schreibzugriff
		// hier deren Stand mit einem veralteten Schnappschuss ueberschreiben.
		costCenterMode: { type: String, default: 'group' },
		saveCostCenterMode: { type: Function, required: true },
		// steuert (zusammen mit reportView==='summary') den Chart-Redraw des
		// Mehrjahres-Trend-Diagramms, gleiches Muster wie DashboardTab.vue.
		isActive: { type: Boolean, required: true },
		isMobile: { type: Boolean, required: true },
		reportView: { type: String, required: true },
		// reportData/budgetData/budgetSnapshots/auditEntries/auditLoading/auditEnd
		// bleiben in App.vue (per reportView-/selectedPeriodId-Watcher und
		// refreshAfterRemoteChange() geladen) - hier nur als Props gelesen.
		reportData: { type: Object, default: null },
		budgetData: { type: Object, default: null },
		// Ist oder Plan der Vergleichsperiode; die Periode selbst steht in
		// budgetData.comparison (Issue #114)
		budgetCompareBasis: { type: String, default: 'actual' },
		// „Ist aus“ (#381): ID des Dimensionswerts, null = Buchungen des Zeitraums
		budgetSource: { type: Number, default: null },
		budgetSnapshots: { type: Array, required: true },
		auditEntries: { type: Array, required: true },
		auditLoading: { type: Boolean, required: true },
		auditEnd: { type: Boolean, required: true },
		// selectedCCCode/selectedSphereCode/ccExpanded/ccBookings/renameName
		// bleiben in App.vue (Zeitraum-/Reload-Watcher setzen sie zurueck).
		selectedCCCode: { type: [Boolean, String, Number], default: false },
		selectedSphereCode: { type: [Boolean, String, Number], default: false },
		ccExpanded: { type: Object, required: true },
		ccBookings: { type: Object, required: true },
		renameName: { type: String, required: true },
		// sort wird per Referenz durchgereicht (auch vom Buchungen-Tab genutzt).
		selectCC: { type: Function, required: true },
		isCCSelected: { type: Function, required: true },
		toggleCCAccount: { type: Function, required: true },
		saveRename: { type: Function, required: true },
		selectSphere: { type: Function, required: true },
		isSphereSelected: { type: Function, required: true },
		loadAudit: { type: Function, required: true },
		// oeffnet ein Top-Level-Modal ausserhalb dieser Komponente (App.vue).
		openSnapshot: { type: Function, required: true },
		// App.vue zaehlt hoch, wenn der Gliederungsbericht neu laden soll
		// (Zeitraum-Umstellung durch andere, fremde Aenderungen).
		structuredRefreshKey: { type: Number, default: 0 },
		// Tabelle oder visuelle Ansicht des Gliederungsberichts (URL, localStorage)
		structuredView: { type: String, default: 'table' },
		// Dimension des Berichts „Kostenstellen“ (Issue #354); null = Standarddimension.
		// Steht in der URL (?dimension=) und gehört darum App.vue.
		allocationDimensionId: { type: Number, default: null },
	},

	emits: ['update:allocation-dimension-id', 'budget-changed', 'budget-compare-changed', 'budget-source-changed', 'cost-centers-changed', 'help', 'open-account', 'snapshots-changed', 'spheres-changed', 'update:cost-center-mode', 'update:rename-name', 'update:report-view', 'update:selected-c-c-code', 'update:selected-sphere-code', 'update:structured-view'],

	setup() {
		const auth = useAuth()
		const periods = usePeriods()
		const accounts = useAccounts()
		const balances = useBalances()
		const sorting = useSort()
		const dimensions = useDimensions()
		const bookingCostCenters = useBookingCostCenters()
		return {
			// Dimensionen (Issue #354): Name des Berichtseintrags, Texte und Links je Dimension
			dimensions: toRef(dimensions.state, 'dimensions'),
			dimensionsById: dimensions.dimensionsById,
			defaultDimension: dimensions.defaultDimension,
			canWrite: auth.canWrite,
			isAdmin: auth.isAdmin,
			// Schalter der Kostenstellen an der Buchungszeile (Issue #7)
			costCentersEnabled: toRef(bookingCostCenters.state, 'enabled'),
			// alle Dimensionswerte, für die Auswahl „Ist aus“ im Finanzplan (#381)
			bookingCostCenters: toRef(bookingCostCenters.state, 'bookingCostCenters'),
			// periods/selectedPeriodId aus dem usePeriods-Singleton (derselbe
			// geteilte Zustand wie in App.vue) - loadPeriods braucht der Knopf
			// „Nächsten Zeitraum anlegen" unten.
			...toRefs(periods.state),
			loadPeriods: periods.loadPeriods,
			...toRefs(accounts.state),
			accountsById: accounts.accountsById,
			childrenOf: accounts.childrenOf,
			...toRefs(balances.state),
			// Sortierung und Rueckfrage kommen aus dem gemeinsamen Zustand,
			// nicht mehr als Funktions-Props aus App.vue.
			sort: sorting.sort,
			toggleSort: sorting.toggleSort,
			sortArrow: sorting.sortArrow,
			applySort: sorting.applySort,
			askConfirm: useConfirm().askConfirm,
		}
	},

	data() {
		return {
			mdiFilePdfBox,
			mdiPrinter,
			mdiPaperclip,
			mdiDownload,
			mdiDelete,
			mdiCalendarRange,
			balancesIncludeChildren: false,
			multiyearTrendData: null,
			reserveData: null,
			kurzberichtSince: this.defaultKurzberichtSince(),
			// Doppelklick-Schutz fuer „Nächsten Zeitraum anlegen" - der Aufruf
			// legt serverseitig an, ein zweiter waere ein zweiter Zeitraum.
			creatingPeriod: false,
			newSnapshotLabel: '',
			// Protokoll: Importe (CSV/xbuc/Wachordner/Beispieldaten) ausblenden, wenn
			// nicht gebraucht - ersetzt die frühere separate Liste unter
			// Einstellungen → Daten, die dieselben Angaben nur ein zweites Mal zeigte.
			auditOnlyImports: false,
			// Pflege-Modals (Kostenstellen/Sphären) - siehe NAVIGATION-KONZEPT.md
			// Abschnitt 4 (D4-Nachtrag): Pflege bleibt bei den Berichten, aber als
			// kontextnahes Modal statt als Block unter der Split-Ansicht.
			ccPanelOpen: false,
			spherePanelOpen: false,
			// Kostenstellen an der Buchungszeile: Pflege-Modal, und ein Zaehler, der
			// den Bericht nach einer Aenderung der Stammdaten neu laden laesst.
			bookingCcPanelOpen: false,
			allocationRefreshKey: 0,
			ccBudgetOpen: false,
			// „Nicht zugeordnet“ im Finanzplan (#381): aufgeklappte Konten und die
			// Buchungszeilen, einmal geladen je Zeitraum und Quelle (unallocatedKey)
			unallocatedOpen: {},
			unallocatedLines: null,
			unallocatedLoading: false,
			unallocatedRequest: 0,
		}
	},

	computed: {
		kassenberichtUrl() { return api.kassenberichtUrl(this.selectedPeriodId) },
		kassenberichtPdfUrl() { return api.kassenberichtPdfUrl(this.selectedPeriodId) },
		pruefleitfadenUrl() { return api.pruefleitfadenUrl() },
		attachmentsZipUrl() { return api.exportAttachmentsUrl(this.selectedPeriodId) },
		exportBalancesUrl() { return api.exportBalancesUrl(this.selectedPeriodId) },
		exportReportUrl() { return api.exportReportUrl(this.selectedPeriodId) },
		costCenterPrintUrl() { return api.exportCostCenterAllocationsUrl(this.selectedPeriodId, this.allocationDimensionId) },
		costCenterCsvUrl() { return api.exportCostCenterAllocationsCsvUrl(this.selectedPeriodId, this.allocationDimensionId) },
		/** Die Dimension, die der Bericht „Kostenstellen“ zeigt (null, solange die Dimensionen nicht geladen sind). */
		allocationDimension() { return this.dimensionsById[this.allocationDimensionId ?? this.defaultDimension?.id] ?? null },
		allocationTexts() { return reportTexts(this.allocationDimension) },
		/** „Kostenstellen“ wie bisher, bei einer umbenannten Dimension deren Name, bei mehreren „Kostenstellen und Dimensionen“. */
		allocationsTabName() { return reportEntryName(this.dimensions, this.defaultDimension) },
		exportMultiyearUrl() { return api.exportMultiyearUrl() },
		// Druck und CSV bekommen immer die tatsächliche Wahl (ID oder 0), damit
		// sie nie stillschweigend anders vergleichen als der Bildschirm.
		budgetCompareId() { return this.budgetData?.comparison?.periodId ?? 0 },
		exportBudgetUrl() { return api.exportBudgetUrl(this.selectedPeriodId, this.budgetCompareId, this.budgetCompareBasis, this.budgetSourceId) },
		// Die Quelle für Druck und CSV (#381): nur, solange die angezeigten Daten
		// und die Auswahl übereinstimmen. Nach einem Zeitraumwechsel setzt App.vue
		// die Auswahl sofort zurück – die Links verlieren `source` dann schon,
		// bevor der neue Finanzplan geladen ist.
		budgetSourceId() {
			const shown = this.budgetData?.source?.valueId ?? null
			return shown !== null && shown === this.budgetSource ? shown : null
		},

		/** Auswahl „Ist aus“; NcSelect kennt keine Gruppen, also steht die Dimension vorn. */
		budgetSourceSelectOptions() {
			return budgetSourceOptions(this.dimensions, this.bookingCostCenters, this.tRaw)
				.map((o) => (o.group ? { id: o.id, label: `${o.group}: ${o.label}` } : o))
		},

		// Gewählt bleibt gewählt: auch ohne Kostenstellen-Funktion muss man zurück können.
		showBudgetSource() { return (this.costCentersEnabled && this.budgetSourceSelectOptions.length > 1) || !!this.budgetData?.source },
		budgetSourceOption: {
			get() { return this.budgetSourceSelectOptions.find((o) => o.id === this.budgetSource) ?? this.budgetSourceSelectOptions[0] },
			set(option) { this.$emit('budget-source-changed', option ? option.id : null) },
		},

		/** „2028 Budget 2028“ – Kürzel und Name des gewählten Werts */
		budgetSourceValueLabel() {
			const src = this.budgetData?.source
			if (!src) { return '' }
			return src.valueCode ? `${src.valueCode} ${src.valueName}` : src.valueName
		},

		/** Zusatz zur Überschrift; die unbenannte Standarddimension heißt wie bisher „Kostenstellen“. */
		budgetSourceHeading() {
			const src = this.budgetData?.source
			if (!src) { return '' }
			return this.tRaw('Ist aus {dimension}: {value}, alle Buchungszeiträume', { dimension: src.dimensionName || this.t('Kostenstellen'), value: this.budgetSourceValueLabel })
		},

		// Ohne Artikel, damit der Satz zu jedem Dimensionsnamen passt; die
		// unbenannte Standarddimension heißt wie in der Überschrift „Kostenstellen“.
		unallocatedEmptyText() {
			const dimension = this.budgetData?.source?.dimensionName || this.t('Kostenstellen')
			return this.tRaw('Alle Buchungen des Zeitraums haben eine Zuordnung in „{dimension}“.', { dimension })
		},

		unallocatedCsvUrl() { return api.exportBudgetUnallocatedUrl(this.budgetData?.periodId, this.budgetSourceId) },
		// Zeitraum und Quelle der angezeigten Daten; ändert sich eins, gilt der Zwischenspeicher nicht mehr.
		unallocatedKey() { return this.budgetData?.source ? `${this.budgetData.periodId}:${this.budgetData.source.valueId}` : null },
		budgetCompareOptions() {
			const own = this.budgetData?.periodId
			return [
				{ id: 0, label: this.t('Kein Vergleich') },
				...this.periods.filter((p) => p.id !== own).map((p) => ({ id: p.id, label: p.label })),
			]
		},

		budgetCompareOption: {
			get() { return this.budgetCompareOptions.find((o) => o.id === this.budgetCompareId) ?? this.budgetCompareOptions[0] },
			set(option) {
				this.$emit('budget-compare-changed', { compare: option ? option.id : 0, basis: this.budgetCompareBasis })
			},
		},

		budgetPrintDepths() {
			return [
				{ value: 'plan', label: this.t('Bis zur Planungsebene') },
				{ value: '0', label: this.t('Nur Kontengruppen') },
				{ value: '1', label: this.t('Bis zur 2. Ebene') },
				{ value: '2', label: this.t('Bis zur 3. Ebene') },
				{ value: 'all', label: this.t('Alle Unterkonten') },
			]
		},

		// Import-Aktionen tragen alle objectType 'import' (CSV-/xbuc-/Wachordner-
		// Import, Beispieldaten) - siehe die audit->log()-Aufrufe im Backend.
		filteredAuditEntries() {
			if (!this.auditOnlyImports) { return this.auditEntries }
			return this.auditEntries.filter((a) => a.objectType === 'import')
		},

		// Kurzlabel fuer Buchhalter (nur lesend) - Verwalter sehen stattdessen das
		// <select> aus changeCostCenterMode(). Gleiche drei Modi wie
		// CostCenterPanel.vue::modeLabels(), hier aber als Kurzform fuer die
		// schmale Kopfzeile statt der ausfuehrlichen Options-Beschriftung dort.
		costCenterModeLabel() {
			return {
				group: this.t('2. Zahlengruppe'),
				account: this.t('Je Konto'),
				manual: this.t('Frei definiert'),
			}[this.costCenterMode] || this.costCenterMode
		},

		selectedCC() {
			if (this.selectedCCCode === false || !this.reportData) { return null }
			return this.reportData.costCenters.find((c) => c.code === this.selectedCCCode) || null
		},

		selectedSphere() {
			if (this.selectedSphereCode === false || !this.sphereData) { return null }
			return this.sphereData.spheres.find((s) => s.code === this.selectedSphereCode) || null
		},

		// Hierarchie-Tiefe je Konto (für die Einrückung in der Saldenliste)
		accountDepth() {
			const out = {}
			for (const a of this.accounts) {
				let depth = 0
				let cur = a
				const seen = new Set([a.id])
				while (cur && cur.parentId !== null && cur.parentId !== undefined && this.accountsById[cur.parentId] && !seen.has(cur.parentId) && depth < 8) {
					cur = this.accountsById[cur.parentId]
					seen.add(cur.id)
					depth++
				}
				out[a.id] = depth
			}
			return out
		},

		balanceRows() {
			const base = this.balances ? this.balances.accounts : []
			const enrich = (r) => ({
				...r,
				depth: this.accountDepth[r.accountId] || 0,
				isParent: (this.childrenOf[r.accountId] || []).length > 0,
			})
			if (!this.balancesIncludeChildren) { return base.map(enrich) }
			const rowById = {}
			for (const r of base) { rowById[r.accountId] = r }
			const agg = (id) => {
				const r = rowById[id]
				let debit = r ? r.debit : 0
				let credit = r ? r.credit : 0
				let balance = r ? r.balance : 0
				for (const child of (this.childrenOf[id] || [])) {
					const sub = agg(child.id)
					debit += sub.debit; credit += sub.credit; balance += sub.balance
				}
				return { debit, credit, balance }
			}
			return base.map((r) => {
				const a = agg(r.accountId)
				return { ...enrich(r), debit: a.debit, credit: a.credit, balance: a.balance }
			})
		},

		sortedBalances() { return this.applySort(this.balanceRows, this.sort.balances, ['number']) },
		kurzberichtUrl() { return api.kurzberichtUrl(this.kurzberichtSince) },

		// Mobil steckt das "seit"-Datum in einem NcActionInput, und das reicht den
		// Wert als Date-Objekt durch (NcDateTimePickerNative liest getFullYear/
		// getMonth/getDate). URL und localStorage-Merker arbeiten dagegen mit
		// 'YYYY-MM-DD', deshalb diese Bruecke. Bewusst ueber die lokalen
		// Datumsteile gerechnet und nicht ueber Date.parse/toISOString:
		// new Date('2026-08-05') waere UTC-Mitternacht und damit westlich von
		// Greenwich der Vortag.
		kurzberichtSinceDate: {
			get() {
				const [y, m, d] = String(this.kurzberichtSince).split('-').map(Number)
				if (!y || !m || !d) { return null }
				return new Date(y, m - 1, d)
			},

			set(v) {
				if (!(v instanceof Date) || isNaN(v.getTime())) { return }
				const pad = (n) => String(n).padStart(2, '0')
				this.kurzberichtSince = `${v.getFullYear()}-${pad(v.getMonth() + 1)}-${pad(v.getDate())}`
			},
		},

		// steuert Laden+Redraw des Mehrjahres-Trend-Diagramms (nur in der
		// Auswertung sichtbar, und nur wenn der Berichte-Tab selbst aktiv ist).
		trendChartVisible() { return this.isActive && this.reportView === 'summary' },
		trendChartData() {
			const rows = (this.multiyearTrendData && this.multiyearTrendData.years) || []
			return {
				// Seit Issue #8 beschriftet die Bezeichnung des Zeitraums die
				// Achse - eine Jahreszahl gibt es nicht mehr, und bei Semestern
				// stuenden sonst zwei Punkte unter demselben Text.
				labels: rows.map((r) => r.label),
				income: rows.map((r) => r.income),
				expense: rows.map((r) => r.expense),
				result: rows.map((r) => r.result),
			}
		},
	},

	watch: {
		// „Nicht zugeordnet“ (#381): neuer Zeitraum oder neue Quelle – zu und vergessen.
		// Lädt App.vue denselben Stand neu (z. B. nach einer Buchung), gelten die
		// Zeilen ebenfalls nicht mehr; offene Konten laden sie dann sofort nach.
		budgetData(next, prev) {
			const sameKey = prev?.source && next?.source && prev.periodId === next.periodId && prev.source.valueId === next.source.valueId
			this.unallocatedRequest++
			this.unallocatedLoading = false
			this.unallocatedLines = null
			if (!sameKey) {
				this.unallocatedOpen = {}
			} else if (Object.values(this.unallocatedOpen).some(Boolean)) {
				this.loadUnallocated()
			}
		},

		trendChartVisible(v) {
			if (v) { this.loadMultiyearTrend() }
		},

		reportView(v) {
			if (v === 'reserves') { this.loadReserveReport() }
			this.scrollActiveSubtabIntoView()
		},

		// Die Reiterleiste ist seit Issue #38 scrollbar; solange der Tab per
		// v-show ausgeblendet ist, hat sie keine Masse und laesst sich nicht
		// scrollen. Der Sprung muss deshalb beim Sichtbarwerden nachgeholt
		// werden, nicht nur beim Wechsel der Unteransicht.
		isActive(v) {
			if (v) { this.scrollActiveSubtabIntoView() }
		},

		// Komfort: zuletzt gewaehltes "seit"-Datum geraetelokal merken (Muster
		// wie vbh_recent_accounts), reine UI-Vorbelegung, kein Pflichtfeld.
		kurzberichtSince(v) {
			try { localStorage.setItem('vbh_kurzbericht_since', v) } catch { /* voll/gesperrt - dann eben ohne */ }
		},
	},

	// chartInstances liegt bewusst NICHT in data(): Chart.js-Instanzen vertragen
	// sich nicht mit Vue 3s tiefer Proxy-Reaktivitaet, und die Instanzen werden
	// nirgends im Template gelesen, brauchen also keine Reaktivitaet.
	created() {
		this.chartInstances = {}
	},

	mounted() {
		if (this.isActive) { this.scrollActiveSubtabIntoView() }
		if (this.trendChartVisible) { this.loadMultiyearTrend() }
		if (this.reportView === 'reserves') { this.loadReserveReport() }
		// Chart.js malt die Farben einmal ins Canvas; ohne Neuzeichnen bliebe
		// nach einem Designwechsel das alte Bild stehen. Nur fuer das sichtbare
		// Diagramm - die Instanz bleibt beim Tabwechsel bestehen (v-show), ein
		// Neuaufbau fuer ein unsichtbares Canvas waere die teuerste Arbeit, die
		// ein Designwechsel ausloesen kann. Der trendChartVisible-Watcher
		// zeichnet beim Zurueckwechseln ohnehin neu.
		this.stopThemeWatch = onThemeChange(() => {
			if (this.trendChartVisible) { this.renderTrendChart(true) }
		})
	},

	beforeUnmount() {
		this.stopThemeWatch()
		Object.values(this.chartInstances).forEach((c) => c && c.destroy())
	},

	methods: {
		formatMoney,
		formatDate,
		formatDateTime,
		typeLabel,
		amountClass,
		budgetDiffClass,
		trendClass,
		roleLabel,
		errMsg(e, fallback) {
			return (e?.response?.data?.message) || fallback
		},

		// Vorbelegung fuer das Kurzbericht-"seit"-Feld: letztes gemerktes Datum,
		// sonst 30 Tage vor heute (typischer Sitzungsabstand).
		// Deep-Links (untere Leiste, Hilfe) springen direkt auf einen hinteren
		// Reiter ("reports:audit"). In der scrollbaren Leiste laege der dann
		// ausserhalb des Bildes - der aktive Reiter waere unsichtbar.
		scrollActiveSubtabIntoView() {
			this.$nextTick(() => {
				const bar = this.$refs.subtabs
				if (!bar) { return }
				const active = bar.querySelector('button.active')
				// block: 'nearest' haelt die vertikale Position fest - sonst wuerde
				// der Aufruf die ganze Seite mitscrollen.
				if (active) { active.scrollIntoView({ inline: 'nearest', block: 'nearest' }) }
			})
		},

		defaultKurzberichtSince() {
			try {
				const saved = localStorage.getItem('vbh_kurzbericht_since')
				if (saved) { return saved }
			} catch { /* voll/gesperrt - dann eben Default */ }
			return addDays(clubToday(), -30)
		},

		async loadReserveReport() {
			try { const { data } = await api.reserveReport(); this.reserveData = data } catch (e) { showError(this.errMsg(e, this.t('Rücklagen-Bericht konnte nicht geladen werden'))) }
		},

		async loadMultiyearTrend() {
			try {
				const { data } = await api.multiyearTrend()
				this.multiyearTrendData = data
				this.$nextTick(() => setTimeout(() => this.renderTrendChart(), 50))
			} catch { /* Diagramm ist eine Zusatzansicht, kein harter Fehler */ }
		},

		/** Buchungszeilen eines Kontos in der Kostenstellen-Ansicht samt Schluessel (siehe statementRowKeys). */
		ccBookingItems(accountId) {
			const rows = this.ccBookings[accountId] || []
			const keys = statementRowKeys(rows)
			return rows.map((r, j) => ({ r, key: keys[j] }))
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
		async renderTrendChart(rebuild = false) {
			if (!this.$refs.trendChart) { return }
			const Chart = await loadChart()
			// Waehrend des Nachladens kann die Ansicht gewechselt worden sein.
			const canvas = this.$refs.trendChart
			if (!canvas) { return }
			const { labels, income, expense, result } = this.trendChartData
			if (!labels.length) {
				this.destroyChart('trend')
				return
			}
			const theme = chartTheme()
			const eur = (v) => formatCurrency(v)
			const config = {
				type: 'line',
				data: {
					labels,
					datasets: [
						{
							label: this.t('Einnahmen'),
							data: income,
							borderColor: theme.success,
							backgroundColor: withAlpha(theme.success, 0.15),
							tension: 0.2,
						},
						{
							label: this.t('Ausgaben'),
							data: expense,
							borderColor: theme.error,
							backgroundColor: withAlpha(theme.error, 0.15),
							tension: 0.2,
						},
						{
							label: this.t('Ergebnis'),
							data: result,
							borderColor: theme.accent,
							backgroundColor: withAlpha(theme.accent, 0.15),
							borderDash: [5, 4],
							tension: 0.2,
						},
					],
				},

				options: {
					responsive: true,
					maintainAspectRatio: false,
					plugins: {
						legend: { labels: { color: theme.text, font: { size: 12 } } },
						tooltip: { callbacks: { label: (ctx) => ` ${ctx.dataset.label}: ${eur(ctx.raw)}` } },
					},

					scales: {
						x: { ticks: { color: theme.mutedText }, grid: { color: theme.grid } },
						y: { ticks: { color: theme.mutedText, callback: (v) => eur(v) }, grid: { color: theme.grid } },
					},
				},
			}

			// Vorhandene Instanz nur mit neuen Daten aktualisieren (ohne Animation); neu gebaut
			// wird ohne Instanz, bei einem Designwechsel oder wenn die Zeichenfläche eine andere ist.
			const chart = this.chartInstances.trend
			if (chart && !rebuild && chart.canvas === canvas) {
				chart.data = config.data
				chart.options = config.options
				chart.update('none')
				return
			}
			this.destroyChart('trend')
			this.chartInstances.trend = new Chart(canvas, config)
		},

		auditDetailText(a) {
			if (!a.details) { return '' }
			const d = a.details
			const parts = []
			if (d.entryNo !== null && d.entryNo !== undefined) { parts.push('#' + d.entryNo) }
			if (d.date) { parts.push(this.formatDate(d.date)) }
			if (d.konto) { parts.push(d.konto) }
			if (d.contra) { parts.push(d.contra) }
			if (d.description) { parts.push(d.description) }
			if (d.fileName) { parts.push(d.fileName) }
			if (d.filename) { parts.push(d.filename) }
			if (d.wer) { parts.push((d.typ === 'group' ? this.t('Gruppe') + ' ' : '') + d.wer + (d.rolle ? ' → ' + this.roleLabel(d.rolle) : '')) }
			if (d.amount !== null && d.amount !== undefined) { parts.push(this.formatMoney(d.amount)) }
			// `zeitraum`/`geschaeftsjahr` seit Issue #8; `jahr` steht noch in
			// Eintraegen aus alten Versionen und wird weiter angezeigt - das
			// Protokoll wird nie umgeschrieben.
			const label = d.zeitraum ?? d.geschaeftsjahr ?? d.jahr
			if (label !== null && label !== undefined) { parts.push(this.tRaw('Zeitraum {label}', { label })) }
			// Umbenennen, Grenze verschieben und Regelwechsel protokollieren ein
			// Vorher/Nachher - ohne diese Zeile blieben ihre Details leer.
			if (d.vorher !== undefined && d.nachher !== undefined) { parts.push(`${d.vorher} → ${d.nachher}`) }
			if (d.buchungen !== null && d.buchungen !== undefined) { parts.push(this.t('{n} Buchungen', { n: d.buchungen })) }
			if (d.neu !== null && d.neu !== undefined) { parts.push(this.t('{n} neu', { n: d.neu })) }
			if (d.duplikate !== null && d.duplikate !== undefined) { parts.push(this.t('{n} Dubletten', { n: d.duplikate })) }
			if (d.reset) { parts.push(this.t('mit Zurücksetzen')) }
			return parts.join(' · ')
		},

		// $emit ruft update:cost-center-mode synchron auf App.vue (costCenterMode
		// = $event), saveCostCenterMode() liest danach den bereits neuen Wert.
		changeCostCenterMode(value) {
			this.$emit('update:cost-center-mode', value)
			this.saveCostCenterMode()
		},

		// Haengt den Zeitraum nach dem bisher letzten an und springt hinein, damit
		// gleich fuer ihn geplant werden kann. Wo er anfaengt und aufhoert, weiss
		// nur der Server (Geschaeftsjahr-Regel), deshalb danach neu laden.
		async createNextPeriod() {
			this.creatingPeriod = true
			try {
				const { data } = await api.createPeriod()
				await this.loadPeriods()
				this.selectedPeriodId = data.id
				showSuccess(this.tRaw('Zeitraum {label} angelegt.', { label: data.label }))
			} catch (e) { showError(this.errMsg(e, this.t('Zeitraum konnte nicht angelegt werden'))) } finally { this.creatingPeriod = false }
		},

		budgetPrintUrl(depth) { return api.exportFinanzplanUrl(this.selectedPeriodId, depth, this.budgetCompareId, this.budgetCompareBasis, this.budgetSourceId) },

		toggleUnallocated(accountId) {
			this.unallocatedOpen = { ...this.unallocatedOpen, [accountId]: !this.unallocatedOpen[accountId] }
			if (this.unallocatedOpen[accountId] && this.unallocatedLines === null) { this.loadUnallocated() }
		},

		// Alle nicht zugeordneten Zeilen des Zeitraums auf einmal; angezeigt wird je Konto gefiltert.
		async loadUnallocated() {
			if (!this.unallocatedKey || this.unallocatedLoading) { return }
			// Der budgetData-Watcher zählt hoch: eine ältere Antwort gehört dann nicht mehr hierher.
			const request = ++this.unallocatedRequest
			this.unallocatedLoading = true
			try {
				const { data } = await api.budgetUnallocated(this.budgetData.periodId, this.budgetData.source.valueId)
				if (request === this.unallocatedRequest) { this.unallocatedLines = data.lines }
			} catch (e) {
				if (request === this.unallocatedRequest) { showError(this.errMsg(e, this.t('Buchungszeilen konnten nicht geladen werden'))) }
			} finally {
				if (request === this.unallocatedRequest) { this.unallocatedLoading = false }
			}
		},

		unallocatedLinesOf(accountId) {
			return (this.unallocatedLines || []).filter((l) => l.accountId === accountId)
		},

		setCompareBasis(basis) {
			this.$emit('budget-compare-changed', { compare: this.budgetCompareId, basis })
		},

		// „Ist 2025: 12.300,00 € · Δ +4,2 %" unter einer Summenkachel
		compareTotalText(value, percent) {
			const head = this.budgetData.comparison.basis === 'plan'
				? this.tRaw('Plan {label}', { label: this.budgetData.comparison.label })
				: this.tRaw('Ist {label}', { label: this.budgetData.comparison.label })
			return head + ': ' + formatMoney(value) + ' · Δ ' + formatPercent(percent)
		},

		async saveBudget(row) {
			if (!this.budgetData) { return }
			try {
				await api.setBudget(row.accountId, this.budgetData.periodId, Number(row.plan) || 0, (row.note || '').trim())
				this.$emit('budget-changed')
			} catch (e) {
				showError(this.errMsg(e, this.t('Planwert konnte nicht gespeichert werden')))
				// Abgelehnter Wert (z. B. Zweig schon anderswo geplant): Stand vom Server zurückholen.
				this.$emit('budget-changed')
			}
		},

		async saveBudgetSnapshot() {
			if (!this.budgetData) { return }
			const label = this.newSnapshotLabel.trim()
			try {
				await api.createBudgetSnapshot(this.budgetData.periodId, label)
				this.newSnapshotLabel = ''
				this.$emit('snapshots-changed')
				showSuccess(this.t('Plan-Stand gespeichert.'))
			} catch (e) { showError(this.errMsg(e, this.t('Plan-Stand konnte nicht gespeichert werden'))) }
		},

		async deleteBudgetSnapshot(snap) {
			if (!await this.askConfirm(this.t('Plan-Stand löschen'), this.tRaw('Stand „{label}" wirklich löschen?', { label: snap.label }))) { return }
			try {
				await api.deleteBudgetSnapshot(snap.id)
				this.$emit('snapshots-changed')
				showSuccess(this.t('Plan-Stand gelöscht.'))
			} catch (e) { showError(this.errMsg(e, this.t('Plan-Stand konnte nicht gelöscht werden'))) }
		},
	},
}
</script>
