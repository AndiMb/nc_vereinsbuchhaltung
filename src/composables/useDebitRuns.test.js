import { beforeEach, describe, expect, it, vi } from 'vitest'

// Die Vorschau je Termin wird gemerkt, damit ein Klick auf dem Zeitstrahl nicht
// jedes Mal neu lädt. Nach einer Aktion (reload) kann aber jede Vorschau
// überholt sein, nicht nur die des gewählten Termins: ein verworfener Lauf gibt
// seine Forderungen an ihren ursprünglichen Termin zurück, auch wenn gerade ein
// anderer gewählt ist (etwa nach einer Verschiebung ins nächste Beitragsjahr).

const api = {
	debitTimeline: vi.fn(),
	listDebitBatches: vi.fn(),
	debitPreview: vi.fn(),
	getDebitBatch: vi.fn(),
}
vi.mock('../api.js', () => ({ default: api }))

const { useDebitRuns } = await import('./useDebitRuns.js')
const { state, reload, selectDate, selectedPreview } = useDebitRuns()

const DATES = ['2026-12-26', '2027-01-02']

function timeline() {
	return {
		today: '2026-12-02',
		year: { anchorYear: 2026, label: '2026', start: '2026-01-01', end: '2026-12-31', isCurrent: true },
		leadDays: { warning: 21, prenotification: 14, release: 5 },
		dates: DATES.map((dueDate) => ({ dueDate, milestones: [], preview: { count: 0, sumCents: 0 }, batches: [] })),
		next: { dueDate: DATES[0], milestones: [], preview: { count: 0, sumCents: 0 }, batches: [] },
	}
}

const preview = (count) => ({ summary: { count, sumCents: count * 1000 }, claims: Array.from({ length: count }, (_, id) => ({ id })), issues: [] })

beforeEach(() => {
	for (const fn of Object.values(api)) { fn.mockReset() }
	api.debitTimeline.mockResolvedValue({ data: timeline() })
	api.listDebitBatches.mockResolvedValue({ data: [] })
	state.timeline = null
	state.runs = []
	state.runDetails = {}
	state.previews = {}
	state.selectedDate = null
	state.expandedRunId = null
	state.year = null
})

describe('reload', () => {
	it('verwirft die gemerkte Vorschau der nicht gewählten Termine', async () => {
		api.debitPreview.mockResolvedValue({ data: preview(0) })
		await reload()
		await selectDate(DATES[0])
		await selectDate(DATES[1])
		expect(api.debitPreview).toHaveBeenCalledTimes(2)

		// Eine Aktion gibt dem ersten Termin eine Forderung zurück; gewählt ist der zweite.
		api.debitPreview.mockImplementation(async (dueDate) => ({ data: preview(dueDate === DATES[0] ? 1 : 0) }))
		await reload()
		await selectDate(DATES[0])

		expect(selectedPreview.value.claims).toHaveLength(1)
	})

	it('behält die Vorschau des gewählten Termins, bis die frische da ist', async () => {
		api.debitPreview.mockResolvedValue({ data: preview(2) })
		await reload()
		expect(state.selectedDate).toBe(DATES[0])

		let release
		api.debitPreview.mockImplementation(() => new Promise((resolve) => { release = () => resolve({ data: preview(3) }) }))
		const pending = reload()
		await vi.waitFor(() => expect(release).toBeTypeOf('function'))

		expect(selectedPreview.value.claims).toHaveLength(2)
		release()
		await pending
		expect(selectedPreview.value.claims).toHaveLength(3)
	})

	it('ohne Aktion lädt ein erneuter Klick die gemerkte Vorschau nicht neu', async () => {
		api.debitPreview.mockResolvedValue({ data: preview(0) })
		await reload()
		await selectDate(DATES[1])
		await selectDate(DATES[0])

		expect(api.debitPreview).toHaveBeenCalledTimes(2)
	})
})
