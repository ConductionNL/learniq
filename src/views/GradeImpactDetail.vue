<!--
  GradeImpactDetail.vue
  Custom page component for the GradeImpactDetail manifest page (type: custom).

  Read-only impact view for one published GradeEntry. Shows:
  1. The entry's value, effectiveWeight, pointsContributed.
  2. The current period average (average of published entries in the same period
     for the same learner + curriculumPlan).
  3. The delta to the learner's FinalGrade (fetched from the FinalGrade schema).

  The lifecycle badge shows a distinct "scheduled" state — instead of
  "published" — while `entry.lifecycle === 'published'` but `entry.visibleFrom`
  is still in the future, i.e. the entry has published but its scheduled
  visibility window (grade-visibility-scheduling) has not opened yet.

  Route param: :id (GradeEntry UUID). The one body section of the declared
  dashboard page of the same name (the page draws the header).
  Uses Options API + direct fetch (no custom Pinia store modules).

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
  @spec openspec/changes/archive/2026-07-13-grade-visibility-scheduling/specs/grading/spec.md#scenario-gradeentry-schema-carries-a-scheduled-visibility-window
-->

<template>
	<div class="grade-impact lq-board-page">
		<!-- Loading -->
		<div v-if="loading" class="grade-impact__loading" aria-live="polite">
			<span class="icon-loading" aria-hidden="true" />
			<span>{{ t('learniq', 'Loading grade impact…') }}</span>
		</div>

		<!-- Error -->
		<div v-else-if="error" class="grade-impact__error" role="alert">
			<span class="icon-error" aria-hidden="true" />
			<p>{{ error }}</p>
		</div>

		<!-- Content -->
		<template v-else-if="entry">
			<header class="grade-impact__header">
				<p class="grade-impact__meta">
					{{
						t('learniq', 'Component: {id}', {
							id: entry.componentId || '',
						})
					}}
					<span v-if="entry.period">
						—
						{{
							t('learniq', 'Period: {period}', {
								period: entry.period,
							})
						}}</span
					>
				</p>
				<span
					class="grade-impact__lifecycle-badge"
					:class="`grade-impact__lifecycle-badge--${lifecycleBadgeState}`">
					{{ isScheduled ? t('learniq', 'scheduled') : entry.lifecycle }}
				</span>
				<p v-if="isScheduled" class="grade-impact__meta">
					{{
						t('learniq', 'Visible to the learner from {date}', {
							date: formatDate(entry.visibleFrom),
						})
					}}
				</p>
			</header>

			<!-- Grade value block -->
			<CnDetailCard
				:title="t('learniq', 'This grade')"
				class="grade-impact__section">
				<dl class="grade-impact__dl">
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Value') }}</dt>
						<dd class="grade-impact__value">
							{{ formatValue(entry.value) }}
						</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Effective weight') }}</dt>
						<dd>
							{{
								entry.weight !== null && entry.weight !== undefined
									? entry.weight
									: planComponentWeight
							}}
						</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Points contributed') }}</dt>
						<dd>{{ formatValue(pointsContributed) }}</dd>
					</div>
					<div v-if="entry.grader" class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Grader') }}</dt>
						<dd>{{ entry.grader }}</dd>
					</div>
					<div v-if="entry.gradedAt" class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Graded at') }}</dt>
						<dd>{{ formatDate(entry.gradedAt) }}</dd>
					</div>
					<div v-if="entry.comment" class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Comment') }}</dt>
						<dd>{{ entry.comment }}</dd>
					</div>
				</dl>
			</CnDetailCard>

			<!-- Period average block -->
			<CnDetailCard
				v-if="periodEntries.length > 0"
				:title="
					t('learniq', 'Period {period} average', {
						period: entry.period || '',
					})
				"
				class="grade-impact__section">
				<dl class="grade-impact__dl">
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Published grades in period') }}</dt>
						<dd>{{ periodEntries.length }}</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Period average') }}</dt>
						<dd class="grade-impact__value">
							{{ formatValue(periodAverage) }}
						</dd>
					</div>
				</dl>
			</CnDetailCard>

			<!-- Final grade impact block -->
			<CnDetailCard
				v-if="finalGrade"
				:title="t('learniq', 'Final grade')"
				class="grade-impact__section">
				<dl class="grade-impact__dl">
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Current final grade') }}</dt>
						<dd class="grade-impact__value">
							{{ formatValue(finalGrade.value) }}
						</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Pass status') }}</dt>
						<dd>
							<span
								v-if="finalGrade.passed !== null"
								:class="
									finalGrade.passed
										? 'grade-impact__pass'
										: 'grade-impact__fail'
								">
								{{
									finalGrade.passed
										? t('learniq', 'Passed')
										: t('learniq', 'Not passed')
								}}
							</span>
							<span v-else class="grade-impact__pending">{{
								t('learniq', 'Pending')
							}}</span>
						</dd>
					</div>
					<div
						v-if="finalGrade.lastRecomputedAt"
						class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Last recomputed') }}</dt>
						<dd>{{ formatDate(finalGrade.lastRecomputedAt) }}</dd>
					</div>
				</dl>
			</CnDetailCard>

			<!-- What-if forecast: computed in the browser, never saved -->
			<CnDetailCard
				:title="t('learniq', 'What would one more mark do?')"
				class="grade-impact__section grade-impact__forecast">
				<p class="grade-impact__forecast-hint">
					{{
						t(
							'learniq',
							'Enter a possible next mark and its weight. This is a forecast only; no grade is saved.',
						)
					}}
				</p>
				<div class="grade-impact__forecast-inputs">
					<NcTextField
						v-model="forecastMark"
						:label="t('learniq', 'Possible next mark')"
						type="text"
						inputmode="decimal" />
					<NcTextField
						v-model="forecastWeight"
						:label="t('learniq', 'Weight')"
						type="text"
						inputmode="decimal" />
				</div>
				<dl v-if="forecast" class="grade-impact__dl" aria-live="polite">
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Average now') }}</dt>
						<dd class="grade-impact__value">
							{{ formatValue(forecast.current) }}
						</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Average it would become') }}</dt>
						<dd class="grade-impact__value">
							{{ formatValue(forecast.average) }}
						</dd>
					</div>
					<div class="grade-impact__dl-row">
						<dt>{{ t('learniq', 'Pass status') }}</dt>
						<dd>
							<span
								:class="
									forecast.passes
										? 'grade-impact__pass'
										: 'grade-impact__fail'
								">
								{{
									forecast.passes
										? t('learniq', 'Would pass')
										: t('learniq', 'Would not pass')
								}}
							</span>
						</dd>
					</div>
				</dl>
			</CnDetailCard>
		</template>
	</div>
</template>

<script>
import { CnDetailCard } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcTextField } from '@nextcloud/vue'
import { forecastAverage } from '../utils/gradeForecast.js'
import { readObject, readRequiredObject } from '../utils/registerRequests.js'

export default {
	name: 'GradeImpactDetail',
	components: { CnDetailCard, NcTextField },

	props: {
		/**
		 * GradeEntry UUID injected by vue-router from :id param.
		 */
		id: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			/** @type {object|null} */
			entry: null,
			/** @type {object|null} */
			plan: null,
			/** @type {Array<object>} */
			periodEntries: [],
			/** @type {object|null} */
			finalGrade: null,
			loading: false,
			error: null,
			/** Possible next mark typed by the learner (forecast only). */
			forecastMark: '',
			/** Weight of that possible mark (forecast only). */
			forecastWeight: '1',
		}
	},

	computed: {
		/**
		 * The GradeEntry UUID: the prop when the page passes it, else the
		 * route's :id param (the page mounts this as a dashboard body section).
		 *
		 * @return {string}
		 * @spec openspec/changes/declarative-pages-g1-1-grade-impact-detail/specs/grading/spec.md#requirement-the-grade-impact-page-is-manifest-config
		 */
		entryId() {
			return this.id || this.$route?.params?.id || ''
		},

		/**
		 * The average with the possible next mark, and whether it would pass.
		 * Computed in the browser from the published grades on the page; never saved.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/grading/spec.md#scenario-a-learner-tries-a-possible-next-mark
		 */
		forecast() {
			return forecastAverage({
				entries: this.periodEntries,
				plan: this.plan,
				mark: this.forecastMark,
				weight: this.forecastWeight,
			})
		},

		/**
		 * True when this entry has published but its scheduled visibility window
		 * (visibleFrom) has not opened yet — the learner-facing notification has
		 * not fired.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-07-13-grade-visibility-scheduling/specs/grading/spec.md#scenario-gradeentry-schema-carries-a-scheduled-visibility-window
		 */
		isScheduled() {
			if (
				!this.entry
				|| this.entry.lifecycle !== 'published'
				|| !this.entry.visibleFrom
			) {
				return false
			}

			const visibleFrom = new Date(this.entry.visibleFrom)
			return (
				!Number.isNaN(visibleFrom.getTime())
				&& visibleFrom.getTime() > Date.now()
			)
		},

		/**
		 * The CSS modifier / display state for the lifecycle badge — 'scheduled'
		 * overrides 'published' while the visibility window is still in the future.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-07-13-grade-visibility-scheduling/specs/grading/spec.md#scenario-gradeentry-schema-carries-a-scheduled-visibility-window
		 */
		lifecycleBadgeState() {
			if (this.isScheduled) {
				return 'scheduled'
			}

			return this.entry?.lifecycle
		},

		/**
		 * The weight of the plan component matching this entry's componentId.
		 *
		 * @return {number}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		planComponentWeight() {
			if (!this.plan || !this.entry) {
				return 1
			}

			const component = (this.plan.components ?? []).find(
				(c) => c.componentId === this.entry.componentId,
			)
			return component?.weight ?? 1
		},

		/**
		 * Effective weight: per-entry override or plan component default.
		 *
		 * @return {number}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		effectiveWeight() {
			if (this.entry?.weight !== null && this.entry?.weight !== undefined) {
				return Number(this.entry.weight)
			}

			return this.planComponentWeight
		},

		/**
		 * Points contributed by this entry to the weighted sum.
		 *
		 * @return {number|null}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		pointsContributed() {
			if (
				!this.entry
				|| this.entry.value === null
				|| this.entry.value === undefined
			) {
				return null
			}

			return Number(this.entry.value) * this.effectiveWeight
		},

		/**
		 * Weighted average of published entries in the same period.
		 *
		 * @return {number|null}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		periodAverage() {
			if (this.periodEntries.length === 0) {
				return null
			}

			let weightedSum = 0
			let totalWeight = 0
			for (const e of this.periodEntries) {
				const w =
					e.weight !== null && e.weight !== undefined
						? Number(e.weight)
						: 1
				weightedSum += Number(e.value) * w
				totalWeight += w
			}

			return totalWeight > 0
				? Math.round((weightedSum / totalWeight) * 100) / 100
				: null
		},
	},

	watch: {
		entryId: {
			immediate: true,
			/**
			 * React to the GradeEntry id changing by loading all data.
			 *
			 * @param {string} newId New GradeEntry UUID
			 * @return {void}
			 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
			 */
			handler(newId) {
				if (newId) {
					this.loadData(newId)
				}
			},
		},
	},

	methods: {
		/**
		 * Load the GradeEntry, then related plan, period entries, and FinalGrade.
		 *
		 * @param {string} entryId GradeEntry UUID.
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async loadData(entryId) {
			this.loading = true
			this.error = null

			try {
				await this.loadEntry(entryId)
				if (this.entry) {
					await Promise.all([
						this.loadPlan(this.entry.curriculumPlanId),
						this.loadPeriodEntries(),
						this.loadFinalGrade(),
					])
				}
			} catch (err) {
				this.error = this.t(
					'learniq',
					'Failed to load grade impact. Please try again.',
				)
				// eslint-disable-next-line no-console
				console.error('[GradeImpactDetail] loadData error', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Fetch the GradeEntry from OR.
		 *
		 * @param {string} entryId GradeEntry UUID.
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async loadEntry(entryId) {
			this.entry = await readRequiredObject(
				generateUrl(
					`/apps/openregister/api/objects/learniq/grade-entry/${entryId}`,
				),
				'GradeEntry fetch failed',
			)
		},

		/**
		 * Fetch the CurriculumPlan from OR.
		 *
		 * @param {string} planId CurriculumPlan UUID.
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async loadPlan(planId) {
			if (!planId) {
				return
			}

			const read = await readObject(
				generateUrl(
					`/apps/openregister/api/objects/learniq/curriculum-plan/${planId}`,
				),
			)
			if (read.ok) {
				this.plan = read.object ?? null
			}
		},

		/**
		 * Fetch other published GradeEntries in the same period for this learner + plan.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async loadPeriodEntries() {
			if (!this.entry) {
				return
			}

			const { learnerId, curriculumPlanId, period } = this.entry
			if (!learnerId || !curriculumPlanId || !period) {
				return
			}

			const url = generateUrl(
				`/apps/openregister/api/objects/learniq/grade-entry?learnerId=${encodeURIComponent(learnerId)}&curriculumPlanId=${encodeURIComponent(curriculumPlanId)}&period=${encodeURIComponent(period)}&lifecycle=published&_limit=100`,
			)
			const rows = await this.fetchRows(url)
			if (rows !== null) {
				this.periodEntries = rows
			}
		},

		/**
		 * Fetch the FinalGrade for this learner + curriculumPlan.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async loadFinalGrade() {
			if (!this.entry) {
				return
			}

			const { learnerId, curriculumPlanId } = this.entry
			if (!learnerId || !curriculumPlanId) {
				return
			}

			const url = generateUrl(
				`/apps/openregister/api/objects/learniq/final-grade?learnerId=${encodeURIComponent(learnerId)}&curriculumPlanId=${encodeURIComponent(curriculumPlanId)}&_limit=1`,
			)
			const rows = await this.fetchRows(url)
			if (rows !== null) {
				this.finalGrade = rows[0] ?? null
			}
		},

		/**
		 * The rows of a list answer (its `results`, else its `objects`), or
		 * null when the read is refused.
		 *
		 * @param {string} url The list's URL.
		 * @return {Promise<Array<object>|null>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		async fetchRows(url) {
			const resp = await fetch(url, {
				headers: { 'OCS-APIREQUEST': 'true', Accept: 'application/json' },
			})
			if (!resp.ok) {
				return null
			}
			const json = await resp.json()
			return json.results ?? json.objects ?? []
		},

		/**
		 * Format a numeric grade value to 2dp.
		 *
		 * @param {number|null} value Grade value.
		 * @return {string}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		formatValue(value) {
			if (value === null || value === undefined) {
				return '—'
			}

			return Number(value).toFixed(2)
		},

		/**
		 * Format an ISO-8601 datetime for display.
		 *
		 * @param {string} isoString ISO-8601 datetime string.
		 * @return {string}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-30
		 */
		formatDate(isoString) {
			if (!isoString) {
				return '—'
			}

			try {
				return new Date(isoString).toLocaleString()
			} catch {
				return isoString
			}
		},
	},
}
</script>

<style scoped>
.grade-impact__loading,
.grade-impact__error {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
}

.grade-impact__meta {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin-top: 4px;
}

.grade-impact__lifecycle-badge {
	display: inline-block;
	margin-top: 4px;
	padding: 2px 8px;
	border-radius: 3px;
	font-size: 0.8em;
	font-weight: 500;
	text-transform: capitalize;
	background: var(--color-background-dark);
}

.grade-impact__lifecycle-badge--concept {
	background: var(--color-warning);
	color: var(--color-warning-text);
}

.grade-impact__lifecycle-badge--published {
	background: var(--color-success);
	color: var(--color-success-text);
}

.grade-impact__lifecycle-badge--revised {
	background: var(--color-primary);
	color: var(--color-primary-text);
}

.grade-impact__lifecycle-badge--scheduled {
	background: var(--color-warning);
	color: var(--color-warning-text);
}

.grade-impact__dl {
	margin: 0;
}

.grade-impact__dl-row {
	display: flex;
	padding: 4px 0;
	border-bottom: 1px solid var(--color-border-light);
	gap: calc(var(--default-grid-baseline, 8px) * 2);
}

.grade-impact__dl-row:last-child {
	border-bottom: none;
}

.grade-impact__dl-row dt {
	flex: 0 0 180px;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.grade-impact__dl-row dd {
	margin: 0;
	font-size: 0.9em;
}

.grade-impact__value {
	font-weight: bold;
	font-size: 1.1em !important;
}

.grade-impact__forecast-hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 8px;
}

.grade-impact__forecast-inputs {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	margin-bottom: 8px;
}

.grade-impact__pass {
	color: var(--color-success-text);
	font-weight: 500;
}

.grade-impact__fail {
	color: var(--color-error-text);
	font-weight: 500;
}

.grade-impact__pending {
	color: var(--color-text-maxcontrast);
}
</style>
