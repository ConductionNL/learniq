// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Figure parity for the course quality report (learniq#3641): on the training
// profile's CourseQualityScore objects, the trend the screen shows from the
// engine's `trend` section equals the trend the old browser code computed from
// the same objects, for every course and every teacher selection.
//
// The engine is stood in for by its rows-section contract: the objects of one
// course, the template's columns in the template's order, sorted by the
// template's sort field. The columns and the sort are read from the shipped
// template, so a template change that drops or reorders a figure fails here.
//
// @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import {
	rowsForTeacher,
	teachersOf,
	TREND_COLUMNS,
	trendRows,
} from '../../src/utils/courseQualityTrend.js'

const root = new URL('../../', import.meta.url)
const register = JSON.parse(readFileSync(new URL('lib/Settings/learniq_register.json', root), 'utf8'))
const profile = JSON.parse(readFileSync(new URL('lib/Settings/profiles/training.json', root), 'utf8'))

const template = register.components.objects.find((object) => object['@self']?.slug === 'course-quality')
const section = template.sections.find((candidate) => candidate.key === 'trend')

/**
 * Every CourseQualityScore object of the training profile.
 *
 * @param {object} node Any part of the profile.
 * @param {object[]} found The objects found so far.
 * @return {object[]} The score objects.
 */
function scoreObjects(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((item) => scoreObjects(item, found))
	} else if (node && typeof node === 'object') {
		if (node['@self']?.schema === 'course-quality-score') {
			found.push(node)
			return found
		}
		Object.values(node).forEach((value) => scoreObjects(value, found))
	}
	return found
}

const scores = scoreObjects(profile)

/**
 * The old screen's trend (CourseQualityReport.vue before #4280): the scores of
 * the selection, sorted by academic year and period.
 *
 * @param {object[]} courseScores The course's score objects.
 * @param {string} teacherId The selected teacher, or '' for the course level.
 * @return {object[]} The rows the old table listed.
 */
function oldTrend(courseScores, teacherId) {
	const wanted = teacherId || null
	return courseScores
		.filter((score) => (score.teacherId ?? null) === wanted)
		.slice()
		.sort((a, b) => `${a.academicYear}${a.period}`.localeCompare(`${b.academicYear}${b.period}`))
}

/**
 * The engine's `trend` section for one course, as its rows contract answers it.
 *
 * @param {object[]} courseScores The course's score objects.
 * @return {object} The section.
 */
function engineSection(courseScores) {
	const field = section.sort.field
	const sign = section.sort.direction === 'desc' ? -1 : 1
	const rows = courseScores
		.slice()
		.sort((a, b) => sign * String(a[field]).localeCompare(String(b[field])))
		.slice(0, section.limit)
		.map((score) => section.columns.map((column) => score[column] ?? null))
	return { key: section.key, table: { columns: section.columns, rows } }
}

/**
 * The figures one table row shows.
 *
 * @param {object} row A trend row.
 * @return {Array} Year, period and the four figures.
 */
function figures(row) {
	return [row.academicYear, row.period, row.averageOverallScore, row.responseCount, row.invitationCount, row.responseRate]
}

test('the fixture holds scores of several courses', () => {
	const courses = new Set(scores.map((score) => score.courseId))
	assert.ok(scores.length >= 3, `expected score objects in the training profile, got ${scores.length}`)
	assert.ok(courses.size >= 2)
})

test('the template lists its columns in the order the screen reads them', () => {
	assert.deepEqual(section.columns, TREND_COLUMNS)
})

test('every course and teacher selection shows the same figures as the old screen', () => {
	const courses = [...new Set(scores.map((score) => score.courseId))]
	let compared = 0
	for (const courseId of courses) {
		const courseScores = scores.filter((score) => score.courseId === courseId)
		const rows = trendRows(engineSection(courseScores))
		const selections = ['', ...teachersOf(rows)]
		assert.deepEqual(
			teachersOf(rows).slice().sort(),
			[...new Set(courseScores.map((score) => score.teacherId).filter((id) => !!id))].sort(),
			`teachers of ${courseId}`,
		)
		for (const teacherId of selections) {
			assert.deepEqual(
				rowsForTeacher(rows, teacherId).map(figures),
				oldTrend(courseScores, teacherId).map(figures),
				`course ${courseId}, teacher '${teacherId}'`,
			)
			compared++
		}
	}
	assert.ok(compared >= courses.length)
})

test('a course with two teachers over several years keeps the old figures and order', () => {
	const score = (academicYear, period, teacherId, averageOverallScore, responseCount, invitationCount) => ({
		courseId: 'c-1',
		academicYear,
		period,
		teacherId,
		averageOverallScore,
		responseCount,
		invitationCount,
		responseRate: responseCount / invitationCount,
	})
	const courseScores = [
		score('2025-2026', 'P2', null, 7.1, 14, 20),
		score('2024-2025', 'P4', 't-1', 6.4, 8, 10),
		score('2025-2026', 'P1', 't-2', 8.2, 9, 12),
		score('2024-2025', 'P1', null, 6.9, 11, 20),
		score('2025-2026', 'P1', null, 7.4, 15, 20),
		score('2025-2026', 'P3', 't-1', 7.7, 6, 10),
		score('2024-2025', 'P2', 't-2', 7.0, 5, 12),
	]
	const rows = trendRows(engineSection(courseScores))
	assert.deepEqual(teachersOf(rows).slice().sort(), ['t-1', 't-2'])
	for (const teacherId of ['', 't-1', 't-2']) {
		const shown = rowsForTeacher(rows, teacherId).map(figures)
		assert.deepEqual(shown, oldTrend(courseScores, teacherId).map(figures), `teacher '${teacherId}'`)
		assert.ok(shown.length >= 2)
	}
})
