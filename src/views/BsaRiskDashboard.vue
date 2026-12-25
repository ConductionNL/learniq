<!--
  BsaRiskDashboard.vue
  Custom page component for the BsaRiskDashboard manifest page (type: custom).

  Coordinator/study-advisor view of learners at risk of a negative bindend
  studieadvies (BSA): lists open BsaProgressFlags with the learner's
  ectsEarned against their BsaTrajectory's interimNormEcts/normEcts, and lets
  the study-advisor navigate to draft a BsaWarning for a listed learner.

  This is the ONE genuine custom-view exception for the study-progress
  capability (story bsa-risico-dashboard, 10071) — every other BSA object is a
  declarative manifest index/detail page.

  Uses Options API + direct fetch calls (no custom Pinia store modules),
  mirroring ProctoringReviewQueue.vue.

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/specs/study-progress/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-risk-dashboard
-->

<template>
	<div class="bsa-risk-dashboard lq-board-page">
		<header class="bsa-risk-dashboard__header">
			<CnPageHeader :title="t('learniq', 'BSA risk dashboard')" />
			<p class="bsa-risk-dashboard__subtitle">
				{{
					t(
						'learniq',
						"Learners currently flagged at risk of a negative bindend studieadvies (BSA), against their trajectory's norm and interim-check window.",
					)
				}}
			</p>
		</header>

		<!-- Loading -->
		<div v-if="loading" class="bsa-risk-dashboard__loading" aria-live="polite">
			<span class="icon-loading" aria-hidden="true" />
			<span>{{ t('learniq', 'Loading at-risk learners…') }}</span>
		</div>

		<!-- Error -->
		<div v-else-if="error" class="bsa-risk-dashboard__error" role="alert">
			<span class="icon-error" aria-hidden="true" />
			<p>{{ error }}</p>
		</div>

		<!-- Empty -->
		<div
			v-else-if="openFlags.length === 0"
			class="bsa-risk-dashboard__empty"
			role="status">
			<span class="icon-checkmark" aria-hidden="true" />
			<p>{{ t('learniq', 'No learners currently flagged at risk.') }}</p>
		</div>

		<!-- Flag list -->
		<CnDetailCard v-else flush>
			<ul class="bsa-risk-dashboard__flags">
				<li
					v-for="flag in openFlags"
					:key="flag.id || flag.uuid"
					class="bsa-risk-dashboard__flag">
					<div class="bsa-risk-dashboard__flag-info">
						<span class="bsa-risk-dashboard__learner">
							{{
								t('learniq', 'Learner: {id}', { id: flag.learnerId })
							}}
						</span>
						<span class="bsa-risk-dashboard__academic-year">
							{{ flag.academicYear }}
						</span>
						<span class="bsa-risk-dashboard__progress">
							{{
								t(
									'learniq',
									'{earned} EC earned / {required} EC required at check',
									{
										earned: formatEcts(flag.ectsEarned),
										required: formatEcts(
											flag.ectsRequiredAtCheck,
										),
									},
								)
							}}
						</span>
						<span class="bsa-risk-dashboard__flagged-at">
							{{
								t('learniq', 'Flagged {when}', {
									when: formatDate(flag.flaggedAt),
								})
							}}
						</span>
					</div>

					<div class="bsa-risk-dashboard__actions">
						<a
							class="button-vue button-vue--vue-primary"
							:href="draftWarningHref(flag)">
							{{ t('learniq', 'Draft warning') }}
						</a>
					</div>
				</li>
			</ul>
		</CnDetailCard>
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { assertOk, listOf, readJson, runLoad } from '../utils/objectListing.js'

export default {
	name: 'BsaRiskDashboard',
	components: { CnDetailCard, CnPageHeader },

	data() {
		return {
			/** @type {object[]} */
			flags: [],
			loading: false,
			error: null,
		}
	},

	computed: {
		/**
		 * Flags still in `open` lifecycle state — the ones a study-advisor
		 * needs to act on. `in-handling`/`warned`/`resolved` flags are no
		 * longer "currently at risk and unactioned".
		 *
		 * @return {object[]}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		openFlags() {
			return this.flags.filter((f) => f.lifecycle === 'open')
		},
	},

	created() {
		this.loadFlags()
	},

	methods: {
		/**
		 * Fetch all BsaProgressFlag objects.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		loadFlags() {
			return runLoad(this, {
				read: () => this.readFlags(),
				fail: (err) => this.reportLoadFailure(err),
			})
		},

		/**
		 * Read every BsaProgressFlag; rejects when the read fails.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		async readFlags() {
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/bsa-progress-flag?_limit=100',
			)
			const resp = await readJson(url)
			assertOk(resp, 'BsaProgressFlag fetch failed')
			const json = await resp.json()
			this.flags = listOf(json)
		},

		/**
		 * Tell the coordinator the flags could not load, and log why.
		 *
		 * @param {Error} err The failure
		 * @return {void}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		reportLoadFailure(err) {
			this.error = this.t(
				'learniq',
				'Failed to load at-risk learners. Please try again.',
			)
			// eslint-disable-next-line no-console
			console.error('[BsaRiskDashboard] loadFlags error', err)
		},

		/**
		 * Build the href to draft a new BsaWarning pre-scoped to this flag's
		 * learner/programme/academicYear/flag.
		 *
		 * @param {object} flag BsaProgressFlag object
		 * @return {string}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		draftWarningHref(flag) {
			const params = new URLSearchParams({
				learnerId: flag.learnerId ?? '',
				programmeId: flag.programmeId ?? '',
				academicYear: flag.academicYear ?? '',
				bsaProgressFlagId: flag.id ?? flag.uuid ?? '',
			})
			return `#/study-progress/warnings/new?${params.toString()}`
		},

		/**
		 * Format an EC value for display (1 decimal, trims trailing .0).
		 *
		 * @param {number|null} value EC value
		 * @return {string}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		formatEcts(value) {
			if (value === null || value === undefined) return '-'
			return Number(value).toFixed(1).replace(/\.0$/, '')
		},

		/**
		 * Format a datetime string for display.
		 *
		 * @param {string} dt ISO datetime string
		 * @return {string}
		 * @spec openspec/specs/study-progress/spec.md#scenario-coordinator-sees-at-risk-learners-on-the-risk-dashboard
		 */
		formatDate(dt) {
			if (!dt) return ''
			try {
				return new Intl.DateTimeFormat(navigator.language, {
					year: 'numeric',
					month: 'short',
					day: 'numeric',
				}).format(new Date(dt))
			} catch {
				return dt
			}
		},
	},
}
</script>

<style scoped>
.bsa-risk-dashboard__subtitle {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin-top: 4px;
}

.bsa-risk-dashboard__loading,
.bsa-risk-dashboard__error,
.bsa-risk-dashboard__empty {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
}

.bsa-risk-dashboard__flags {
	list-style: none;
	margin: 0;
	padding: 0;
}

.bsa-risk-dashboard__flag {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline, 8px) * 2);
	padding: var(--default-grid-baseline, 8px)
		calc(var(--default-grid-baseline, 8px) * 2);
	border-left: 4px solid var(--color-warning);
}

.bsa-risk-dashboard__flag + .bsa-risk-dashboard__flag {
	border-top: 1px solid var(--color-border);
}

.bsa-risk-dashboard__flag-info {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline, 8px) * 2);
	align-items: baseline;
	font-size: 0.9em;
}

.bsa-risk-dashboard__learner {
	font-weight: bold;
}

.bsa-risk-dashboard__academic-year,
.bsa-risk-dashboard__flagged-at {
	color: var(--color-text-maxcontrast);
}

.bsa-risk-dashboard__progress {
	color: var(--color-warning-text);
	font-weight: 500;
}

.bsa-risk-dashboard__actions {
	flex-shrink: 0;
}
</style>
