// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The marking screen shows the peer feedback summary and the learner's
// self-assessment as context only: the panel that draws them holds no
// input, and the teacher's own grade fields stay outside it. The reads that
// fill the panel are pinned in rubricScreensShared.test.mjs.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/assignments/spec.md#scenario-marksubmissionview-shows-peer-and-self-assessment-as-read-only-context

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const SOURCE = readFileSync(new URL('../../src/views/MarkSubmissionView.vue', import.meta.url), 'utf8')
const TEMPLATE = SOURCE.slice(SOURCE.indexOf('<template>'), SOURCE.lastIndexOf('</template>'))

// Tags and attributes through which a user could change a value.
const EDITABLE = /<(input|textarea|select|NcTextField|NcTextArea|NcInputField|NcCheckboxRadioSwitch|NcSelect|CnRubricMatrix|CnChoiceMatrix)\b|\sv-model[.=:]|\s@(input|change|update:)/

/**
 * The context panel's markup: from its opening card to the card's close.
 *
 * @return {string}
 */
function contextPanel() {
	const marker = TEMPLATE.indexOf('class="mark-submission-view__peer-context"')
	assert.ok(marker > 0, 'the marking screen draws a peer and self-assessment context panel')
	const start = TEMPLATE.lastIndexOf('<CnDetailCard', marker)
	const end = TEMPLATE.indexOf('</CnDetailCard>', marker)
	assert.ok(start > 0 && end > marker, 'the context panel is one card')
	const panel = TEMPLATE.slice(start, end)
	assert.equal(panel.indexOf('<CnDetailCard', 1), -1, 'the context panel holds no nested card')
	return panel
}

test('the peer and self-assessment context panel holds no input', () => {
	const panel = contextPanel()
	assert.match(panel, /peerFeedbackSummary/)
	assert.match(panel, /selfAssessment/)
	assert.doesNotMatch(panel, EDITABLE)
})

test('the teacher\'s grade input stays outside the context panel', () => {
	const panel = contextPanel()
	const rest = TEMPLATE.replace(panel, '')
	assert.match(rest, /v-model\.number="finalGrade"/)
	// Comments may name the grade; the markup may not touch it.
	assert.doesNotMatch(panel.replace(/<!--[\s\S]*?-->/g, ''), /finalGrade|proposedGrade/)
})
