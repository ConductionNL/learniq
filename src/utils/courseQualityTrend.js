/*!
 * The course quality trend as the report engine gives it: the request that
 * renders the `course-quality` template as json, and the rows read back from
 * its `trend` section. The engine computes, filters and sorts; this only maps
 * the table's cells (in the template's column order) to named fields.
 *
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

export const TREND_COLUMNS = [
	'academicYear',
	'period',
	'teacherId',
	'averageOverallScore',
	'responseCount',
	'invitationCount',
	'responseRate',
]

/**
 * The body of `POST /api/reports/generate` for one course (every teacher's rows).
 *
 * @param {string} courseId The course.
 * @return {object} The request body.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function trendRequest(courseId) {
	const parameters = { course: courseId }
	return {
		templateId: 'course-quality',
		format: 'json',
		section: 'trend',
		// The template lists every score, so the period spans all time.
		dateRange: { from: '1970-01-01', to: '2999-12-31' },
		parameters,
	}
}

/**
 * The trend rows as objects keyed by the template's columns.
 *
 * @param {object|null} section The `trend` section the engine answered.
 * @return {object[]} One object per listed score; a note row (a cell list of one) is left out.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function trendRows(section) {
	const rows = section?.table?.rows
	if (!Array.isArray(rows)) {
		return []
	}
	return rows
		.filter(
			(cells) => Array.isArray(cells) && cells.length === TREND_COLUMNS.length,
		)
		.map((cells) =>
			Object.fromEntries(
				TREND_COLUMNS.map((name, index) => [name, cells[index]]),
			),
		)
		.sort((a, b) =>
			`${a.academicYear}${a.period}`.localeCompare(
				`${b.academicYear}${b.period}`,
			),
		)
}

/**
 * The teachers named on a course's rows, in first-seen order.
 *
 * @param {object[]} rows The trend rows of the whole course.
 * @return {string[]} Distinct non-empty teacher ids.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function teachersOf(rows) {
	return [...new Set(rows.map((row) => row.teacherId).filter((id) => !!id))]
}

/**
 * The rows for one teacher selection: the teacher's own, or the course-level ones.
 *
 * @param {object[]} rows The trend rows.
 * @param {string} teacherId The teacher, or empty for the course-level rows.
 * @return {object[]} The rows to show.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function rowsForTeacher(rows, teacherId) {
	return rows.filter((row) => (row.teacherId || '') === (teacherId || ''))
}

/** The engine's file writers the screen offers as downloads. */
export const EXPORT_FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf']

/**
 * The body of `POST /api/reports/generate` that asks the engine for the whole
 * `course-quality` report of one course as a file in one of its writers.
 *
 * @param {string} courseId The course.
 * @param {string} format One of EXPORT_FORMATS.
 * @return {object} The request body.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function exportRequest(courseId, format) {
	if (!EXPORT_FORMATS.includes(format)) {
		throw new Error(`Unknown export format: ${format}`)
	}
	const request = trendRequest(courseId)
	delete request.section
	return { ...request, format }
}

/**
 * The file name for a download: the engine's own name from the
 * Content-Disposition header, else one made from the course and format.
 *
 * @param {string|undefined} disposition The response's Content-Disposition header.
 * @param {string} courseId The course.
 * @param {string} format The export format.
 * @return {string} The file name.
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */
export function exportFilename(disposition, courseId, format) {
	const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition || '')
	if (match) {
		return decodeURIComponent(match[1].trim())
	}
	return `course-quality-${courseId}.${format}`
}
