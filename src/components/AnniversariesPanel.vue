<template>
	<div class="vbh-anniversaries">
		<div class="vbh-anniversaries-filter">
			<label>{{ t('Zeitraum') }}
				<select v-model="period">
					<option value="quarter">{{ t('die nächsten drei Monate') }}</option>
					<option value="year">{{ t('dieses Jahr') }}</option>
					<option value="nextYear">{{ t('nächstes Jahr') }}</option>
				</select>
			</label>
			<label>{{ t('Anlass') }}
				<select v-model="kind">
					<option value="all">{{ t('alle') }}</option>
					<option :value="BIRTHDAY">{{ t('Geburtstage') }}</option>
					<option value="round">{{ t('runde Geburtstage') }}</option>
					<option :value="MEMBERSHIP">{{ t('Vereinsjubiläen') }}</option>
				</select>
			</label>
		</div>

		<p v-if="withoutBirthDate > 0" class="vbh-hint">
			{{ n('Bei %n Person fehlt das Geburtsdatum.', 'Bei %n Personen fehlt das Geburtsdatum.', withoutBirthDate) }}
		</p>

		<div v-if="entries.length" class="vbh-tablecard">
			<table class="vbh-table">
				<thead>
					<tr>
						<th class="vbh-anniversaries-date">
							{{ t('Datum') }}
						</th>
						<th>{{ t('Mitglied') }}</th>
						<th>{{ t('Anlass') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="entry in entries" :key="entry.key">
						<td>{{ formatDate(entry.date) }}</td>
						<td>
							<button
								type="button"
								class="vbh-linkbtn"
								:aria-label="`${t('Akte öffnen')}: ${entry.member.displayName}`"
								@click="$emit('open-member', entry.member.id)">
								{{ entry.member.displayName }}
							</button>
						</td>
						<td :class="{ strong: entry.round }">
							{{ occasion(entry) }}
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<NcEmptyContent
			v-else-if="loaded"
			:name="t('In diesem Zeitraum steht nichts an.')"
			:description="t('Geburtstage erscheinen, sobald bei den Mitgliedern das Geburtsdatum eingetragen ist.')" />
		<p class="vbh-hint">
			{{ t('Vereinsjubiläen: nach 10, 20, 25, 30 Jahren und so weiter ab dem Beitritt. Runde Geburtstage und Jubiläen sind fett.') }}
		</p>
	</div>
</template>

<script>
import { toRefs } from 'vue'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import { useMembers } from '../composables/useMembers.js'
import { anniversaries, anniversaryRange, BIRTHDAY, MEMBERSHIP } from '../lib/anniversaries.js'
import { clubToday } from '../lib/clubTime.js'
import { formatDate } from '../lib/format.js'
import { isCurrentMember } from '../lib/memberKind.js'

/** Unterreiter „Geburtstage und Jubiläen“ (#320), errechnet aus der Mitgliederliste. */
export default {
	name: 'AnniversariesPanel',
	components: { NcEmptyContent },
	emits: ['open-member'],

	setup() {
		const { state, loadMembers } = useMembers()
		return { ...toRefs(state), loadMembers }
	},

	data() {
		return { BIRTHDAY, MEMBERSHIP, period: 'quarter', kind: 'all', loaded: false }
	},

	computed: {
		entries() {
			return anniversaries(this.members, anniversaryRange(this.period, clubToday()))
				.filter((entry) => this.kind === 'all'
					|| entry.kind === this.kind
					|| (this.kind === 'round' && entry.kind === BIRTHDAY && entry.round))
		},

		withoutBirthDate() {
			return this.members.filter((m) => m.memberType === 'person' && isCurrentMember(m) && !m.birthDate).length
		},
	},

	async mounted() {
		// Meist hat die Mitgliederliste schon geladen; sie lädt auch nach jeder Änderung neu.
		if (!this.members.length) { await this.loadMembers() }
		this.loaded = true
	},

	methods: {
		formatDate,

		occasion(entry) {
			return entry.kind === BIRTHDAY
				? this.n('wird %n Jahr alt', 'wird %n Jahre alt', entry.years)
				: this.n('%n Jahr Mitglied', '%n Jahre Mitglied', entry.years)
		},
	},
}
</script>

<style scoped>
.vbh-anniversaries-filter {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 16px;
	margin-top: 8px;
}

.vbh-anniversaries-filter label {
	display: flex;
	flex-direction: column;
	gap: 3px;
	font-size: 0.85em;
}

.vbh-table thead th.vbh-anniversaries-date {
	width: 120px;
}
</style>
