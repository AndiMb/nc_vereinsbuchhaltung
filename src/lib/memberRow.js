// Zeilenaufbau der Mitgliederliste (MembersList.vue): bringt Mandat und
// Zuweisung (Issues #66/#68) und die nächste offene Forderung zu einem Mitglied
// in eine gemeinsame Anzeigeform.
//
// Die Anzeige ist bewusst flacher als das Datenmodell: eine Zuweisung kennt
// Monatsbetrag × Turnus in Monaten, die Liste zeigt dagegen „Betrag je Periode"
// und „Frequenz". Die Fälligkeit steht nicht an der Zuweisung, sondern erst an
// der Forderung, die der Einzugszyklus daraus erzeugt – deshalb kommt die
// „nächste Fälligkeit" aus den Forderungen (siehe nextDueDates()).
import { clubToday } from './clubTime.js'
import { formatDate } from './format.js'
import { intervalLabel } from './frequency.js'
import { t } from './l10n.js'
import { pauseLabel } from './memberPause.js'
import { isAnnual } from './prorata.js'
import { reviewLabel } from './reduction.js'

// Tag des Vereins, nicht UTC (#263).
function isoToday() {
	return clubToday()
}

/**
 * Zustände einer Forderung (ClaimOverviewService), die noch „fällig" sind: offen,
 * im Einzug (der Lauf ist noch nicht ausgeführt) und zurückgegeben (wieder offen).
 * Eingezogene gelten als bezahlt-unterwegs, erledigte und stornierte sind erledigt.
 */
const DUE_STATES = new Set(['offen', 'im_einzug', 'zurueckgegeben'])

/**
 * Die nächste Fälligkeit je Mitglied aus den Forderungen (Antwort von
 * GET /claims/overview): das früheste Datum unter den noch fälligen. Eine
 * gestundete Forderung zählt mit dem Ende der Stundung, nicht mit ihrer
 * ursprünglichen Fälligkeit. Einmal über alle Forderungen gerechnet statt je
 * Zeile, damit die Liste mit der Zahl der Mitglieder nicht quadratisch wächst.
 *
 * @param {Array<{memberId: number, state: string, dueDate: ?string, deferred?: boolean, deferredUntil?: ?string}>} claims
 * @return {Map<number, string>} Mitglieds-Id → Datum (JJJJ-MM-TT)
 */
export function nextDueDates(claims) {
	const next = new Map()
	for (const claim of claims) {
		if (!DUE_STATES.has(claim.state)) { continue }
		const due = claim.deferred && claim.deferredUntil ? claim.deferredUntil : claim.dueDate
		if (!due) { continue }
		const known = next.get(claim.memberId)
		if (known === undefined || due < known) { next.set(claim.memberId, due) }
	}
	return next
}

/**
 * @param {Array<{memberId: number}>} items Mandate oder Zuweisungen
 * @return {Map<number, Array<object>>} Mitglieds-Id → seine Einträge
 */
export function groupByMember(items) {
	const groups = new Map()
	for (const item of items) {
		const group = groups.get(item.memberId)
		if (group) { group.push(item) } else { groups.set(item.memberId, [item]) }
	}
	return groups
}

/** Anzeigeform eines Mandats (`vbh_mandates`). */
function mandateView(mandate) {
	return {
		iban: mandate.iban,
		mandateReference: mandate.mandateReference,
		// Ein aktives Mandat trägt keine Marke; „erloschen" kommt nie an (siehe pickMandate).
		statusTag: { entwurf: t('Entwurf'), ausgesetzt: t('ausgesetzt') }[mandate.status] ?? null,
	}
}

/**
 * Eine zurückgenommene Zuweisung: sie hatte noch nicht begonnen, als sie beendet wurde; ihr Ende liegt deshalb vor
 * ihrem Beginn (AssignmentService::end()). Sie wird nie wirksam.
 *
 * @param {{validFrom: string, validTo: string|null}} assignment
 * @return {boolean}
 */
export function isWithdrawnAssignment(assignment) {
	return assignment.validTo !== null && assignment.validTo < assignment.validFrom
}

/**
 * Ob an der Zuweisung noch etwas zu tun ist (ändern, Gruppe wechseln, beenden): sie läuft oder beginnt erst, ist aber
 * weder beendet noch zurückgenommen.
 *
 * @param {{validFrom: string, validTo: string|null}} assignment
 * @param {string} today Stichtag (JJJJ-MM-TT)
 * @return {boolean}
 */
export function isLiveAssignment(assignment, today = isoToday()) {
	return !isWithdrawnAssignment(assignment) && (assignment.validTo === null || assignment.validTo >= today)
}

/**
 * Zustand einer Zuweisung als Text – der Zeitraum *ist* der Status (Spec §2.2). Eine laufende Beitragspause sagt mehr
 * als „aktiv“.
 */
export function assignmentStatusLabel(assignment, today = isoToday(), pause = null) {
	if (isWithdrawnAssignment(assignment)) { return t('zurückgenommen') }
	if (assignment.active) { return pauseLabel(pause, today.slice(0, 7)) ?? t('aktiv') }
	if (assignment.validFrom > today) { return t('ab {datum}', { datum: formatDate(assignment.validFrom) }) }
	return t('beendet {datum}', { datum: formatDate(assignment.validTo) })
}

/**
 * Ton des Statuspunkts neben dem Zustand (`vbh-status--<ton>` in styles.css):
 * laufend = `success`, pausiert = `warning`, künftig = `info`, beendet = `muted`. Die Farbe ist nur
 * die zweite Spur, das Wort steht daneben.
 *
 * @param {{active: boolean, validFrom: string}} assignment
 * @param {string} today Stichtag (JJJJ-MM-TT)
 * @param {object|null} pause Beitragspause des Mitglieds
 * @return {'success'|'warning'|'info'|'muted'}
 */
export function assignmentStatusTone(assignment, today = isoToday(), pause = null) {
	if (assignment.active) { return pauseLabel(pause, today.slice(0, 7)) ? 'warning' : 'success' }
	if (isWithdrawnAssignment(assignment)) { return 'muted' }
	return assignment.validFrom > today ? 'info' : 'muted'
}

/**
 * Anzeigeform eines Beitrags aus einer Zuweisung. `amount` ist der Betrag je
 * Periode (Monatsbetrag × Turnus), damit die Spalte „Betrag" neben der
 * Frequenz dasselbe bedeutet wie auf der Rechnung.
 */
export function assignmentView(assignment, today = isoToday(), pause = null) {
	// Jahresbetrag (Issue #270): er IST der Betrag je Periode – 12 × der gerundete Monatswert läge um Cents daneben.
	const annual = isAnnual(assignment)
	const free = (annual ? assignment.annualAmountCents : assignment.monthlyAmountCents) === 0
	return {
		amount: (annual ? assignment.annualAmountCents : assignment.monthlyAmountCents * assignment.intervalMonths) / 100,
		// Beitragsfrei (0 €, z. B. Gruppe „Ruhend“ für Pausen): es entstehen keine Forderungen
		// und es wird nichts eingezogen – weder Betrag noch Mandat sind hier ein Thema.
		free,
		frequencyLabel: intervalLabel(assignment.intervalMonths),
		active: assignment.active,
		paused: pauseLabel(pause, today.slice(0, 7)) !== null,
		statusLabel: assignmentStatusLabel(assignment, today, pause),
		statusTone: assignmentStatusTone(assignment, today, pause),
		// Überweiser und Beitragsfreie brauchen kein Mandat – „aktiver Beitrag ohne
		// Mandat" ist dort keine Auffälligkeit.
		needsMandate: assignment.paymentMethod === 'direct_debit' && !free,
	}
}

/** Das anzuzeigende Mandat: ein lebendes (aktiv vor Entwurf/ausgesetzt), sonst keines. */
function pickMandate(memberId, mandates) {
	const live = mandates.filter((m) => m.memberId === memberId && m.status !== 'erloschen')
	const current = live.find((m) => m.status === 'aktiv') ?? live[0]
	return current ? mandateView(current) : null
}

/**
 * Der anzuzeigende Beitrag: die früheste aktive Zuweisung (weitere aktive
 * zählt `moreFees`), sonst die jüngste nicht-aktive – damit auch eine erst
 * künftig beginnende oder gerade beendete Zuweisung sichtbar bleibt statt als
 * „kein Beitrag" zu erscheinen.
 */
function pickFee(assignments, today, pause) {
	const active = assignments
		.filter((a) => a.active)
		.sort((a, b) => a.validFrom.localeCompare(b.validFrom) || a.id - b.id)
	if (active.length) {
		return { view: assignmentView(active[0], today, pause), moreFees: active.length - 1 }
	}

	const latest = [...assignments].sort((a, b) => b.validFrom.localeCompare(a.validFrom) || b.id - a.id)[0]
	return { view: latest ? assignmentView(latest, today, pause) : null, moreFees: 0 }
}

/**
 * Eine Zeile der Mitgliederliste – der Stand von heute aus. `nextDueDates`
 * kommt aus {@link nextDueDates} und wird einmal je Liste berechnet. Das
 * Beitragsaufkommen für den gewählten Zeitraum rechnet die Liste selbst über
 * die Zuweisungen (lib/prorata.js), nicht je Zeile.
 */
export function buildMemberRow(member, { mandates, assignments, nextDueDates: dueDates = new Map(), pause = null, reductions = [], today = isoToday() }) {
	const fee = pickFee(assignments.filter((a) => a.memberId === member.id), today, pause)
	return {
		key: `member-${member.id}`,
		member,
		displayName: member.displayName,
		email: member.email,
		mandate: pickMandate(member.id, mandates),
		fee: fee.view,
		// Beantragte Ermäßigung oder eingereichter Nachweis, den der Verein noch prüfen muss.
		reviewLabel: reviewLabel(reductions),
		moreFees: fee.moreFees,
		nextDueDate: dueDates.get(member.id) ?? null,
	}
}
