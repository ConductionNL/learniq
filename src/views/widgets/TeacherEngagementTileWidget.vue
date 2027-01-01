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
import teacherScopeCard from '../../mixins/teacherScopeCard.js'
import { teacherEngagementContent } from '../../utils/teacherLists.js'
import { teacherTileSource } from '../../utils/teacherScope.js'

export default {
	name: 'TeacherEngagementTileWidget',

	components: { CnStatWidget },

	mixins: [teacherScopeCard],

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

}
</script>
