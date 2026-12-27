import { beforeEach, describe, expect, it, vi } from 'vitest'
import api from '../api.js'
import { useContributionGroups } from './useContributionGroups.js'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('../api.js', () => ({ default: { listContributionGroups: vi.fn() } }))

describe('useContributionGroups', () => {
	beforeEach(() => {
		api.listContributionGroups.mockResolvedValue({ data: [
			{ id: 1, claimType: 'beitrag', isActive: true },
			{ id: 2, claimType: 'beitrag', isActive: false },
			{ id: 3, claimType: 'spende', isActive: true },
		] })
	})

	it('bietet inaktive Gruppen und Spenden nicht zur Zuweisung an', async () => {
		const { state, loadContributionGroups } = useContributionGroups()
		await loadContributionGroups({ force: true })
		expect(state.assignableGroups.map((g) => g.id)).toEqual([1])
		expect(state.feeGroups.map((g) => g.id)).toEqual([1, 2])
	})
})
