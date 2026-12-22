<template>
	<div class="vbh-debtor-list">
		<div class="vbh-filterbar">
			<input
				v-model="query"
				class="vbh-search vbh-debtor-search"
				type="search"
				:placeholder="t('Name, Ort, Kundennummer oder E-Mail suchen …')"
				:aria-label="t('Empfänger durchsuchen')">
			<NcButton v-if="canWrite" variant="secondary" @click="edit(null)">
				<template #icon>
					<NcIconSvgWrapper :path="mdiPlus" :size="20" />
				</template>
				{{ t('Neuer Empfänger') }}
			</NcButton>
		</div>
		<div class="vbh-sectionbody">
			<p class="vbh-hint">
				{{ t('Änderungen gelten für künftige Rechnungen und offene Entwürfe. Festgeschriebene Rechnungen behalten ihre Anschrift.') }}
			</p>
			<NcLoadingIcon v-if="loading && !debtors.length" :size="32" :name="t('Wird geladen…')" />
			<p v-else-if="!debtors.length" class="vbh-empty">
				{{ query.trim() ? t('Kein Empfänger passt zur Suche.') : t('Noch keine Empfänger. Sie entstehen beim Schreiben einer Rechnung oder hier.') }}
			</p>
			<div v-else class="vbh-tablecard">
				<table class="vbh-table vbh-stack vbh-debtor-table">
					<thead>
						<tr>
							<th>{{ t('Name') }}</th>
							<th>{{ t('Anschrift') }}</th>
							<th>{{ t('E-Mail') }}</th>
							<th>{{ t('Kundennummer') }}</th>
							<th v-if="canWrite">
								<span class="hidden-visually">{{ t('Aktionen') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="d in debtors" :key="d.id">
							<td class="vbh-stack-title">
								<strong>{{ d.name }}</strong>
								<span v-if="d.name2" class="vbh-debtor-sub">{{ d.name2 }}</span>
							</td>
							<td>{{ addressLine(d) || '–' }}</td>
							<td class="vbh-debtor-mail">
								{{ d.email || '–' }}
							</td>
							<td>{{ d.customerNo || '–' }}</td>
							<td v-if="canWrite">
								<div class="vbh-debtor-actions">
									<NcButton
										variant="tertiary"
										:aria-label="tRaw('{name} bearbeiten', { name: d.name })"
										:title="t('Empfänger bearbeiten')"
										@click="edit(d)">
										<template #icon>
											<NcIconSvgWrapper :path="mdiPencil" :size="20" />
										</template>
									</NcButton>
									<NcButton
										variant="tertiary"
										:aria-label="tRaw('{name} löschen', { name: d.name })"
										:title="t('Empfänger löschen')"
										@click="remove(d)">
										<template #icon>
											<NcIconSvgWrapper :path="mdiDelete" :size="20" />
										</template>
									</NcButton>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
				<div class="vbh-tablecount">
					{{ debtors.length >= SERVER_LIMIT ? t('Es werden höchstens 200 Empfänger angezeigt. Grenzen Sie die Liste mit der Suche ein.') : n('%n Empfänger', '%n Empfänger', debtors.length) }}
				</div>
			</div>
		</div>
		<DebtorDialog
			:show="dialog.open"
			:debtor="dialog.debtor"
			@close="dialog.open = false"
			@update:show="dialog.open = $event"
			@saved="onSaved" />
	</div>
</template>

<script>
import { mdiDelete, mdiPencil, mdiPlus } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import DebtorDialog from './DebtorDialog.vue'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { addressLine } from '../lib/debtorAddress.js'
import { errMsg } from '../lib/format.js'
import { tRaw } from '../lib/l10n.js'

/** So viele Empfänger liefert der Server höchstens (DebtorMapper::search). */
const SERVER_LIMIT = 200

/** Die Rechnungsempfänger als Liste im Reiter „Rechnungen“ (#458): suchen, anlegen, ändern, löschen. */
export default {
	name: 'DebtorList',
	components: { DebtorDialog, NcButton, NcIconSvgWrapper, NcLoadingIcon },
	props: {
		canWrite: { type: Boolean, default: false },
	},

	emits: ['changed'],

	setup() {
		return { askConfirm: useConfirm().askConfirm, mdiDelete, mdiPencil, mdiPlus, SERVER_LIMIT }
	},

	data() {
		return { query: '', debtors: [], loading: false, dialog: { open: false, debtor: null } }
	},

	watch: {
		query() {
			clearTimeout(this.searchTimer)
			this.searchTimer = setTimeout(() => this.load(), 200)
		},
	},

	mounted() { this.load() },

	beforeUnmount() { clearTimeout(this.searchTimer) },

	methods: {
		addressLine,
		tRaw,

		async load() {
			// Eine langsamere, ältere Antwort darf die neuere Suche nicht überschreiben.
			const request = this.lastRequest = (this.lastRequest || 0) + 1
			this.loading = true
			try {
				const { data } = await api.debtors(this.query.trim())
				if (request === this.lastRequest) { this.debtors = data }
			} catch (e) {
				if (request === this.lastRequest) { showError(errMsg(e, this.t('Empfänger konnten nicht geladen werden.'))) }
			} finally {
				if (request === this.lastRequest) { this.loading = false }
			}
		},

		edit(debtor) { this.dialog = { open: true, debtor } },

		onSaved() {
			this.dialog.open = false
			this.load()
			// Entwürfe zeigen den aktuellen Namen des Empfängers.
			this.$emit('changed')
		},

		async remove(debtor) {
			const confirmed = await this.askConfirm(
				this.t('Empfänger löschen?'),
				tRaw('„{name}“ wird aus der Liste entfernt. Festgeschriebene Rechnungen bleiben unverändert.', { name: debtor.name }),
			)
			if (!confirmed) { return }
			try {
				await api.deleteDebtor(debtor.id)
				showSuccess(this.t('Empfänger gelöscht.'))
				await this.load()
			} catch (e) {
				showError(errMsg(e, this.t('Der Empfänger konnte nicht gelöscht werden.')))
			}
		},
	},
}
</script>

<style scoped>
.vbh-debtor-search { min-width: 260px; }

.vbh-debtor-sub { display: block; font-size: 0.88em; color: var(--color-text-maxcontrast); }

.vbh-debtor-mail { overflow-wrap: anywhere; }

.vbh-debtor-actions { display: flex; justify-content: flex-end; gap: 2px; }
</style>
