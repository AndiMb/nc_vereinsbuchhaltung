import { beforeEach, describe, expect, it, vi } from 'vitest'
import { NEW_MEMBER, useMemberPage } from './useMemberPage.js'

const askConfirm = vi.fn()
vi.mock('./useConfirm.js', () => ({ useConfirm: () => ({ askConfirm }) }))
vi.mock('../lib/l10n.js', () => ({ t: (text) => text }))

const { state, openMember, closeMember } = useMemberPage()

describe('useMemberPage', () => {
	beforeEach(async () => {
		await closeMember({ force: true })
		askConfirm.mockReset()
	})

	it('öffnet und schließt ohne Rückfrage, solange nichts eingegeben ist', async () => {
		const before = state.openings
		expect(await openMember(7, 'mandate')).toBe(true)
		expect([state.target, state.section, state.openings]).toEqual([7, 'mandate', before + 1])
		expect(await closeMember()).toBe(true)
		expect([state.target, state.section]).toEqual([null, ''])
		expect(askConfirm).not.toHaveBeenCalled()
	})

	it('ändert den Zustand ohne Rückfrage sofort, nicht erst nach einem await', () => {
		openMember(7)
		expect(state.target).toBe(7)
		closeMember()
		expect(state.target).toBe(null)
	})

	it('behält ungespeicherte Eingaben, wenn die Rückfrage verneint wird', async () => {
		await openMember(7)
		state.dirty = true
		askConfirm.mockResolvedValue(false)
		expect(await openMember(NEW_MEMBER)).toBe(false)
		expect(await closeMember()).toBe(false)
		expect([state.target, state.dirty]).toEqual([7, true])
	})

	it('verwirft sie nach Bestätigung', async () => {
		await openMember(7)
		state.dirty = true
		askConfirm.mockResolvedValue(true)
		expect(await openMember(8)).toBe(true)
		expect([state.target, state.dirty]).toEqual([8, false])
	})

	it('fragt nicht, wenn dasselbe Mitglied noch einmal geöffnet wird', async () => {
		await openMember(7)
		state.dirty = true
		expect(await openMember(7, 'mandate')).toBe(true)
		expect(state.dirty).toBe(true)
		expect(askConfirm).not.toHaveBeenCalled()
	})
})
