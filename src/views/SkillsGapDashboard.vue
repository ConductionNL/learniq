<!--
  SkillsGapDashboard.vue
  Custom page component for the SkillsGapDashboard manifest page (type: custom).

  Compares a learner's required competencies — Programme.requiredCompetencyIds
  for their enrolled programme(s), union any Competency whose requiredForRoles
  intersects the learner's LearnerProfile.roles — against their
  CompetencyAttainment rows, and lists any required competency with no
  attainment row (or, per v1, no non-null proficiencyLevelId) as a gap.

  This is the ONE genuine custom-view exception for the competency capability
  (competency-framework) — every other competency object is a declarative
  manifest index/detail page. A manager may deep-link to another learner's
  dashboard via ?learnerId=<nc-uid> (x-property-rbac on CompetencyAttainment
  and LearnerProfile enforces who may actually read that data server-side).

  Uses Options API + direct fetch calls (no custom Pinia store modules),
  mirroring BsaRiskDashboard.vue.

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
-->

<template>
	<div class="skills-gap-dashboard lq-board-page">
		<header class="skills-gap-dashboard__header">
			<CnPageHeader :title="t('learniq', 'Skills gap dashboard')" />
			<p class="skills-gap-dashboard__subtitle">
				{{
					t(
						'learniq',
						'Competencies required by your programme(s) and role, compared against what you have attained.',
					)
				}}
			</p>
		</header>

		<!-- Loading -->
		<div v-if="loading" class="skills-gap-dashboard__loading" aria-live="polite">
			<span class="icon-loading" aria-hidden="true" />
			<span>{{ t('learniq', 'Loading skills gap…') }}</span>
		</div>

		<!-- Error -->
		<div v-else-if="error" class="skills-gap-dashboard__error" role="alert">
			<span class="icon-error" aria-hidden="true" />
			<p>{{ error }}</p>
		</div>

		<!-- Cohort view (?cohortId=): where the group is thin -->
		<template v-else-if="cohortId">
			<CnDetailCard
				:title="
					t('learniq', 'Skills gap of {cohort}', { cohort: cohortName })
				"
				class="skills-gap-dashboard__section skills-gap-dashboard__cohort">
				<div
					v-if="cohortRows.length === 0"
					class="skills-gap-dashboard__empty"
					role="status">
					<span>{{
						t(
							'learniq',
							'The programme of this cohort requires no competencies.',
						)
					}}</span>
				</div>
				<ul v-else class="skills-gap-dashboard__list">
					<li
						v-for="row in cohortRows"
						:key="row.id"
						class="skills-gap-dashboard__item">
						<span class="skills-gap-dashboard__item-code">{{
							row.code
						}}</span>
						<span class="skills-gap-dashboard__item-title">{{
							row.title
						}}</span>
						<span class="skills-gap-dashboard__count">{{
							n(
								'learniq',
								'{below} of {total} learner below the target level',
								'{below} of {total} learners below the target level',
								row.total,
								{
									below: row.below,
									total: row.total,
								},
							)
						}}</span>
					</li>
				</ul>
			</CnDetailCard>
		</template>

		<template v-else>
			<CnDetailCard
				:title="t('learniq', 'Required by programme')"
				class="skills-gap-dashboard__section">
				<div
					v-if="programmeGaps.length === 0"
					class="skills-gap-dashboard__empty"
					role="status">
					<span class="icon-checkmark" aria-hidden="true" />
					<p>{{ t('learniq', 'No programme-required gaps.') }}</p>
				</div>
				<ul v-else class="skills-gap-dashboard__list">
					<li
						v-for="item in programmeGaps"
						:key="'programme-' + item.id"
						class="skills-gap-dashboard__item">
						<span class="skills-gap-dashboard__item-code">{{
							item.code
						}}</span>
						<span class="skills-gap-dashboard__item-title">{{
							item.title
						}}</span>
						<span class="skills-gap-dashboard__item-status">
							{{ t('learniq', 'Gap') }}
						</span>
					</li>
				</ul>
			</CnDetailCard>

			<CnDetailCard
				:title="t('learniq', 'Required by role')"
				class="skills-gap-dashboard__section">
				<div
					v-if="roleGaps.length === 0"
					class="skills-gap-dashboard__empty"
					role="status">
					<span class="icon-checkmark" aria-hidden="true" />
					<p>{{ t('learniq', 'No role-required gaps.') }}</p>
				</div>
				<ul v-else class="skills-gap-dashboard__list">
					<li
						v-for="item in roleGaps"
						:key="'role-' + item.id"
						class="skills-gap-dashboard__item">
						<span class="skills-gap-dashboard__item-code">{{
							item.code
						}}</span>
						<span class="skills-gap-dashboard__item-title">{{
							item.title
						}}</span>
						<span class="skills-gap-dashboard__item-status">
							{{ t('learniq', 'Gap') }}
						</span>
					</li>
				</ul>
			</CnDetailCard>

			<CnDetailCard
				:title="t('learniq', 'Attained')"
				class="skills-gap-dashboard__section">
				<div
					v-if="attainedList.length === 0"
					class="skills-gap-dashboard__empty"
					role="status">
					<p>{{ t('learniq', 'No attained competencies yet.') }}</p>
				</div>
				<ul v-else class="skills-gap-dashboard__list">
					<li
						v-for="item in attainedList"
						:key="'attained-' + item.id"
						class="skills-gap-dashboard__item skills-gap-dashboard__item--attained">
						<span class="skills-gap-dashboard__item-code">{{
							item.code
						}}</span>
						<span class="skills-gap-dashboard__item-title">{{
							item.title
						}}</span>
						<span class="skills-gap-dashboard__item-status">
							{{ item.proficiencyLevelId }}
						</span>
					</li>
				</ul>
			</CnDetailCard>
		</template>
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { cohortSkillsGap } from '../utils/cohortSkillsGap.js'

export default {
	name: 'SkillsGapDashboard',
	components: { CnDetailCard, CnPageHeader },

	data() {
		return {
			learnerId: null,
			roles: [],
			attainments: [],
			requiredProgrammeCompetencies: [],
			requiredRoleCompetencies: [],
			competencyIndex: {},
			/** The cohort of the cohort view (?cohortId=), or null for one learner. */
			cohortId: null,
			cohortName: '',
			/** @type {Array<{id: string, code: string, title: string, below: number, total: number}>} */
			cohortRows: [],
			loading: false,
			error: null,
		}
	},

	computed: {
		/**
		 * Competency ids the learner has a non-null proficiencyLevelId for —
		 * v1's "attained" definition (design.md: a per-framework configurable
		 * target level is a documented follow-up, not built here).
		 *
		 * @return {Set<string>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		attainedCompetencyIds() {
			return new Set(
				this.attainments
					.filter(
						(a) =>
							a.proficiencyLevelId !== null
							&& a.proficiencyLevelId !== undefined,
					)
					.map((a) => a.competencyId),
			)
		},

		/**
		 * Programme-required competencies with no attainment row at/above met status.
		 *
		 * @return {object[]}
		 * @spec openspec/specs/competency/spec.md#scenario-a-learner-sees-an-unmet-programme-required-competency-as-a-gap
		 */
		programmeGaps() {
			return this.requiredProgrammeCompetencies.filter(
				(c) => !this.attainedCompetencyIds.has(c.id),
			)
		},

		/**
		 * Role-required competencies with no attainment row at/above met status —
		 * surfaced independent of any Programme enrolment.
		 *
		 * @return {object[]}
		 * @spec openspec/specs/competency/spec.md#scenario-a-role-required-competency-surfaces-even-without-a-programme-link
		 */
		roleGaps() {
			return this.requiredRoleCompetencies.filter(
				(c) => !this.attainedCompetencyIds.has(c.id),
			)
		},

		/**
		 * Attained competencies (for display), resolved from the competency index.
		 *
		 * @return {object[]}
		 */
		attainedList() {
			return this.attainments
				.filter(
					(a) =>
						a.proficiencyLevelId !== null
						&& a.proficiencyLevelId !== undefined,
				)
				.map((a) => ({
					id: a.competencyId,
					code:
						this.competencyIndex[a.competencyId]?.code ?? a.competencyId,
					title: this.competencyIndex[a.competencyId]?.title ?? '',
					proficiencyLevelId: a.proficiencyLevelId,
				}))
		},
	},

	created() {
		this.cohortId = this.$route?.query?.cohortId || null
		if (this.cohortId) {
			this.loadCohortSkillsGap(this.cohortId)
			return
		}

		this.loadSkillsGap()
	},

	methods: {
		/**
		 * Load the cohort view: each competency the cohort's programme requires,
		 * with how many of its learners are below the framework's target level.
		 * Server-side RBAC decides which attainments the viewer may read.
		 *
		 * @param {string} cohortId Cohort UUID.
		 * @return {Promise<void>}
		 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
		 */
		async loadCohortSkillsGap(cohortId) {
			this.loading = true
			this.error = null

			try {
				const cohort = await this.fetchObject('Cohort', cohortId)
				if (!cohort) {
					throw new Error('Cohort not found')
				}

				this.cohortName = cohort.name ?? ''
				const learnerIds = [
					...new Set((cohort.learnerIds ?? []).filter(Boolean)),
				]
				const programme = await this.fetchObject(
					'Programme',
					cohort.programmeId,
				)
				const requiredIds = new Set(
					(programme?.requiredCompetencyIds ?? []).filter(Boolean),
				)

				const { competencies, frameworks, attainments } =
					await this.fetchCohortGapSources(learnerIds)

				this.cohortRows = cohortSkillsGap({
					learnerIds,
					competencies: competencies.filter((c) =>
						requiredIds.has(c.id ?? c.uuid),
					),
					attainments,
					frameworks,
				})
			} catch (err) {
				this.error = this.t(
					'learniq',
					'Failed to load the skills gap dashboard. Please try again.',
				)
				// eslint-disable-next-line no-console
				console.error('[SkillsGapDashboard] loadCohortSkillsGap error', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Load every source needed to compute the skills-gap view for the
		 * target learner (self by default, or ?learnerId= for a manager
		 * deep link — server-side RBAC on CompetencyAttainment/LearnerProfile
		 * enforces who may actually read another learner's data).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		async loadSkillsGap() {
			this.loading = true
			this.error = null

			try {
				const targetLearnerId =
					this.$route?.query?.learnerId || getCurrentUser()?.uid
				if (!targetLearnerId) {
					throw new Error('No learner id available')
				}

				this.learnerId = targetLearnerId

				const [profile, attainments, enrolments, competencies] =
					await Promise.all([
						this.fetchLearnerProfile(targetLearnerId),
						// The slug declared in lib/Settings/learniq_register.json, verbatim.
						// The resolver lowercases both sides, so casing is irrelevant — the
						// hyphen is the structural difference that made the PascalCase key
						// 404. ⚠️ Look the slug up rather than kebab-casing by rule.
						this.fetchCollection('competency-attainment', {
							learnerId: targetLearnerId,
							_limit: 200,
						}),
						this.fetchCollection('Enrolment', {
							learnerId: targetLearnerId,
							_limit: 200,
						}),
						this.fetchCollection('Competency', { _limit: 500 }),
					])

				this.attainments = attainments
				this.roles = profile?.roles ?? []
				this.competencyIndex = Object.fromEntries(
					competencies.map((c) => [c.id ?? c.uuid, c]),
				)

				const requiredProgrammeIds =
					await this.fetchRequiredProgrammeIds(enrolments)

				this.requiredProgrammeCompetencies = competencies.filter((c) =>
					requiredProgrammeIds.has(c.id ?? c.uuid),
				)
				this.requiredRoleCompetencies = competencies.filter((c) =>
					(c.requiredForRoles ?? []).some((r) => this.roles.includes(r)),
				)
			} catch (err) {
				this.error = this.t(
					'learniq',
					'Failed to load the skills gap dashboard. Please try again.',
				)
				// eslint-disable-next-line no-console
				console.error('[SkillsGapDashboard] loadSkillsGap error', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Load the competencies, frameworks and attainments the cohort view needs.
		 *
		 * @param {string[]} learnerIds The cohort's learners.
		 * @return {Promise<{competencies: object[], frameworks: object[], attainments: object[]}>}
		 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
		 */
		async fetchCohortGapSources(learnerIds) {
			const [competencies, frameworks, attainmentLists] = await Promise.all([
				this.fetchCollection('Competency', { _limit: 500 }),
				this.fetchCollection('competency-framework', { _limit: 200 }),
				Promise.all(
					learnerIds.map((learnerId) =>
						this.fetchCollection('competency-attainment', {
							learnerId,
							_limit: 200,
						}),
					),
				),
			])
			return { competencies, frameworks, attainments: attainmentLists.flat() }
		},

		/**
		 * The competency ids the programmes of the learner's enrolled courses require.
		 *
		 * @param {object[]} enrolments The learner's Enrolment rows.
		 * @return {Promise<Set<string>>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		async fetchRequiredProgrammeIds(enrolments) {
			const courseIds = [
				...new Set(enrolments.map((e) => e.courseId).filter(Boolean)),
			]
			const courses = await Promise.all(
				courseIds.map((id) => this.fetchObject('Course', id)),
			)
			const programmeIds = [
				...new Set(
					courses.flatMap((c) => c?.programmeIds ?? []).filter(Boolean),
				),
			]
			const programmes = await Promise.all(
				programmeIds.map((id) => this.fetchObject('Programme', id)),
			)
			return new Set(
				programmes
					.flatMap((p) => p?.requiredCompetencyIds ?? [])
					.filter(Boolean),
			)
		},

		/**
		 * Fetch the LearnerProfile for a Nextcloud user id.
		 *
		 * @param {string} ncUserId Nextcloud user id.
		 * @return {Promise<object|null>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		async fetchLearnerProfile(ncUserId) {
			// Declared slug, verbatim (see above).
			const results = await this.fetchCollection('learner-profile', {
				ncUserId,
				_limit: 1,
			})
			return results[0] ?? null
		},

		/**
		 * Fetch a filtered collection of OpenRegister objects for the learniq register.
		 *
		 * @param {string} schema Schema name/slug as used in the OR object API path.
		 * @param {object} params Query filter params.
		 * @return {Promise<object[]>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		async fetchCollection(schema, params) {
			const query = new URLSearchParams(
				Object.fromEntries(
					Object.entries(params).map(([k, v]) => [k, String(v)]),
				),
			).toString()
			const url = generateUrl(
				`/apps/openregister/api/objects/learniq/${schema}?${query}`,
			)
			const resp = await axios.get(url)
			const body = resp.data
			return body.results ?? body.objects ?? body ?? []
		},

		/**
		 * Fetch a single OpenRegister object by id.
		 *
		 * @param {string} schema Schema name/slug.
		 * @param {string} id     Object UUID.
		 * @return {Promise<object|null>}
		 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
		 */
		async fetchObject(schema, id) {
			if (!id) return null
			try {
				const url = generateUrl(
					`/apps/openregister/api/objects/learniq/${schema}/${id}`,
				)
				const resp = await axios.get(url)
				return resp.data
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error(
					`[SkillsGapDashboard] fetchObject(${schema}, ${id}) error`,
					err,
				)
				return null
			}
		},
	},
}
</script>

<style scoped>
.skills-gap-dashboard__count {
	margin-inline-start: auto;
	color: var(--color-text-maxcontrast);
}

.skills-gap-dashboard__subtitle {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin-top: 4px;
}

.skills-gap-dashboard__loading,
.skills-gap-dashboard__error,
.skills-gap-dashboard__empty {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
}

.skills-gap-dashboard__list {
	list-style: none;
	padding: 0;
}

.skills-gap-dashboard__item {
	position: relative;
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline, 8px) * 2);
	margin-bottom: var(--default-grid-baseline, 8px);
	padding: var(--default-grid-baseline, 8px)
		calc(var(--default-grid-baseline, 8px) * 2);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 4px);
	font-size: 0.9em;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.skills-gap-dashboard__item::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius, 4px);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

.skills-gap-dashboard__item--attained::before {
	border-inline-start-color: var(--color-success);
}

.skills-gap-dashboard__item-code {
	font-weight: bold;
}

.skills-gap-dashboard__item-title {
	color: var(--color-text-maxcontrast);
}

.skills-gap-dashboard__item-status {
	margin-left: auto;
	color: var(--color-warning-text);
	font-weight: 500;
}

.skills-gap-dashboard__item--attained .skills-gap-dashboard__item-status {
	color: var(--color-success-text);
}
</style>
