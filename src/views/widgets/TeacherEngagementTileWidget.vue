<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 TeacherEngagementTileWidget — one engagement tile of the teacher dashboard
 as a registered card (learniq#4154): `tile` is `score` (the average
 engagement score) or `flags` (open engagement flags). It draws the library's
 CnStatWidget; a group teacher's tile counts only the pupils of their own
 groups, read once per page through sharedTeacherScope().

 @spec openspec/changes/teacher-dashboard-engagement-tiles/specs/dashboard/spec.md#requirement-the-engagement-tiles-of-a-group-teacher-count-only-their-own-groups
-->
<template>
	<CnStatWidget :content="content" />
</template>

<script>
import { CnStatWidget } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { teacherEngagementContent } from '../../utils/teacherLists.js'
import { isScopedTeacher, teacherTileSource } from '../../utils/teacherScope.js'
import { scopeListPath, sharedTeacherScope } from '../../utils/teacherScopeRead.js'

export default {
	name: 'TeacherEngagementTileWidget',

	components: { CnStatWidget },

	// The page's cell attributes (such as its content) must not reach CnStatWidget.
	inheritAttrs: false,

	props: {
		/**
		 * Which tile: `score` or `flags`.
		 */
		tile: {
			type: String,
			required: true,
		},
	},

	data() {
		const scoped = isScopedTeacher(loadState('learniq', 'primaryRole', ''))
		return {
			// The group teacher's scope; null = school-wide.
			scope: null,
			// A scoped teacher's tile asks nothing until the scope is read.
			pending: scoped,
		}
	},

	computed: {
		/**
		 * The tile's stat content, narrowed to the reader's scope.
		 *
		 * @return {object}
		 * @spec openspec/changes/teacher-dashboard-engagement-tiles/specs/dashboard/spec.md#requirement-the-engagement-tiles-of-a-group-teacher-count-only-their-own-groups
		 */
		content() {
			return teacherEngagementContent(this.tile, {
				translate: (text) => this.t('learniq', text),
				sourceFor: (source) => teacherTileSource(source, this.scope, this.pending),
			})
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
		 * @spec openspec/changes/teacher-dashboard-engagement-tiles/specs/dashboard/spec.md#requirement-the-engagement-tiles-of-a-group-teacher-count-only-their-own-groups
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
