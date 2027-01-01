<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 TeacherListWidget — one list of the teacher dashboard as a registered card
 (learniq#4154), so the teacher page can be declared instead of mounted from
 LearniqDashboards. `list` names which list: courses, assignments, sessions
 (to mark, linking to the register) or cohorts; `course-day-parts` draws the
 attendance per part of the day card over the same sessions.

 A group teacher (a scoped primary role) sees only their own groups: the card
 reads the scope once per page through sharedTeacherScope(); school-wide roles
 get no filter. While the scope is read the list waits, and a failed read
 shows an empty list, never the whole school.

 @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
-->
<template>
	<CourseDayPartsWidget
		v-if="list === 'course-day-parts'"
		:filter="filter"
		:pending="pending" />
	<ManageListWidget
		v-else
		:schema="spec.schema"
		:schemaLabel="spec.label"
		:columns="spec.columns"
		:filter="filter"
		:pending="pending"
		:indexRoute="spec.indexRoute"
		:rowRoute="spec.rowRoute"
		:footerLabel="spec.footerLabel"
		:footerRoute="spec.footerRoute"
		:limit="6" />
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import CourseDayPartsWidget from './CourseDayPartsWidget.vue'
import ManageListWidget from './ManageListWidget.vue'
import { ROLL_CALL_PATH, rollCallRoute, sessionsToMarkFilter } from '../../utils/rollCall.js'
import { teacherListSpec } from '../../utils/teacherLists.js'
import { isScopedTeacher, teacherWidgetFilters } from '../../utils/teacherScope.js'
import { scopeListPath, sharedTeacherScope } from '../../utils/teacherScopeRead.js'

export default {
	name: 'TeacherListWidget',

	components: { CourseDayPartsWidget, ManageListWidget },

	props: {
		/**
		 * Which list: `courses`, `assignments`, `sessions` or `cohorts`, or
		 * `course-day-parts` for the attendance per part of the day card.
		 */
		list: {
			type: String,
			required: true,
		},
	},

	data() {
		return {
			// The group teacher's scope; null = school-wide.
			scope: null,
			// A scoped teacher's list asks nothing until the scope is read. It is set
			// here, not in mounted(), because the list below fetches in its created().
			pending: isScopedTeacher(loadState('learniq', 'primaryRole', '')),
		}
	},

	computed: {
		/**
		 * The list's schema, columns and routes, translated.
		 *
		 * @return {object}
		 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
		 */
		spec() {
			if (this.list === 'course-day-parts') {
				return {}
			}
			return teacherListSpec(this.list, {
				translate: (text) => this.t('learniq', text),
				rollCallRoute,
				rollCallPath: ROLL_CALL_PATH,
			})
		},

		/**
		 * The list filter: the teacher's own groups, or none school-wide. The
		 * sessions list shows the lessons that started today or earlier.
		 *
		 * @return {object}
		 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
		 */
		filter() {
			const byList = teacherWidgetFilters(getCurrentUser()?.uid ?? '', this.scope)
			const sessions = this.list === 'sessions' || this.list === 'course-day-parts'
			const own = byList[sessions ? 'sessions' : this.list] ?? {}
			return sessions ? sessionsToMarkFilter(own, new Date()) : own
		},
	},

	mounted() {
		this.loadScope()
	},

	methods: {
		/**
		 * Read the group teacher's scope, shared with the other cards.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
		 */
		async loadScope() {
			if (!this.pending) {
				return
			}
			try {
				this.scope = await sharedTeacherScope(getCurrentUser()?.uid ?? '', async (schema, filter) => {
					const response = await axios.get(generateUrl(scopeListPath(schema, filter)))
					const data = response.data ?? {}
					return data.results ?? (Array.isArray(data) ? data : [])
				})
			} finally {
				this.pending = false
			}
		},
	},
}
</script>
