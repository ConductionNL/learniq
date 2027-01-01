// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The group teacher's scope for one card of the declared teacher dashboard
// (learniq#4154): `scope` (null = school-wide) and `pending`, which starts
// true for a scoped teacher so the card asks nothing before the scope is read.
// Shared by TeacherListWidget and TeacherEngagementTileWidget.

import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { isScopedTeacher } from '../utils/teacherScope.js'
import { scopeListPath, sharedTeacherScope } from '../utils/teacherScopeRead.js'

/**
 * Read the rows of a learniq schema with a filter, for the scope read.
 *
 * @param {string} schema The schema slug.
 * @param {object} filter The filter.
 * @return {Promise<Array<object>>} The rows.
 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
 */
async function listObjects(schema, filter) {
	const response = await axios.get(generateUrl(scopeListPath(schema, filter)))
	const data = response.data ?? {}
	return data.results ?? (Array.isArray(data) ? data : [])
}

export default {
	/**
	 * The scope and whether it is still being read. It is set here, not in
	 * mounted(), because a list below fetches in its own created().
	 *
	 * @return {{scope: (object|null), pending: boolean}} The state.
	 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
	 */
	data() {
		return {
			scope: null,
			pending: isScopedTeacher(loadState('learniq', 'primaryRole', '')),
		}
	},

	/**
	 * Start the scope read.
	 *
	 * @return {void}
	 * @spec openspec/specs/dashboard/spec.md#requirement-the-teacher-dashboard-of-a-group-teacher-lists-only-their-own-groups
	 */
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
				this.scope = await sharedTeacherScope(getCurrentUser()?.uid ?? '', listObjects)
			} finally {
				this.pending = false
			}
		},
	},
}
