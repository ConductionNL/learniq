// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The marking screen's blended score: with a peer-review weight on the
// assignment and a peer average on the submission, the screen suggests a
// blend of the teacher's own score and the peers' average. It only suggests:
// the grade the teacher hands in stays the teacher's own.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/assignments/spec.md#scenario-a-configured-peer-review-weight-only-suggests-never-writes-a-blended-score

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const VIEW = await loadSfc('src/views/MarkSubmissionView.vue')

/**
 * The screen with an assignment, a peer summary and a teacher's manual grade.
 *
 * @param {object} state The parts of the screen's state the suggestion reads.
 * @return {object} The screen instance.
 */
function screen({ weight, average, manual = 0, rubric = null, levels = {} }) {
	return instanceOf(VIEW, {
		assignment: { peerReviewWeightPercent: weight },
		peerFeedbackSummary: average === undefined ? null : { averageScore: average },
		manualGrade: manual,
		rubric,
		selectedLevels: levels,
	})
}

test('a 20 percent peer weight blends the teacher\'s score with the peers\' average', () => {
	assert.equal(screen({ weight: 20, average: 6, manual: 8 }).blendedSuggestion, 7.6)
})

test('with a rubric, the blend starts from the rubric points the teacher picked', () => {
	const vm = screen({
		weight: 50,
		average: 4,
		rubric: { criteria: [] },
		levels: { a: { points: 3 }, b: { points: 5 } },
	})
	assert.equal(vm.blendedSuggestion, 6)
})

test('without a weight or without a peer average nothing is suggested', () => {
	assert.equal(screen({ weight: null, average: 6, manual: 8 }).blendedSuggestion, null)
	assert.equal(screen({ weight: 20, manual: 8 }).blendedSuggestion, null)
	assert.equal(screen({ weight: 20, average: null, manual: 8 }).blendedSuggestion, null)
})

test('the suggestion leaves the teacher\'s own grade as it is', () => {
	const vm = screen({ weight: 20, average: 6, manual: 8 })
	assert.equal(vm.blendedSuggestion, 7.6)
	assert.equal(vm.manualGrade, 8)
	assert.equal(vm.effectiveGrade, 8)
})
