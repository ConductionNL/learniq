// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Reads a group teacher's scope (the cohorts they teach, the courses and
// programmes those cohorts run, their pupils) outside LearniqDashboards, so
// the cards of a declared teacher dashboard can each narrow their list to it
// and still share one read per page.

import { appendFilter, teacherScope } from './teacherScope.js'

/** How many rows one scope read asks for. */
export const SCOPE_LIMIT = 200

/**
 * A scope that matches no row: what a teacher gets when the read fails, so
 * a failure never shows them the whole school.
 *
 * @return {{cohortIds: Array, courseIds: Array, programmeIds: Array, learnerIds: Array}}
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
export function noScopedRows() {
	return { cohortIds: [], courseIds: [], programmeIds: [], learnerIds: [] }
}

/**
 * The OpenRegister list URL of a learniq schema, with the scope limit and a
 * filter.
 *
 * @param {string} schema The schema slug, such as Cohort.
 * @param {object} filter The filter, as appendFilter() takes it.
 * @return {string} The path below /apps/openregister.
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
export function scopeListPath(schema, filter) {
	const params = appendFilter(
		new URLSearchParams({ _limit: String(SCOPE_LIMIT) }),
		filter,
	)
	return '/apps/openregister/api/objects/learniq/' + schema + '?' + params.toString()
}

/**
 * Read the cohorts that list the teacher, then the programmes they run.
 *
 * @param {string} userId The teacher's Nextcloud user id.
 * @param {function(string, object): Promise<Array<object>>} listObjects Reads the rows of a schema with a filter.
 * @return {Promise<object>} The teacher's scope.
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
export async function readTeacherScope(userId, listObjects) {
	const cohorts = await listObjects('Cohort', { teacherIds: userId })
	const { programmeIds } = teacherScope({ userId, cohorts })
	const programmes = programmeIds.length
		? await listObjects('Programme', { _ids: programmeIds })
		: []
	return teacherScope({ userId, cohorts, programmes })
}

const shared = new Map()

/**
 * The teacher's scope, read once per user for every card that asks while
 * the page is open. A failed read answers a scope that matches nothing.
 *
 * @param {string} userId The teacher's Nextcloud user id.
 * @param {function(string, object): Promise<Array<object>>} listObjects Reads the rows of a schema with a filter.
 * @return {Promise<object>} The teacher's scope.
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
export function sharedTeacherScope(userId, listObjects) {
	if (!shared.has(userId)) {
		shared.set(
			userId,
			readTeacherScope(userId, listObjects).catch(() => noScopedRows()),
		)
	}
	return shared.get(userId)
}

/**
 * Forget the shared reads, so the next card reads the scope again.
 *
 * @return {void}
 * @spec exclude Test and page-reload housekeeping.
 */
export function forgetTeacherScopes() {
	shared.clear()
}
