<!--
  CoursePackageImportView.vue
  Custom page component for the CoursePackageImportView manifest page (type: custom).

  Uploads an IMS Common Cartridge 1.3 (.imscc/.zip), Moodle backup (.mbz) or
  SCORM 1.2/2004 (.zip) course package via CoursePackageImportController, then renders the returned
  CoursePackageImportReport's entries table — the structural anti-Canvas
  promise: every source-package resource's outcome (imported/degraded/dropped)
  is shown, filterable, never a silent omission.

  Uses Options API + direct fetch calls (no custom Pinia store modules),
  same pattern as ItemAuthorView.vue.

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/specs/course-management/spec.md#requirement-course-package-frontend-is-declarative-with-one-named-custom-view-for-the-import-report
  @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md#task-3.1
  @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
  @spec openspec/specs/course-management/spec.md#requirement-nothing-is-extracted-until-the-teacher-confirms-one-file-on-the-review-page
-->

<template>
	<div class="course-package-import lq-board-page">
		<header class="course-package-import__header">
			<CnPageHeader :title="t('learniq', 'Import course package')" />
			<p class="course-package-import__intro">
				{{
					t(
						'learniq',
						'Upload an IMS Common Cartridge 1.3 (.imscc/.zip), a Moodle backup (.mbz) or a SCORM 1.2 or 2004 package (.zip). Every resource in the package is reported — imported, degraded, or dropped — nothing is silently lost.',
					)
				}}
			</p>
		</header>

		<!-- Upload form -->
		<CnDetailCard
			v-if="!report"
			:title="t('learniq', 'Upload a package')"
			class="course-package-import__upload">
			<label class="course-package-import__label" for="course-package-file">
				{{ t('learniq', 'Course package file') }}
			</label>
			<input
				id="course-package-file"
				ref="fileInput"
				class="course-package-import__file-input"
				type="file"
				accept=".imscc,.zip,.mbz"
				:disabled="uploading"
				@change="onFileSelected" />

			<p v-if="selectedFileName" class="course-package-import__selected">
				{{ t('learniq', 'Selected: {name}', { name: selectedFileName }) }}
			</p>

			<button
				class="button-vue button-vue--primary"
				:disabled="uploading || !selectedFile"
				@click="uploadPackage">
				<span v-if="uploading" class="icon-loading" aria-hidden="true" />
				{{
					uploading
						? t('learniq', 'Importing…')
						: t('learniq', 'Import package')
				}}
			</button>

			<p v-if="uploadError" role="alert" class="course-package-import__error">
				{{ uploadError }}
			</p>
		</CnDetailCard>

		<!-- Report -->
		<CnDetailCard v-else class="course-package-import__report">
			<div
				class="course-package-import__summary"
				:class="`course-package-import__summary--${report.lifecycle}`"
				role="status">
				<p class="course-package-import__summary-lifecycle">
					{{ lifecycleLabel }}
				</p>
				<p v-if="report.errorMessage" class="course-package-import__error">
					{{ report.errorMessage }}
				</p>
				<ul v-else class="course-package-import__counts">
					<li>
						{{
							t('learniq', '{n} imported', {
								n: report.resourcesImported,
							})
						}}
					</li>
					<li>
						{{
							t('learniq', '{n} degraded', {
								n: report.resourcesDegraded,
							})
						}}
					</li>
					<li>
						{{
							t('learniq', '{n} dropped', {
								n: report.resourcesDropped,
							})
						}}
					</li>
				</ul>
			</div>

			<!-- Outcome filter -->
			<div class="course-package-import__filter">
				<label class="course-package-import__label" for="outcome-filter">
					{{ t('learniq', 'Filter by outcome') }}
				</label>
				<select
					id="outcome-filter"
					v-model="outcomeFilter"
					class="course-package-import__select">
					<option value="all">
						{{ t('learniq', 'All resources') }}
					</option>
					<option value="imported">
						{{ t('learniq', 'Imported') }}
					</option>
					<option value="degraded">
						{{ t('learniq', 'Degraded') }}
					</option>
					<option value="dropped">
						{{ t('learniq', 'Dropped') }}
					</option>
				</select>
			</div>

			<!-- Entries table -->
			<table class="course-package-import__table">
				<thead>
					<tr>
						<th scope="col">{{ t('learniq', 'Title') }}</th>
						<th scope="col">{{ t('learniq', 'Resource type') }}</th>
						<th scope="col">{{ t('learniq', 'Outcome') }}</th>
						<th scope="col">{{ t('learniq', 'Target') }}</th>
						<th scope="col">{{ t('learniq', 'Reason') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="(entry, idx) in filteredEntries" :key="idx">
						<td>{{ entry.title }}</td>
						<td>{{ entry.resourceType }}</td>
						<td>
							<span
								:class="`course-package-import__badge course-package-import__badge--${entry.outcome}`">
								{{ entry.outcome }}
							</span>
						</td>
						<td>{{ entry.targetType || '—' }}</td>
						<td>{{ entry.reason || '—' }}</td>
					</tr>
					<tr v-if="filteredEntries.length === 0">
						<td colspan="5" class="course-package-import__empty">
							{{ t('learniq', 'No resources match this filter.') }}
						</td>
					</tr>
				</tbody>
			</table>

			<button class="button-vue" @click="reset">
				{{ t('learniq', 'Import another package') }}
			</button>
		</CnDetailCard>

		<!-- office-file-lesson-onboarding: Word and PowerPoint lessons from the
		     teacher's onboarding folder, confirmed one file at a time (D17). -->
		<LessonOnboardingPanel class="course-package-import__onboarding" />
	</div>
</template>

<script>
import { CnDetailCard, CnPageHeader } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import LessonOnboardingPanel from '../components/lesson/LessonOnboardingPanel.vue'
import {
	emptyImportState,
	entriesWithOutcome,
	pickedFileState,
	postImportFile,
} from '../utils/importUpload.js'

export default {
	name: 'CoursePackageImportView',

	components: {
		CnDetailCard,
		CnPageHeader,
		LessonOnboardingPanel,
	},

	data() {
		return {
			selectedFile: null,
			selectedFileName: '',
			uploading: false,
			uploadError: null,
			report: null,
			outcomeFilter: 'all',
		}
	},

	computed: {
		/**
		 * Human-readable lifecycle summary line.
		 *
		 * @return {string} Localised summary text.
		 * @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
		 */
		lifecycleLabel() {
			if (!this.report) return ''
			const labels = {
				succeeded: this.t(
					'learniq',
					'Import succeeded — every resource was imported.',
				),

				partial: this.t(
					'learniq',
					'Import completed with some resources degraded or dropped.',
				),

				failed: this.t('learniq', 'Import failed.'),
				running: this.t('learniq', 'Import in progress…'),
			}
			return labels[this.report.lifecycle] ?? this.report.lifecycle
		},

		/**
		 * Report entries filtered by the selected outcome.
		 *
		 * @return {Array<object>} Filtered entries.
		 * @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
		 */
		filteredEntries() {
			return entriesWithOutcome(this.report, this.outcomeFilter)
		},
	},

	methods: {
		/**
		 * Capture the selected file from the native file input.
		 *
		 * @param {Event} event The change event.
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
		 */
		onFileSelected(event) {
			Object.assign(this, pickedFileState(event))
		},

		/**
		 * Upload the selected package and render the resulting report.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
		 */
		async uploadPackage() {
			if (!this.selectedFile) return

			this.uploading = true
			this.uploadError = null

			const formData = new FormData()
			formData.append('file', this.selectedFile)

			try {
				this.report = await postImportFile(
					generateUrl(
						'/apps/learniq/api/course-management/course-package-import',
					),
					formData,
				)
			} catch (err) {
				this.uploadError = this.t(
					'learniq',
					'Failed to import the package. Please try again.',
				)
				// eslint-disable-next-line no-console
				console.error('[CoursePackageImportView] uploadPackage error', err)
			} finally {
				this.uploading = false
			}
		},

		/**
		 * Reset the view to upload another package.
		 *
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
		 */
		reset() {
			Object.assign(this, emptyImportState())
			if (this.$refs.fileInput) {
				this.$refs.fileInput.value = ''
			}
		},
	},
}
</script>

<style scoped>
.course-package-import__intro {
	color: var(--color-text-maxcontrast);
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
}

.course-package-import__label {
	display: block;
	font-weight: 500;
	margin-bottom: 4px;
}

.course-package-import__file-input {
	margin-bottom: var(--default-grid-baseline, 8px);
}

.course-package-import__selected {
	color: var(--color-text-maxcontrast);
	margin-bottom: var(--default-grid-baseline, 8px);
}

.course-package-import__error {
	color: var(--color-error-text);
	margin-top: var(--default-grid-baseline, 8px);
}

.course-package-import__summary {
	position: relative;
	padding: calc(var(--default-grid-baseline, 8px) * 2);
	border-radius: var(--border-radius, 4px);
	background: var(--color-background-hover);
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.course-package-import__summary--succeeded::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius, 4px);
	border-inline-start: 4px solid var(--color-success);
	pointer-events: none;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.course-package-import__summary--partial::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius, 4px);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.course-package-import__summary--failed::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius, 4px);
	border-inline-start: 4px solid var(--color-error);
	pointer-events: none;
}

.course-package-import__summary-lifecycle {
	font-weight: 600;
	margin-bottom: 4px;
}

.course-package-import__counts {
	display: flex;
	gap: calc(var(--default-grid-baseline, 8px) * 2);
	list-style: none;
	padding: 0;
	margin: 0;
}

.course-package-import__filter {
	margin-bottom: var(--default-grid-baseline, 8px);
	max-width: 260px;
}

.course-package-import__select {
	width: 100%;
	padding: 6px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 4px);
}

.course-package-import__table {
	width: 100%;
	border-collapse: collapse;
	margin-bottom: calc(var(--default-grid-baseline, 8px) * 2);
}

.course-package-import__table th,
.course-package-import__table td {
	text-align: left;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
}

.course-package-import__badge {
	display: inline-block;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill, 16px);
	font-size: 0.85em;
	font-weight: 600;
}

.course-package-import__badge--imported {
	background: var(--color-success);
	color: var(--color-success-text);
}

.course-package-import__badge--degraded {
	background: var(--color-warning);
	color: var(--color-warning-text);
}

.course-package-import__badge--dropped {
	background: var(--color-error);
	color: var(--color-error-text);
}

.course-package-import__onboarding {
	margin-top: calc(var(--default-grid-baseline, 4px) * 8);
	padding-top: calc(var(--default-grid-baseline, 4px) * 6);
	border-top: 1px solid var(--color-border);
}

.course-package-import__empty {
	text-align: center;
	color: var(--color-text-maxcontrast);
	padding: calc(var(--default-grid-baseline, 8px) * 2);
}
</style>
