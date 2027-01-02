// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The contact hours CSV (learniq#4622): the rows the hand-written
// ContactHoursReport view exported, now in one module the declared page's
// widget and its Export CSV action share.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'

import { CSV_HEADER, contactHoursRows, courseName, csvFileName, csvText } from '../../src/services/contactHoursCsv.js'

const report = {
	cohorts: [
		{
			cohortId: 'c1',
			cohortName: 'Group 1A',
			courses: [
				{ courseId: 'math', courseName: 'Maths', owed: 40, given: 36, difference: -4, short: true },
				{ courseId: 'art', courseName: 'Art', owed: null, given: 10, difference: null, short: false },
			],
			learners: [
				{ learnerId: 'l1', courses: [{ courseId: 'math', given: 36, attended: 30 }, { courseId: 'gym', given: 5, attended: 5 }] },
			],
		},
	],
}

test('the rows are a course row per course, then a row per learner course', () => {
	assert.deepEqual(contactHoursRows(report), [
		CSV_HEADER,
		['Group 1A', 'Maths', 40, 36, -4, '', ''],
		['Group 1A', 'Art', '', 10, '', '', ''],
		['Group 1A', 'Maths', '', 36, '', 'l1', 30],
		['Group 1A', 'gym', '', 5, '', 'l1', 5],
	])
})

test('no report gives only the header', () => {
	assert.deepEqual(contactHoursRows(null), [CSV_HEADER])
})

test('a course missing from the group is named by its id', () => {
	assert.equal(courseName(report.cohorts[0], 'math'), 'Maths')
	assert.equal(courseName(report.cohorts[0], 'gym'), 'gym')
})

test('every cell is quoted and a quote is doubled', () => {
	assert.equal(csvText([['a', 'say "hi"'], [1, '']]), '"a","say ""hi"""\n"1",""')
})

test('the file is named after the window', () => {
	assert.equal(csvFileName('2026-08-01', '2027-01-02'), 'contact-hours-2026-08-01-2027-01-02.csv')
})
