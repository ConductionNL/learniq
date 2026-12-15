<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 RolloverWizard: the school-year rollover mapping editor (school-year-rollover).

 A custom view (the "custom view only where a manifest page can't render it"
 exception): proposes a default per-cohort mapping by year increment, lets
 the admin adjust per cohort, runs the side-effect-free preview (the mandatory
 dry-run gate), and, once previewed and not blocked, asks and then starts
 execution with the plan's `execute` transition (the RolloverExecutionHandler
 then runs the chunked, idempotent rollover server-side).

 Storage/lifecycle/audit/notifications are OpenRegister's; this view only edits
 the plan's mappings and drives proposal/preview/execute through the
 Learniq rollover API + OR object API.

 @spec openspec/specs/school-year-rollover/spec.md#requirement-preview-must-be-side-effect-free-and-produce-a-complete-dry-run-report
-->
<template>
	<div class="rollover-wizard lq-board-page">
		<CnPageHeader :title="t('learniq', 'School-year rollover')" />

		<CnDetailCard :title="t('learniq', 'School years')">
			<div class="rollover-wizard__years">
				<label for="rollover-from">{{
					t('learniq', 'From academic year')
				}}</label>
				<input
					id="rollover-from"
					v-model="fromAcademicYear"
					type="text"
					placeholder="2025/2026" />
				<label for="rollover-to">{{
					t('learniq', 'To academic year')
				}}</label>
				<input
					id="rollover-to"
					v-model="toAcademicYear"
					type="text"
					placeholder="2026/2027" />
				<NcButton
					variant="secondary"
					:disabled="!fromAcademicYear"
					@click="propose">
					{{ t('learniq', 'Propose mapping') }}
				</NcButton>
			</div>
		</CnDetailCard>

		<NcNoteCard
			v-if="result"
			:type="result.status === 'failed' ? 'error' : 'success'"
			:role="result.status === 'failed' ? 'alert' : 'status'"
			data-testid="rollover-result">
			{{ result.message }}
		</NcNoteCard>

		<NcLoadingIcon v-if="loading" :size="32" />

		<CnDetailCard
			v-else-if="mappings.length > 0"
			:title="t('learniq', 'Mapping per cohort')">
			<table class="rollover-wizard__table">
				<thead>
					<tr>
						<th scope="col">{{ t('learniq', 'From cohort') }}</th>
						<th scope="col">{{ t('learniq', 'Action') }}</th>
						<th scope="col">{{ t('learniq', 'To cohort') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(m, i) in mappings"
						:key="m.fromCohortId || i"
						:class="{ 'rollover-wizard__row--blocked': !m.action }">
						<td>{{ cohortName(m.fromCohortId) }}</td>
						<td>
							<NcSelect
								:modelValue="actionOption(m.action)"
								:options="actionOptions"
								:inputLabel="t('learniq', 'Action')"
								label="label"
								@update:modelValue="
									m.action = $event ? $event.id : null
								" />
						</td>
						<td>
							<input
								v-model="m.toCohortName"
								type="text"
								:aria-label="
									t('learniq', 'New cohort name for {from}', {
										from: cohortName(m.fromCohortId),
									})
								"
								:placeholder="t('learniq', 'New cohort name')" />
						</td>
					</tr>
				</tbody>
			</table>
			<div class="rollover-wizard__actions">
				<NcButton variant="secondary" @click="preview">
					{{ t('learniq', 'Preview') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!canExecute" @click="execute">
					{{ t('learniq', 'Execute rollover') }}
				</NcButton>
			</div>
		</CnDetailCard>

		<NcEmptyContent
			v-else
			:name="t('learniq', 'No cohorts to roll over')"
			:description="
				t('learniq', 'Enter a from-year and propose a mapping to begin.')
			" />

		<CnDetailCard
			v-if="report"
			:title="t('learniq', 'Dry-run report')"
			class="rollover-wizard__report">
			<p v-if="report.blocked" class="rollover-wizard__report--blocked">
				{{
					t(
						'learniq',
						'Preview blocked: resolve every cohort action before executing.',
					)
				}}
			</p>
			<ul>
				<li>{{ t('learniq', 'Promote') }}: {{ report.counts.promote }}</li>
				<li>{{ t('learniq', 'Retain') }}: {{ report.counts.retain }}</li>
				<li>{{ t('learniq', 'Graduate') }}: {{ report.counts.graduate }}</li>
				<li>{{ t('learniq', 'Outflow') }}: {{ report.counts.outflow }}</li>
				<li>
					{{ t('learniq', 'Enrolments to carry over') }}:
					{{ report.enrolmentsToCarry }}
				</li>
				<li>
					{{ t('learniq', 'Cohorts to create') }}:
					{{ report.cohortsToCreate.length }}
				</li>
			</ul>
		</CnDetailCard>
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showConfirmation } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import { actionOptions, executeRollover, refusal } from '../utils/rolloverWizard.js'

/**
 * The plan id in a save answer, when the server names one.
 *
 * @param {object|null} data The answer body.
 * @return {string|undefined|null}
 */
function savedPlanId(data) {
	return data && (data.id || data.uuid)
}

export default {
	name: 'RolloverWizard',

	components: {
		CnDetailCard,
		CnPageHeader,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
	},

	data() {
		return {
			fromAcademicYear: '',
			toAcademicYear: '',
			mappings: [],
			planId: '',
			report: null,
			loading: false,
			cohortNames: {},
			result: null,
		}
	},

	computed: {
		/**
		 * The cohort actions in words.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-execution-must-promote-by-creating-new-cohorts-and-archiving-old-ones
		 */
		actionOptions() {
			return actionOptions((text) => this.t('learniq', text))
		},

		/**
		 * Execution is only allowed once a non-blocked preview exists.
		 *
		 * @return {boolean} True when the plan may be executed.
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-preview-must-be-side-effect-free-and-produce-a-complete-dry-run-report
		 */
		canExecute() {
			return (
				this.report !== null
				&& this.report.blocked === false
				&& this.planId !== ''
			)
		},
	},

	methods: {
		/**
		 * A cohort's name, or its id when the proposal did not name it.
		 *
		 * @param {string} cohortId The cohort.
		 * @return {string}
		 */
		cohortName(cohortId) {
			return this.cohortNames[cohortId] || cohortId
		},

		/**
		 * The option a stored action selects.
		 *
		 * @param {string|null} action The stored action.
		 * @return {object|null}
		 */
		actionOption(action) {
			return this.actionOptions.find((option) => option.id === action) || null
		},

		/**
		 * Fetch the default year-increment mapping for the from-year.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-the-wizard-must-be-declarative-with-a-single-custom-view-exception-and-completion-must-notify-via-the-verified-dialect
		 */
		async propose() {
			this.loading = true
			try {
				this.result = null
				const response = await axios.get(this.proposeUrl())
				this.applyProposal(response.data)
			} catch (e) {
				this.proposalFailed(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Show a refused proposal; no mapping is kept.
		 *
		 * @param {Error} e The request error.
		 * @return {void}
		 */
		proposalFailed(e) {
			this.mappings = []
			this.result = this.failedResult(
				e,
				this.t('learniq', 'The mapping could not be proposed.'),
			)
		},

		/**
		 * The proposal endpoint for the from-year.
		 *
		 * @return {string}
		 */
		proposeUrl() {
			return generateUrl(
				'/apps/learniq/api/rollover/propose?fromAcademicYear={year}',
				{ year: this.fromAcademicYear },
			)
		},

		/**
		 * Keep a proposal's mappings and cohort names; an earlier report no
		 * longer applies.
		 *
		 * @param {object|null} data The proposal answer.
		 * @return {void}
		 */
		applyProposal(data) {
			this.mappings = (data && data.mappings) || []
			this.cohortNames = (data && data.cohortNames) || {}
			this.report = null
		},

		/**
		 * A failed step as the wizard shows it: the server's reason, else ours.
		 *
		 * @param {Error} e The request error.
		 * @param {string} fallback Our message.
		 * @return {{status: string, message: string}}
		 */
		failedResult(e, fallback) {
			return { status: 'failed', message: refusal(e, fallback) }
		},

		/**
		 * Persist the plan (create or update) and run the side-effect-free preview.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-preview-must-be-side-effect-free-and-produce-a-complete-dry-run-report
		 */
		async preview() {
			this.loading = true
			this.result = null
			try {
				this.planId = await this.savePlan()
				if (this.planId === '') {
					return
				}
				const url = generateUrl(
					'/apps/learniq/api/rollover/{planId}/preview',
					{ planId: this.planId },
				)
				const response = await axios.post(url, {})
				this.report = (response.data && response.data.report) || null
			} catch (e) {
				this.result = {
					status: 'failed',
					message: refusal(
						e,
						this.t('learniq', 'The preview could not be made.'),
					),
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * Ask, then start execution with the plan's `execute` transition. The
		 * server-side handler runs the idempotent rollover.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-execution-must-promote-by-creating-new-cohorts-and-archiving-old-ones
		 */
		async execute() {
			if (!this.canExecute) {
				return
			}
			this.loading = true
			try {
				const outcome = await executeRollover(
					{
						id: this.planId,
						fromAcademicYear: this.fromAcademicYear,
						toAcademicYear: this.toAcademicYear,
					},
					{
						confirm: (question) =>
							showConfirmation({
								name: this.t('learniq', 'Execute rollover'),
								text: question,
								labelConfirm: this.t('learniq', 'Execute rollover'),
								labelReject: this.t('learniq', 'Cancel'),
							}),
						post: (url, body) => axios.post(generateUrl(url), body),
						t: (text, vars) => this.t('learniq', text, vars),
					},
				)
				if (outcome.status !== 'cancelled') {
					this.result = outcome
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * Create or update the RolloverPlan object via the OR object API.
		 *
		 * @return {Promise<string>} The plan UUID, or '' on failure.
		 * @spec openspec/specs/school-year-rollover/spec.md#requirement-rolloverplan-must-be-an-openregister-object-with-a-preview-gated-lifecycle
		 */
		async savePlan() {
			try {
				const body = this.planBody()
				if (this.planId !== '') {
					return await this.updatePlan(body)
				}
				return await this.createPlan(body)
			} catch (e) {
				return this.planSaveFailed(e)
			}
		},

		/**
		 * The RolloverPlan fields the wizard writes.
		 *
		 * @return {{fromAcademicYear: string, toAcademicYear: string, mappings: Array<object>}}
		 */
		planBody() {
			return {
				fromAcademicYear: this.fromAcademicYear,
				toAcademicYear: this.toAcademicYear,
				mappings: this.mappings,
			}
		},

		/**
		 * Show a refused save.
		 *
		 * @param {Error} e The request error.
		 * @return {string} No plan id: ''.
		 */
		planSaveFailed(e) {
			this.result = this.failedResult(
				e,
				this.t('learniq', 'The plan could not be saved.'),
			)
			return ''
		},

		/**
		 * PATCH the stored plan.
		 *
		 * @param {object} body The plan fields.
		 * @return {Promise<string>} The plan UUID the server answers, else the current one.
		 */
		async updatePlan(body) {
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/rollover-plan/{id}',
				{ id: this.planId },
			)
			const r = await axios.patch(url, body)
			return savedPlanId(r.data) || this.planId
		},

		/**
		 * POST a new plan.
		 *
		 * @param {object} body The plan fields.
		 * @return {Promise<string>} The new plan UUID, or ''.
		 */
		async createPlan(body) {
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/rollover-plan',
			)
			const r = await axios.post(url, body)
			return savedPlanId(r.data) || ''
		},
	},
}
</script>

<style scoped>
.rollover-wizard__years {
	display: flex;
	gap: 0.5rem;
	align-items: flex-end;
	flex-wrap: wrap;
}

.rollover-wizard__table {
	width: 100%;
	border-collapse: collapse;
}

.rollover-wizard__row--blocked {
	background: var(--cn-color-warning-background, var(--color-warning));
}

.rollover-wizard__actions {
	display: flex;
	gap: 0.5rem;
	margin-top: 1rem;
}

.rollover-wizard__report--blocked {
	color: var(--cn-color-error, var(--color-error));
}
</style>
