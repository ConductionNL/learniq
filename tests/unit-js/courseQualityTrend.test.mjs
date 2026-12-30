// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The course quality trend request and the rows read back from the engine's
// `trend` section (course-quality-report-template).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	rowsForTeacher,
	teachersOf,
	TREND_COLUMNS,
	trendRequest,
	trendRows,
} from '../../src/utils/courseQualityTrend.js'

const section = {
	key: 'trend',
	table: {
		columns: TREND_COLUMNS,
		rows: [
			['2025-2026', 'P1', null, 7.5, 12, 20, 0.6],
			['2025-2026', 'P2', 't-1', 8, 5, 10, 0.5],
			['Showing the first 1000 of 1200 scores (limit 1000).'],
		],
	},
}

test('the request asks the course-quality template for the trend section as json', () => {
	const body = trendRequest('c-1')
	assert.equal(body.templateId, 'course-quality')
	assert.equal(body.format, 'json')
	assert.equal(body.section, 'trend')
	assert.deepEqual(body.parameters, { course: 'c-1' })
	assert.ok(body.dateRange.from < '2000-01-01' && body.dateRange.to > '2100-01-01')
})

test('a teacher is sent as the teacher parameter only when one is chosen', () => {
	assert.deepEqual(trendRequest('c-1', 't-1').parameters, { course: 'c-1', teacher: 't-1' })
	assert.deepEqual(trendRequest('c-1', '').parameters, { course: 'c-1' })
})

test('table rows become objects keyed by column and the note row is dropped', () => {
	const rows = trendRows(section)
	assert.equal(rows.length, 2)
	assert.deepEqual(rows[1], {
		academicYear: '2025-2026',
		period: 'P2',
		teacherId: 't-1',
		averageOverallScore: 8,
		responseCount: 5,
		invitationCount: 10,
		responseRate: 0.5,
	})
})

test('a missing or malformed section gives no rows', () => {
	assert.deepEqual(trendRows(null), [])
	assert.deepEqual(trendRows({ table: { rows: 'x' } }), [])
})

test('teachers are the distinct named ones and the selection filters the rows', () => {
	const rows = trendRows(section)
	assert.deepEqual(teachersOf(rows), ['t-1'])
	assert.deepEqual(rowsForTeacher(rows, '').map((r) => r.period), ['P1'])
	assert.deepEqual(rowsForTeacher(rows, 't-1').map((r) => r.period), ['P2'])
})
