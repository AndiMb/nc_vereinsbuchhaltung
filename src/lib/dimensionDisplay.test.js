import { describe, expect, it } from 'vitest'
import { allocationBadges } from './allocation.js'
import {
	badgeAttributes,
	budgetTexts,
	dimensionIdFromQuery,
	keptDimensionId,
	reportEntryName,
	reportTexts,
} from './dimensionDisplay.js'
import { formatMoney } from './format.js'

// Anzeige je Dimension (Issue #354): Etikett in der Buchungsliste, Bericht,
// Budget-Dialog und Name des Berichtseintrags. Ein Bestand mit genau der
// unbenannten Standarddimension muss aussehen wie vorher - dieselben Texte,
// dieselben Schluessel.

const KST = { id: 1, isDefault: true, name: null, singular: null, sortOrder: 1, active: true }
const KST_NAMED = { ...KST, name: 'Abteilungen', singular: 'Abteilung' }
const KTR = { id: 2, isDefault: false, name: 'Kostenträger', singular: 'Kostenträger', sortOrder: 2, active: true }
const OFF = { id: 3, isDefault: false, name: 'Altlasten', singular: 'Altlast', sortOrder: 3, active: false }

const SEN = { id: 10, dimensionId: 1, code: 'SEN', name: 'Senioren', active: true }
const AJU = { id: 11, dimensionId: 1, code: 'AJU', name: 'A-Junioren', active: true }
const SOFE = { id: 20, dimensionId: 2, code: 'SOFE', name: 'Sommerfest', active: true }
const BY_ID = Object.fromEntries([SEN, AJU, SOFE].map((v) => [v.id, v]))

describe('badgeAttributes', () => {
	const allocations = [{ costCenterId: 10, amount: 60 }, { costCenterId: 11, amount: 40 }]

	it('behält im Bestand mit nur der unbenannten Standarddimension Titel und aria-label von früher', () => {
		const [badge] = allocationBadges(allocations, BY_ID, [KST])
		const details = `SEN ${formatMoney(60)}, AJU ${formatMoney(40)}`
		expect(badgeAttributes(badge, allocations, BY_ID, [KST])).toEqual({
			title: details,
			ariaLabel: `Kostenstellen: ${details}`,
		})
	})

	it('behält sie auch, solange die Dimensionen nicht geladen sind', () => {
		const [badge] = allocationBadges(allocations, BY_ID, [])
		expect(badgeAttributes(badge, allocations, BY_ID, []).ariaLabel).toMatch(/^Kostenstellen: SEN /)
	})

	it('nennt bei mehreren Dimensionen die Dimension in Titel und aria-label', () => {
		const all = [{ costCenterId: 10, amount: 100 }, { costCenterId: 20, amount: 100 }]
		const badges = allocationBadges(all, BY_ID, [KST, KTR])
		const second = badgeAttributes(badges[1], all, BY_ID, [KST, KTR])
		expect(second.title).toBe(`Kostenträger: Sommerfest ${formatMoney(100)}`)
		expect(second.ariaLabel).toBe(second.title)
	})

	it('nennt auch eine umbenannte einzige Dimension beim Namen', () => {
		const [badge] = allocationBadges(allocations, BY_ID, [KST_NAMED])
		const attrs = badgeAttributes(badge, allocations, BY_ID, [KST_NAMED])
		expect(attrs.title).toContain('Abteilung: Senioren')
		expect(attrs.ariaLabel).toBe(attrs.title)
	})
})

describe('dimensionIdFromQuery', () => {
	const dims = [KST, KTR, OFF]

	it('liest die ID einer bekannten Nicht-Standarddimension, auch einer inaktiven', () => {
		expect(dimensionIdFromQuery('2', dims)).toBe(2)
		expect(dimensionIdFromQuery('3', dims)).toBe(3)
	})

	it('lässt die Standarddimension weg (saubere URL)', () => {
		expect(dimensionIdFromQuery('1', dims)).toBeNull()
	})

	it('fällt bei unbekannter oder keiner Zahl auf die Standarddimension zurück', () => {
		expect(dimensionIdFromQuery('99', dims)).toBeNull()
		expect(dimensionIdFromQuery('abc', dims)).toBeNull()
		expect(dimensionIdFromQuery('2x', dims)).toBeNull()
		expect(dimensionIdFromQuery('-2', dims)).toBeNull()
		expect(dimensionIdFromQuery(['2', '3'], dims)).toBeNull()
		expect(dimensionIdFromQuery(undefined, dims)).toBeNull()
		expect(dimensionIdFromQuery('2', [])).toBeNull()
	})
})

// Die gewählte Dimension des Berichts wurde gelöscht: zurück zur Standarddimension.
describe('keptDimensionId', () => {
	it('behält eine bekannte Nicht-Standarddimension, auch eine inaktive', () => {
		expect(keptDimensionId(2, [KST, KTR, OFF])).toBe(2)
		expect(keptDimensionId(3, [KST, KTR, OFF])).toBe(3)
	})

	it('fällt auf die Standarddimension (null) zurück, wenn die gewählte nicht mehr da ist', () => {
		expect(keptDimensionId(2, [KST, OFF])).toBeNull()
	})

	it('bleibt bei null, und die Standarddimension selbst ist null', () => {
		expect(keptDimensionId(null, [KST, KTR])).toBeNull()
		expect(keptDimensionId(1, [KST, KTR])).toBeNull()
	})

	it('lässt die Wahl stehen, solange die Liste nicht geladen ist', () => {
		expect(keptDimensionId(2, [])).toBe(2)
		expect(keptDimensionId(2, undefined)).toBe(2)
	})
})

describe('reportEntryName', () => {
	it('heißt bei einer unbenannten Dimension wie bisher „Kostenstellen“', () => {
		expect(reportEntryName([KST], KST)).toBe('Kostenstellen')
		expect(reportEntryName([], null)).toBe('Kostenstellen')
	})

	it('heißt bei einer umbenannten Dimension wie sie', () => {
		expect(reportEntryName([KST_NAMED], KST_NAMED)).toBe('Abteilungen')
	})

	it('heißt bei mehreren Dimensionen „Kostenstellen und Dimensionen“, auch wenn eine inaktiv ist', () => {
		expect(reportEntryName([KST, KTR], KST)).toBe('Kostenstellen und Dimensionen')
		expect(reportEntryName([KST, OFF], KST)).toBe('Kostenstellen und Dimensionen')
	})
})

describe('reportTexts', () => {
	const old = reportTexts(KST)

	it('behält für die unbenannte Standarddimension die bisherigen Texte', () => {
		expect(old.hint).toBe('Einnahmen, Ausgaben und Ergebnis je Kostenstelle – nach den Beträgen, die beim Buchen zugeordnet wurden. Was keiner Kostenstelle zugeordnet ist, steht unter „Ohne Kostenstelle“.')
		expect(old.requiredOpenHint).toBe('Für diese Konten ist eine Kostenstelle vorgesehen. Die Beträge sind noch keiner Kostenstelle zugeordnet – ein Klick auf das Konto führt zu den Buchungen.')
		expect(old.empty).toBe('Noch keine Beträge einer Kostenstelle zugeordnet.')
		expect(old.filterLabel).toBe('Kostenstellen:')
		expect(old.filterAria).toBe('Kostenstellen auswählen')
		expect(old.without).toBe('Ohne Kostenstelle')
		expect(old.printTitle).toBe('Druckfertiger Bericht je Kostenstelle (öffnet in neuem Tab, dort drucken oder als PDF speichern)')
		expect(old.csvTitle).toBe('Bericht je Kostenstelle als CSV exportieren')
	})

	it('gilt auch ohne geladene Dimension als bisheriger Bericht', () => {
		expect(reportTexts(null)).toEqual(old)
		expect(reportTexts(undefined)).toEqual(old)
	})

	it('nennt bei einer anderen Dimension deren Namen', () => {
		const texts = reportTexts(KTR)
		expect(texts.hint).toContain('je Kostenträger')
		expect(texts.hint).toContain('„Ohne Kostenträger“')
		expect(texts.empty).toContain('„Kostenträger“')
		expect(texts.filterLabel).toBe('Kostenträger:')
		expect(texts.filterAria).toBe('Kostenträger auswählen')
		expect(texts.without).toBe('Ohne Kostenträger')
		expect(texts.printTitle).toContain('je Kostenträger')
		expect(texts.csvTitle).toBe('Bericht je Kostenträger als CSV exportieren')
	})

	it('nennt eine umbenannte Standarddimension beim Namen, Einzahl und Mehrzahl getrennt', () => {
		const texts = reportTexts(KST_NAMED)
		expect(texts.without).toBe('Ohne Abteilung')
		expect(texts.filterLabel).toBe('Abteilungen:')
	})

	it('setzt Nutzerdaten unverändert ein, auch mit Platzhalter-Zeichen', () => {
		const odd = { ...KTR, name: 'Töpfe {x}', singular: 'Topf {y}' }
		expect(reportTexts(odd).without).toBe('Ohne Topf {y}')
		expect(reportTexts(odd).filterLabel).toBe('Töpfe {x}:')
	})

	it('nennt den Pflichtkonten-Hinweis bei einer anderen Dimension mit deren Namen', () => {
		expect(reportTexts(KST_NAMED).requiredOpenHint).toContain('„Abteilung“')
	})
})

describe('budgetTexts', () => {
	it('behält für die unbenannte Standarddimension die bisherigen Texte', () => {
		expect(budgetTexts(KST)).toEqual({
			hint: 'Je Kostenstelle ein Planwert für die Einnahmen und einer für die Ausgaben des Geschäftsjahres. Gespeichert wird beim Verlassen des Feldes; ein leeres Feld heißt: kein Plan.',
			empty: 'Es gibt noch keine aktive Kostenstelle.',
		})
		expect(budgetTexts(null)).toEqual(budgetTexts(KST))
	})

	it('nennt bei einer anderen Dimension deren Namen', () => {
		const texts = budgetTexts(KTR)
		expect(texts.hint).toContain('„Kostenträger“')
		expect(texts.hint).toContain('Gespeichert wird beim Verlassen des Feldes')
		expect(texts.empty).toContain('„Kostenträger“')
	})
})
