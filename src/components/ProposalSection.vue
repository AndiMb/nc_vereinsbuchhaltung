<template>
	<section
		v-if="canWrite && proposals.length"
		class="vbh-proposals"
		data-testid="vbh-proposals"
		:aria-labelledby="headingId">
		<h3 :id="headingId" class="vbh-proposals-title">
			{{ t('Vorschläge aus anderen Apps') }}
		</h3>
		<ul class="vbh-proposals-list">
			<li
				v-for="p in proposals"
				:key="p.id"
				class="vbh-proposals-row"
				data-testid="vbh-proposal-row"
				:data-external-ref="p.externalRef">
				<div class="vbh-proposals-main">
					<span class="vbh-proposals-date">{{ formatDate(p.date) }}</span>
					<span class="vbh-proposals-text">{{ p.description }}</span>
					<span class="vbh-proposals-amount" :class="amountClass(p.amountCents)">{{ formatMoney(p.amountCents / 100) }}</span>
				</div>
				<div class="vbh-proposals-meta">
					<span class="vbh-proposals-account" :class="{ 'vbh-proposals-missing': !p.accountId }">{{ p.accountId ? accountLabel(p.accountId) : t('kein Konto vorgeschlagen') }}</span>
					<span class="vbh-proposals-source">{{ p.source || t('Andere App') }}</span>
					<a
						v-if="p.fileId"
						class="vbh-proposals-file"
						:href="fileUrl(p.fileId)"
						target="_blank"
						rel="noopener noreferrer">{{ t('Datei öffnen') }}</a>
				</div>
				<div class="vbh-proposals-actions">
					<NcButton
						variant="secondary"
						data-testid="vbh-proposal-book"
						:aria-label="tRaw('Buchung anlegen: {description} über {amount}', labelData(p))"
						:disabled="isDateClosed(p.date)"
						:title="isDateClosed(p.date) ? t('Geschäftsjahr abgeschlossen') : ''"
						@click="$emit('book', p)">
						{{ t('Buchung anlegen') }}
					</NcButton>
					<NcButton
						variant="tertiary"
						data-testid="vbh-proposal-dismiss"
						:aria-label="tRaw('Vorschlag verwerfen: {description} über {amount}', labelData(p))"
						@click="$emit('dismiss', p)">
						{{ t('Verwerfen') }}
					</NcButton>
				</div>
			</li>
		</ul>
	</section>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { amountClass, formatDate, formatMoney } from '../lib/format.js'

let instance = 0

/**
 * Abschnitt „Vorschläge aus anderen Apps“ in „Zuzuordnen“ (#321): offene
 * Buchungsvorschläge, die andere Nextcloud-Apps über die OCS-Schnittstelle
 * geliefert haben. Je Zeile „Buchung anlegen“ (öffnet den Buchungsdialog,
 * vorbelegt) und „Verwerfen“; beides erledigt App.vue über die Ereignisse.
 * Nur für Buchhalter und nur, wenn es offene Vorschläge gibt - sonst
 * erscheint nichts. Text und Quelle stammen aus der liefernden App und
 * werden deshalb nur als Text ausgegeben, nie als Übersetzungsvariable.
 */
export default {
	name: 'ProposalSection',
	components: { NcButton },
	props: {
		// offene Vorschläge (Proposal::jsonSerialize())
		proposals: { type: Array, required: true },
		canWrite: { type: Boolean, default: false },
		// Konto-ID → „4000 Mitgliedsbeiträge“
		accountLabel: { type: Function, required: true },
		// Datum im festgeschriebenen Geschäftsjahr?
		isDateClosed: { type: Function, required: true },
	},

	emits: ['book', 'dismiss'],

	data() {
		return { headingId: `vbh-proposals-title-${++instance}` }
	},

	methods: {
		amountClass,
		formatDate,
		formatMoney,
		// Nutzerdaten für die Knopfnamen: über tRaw, nicht als t()-Variable.
		labelData(p) {
			return { description: p.description || '', amount: formatMoney(p.amountCents / 100) }
		},

		fileUrl(fileId) {
			return generateUrl('/f/{fileId}', { fileId })
		},
	},
}
</script>

<style scoped>
.vbh-proposals {
	margin: 0 0 16px;
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
}

.vbh-proposals-title {
	margin: 0 0 8px;
	font-size: 1.05em;
	font-weight: 600;
}

.vbh-proposals-list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.vbh-proposals-row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px 16px;
	padding: 8px 0;
	border-top: 1px solid var(--color-border);
}

.vbh-proposals-row:first-child {
	border-top: 0;
}

.vbh-proposals-main {
	display: flex;
	flex: 1 1 280px;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 12px;
	min-width: 0;
}

.vbh-proposals-text {
	flex: 1 1 160px;
	min-width: 0;
	overflow-wrap: anywhere;
}

.vbh-proposals-date,
.vbh-proposals-amount {
	white-space: nowrap;
}

.vbh-proposals-amount {
	font-variant-numeric: tabular-nums;
	font-weight: 600;
}

.vbh-proposals-amount.neg {
	color: var(--color-error-text);
}

.vbh-proposals-meta {
	display: flex;
	flex: 1 1 220px;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 12px;
	min-width: 0;
	color: var(--color-text-maxcontrast);
}

.vbh-proposals-missing {
	font-style: italic;
}

.vbh-proposals-file {
	text-decoration: underline;
}

.vbh-proposals-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
