<template>
	<div class="vbh-form-stack">
		<div class="vbh-form">
			<label>{{ t('Anrede') }}
				<select :value="address" @change="$emit('update:address', $event.target.value)">
					<option value="">{{ inherited ? t('wie in den Einstellungen') : t('nach Sprache des Mitglieds') }}</option>
					<option value="sie">{{ t('förmlich (Sie)') }}</option>
					<option value="du">{{ t('informell (duzen)') }}</option>
				</select>
			</label>
		</div>
		<WelcomeMailFields
			:subject="subject"
			:body="body"
			:placeholders="placeholders"
			@update:subject="$emit('update:subject', $event)"
			@update:body="$emit('update:body', $event)" />
		<p class="vbh-hint">
			{{ t('{platzhalter} setzt die Liste der Beträge und Termine ein und muss im Text stehen. Mandatsreferenz und Gläubiger-ID ergänzt die App unter der Liste, wenn der Text sie nicht nennt.', { platzhalter: '{positionen}' }) }}
		</p>
		<p class="vbh-hint">
			{{ t('Ein eigener Text geht so hinaus, wie er hier steht. Die Anrede bestimmt dann nur noch die Sprache der Liste.') }}
		</p>
	</div>
</template>

<script>
import WelcomeMailFields from './WelcomeMailFields.vue'

/**
 * Anrede, Betreff und Text der Vorabinfo vor einem Lastschrifteinzug (#405):
 * als Vorlage in den Einstellungen und abweichend je Beitragsgruppe. Die
 * Platzhalter ersetzt der Server (PreNotificationTemplate::PLACEHOLDERS).
 */
export default {
	name: 'PreNotificationFields',
	components: { WelcomeMailFields },
	props: {
		address: { type: String, default: '' },
		subject: { type: String, default: '' },
		body: { type: String, default: '' },
		placeholders: { type: Array, default: () => [] },
		/** Vorlage einer Beitragsgruppe: ohne eigene Anrede gilt die aus den Einstellungen. */
		inherited: { type: Boolean, default: false },
	},

	emits: ['update:address', 'update:subject', 'update:body'],
}
</script>
