// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The CSV of the contact hours report (timetabling-contact-hours): one row per
 * course of a group with owed, given and the difference, then one row per
 * learner and course with the hours given and attended. Shared by the page's
 * registered widget and its Export CSV header action, so both write the file
 * the hand-written view wrote.
 *
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md
 */

/** The CSV columns. */
export const CSV_HEADER = [
	'group',
	'course',
	'owed',
	'given',
	'difference',
	'learner',
	'attended',
]

/**
 * A course's name within a group's report, or its id when the group lacks it.
 *
 * @param {object} cohort The group's report.
 * @param {string} courseId The course.
 * @return {string}
 * @spec openspec/specs/attendance/spec.md#requirement-a-learner-who-attended-too-little-is-marked
 */
export function courseName(cohort, courseId) {
	return (
		(cohort.courses || []).find((course) => course.courseId === courseId)
			?.courseName || courseId
	)
}

/**
 * The rows of the report: the header, then per group its course rows and its
 * learner rows.
 *
 * @param {object|null} report The endpoint's answer, with `cohorts`.
 * @return {Array<Array>}
 * @spec openspec/specs/attendance/spec.md#requirement-a-coordinator-compares-owed-given-and-attended-contact-hours
 */
export function contactHoursRows(report) {
	const rows = [[...CSV_HEADER]]
	for (const cohort of report?.cohorts || []) {
		rows.push(...cohortRows(cohort))
	}
	return rows
}

/**
 * One group's rows: a row per course with owed, given and the difference,
 * then a row per learner and course with the hours given and attended.
 *
 * @param {object} cohort The group's report.
 * @return {Array<Array>}
 * @spec openspec/specs/attendance/spec.md#requirement-a-learner-who-attended-too-little-is-marked
 */
function cohortRows(cohort) {
	const rows = (cohort.courses || []).map((course) => [
		cohort.cohortName,
		course.courseName,
		course.owed ?? '',
		course.given,
		course.difference ?? '',
		'',
		'',
	])
	for (const learner of cohort.learners || []) {
		for (const course of learner.courses || []) {
			rows.push(learnerRow({ cohort, learner, course }))
		}
	}
	return rows
}

/**
 * A learner's row for one course.
 *
 * @param {{cohort: object, learner: object, course: object}} parts The group's report, the learner's report and the learner's course.
 * @return {Array}
 * @spec openspec/specs/attendance/spec.md#requirement-a-learner-who-attended-too-little-is-marked
 */
function learnerRow({ cohort, learner, course }) {
	return [
		cohort.cohortName,
		courseName(cohort, course.courseId),
		'',
		course.given,
		'',
		learner.learnerId,
		course.attended,
	]
}

/**
 * Rows as CSV text, every cell quoted.
 *
 * @param {Array<Array>} rows The rows.
 * @return {string}
 * @spec openspec/specs/attendance/spec.md#requirement-a-coordinator-compares-owed-given-and-attended-contact-hours
 */
export function csvText(rows) {
	return rows
		.map((row) =>
			row.map((cell) => `"${String(cell).replaceAll('"', '""')}"`).join(','),
		)
		.join('\n')
}

/**
 * The file name for a window.
 *
 * @param {string} from The first day.
 * @param {string} to The last day.
 * @return {string}
 * @spec openspec/specs/attendance/spec.md#requirement-a-coordinator-compares-owed-given-and-attended-contact-hours
 */
export function csvFileName(from, to) {
	return `contact-hours-${from}-${to}.csv`
}

/**
 * The local calendar day of a range bound, as Y-m-d. The dashboard's range is
 * an ISO timestamp (local midnight in UTC), and the endpoint reads days only.
 *
 * @param {string|null|undefined} value The range bound.
 * @return {string} The day, or '' when the bound is missing or no date.
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function dayOf(value) {
	if (!value) return ''
	if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value
	const date = new Date(value)
	if (Number.isNaN(date.getTime())) return ''
	const pad = (n) => String(n).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * The window of a dashboard range as the endpoint's days.
 *
 * @param {object|null} range The range, `{from, to}` as ISO timestamps.
 * @return {{from: string, to: string}}
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function rangeDays(range) {
	return { from: dayOf(range?.from), to: dayOf(range?.to) }
}

/**
 * The request for the report: the declared endpoint with the window's days and
 * the optional group, or null until the window has both days.
 *
 * @param {{declared: object|null, from: string, to: string, group: string}} request The parts.
 * @return {object|null}
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function reportSource({ declared, from, to, group }) {
	if (!declared || !from || !to) return null
	const params = { ...(declared.params || {}), from, to }
	if (group) params.cohortId = group
	return { ...declared, params }
}
