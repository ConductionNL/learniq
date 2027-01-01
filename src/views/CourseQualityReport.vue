<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 CourseQualityReport — course-evaluation's one genuine custom-view exception
 (mirrors GroupTrendHeatmap/LeaderboardView's precedent).

 A coordinator/opleidingscommissie view of a course's (optionally a specific
 teacher's) CourseQualityScore trend over time, response rate, and the raw
 free-text answers submitted for it, with a link to draft an
 ImprovementAction pre-filled with the resolved campaignId/courseId. No
 route :param is used (the manifest router only auto-binds :route segments,
 not ?query=, to props — reference_never-line-grep-a-minified-bundle-style
 gotcha verified against CnPageRenderer.resolvedProps at HEAD) — the course
 (and optional teacher) is picked in-page instead, so the page is reachable
 directly from the "Course evaluation" menu with no id required.

 Uses Options API + direct fetch calls (no custom Pinia store modules),
 mirroring GroupTrendHeatmap.vue/BsaRiskDashboard.vue.

 @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
-->
<template>
	<div class="course-quality-report lq-board-page">
		<header class="course-quality-report__header">
			<CnPageHeader :title="t('learniq', 'Course quality report')" />
			<p class="course-quality-report__subtitle">
				{{
					t(
						'learniq',
						'Vakevaluatie results over time, per course and teacher.',
					)
				}}
			</p>
		</header>

		<NcLoadingIcon v-if="loadingCourses" :size="32" />

		<template v-else>
			<div class="course-quality-report__field">
				<label for="cqr-course">{{ t('learniq', 'Course') }}</label>
				<NcSelect
					id="cqr-course"
					v-model="selectedCourseId"
					:options="courseOptions"
					:reduce="(o) => o.id"
					label="label"
					:inputLabel="t('learniq', 'Course')"
					:aria-label-combobox="t('learniq', 'Course')"
					@update:modelValue="onCourseChange" />
			</div>

			<div v-if="selectedCourseId" class="course-quality-report__field">
				<label for="cqr-teacher">{{
					t('learniq', 'Teacher (optional)')
				}}</label>
				<NcSelect
					id="cqr-teacher"
					v-model="selectedTeacherId"
					:options="teacherOptions"
					:reduce="(o) => o.id"
					label="label"
					:inputLabel="t('learniq', 'Teacher')"
					:aria-label-combobox="t('learniq', 'Teacher')"
					@update:modelValue="onTeacherChange" />
			</div>

			<NcLoadingIcon v-if="loadingReport" :size="32" />

			<template v-else-if="selectedCourseId">
				<NcEmptyContent
					v-if="trendRows.length === 0"
					:name="t('learniq', 'No evaluation results yet')"
					:description="
						t(
							'learniq',
							'No CourseQualityScore rows exist yet for this course/teacher — results appear once responses are submitted.',
						)
					" />

				<template v-else>
					<CnDetailCard
						:title="t('learniq', 'Score trend')"
						class="course-quality-report__section">
						<table class="course-quality-report__table">
							<thead>
								<tr>
									<th scope="col">
										{{ t('learniq', 'Period') }}
									</th>
									<th scope="col">
										{{ t('learniq', 'Average score') }}
									</th>
									<th scope="col">
										{{ t('learniq', 'Responses') }}
									</th>
									<th scope="col">
										{{ t('learniq', 'Invitations') }}
									</th>
									<th scope="col">
										{{ t('learniq', 'Response rate') }}
									</th>
								</tr>
							</thead>
							<tbody>
								<tr
									v-for="row in trendRows"
									:key="`${row.academicYear}-${row.period}-${row.teacherId}`">
									<td>{{ row.academicYear }} {{ row.period }}</td>
									<td>
										{{ formatScore(row.averageOverallScore) }}
									</td>
									<td>{{ row.responseCount ?? 0 }}</td>
									<td>{{ row.invitationCount ?? 0 }}</td>
									<td>{{ formatRate(row.responseRate) }}</td>
								</tr>
							</tbody>
						</table>
					</CnDetailCard>

					<CnDetailCard
						:title="t('learniq', 'Free-text answers')"
						class="course-quality-report__section">
						<ul
							v-if="freeTextAnswers.length > 0"
							class="course-quality-report__answers">
							<li
								v-for="(answer, index) in freeTextAnswers"
								:key="index">
								{{ answer }}
							</li>
						</ul>
						<p v-else class="course-quality-report__empty-text">
							{{ t('learniq', 'No free-text answers submitted yet.') }}
						</p>
					</CnDetailCard>

					<NcButton variant="secondary" @click="draftImprovementAction">
						{{ t('learniq', 'Draft improvement action') }}
					</NcButton>

					<div class="course-quality-report__exports">
						<NcButton
							v-for="format in exportFormats"
							:key="format"
							variant="tertiary"
							:disabled="exporting"
							@click="exportReport(format)">
							{{
								t('learniq', 'Download {format}', {
									format: format.toUpperCase(),
								})
							}}
						</NcButton>
					</div>
				</template>
			</template>
		</template>
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import {
	EXPORT_FORMATS,
	exportFilename,
	exportRequest,
	rowsForTeacher,
	teachersOf,
	trendRequest,
	trendRows,
} from '../utils/courseQualityTrend.js'
import { listOrEmpty, readAll } from '../utils/objectListing.js'

export default {
	name: 'CourseQualityReport',

	components: {
		CnDetailCard,
		CnPageHeader,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcSelect,
	},

	data() {
		return {
			loadingCourses: true,
			loadingReport: false,
			exporting: false,
			exportFormats: EXPORT_FORMATS,
			courses: [],
			campaigns: [],
			selectedCourseId: '',
			selectedTeacherId: '',
			scores: [],
			responses: [],
		}
	},

	computed: {
		/**
		 * Course picker options.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		courseOptions() {
			return this.courses.map((c) => ({
				id: c.id ?? c.uuid,
				label: c.name ?? c.title ?? c.id,
			}))
		},

		/**
		 * Teacher picker options, derived from the distinct non-null teacherId
		 * values on the course's trend rows the engine answered — plus an
		 * "All teachers" (course-level, no teacher) option.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		teacherOptions() {
			const ids = teachersOf(this.scores)
			const options = [
				{ id: '', label: this.t('learniq', 'All teachers (course-level)') },
			]
			for (const id of ids) {
				options.push({ id, label: id })
			}
			return options
		},

		/**
		 * The trend rows for the current selection, as the report engine lists
		 * them (oldest academic year first): the chosen teacher's own, or the
		 * course-level rows.
		 *
		 * @return {object[]}
		 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
		 */
		trendRows() {
			return rowsForTeacher(this.scores, this.selectedTeacherId)
		},

		/**
		 * Every non-empty free-text answer from this course's submitted
		 * responses. Anonymous by construction — CourseEvaluationResponse
		 * carries no learner-identifying field to display alongside these.
		 *
		 * @return {string[]}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		freeTextAnswers() {
			const teacherId = this.selectedTeacherId || null
			const answers = []
			for (const response of this.responses) {
				if (teacherId !== null && (response.teacherId ?? null) !== teacherId)
					continue
				for (const answer of response.answers ?? []) {
					if (answer.textValue) answers.push(answer.textValue)
				}
			}
			return answers
		},

		/**
		 * The most recently-closing EvaluationCampaign that scopes the
		 * selected course, used as the campaignId prefill for the
		 * "draft improvement action" link — a best-effort client-side
		 * resolution (courseIds is an array field; no server-side
		 * array-contains filter is assumed), not a guarantee. The reviewer
		 * can always change the campaign in the create form itself.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		latestCampaignForCourse() {
			const matches = this.campaigns
				.filter(
					(c) =>
						Array.isArray(c.courseIds)
						&& c.courseIds.includes(this.selectedCourseId),
				)
				.sort((a, b) =>
					String(b.closesAt ?? '').localeCompare(String(a.closesAt ?? '')),
				)
			return matches[0] ?? null
		},
	},

	created() {
		this.loadCourses()
	},

	methods: {
		/**
		 * Fetch every Course and every EvaluationCampaign (for the
		 * campaignId-prefill resolution), via OpenRegister's existing object
		 * API — no new schema.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		async loadCourses() {
			this.loadingCourses = true
			try {
				await this.readCoursesAndCampaigns()
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error('[CourseQualityReport] loadCourses error', err)
			} finally {
				this.loadingCourses = false
			}
		},

		/**
		 * Read every Course and every EvaluationCampaign; a failed read is an
		 * empty answer.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		async readCoursesAndCampaigns() {
			const [coursesResp, campaignsResp] = await readAll([
				generateUrl(
					'/apps/openregister/api/objects/learniq/Course?_limit=500',
				),
				generateUrl(
					'/apps/openregister/api/objects/learniq/evaluation-campaign?_limit=200',
				),
			])
			const courses = await listOrEmpty(coursesResp)
			const campaigns = await listOrEmpty(campaignsResp)

			this.courses = courses
			this.campaigns = campaigns
		},

		/**
		 * Handle a course selection: reset the teacher filter and (re)load
		 * this course's CourseQualityScore rows and CourseEvaluationResponses.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		async onCourseChange() {
			this.selectedTeacherId = ''
			await this.loadReport()
		},

		/**
		 * Handle a teacher change: the course's rows are already loaded, so the
		 * trend narrows on the screen with no new engine call.
		 *
		 * @return {void}
		 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
		 */
		onTeacherChange() {
			// No-op: trendRows and freeTextAnswers filter by the selection.
		},

		/**
		 * Render the course-quality template through the report engine and
		 * read its trend rows; the reader's rights decide which scores count.
		 *
		 * @return {Promise<object[]>}
		 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
		 */
		async readTrend() {
			const response = await axios.post(
				generateUrl('/apps/openregister/api/reports/generate'),
				trendRequest(this.selectedCourseId),
			)
			return trendRows(response.data)
		},

		/**
		 * Fetch the course's trend from the report engine and its
		 * CourseEvaluationResponse rows.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		async loadReport() {
			if (!this.selectedCourseId) {
				this.scores = []
				this.responses = []
				return
			}

			this.loadingReport = true
			try {
				await this.readCourseReport()
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error('[CourseQualityReport] loadReport error', err)
			} finally {
				this.loadingReport = false
			}
		},

		/**
		 * Read the selected course's trend (engine) and
		 * CourseEvaluationResponse rows; a failed read is an empty answer.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		async readCourseReport() {
			const courseId = encodeURIComponent(this.selectedCourseId)
			const [responsesResp] = await readAll([
				generateUrl(
					`/apps/openregister/api/objects/learniq/course-evaluation-response?courseId=${courseId}&_limit=200`,
				),
			])
			this.responses = await listOrEmpty(responsesResp)
			try {
				this.scores = await this.readTrend()
			} catch (err) {
				// A failed trend still leaves the free-text answers readable.
				// eslint-disable-next-line no-console
				console.error('[CourseQualityReport] trend error', err)
				this.scores = []
			}
		},

		/**
		 * Download the whole course quality report in one of the engine's
		 * writers; the engine applies the reader's rights to the file too.
		 *
		 * @param {string} format One of EXPORT_FORMATS.
		 * @return {Promise<void>}
		 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
		 */
		async exportReport(format) {
			this.exporting = true
			try {
				const response = await axios.post(
					generateUrl('/apps/openregister/api/reports/generate'),
					exportRequest(this.selectedCourseId, format),
					{ responseType: 'blob' },
				)
				const link = document.createElement('a')
				link.href = URL.createObjectURL(response.data)
				link.download = exportFilename(
					response.headers?.['content-disposition'],
					this.selectedCourseId,
					format,
				)
				link.click()
				URL.revokeObjectURL(link.href)
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error('[CourseQualityReport] export error', err)
				showError(this.t('learniq', 'The export could not be made.'))
			} finally {
				this.exporting = false
			}
		},

		/**
		 * Navigate to the ImprovementAction create route, pre-filled with
		 * the selected course and (best-effort resolved) campaign via query
		 * params — CnDetailPage's isCreateMode reads these and filters them
		 * to the schema's own properties (ADR-062).
		 *
		 * @return {void}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		draftImprovementAction() {
			const query = { courseId: this.selectedCourseId }
			const campaign = this.latestCampaignForCourse
			if (campaign) {
				query.campaignId = campaign.id ?? campaign.uuid
			}
			this.$router.push({ name: 'ImprovementActionCreate', query })
		},

		/**
		 * Format an average score to one decimal place, or a dash when null.
		 *
		 * @param {number|null} value Average overall score.
		 * @return {string}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		formatScore(value) {
			return value === null || value === undefined
				? '—'
				: Number(value).toFixed(1)
		},

		/**
		 * Format a response rate as a percentage, or a dash when null.
		 *
		 * @param {number|null} value Response rate (0-1).
		 * @return {string}
		 * @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
		 */
		formatRate(value) {
			return value === null || value === undefined
				? '—'
				: `${Math.round(Number(value) * 100)}%`
		},
	},
}
</script>

<style scoped>
.course-quality-report__subtitle {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin-top: 4px;
}

.course-quality-report__exports {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline, 8px);
	margin-top: calc(var(--default-grid-baseline, 8px) * 2);
}

.course-quality-report__field {
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
	max-width: 400px;
}

.course-quality-report__field label {
	display: block;
	font-weight: 600;
	margin-bottom: 4px;
}

.course-quality-report__table {
	border-collapse: collapse;
	width: 100%;
}

.course-quality-report__table th,
.course-quality-report__table td {
	border: 1px solid var(--color-border);
	padding: calc(var(--default-grid-baseline, 8px) / 2)
		var(--default-grid-baseline, 8px);
	text-align: left;
}

.course-quality-report__answers {
	list-style: disc;
	padding-left: 1.5em;
}

.course-quality-report__answers li {
	margin-bottom: 4px;
}

.course-quality-report__empty-text {
	color: var(--color-text-maxcontrast);
}
</style>
