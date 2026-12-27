/**
 * Platz eines Mitglieds in der Liste und seine Nachbarn, zum Blättern auf der
 * Mitglieder-Seite.
 *
 * @param {number[]} ids Mitglieds-IDs in der Reihenfolge der Liste
 * @param {number} current
 * @return {?{position: number, total: number, previous: ?number, next: ?number}} null, wenn es nichts zu blättern gibt
 */
export function listNeighbours(ids, current) {
	const index = ids.indexOf(current)
	if (index === -1 || ids.length < 2) { return null }
	return {
		position: index + 1,
		total: ids.length,
		previous: ids[index - 1] ?? null,
		next: ids[index + 1] ?? null,
	}
}
