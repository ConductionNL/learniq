// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The four lists of the teacher dashboard, as data: which schema, columns and
// routes each shows. LearniqDashboards wrote them inline in its template;
// TeacherListWidget reads them from here (learniq#4154).

/** The list names TeacherListWidget accepts. */
export const TEACHER_LISTS = ['courses', 'assignments', 'sessions', 'cohorts']

/**
 * The schema, label, columns and routes of one teacher list.
 *
 * @param {string} list courses, assignments, sessions or cohorts.
 * @param {{translate: function(string): string, rollCallRoute?: function(object): object, rollCallPath?: string}} options How to translate, and the register routes for the sessions list.
 * @return {{schema: string, label: string, columns: Array<string>, indexRoute: string, rowRoute: (function(object): object|null), footerLabel: string, footerRoute: (string|null)}} The list.
 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
 */
export function teacherListSpec(list, { translate, rollCallRoute = null, rollCallPath = '' }) {
	const base = { rowRoute: null, footerLabel: '', footerRoute: null }
	switch (list) {
	case 'courses':
		return { ...base, schema: 'Course', label: translate('course'), columns: ['name', 'lifecycle', 'lessonCount'], indexRoute: '/courses' }
	case 'assignments':
		return { ...base, schema: 'Assignment', label: translate('assignment'), columns: ['title', 'dueAt', 'lifecycle'], indexRoute: '/assignments' }
	case 'sessions':
		return {
			schema: 'Session',
			label: translate('session'),
			columns: ['title', 'startsAt', 'lifecycle'],
			indexRoute: '/sessions',
			rowRoute: rollCallRoute,
			footerLabel: translate('Today\'s register'),
			footerRoute: rollCallPath,
		}
	case 'cohorts':
		return { ...base, schema: 'Cohort', label: translate('cohort'), columns: ['name', 'period', 'lifecycle'], indexRoute: '/cohorts' }
	default:
		throw new Error(`Unknown teacher list: ${list}`)
	}
}
