<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
 ContactHoursCohortsWidget: the part of the contact hours report no library
 widget draws (learniq#4622). Per group a table of courses with owed, given
 and the difference, shortfalls marked, and an expandable list of learners
 with the hours attended against the hours given. It reads the endpoint the
 page declares in `content.endpointSource`, with the dashboard's date range
 as `@range.from` / `@range.to`, and keeps the optional group filter of the
 old view.
 @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md
-->
<template>
	<div class="contact-hours" data-testid="contact-hours-cohorts">
		<form class="contact-hours__filters" @submit.prevent="applyGroup">
			<label>
				{{ t('learniq', 'Group (optional)') }}
				<input
					v-model="groupInput"
					type="text"
					:placeholder="t('learniq', 'All groups')" />
			</label>
			<NcButton type="submit" :disabled="loading">
				{{ t('learniq', 'Show') }}
			</NcButton>
		</form>
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<p v-if="loading">
			{{ t('learniq', 'Loading…') }}
		</p>
		<section
			v-for="cohort in cohorts"
			:key="cohort.cohortId"
			class="contact-hours__cohort"
			data-testid="contact-hours-cohort">
			<h3>{{ cohort.cohortName }}</h3>
			<p v-if="!cohort.hasHourPlan" class="contact-hours__note">
				{{
					t(
						'learniq',
						'This group has no active hour plan, so owed hours are missing.',
					)
				}}
			</p>
			<table class="contact-hours__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('learniq', 'Course') }}
						</th>
						<th scope="col">
							{{ t('learniq', 'Owed') }}
						</th>
						<th scope="col">
							{{ t('learniq', 'Given') }}
						</th>
						<th scope="col">
							{{ t('learniq', 'Difference') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="course in cohort.courses"
						:key="course.courseId"
						:class="{ 'contact-hours__short': course.short }">
						<td>{{ course.courseName }}</td>
						<td>{{ hours(course.owed) }}</td>
						<td>{{ hours(course.given) }}</td>
						<td>
							{{ hours(course.difference) }}
							<strong v-if="course.short">{{
								t('learniq', 'short')
							}}</strong>
						</td>
					</tr>
					<tr class="contact-hours__total">
						<th scope="row">
							{{ t('learniq', 'Total') }}
						</th>
						<td>{{ hours(cohort.totals.owed) }}</td>
						<td>{{ hours(cohort.totals.given) }}</td>
						<td />
					</tr>
				</tbody>
			</table>
			<NcButton @click="toggle(cohort.cohortId)">
				{{
					open[cohort.cohortId]
						? t('learniq', 'Hide learners')
						: t('learniq', 'Show learners')
				}}
			</NcButton>
			<table
				v-if="open[cohort.cohortId]"
				class="contact-hours__table"
				data-testid="contact-hours-learners">
				<thead>
					<tr>
						<th scope="col">
							{{ t('learniq', 'Learner') }}
						</th>
						<th scope="col">
							{{ t('learniq', 'Course') }}
						</th>
						<th scope="col">
							{{ t('learniq', 'Attended of given') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<template v-for="learner in cohort.learners">
						<tr
							v-for="course in learner.courses"
							:key="learner.learnerId + course.courseId"
							:class="{ 'contact-hours__short': course.below }">
							<td>{{ learner.learnerId }}</td>
							<td>{{ courseName(cohort, course.courseId) }}</td>
							<td>
								{{
									n(
										'learniq',
										'{attended} of {given} hour',
										'{attended} of {given} hours',
										Number(course.given ?? 0),
										{
											attended: hours(course.attended),
											given: hours(course.given),
										},
									)
								}}
								<strong v-if="course.below">{{
									t('learniq', 'below the margin')
								}}</strong>
							</td>
						</tr>
					</template>
				</tbody>
			</table>
		</section>
	</div>
</template>

<script>
import { useEndpointSource } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import { inject, ref, watch } from 'vue'
import { courseName, dayOf } from '../../services/contactHoursCsv.js'
import { rememberContactHours } from '../../services/contactHoursExport.js'

export default {
	name: 'ContactHoursCohortsWidget',
	components: { NcButton, NcNoteCard },
	props: {
		/**
		 * The widget content from the manifest: `endpointSource` with the report
		 * url and its `@range` params.
		 */
		content: { type: Object, default: () => ({}) },
	},

	setup(props) {
		const rangeRaw = inject('cnDashboardDateRange', ref(null))
		const group = ref('')
		const unwrap = (v) =>
			v && typeof v === 'object' && 'value' in v ? v.value : v
		const window = () => {
			const range = unwrap(rangeRaw) || {}
			return { from: dayOf(range.from), to: dayOf(range.to) }
		}
		// The endpoint reads Y-m-d days; no request until the range has both.
		const source = () => {
			const declared = props.content?.endpointSource
			const { from, to } = window()
			if (!declared || !from || !to) return null
			const params = { ...(declared.params || {}), from, to }
			if (group.value) params.cohortId = group.value
			return { ...declared, params }
		}
		const { data, loading, error } = useEndpointSource(source, {})
		// The page's Export CSV header action downloads what this widget shows.
		watch(
			data,
			(report) => rememberContactHours(report, unwrap(rangeRaw) || {}),
			{ immediate: true },
		)
		return { data, loading, error, group }
	},

	data() {
		return { groupInput: '', open: {} }
	},

	computed: {
		/** @return {Array<object>} The groups of the report. */
		cohorts() {
			return this.data?.cohorts || []
		},
	},

	methods: {
		t,
		n,
		courseName,
		/** Read the report again for the typed group, or for all groups. */
		applyGroup() {
			this.group = this.groupInput.trim()
		},

		/**
		 * Show or hide a group's learners.
		 *
		 * @param {string} cohortId The group.
		 */
		toggle(cohortId) {
			this.open = { ...this.open, [cohortId]: !this.open[cohortId] }
		},

		/**
		 * Hours with one decimal, or a dash when missing.
		 *
		 * @param {number|null} value Hours.
		 * @return {string}
		 */
		hours(value) {
			if (value === null || value === undefined) return '–'
			return Number(value).toLocaleString(undefined, {
				maximumFractionDigits: 1,
			})
		},
	},
}
</script>

<style scoped>
.contact-hours__filters {
	display: flex;
	flex-wrap: wrap;
	align-items: end;
	gap: 12px;
}

.contact-hours__filters label {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.contact-hours__table {
	width: 100%;
	border-collapse: collapse;
	margin-block: 8px;
}

.contact-hours__table th,
.contact-hours__table td {
	padding: 4px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.contact-hours__short {
	background: var(--color-error-hover);
}

.contact-hours__note {
	color: var(--color-text-maxcontrast);
}
</style>
