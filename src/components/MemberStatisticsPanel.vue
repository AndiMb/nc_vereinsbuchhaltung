<template>
	<div>
		<template v-if="statistics.fields.length">
			<p class="vbh-memberstats-total">
				<strong>{{ n('%n Mitglied', '%n Mitglieder', statistics.total) }}</strong>
				<span class="vbh-hint">{{ t('Stand heute, ohne Ausgetretene und externe Spender. Ein Klick auf einen Wert zeigt die Mitglieder dazu.') }}</span>
			</p>
			<div class="vbh-memberstats">
				<section
					v-for="{ field, rows } in statistics.fields"
					:key="field.id"
					class="vbh-card"
					:aria-label="field.name">
					<h3 class="vbh-modal-subtitle">
						{{ field.name }}
					</h3>
					<ul>
						<li v-for="row in rows" :key="String(row.value)">
							<button
								type="button"
								class="vbh-linkbtn"
								:title="t('In der Mitgliederliste zeigen')"
								@click="$emit('show-members', field.id, row.value)">
								{{ row.label }}
							</button>
							<span class="vbh-memberstats-count">{{ row.count }} <span class="vbh-hint">({{ formatShare(row.percent) }} %)</span></span>
							<div class="vbh-progress-bar" aria-hidden="true">
								<div
									class="vbh-progress-fill vbh-memberstats-fill"
									:class="{ empty: row.value === FILTER_EMPTY }"
									:style="{ width: `${row.percent}%` }" />
							</div>
						</li>
					</ul>
					<p v-if="field.type === 'multiselect'" class="vbh-hint">
						{{ t('Mehrere Angaben je Mitglied sind möglich, die Summe kann über 100 % liegen.') }}
					</p>
				</section>
			</div>
		</template>
		<NcEmptyContent
			v-else-if="loaded"
			:name="t('Noch kein Feld für die Statistik ausgewählt.')"
			:description="t('Der Verwalter schaltet in den Einstellungen unter „Zusatzfelder für Mitglieder“ bei einem Feld „In der Statistik auswerten“ ein.')" />
	</div>
</template>

<script>
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import { useMemberFields } from '../composables/useMemberFields.js'
import { useMembers } from '../composables/useMembers.js'
import { formatShare } from '../lib/format.js'
import { FILTER_EMPTY } from '../lib/memberFields.js'

/** Unterreiter „Statistik“ (#320): je Zusatzfeld, wie viele Mitglieder welchen Wert haben. */
export default {
	name: 'MemberStatisticsPanel',
	components: { NcEmptyContent },
	props: {
		/** aus lib/memberStatistics.js; ContributionsTab.vue braucht sie auch für den CSV-Knopf */
		statistics: { type: Object, required: true },
	},

	emits: ['show-members'],

	data() {
		return { FILTER_EMPTY, loaded: false }
	},

	async mounted() {
		// Meist hat die Mitgliederliste schon geladen; sie lädt auch nach jeder Änderung neu.
		const { state, loadMembers } = useMembers()
		const { state: fieldState, loadMemberFields } = useMemberFields()
		await Promise.all([
			state.members.length || loadMembers(),
			fieldState.memberFields.length || loadMemberFields(),
		])
		this.loaded = true
	},

	methods: { formatShare },
}
</script>

<style scoped>
.vbh-memberstats-total {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 12px;
	margin: 12px 0;
}

.vbh-memberstats {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
	gap: 16px;
	align-items: start;
}

.vbh-memberstats li {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	gap: 4px 12px;
	align-items: baseline;
	padding: 6px 0;
}

.vbh-memberstats .vbh-linkbtn {
	overflow-wrap: anywhere;
	text-align: start;
}

.vbh-memberstats-count {
	font-variant-numeric: tabular-nums;
}

.vbh-memberstats .vbh-progress-bar {
	grid-column: 1 / -1;
}

.vbh-memberstats-fill {
	background: var(--color-primary-element);
}

.vbh-memberstats-fill.empty {
	background: var(--color-text-maxcontrast);
}
</style>
