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

/** The engagement tiles TeacherEngagementTileWidget accepts. */
export const TEACHER_ENGAGEMENT_TILES = ['score', 'flags']

/**
 * The content of one teacher engagement tile, as CnStatWidget takes it. A
 * group teacher's tile counts only their own pupils; while the scope is read,
 * or when they have no pupils, the tile has no source and asks nothing
 * (teacherTileSource()).
 *
 * @param {string} tile score or flags.
 * @param {{translate: function(string): string, sourceFor: function(object): (object|null)}} options How to translate, and how to narrow the declared source to the reader's scope.
 * @return {{label: string, variant?: string, clickRoute: object, source?: object}} The stat content.
 * @spec openspec/changes/teacher-dashboard-engagement-tiles/specs/dashboard/spec.md#requirement-the-engagement-tiles-of-a-group-teacher-count-only-their-own-groups
 */
export function teacherEngagementContent(tile, { translate, sourceFor }) {
	let content
	let source
	if (tile === 'score') {
		content = { label: translate('Avg. engagement score'), clickRoute: { path: '/progress/engagement-scores' } }
		source = { register: 'learniq', schema: 'engagement-score', metric: 'avg', field: 'score' }
	} else if (tile === 'flags') {
		content = { label: translate('Open engagement flags'), variant: 'warning', clickRoute: { path: '/progress/engagement-flags' } }
		source = { register: 'learniq', schema: 'engagement-risk-flag', metric: 'count', filter: { lifecycle: 'open' } }
	} else {
		throw new Error(`Unknown teacher engagement tile: ${tile}`)
	}
	const narrowed = sourceFor(source)
	return narrowed ? { ...content, source: narrowed } : content
}
