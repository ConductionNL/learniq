<!--
  ItemAuthorView.vue
  Custom page component for the ItemAuthorView manifest page (type: custom).

  In-app QTI item editor supporting `choice` and `extendedText` interaction types.
  Other interaction types show an "editor coming soon" notice and suggest importing
  via QTI package.

  Features:
  - Edit title, interactionType, maxScore.
  - For `choice`: add/remove answer options; mark correct answer.
  - For `extendedText`: configure prompt only (no correctResponse — teacher scores).
  - Writes `qtiBody` (simplified QTI 2.1 XML) and `correctResponse` to the Item.
  - Loads existing Item data if a UUID is in the route.
  - When editing an existing item, links to ItemAnalysisView (p-value,
    item-total correlation, distractor bars — assessment-item-pools-and-analysis).

  Uses Options API + direct fetch calls (no custom Pinia store modules).

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
  @spec openspec/specs/assessment/spec.md#requirement-item-and-assessment-statistics-are-read-restricted-to-staff-roles
-->

<template>
	<div class="item-author lq-board-page">
		<!-- Loading -->
		<div v-if="loading" class="item-author__loading" aria-live="polite">
			<span class="icon-loading" aria-hidden="true" />
			<span>{{ t('learniq', 'Loading item…') }}</span>
		</div>

		<!-- Error -->
		<div v-else-if="error" class="item-author__error" role="alert">
			<span class="icon-error" aria-hidden="true" />
			<p>{{ error }}</p>
		</div>

		<!-- Saved -->
		<div
			v-else-if="saved"
			class="item-author__saved"
			role="status"
			aria-live="polite">
			<span class="icon-checkmark" aria-hidden="true" />
			<p>{{ t('learniq', 'Item saved successfully.') }}</p>
		</div>

		<template v-else>
			<header class="item-author__header">
				<CnPageHeader
					:title="
						id ? t('learniq', 'Edit item') : t('learniq', 'New item')
					" />
				<router-link
					v-if="id"
					class="item-author__analysis-link"
					:to="`/assessments/items/${id}/analysis`">
					{{ t('learniq', 'View item statistics') }}
				</router-link>
			</header>

			<CnDetailCard class="item-author__form">
				<!-- Title -->
				<div class="item-author__field">
					<label class="item-author__label" for="item-title">
						{{ t('learniq', 'Item title') }}
					</label>
					<input
						id="item-title"
						v-model="form.title"
						class="item-author__input"
						type="text"
						:placeholder="t('learniq', 'Enter item title…')" />
				</div>

				<!-- Interaction type -->
				<div class="item-author__field">
					<label class="item-author__label" for="item-type">
						{{ t('learniq', 'Interaction type') }}
					</label>
					<select
						id="item-type"
						v-model="form.interactionType"
						class="item-author__select">
						<option value="choice">
							{{ t('learniq', 'Multiple choice') }}
						</option>
						<option value="extendedText">
							{{ t('learniq', 'Essay (extended text)') }}
						</option>
						<option disabled value="textEntry">
							{{
								t(
									'learniq',
									'Text entry (editor coming soon — use QTI import)',
								)
							}}
						</option>
						<option disabled value="hotspot">
							{{
								t(
									'learniq',
									'Hotspot (editor coming soon — use QTI import)',
								)
							}}
						</option>
						<option disabled value="order">
							{{
								t(
									'learniq',
									'Order (editor coming soon — use QTI import)',
								)
							}}
						</option>
						<option disabled value="match">
							{{
								t(
									'learniq',
									'Match (editor coming soon — use QTI import)',
								)
							}}
						</option>
						<option disabled value="gapMatch">
							{{
								t(
									'learniq',
									'Gap match (editor coming soon — use QTI import)',
								)
							}}
						</option>
						<option disabled value="inlineChoice">
							{{
								t(
									'learniq',
									'Inline choice (editor coming soon — use QTI import)',
								)
							}}
						</option>
					</select>
				</div>

				<!-- Max score -->
				<div class="item-author__field">
					<label class="item-author__label" for="item-max-score">
						{{ t('learniq', 'Max score') }}
					</label>
					<input
						id="item-max-score"
						v-model.number="form.maxScore"
						class="item-author__input item-author__input--narrow"
						type="number"
						min="0"
						step="0.5" />
				</div>

				<!-- Prompt / stem -->
				<div class="item-author__field">
					<label class="item-author__label" for="item-prompt">
						{{ t('learniq', 'Question prompt / stem') }}
					</label>
					<textarea
						id="item-prompt"
						v-model="form.prompt"
						class="item-author__textarea"
						rows="4"
						:placeholder="t('learniq', 'Enter the question text…')" />
				</div>
			</CnDetailCard>

			<!-- Choice-specific: answer options -->
			<CnDetailCard
				v-if="form.interactionType === 'choice'"
				:title="t('learniq', 'Answer options')"
				class="item-author__choices">
				<ul class="item-author__choice-list">
					<li
						v-for="(choice, idx) in form.choices"
						:key="idx"
						class="item-author__choice-item">
						<input
							type="radio"
							name="correct-choice"
							:checked="form.correctChoiceIdx === idx"
							:aria-label="t('learniq', 'Mark as correct answer')"
							@change="form.correctChoiceIdx = idx" />
						<input
							v-model="choice.label"
							class="item-author__input"
							type="text"
							:aria-label="
								t('learniq', 'Text of option {n}', { n: idx + 1 })
							"
							:placeholder="
								t('learniq', 'Option {n}', { n: idx + 1 })
							" />
						<button
							class="item-author__remove-btn"
							:disabled="form.choices.length <= 2"
							:aria-label="t('learniq', 'Remove option')"
							@click="removeChoice(idx)">
							<span class="icon-close" aria-hidden="true" />
						</button>
					</li>
				</ul>
				<button class="button-vue" @click="addChoice">
					{{ t('learniq', 'Add option') }}
				</button>
				<p class="item-author__hint">
					{{
						t(
							'learniq',
							'Click the radio button to mark the correct answer.',
						)
					}}
				</p>
			</CnDetailCard>

			<!-- extendedText note -->
			<div
				v-else-if="form.interactionType === 'extendedText'"
				class="item-author__essay-note">
				<span class="icon-info" aria-hidden="true" />
				<p>
					{{
						t(
							'learniq',
							'Essay items have no automatic correct response — teachers score these manually. This item will require manual scoring before the AssessmentResult can be graded.',
						)
					}}
				</p>
			</div>

			<!-- Save button -->
			<div class="item-author__actions">
				<button
					class="button-vue button-vue--primary"
					:disabled="saving || !form.title"
					@click="saveItem">
					<span v-if="saving" class="icon-loading" aria-hidden="true" />
					{{ t('learniq', 'Save item') }}
				</button>
			</div>
			<p v-if="saveError" role="alert" class="item-author__error-inline">
				{{ saveError }}
			</p>
		</template>
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import {
	choicesFromQti,
	correctChoiceIndex,
	itemFormFields,
	promptFromQtiBody,
} from '../utils/itemAuthorForm.js'
import { buildItemXml } from '../utils/qtiItemXml.js'

export default {
	name: 'ItemAuthorView',
	components: { CnDetailCard, CnPageHeader },

	props: {
		/**
		 * Item UUID from :id route param (null when creating a new item).
		 */
		id: {
			type: String,
			default: null,
		},
	},

	data() {
		return {
			loading: false,
			saving: false,
			saved: false,
			error: null,
			saveError: null,
			/** @type {string|null} */
			itemBankId: null,
			form: {
				title: '',
				interactionType: 'choice',
				maxScore: 1,
				prompt: '',
				choices: [
					{ id: 'A', label: '' },
					{ id: 'B', label: '' },
					{ id: 'C', label: '' },
					{ id: 'D', label: '' },
				],

				correctChoiceIdx: 0,
			},
		}
	},

	watch: {
		id: {
			immediate: true,
			/**
			 * React to the route id prop changing by loading the item.
			 *
			 * @param {string} newId New item UUID
			 * @return {void}
			 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
			 */
			handler(newId) {
				if (newId) {
					this.loadItem(newId)
				}
			},
		},
	},

	methods: {
		/**
		 * Load an existing Item from OR.
		 *
		 * @param {string} itemId Item UUID
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
		 */
		async loadItem(itemId) {
			this.loading = true
			this.error = null

			try {
				const item = await this.fetchItem(itemId)
				this.applyItem(item)
			} catch (err) {
				this.reportLoadError(err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Show that the Item could not be loaded and log why.
		 *
		 * @param {Error} err The failure.
		 * @return {void}
		 */
		reportLoadError(err) {
			this.error = this.t('learniq', 'Failed to load item. Please try again.')
			// eslint-disable-next-line no-console
			console.error('[ItemAuthorView] loadItem error', err)
		},

		/**
		 * Read one Item from OR.
		 *
		 * @param {string} itemId Item UUID
		 * @return {Promise<object>} The stored Item, empty when the response holds none.
		 */
		async fetchItem(itemId) {
			const url = generateUrl(
				`/apps/openregister/api/objects/learniq/Item/${itemId}`,
			)
			const resp = await fetch(url, {
				headers: {
					'OCS-APIREQUEST': 'true',
					Accept: 'application/json',
				},
			})
			if (!resp.ok) throw new Error(`Item fetch failed: ${resp.status}`)

			const json = await resp.json()
			return json.object ?? json ?? {}
		},

		/**
		 * Seed the form from a stored Item.
		 *
		 * @param {object} item The stored Item.
		 * @return {void}
		 */
		applyItem(item) {
			const fields = itemFormFields(item)
			this.form.title = fields.title
			this.form.interactionType = fields.interactionType
			this.form.maxScore = fields.maxScore
			this.itemBankId = item.itemBankId ?? null

			// Extract prompt from qtiBody (strip XML).
			this.form.prompt = promptFromQtiBody(item.qtiBody)

			// Restore choices for choice interaction.
			if (item.interactionType === 'choice' && item.qtiBody) {
				this.restoreChoices(item)
			}
		},

		/**
		 * Restore the choices and the correct answer of a choice Item.
		 *
		 * @param {object} item The stored choice Item.
		 * @return {void}
		 */
		restoreChoices(item) {
			const parser = new DOMParser()
			const doc = parser.parseFromString(item.qtiBody, 'text/xml')
			const choices = choicesFromQti(doc)
			if (choices.length > 0) {
				this.form.choices = choices
			}

			const cr = item.correctResponse
			if (typeof cr === 'string') {
				this.form.correctChoiceIdx = correctChoiceIndex(
					this.form.choices,
					cr,
				)
			}
		},

		/**
		 * Add a new blank choice option.
		 *
		 * @return {void}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
		 */
		addChoice() {
			const nextId = String.fromCharCode(65 + this.form.choices.length)
			this.form.choices.push({ id: nextId, label: '' })
		},

		/**
		 * Remove a choice option by index.
		 *
		 * @param {number} idx Index to remove
		 * @return {void}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
		 */
		removeChoice(idx) {
			if (this.form.choices.length <= 2) return
			this.form.choices.splice(idx, 1)
			if (this.form.correctChoiceIdx >= this.form.choices.length) {
				this.form.correctChoiceIdx = 0
			}
		},

		/**
		 * Build the QTI 2.1 item XML body from the form values.
		 *
		 * @return {string} QTI 2.1 XML string
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
		 * @spec openspec/specs/assessment/spec.md#requirement-items-are-stored-as-qti-21-and-labelled-as-qti-21
		 */
		buildQtiBody() {
			const {
				interactionType,
				prompt,
				choices,
				correctChoiceIdx,
				title,
				maxScore,
			} = this.form

			return buildItemXml({
				identifier: `item-${Date.now()}`,
				title,
				interactionType,
				prompt,
				choices,
				correctChoiceIdx,
				maxScore,
			})
		},

		/**
		 * Save the item to OR (POST for new, PUT for existing).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-27
		 */
		async saveItem() {
			this.saving = true
			this.saveError = null
			this.saved = false

			const qtiBody = this.buildQtiBody()
			const correctResponse =
				this.form.interactionType === 'choice'
					? (this.form.choices[this.form.correctChoiceIdx]?.id ?? null)
					: null

			const payload = {
				title: this.form.title,
				interactionType: this.form.interactionType,
				qtiBody,
				correctResponse,
				maxScore: this.form.maxScore,
				lifecycle: 'draft',
			}

			if (this.itemBankId) {
				payload.itemBankId = this.itemBankId
			}

			const isEdit = Boolean(this.id)
			const url = isEdit
				? generateUrl(
						`/apps/openregister/api/objects/learniq/Item/${this.id}`,
					)
				: generateUrl('/apps/openregister/api/objects/learniq/Item')

			try {
				const resp = await fetch(url, {
					method: isEdit ? 'PATCH' : 'POST',
					headers: {
						'OCS-APIREQUEST': 'true',
						Accept: 'application/json',
						'Content-Type': 'application/json',
					},
					body: JSON.stringify(payload),
				})
				if (!resp.ok) throw new Error(`Save failed: ${resp.status}`)
				this.saved = true
			} catch (err) {
				this.saveError = this.t(
					'learniq',
					'Failed to save item. Please try again.',
				)
				// eslint-disable-next-line no-console
				console.error('[ItemAuthorView] saveItem error', err)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.item-author__loading,
.item-author__error {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
}

.item-author__header {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline, 8px) * 2);
}

.item-author__analysis-link {
	font-size: 0.9em;
	white-space: nowrap;
}

.item-author__field {
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
}

.item-author__label {
	display: block;
	font-weight: 500;
	margin-bottom: 4px;
}

.item-author__input,
.item-author__select,
.item-author__textarea {
	width: 100%;
	box-sizing: border-box;
	padding: 6px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 4px);
	font-family: inherit;
	font-size: inherit;
}

.item-author__input--narrow {
	width: 120px;
}

.item-author__textarea {
	resize: vertical;
}

.item-author__choice-list {
	list-style: none;
	padding: 0;
	margin-bottom: var(--default-grid-baseline, 8px);
}

.item-author__choice-item {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	margin-bottom: 4px;
}

.item-author__remove-btn {
	background: none;
	border: none;
	cursor: pointer;
	color: var(--color-text-maxcontrast);
	padding: 2px;
}

.item-author__remove-btn:hover {
	color: var(--color-error-text);
}

.item-author__hint {
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
	margin-top: 4px;
}

.item-author__essay-note {
	display: flex;
	gap: var(--default-grid-baseline, 8px);
	padding: var(--default-grid-baseline, 8px);
	background: var(--color-background-hover);
	border-radius: var(--border-radius, 4px);
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
}

.item-author__actions {
	margin-top: calc(var(--default-grid-baseline, 8px) * 3);
}

.item-author__error-inline {
	margin-top: var(--default-grid-baseline, 8px);
	color: var(--color-error-text);
	font-size: 0.9em;
}

.item-author__saved {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline, 8px);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
	color: var(--color-success-text);
}
</style>
