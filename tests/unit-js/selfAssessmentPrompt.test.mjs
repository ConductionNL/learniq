// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A learner is asked for the self-assessment their assignment enables
// (learniq#3830): before the hand-in, after it, or not at all, per
// `selfAssessmentTiming`, whether or not the assignment has a peer review.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/assignments/spec.md#scenario-an-assignment-enables-self-assessment-without-peer-review

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	asksSelfAssessmentAfterHandIn,
	asksSelfAssessmentBeforeHandIn,
	selfAssessmentLocation,
} from '../../src/utils/customPages.js'

function asked (assignment) {
  return {
	before: asksSelfAssessmentBeforeHandIn(assignment),
	after: asksSelfAssessmentAfterHandIn(assignment),
}
}

test('self-assessment without peer review asks after the hand-in by default', () => {
	assert.deepEqual(
		asked({ selfAssessmentEnabled: true, peerReviewEnabled: false }),
		{ before: false, after: true },
	)
})

test('each timing asks once, at its moment', () => {
	assert.deepEqual(
		asked({ selfAssessmentEnabled: true, selfAssessmentTiming: 'before-submission' }),
		{ before: true, after: false },
	)
	assert.deepEqual(
		asked({ selfAssessmentEnabled: true, selfAssessmentTiming: 'after-submission' }),
		{ before: false, after: true },
	)
	assert.deepEqual(
		asked({ selfAssessmentEnabled: true, selfAssessmentTiming: 'both' }),
		{ before: true, after: false },
	)
})

test('an assignment without self-assessment asks nothing, whatever its timing says', () => {
	for (const assignment of [
		{},
		{ selfAssessmentEnabled: false, selfAssessmentTiming: 'both' },
		{ selfAssessmentTiming: 'before-submission' },
		undefined,
	]) {
		assert.deepEqual(asked(assignment), { before: false, after: false })
	}
})

test('the self-assessment route names the submission and carries the hand-in only before it', () => {
	assert.deepEqual(selfAssessmentLocation({ assignmentId: 'a1', submissionId: 's1', beforeHandIn: true }), {
		name: 'SelfAssessmentView',
		params: { assignmentId: 'a1', id: 's1' },
		query: { handIn: '1' },
	})
	assert.deepEqual(selfAssessmentLocation({ assignmentId: 'a1', submissionId: 's1', beforeHandIn: false }).query, {})
})
