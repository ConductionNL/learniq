// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The figures of the grade impact section: the weight a grade carries, the
// points it contributes and the average of its period, read from the section's
// own computed properties with a hand-made instance.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/grading/spec.md#scenario-a-teacher-opens-the-impact-of-one-grade

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const STUBS = { '@nextcloud/router': { generateUrl: (url) => `/nc${url}` } }

/**
 * A grade impact section instance with the given state.
 *
 * @param {object} state The entry, plan and period entries.
 * @return {Promise<object>} The instance.
 */
async function page(state) {
	return instanceOf(await loadSfc('src/components/sections/GradeImpact.vue', STUBS), { gradeEntryId: 'g1', ...state })
}

test('a grade of 7,5 with weight 2 contributes 15 points and averages with its period', async () => {
	const vm = await page({
		entry: { value: 7.5, weight: 2, period: '2', componentId: 'c1' },
		plan: { components: [{ componentId: 'c1', weight: 5 }] },
		periodEntries: [{ value: 7.5, weight: 2 }, { value: 6, weight: 1 }],
	})
	assert.equal(vm.effectiveWeight, 2)
	assert.equal(vm.pointsContributed, 15)
	assert.equal(vm.periodAverage, 7)
})

test('a grade without its own weight takes its plan component\'s weight, and 1 without a plan', async () => {
	const planned = await page({
		entry: { value: 8, weight: null, componentId: 'c1' },
		plan: { components: [{ componentId: 'c0', weight: 9 }, { componentId: 'c1', weight: 3 }] },
		periodEntries: [],
	})
	assert.equal(planned.planComponentWeight, 3)
	assert.equal(planned.pointsContributed, 24)

	const unplanned = await page({ entry: { value: 8, componentId: 'c1' }, plan: null, periodEntries: [] })
	assert.equal(unplanned.planComponentWeight, 1)
	assert.equal(unplanned.pointsContributed, 8)
})

test('a grade without a value contributes nothing and a period without grades has no average', async () => {
	const vm = await page({ entry: { value: null, weight: 2 }, plan: null, periodEntries: [] })
	assert.equal(vm.pointsContributed, null)
	assert.equal(vm.periodAverage, null)
	assert.equal((await page({ entry: null, plan: null, periodEntries: [] })).pointsContributed, null)
})

test('the period average weighs each grade, counts a missing weight as 1 and rounds to two decimals', async () => {
	const vm = await page({
		entry: { value: 5, weight: 1 },
		plan: null,
		periodEntries: [{ value: 5, weight: 1 }, { value: 6 }, { value: 7.5, weight: 1 }],
	})
	assert.equal(vm.periodAverage, 6.17)
})
