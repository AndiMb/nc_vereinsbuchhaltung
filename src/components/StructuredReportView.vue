<template>
	<div class="vbh-structured">
		<div class="vbh-sectionhead">
			<h4>{{ t('Gliederungsbericht') }}{{ headPeriod ? ' ' + headPeriod.label : '' }}{{ headingSource ? ' · ' + headingSource : '' }}</h4>
			<div class="vbh-structured-actions">
				<a
					v-if="selected"
					:href="printUrl"
					target="_blank"
					rel="noopener"
					class="vbh-export-btn"
					:title="t('Druckfertiger Gliederungsbericht (öffnet in neuem Tab, dort drucken oder als PDF speichern)')"><NcIconSvgWrapper :path="mdiPrinter" :size="16" inline /> {{ t('Drucken / PDF') }}</a>
				<a
					v-if="selected"
					:href="pdfUrl"
					download=""
					class="vbh-export-btn"
					data-testid="structured-report-pdf"
					:title="t('Gliederungsbericht als PDF-Datei herunterladen (mit Seitenzahlen)')"><NcIconSvgWrapper :path="mdiFilePdfBox" :size="16" inline /> {{ t('PDF') }}</a>
				<a
					v-if="selected && view === 'table'"
					:href="csvUrl"
					download
					class="vbh-export-btn"
					:title="t('Gliederungsbericht als CSV exportieren')"><NcIconSvgWrapper :path="mdiDownload" :size="16" inline /> {{ t('CSV') }}</a>
			</div>
		</div>
		<p class="vbh-hint">
			{{ t('Derselbe Plan und dieselben Buchungen, gegliedert nach einer Vorlage – etwa für einen Zuwendungsgeber oder für die Mitgliederversammlung. Die Vorlage legt fest, nach welchen Merkmalen gegliedert wird und welche Spalten erscheinen.') }}
		</p>

		<div class="vbh-structured-toolbar">
			<div v-if="templates.length" class="vbh-structured-picker">
				<NcSelect
					:modelValue="selectedOption"
					:options="templateOptions"
					:clearable="false"
					label="label"
					:inputLabel="t('Vorlage')"
					@update:modelValue="selectTemplate($event && $event.id)" />
			</div>
			<!-- „Ist aus“ (#381): Buchungen des Zeitraums oder ein Dimensionswert
			     über alle Buchungszeiträume; nur in der Tabelle, die visuelle
			     Ansicht bleibt beim Buchungs-Ist. NcSelect kennt keine Gruppen,
			     die Dimension steht deshalb vorn im Eintrag. -->
			<label v-if="templates.length && showSourceSelect" class="vbh-budget-compare-period vbh-budget-source">{{ t('Ist aus') }}
				<NcSelect
					:modelValue="sourceOption"
					:options="sourceSelectOptions"
					label="label"
					:clearable="false"
					@update:modelValue="selectSource($event ? $event.id : null)" />
			</label>
			<div
				v-if="templates.length"
				class="vbh-segmented vbh-structured-view"
				role="group"
				:aria-label="t('Darstellung des Gliederungsberichts')">
				<button
					type="button"
					class="vbh-segmented-item"
					:class="{ active: view === 'table' }"
					:aria-pressed="view === 'table' ? 'true' : 'false'"
					@click="$emit('update:view', 'table')">
					{{ t('Tabelle') }}
				</button>
				<button
					type="button"
					class="vbh-segmented-item"
					:class="{ active: view === 'visual' }"
					:aria-pressed="view === 'visual' ? 'true' : 'false'"
					@click="$emit('update:view', 'visual')">
					{{ t('Visuell') }}
				</button>
			</div>
			<template v-if="canWrite">
				<NcButton variant="secondary" @click="openNew">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" :size="18" />
					</template>
					{{ t('Neue Vorlage') }}
				</NcButton>
				<template v-if="selected">
					<NcButton variant="secondary" @click="openCopy">
						{{ t('Kopieren und anpassen') }}
					</NcButton>
					<NcButton variant="secondary" @click="openEdit">
						{{ t('Bearbeiten') }}
					</NcButton>
					<NcButton variant="tertiary" @click="remove">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDelete" :size="18" />
						</template>
						{{ t('Löschen') }}
					</NcButton>
				</template>
				<NcActions :menuName="t('Weitere Aktionen')" :forceMenu="true">
					<NcActionButton :closeAfterClick="true" @click="addStandard">
						<template #icon>
							<NcIconSvgWrapper :path="mdiFileRestore" :size="18" />
						</template>
						{{ t('Standardvorlagen hinzufügen') }}
					</NcActionButton>
				</NcActions>
			</template>
		</div>

		<NcEmptyContent
			v-if="loaded && !templates.length"
			:name="t('Noch keine Vorlage')"
			:description="canWrite
				? t('Legen Sie eine neue Vorlage an oder holen Sie die beiden Standardvorlagen zurück („Haushaltsplan nach Titelgruppen“ und „Ergebnis je Bereich und Projekt“).')
				: t('Für den Gliederungsbericht ist noch keine Vorlage angelegt.')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiFileTreeOutline" :size="48" />
			</template>
			<template v-if="canWrite" #action>
				<div class="vbh-structured-empty-actions">
					<NcButton variant="primary" @click="openNew">
						{{ t('Neue Vorlage') }}
					</NcButton>
					<NcButton variant="secondary" @click="addStandard">
						{{ t('Standardvorlagen hinzufügen') }}
					</NcButton>
				</div>
			</template>
		</NcEmptyContent>

		<StructuredReportVisual
			v-if="view === 'visual' && selected"
			:templateId="templateId"
			:periodId="selectedPeriodId"
			:refreshKey="visualRefreshKey"
			:isMobile="isMobile"
			:isActive="isActive"
			@loaded="visualPeriod = $event"
			@state="visualState = $event"
			@openAccount="$emit('open-account', { ...$event, periodId: visualPeriod ? visualPeriod.id : null })"
			@openSpheres="$emit('open-spheres')" />
		<template v-else-if="view === 'table'">
			<NcNoteCard v-if="report && selected && !report.hasSpheres" type="info">
				<p>{{ t('Noch kein Einnahmen- oder Ausgabenkonto hat eine Sphäre. Die Standardvorlagen trennen danach den ideellen Bereich von den Projekten – bis dahin steht alles unter „Ohne Sphäre“.') }}</p>
				<NcButton v-if="canWrite" variant="secondary" @click="$emit('open-spheres')">
					{{ t('Sphären zuordnen') }}
				</NcButton>
			</NcNoteCard>
			<NcNoteCard v-for="w in (report && selected ? report.warnings : [])" :key="w.code" type="warning">
				{{ w.message }}
			</NcNoteCard>
			<p v-if="report && selected && report.source" class="vbh-hint">
				{{ tRaw('„Ist“ zeigt alle Beträge, die {value} zugeordnet sind – unabhängig vom Buchungsdatum. Das sind keine Kassenzu- oder -abflüsse des Zeitraums.', { value: sourceLabel }) }}
			</p>
			<p v-if="report && selected && report.hiddenColumns > 0" class="vbh-hint">
				{{ n('Eine Spalte eines früheren Zeitraums ist ausgeblendet.', '%n Spalten früherer Zeiträume sind ausgeblendet.', report.hiddenColumns) }}
			</p>

			<NcLoadingIcon v-if="loading && !report" :size="32" />
			<div v-else-if="report && selected" class="vbh-tablecard">
				<table class="vbh-table vbh-stack vbh-structured-table">
					<thead>
						<tr>
							<th class="nowrap vbh-col-hide-sm vbh-structured-nr">
								{{ t('Nr.') }}
							</th>
							<th>{{ t('Bezeichnung') }}</th>
							<th v-for="(c, i) in report.columns" :key="i" class="num">
								{{ c.label }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(row, r) in report.rows" :key="r" :class="rowClass(row)">
							<template v-if="row.kind === 'heading' || row.kind === 'note'">
								<td class="vbh-col-hide-sm" />
								<td :colspan="report.columns.length + 1" :style="indent(row)">
									{{ row.label }}
								</td>
							</template>
							<template v-else>
								<td class="nowrap vbh-col-hide-sm">
									{{ row.number || '' }}
								</td>
								<td :style="indent(row)">
									{{ row.label }}
									<span v-if="hasFlag(row, 'inactive')" class="vbh-pill">{{ t('nicht mehr aktiv') }}</span>
									<span v-if="hasFlag(row, 'duplicate')" class="vbh-pill vbh-pill--warn">{{ t('doppelt gezählt') }}</span>
								</td>
								<td
									v-for="(v, i) in row.values"
									:key="i"
									class="num nowrap"
									:class="valueClass(row, i, v)">
									{{ v === null ? '–' : money(v) }}
								</td>
							</template>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Nicht zugeordnet (#381): der Block lädt seine Buchungszeilen selbst. -->
			<UnallocatedBlock
				v-if="report && selected && report.source && report.unallocated"
				:periodId="report.period.id"
				:periodLabel="report.period.label"
				:source="report.source"
				:unallocated="report.unallocated"
				:csvUrl="shownSource !== null ? api.exportBudgetUnallocatedUrl(report.period.id, shownSource) : null" />
		</template>

		<ReportTemplateDialog
			v-if="editor"
			:template="editor.template"
			:isNew="editor.isNew"
			:costCenterGroups="groups"
			@close="editor = null"
			@saved="onSaved" />
	</div>
</template>

<script>
import { mdiDelete, mdiDownload, mdiFilePdfBox, mdiFileRestore, mdiFileTreeOutline, mdiPlus, mdiPrinter } from '@mdi/js'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { toRef, toRefs } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import ReportTemplateDialog from './ReportTemplateDialog.vue'
import StructuredReportVisual from './StructuredReportVisual.vue'
import UnallocatedBlock from './UnallocatedBlock.vue'
import api from '../api.js'
import { useAuth } from '../composables/useAuth.js'
import { useBookingCostCenters } from '../composables/useBookingCostCenters.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useDimensions } from '../composables/useDimensions.js'
import { usePeriods } from '../composables/usePeriods.js'
import { budgetSourceOptions, sourceHeading, sourceValueLabel } from '../lib/budgetSource.js'
import { errMsg, formatMoney, trendClass } from '../lib/format.js'
import { starterDefinition } from '../lib/reportDefinition.js'

const STORAGE_KEY = 'vbh.structuredReport.template'

/**
 * Gliederungsbericht: eine Vorlage für den gewählten Zeitraum, mit Druck- und
 * CSV-Ausgabe. Lädt seine Daten selbst – Vorlagen und Bericht hängen an
 * keinem anderen Bericht, also gibt es nichts mit App.vue zu teilen.
 * `refreshKey` erhöht App.vue, wenn andere Personen etwas geändert haben.
 */
export default {
	name: 'StructuredReportView',
	components: { NcActionButton, NcActions, NcButton, NcEmptyContent, NcIconSvgWrapper, NcLoadingIcon, NcNoteCard, NcSelect, ReportTemplateDialog, StructuredReportVisual, UnallocatedBlock },
	props: {
		refreshKey: { type: Number, default: 0 },
		isMobile: { type: Boolean, required: true },
		// Berichte-Tab sichtbar (App.vue blendet ihn per v-show aus); für den
		// Verlauf in der visuellen Ansicht
		isActive: { type: Boolean, required: true },
		// 'table' oder 'visual'; App.vue hält die Wahl (URL, localStorage)
		view: { type: String, required: true, validator: (v) => ['table', 'visual'].includes(v) },
	},

	emits: ['open-account', 'open-spheres', 'update:view'],

	setup() {
		const auth = useAuth()
		const periods = usePeriods()
		const dimensions = useDimensions()
		const bookingCostCenters = useBookingCostCenters()
		return {
			api,
			canWrite: auth.canWrite,
			// Dimensionen und ihre Werte für die Auswahl „Ist aus“ (#381)
			dimensions: toRef(dimensions.state, 'dimensions'),
			bookingCostCenters: toRef(bookingCostCenters.state, 'bookingCostCenters'),
			costCentersEnabled: toRef(bookingCostCenters.state, 'enabled'),
			...toRefs(periods.state),
			askConfirm: useConfirm().askConfirm,
		}
	},

	data() {
		return {
			mdiDelete,
			mdiDownload,
			mdiFilePdfBox,
			mdiFileRestore,
			mdiFileTreeOutline,
			mdiPlus,
			mdiPrinter,
			templates: [],
			// Erst nach dem ersten Laden zeigt eine leere Liste den Hinweis
			loaded: false,
			groups: [],
			templateId: localStorage.getItem(STORAGE_KEY) || '',
			report: null,
			// Gewählter Dimensionswert für „Ist aus“ (#381): ID oder null (Buchungen des Zeitraums)
			reportSource: null,
			loading: false,
			// { template, isNew } solange der Editor offen ist
			editor: null,
			// Nur die zuletzt gestellte Anfrage darf das Ergebnis setzen.
			requestNo: 0,
			// Die visuelle Ansicht lädt selbst; hochzählen = neu laden
			// (geänderte Vorlagen, fremde Änderungen).
			visualRefreshKey: 0,
			// Periode der zuletzt geladenen visuellen Ansicht (für die Überschrift)
			visualPeriod: null,
			// Stand und Basis der visuellen Ansicht (für den Drucklink)
			visualState: { asOf: null, basis: 'year' },
		}
	},

	computed: {
		selected() {
			return this.templates.find((x) => x.id === this.templateId) || null
		},

		templateOptions() {
			return this.templates.map((x) => ({ id: x.id, label: x.name }))
		},

		selectedOption() {
			return this.templateOptions.find((o) => o.id === this.templateId) || null
		},

		headPeriod() {
			if (this.view === 'visual') { return this.visualPeriod }
			return this.report ? this.report.period : null
		},

		printUrl() {
			if (this.view === 'visual') {
				return api.gliederungsberichtVisuellUrl(this.templateId, this.selectedPeriodId, this.visualState.asOf, this.visualState.basis)
			}
			return api.gliederungsberichtUrl(this.templateId, this.selectedPeriodId, this.shownSource)
		},

		pdfUrl() {
			// Visuelle Ansicht: derselbe Stand und dieselbe Basis wie am Bildschirm.
			if (this.view === 'visual') {
				return api.gliederungsberichtVisuellPdfUrl(this.templateId, this.selectedPeriodId, this.visualState.asOf, this.visualState.basis)
			}
			return api.gliederungsberichtPdfUrl(this.templateId, this.selectedPeriodId, this.shownSource)
		},

		csvUrl() { return api.gliederungsberichtCsvUrl(this.templateId, this.selectedPeriodId, this.shownSource) },

		// Die Quelle für Druck, PDF und CSV der Tabelle: nur, solange die
		// angezeigten Daten und die Auswahl übereinstimmen.
		shownSource() {
			const shown = this.report?.source?.valueId ?? null
			return shown !== null && shown === this.reportSource ? shown : null
		},

		/** Auswahl „Ist aus“; NcSelect kennt keine Gruppen, also steht die Dimension vorn. */
		sourceSelectOptions() {
			return budgetSourceOptions(this.dimensions, this.bookingCostCenters, this.tRaw)
				.map((o) => (o.group ? { id: o.id, label: `${o.group}: ${o.label}` } : o))
		},

		sourceOption() { return this.sourceSelectOptions.find((o) => o.id === this.reportSource) ?? this.sourceSelectOptions[0] },

		// Gewählt bleibt gewählt: auch ohne Kostenstellen-Funktion muss man zurück können.
		showSourceSelect() {
			return this.view === 'table' && ((this.costCentersEnabled && this.sourceSelectOptions.length > 1) || !!this.report?.source)
		},

		sourceLabel() { return sourceValueLabel(this.report?.source) },

		headingSource() { return this.view === 'table' ? sourceHeading(this.report?.source, this.tRaw, this.t) : '' },
	},

	watch: {
		selectedPeriodId() {
			// Ein Wert passt nicht zu jedem Zeitraum: zurück auf die Buchungen, vor dem Laden.
			this.reportSource = null
			if (this.view === 'table') { this.loadReport() }
		},

		refreshKey() { this.loadTemplates() },
		// Jede Ansicht lädt ihre Daten erst, wenn sie gezeigt wird; die
		// visuelle beim Einhängen, die Tabelle hier.
		view(v) {
			// Die visuelle Ansicht meldet ihre Periode nach dem Laden neu; bis
			// dahin keine veraltete Überschrift.
			this.visualPeriod = null
			if (v === 'table') {
				this.report = null
				this.loadReport()
			}
		},
	},

	mounted() {
		this.loadTemplates()
	},

	methods: {
		async loadTemplates() {
			try {
				const { data } = await api.reportTemplates()
				this.templates = data.templates
				this.groups = data.groups
				this.loaded = true
			} catch (e) {
				showError(errMsg(e, this.t('Vorlagen konnten nicht geladen werden')))
				return
			}
			// Eine gemerkte Auswahl, die es nicht mehr gibt – gelöscht oder eine
			// der bis 0.38.0 mitgelieferten Vorlagen („builtin:…“) –, fällt auf
			// die erste Vorlage zurück.
			if (!this.selected) {
				this.templateId = this.templates.length ? this.templates[0].id : ''
			}
			if (!this.templateId) {
				this.report = null
				return
			}
			if (this.view === 'visual') {
				this.visualRefreshKey++
				return
			}
			await this.loadReport()
		},

		async loadReport() {
			if (!this.templateId) { return }
			const no = ++this.requestNo
			// Die Quelle dieser Anfrage – die Auswahl kann sich ändern, bevor die Antwort da ist.
			const source = this.reportSource
			this.loading = true
			let retry = false
			try {
				const { data } = await api.structuredReport(this.templateId, this.selectedPeriodId, source)
				if (no === this.requestNo) { this.report = data }
			} catch (e) {
				if (no === this.requestNo) {
					this.report = null
					showError(errMsg(e, this.t('Gliederungsbericht konnte nicht geladen werden')))
					// Gewählter Wert inzwischen gelöscht (404): zurück auf die Buchungen
					// des Zeitraums, statt bei jedem Laden zu scheitern. Nur, wenn diese
					// Anfrage eine Quelle hatte und sie noch gewählt ist.
					if (source !== null && this.reportSource === source && e?.response?.status === 404) {
						this.reportSource = null
						retry = true
					}
				}
			} finally {
				if (no === this.requestNo) { this.loading = false }
			}
			if (retry) { await this.loadReport() }
		},

		selectSource(id) {
			if ((id ?? null) === this.reportSource) { return }
			this.reportSource = id ?? null
			if (this.view === 'table') { this.loadReport() }
		},

		selectTemplate(id) {
			if (!id || id === this.templateId) { return }
			this.templateId = id
			localStorage.setItem(STORAGE_KEY, id)
			if (this.view === 'table') { this.loadReport() }
		},

		openNew() {
			this.editor = {
				isNew: true,
				template: { id: null, name: '', definition: starterDefinition() },
			}
		},

		async addStandard() {
			try {
				const { data } = await api.addStandardReportTemplates()
				showSuccess(this.t('Standardvorlagen hinzugefügt'))
				if (data.duplicateNames.length) {
					showWarning(this.tRaw('Es gibt jetzt mehrere Vorlagen mit dem Namen „{names}“ – zum Unterscheiden eine davon umbenennen.', { names: data.duplicateNames.join('“, „') }))
				}
				if (data.templates.length) {
					this.templateId = data.templates[0].id
					localStorage.setItem(STORAGE_KEY, this.templateId)
				}
				await this.loadTemplates()
			} catch (e) {
				showError(errMsg(e, this.t('Standardvorlagen konnten nicht hinzugefügt werden')))
			}
		},

		openCopy() {
			const source = this.selected
			this.editor = {
				isNew: true,
				template: {
					id: null,
					name: this.tRaw('{name} (Kopie)', { name: source.name }),
					definition: JSON.parse(JSON.stringify(source.definition)),
				},
			}
		},

		openEdit() {
			const source = this.selected
			this.editor = {
				isNew: false,
				template: { id: source.id, name: source.name, definition: JSON.parse(JSON.stringify(source.definition)) },
			}
		},

		async onSaved(template) {
			this.editor = null
			this.templateId = template.id
			localStorage.setItem(STORAGE_KEY, template.id)
			await this.loadTemplates()
		},

		async remove() {
			const source = this.selected
			if (!await this.askConfirm(this.t('Vorlage löschen'), this.tRaw('Vorlage „{name}“ wirklich löschen?', { name: source.name }))) { return }
			try {
				await api.deleteReportTemplate(source.id)
				showSuccess(this.t('Vorlage gelöscht'))
				this.templateId = ''
				localStorage.removeItem(STORAGE_KEY)
				await this.loadTemplates()
			} catch (e) {
				showError(errMsg(e, this.t('Vorlage konnte nicht gelöscht werden')))
			}
		},

		money(cents) {
			return formatMoney(cents / 100)
		},

		indent(row) {
			return { paddingInlineStart: (10 + row.depth * 18) + 'px' }
		},

		hasFlag(row, flag) {
			return (row.flags || []).includes(flag)
		},

		rowClass(row) {
			return {
				'vbh-structured-heading': row.kind === 'heading',
				'vbh-structured-top': row.kind === 'heading' && row.depth === 0,
				'vbh-structured-note': row.kind === 'note',
				'vbh-structured-sum': row.kind === 'footer',
				'vbh-structured-total': row.kind === 'total',
				'vbh-structured-structural': this.hasFlag(row, 'structural'),
			}
		},

		// Gefärbt wird nur die Differenz Ist − Plan: mehr Einnahmen bzw.
		// weniger Ausgaben sind gut, bei einem Ergebnis gilt „mehr" als gut.
		valueClass(row, i, v) {
			if (v === null || this.report.columns[i].source !== 'diff') { return '' }
			return trendClass(row.nature === 'expense' ? 'expense' : 'income', v)
		},
	},
}
</script>

<style scoped>
.vbh-structured-actions { display: flex; flex-wrap: wrap; gap: 8px; }

.vbh-structured-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 8px 0 12px; }

.vbh-structured-view { align-self: flex-end; margin-bottom: 4px; }

.vbh-structured-picker { display: flex; flex-direction: column; gap: 2px; min-width: min(420px, 100%); }

.vbh-structured-table { min-width: 560px; }

.vbh-structured-empty-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }

.vbh-structured-nr { width: 110px; }

.vbh-structured-table .vbh-structured-heading td { font-weight: 600; background: var(--color-main-background); }

.vbh-structured-table .vbh-structured-top td { font-size: 1.05em; border-bottom: 2px solid var(--color-border-dark); }

.vbh-structured-table .vbh-structured-note td { font-style: italic; color: var(--color-text-maxcontrast); font-size: 0.9em; }

.vbh-structured-table .vbh-structured-sum td { font-weight: 600; border-top: 1px solid var(--color-border-dark); }

.vbh-structured-table .vbh-structured-total td { font-weight: 700; border-top: 2px solid var(--color-border-dark); border-bottom: 2px solid var(--color-border-dark); }

.vbh-structured-table .vbh-structured-structural td { color: var(--color-text-maxcontrast); }

.vbh-pill--warn { background: var(--color-warning); color: var(--color-warning-text); }
</style>
