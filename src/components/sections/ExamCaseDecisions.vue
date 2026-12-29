<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 ExamCaseDecisions: the decision forms of an exam-board case, mounted as a
 body section (`config.bodyWidgets`) on the ExemptionCaseDetail and
 FraudCaseDetail detail pages. The detail page itself shows the case's fields
 with the shared data and related widgets; this section adds only what a
 manifest action cannot express, the transitions that carry a decision
 (rationale, policy reference, hearing date, verdict and sanction).

 The server withholds a fraud case's hearing records, decision rationale and
 sanction from everyone outside the exam board (property authorization in
 the register), so the data widget never shows them to the accused or the
 reporter. The decision forms render for exam board members only (`exam-board`
 in the `dashboardRoles` initial state); withdrawing an exemption request is
 open to staff as well.

 @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
 @spec openspec/specs/exam-board/spec.md#requirement-frontend-is-declarative-with-one-shared-custom-detail-view
-->

<template>
	<div v-if="caseObject" class="exam-case-decisions">
		<p
			v-if="!canDecide && !isExemption"
			class="exam-case-decisions__redacted-notice">
			{{
				t(
					'learniq',
					'Hearing details and decision internals are only visible to the exam board.',
				)
			}}
		</p>

		<template v-if="isExemption">
			<div
				v-if="canDecide && caseObject.lifecycle === 'submitted'"
				class="exam-case-decisions__actions">
				<button
					class="button-vue"
					:disabled="saving"
					@click="startAssessment">
					{{ t('learniq', 'Start assessment') }}
				</button>
			</div>

			<div
				v-if="canDecide && caseObject.lifecycle === 'in-assessment'"
				class="exam-case-decisions__form">
				<label for="exemption-rationale">{{
					t('learniq', 'Decision rationale')
				}}</label>
				<textarea id="exemption-rationale" v-model="decisionRationale" />
				<label for="exemption-policy">{{
					t('learniq', 'Policy reference')
				}}</label>
				<input id="exemption-policy" v-model="policyReference" type="text" />
				<div class="exam-case-decisions__actions">
					<button
						class="button-vue"
						:disabled="saving"
						@click="grantExemption">
						{{ t('learniq', 'Grant') }}
					</button>
					<button
						class="button-vue button-vue--error"
						:disabled="saving"
						@click="rejectExemption">
						{{ t('learniq', 'Reject') }}
					</button>
				</div>
			</div>

			<div
				v-if="
					canWithdraw
					&& ['submitted', 'in-assessment'].includes(caseObject.lifecycle)
				"
				class="exam-case-decisions__actions">
				<button
					class="button-vue"
					:disabled="saving"
					@click="withdrawExemption">
					{{ t('learniq', 'Withdraw') }}
				</button>
			</div>
		</template>

		<template v-else>
			<div
				v-if="canDecide && caseObject.lifecycle === 'reported'"
				class="exam-case-decisions__form">
				<label for="hearing-date">{{ t('learniq', 'Hearing date') }}</label>
				<input
					id="hearing-date"
					v-model="hearingDate"
					type="datetime-local" />
				<div class="exam-case-decisions__actions">
					<button
						class="button-vue"
						:disabled="saving"
						@click="scheduleHearing">
						{{ t('learniq', 'Schedule hearing') }}
					</button>
				</div>
			</div>

			<div
				v-if="canDecide && caseObject.lifecycle === 'hearing-scheduled'"
				class="exam-case-decisions__actions">
				<button class="button-vue" :disabled="saving" @click="holdHearing">
					{{ t('learniq', 'Record hearing held') }}
				</button>
			</div>

			<div
				v-if="canDecide && caseObject.lifecycle === 'heard'"
				class="exam-case-decisions__form">
				<label for="fraud-verdict">{{ t('learniq', 'Verdict') }}</label>
				<select id="fraud-verdict" v-model="verdict">
					<option value="" disabled>
						{{ t('learniq', 'Select a verdict') }}
					</option>
					<option value="fraud-proven">
						{{ t('learniq', 'Fraud proven') }}
					</option>
					<option value="unfounded">
						{{ t('learniq', 'Unfounded') }}
					</option>
				</select>
				<label for="fraud-rationale">{{
					t('learniq', 'Decision rationale')
				}}</label>
				<textarea id="fraud-rationale" v-model="decisionRationale" />

				<template v-if="verdict === 'fraud-proven'">
					<label for="sanction-type">{{
						t('learniq', 'Sanction type')
					}}</label>
					<select id="sanction-type" v-model="sanctionType">
						<option value="" disabled>
							{{ t('learniq', 'Select a sanction') }}
						</option>
						<option value="warning">
							{{ t('learniq', 'Warning') }}
						</option>
						<option value="grade-annulment">
							{{ t('learniq', 'Grade annulment') }}
						</option>
						<option value="resubmission-required">
							{{ t('learniq', 'Resubmission required') }}
						</option>
						<option value="suspension">
							{{ t('learniq', 'Suspension') }}
						</option>
						<option value="exclusion">
							{{ t('learniq', 'Exclusion') }}
						</option>
					</select>
					<label for="sanction-duration">{{
						t('learniq', 'Sanction duration (months, max 12)')
					}}</label>
					<input
						id="sanction-duration"
						v-model.number="sanctionDurationMonths"
						type="number"
						min="1"
						max="12" />
					<label for="sanction-scope">{{
						t('learniq', 'Sanction scope')
					}}</label>
					<select id="sanction-scope" v-model="sanctionScope">
						<option value="" disabled>
							{{ t('learniq', 'Select a scope') }}
						</option>
						<option value="single-assessment">
							{{ t('learniq', 'Single assessment') }}
						</option>
						<option value="course">
							{{ t('learniq', 'Course') }}
						</option>
						<option value="programme">
							{{ t('learniq', 'Programme') }}
						</option>
					</select>
				</template>

				<div class="exam-case-decisions__actions">
					<button
						class="button-vue"
						:disabled="saving"
						@click="decideFraudCase">
						{{ t('learniq', 'Decide') }}
					</button>
				</div>
			</div>

			<div
				v-if="
					canDecide
					&& ['reported', 'hearing-scheduled'].includes(
						caseObject.lifecycle,
					)
				"
				class="exam-case-decisions__actions">
				<button
					class="button-vue button-vue--error"
					:disabled="saving"
					@click="dismissFraudCase">
					{{ t('learniq', 'Dismiss') }}
				</button>
			</div>
		</template>

		<p v-if="saveError" role="alert" class="exam-case-decisions__error">
			{{ saveError }}
		</p>
	</div>
</template>

<script>
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { transitionUrl } from '../../utils/customPages.js'
import {
	canWithdrawExemption,
	fraudDecisionPayload,
	isExamBoard,
} from '../../utils/examBoard.js'
import { sectionObject } from '../../utils/sectionContext.js'

const JSON_HEADERS = Object.freeze({
	'OCS-APIREQUEST': 'true',
	Accept: 'application/json',
})

export default {
	name: 'ExamCaseDecisions',

	inject: {
		cnSectionContext: { default: null },
	},

	// CnBodySections hands its own data-testid down; keep this block's.
	inheritAttrs: false,

	data() {
		return {
			saving: false,
			saveError: null,
			decisionRationale: '',
			policyReference: '',
			hearingDate: '',
			verdict: '',
			sanctionType: '',
			sanctionDurationMonths: null,
			sanctionScope: '',
			dashboardRoles: loadState('learniq', 'dashboardRoles', []),
		}
	},

	computed: {
		/**
		 * @return {object|null} The case the detail page loaded.
		 * @spec openspec/specs/exam-board/spec.md#requirement-frontend-is-declarative-with-one-shared-custom-detail-view
		 */
		caseObject() {
			return sectionObject(this.cnSectionContext)
		},

		/**
		 * @return {object} The detail page's context (register, schema, setObject).
		 * @spec exclude Plain accessor of the injected section context.
		 */
		context() {
			const context = this.cnSectionContext
			if (!context) {
				return {}
			}
			return context.value !== undefined
				&& context.value !== null
				&& typeof context.value === 'object'
				? context.value
				: context
		},

		/**
		 * @return {string|undefined} The case's id, from the loaded case or the page.
		 * @spec exclude Plain accessor of the case id.
		 */
		caseId() {
			return (
				this.caseObject?.id
				?? this.caseObject?.['@self']?.id
				?? this.context.objectId
			)
		},

		/**
		 * @return {boolean} Whether this is an exemption request rather than a fraud case.
		 * @spec openspec/specs/exam-board/spec.md#requirement-frontend-is-declarative-with-one-shared-custom-detail-view
		 */
		isExemption() {
			return this.context.schema === 'exemption-case'
		},

		/**
		 * Whether the signed-in user is on the exam board, who alone gets the
		 * decision forms.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
		 */
		canDecide() {
			return isExamBoard(this.dashboardRoles)
		},

		/**
		 * Whether the signed-in user may withdraw an exemption request.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
		 */
		canWithdraw() {
			return canWithdrawExemption(this.dashboardRoles)
		},
	},

	methods: {
		/**
		 * Run a lifecycle transition on this case with an optional payload, then
		 * show the case as it is now on the detail page.
		 *
		 * @param {string} action Transition name (e.g. "grant", "decide").
		 * @param {object} payload Fields the server-side guard reads with the transition.
		 * @return {Promise<void>}
		 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
		 */
		async transition(action, payload = {}) {
			this.saving = true
			this.saveError = null
			try {
				await this.postTransition(action, payload)
				await this.showCurrentCase()
			} catch (err) {
				this.saveError = this.t(
					'learniq',
					'Action failed. Please check the required fields and try again.',
				)
				// eslint-disable-next-line no-console
				console.error(`[ExamCaseDecisions] transition(${action}) error`, err)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Post one lifecycle transition on this case; a refused one throws.
		 *
		 * @param {string} action Transition name.
		 * @param {object} payload Fields the server-side guard reads with the transition.
		 * @return {Promise<void>}
		 * @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server
		 */
		async postTransition(action, payload) {
			const resp = await fetch(generateUrl(transitionUrl(this.caseId)), {
				method: 'POST',
				headers: { ...JSON_HEADERS, 'Content-Type': 'application/json' },
				body: JSON.stringify({ action, data: payload }),
			})
			if (!resp.ok) {
				throw new Error(`Transition '${action}' failed: ${resp.status}`)
			}
		},

		/**
		 * Read the case again and show it on the detail page, without a reload.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/exam-board/spec.md#requirement-frontend-is-declarative-with-one-shared-custom-detail-view
		 */
		async showCurrentCase() {
			const { register, schema, setObject } = this.context
			const resp = await fetch(
				generateUrl(
					`/apps/openregister/api/objects/${register}/${schema}/${this.caseId}`,
				),
				{ headers: JSON_HEADERS },
			)
			if (resp.ok && typeof setObject === 'function') {
				const json = await resp.json()
				setObject(json.object ?? json)
			}
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		startAssessment() {
			return this.transition('startAssessment')
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		grantExemption() {
			return this.transition('grant', {
				decisionRationale: this.decisionRationale,
				policyReference: this.policyReference,
			})
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		rejectExemption() {
			return this.transition('reject', {
				decisionRationale: this.decisionRationale,
				policyReference: this.policyReference,
			})
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		withdrawExemption() {
			return this.transition('withdraw')
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		scheduleHearing() {
			return this.transition('scheduleHearing', {
				hearingDate: this.hearingDate,
			})
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		holdHearing() {
			return this.transition('holdHearing')
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		decideFraudCase() {
			return this.transition('decide', fraudDecisionPayload(this.$data))
		},

		/** @spec openspec/specs/exam-board/spec.md#requirement-fraudcase-read-access-is-restricted-hearing-decision-internals-are-withheld-by-the-server */
		dismissFraudCase() {
			return this.transition('dismiss')
		},
	},
}
</script>

<style scoped lang="scss">
.exam-case-decisions {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline, 8px);

	&__form {
		display: flex;
		flex-direction: column;
		gap: 4px;
		max-width: 480px;

		textarea {
			min-height: 80px;
		}
	}

	&__actions {
		display: flex;
		gap: var(--default-grid-baseline, 8px);
	}

	&__redacted-notice {
		font-style: italic;
		color: var(--color-text-maxcontrast);
	}

	&__error {
		color: var(--color-error-text);
	}
}
</style>
