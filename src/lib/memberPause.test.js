import { describe, expect, it, vi } from 'vitest'
import { currentPause, pauseLabel, pauseSummary } from './memberPause.js'

vi.mock('@nextcloud/l10n', async (original) => ({ ...await original(), getCanonicalLocale: () => 'de-DE' }))

const pause = (startMonth, endMonth, memberId = 7) => ({ id: 1, memberId, startMonth, endMonth })

describe('Beitragspause', () => {
	it('findet nur die laufende oder geplante Pause des Mitglieds', () => {
		const pauses = [pause('2026-01', '2026-02'), pause('2026-06', null), pause('2026-04', null, 8)]
		expect(currentPause(pauses, 7, '2026-05').startMonth).toBe('2026-06')
		expect(currentPause(pauses, 7, '2026-02').startMonth).toBe('2026-01')
		expect(currentPause(pauses, 9, '2026-05')).toBeNull()
	})
	it('nennt den letzten Pausenmonat und den ersten zahlenden', () => {
		expect(pauseSummary(pause('2026-10', '2026-12'), '2026-11')).toBe('Pausiert seit Oktober 2026 bis einschließlich Dezember 2026. Ab Januar 2027 läuft der Beitrag wieder.')
		expect(pauseSummary(pause('2026-10', null), '2026-09')).toBe('Pause ab Oktober 2026, das Ende ist offen.')
	})
	it('eine einmonatige Pause nennt den Monat nur einmal', () => {
		expect(pauseSummary(pause('2026-12', '2026-12'), '2026-12')).toBe('Pause nur im Dezember 2026. Ab Januar 2027 läuft der Beitrag wieder.')
	})
	it('markiert in der Liste nur laufende Pausen', () => {
		expect(pauseLabel(pause('2026-10', '2026-12'), '2026-11')).toBe('Pause bis 12/2026')
		expect(pauseLabel(pause('2026-10', null), '2026-09')).toBeNull()
		expect(pauseLabel(pause('2026-10', null), '2026-10')).toBe('pausiert')
		expect(pauseLabel(null)).toBeNull()
	})
})
