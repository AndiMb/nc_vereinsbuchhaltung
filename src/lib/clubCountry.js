// Land des Vereins (ISO 3166-1 alpha-2) aus den Angaben des Vereins. Vorgabe
// für neue Rechnungsempfänger (#425): ein Schweizer Verein schreibt seinen
// Mitgliedern nicht nach Deutschland.
import { ref } from 'vue'

const DEFAULT_COUNTRY = 'DE'
const configured = ref(DEFAULT_COUNTRY)

/**
 * Merkt sich das Land des Vereins aus einer Serverantwort; leer oder
 * ungültig bedeutet Deutschland – wie auf dem Server.
 *
 * @param {?string} code ISO-Code, z. B. 'CH'
 */
export function setClubCountry(code) {
	const normalized = String(code ?? '').trim().toUpperCase()
	configured.value = /^[A-Z]{2}$/.test(normalized) ? normalized : DEFAULT_COUNTRY
}

/** @return {string} ISO-Code des Landes des Vereins */
export function clubCountry() {
	return configured.value
}
