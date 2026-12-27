import { describe, expect, it } from 'vitest'
import { listNeighbours } from './memberPaging.js'

describe('listNeighbours', () => {
	it('nennt Platz und Nachbarn, an den Rändern keinen', () => {
		expect(listNeighbours([5, 3, 9], 3)).toEqual({ position: 2, total: 3, previous: 5, next: 9 })
		expect(listNeighbours([5, 3, 9], 5).previous).toBe(null)
		expect(listNeighbours([5, 3, 9], 9).next).toBe(null)
	})

	it('nichts zu blättern: nicht in der Liste oder allein', () => {
		expect(listNeighbours([5, 3], 7)).toBe(null)
		expect(listNeighbours([5], 5)).toBe(null)
	})
})
