<template>
	<NcModal
		:show="show"
		labelId="vbh-modal-title-welcome"
		size="normal"
		:closeOnClickOutside="true"
		@close="$emit('close')"
		@update:show="$emit('update:show', $event)">
		<div class="vbh-modal-inner">
			<h2 id="vbh-modal-title-welcome" class="vbh-modal-title">
				{{ t('Willkommens-Mail senden') }}
			</h2>
			<p class="vbh-hint">
				{{ tRaw('Geht an {email}. Der Text kommt aus der Vorlage der Einstellungen und lässt sich hier für diese eine Mail anpassen.', { email: member.email || '–' }) }}
			</p>
			<WelcomeMailFields
				v-if="template"
				ref="fields"
				v-model:subject="subject"
				v-model:body="body"
				:placeholders="template.placeholders" />
			<div class="vbh-modal-actions">
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('Abbrechen') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canSend || sending" @click="send">
					{{ t('Mail senden') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import WelcomeMailFields from './WelcomeMailFields.vue'
import api from '../api.js'
import { errMsg } from '../lib/format.js'
import { focusOnOpen } from '../lib/modalFocus.js'
import { withPasswordConfirmation } from '../lib/passwordGate.js'

/** Willkommens-Mail an ein Mitglied der Akte schicken, mit dem Text der Vorlage oder einem angepassten. */
export default {
	name: 'WelcomeMailDialog',
	components: { NcButton, NcModal, WelcomeMailFields },
	props: {
		show: { type: Boolean, default: false },
		member: { type: Object, required: true },
	},

	emits: ['close', 'update:show'],

	data() {
		return { template: null, subject: '', body: '', sending: false }
	},

	computed: {
		canSend() {
			return !!this.member.email && this.subject.trim() !== '' && this.body.trim() !== ''
		},
	},

	watch: {
		async show(open) {
			if (!open) { return }
			try {
				const { data } = await api.welcomeMailTemplate()
				this.template = data
				this.subject = data.subject
				this.body = data.body
				focusOnOpen(this, () => this.$refs.fields?.focus())
			} catch (e) {
				this.template = null
				showError(errMsg(e, this.t('Die Vorlage konnte nicht geladen werden')))
			}
		},
	},

	methods: {
		async send() {
			if (!this.canSend) { return }
			// Die Mail kann den Passwort-Link eines neu angelegten Kontos tragen: Nextcloud verlangt dafür,
			// wie in der Benutzerverwaltung, ein kürzlich bestätigtes Passwort (WelcomeMailController::send).
			if (!await withPasswordConfirmation()) { return }
			this.sending = true
			try {
				// Unveränderte Texte gehen als null raus: dann gilt die Vorlage so, wie sie beim Versand in den Einstellungen steht.
				const { data } = await api.sendWelcomeMail(this.member.id, {
					subject: this.subject.trim() === this.template.subject ? null : this.subject.trim(),
					body: this.body.trim() === this.template.body ? null : this.body.trim(),
				})
				showSuccess(this.t('Willkommens-Mail gesendet.'))
				// Der Passwort-Link eines neuen Kontos geht nur an dessen eigene Adresse (MemberSetupSteps::passwordNotice).
				if (data.notice) { showWarning(data.notice) }
				this.$emit('close')
			} catch (e) {
				showError(errMsg(e, this.t('Die Willkommens-Mail konnte nicht gesendet werden')))
			} finally {
				this.sending = false
			}
		},
	},
}
</script>
