// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The four lists of the teacher dashboard, as data: which schema, columns and
// routes each shows. LearniqDashboards wrote them inline in its template;
// TeacherListWidget reads them from here (learniq#4154).

import { sessionsToMarkFilter } from './rollCall.js'
import { teacherWidgetFilters } from './teacherScope.js'

/** The list names TeacherListWidget accepts. */
export const TEACHER_LISTS = ['courses', 'assignments', 'sessions', 'cohorts']

/** Each list's schema, label (English, translated by the caller), columns and index. */
const LIST_SPECS = {
	courses: { schema: 'Course', label: 'course', columns: ['name', 'lifecycle', 'lessonCount'], indexRoute: '/courses' },
	assignments: { schema: 'Assignment', label: 'assignment', columns: ['title', 'dueAt', 'lifecycle'], indexRoute: '/assignments' },
	sessions: { schema: 'Session', label: 'session', columns: ['title', 'startsAt', 'lifecycle'], indexRoute: '/sessions', toRegister: true },
	cohorts: { schema: 'Cohort', label: 'cohort', columns: ['name', 'period', 'lifecycle'], indexRoute: '/cohorts' },
}

/**
 * The schema, label, columns and routes of one teacher list. Only the
 * sessions list links its rows and footer to the register.
 *
 * @param {string} list courses, assignments, sessions or cohorts.
 * @param {{translate: function(string): string, rollCallRoute?: function(object): object, rollCallPath?: string}} options How to translate, and the register routes for the sessions list.
 * @return {{schema: string, label: string, columns: Array<string>, indexRoute: string, rowRoute: (function(object): object|null), footerLabel: string, footerRoute: (string|null)}} The list.
 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
 */
export function teacherListSpec(list, { translate, rollCallRoute = null, rollCallPath = '' }) {
	const spec = LIST_SPECS[list]
	if (!spec) {
		throw new Error(`Unknown teacher list: ${list}`)
	}
	const { toRegister, label, ...rest } = spec
	const links = toRegister
		? { rowRoute: rollCallRoute, footerLabel: translate('Today\'s register'), footerRoute: rollCallPath }
		: { rowRoute: null, footerLabel: '', footerRoute: null }
	return { ...rest, label: translate(label), ...links }
}

/**
 * The filter of one teacher card: the group teacher's own groups, or none
 * school-wide. The sessions list and the day parts card show the lessons
 * that started on `now`'s day or earlier.
 *
 * @param {string} list A list name, or course-day-parts.
 * @param {string} userId The reader's Nextcloud user id.
 * @param {object|null} scope The teacher scope, or null for school-wide.
 * @param {Date} now The moment to mark sessions by.
 * @return {object} The filter.
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
export function teacherListFilter(list, userId, scope, now) {
	const byList = teacherWidgetFilters(userId, scope)
	if (list === 'sessions' || list === 'course-day-parts') {
		return sessionsToMarkFilter(byList.sessions, now)
	}
	return byList[list] ?? {}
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
