<template>
	<!-- Nicht zugeordnet (#381): was der Zeitraum auf Erfolgskonten bucht, ohne
	     dass es (voll) einem Wert der gewählten Dimension zugeordnet ist. Die
	     Buchungszeilen kommen erst beim ersten Aufklappen. -->
	<div class="vbh-budget-unallocated">
		<div class="vbh-sectionhead">
			<h4>{{ tRaw('Nicht zugeordnet (gebucht in {period})', { period: periodLabel }) }}</h4>
			<a
				v-if="unallocated.accounts.length && csvUrl"
				:href="csvUrl"
				download
				class="vbh-export-btn"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('Als CSV') }}</a>
		</div>
		<template v-if="unallocated.accounts.length">
			<div class="vbh-totals">
				<div class="vbh-total pos">
					<span>{{ t('Einnahmen') }}</span>
					<strong>{{ formatMoney(unallocated.income) }}</strong>
				</div>
				<div class="vbh-total neg">
					<span>{{ t('Ausgaben') }}</span>
					<strong>{{ formatMoney(unallocated.expense) }}</strong>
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
						<template v-for="a in unallocated.accounts" :key="a.accountId">
							<tr
								class="vbh-ccrow"
								tabindex="0"
								:aria-expanded="open[a.accountId] ? 'true' : 'false'"
								@click="toggle(a.accountId)"
								@keyup.enter="toggle(a.accountId)">
								<td class="nowrap">
									<span class="vbh-caret" :class="{ open: open[a.accountId] }">›</span> {{ a.number }}
								</td>
								<td>{{ a.name }}</td>
								<td class="num">
									{{ formatMoney(a.amount) }}
								</td>
							</tr>
							<tr v-if="open[a.accountId]" class="vbh-ccdetail">
								<td colspan="3">
									<table v-if="linesOf(a.accountId).length" class="vbh-table vbh-subtable">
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
											<tr v-for="l in linesOf(a.accountId)" :key="l.lineId">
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
									<NcLoadingIcon v-else-if="loading" :name="t('Wird geladen…')" />
								</td>
							</tr>
						</template>
					</tbody>
				</table>
			</div>
		</template>
		<p v-else class="vbh-empty">
			{{ emptyText }}
		</p>
	</div>
</template>

<script>
import { mdiDownload } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import api from '../api.js'
import { formatDate, formatMoney } from '../lib/format.js'

/**
 * Block „Nicht zugeordnet“ unter Finanzplan und Gliederungsbericht (#381) bei
 * „Ist aus“ einem Dimensionswert. Die Konten und Summen kommen vom Bericht;
 * die Buchungszeilen lädt der Block selbst beim ersten Aufklappen eines Kontos.
 */
export default {
	name: 'UnallocatedBlock',
	components: { NcIconSvgWrapper, NcLoadingIcon },
	props: {
		periodId: { type: Number, required: true },
		// Bezeichnung des Zeitraums für die Überschrift
		periodLabel: { type: String, required: true },
		// Quelle des Berichts: valueId und dimensionName werden gebraucht
		source: { type: Object, required: true },
		// { income, expense, accounts } in Euro
		unallocated: { type: Object, required: true },
		// CSV-Link; nur wenn die angezeigte Quelle der Auswahl entspricht
		csvUrl: { type: String, default: null },
	},

	data() {
		return {
			mdiDownload,
			// Buchungszeilen, einmal geladen je Zeitraum und Quelle (cacheKey)
			open: {},
			lines: null,
			loading: false,
			request: 0,
		}
	},

	computed: {
		// Zeitraum und Quelle der angezeigten Daten; ändert sich eins, gilt der Zwischenspeicher nicht mehr.
		cacheKey() { return `${this.periodId}:${this.source.valueId}` },

		// Ohne Artikel, damit der Satz zu jedem Dimensionsnamen passt; die
		// unbenannte Standarddimension heißt „Kostenstellen“.
		emptyText() {
			const dimension = this.source.dimensionName || this.t('Kostenstellen')
			return this.tRaw('Alle Buchungen des Zeitraums haben eine Zuordnung in „{dimension}“.', { dimension })
		},
	},

	watch: {
		// Neuer Zeitraum oder neue Quelle – zu und vergessen. Lädt der Bericht
		// denselben Stand neu (z. B. nach einer Buchung), gelten die Zeilen
		// ebenfalls nicht mehr; offene Konten laden sie dann sofort nach.
		unallocated() { this.sync() },
		cacheKey() { this.sync() },
	},

	created() {
		// bewusst nicht reaktiv: nur der Vergleich in sync()
		this.seenKey = this.cacheKey
		this.seenData = this.unallocated
	},

	beforeUnmount() {
		// Eine späte Antwort darf nichts mehr setzen
		this.request++
	},

	methods: {
		formatMoney,
		formatDate,

		// Beide Watcher feuern, wenn sich Zeitraum, Quelle und Konten zugleich
		// ändern; die Zeilen werden aber nur einmal verworfen oder nachgeladen.
		sync() {
			const forget = this.cacheKey !== this.seenKey
			const changed = forget || this.unallocated !== this.seenData
			this.seenKey = this.cacheKey
			this.seenData = this.unallocated
			if (changed) { this.reset(forget) }
		},

		reset(forget) {
			this.request++
			this.loading = false
			this.lines = null
			if (forget) {
				this.open = {}
			} else if (Object.values(this.open).some(Boolean)) {
				this.load()
			}
		},

		toggle(accountId) {
			this.open = { ...this.open, [accountId]: !this.open[accountId] }
			if (this.open[accountId] && this.lines === null) { this.load() }
		},

		// Alle nicht zugeordneten Zeilen des Zeitraums auf einmal; angezeigt wird je Konto gefiltert.
		async load() {
			if (this.loading) { return }
			// reset() zählt hoch: eine ältere Antwort gehört dann nicht mehr hierher.
			const request = ++this.request
			this.loading = true
			try {
				const { data } = await api.budgetUnallocated(this.periodId, this.source.valueId)
				if (request === this.request) { this.lines = data.lines }
			} catch (e) {
				if (request === this.request) { showError(e?.response?.data?.message || this.t('Buchungszeilen konnten nicht geladen werden')) }
			} finally {
				if (request === this.request) { this.loading = false }
			}
		},

		linesOf(accountId) {
			return (this.lines || []).filter((l) => l.accountId === accountId)
		},
	},
}
</script>
