import { describe, expect, it, vi } from 'vitest'

// Vorgabefelder (Regel, Regelteil, Rechnungsposition, Beitragsgruppe) bieten
// nur die Werte der Standarddimension an (Issue #354). Die Dimensionen kommen
// mit einem zweiten Request; bis er da ist - oder wenn er scheitert - darf
// die Auswahl nicht leer sein, sonst fehlte im Bestand mit nur einer
// Dimension etwas, das vorher da war.

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('../api.js', () => ({ default: {} }))

const { useBookingCostCenters } = await import('./useBookingCostCenters.js')
const { useDimensions } = await import('./useDimensions.js')

const SEN = { id: 10, dimensionId: 1, code: 'SEN', active: true }
const OLD = { id: 11, dimensionId: 1, code: 'OLD', active: false }
const SOFE = { id: 20, dimensionId: 2, code: 'SOFE', active: true }

describe('defaultDimensionValues', () => {
	const { state, defaultDimensionValues } = useBookingCostCenters()
	const dimensions = useDimensions().state

	it('faellt ohne geladene Dimensionen auf alle aktiven Werte zurueck (wie bisher)', () => {
		state.bookingCostCenters = [SEN, OLD, SOFE]
		dimensions.dimensions = []
		expect(defaultDimensionValues.value).toEqual([SEN, SOFE])
	})

	it('bietet mit geladenen Dimensionen nur die aktiven Werte der Standarddimension', () => {
		state.bookingCostCenters = [SEN, OLD, SOFE]
		dimensions.dimensions = [{ id: 1, isDefault: true, active: true }, { id: 2, isDefault: false, active: true }]
		expect(defaultDimensionValues.value).toEqual([SEN])
	})

	it('bietet nichts, wenn die Standarddimension inaktiv ist', () => {
		state.bookingCostCenters = [SEN, OLD, SOFE]
		dimensions.dimensions = [{ id: 1, isDefault: true, active: false }, { id: 2, isDefault: false, active: true }]
		expect(defaultDimensionValues.value).toEqual([])
	})
})
