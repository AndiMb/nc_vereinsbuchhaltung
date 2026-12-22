const FIELDS = ['street', 'postalCode', 'city', 'country']

const clean = (value) => String(value ?? '').trim().replace(/\s+/g, ' ')

/**
 * Die Adresse aus der Mitglieder-Akte, wenn sie von der des Rechnungsempfängers
 * abweicht (#458). Der Empfänger übernimmt sie nur beim Anlegen; nach einem
 * Umzug ginge die nächste Rechnung sonst unbemerkt an die alte Anschrift.
 *
 * Eine unvollständige Adresse der Akte zählt nicht, ein fehlendes Land bleibt weg.
 *
 * @param {?object} debtor Rechnungsempfänger
 * @param {Array<object>} members Mitglieder
 * @return {?object} die abweichende Adresse (street, postalCode, city, ggf. country), sonst null
 */
export function newerMemberAddress(debtor, members) {
	if (!debtor?.memberId) { return null }
	const member = members.find((m) => m.id === debtor.memberId)
	if (!member || member.redactedAt) { return null }
	const address = Object.fromEntries(FIELDS.map((f) => [f, clean(member[f])]).filter(([, value]) => value !== ''))
	if (!address.street || !address.postalCode || !address.city) { return null }
	return Object.entries(address).some(([f, value]) => value !== clean(debtor[f])) ? address : null
}

/**
 * Anschrift in einer Zeile, ohne leere Teile.
 *
 * @param {object} address Datensatz mit street, postalCode und city
 * @return {string} z. B. „Weg 1 · 12345 Ort“
 */
export function addressLine(address) {
	return [address.street, [address.postalCode, address.city].filter(Boolean).join(' ')].filter(Boolean).join(' · ')
}
