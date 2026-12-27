import { describe, expect, it } from 'vitest'
import { endSuggestions, reductionStatus } from './reduction.js'

const dates = (today) => endSuggestions(today).map((end) => end.date)

describe('Ermäßigung', () => {
	it('schlägt die nächsten beiden Semesterenden und das Jahresende vor', () => {
		expect(dates('2026-10-15')).toEqual(['2027-03-31', '2027-09-30', '2026-12-31'])
		expect(dates('2026-04-10')).toEqual(['2026-09-30', '2027-03-31', '2026-12-31'])
	})
	it('lässt Enden weg, die in weniger als vier Wochen liegen', () => {
		expect(dates('2026-12-27')).toEqual(['2027-03-31', '2027-09-30', '2027-12-31'])
		expect(dates('2026-03-10')).toEqual(['2026-09-30', '2027-03-31', '2026-12-31'])
	})
	it('nennt Ablauf und Handlungsbedarf', () => {
		expect(reductionStatus({ state: 'anerkannt', unlimited: true, validUntil: null }).label).toBe('anerkannt, ohne Ablauf')
		expect(reductionStatus({ state: 'laeuft_ab', validUntil: '2027-03-31' }).tone).toBe('warning')
		expect(reductionStatus({ state: 'fehlt' }).label).toBe('Nachweis fehlt')
	})
})
