<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 MyMandatoryTrainingWidget — learner-home widget.
 Shows the current user's mandatory enrolments in lifecycle=pending or active,
 sorted by dueDate. Each row has a "Start" link to the course player and, once
 progressPercent is populated (learning-progress-and-analytics), a progress
 bar — declarative reuse of Enrolment.progressPercent, no new custom view.

 @spec openspec/specs/enrolment/spec.md#scenario-progress-percentage-is-visible-on-the-learners-my-learning-dashboard
-->
<!-- @visual exclude Dashboard card rendered on the role dashboard pages and LearniqLearnerHome (mandatory training); the visual surface is the role dashboard page, which carries the baseline. -->
<template>
	<div class="my-training-widget">
		<div v-if="loading" class="my-training-widget__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<div v-else-if="enrolments.length === 0" class="my-training-widget__empty">
			{{ t('learniq', 'No mandatory training due') }}
		</div>

		<ul v-else class="my-training-widget__list">
			<li
				v-for="enrolment in enrolments"
				:key="enrolment.id || enrolment.uuid"
				class="my-training-widget__item">
				<div class="my-training-widget__item-info">
					<span class="my-training-widget__item-name">
						{{
							enrolment.courseName
							|| enrolment.courseId
							|| t('learniq', 'Course')
						}}
					</span>
					<span
						v-if="enrolment.dueDate"
						class="my-training-widget__item-due">
						{{ t('learniq', 'Due') }}:
						{{ formatDate(enrolment.dueDate) }}
					</span>
					<div
						v-if="
							enrolment.progressPercent !== null
							&& enrolment.progressPercent !== undefined
						"
						class="my-training-widget__progress"
						role="progressbar"
						:aria-valuenow="enrolment.progressPercent"
						aria-valuemin="0"
						aria-valuemax="100"
						:aria-label="
							t('learniq', 'Progress: {percent}%', {
								percent: enrolment.progressPercent,
							})
						">
						<div class="my-training-widget__progress-track">
							<div
								class="my-training-widget__progress-fill"
								:style="{
									width: enrolment.progressPercent + '%',
								}" />
						</div>
						<span class="my-training-widget__progress-label"
							>{{ enrolment.progressPercent }}%</span
						>
					</div>
				</div>
				<router-link
					v-if="enrolment.courseId"
					class="my-training-widget__start-link"
					:to="courseLessonsPath(enrolment)">
					{{ t('learniq', 'Start') }}
				</router-link>
			</li>
		</ul>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon } from '@nextcloud/vue'

/**
 * The rows of a list answer: its results, or the answer itself when it is a list.
 *
 * @param {object|Array|null} body The answer body.
 * @return {Array<object>}
 */
function listedRows(body) {
	const data = body ?? {}
	return data.results ?? (Array.isArray(data) ? data : [])
}

export default {
	name: 'MyMandatoryTrainingWidget',

	components: {
		NcLoadingIcon,
	},

	data() {
		return {
			enrolments: [],
			loading: true,
		}
	},

	created() {
		this.fetchEnrolments()
	},

	methods: {
		/**
		 * Fetch the current user's pending/active mandatory enrolments from OpenRegister.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-29
		 */
		async fetchEnrolments() {
			this.loading = true
			try {
				const user = getCurrentUser()
				if (!user) {
					this.enrolments = []
					return
				}
				this.enrolments = await this.readEnrolments(user)
			} catch {
				this.enrolments = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read the user's open mandatory enrolments.
		 *
		 * @param {object} user The signed-in user.
		 * @return {Promise<Array<object>>}
		 */
		async readEnrolments(user) {
			const response = await axios.get(this.enrolmentsUrl(user))
			return listedRows(response.data)
		},

		/**
		 * The list URL of the user's open mandatory enrolments, soonest due first.
		 *
		 * @param {object} user The signed-in user.
		 * @return {string}
		 */
		enrolmentsUrl(user) {
			const params = new URLSearchParams({
				_limit: '20',
				learnerId: user.uid,
				mandatory: 'true',
				lifecycle__in: 'pending,active',
				_order: 'dueDate',
			})
			return generateUrl(
				'/apps/openregister/api/objects/learniq/Enrolment?'
					+ params.toString(),
			)
		},

		/**
		 * Format an ISO date string as a localised date.
		 *
		 * @param {string} dateStr ISO date string
		 * @return {string}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-29
		 */
		formatDate(dateStr) {
			if (!dateStr) return ''
			try {
				return new Date(dateStr).toLocaleDateString()
			} catch {
				return dateStr
			}
		},

		/**
		 * Router path to the lessons view for the enrolment's course.
		 *
		 * Returned as a route rather than pushed from a click handler so the
		 * control renders as a real <router-link> anchor — focusable, activatable
		 * by keyboard, and openable in a new tab. The previous <a> carried no
		 * href, so it was not in the tab order at all.
		 *
		 * @param {object} enrolment Enrolment object
		 * @return {string} Router path for the course's lessons view.
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-29
		 */
		courseLessonsPath(enrolment) {
			return '/courses/' + enrolment.courseId + '/lessons'
		},
	},
}
</script>

<style scoped>
.my-training-widget {
	display: flex;
	flex-direction: column;
	height: 100%;
	padding: 4px 0;
}

.my-training-widget__loading,
.my-training-widget__empty {
	flex: 1;
	display: flex;
	align-items: center;
	justify-content: center;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.my-training-widget__list {
	flex: 1;
	list-style: none;
	margin: 0;
	padding: 0;
	overflow-y: auto;
}

.my-training-widget__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
}

.my-training-widget__item:last-child {
	border-bottom: none;
}

.my-training-widget__item-info {
	display: flex;
	flex-direction: column;
	gap: 2px;
	flex: 1;
	min-width: 0;
}

.my-training-widget__item-name {
	font-weight: 500;
	font-size: 13px;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.my-training-widget__item-due {
	font-size: 11px;
	color: var(--color-text-maxcontrast);
}

.my-training-widget__progress {
	display: flex;
	align-items: center;
	gap: 6px;
	margin-top: 2px;
}

.my-training-widget__progress-track {
	flex: 1;
	height: 4px;
	border-radius: 2px;
	background-color: var(--color-border);
	overflow: hidden;
}

.my-training-widget__progress-fill {
	height: 100%;
	background-color: var(--color-primary-element, var(--color-primary));
	border-radius: 2px;
}

.my-training-widget__progress-label {
	font-size: 10px;
	color: var(--color-text-maxcontrast);
	min-width: 28px;
	text-align: right;
}

.my-training-widget__start-link {
	font-size: 12px;
	color: var(--color-primary);
	cursor: pointer;
	text-decoration: none;
	white-space: nowrap;
	margin-left: 8px;
	font-weight: 500;
}

.my-training-widget__start-link:hover {
	text-decoration: underline;
}
</style>
