<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 LearniqAiProcessingDisclosure — the sovereign-ai-guarantee disclosure
 surface a school hands to its DPO (sovereign-ai-guarantee).

 A singleton disclosure page (no `:id` route, mirrors
 LearniqAccessibilityStatement.vue's exact shape): the school's
 SovereigntyPolicy tier, editable inline via OpenRegister's existing generic
 object-create/update endpoint (useObjectStore.saveObject — no bespoke write
 controller, per ADR-022, mirrors CourseBuilder.vue/CourseTemplate's
 frontend-orchestration precedent), plus every Hermiq-governed AI feature's
 DPO/lifecycle state, its AVG Art. 30 processing-activity fields, and its
 locality verdict, composed server-side by AiProcessingDisclosureController
 (a cross-app read a single declarative OR query cannot express).

 THE ONE NON-NEGOTIABLE RULE THIS COMPONENT ENFORCES: no verdict badge ever
 renders green/"compliant" unless the underlying payload says
 `verified: true`. `unverified` renders amber ALWAYS, even when the school's
 policy tier is permissive enough that the feature is allowed to run — an
 unverifiable claim must never look like a green tick.

 @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-let-a-school-declare-an-ai-processing-locality-policy
 EVERY SIGNED-IN USER READS THIS PAGE (ai-disclosure-for-every-user,
 decision 399). Only an admin or compliance officer gets the edit mode: the
 policy editor and the school's own text (introduction, contact, a note per
 feature, kept as one AiDisclosureText object). Everybody else sees them
 read-only, and the server refuses their writes anyway. The composed facts
 (features, processing-activity fields, verdict badges) have no edit control
 for anyone.

 @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-compose-an-ai-processing-disclosure-a-school-can-hand-to-its-dpo
 @spec openspec/specs/ai-locality-guarantee/spec.md
-->

<template>
	<div class="ai-processing-disclosure lq-board-page">
		<NcLoadingIcon
			v-if="loading"
			:size="44"
			class="ai-processing-disclosure__loading" />

		<template v-else>
			<CnPageHeader :title="t('learniq', 'AI processing disclosure')" />
			<p class="ai-processing-disclosure__intro">
				{{
					t(
						'learniq',
						"A school-verifiable record of where this school's AI-assisted processing runs, for your DPO.",
					)
				}}
			</p>

			<!-- The school's own text: read by everyone, edited by admins. -->
			<CnDetailCard
				v-if="canEdit || text.introduction || text.contact"
				:title="t('learniq', 'About AI at this school')"
				class="ai-processing-disclosure__school-text">
				<template v-if="!editingText">
					<p
						v-if="text.introduction"
						class="ai-processing-disclosure__school-intro">
						{{ text.introduction }}
					</p>
					<p v-if="text.contact" class="ai-processing-disclosure__contact">
						{{
							t('learniq', 'Questions? Contact: {contact}', {
								contact: text.contact,
							})
						}}
					</p>
					<p
						v-if="canEdit && !text.introduction && !text.contact"
						class="ai-processing-disclosure__meta">
						{{
							t(
								'learniq',
								"Add an introduction and a contact for questions, in the school's own words.",
							)
						}}
					</p>
					<NcButton v-if="canEdit" @click="startEditingText">
						{{ t('learniq', "Edit the school's text") }}
					</NcButton>
				</template>

				<template v-else>
					<label
						class="ai-processing-disclosure__field-label"
						for="ai-disclosure-introduction">
						{{ t('learniq', 'Introduction') }}
					</label>
					<textarea
						id="ai-disclosure-introduction"
						v-model="textForm.introduction"
						class="ai-processing-disclosure__rationale" />

					<label
						class="ai-processing-disclosure__field-label"
						for="ai-disclosure-contact">
						{{ t('learniq', 'Contact for questions') }}
					</label>
					<input
						id="ai-disclosure-contact"
						v-model="textForm.contact"
						type="text"
						class="ai-processing-disclosure__contact-input" />

					<div v-for="(note, slug) in textForm.featureNotes" :key="slug">
						<label
							class="ai-processing-disclosure__field-label"
							:for="`ai-disclosure-note-${slug}`">
							{{
								t('learniq', 'Explanation of {feature}', {
									feature: featureName(slug),
								})
							}}
						</label>
						<textarea
							:id="`ai-disclosure-note-${slug}`"
							v-model="textForm.featureNotes[slug]"
							class="ai-processing-disclosure__rationale" />
					</div>

					<div class="ai-processing-disclosure__actions">
						<NcButton
							variant="primary"
							:disabled="savingText"
							@click="saveText">
							{{
								savingText
									? t('learniq', 'Saving…')
									: t('learniq', 'Save text')
							}}
						</NcButton>
						<NcButton
							:disabled="savingText"
							@click="editingText = false">
							{{ t('learniq', 'Cancel') }}
						</NcButton>
					</div>
				</template>
			</CnDetailCard>

			<!-- Sovereignty policy tier — editable by admins, read by everyone. -->
			<CnDetailCard
				:title="t('learniq', 'Locality policy')"
				class="ai-processing-disclosure__policy">
				<template v-if="!canEdit">
					<p class="ai-processing-disclosure__policy-tier">
						{{ policyLabel(policy.policy) }}
					</p>
					<p
						v-if="policy.rationale"
						class="ai-processing-disclosure__meta">
						{{ policy.rationale }}
					</p>
				</template>
				<template v-else>
					<NcSelect
						v-model="policyForm.policy"
						:options="policyOptions"
						:reduce="(opt) => opt.value"
						:clearable="false"
						:inputLabel="t('learniq', 'Locality policy tier')"
						:aria-label-combobox="
							t('learniq', 'Locality policy tier')
						" />

					<label
						class="ai-processing-disclosure__field-label"
						for="ai-disclosure-rationale">
						{{ t('learniq', 'Rationale (optional)') }}
					</label>
					<textarea
						id="ai-disclosure-rationale"
						v-model="policyForm.rationale"
						class="ai-processing-disclosure__rationale"
						:placeholder="
							t(
								'learniq',
								'Why this tier was chosen, for the DPO record.',
							)
						" />

					<NcButton
						variant="primary"
						:disabled="saving"
						@click="savePolicy">
						{{
							saving
								? t('learniq', 'Saving…')
								: t('learniq', 'Save policy')
						}}
					</NcButton>
				</template>

				<p v-if="policy.setAt" class="ai-processing-disclosure__meta">
					{{
						t('learniq', 'Last set by {setBy} on {setAt}', {
							setBy: policy.setBy || t('learniq', 'unknown'),
							setAt: policy.setAt,
						})
					}}
				</p>
			</CnDetailCard>

			<!-- Hermiq-governed AI features + locality verdicts. -->
			<CnDetailCard
				:title="t('learniq', 'AI features')"
				class="ai-processing-disclosure__features">
				<NcNoteCard v-if="!hermiqInstalled" type="warning">
					{{
						t(
							'learniq',
							'Install and enable the Hermiq app to see the EU AI Act high-risk AI-feature register here.',
						)
					}}
				</NcNoteCard>

				<p
					v-else-if="features.length === 0"
					class="ai-processing-disclosure__no-features">
					{{
						t('learniq', 'No AI features are registered in Hermiq yet.')
					}}
				</p>

				<table v-else class="ai-processing-disclosure__table">
					<thead>
						<tr>
							<th scope="col">{{ t('learniq', 'Feature') }}</th>
							<th scope="col">{{ t('learniq', 'DPO state') }}</th>
							<th scope="col">{{ t('learniq', 'Purpose (AVG)') }}</th>
							<th scope="col">{{ t('learniq', 'Locality') }}</th>
							<th scope="col">{{ t('learniq', 'Explanation') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="feature in features" :key="feature.slug">
							<td>{{ feature.name || feature.slug }}</td>
							<td>{{ feature.lifecycle }}</td>
							<td>
								{{
									(feature.aiProcessingActivity
										&& feature.aiProcessingActivity.doelbinding)
									|| '—'
								}}
							</td>
							<td>
								<span
									class="ai-processing-disclosure__badge"
									:class="badgeClass(feature)">
									{{ badgeLabel(feature) }}
								</span>
								<p class="ai-processing-disclosure__evidence">
									{{ feature.evidence }}
								</p>
							</td>
							<td>{{ featureNote(text, feature.slug) || '—' }}</td>
						</tr>
					</tbody>
				</table>
			</CnDetailCard>
		</template>
	</div>
</template>

<script>
import {
	CnDetailCard,
	CnPageHeader,
	useObjectStore,
} from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard, NcSelect } from '@nextcloud/vue'
import {
	canEditDisclosure,
	disclosureTextForm,
	disclosureTextFromRecord,
	disclosureTextPayload,
	featureNote,
} from '../utils/aiDisclosureText.js'
import {
	firstRecord,
	policyFormFrom,
	policyFromRecord,
	policyFromSaved,
	policyPayload,
} from '../utils/sovereigntyPolicy.js'

const REGISTER = 'learniq'
// The slug this schema declares in lib/Settings/learniq_register.json, verbatim.
// The resolver lowercases both sides, so casing is irrelevant — but a structural
// difference (here the hyphen) is not: 'SovereigntyPolicy' lowercases to
// 'sovereigntypolicy', which is not the declared 'sovereignty-policy'.
// ⚠️ Look the slug up; do not kebab-case by rule (AiFeature's slug is 'AiFeature').
const POLICY_SCHEMA = 'sovereignty-policy'
const POLICY_TYPE = `${REGISTER}-${POLICY_SCHEMA}`
// The school's own disclosure text (ai-disclosure-for-every-user); slug as declared.
const TEXT_SCHEMA = 'ai-disclosure-text'
const TEXT_TYPE = `${REGISTER}-${TEXT_SCHEMA}`

export default {
	name: 'LearniqAiProcessingDisclosure',

	components: {
		CnDetailCard,
		CnPageHeader,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
	},

	data() {
		return {
			loading: true,
			saving: false,
			hermiqInstalled: false,
			features: [],
			policy: {
				id: null,
				policy: 'eu-hosted-allowed',
				rationale: null,
				setBy: null,
				setAt: null,
			},

			policyForm: { policy: 'eu-hosted-allowed', rationale: '' },

			// Edit mode for admin and compliance officer only (ai-disclosure-for-every-user).
			canEdit: canEditDisclosure(
				loadState('learniq', 'primaryRole', 'learner'),
			),

			text: disclosureTextFromRecord(null),
			textForm: { introduction: '', contact: '', featureNotes: {} },
			editingText: false,
			savingText: false,
		}
	},

	computed: {
		/**
		 * NcSelect options for the three-tier locality policy, strictest first.
		 *
		 * @return {Array<{value: string, label: string}>} Options.
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-let-a-school-declare-an-ai-processing-locality-policy
		 */
		policyOptions() {
			return [
				{
					value: 'on-premises-only',
					label: this.t('learniq', 'On-premises only'),
				},
				{
					value: 'eu-hosted-allowed',
					label: this.t('learniq', 'EU-hosted allowed'),
				},
				{
					value: 'third-country-allowed',
					label: this.t('learniq', 'Third-country allowed'),
				},
			]
		},
	},

	/**
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-let-a-school-declare-an-ai-processing-locality-policy
	 */
	async mounted() {
		await Promise.all([
			this.loadPolicy(),
			this.loadDisclosure(),
			this.loadText(),
		])
		this.loading = false
	},

	methods: {
		featureNote,

		/**
		 * Load the school's own disclosure text (the first AiDisclosureText, or
		 * the empty text when none was written yet).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/ai-locality-guarantee/spec.md
		 */
		async loadText() {
			const store = useObjectStore()
			if (typeof store.registerObjectType === 'function') {
				store.registerObjectType(TEXT_TYPE, TEXT_SCHEMA, REGISTER)
			}

			const records =
				typeof store.fetchCollection === 'function'
					? await store
							.fetchCollection(TEXT_TYPE, { _limit: 1 })
							.catch(() => [])
					: []
			this.text = disclosureTextFromRecord(firstRecord(records))
		},

		/**
		 * Open the edit form for the school's text, with a field per listed feature.
		 *
		 * @return {void}
		 */
		startEditingText() {
			this.textForm = disclosureTextForm(this.text, this.features)
			this.editingText = true
		},

		/**
		 * Save the school's text through OpenRegister's generic object endpoint;
		 * the schema refuses the write for anyone but an admin or compliance officer.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/ai-locality-guarantee/spec.md
		 */
		async saveText() {
			this.savingText = true
			try {
				const store = useObjectStore()
				const payload = disclosureTextPayload(this.textForm, this.text.id)
				const saved =
					typeof store.saveObject === 'function'
						? await store.saveObject(TEXT_TYPE, payload)
						: null
				this.text = disclosureTextFromRecord(
					saved ? { ...payload, ...saved } : payload,
				)
				this.editingText = false
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error('[LearniqAiProcessingDisclosure] saveText error', err)
			} finally {
				this.savingText = false
			}
		},

		/**
		 * A feature's display name from the composed list, or its slug.
		 *
		 * @param {string} slug The feature slug.
		 * @return {string} The name.
		 */
		featureName(slug) {
			const feature = this.features.find((item) => item.slug === slug)
			return (feature && feature.name) || slug
		},

		/**
		 * The translated label of a policy tier, for the read-only view.
		 *
		 * @param {string} tier The tier value.
		 * @return {string} The label.
		 */
		policyLabel(tier) {
			const option = this.policyOptions.find((item) => item.value === tier)
			return option ? option.label : tier
		},

		/**
		 * Load the SovereigntyPolicy singleton (the first object, or the
		 * schema default) into both the display and edit-form state.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-let-a-school-declare-an-ai-processing-locality-policy
		 */
		async loadPolicy() {
			const store = useObjectStore()
			this.registerPolicyType(store)

			const existing = firstRecord(await this.fetchPolicies(store))
			if (existing) {
				this.policy = policyFromRecord(existing)
			}

			this.policyForm = policyFormFrom(this.policy)
		},

		/**
		 * Register the SovereigntyPolicy object type when the store supports it.
		 *
		 * @param {object} store The object store.
		 * @return {void}
		 */
		registerPolicyType(store) {
			if (typeof store.registerObjectType === 'function') {
				store.registerObjectType(POLICY_TYPE, POLICY_SCHEMA, REGISTER)
			}
		},

		/**
		 * Read at most one SovereigntyPolicy; an empty list when the store
		 * cannot fetch or the read fails.
		 *
		 * @param {object} store The object store.
		 * @return {Promise<Array>|Array} The records.
		 */
		fetchPolicies(store) {
			return typeof store.fetchCollection === 'function'
				? store.fetchCollection(POLICY_TYPE, { _limit: 1 }).catch(() => [])
				: []
		},

		/**
		 * Load the server-composed disclosure payload (Hermiq features + AVG
		 * carrier + locality verdicts) from AiProcessingDisclosureController.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-compose-an-ai-processing-disclosure-a-school-can-hand-to-its-dpo
		 */
		async loadDisclosure() {
			try {
				const url = generateUrl('/apps/learniq/api/ai-processing-disclosure')
				const resp = await fetch(url, {
					headers: {
						'OCS-APIREQUEST': 'true',
						Accept: 'application/json',
					},
				})
				if (!resp.ok) {
					throw new Error(`disclosure fetch failed: ${resp.status}`)
				}
				const data = await resp.json()
				this.hermiqInstalled = !!data.hermiqInstalled
				this.features = Array.isArray(data.features) ? data.features : []
			} catch (err) {
				this.hermiqInstalled = false
				this.features = []
				// eslint-disable-next-line no-console
				console.error(
					'[LearniqAiProcessingDisclosure] loadDisclosure error',
					err,
				)
			}
		},

		/**
		 * Persist the edited policy tier/rationale via OpenRegister's generic
		 * object-create/update endpoint — no bespoke write controller.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-a-school-sets-its-locality-policy
		 */
		async savePolicy() {
			this.saving = true
			try {
				const store = useObjectStore()

				const payload = policyPayload(this.policyForm, this.policy.id)
				const saved = await this.storePolicy(store, payload)
				this.applySavedPolicy(saved, payload)

				// Re-fetch the composed disclosure so every feature's
				// policyCompliant verdict reflects the newly saved tier.
				await this.loadDisclosure()
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error(
					'[LearniqAiProcessingDisclosure] savePolicy error',
					err,
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Take a saved policy into the page state; nothing when the save
		 * returned no record.
		 *
		 * @param {object|null} saved The saved record.
		 * @param {object} payload The payload that was sent.
		 * @return {void}
		 */
		applySavedPolicy(saved, payload) {
			if (saved) {
				this.policy = policyFromSaved(saved, {
					id: this.policy.id,
					policy: payload.policy,
					rationale: payload.rationale,
				})
			}
		},

		/**
		 * Save the policy payload when the store supports it.
		 *
		 * @param {object} store The object store.
		 * @param {object} payload The policy payload.
		 * @return {Promise<object|null>|null} The saved record.
		 */
		storePolicy(store, payload) {
			return typeof store.saveObject === 'function'
				? store.saveObject(POLICY_TYPE, payload)
				: null
		},

		/**
		 * The CSS class for a feature's verdict badge. No badge ever renders
		 * the `compliant` (green) class unless `verified` is strictly true —
		 * the one rule this component exists to enforce.
		 *
		 * @param {object} feature A disclosure row.
		 * @return {string} One of `ai-processing-disclosure__badge--compliant`,
		 *                  `--violates`, or `--unverified`.
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-an-unverified-locality-never-renders-as-compliant
		 */
		badgeClass(feature) {
			if (feature.verified !== true) {
				return 'ai-processing-disclosure__badge--unverified'
			}
			return feature.policyCompliant === true
				? 'ai-processing-disclosure__badge--compliant'
				: 'ai-processing-disclosure__badge--violates'
		},

		/**
		 * The human-readable label matching badgeClass().
		 *
		 * @param {object} feature A disclosure row.
		 * @return {string} Translated label.
		 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-let-a-school-declare-an-ai-processing-locality-policy
		 */
		badgeLabel(feature) {
			if (feature.verified !== true) {
				return this.t('learniq', 'Unverified')
			}
			return feature.policyCompliant === true
				? this.t('learniq', 'Compliant')
				: this.t('learniq', 'Violates policy')
		},
	},
}
</script>

<style scoped lang="scss">
.ai-processing-disclosure {
	&__loading {
		margin: calc(var(--default-grid-baseline, 4px) * 8) auto;
	}

	&__intro {
		color: var(--color-text-maxcontrast);
	}

	&__field-label {
		display: block;
		font-weight: bold;
		margin: calc(var(--default-grid-baseline, 4px) * 3) 0
			calc(var(--default-grid-baseline, 4px) * 1);
	}

	&__rationale {
		width: 100%;
		min-height: 4em;
		margin-bottom: calc(var(--default-grid-baseline, 4px) * 3);
	}

	&__school-intro {
		white-space: pre-line;
	}

	&__contact {
		font-weight: bold;
	}

	&__contact-input {
		width: 100%;
		margin-bottom: calc(var(--default-grid-baseline, 4px) * 3);
	}

	&__actions {
		display: flex;
		gap: calc(var(--default-grid-baseline, 4px) * 2);
	}

	&__policy-tier {
		font-weight: bold;
	}

	&__meta {
		color: var(--color-text-maxcontrast);
		font-size: 0.9em;
		margin-top: calc(var(--default-grid-baseline, 4px) * 2);
	}

	&__no-features {
		color: var(--color-text-maxcontrast);
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th,
		td {
			text-align: left;
			padding: calc(var(--default-grid-baseline, 4px) * 2);
			border-bottom: 1px solid var(--color-border);
			vertical-align: top;
		}
	}

	&__badge {
		display: inline-block;
		padding: 2px calc(var(--default-grid-baseline, 4px) * 2);
		border-radius: var(--border-radius-pill, 16px);
		font-weight: bold;
		font-size: 0.85em;

		&--compliant {
			background-color: var(--color-success, #2b8a3e);
			color: var(--color-primary-text, #fff);
		}

		&--violates {
			background-color: var(--color-error, #c0392b);
			color: var(--color-primary-text, #fff);
		}

		&--unverified {
			background-color: var(--color-warning, #e0a100);
			color: var(--color-main-text, #000);
		}
	}

	&__evidence {
		margin: calc(var(--default-grid-baseline, 4px) * 1) 0 0;
		color: var(--color-text-maxcontrast);
		font-size: 0.85em;
	}
}
</style>
