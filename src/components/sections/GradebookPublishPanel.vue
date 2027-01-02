<template>
	<CnDetailCard
		v-if="columns.length > 0"
		:title="t('learniq', 'Publish marks')"
		class="cohort-gradebook__publish">
		<label for="cohort-gradebook-scope">{{
			t('learniq', 'Column')
		}}</label>
		<select
			id="cohort-gradebook-scope"
			v-model="scope"
			:disabled="publishing">
			<option
				v-for="column in columns"
				:key="column.key"
				:value="column.key">
				{{ column.label }}
			</option>
			<option :value="allComponents">
				{{ t('learniq', 'All columns') }}
			</option>
		</select>

		<p v-if="summary.count === 0" class="cohort-gradebook__muted">
			{{ t('learniq', 'No marks in this column yet.') }}
		</p>
		<template v-else>
			<dl class="cohort-gradebook__stats">
				<div>
					<dt>{{ t('learniq', 'Marks') }}</dt>
					<dd>{{ summary.count }}</dd>
				</div>
				<div>
					<dt>{{ t('learniq', 'Average') }}</dt>
					<dd>{{ summary.average }}</dd>
				</div>
				<div>
					<dt>{{ t('learniq', 'Lowest') }}</dt>
					<dd>{{ summary.lowest }}</dd>
				</div>
				<div>
					<dt>{{ t('learniq', 'Highest') }}</dt>
					<dd>{{ summary.highest }}</dd>
				</div>
				<div v-if="summary.passing !== null">
					<dt>{{ t('learniq', 'Passing') }}</dt>
					<dd>{{ summary.passing }}</dd>
				</div>
			</dl>
			<ul
				class="cohort-gradebook__histogram"
				:aria-label="t('learniq', 'Spread of the marks')">
				<li
					v-for="band in summary.bands"
					:key="band.from"
					class="cohort-gradebook__band">
					<span class="cohort-gradebook__band-label">{{
						bandLabel(band)
					}}</span>
					<span
						class="cohort-gradebook__band-bar"
						:style="{ inlineSize: barWidth(band) }"
						aria-hidden="true" />
					<span class="cohort-gradebook__band-count">{{
						band.count
					}}</span>
				</li>
			</ul>
		</template>

		<p v-if="toPublish.length === 0" class="cohort-gradebook__muted">
			{{
				t(
					'learniq',
					'Nothing to publish: every mark here is published.',
				)
			}}
		</p>
		<NcButton
			v-else-if="!confirming"
			variant="primary"
			:disabled="publishing"
			@click="confirming = true">
			{{
				n(
					'learniq',
					'Publish %n mark',
					'Publish %n marks',
					toPublish.length,
				)
			}}
		</NcButton>
		<div
			v-else
			class="cohort-gradebook__confirm"
			role="group"
			aria-labelledby="cohort-gradebook-confirm-text">
			<p id="cohort-gradebook-confirm-text">
				{{
					n(
						'learniq',
						'Publish %n mark? Pupils and parents are notified according to their own settings.',
						'Publish %n marks? Pupils and parents are notified according to their own settings.',
						toPublish.length,
					)
				}}
			</p>
			<NcButton variant="primary" @click="publishAll">
				{{ t('learniq', 'Yes, publish') }}
			</NcButton>
			<NcButton variant="tertiary" @click="confirming = false">
				{{ t('learniq', 'Cancel') }}
			</NcButton>
		</div>

		<p v-if="publishing" aria-live="polite">
			{{
				t('learniq', 'Publishing {done} of {total}', {
					done: progress.done,
					total: progress.total,
				})
			}}
		</p>
		<NcNoteCard
			v-if="report"
			:type="report.refused.length > 0 ? 'warning' : 'success'">
			<p>
				{{
					n(
						'learniq',
						'%n mark published.',
						'%n marks published.',
						report.published,
					)
				}}
			</p>
			<template v-if="report.refused.length > 0">
				<p>{{ t('learniq', 'Not published:') }}</p>
				<ul>
					<li v-for="item in report.refused" :key="item.learnerId">
						{{ learnerName(item.learnerId) }}: {{ item.reason }}
					</li>
				</ul>
			</template>
		</NcNoteCard>
	</CnDetailCard>
</template>

<script>
import { CnDetailCard } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import {
	listRows,
	objectId,
	objectsUrl,
	oneObject,
	transitionUrl,
} from '../../utils/customPages.js'
import {
	ALL_COMPONENTS,
	distribution,
	publishable,
	publishReport,
	scopeEntries,
} from '../../utils/gradebookPublish.js'
import { fetchNamesByUser } from '../../utils/learnerName.js'

/**
 * The batch publish panel of the cohort gradebook: pick a column, preview how
 * its concept marks are spread, confirm and publish them. Mounted below the
 * declared gradebook page, which names the cohort and plan in its route.
 *
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */
export default {
	name: 'GradebookPublishPanel',

	components: { CnDetailCard, NcButton, NcNoteCard },

	data() {
		return {
			plan: {},
			entries: [],
			names: {},
			scale: null,
			scope: ALL_COMPONENTS,
			allComponents: ALL_COMPONENTS,
			confirming: false,
			publishing: false,
			progress: { done: 0, total: 0 },
			report: null,
		}
	},

	computed: {
		/**
		 * @return {Array<{key: string, label: string}>} One column per plan component.
		 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
		 */
		columns() {
			return (this.plan.components ?? []).map((c) => ({
				key: c.componentId,
				label: c.label || c.componentId,
			}))
		},

		/**
		 * @return {object[]} The live entries of the chosen column, or of all.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		scoped() {
			return scopeEntries(this.entries, this.scope)
		},

		/**
		 * @return {object} How the marks in scope are spread.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		summary() {
			return distribution(this.scoped, this.scale)
		},

		/**
		 * @return {object[]} The concept marks a publish would send.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		toPublish() {
			return publishable(this.scoped)
		},
	},

	watch: {
		/**
		 * A new scope starts without a pending confirmation or an old report.
		 *
		 * @return {void}
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		scope() {
			this.confirming = false
			this.report = null
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Load the plan, its grade entries, the scale and learner names.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
		 */
		async load() {
			const { cohortId, planId } = this.$route.params
			try {
				this.plan = oneObject(
					(await axios.get(generateUrl(objectsUrl('curriculum-plan', planId)))).data,
				)
				this.entries = listRows(
					(
						await axios.get(generateUrl(objectsUrl('grade-entry')), {
							params: { curriculumPlanId: planId, cohortId, _limit: 2000 },
						})
					).data,
				)
				this.scope = this.columns[0]?.key ?? ALL_COMPONENTS
				await Promise.all([this.loadNames(), this.loadScale()])
			} catch {
				this.entries = []
			}
		},

		/**
		 * @return {Promise<void>}
		 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
		 */
		async loadNames() {
			try {
				this.names = await fetchNamesByUser({
					get: (url, config) => axios.get(url, config),
					urlFor: generateUrl,
				})
			} catch {
				this.names = {}
			}
		},

		/**
		 * The plan's GradeScale, for the pass threshold and the histogram range.
		 * Best effort: without it the preview skips the passing count.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		async loadScale() {
			if (!this.plan.gradeScaleId) return
			try {
				this.scale = oneObject(
					(
						await axios.get(
							generateUrl(
								objectsUrl('grade-scale', this.plan.gradeScaleId),
							),
						)
					).data,
				)
			} catch {
				this.scale = null
			}
		},

		/**
		 * @param {string} learnerId Nextcloud user id.
		 * @return {string} The display name.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		learnerName(learnerId) {
			return this.names[learnerId] || learnerId
		},

		/**
		 * @param {{from: number, to: number}} band A histogram band.
		 * @return {string} "6 to 7", or one value for a single-point band.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		bandLabel(band) {
			const round = (v) => Math.round(v * 10) / 10
			if (band.from === band.to) return String(round(band.from))
			return this.t('learniq', '{from} to {to}', {
				from: round(band.from),
				to: round(band.to),
			})
		},

		/**
		 * @param {{count: number}} band A histogram band.
		 * @return {string} The bar length relative to the fullest band.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		barWidth(band) {
			const top = Math.max(1, ...this.summary.bands.map((b) => b.count))
			return `${Math.round((band.count / top) * 100)}%`
		},

		/**
		 * Publish every concept mark in scope, one after another, and report.
		 * A refused entry never stops the rest.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		async publishAll() {
			const batch = [...this.toPublish]
			this.confirming = false
			this.publishing = true
			this.report = null
			this.progress = { done: 0, total: batch.length }
			const outcomes = []
			for (const entry of batch) {
				try {
					await axios.post(generateUrl(transitionUrl(objectId(entry))), {
						action: 'publish',
					})
					entry.lifecycle = 'published'
					outcomes.push({ entry, ok: true })
				} catch (e) {
					outcomes.push({
						entry,
						ok: false,
						reason: this.refusalReason(e),
					})
				}
				this.progress.done++
			}
			this.entries = [...this.entries]
			this.report = publishReport(outcomes)
			this.publishing = false
		},

		/**
		 * @param {object} error The axios error of a refused transition.
		 * @return {string} The server's reason, or a plain fallback.
		 * @spec openspec/specs/grading/spec.md#requirement-a-teacher-previews-and-batch-publishes-a-cohorts-concept-grades
		 */
		refusalReason(error) {
			const data = error?.response?.data ?? {}
			for (const candidate of [
				data.message,
				data.error,
				data.errors?.message,
			]) {
				if (typeof candidate === 'string' && candidate !== '')
					return candidate
			}
			return this.t('learniq', 'The server refused this mark.')
		},
	},
}
</script>

<style scoped>
.cohort-gradebook__publish select {
	display: block;
	margin-block: calc(var(--default-grid-baseline, 4px) * 1)
		calc(var(--default-grid-baseline, 4px) * 3);
}

.cohort-gradebook__muted {
	color: var(--color-text-maxcontrast);
}

.cohort-gradebook__stats {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline, 4px) * 6);
	margin-block-end: calc(var(--default-grid-baseline, 4px) * 3);
}

.cohort-gradebook__stats dt {
	color: var(--color-text-maxcontrast);
}

.cohort-gradebook__stats dd {
	margin: 0;
	font-weight: bold;
}

.cohort-gradebook__histogram {
	list-style: none;
	margin: 0 0 calc(var(--default-grid-baseline, 4px) * 4);
	padding: 0;
}

.cohort-gradebook__band {
	display: grid;
	grid-template-columns: 6rem 1fr 3rem;
	align-items: center;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
}

.cohort-gradebook__band-bar {
	display: block;
	block-size: calc(var(--default-grid-baseline, 4px) * 3);
	background-color: var(--color-primary-element);
	border-radius: var(--border-radius);
}

.cohort-gradebook__confirm {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
}

.cohort-gradebook__confirm p {
	flex-basis: 100%;
}
</style>
