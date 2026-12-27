<template>
	<div class="vbh-pausebox" data-testid="member-pause">
		<h4 class="vbh-pausebox-title">
			{{ t('Beitragspause') }}
		</h4>
		<template v-if="pause && !editing">
			<p class="vbh-hint vbh-hint--info">
				{{ pauseSummary(pause) }}
			</p>
			<p v-if="pause.keptClaims.length" class="vbh-hint vbh-hint--warning">
				{{ t('Schon angekündigt oder bezahlt und von der Pause nicht betroffen:') }}
				{{ keptText }}.
				{{ t('Falls das Mitglied sie nicht zahlen soll, die Forderung unter „Einzug“ stornieren.') }}
			</p>
			<div v-if="!readonly" class="vbh-pausebox-actions">
				<NcButton
					v-if="canStop"
					variant="secondary"
					:disabled="busy"
					@click="stop">
					{{ t('Zum nächsten Monat beenden') }}
				</NcButton>
				<NcButton variant="tertiary" :disabled="busy" @click="openEdit">
					{{ pause.endMonth ? t('Ende ändern') : t('Ende festlegen') }}
				</NcButton>
				<NcButton
					v-if="!hasStarted(pause)"
					variant="tertiary"
					:disabled="busy"
					@click="withdraw">
					{{ t('Pause zurücknehmen') }}
				</NcButton>
			</div>
		</template>
		<form v-else-if="editing" @submit.prevent="save">
			<div class="vbh-form">
				<label v-if="!pause">{{ t('Erster Monat ohne Beitrag') }}
					<select v-model="form.start">
						<option v-for="m in startOptions" :key="m.value" :value="m.value">
							{{ m.label }}
						</option>
					</select>
				</label>
				<label>{{ t('Letzter Monat ohne Beitrag') }}
					<select v-model="form.end">
						<option value="">
							{{ t('noch offen') }}
						</option>
						<option v-for="m in endOptions" :key="m.value" :value="m.value">
							{{ m.label }}
						</option>
					</select>
				</label>
			</div>
			<p class="vbh-hint">
				{{ t('Das Mitglied bekommt eine Mail. Das Ende lässt sich jederzeit nachtragen oder ändern.') }}
			</p>
			<div class="vbh-pausebox-actions">
				<NcButton type="submit" variant="primary" :disabled="busy">
					{{ pause ? t('Speichern') : t('Pause eintragen') }}
				</NcButton>
				<NcButton variant="tertiary" @click="editing = false">
					{{ t('Abbrechen') }}
				</NcButton>
			</div>
		</form>
		<template v-else>
			<p class="vbh-hint">
				{{ t('Während einer Pause zahlt das Mitglied keinen Beitrag.') }}
			</p>
			<NcButton v-if="!readonly" variant="secondary" @click="openCreate">
				{{ t('Beitrag pausieren') }}
			</NcButton>
		</template>
	</div>
</template>

<script>
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import api from '../api.js'
import { useConfirm } from '../composables/useConfirm.js'
import { useFeeStatus } from '../composables/useFeeStatus.js'
import { clubToday } from '../lib/clubTime.js'
import { errMsg, formatMoney } from '../lib/format.js'
import { currentPause, hasStarted, pauseSummary } from '../lib/memberPause.js'
import { addMonths, monthLabel, monthOptions } from '../lib/months.js'

/** Zur Auswahl stehen die nächsten zwei Jahre. */
const MONTHS_AHEAD = 24

/** Die Beitragspause auf der Mitglieder-Seite: eintragen, Ende setzen, beenden, zurücknehmen. */
export default {
	name: 'MemberPauseBox',
	components: { NcButton },
	props: {
		memberId: { type: Number, required: true },
		readonly: { type: Boolean, default: false },
	},

	emits: ['changed'],

	setup() {
		const { state, load } = useFeeStatus()
		return { feeStatus: state, loadFeeStatus: load, askConfirm: useConfirm().askConfirm }
	},

	data() {
		return { editing: false, busy: false, form: { start: '', end: '' } }
	},

	computed: {
		pause() { return currentPause(this.feeStatus.pauses, this.memberId) },

		thisMonth() { return clubToday().slice(0, 7) },

		canStop() { return hasStarted(this.pause) && this.pause.endMonth !== this.thisMonth },

		keptText() {
			return this.pause.keptClaims
				.map((claim) => `${claim.description}, ${formatMoney(claim.amountCents / 100)}${claim.paid ? ` (${this.t('bezahlt')})` : ''}`)
				.join('; ')
		},

		startOptions() { return monthOptions(this.thisMonth, MONTHS_AHEAD) },

		endOptions() {
			const start = this.pause?.startMonth ?? this.form.start
			return monthOptions(start > this.thisMonth ? start : this.thisMonth, MONTHS_AHEAD, this.pause?.endMonth)
		},
	},

	watch: {
		memberId() { this.editing = false },

		'form.start': function(start) {
			if (this.form.end !== '' && this.form.end < start) { this.form.end = start }
		},
	},

	methods: {
		hasStarted,
		pauseSummary,

		openCreate() {
			this.form = { start: addMonths(this.thisMonth, 1), end: '' }
			this.editing = true
		},

		openEdit() {
			this.form = { start: this.pause.startMonth, end: this.pause.endMonth ?? '' }
			this.editing = true
		},

		save() {
			const end = this.form.end || null
			return this.pause
				? this.run(() => api.updateMemberPause(this.pause.id, { endMonth: end }), this.t('Pause geändert.'))
				: this.run(() => api.createMemberPause({ memberId: this.memberId, startMonth: this.form.start, endMonth: end }), this.t('Pause eingetragen.'))
		},

		async stop() {
			const ok = await this.askConfirm(
				this.t('Pause beenden'),
				this.t('Ab {month} zahlt das Mitglied wieder seinen Beitrag. Es bekommt dazu eine Mail.', { month: monthLabel(addMonths(this.thisMonth, 1)) }),
				this.t('Pause beenden'),
				'primary',
			)
			if (ok) { await this.run(() => api.updateMemberPause(this.pause.id, { endMonth: this.thisMonth }), this.t('Pause beendet.')) }
		},

		async withdraw() {
			const ok = await this.askConfirm(
				this.t('Pause zurücknehmen'),
				this.t('Der Beitrag läuft dann ohne Unterbrechung weiter. Das Mitglied bekommt dazu eine Mail.'),
				this.t('Pause zurücknehmen'),
				'primary',
			)
			if (ok) { await this.run(() => api.deleteMemberPause(this.pause.id), this.t('Pause zurückgenommen.')) }
		},

		async run(request, success) {
			if (this.busy) { return }
			this.busy = true
			try {
				const { data } = await request()
				await this.loadFeeStatus({ force: true })
				this.editing = false
				this.$emit('changed')
				if (data.mail === 'no_email') {
					showWarning(this.t('{result} Das Mitglied hat keine E-Mail-Adresse, bitte selbst Bescheid geben.', { result: success }))
				} else if (data.mail === 'failed') {
					showWarning(this.t('{result} Die Mail an das Mitglied konnte nicht verschickt werden, bitte selbst Bescheid geben.', { result: success }))
				} else {
					showSuccess(data.mail === 'sent' ? this.t('{result} Das Mitglied hat eine Mail bekommen.', { result: success }) : success)
				}
			} catch (e) {
				showError(errMsg(e, this.t('Die Pause konnte nicht gespeichert werden')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.vbh-pausebox {
	margin-top: 20px;
}

.vbh-pausebox-title {
	margin: 0 0 8px;
	font-weight: 600;
	font-size: 1em;
}

.vbh-pausebox p {
	margin: 0 0 8px;
}

.vbh-pausebox-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
