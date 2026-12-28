// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A rubric criterion's weight counts in the mark (learniq#3730): the marking
// screens sum each picked level's points times its criterion's weight, also
// after a saved marking is reopened.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/assignments/spec.md#scenario-a-criterion-with-twice-the-weight-counts-twice

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { restoreLevels, rubricPoints, rubricScoresOf } from '../../src/utils/registerRequests.js'
import { criterionWeight, levelsFromPicks } from '../../src/utils/rubricMatrix.js'

const RUBRIC = {
	criteria: [
		{ criterionId: 'structuur', label: 'Structuur', weight: 1, levels: [{ levelId: 'top', points: 4 }, { levelId: 'low', points: 1 }] },
		{ criterionId: 'argumentatie', label: 'Argumentatie', weight: 2, levels: [{ levelId: 'top', points: 4 }, { levelId: 'low', points: 1 }] },
	],
}

test('a criterion with twice the weight counts twice', () => {
	const levels = levelsFromPicks(RUBRIC, { structuur: 'top', argumentatie: 'top' })

	assert.equal(rubricPoints({ structuur: levels.structuur }), 4)
	assert.equal(rubricPoints({ argumentatie: levels.argumentatie }), 8)
	assert.equal(rubricPoints(levels), 12)
})

test('a reopened marking reads the weights from the rubric, so saving it again gives the same mark', () => {
	const saved = rubricScoresOf(levelsFromPicks(RUBRIC, { structuur: 'low', argumentatie: 'top' }))
	const restored = {}
	restoreLevels(restored, saved)

	assert.equal(rubricPoints(restored, RUBRIC), 9)
})

test('without a rubric a restored score counts once, as before weights counted', () => {
	const restored = {}
	restoreLevels(restored, [{ criterionId: 'argumentatie', levelId: 'top', points: 4 }])

	assert.equal(rubricPoints(restored), 4)
})

test('a missing, zero, negative or non-numeric weight counts once', () => {
	assert.equal(criterionWeight({}), 1)
	assert.equal(criterionWeight({ weight: 0 }), 1)
	assert.equal(criterionWeight({ weight: -2 }), 1)
	assert.equal(criterionWeight({ weight: 'twee' }), 1)
	assert.equal(criterionWeight({ weight: 1.5 }), 1.5)
	assert.equal(criterionWeight(undefined), 1)
})
