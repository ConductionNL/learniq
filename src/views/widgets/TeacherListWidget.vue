<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 TeacherListWidget — one list of the teacher dashboard as a registered card
 (learniq#4154), so the teacher page can be declared instead of mounted from
 the teacher dashboard page. `list` names which list: courses, assignments, sessions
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
import CourseDayPartsWidget from './CourseDayPartsWidget.vue'
import ManageListWidget from './ManageListWidget.vue'
import teacherScopeCard from '../../mixins/teacherScopeCard.js'
import { ROLL_CALL_PATH, rollCallRoute } from '../../utils/rollCall.js'
import { teacherListFilter, teacherListSpec } from '../../utils/teacherLists.js'

export default {
	name: 'TeacherListWidget',

	components: { CourseDayPartsWidget, ManageListWidget },

	mixins: [teacherScopeCard],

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
		 * The list filter: the teacher's own groups, or none school-wide.
		 *
		 * @return {object}
		 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
		 */
		filter() {
			return teacherListFilter({ list: this.list, userId: getCurrentUser()?.uid ?? '', scope: this.scope, now: new Date() })
		},
	},
}
</script>
