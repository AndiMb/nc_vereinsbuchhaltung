import { generateUrl } from '@nextcloud/router'

/**
 * Adresse der Nextcloud-Einstellungsseite dieser App: Verwaltung für
 * Nextcloud-Admins, Persönlich für App-Verwalter ohne Nextcloud-Adminrechte
 * (dieselbe Unterscheidung wie Settings\PersonalSettings::getSection()).
 *
 * @param {{isServerAdmin?: boolean}|null} me die angemeldete Person (useAuth)
 * @param {string|null} section Abschnitt, siehe settingsSections.js
 * @return {string}
 */
export function settingsUrl(me, section = null) {
	const url = generateUrl(`/settings/${me?.isServerAdmin ? 'admin' : 'user'}/vereinsbuchhaltung`)
	return section ? `${url}#settings-section_${section}` : url
}
