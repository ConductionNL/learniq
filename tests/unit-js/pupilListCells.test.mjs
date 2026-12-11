// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The mentor's pupil list as board vaartveld/LqList words it: the signal pill
// and the mentor talk. Run via `node --test tests/unit-js/` (`test:js-unit`).
//
// @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count

import assert from 'node:assert/strict'
import { test } from 'node:test'

const { mentorTalkText, pupilSignalText } = await import('../../src/utils/pupilListCells.js')
const { createFormatters } = await import('../../src/utils/timeBlocks.js')

const words = {
	t: (text, vars = {}) => text.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
	n: (one, other, count) => (count === 1 ? one : other).replace('%n', String(count)),
}

test('the signal pill names the signal, and insufficient grades their count', () => {
	assert.equal(pupilSignalText('attendance-flag', {}, words), 'Absent without notice')
	assert.equal(pupilSignalText('nearing-threshold', {}, words), 'Close to the absence limit')
	assert.equal(pupilSignalText('insufficient-grades', { insufficientCount: 3 }, words), '3 subjects insufficient')
	assert.equal(pupilSignalText('insufficient-grades', { insufficientCount: 1 }, words), '1 subject insufficient')
	assert.equal(pupilSignalText('insufficient-grades', { insufficientCount: 5, insufficientSubjects: 2 }, words), '2 subjects insufficient')
	assert.equal(pupilSignalText('insufficient-grades', {}, words), 'Three or more insufficient grades')
	assert.equal(pupilSignalText('', {}, words), '')
	assert.equal(pupilSignalText(null, {}, words), '')
})

test('the mentor talk reads its day and time, or that no time is chosen yet', () => {
	const at = '2026-10-13T14:10:00Z'
	assert.equal(mentorTalkText(at, 'nl-NL', words, 'Europe/Amsterdam'), 'di 13 okt, 16:10')
	assert.equal(mentorTalkText(at, 'en-GB', words, 'Europe/Amsterdam'), 'Tue 13 Oct, 16:10')
	assert.equal(mentorTalkText(null, 'nl-NL', words), 'Not chosen yet')
	assert.equal(mentorTalkText('not a date', 'nl-NL', words), 'Not chosen yet')
})

test('learniq hands both to the list as formatters, in plain English without its translations', () => {
	const formatters = createFormatters(() => 'en-GB')
	assert.equal(formatters.pupilSignal('insufficient-grades', { insufficientCount: 4 }), '4 subjects insufficient')
	assert.equal(formatters.mentorTalk(null), 'Not chosen yet')
})

test('under present this year: days absent and times late, nothing when neither', () => {
	const { absenceLineText } = { absenceLineText: createFormatters(() => 'en-GB').absenceLine }
	assert.equal(absenceLineText(null, { absentDays: 1, lateCount: 2 }), '1 day absent, 2 times late')
	assert.equal(absenceLineText(null, { absentDays: 6, lateCount: 0 }), '6 days absent')
	assert.equal(absenceLineText(null, { absentDays: 0, lateCount: 1 }), '1 time late')
	assert.equal(absenceLineText(null, { absentDays: 0, lateCount: 0 }), '')
	assert.equal(absenceLineText(null, {}), '')
})
