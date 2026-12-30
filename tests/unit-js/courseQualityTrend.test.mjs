// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The course quality trend request and the rows read back from the engine's
// `trend` section (course-quality-report-template).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	EXPORT_FORMATS,
	exportFilename,
	exportRequest,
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
			['2024-2025', 'P2', null, 6, 4, 9, 0.4],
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

test('table rows become objects keyed by column and the note row is dropped', () => {
	const rows = trendRows(section)
	assert.equal(rows.length, 3)
	assert.deepEqual(rows[2], {
		academicYear: '2025-2026',
		period: 'P2',
		teacherId: 't-1',
		averageOverallScore: 8,
		responseCount: 5,
		invitationCount: 10,
		responseRate: 0.5,
	})
})

test('rows come back oldest year first, then by period', () => {
	assert.deepEqual(
		trendRows(section).map((r) => `${r.academicYear} ${r.period}`),
		['2024-2025 P2', '2025-2026 P1', '2025-2026 P2'],
	)
})

test('a missing or malformed section gives no rows', () => {
	assert.deepEqual(trendRows(null), [])
	assert.deepEqual(trendRows({ table: { rows: 'x' } }), [])
})

test('teachers are the distinct named ones and the selection filters the rows', () => {
	const rows = trendRows(section)
	assert.deepEqual(teachersOf(rows), ['t-1'])
	assert.deepEqual(
		rowsForTeacher(rows, '').map((r) => r.period),
		['P2', 'P1'],
	)
	assert.deepEqual(
		rowsForTeacher(rows, 't-1').map((r) => r.period),
		['P2'],
	)
})

test('an export asks the engine for the whole template in the chosen writer', () => {
	const request = exportRequest('c-1', 'xlsx')
	assert.equal(request.templateId, 'course-quality')
	assert.equal(request.format, 'xlsx')
	assert.equal(request.section, undefined)
	assert.deepEqual(request.parameters, { course: 'c-1' })
})

test('every engine writer is offered and an unknown format is refused', () => {
	assert.deepEqual(EXPORT_FORMATS, ['csv', 'xlsx', 'ods', 'html', 'pdf'])
	for (const format of EXPORT_FORMATS) {
		assert.equal(exportRequest('c-1', format).format, format)
	}
	assert.throws(() => exportRequest('c-1', 'json'), /Unknown export format/)
})

test('the download keeps the engine file name, else names the course and format', () => {
	assert.equal(
		exportFilename(
			'attachment; filename="course-quality-2026.pdf"',
			'c-1',
			'pdf',
		),
		'course-quality-2026.pdf',
	)
	assert.equal(
		exportFilename(
			"attachment; filename*=UTF-8''kwaliteit%20vak.csv",
			'c-1',
			'csv',
		),
		'kwaliteit vak.csv',
	)
	assert.equal(exportFilename(undefined, 'c-1', 'ods'), 'course-quality-c-1.ods')
})
