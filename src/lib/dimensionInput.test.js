import { describe, expect, it } from 'vitest'
import {
	accountRequiredHint,
	activeRequiredIds,
	allocationProblemText,
	contributionDefaultHint,
	editorDimensions,
	editorOptions,
	editorPart,
	editorTexts,
	FALLBACK_DIMENSION,
	inactiveEntries,
	lineLabels,
	mergeEditorPart,
	overflowingInactive,
	partSelectLabel,
	requiredDimensionIdsOf,
	requiredHint,
	requiredProblemText,
	requiredSwitchLabel,
	withStoredValue,
} from './dimensionInput.js'

// Eingabe je Dimension an der Buchungszeile (Issue #354): welche Dimension ein
// Eingabefeld bekommt, was zur Auswahl steht, welche Eintraege nur noch
// entfernt werden koennen - und welche Texte die Felder tragen. Ein Bestand
// mit genau der unbenannten Standarddimension muss aussehen wie vorher.

const KST = { id: 1, isDefault: true, name: null, singular: null, sortOrder: 1, active: true }
const KTR = { id: 2, isDefault: false, name: 'Kostenträger', singular: 'Kostenträger', sortOrder: 2, active: true }
const PRJ = { id: 3, isDefault: false, name: 'Projekte', singular: 'Projekt', sortOrder: 3, active: true }
const ALT = { id: 4, isDefault: false, name: 'Altlasten', singular: 'Altlast', sortOrder: 4, active: false }

const SEN = { id: 10, dimensionId: 1, code: 'SEN', name: 'Senioren', active: true }
const AJU = { id: 11, dimensionId: 1, code: 'AJU', name: 'A-Junioren', active: true }
const OLD = { id: 12, dimensionId: 1, code: 'OLD', name: 'Alt', active: false }
const SOFE = { id: 20, dimensionId: 2, code: 'SOFE', name: 'Sommerfest', active: true }
const PX = { id: 30, dimensionId: 3, code: 'PX', name: 'Projekt X', active: false }
const ALT1 = { id: 40, dimensionId: 4, code: 'A1', name: 'Erbe', active: true }

const VALUES = [SEN, AJU, OLD, SOFE, PX, ALT1]
const BY_ID = Object.fromEntries(VALUES.map((v) => [v.id, v]))

describe('editorDimensions', () => {
	it('liefert ohne geladene Dimensionen die Ersatz-Standarddimension (Verhalten wie bisher)', () => {
		expect(editorDimensions([], VALUES, [], BY_ID)).toEqual([FALLBACK_DIMENSION])
		expect(editorDimensions(undefined, VALUES, [], BY_ID)).toEqual([FALLBACK_DIMENSION])
	})

	it('zeigt aktive Dimensionen mit aktivem Wert, in sortOrder', () => {
		expect(editorDimensions([KTR, KST], VALUES, [], BY_ID)).toEqual([KST, KTR])
	})

	it('laesst eine aktive Dimension ohne aktiven Wert weg, solange ihr nichts zugeordnet ist', () => {
		expect(editorDimensions([KST, KTR, PRJ], VALUES, [], BY_ID)).toEqual([KST, KTR])
	})

	it('zeigt eine aktive Dimension ohne aktiven Wert, wenn ihr schon etwas zugeordnet ist', () => {
		const allocations = [{ costCenterId: PX.id, amount: 50 }]
		expect(editorDimensions([KST, KTR, PRJ], VALUES, allocations, BY_ID)).toEqual([KST, KTR, PRJ])
	})

	it('zeigt die aktive Standarddimension immer - auch ohne Werte (wie bisher)', () => {
		expect(editorDimensions([KST], [], [], {})).toEqual([KST])
	})

	it('zeigt keine inaktive Dimension', () => {
		expect(editorDimensions([KST, ALT], VALUES, [{ costCenterId: ALT1.id, amount: 5 }], BY_ID)).toEqual([KST])
		expect(editorDimensions([{ ...KST, active: false }, KTR], VALUES, [], BY_ID)).toEqual([KTR])
	})
})

describe('editorPart / mergeEditorPart', () => {
	const list = [{ costCenterId: SEN.id, amount: 100 }, { costCenterId: SOFE.id, amount: 100 }]

	it('liefert den Ausschnitt der Dimension', () => {
		expect(editorPart(KTR, list, BY_ID)).toEqual([list[1]])
		expect(editorPart(PRJ, list, BY_ID)).toEqual([])
	})

	it('liefert in der Ersatz-Standarddimension die ganze Liste', () => {
		expect(editorPart(FALLBACK_DIMENSION, list, BY_ID)).toBe(list)
		expect(editorPart(FALLBACK_DIMENSION, undefined, BY_ID)).toEqual([])
	})

	it('schreibt den Ausschnitt zurueck und laesst die anderen Dimensionen stehen', () => {
		const next = mergeEditorPart(list, KST, [{ costCenterId: AJU.id, amount: 100 }], BY_ID)
		expect(next.map((a) => a.costCenterId)).toEqual([SOFE.id, AJU.id])
	})

	it('behaelt leere Zeilen in ihrer Dimension', () => {
		const next = mergeEditorPart(list, KTR, [list[1], { costCenterId: null, amount: null }], BY_ID)
		expect(editorPart(KTR, next, BY_ID)).toHaveLength(2)
		expect(editorPart(KST, next, BY_ID)).toHaveLength(1)
	})

	it('ersetzt in der Ersatz-Standarddimension die ganze Liste', () => {
		const part = [{ costCenterId: AJU.id, amount: 100 }]
		expect(mergeEditorPart(list, FALLBACK_DIMENSION, part, BY_ID)).toBe(part)
	})
})

describe('inactiveEntries', () => {
	it('nennt Eintraege inaktiver Dimensionen mit Dimension und Wert', () => {
		const entry = { costCenterId: ALT1.id, amount: 30 }
		const allocations = [{ costCenterId: SEN.id, amount: 100 }, entry]
		expect(inactiveEntries([KST, ALT], allocations, BY_ID)).toEqual([{ entry, dimension: ALT, value: ALT1 }])
	})

	it('zaehlt einen inaktiven Wert einer aktiven Dimension nicht dazu (den zeigt deren Editor)', () => {
		expect(inactiveEntries([KST], [{ costCenterId: OLD.id, amount: 10 }], BY_ID)).toEqual([])
	})

	it('ignoriert leere Zeilen und Eintraege ohne bekannte Dimension', () => {
		const allocations = [{ costCenterId: null, amount: null, dimensionId: 4 }, { costCenterId: 999, amount: 5 }]
		expect(inactiveEntries([KST, ALT], allocations, BY_ID)).toEqual([])
	})

	it('liefert ohne geladene Dimensionen nichts', () => {
		expect(inactiveEntries([], [{ costCenterId: ALT1.id, amount: 30 }], BY_ID)).toEqual([])
	})
})

describe('overflowingInactive', () => {
	it('meldet eine inaktive Dimension, deren Summe den Zeilenbetrag uebersteigt', () => {
		const allocations = [{ costCenterId: ALT1.id, amount: 120 }, { costCenterId: SEN.id, amount: 100 }]
		expect(overflowingInactive(100, [KST, ALT], allocations, BY_ID)).toEqual([ALT])
	})

	it('meldet nichts, solange die inaktive Dimension in den Zeilenbetrag passt', () => {
		expect(overflowingInactive(100, [KST, ALT], [{ costCenterId: ALT1.id, amount: 100 }], BY_ID)).toEqual([])
	})

	it('meldet aktive Dimensionen nicht (die meldet ihr Editor)', () => {
		expect(overflowingInactive(100, [KST, ALT], [{ costCenterId: SEN.id, amount: 150 }], BY_ID)).toEqual([])
	})
})

describe('editorOptions', () => {
	it('bietet die aktiven Werte der Dimension, nach Kuerzel', () => {
		expect(editorOptions(KST, [], VALUES, BY_ID)).toEqual([AJU, SEN])
		expect(editorOptions(KTR, [], VALUES, BY_ID)).toEqual([SOFE])
	})

	it('nimmt bereits zugeordnete inaktive Werte dieser Dimension dazu', () => {
		expect(editorOptions(KST, [{ costCenterId: OLD.id, amount: 5 }], VALUES, BY_ID)).toEqual([AJU, OLD, SEN])
	})

	it('nimmt Werte anderer Dimensionen nie dazu', () => {
		expect(editorOptions(KST, [{ costCenterId: SOFE.id, amount: 5 }], VALUES, BY_ID)).toEqual([AJU, SEN])
	})

	it('bietet in der Ersatz-Standarddimension alle aktiven Werte (wie bisher)', () => {
		expect(editorOptions(FALLBACK_DIMENSION, [{ costCenterId: OLD.id, amount: 5 }], VALUES, BY_ID)).toEqual([ALT1, AJU, OLD, SEN, SOFE])
	})
})

describe('withStoredValue', () => {
	it('haengt den gespeicherten Wert an, wenn er nicht (mehr) zur Auswahl steht', () => {
		expect(withStoredValue([SEN], OLD.id, BY_ID)).toEqual([SEN, OLD])
	})

	it('laesst die Auswahl sonst unveraendert', () => {
		expect(withStoredValue([SEN], SEN.id, BY_ID)).toEqual([SEN])
		expect(withStoredValue([SEN], null, BY_ID)).toEqual([SEN])
		expect(withStoredValue([SEN], 999, BY_ID)).toEqual([SEN])
	})
})

describe('editorTexts', () => {
	it('behaelt fuer die unbenannte Standarddimension und die Ersatzdimension die bisherigen Texte', () => {
		for (const d of [KST, FALLBACK_DIMENSION]) {
			const x = editorTexts(d)
			expect(x.rowLabel(2)).toBe('Kostenstelle 2')
			expect(x.choose()).toBe('– Kostenstelle wählen –')
			expect(x.rowAmount(2)).toBe('Betrag für Kostenstelle 2')
			expect(x.rowRemove(2)).toBe('Kostenstelle 2 entfernen')
			expect(x.add()).toBe('+ Kostenstelle')
			expect(x.missing()).toBe('Einem Betrag fehlt die Kostenstelle.')
			expect(x.amount()).toBe('Jede Kostenstelle braucht einen Betrag ungleich 0 mit dem Vorzeichen ihrer Zeile.')
			expect(x.duplicate()).toBe('Jede Kostenstelle nur einmal je Zeile.')
			expect(x.rest('5,00 €')).toBe('Rest ohne Kostenstelle: 5,00 €')
			expect(x.required('5,00 €')).toBe('Für dieses Konto ist eine Kostenstelle vorgesehen; 5,00 € sind noch nicht zugeordnet.')
		}
	})

	it('nennt andere Dimensionen beim Namen', () => {
		const x = editorTexts(PRJ)
		expect(x.rowLabel(2)).toBe('Projekt 2')
		expect(x.choose()).toBe('– Projekt wählen –')
		expect(x.rowAmount(2)).toBe('Betrag für Projekt 2')
		expect(x.rowRemove(2)).toBe('Projekt 2 entfernen')
		expect(x.add()).toBe('+ Projekt')
		expect(x.rest('5,00 €')).toBe('Rest ohne Projekt: 5,00 €')
		for (const text of [x.missing(), x.amount(), x.duplicate(), x.required('5,00 €')]) {
			expect(text).toContain('Projekt')
			expect(text).not.toContain('Kostenstelle')
		}
	})

	it('setzt einen Namen, der wie ein Platzhalter aussieht, unveraendert ein', () => {
		expect(editorTexts({ ...PRJ, singular: '{n}' }).rowLabel(2)).toBe('{n} 2')
	})
})

describe('lineLabels', () => {
	it('beschriftet die unbenannte Standarddimension wie bisher', () => {
		expect(lineLabels(KST)).toEqual({ visible: 'Kostenstelle', aria: 'Kostenstelle' })
		expect(lineLabels(KST, { account: '4100 Trikots' })).toEqual({ visible: 'Kostenstelle für 4100 Trikots', aria: 'Kostenstelle für 4100 Trikots' })
		expect(lineLabels(KST, { row: 2 })).toEqual({ visible: 'Kostenstelle', aria: 'Kostenstelle Zeile 2' })
		expect(lineLabels(FALLBACK_DIMENSION, { row: 2 })).toEqual({ visible: 'Kostenstelle', aria: 'Kostenstelle Zeile 2' })
	})

	it('beschriftet andere Dimensionen mit ihrer Einzahl', () => {
		expect(lineLabels(KTR)).toEqual({ visible: 'Kostenträger', aria: 'Kostenträger' })
		expect(lineLabels(KTR, { account: '4100 Trikots' })).toEqual({ visible: 'Kostenträger für 4100 Trikots', aria: 'Kostenträger für 4100 Trikots' })
		expect(lineLabels(KTR, { row: 2 })).toEqual({ visible: 'Kostenträger', aria: 'Kostenträger Zeile 2' })
	})
})

describe('requiredSwitchLabel / partSelectLabel', () => {
	it('bleiben ohne oder bei unbenannter Standarddimension wie bisher', () => {
		for (const d of [null, undefined, KST]) {
			expect(requiredSwitchLabel(d)).toBe('Kostenstelle verpflichtend')
			expect(partSelectLabel(d, 3)).toBe('Kostenstelle Anteil 3')
		}
	})

	it('nennen eine umbenannte Standarddimension beim Namen', () => {
		const renamed = { ...KST, name: 'Abteilungen', singular: 'Abteilung' }
		expect(requiredSwitchLabel(renamed)).toBe('Abteilung verpflichtend')
		expect(partSelectLabel(renamed, 3)).toBe('Abteilung Anteil 3')
	})
})

describe('allocationProblemText', () => {
	const unnamedOnly = [KST]
	const renamedOnly = [{ ...KST, name: 'Abteilungen', singular: 'Abteilung' }]

	it('behaelt im Bestand mit nur der unbenannten Standarddimension die bisherigen Texte', () => {
		for (const dims of [unnamedOnly, [], undefined]) {
			expect(allocationProblemText(dims, 1, 'line')).toBe('Die Verteilung auf Kostenstellen passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
			expect(allocationProblemText(dims, 1, 'section')).toBe('Die Verteilung auf Kostenstellen passt noch nicht – bitte im Abschnitt „Kostenstelle“ korrigieren.')
		}
	})

	it('nennt bei mehreren Dimensionen die betroffene', () => {
		expect(allocationProblemText([KST, KTR], 2, 'line')).toBe('Die Verteilung auf Kostenträger passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
		expect(allocationProblemText([KST, PRJ], 3, 'section')).toBe('Die Verteilung auf Projekte passt noch nicht – bitte im Abschnitt „Projekt“ korrigieren.')
		expect(allocationProblemText(renamedOnly, 1, 'line')).toBe('Die Verteilung auf Abteilungen passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
	})

	it('wird neutral, wenn die Dimension nicht erkennbar ist', () => {
		for (const where of ['line', 'section']) {
			expect(allocationProblemText([KST, KTR], null, where)).toBe('Die Verteilung passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
			expect(allocationProblemText([KST, KTR], 99, where)).toBe('Die Verteilung passt noch nicht – bitte in der betroffenen Zeile korrigieren.')
		}
	})
})

describe('requiredHint / contributionDefaultHint', () => {
	it('bleiben ohne oder bei unbenannter Standarddimension wie bisher', () => {
		for (const d of [null, KST]) {
			expect(requiredHint(d)).toBe('Beim Buchen auf dieses Konto erinnert die App an die Kostenstelle; der Bericht „Kostenstellen“ listet nicht zugeordnete Beträge. Speichern bleibt immer möglich.')
			expect(contributionDefaultHint(d)).toBe('Beiträge dieser Gruppe werden beim Verbuchen des Einzugs dieser Kostenstelle zugeordnet.')
		}
	})

	it('nennen eine umbenannte Standarddimension beim Namen', () => {
		const renamed = { ...KST, name: 'Abteilungen', singular: 'Abteilung' }
		for (const text of [requiredHint(renamed), contributionDefaultHint(renamed)]) {
			expect(text).toContain('Abteilung')
			expect(text).not.toContain('Kostenstelle')
		}
	})
})

describe('requiredDimensionIdsOf', () => {
	it('nimmt die Liste des Kontos', () => {
		expect(requiredDimensionIdsOf({ requiredDimensionIds: [2, 3], costCenterRequired: true }, KST)).toEqual([2, 3])
		expect(requiredDimensionIdsOf({ requiredDimensionIds: [], costCenterRequired: true }, KST)).toEqual([])
	})

	it('faellt ohne Feld auf die Standarddimension zurueck', () => {
		expect(requiredDimensionIdsOf({ costCenterRequired: true }, KST)).toEqual([KST.id])
		expect(requiredDimensionIdsOf({ costCenterRequired: false }, KST)).toEqual([])
		expect(requiredDimensionIdsOf({ costCenterRequired: true }, null)).toEqual([null])
		expect(requiredDimensionIdsOf(undefined, KST)).toEqual([])
	})
})

describe('requiredSwitchLabel je Dimension', () => {
	it('nennt andere Dimensionen beim Namen', () => {
		expect(requiredSwitchLabel(KTR)).toBe('Kostenträger verpflichtend')
	})
})

describe('accountRequiredHint', () => {
	it('nennt bei genau einer gewaehlten Dimension diese', () => {
		expect(accountRequiredHint([KST, KTR], [KTR.id])).toBe(requiredHint(KTR))
		expect(accountRequiredHint([KST, KTR], [KST.id])).toBe(requiredHint(KST))
	})

	it('wird bei mehreren gewaehlten neutral', () => {
		expect(accountRequiredHint([KST, KTR], [KST.id, KTR.id])).toBe('Beim Buchen auf dieses Konto erinnert die App an die gewählten Angaben; der Bericht listet nicht zugeordnete Beträge. Speichern bleibt immer möglich.')
	})

	it('ist leer, wenn keine aktive Dimension gewaehlt ist', () => {
		expect(accountRequiredHint([KST, KTR], [])).toBe('')
		expect(accountRequiredHint([KST, KTR], [99])).toBe('')
	})
})

describe('contributionDefaultHint bei mehreren aktiven Dimensionen', () => {
	it('wird neutral', () => {
		expect(contributionDefaultHint(KST, [KST, KTR])).toBe('Beiträge dieser Gruppe werden beim Verbuchen des Einzugs den hier gewählten Vorgaben zugeordnet.')
		expect(contributionDefaultHint(KST, [KST, { ...KTR, active: false }])).toBe(contributionDefaultHint(KST))
	})
})

describe('requiredProblemText (Issue #429)', () => {
	it('nennt Konto, Dimension und offenen Betrag', () => {
		expect(requiredProblemText('5000 Miete', { id: 2, singular: 'Kostenträger' }, '70,00 €'))
			.toBe('Für das Konto „5000 Miete“ ist die Angabe „Kostenträger“ verpflichtend; 70,00 € sind noch nicht zugeordnet.')
	})
	it('ohne geladene Dimension heisst sie Kostenstelle', () => {
		expect(requiredProblemText('5000 Miete', null, '5,00 €')).toContain('„Kostenstelle“')
	})
})

describe('activeRequiredIds (Issue #429)', () => {
	const dimensionsById = { 1: { id: 1, active: true }, 2: { id: 2, active: false } }
	it('eine deaktivierte Dimension wird nicht verlangt - wie am Server', () => {
		expect(activeRequiredIds([1, 2], dimensionsById)).toEqual([1])
	})
	it('unbekannte Dimension und Ersatzdimension (null) bleiben verlangt', () => {
		expect(activeRequiredIds([null, 7], dimensionsById)).toEqual([null, 7])
	})
	it('ohne Liste leer', () => {
		expect(activeRequiredIds(undefined, dimensionsById)).toEqual([])
	})
})
