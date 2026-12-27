<template>
	<div v-if="ai.active || ai.ruleOffer" class="vbh-ai" data-testid="vbh-ai-bar">
		<div v-if="ai.active" class="vbh-ai-row">
			<NcButton
				v-if="askable.ids.length"
				variant="secondary"
				data-testid="vbh-ai-ask"
				:disabled="ai.requesting"
				:title="t('Schickt Zahlungspartner, Verwendungszweck, Betrag und die Kontenliste an den KI-Anbieter dieser Nextcloud. IBANs gehen nicht mit.')"
				@click="requestAiSuggestions(askable.ids)">
				<template #icon>
					<NcIconSvgWrapper :path="mdiCreationOutline" :size="18" />
				</template>
				{{ askLabel }}
			</NcButton>
			<p class="vbh-ai-status" role="status">
				{{ statusText }}
			</p>
		</div>
		<div v-if="ai.ruleOffer" class="vbh-ai-row" data-testid="vbh-ai-rule-offer">
			<p class="vbh-ai-status">
				{{ tRaw('Umsätze mit „{partner}“ künftig beim Import sofort auf {account} buchen?', { partner: ai.ruleOffer.counterparty, account: accountLabel(ai.ruleOffer.contraAccountId) }) }}
			</p>
			<NcButton variant="secondary" @click="acceptRule">
				{{ t('Regel anlegen') }}
			</NcButton>
			<NcButton variant="tertiary" @click="ai.ruleOffer = null">
				{{ t('Nein danke') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { mdiCreationOutline } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { useAiSuggestions } from '../composables/useAiSuggestions.js'

/**
 * Leiste über „Zuzuordnen“ (Issue #5): fragt die KI auf Knopfdruck nach Konten
 * für Umsätze ohne Vorschlag und bietet nach einem übernommenen KI-Vorschlag
 * eine Importregel an. Eine Regel bucht beim nächsten Import ohne Rückfrage,
 * deshalb entsteht sie nur auf ausdrücklichen Klick.
 */
export default {
	name: 'AiSuggestionBar',
	components: { NcButton, NcIconSvgWrapper },
	props: {
		// askableTransactions(): die Umsätze, die der Knopf schickt
		askable: { type: Object, required: true },
		accountLabel: { type: Function, required: true },
		createRuleFromTx: { type: Function, required: true },
	},

	setup() {
		const { state, requestAiSuggestions } = useAiSuggestions()
		return { ai: state, requestAiSuggestions, mdiCreationOutline }
	},

	computed: {
		askLabel() {
			const count = this.askable.ids.length
			return this.askable.retry
				? this.n('KI erneut fragen (%n Umsatz)', 'KI erneut fragen (%n Umsätze)', count)
				: this.n('KI-Vorschlag holen (%n Umsatz)', 'KI-Vorschläge holen (%n Umsätze)', count)
		},

		statusText() {
			const { pending, failed, unanswered, stalled } = this.ai
			const parts = []
			if (pending.length) {
				parts.push(this.n('KI prüft %n Umsatz …', 'KI prüft %n Umsätze …', pending.length))
				if (stalled) { parts.push(this.t('Das dauert ungewöhnlich lange. Bitte später neu laden oder den Administrator nach den Hintergrundaufgaben fragen.')) }
			}
			if (failed.length) { parts.push(this.n('Für %n Umsatz kam keine brauchbare Antwort.', 'Für %n Umsätze kam keine brauchbare Antwort.', failed.length)) }
			if (unanswered.length) { parts.push(this.n('Für %n Umsatz fand die KI kein passendes Konto.', 'Für %n Umsätze fand die KI kein passendes Konto.', unanswered.length)) }
			return parts.join(' ')
		},
	},

	methods: {
		async acceptRule() {
			const tx = this.ai.ruleOffer
			this.ai.ruleOffer = null
			await this.createRuleFromTx(tx)
		},
	},
}
</script>

<style scoped>
.vbh-ai { display: flex; flex-direction: column; gap: 6px; margin: 0 0 10px; }

.vbh-ai-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }

.vbh-ai-status { margin: 0; font-size: 0.9em; color: var(--color-text-maxcontrast); }
</style>
