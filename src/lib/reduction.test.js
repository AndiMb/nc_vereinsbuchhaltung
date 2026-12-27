import { describe, expect, it } from 'vitest'
import { endSuggestions, reductionStatus, reviewLabel } from './reduction.js'

const dates = (today) => endSuggestions(today).map((end) => end.date)

describe('Ermäßigung', () => {
	it('schlägt 6 und 12 Monate, das Jahresende und die nächsten beiden Semesterenden vor', () => {
		expect(dates('2026-10-15')).toEqual(['2027-04-15', '2027-10-15', '2026-12-31', '2027-03-31', '2027-09-30'])
		expect(dates('2026-04-10')).toEqual(['2026-10-10', '2027-04-10', '2026-12-31', '2026-09-30', '2027-03-31'])
	})
	it('lässt Enden weg, die in weniger als vier Wochen liegen', () => {
		expect(dates('2026-12-27')).toEqual(['2027-06-27', '2027-12-27', '2027-12-31', '2027-03-31', '2027-09-30'])
		expect(dates('2026-03-10')).toEqual(['2026-09-10', '2027-03-10', '2026-12-31', '2026-09-30', '2027-03-31'])
	})
	it('nimmt den Monatsletzten, wenn es den Tag nicht gibt, und nennt kein Datum doppelt', () => {
		expect(dates('2026-08-31').slice(0, 2)).toEqual(['2027-02-28', '2027-08-31'])
		expect(dates('2026-12-31')).toEqual(['2027-06-30', '2027-12-31', '2027-03-31', '2027-09-30'])
	})
	it('unterscheidet in der Liste Antrag und Nachweis', () => {
		expect(reviewLabel([{ state: 'beantragt' }])).toBe('Ermäßigung beantragt')
		expect(reviewLabel([{ state: 'anerkannt' }, { state: 'pruefen' }])).toBe('Nachweis prüfen')
		expect(reviewLabel([{ state: 'anerkannt' }])).toBeNull()
	})
	it('nennt Ablauf und Handlungsbedarf', () => {
		expect(reductionStatus({ state: 'anerkannt', unlimited: true, validUntil: null }).label).toBe('anerkannt, ohne Ablauf')
		expect(reductionStatus({ state: 'laeuft_ab', validUntil: '2027-03-31' }).tone).toBe('warning')
		expect(reductionStatus({ state: 'fehlt' }).label).toBe('Nachweis fehlt')
	})
})
