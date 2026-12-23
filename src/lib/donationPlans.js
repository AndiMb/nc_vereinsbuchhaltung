// Regelmäßige Spenden (#406): reine Helfer für Panel und Dialog.

/** Turnusse einer Spende in Monaten (ContributionGroup::VALID_INTERVALS). */
export const DONATION_INTERVALS = [1, 2, 3, 4, 6, 12]

/** Zustände, in denen ein Einzug noch bevorsteht. */
const UPCOMING_STATES = ['offen', 'im_einzug']

/**
 * Der nächste Beitragseinzug eines Mitglieds: beginnt die Spende an diesem
 * Tag, kommt sie im selben Lauf und in derselben Vorabinfo.
 *
 * @param {Array<{memberId: number, type: string, state: string, dueDate: ?string}>} claims Zeilen aus GET /claims/overview
 * @param {number|null} memberId
 * @param {string} today JJJJ-MM-TT
 * @return {string|null}
 */
export function nextFeeDueDate(claims, memberId, today) {
	return claims
		.filter((c) => c.memberId === memberId && c.type === 'beitrag' && UPCOMING_STATES.includes(c.state) && c.dueDate && c.dueDate >= today)
		.map((c) => c.dueDate)
		.sort()[0] ?? null
}

/**
 * Was die laufenden Spenden in einem Jahr einbringen, in Cent.
 *
 * @param {Array<{active: boolean, intervalAmountCents: number, intervalMonths: number}>} plans
 * @return {number}
 */
export function yearlyCents(plans) {
	return plans.filter((p) => p.active).reduce((sum, p) => sum + Math.round(p.intervalAmountCents * 12 / p.intervalMonths), 0)
}
