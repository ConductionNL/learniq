<!--
  LessonPlayer.vue
  Custom page component for the LessonPlayer manifest page (type: custom).

  Bespoke lesson playback view. Renders the lesson content for a given
  course+lesson pair, with xAPI-instrumented progress tracking and
  next/previous navigation between lessons in the same course.

  course-authoring-ux: when contentType='text', renders lesson.blocks in
  order (richText/media/quiz/assignment/ltiTool), replacing the previously
  dead lesson.title/lesson.summary/lesson.content reads — those fields have
  never existed on the Lesson schema; the "text lesson" render path had no
  real data to display until this change gave contentType='text' an actual
  authoring surface (LessonComposer.vue) and a real rendering path.

  Talks only to OpenRegister's REST API:
    - GET /api/objects/learniq/Course/:courseId
    - GET /api/objects/learniq/Lesson/:lessonId
    - GET /api/objects/learniq/Material|Assessment|Assignment/:id (block references)
    - POST /api/objects/learniq/LessonProgress (record xAPI statements)

  Uses Options API + direct fetch calls (no custom Pinia store modules).

  SPDX-License-Identifier: EUPL-1.2
  Copyright (C) 2026 Conduction B.V.

  @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
-->

<template>
	<div class="lesson-player lq-board-page">
		<div v-if="loading" class="lesson-player__loading" aria-live="polite">
			<span class="icon-loading" aria-hidden="true" />
			<span>{{ t('learniq', 'Loading lesson…') }}</span>
		</div>

		<div v-else-if="error" class="lesson-player__error" role="alert">
			<NcEmptyContent
				:name="t('learniq', 'Lesson not found')"
				:description="error">
				<template #icon>
					<AlertCircleOutline />
				</template>
			</NcEmptyContent>
		</div>

		<div
			v-else-if="isLocked && !preview.active"
			class="lesson-player__locked"
			role="alert">
			<NcEmptyContent
				:name="t('learniq', 'This lesson is not available yet')"
				:description="lockedDescription">
				<template #icon>
					<LockOutline />
				</template>
				<template #action>
					<NcButton variant="secondary" @click="goBack">
						{{ t('learniq', 'Back to course') }}
					</NcButton>
				</template>
			</NcEmptyContent>
		</div>

		<article v-else class="lesson-player__content">
			<CnPageHeader
				v-if="lesson && lesson.name"
				:title="lesson.name"
				:breadcrumb="
					course && course.name ? { label: course.name } : null
				" />

			<NcNoteCard
				v-if="preview.active"
				type="info"
				class="lesson-player__preview">
				<p>
					{{ t('learniq', 'Preview: nothing you do here is recorded.') }}
				</p>
				<p v-if="isLocked">
					{{
						t('learniq', 'A learner sees this lesson locked: {reason}', {
							reason: lockedDescription,
						})
					}}
				</p>
				<NcTextField
					:modelValue="preview.score === null ? '' : String(preview.score)"
					type="number"
					:label="t('learniq', 'Simulated score')"
					@update:modelValue="setSimulatedScore" />
			</NcNoteCard>

			<CnDetailCard class="lesson-player__card">
				<section
					v-if="preview.active && (isLtiLesson || isCmi5Lesson)"
					class="lesson-player__placeholder">
					<NcEmptyContent
						:name="
							t(
								'learniq',
								'This content does not run in a preview, because it would record results.',
							)
						">
						<template #icon>
							<ApplicationOutline />
						</template>
					</NcEmptyContent>
				</section>

				<section v-else-if="isLtiLesson" class="lesson-player__lti">
					<div
						v-if="ltiLaunching"
						class="lesson-player__loading"
						aria-live="polite">
						<span class="icon-loading" aria-hidden="true" />
						<span>{{ t('learniq', 'Starting external tool…') }}</span>
					</div>

					<NcEmptyContent
						v-else-if="ltiError"
						:name="t('learniq', 'Could not start the external tool')"
						:description="ltiError">
						<template #icon>
							<AlertCircleOutline />
						</template>
						<template #action>
							<NcButton variant="secondary" @click="launchLti">
								{{ t('learniq', 'Try again') }}
							</NcButton>
						</template>
					</NcEmptyContent>

					<div
						v-else-if="
							ltiLaunch && ltiLaunch.launchMode === 'deep-linking'
						"
						class="lesson-player__lti-frame-wrap">
						<iframe
							:name="ltiFrameName"
							class="lesson-player__lti-frame"
							:title="t('learniq', 'External LTI tool')" />
					</div>

					<NcEmptyContent
						v-else-if="ltiLaunch"
						:name="t('learniq', 'External tool opened in a new tab')"
						:description="
							t('learniq', 'If nothing opened, use the button below.')
						">
						<template #icon>
							<ApplicationOutline />
						</template>
						<template #action>
							<NcButton variant="secondary" @click="launchLti">
								{{ t('learniq', 'Open tool again') }}
							</NcButton>
						</template>
					</NcEmptyContent>
				</section>

				<section v-else-if="isTextLesson" class="lesson-player__blocks">
					<div
						v-for="block in sortedBlocks"
						:key="block.blockId"
						class="lesson-player__block">
						<!-- richText -->
						<div
							v-if="block.type === 'richText'"
							class="lesson-player__block-richtext"
							v-html="renderBlockMarkdown(block.text)" />

						<!-- media -->
						<div
							v-else-if="block.type === 'media'"
							class="lesson-player__block-media">
							<p
								v-if="
									materialFor(block)
									&& isBlockedMaterial(materialFor(block))
								"
								class="lesson-player__block-media-missing">
								{{
									t(
										'learniq',
										'This material is not available in this course.',
									)
								}}
							</p>
							<template v-else-if="materialFor(block)">
								<p class="lesson-player__block-media-kind">
									{{ materialKindLabel(materialFor(block).kind) }}
								</p>
								<video
									v-if="
										materialFor(block).kind === 'video'
										&& materialFor(block).url
									"
									class="lesson-player__block-video"
									controls
									:src="materialFor(block).url">
									<track
										v-if="captionsFor(materialFor(block))"
										v-bind="captionsFor(materialFor(block))"
										default />
									{{ materialFor(block).title }}
								</video>
								<ul
									v-if="
										alternativesFor(materialFor(block)).length
										> 0
									"
									class="lesson-player__block-media-alternatives">
									<li
										v-for="alternative in alternativesFor(
											materialFor(block),
										)"
										:key="alternative.kind">
										<a
											:href="alternative.href"
											target="_blank"
											rel="noopener noreferrer">
											{{ alternative.label }}
										</a>
									</li>
								</ul>
								<a
									v-else-if="
										materialFor(block).kind === 'link'
										&& materialFor(block).url
									"
									:href="materialFor(block).url"
									target="_blank"
									rel="noopener noreferrer">
									{{ materialFor(block).title }}
								</a>
								<p v-else>
									{{ materialFor(block).title }}
								</p>
								<MaterialAttribution
									:material="materialFor(block)" />
							</template>
							<p v-else class="lesson-player__block-media-missing">
								{{
									t(
										'learniq',
										'Referenced material is unavailable.',
									)
								}}
							</p>
						</div>

						<!-- quiz -->
						<div
							v-else-if="block.type === 'quiz'"
							class="lesson-player__block-quiz">
							<p>
								{{
									assessmentFor(block)
										? assessmentFor(block).title
										: t('learniq', 'Quiz')
								}}
							</p>
							<NcButton
								variant="primary"
								:disabled="preview.active"
								@click="startQuiz(block)">
								{{ t('learniq', 'Start quiz') }}
							</NcButton>
						</div>

						<!-- assignment -->
						<div
							v-else-if="block.type === 'assignment'"
							class="lesson-player__block-assignment">
							<p>
								{{
									assignmentFor(block)
										? assignmentFor(block).title
										: t('learniq', 'Assignment')
								}}
							</p>
							<NcButton
								variant="secondary"
								@click="openAssignment(block)">
								{{ t('learniq', 'View assignment') }}
							</NcButton>
						</div>

						<!-- ltiTool -->
						<div
							v-else-if="block.type === 'ltiTool'"
							class="lesson-player__block-lti">
							<div
								v-if="
									blockLtiState[block.blockId]
									&& blockLtiState[block.blockId].launching
								"
								aria-live="polite">
								<span class="icon-loading" aria-hidden="true" />
								<span>{{
									t('learniq', 'Starting external tool…')
								}}</span>
							</div>
							<p
								v-else-if="
									blockLtiState[block.blockId]
									&& blockLtiState[block.blockId].error
								"
								role="alert">
								{{ blockLtiState[block.blockId].error }}
							</p>
							<NcButton
								v-else
								variant="secondary"
								@click="launchLtiForBlock(block)">
								{{ t('learniq', 'Open external tool') }}
							</NcButton>
						</div>
					</div>

					<p
						v-if="sortedBlocks.length === 0"
						class="lesson-player__block-empty">
						{{ t('learniq', 'This lesson has no content blocks yet.') }}
					</p>
				</section>

				<section v-else-if="isScorm12Lesson" class="lesson-player__scorm">
					<div
						v-if="scorm12.loading"
						class="lesson-player__loading"
						aria-live="polite">
						<span class="icon-loading" aria-hidden="true" />
						<span>{{ t('learniq', 'Loading SCORM package…') }}</span>
					</div>

					<NcEmptyContent
						v-else-if="scorm12.error"
						:name="t('learniq', 'Could not load the SCORM package')"
						:description="scorm12.error">
						<template #icon>
							<AlertCircleOutline />
						</template>
					</NcEmptyContent>

					<div v-else class="lesson-player__scorm-frame-wrap">
						<iframe
							v-if="scorm12.apiMounted"
							class="lesson-player__scorm-frame"
							:src="scorm12.contentUrl"
							:title="t('learniq', 'SCORM package')" />
					</div>
				</section>

				<section v-else-if="isCmi5Lesson" class="lesson-player__cmi5">
					<div
						v-if="cmi5.launching"
						class="lesson-player__loading"
						aria-live="polite">
						<span class="icon-loading" aria-hidden="true" />
						<span>{{ t('learniq', 'Starting cmi5 package…') }}</span>
					</div>

					<NcEmptyContent
						v-else-if="!cmi5.available"
						:name="
							t(
								'learniq',
								'cmi5 playback is not yet available for this lesson',
							)
						"
						:description="
							t(
								'learniq',
								'The cmi5 launch service for this lesson has not been enabled yet. Try again later.',
							)
						">
						<template #icon>
							<AlertCircleOutline />
						</template>
					</NcEmptyContent>

					<NcEmptyContent
						v-else-if="cmi5.error"
						:name="t('learniq', 'Could not start the cmi5 package')"
						:description="cmi5.error">
						<template #icon>
							<AlertCircleOutline />
						</template>
						<template #action>
							<NcButton variant="secondary" @click="launchCmi5">
								{{ t('learniq', 'Try again') }}
							</NcButton>
						</template>
					</NcEmptyContent>

					<div
						v-else-if="cmi5.launchUrl"
						class="lesson-player__cmi5-frame-wrap">
						<iframe
							class="lesson-player__cmi5-frame"
							:src="cmi5.launchUrl"
							:title="t('learniq', 'cmi5 package')" />
					</div>
				</section>

				<section v-else class="lesson-player__placeholder">
					<NcEmptyContent
						:name="t('learniq', 'Lesson content not available')"
						:description="
							t(
								'learniq',
								'This lesson does not yet have playable content. Author-tooling is delivered by the ItemAuthor view.',
							)
						">
						<template #icon>
							<BookOpenPageVariantOutline />
						</template>
					</NcEmptyContent>
				</section>

				<footer class="lesson-player__footer">
					<NcButton
						v-if="showManualCompleteAction"
						variant="primary"
						:disabled="
							manualCompletion.completed || manualCompletion.saving
						"
						@click="markLessonComplete">
						{{
							manualCompletion.completed
								? t('learniq', 'Completed')
								: t('learniq', 'Mark lesson complete')
						}}
					</NcButton>
					<p
						v-if="manualCompletion.error"
						class="lesson-player__manual-complete-error"
						role="alert">
						{{ manualCompletion.error }}
					</p>
					<div
						v-if="nextStep.checked"
						class="lesson-player__next-step"
						aria-live="polite">
						<NcButton
							v-if="nextStep.lessonId"
							variant="primary"
							@click="goToNextStep">
							{{
								t('learniq', 'Go to {lesson}', {
									lesson:
										nextStep.name || t('learniq', 'Next step'),
								})
							}}
						</NcButton>
						<p v-else>
							{{
								t(
									'learniq',
									'This is the last lesson of the course.',
								)
							}}
						</p>
					</div>
					<NcButton variant="secondary" @click="goBack">
						{{ t('learniq', 'Back to course') }}
					</NcButton>
				</footer>
			</CnDetailCard>
		</article>
	</div>
</template>

<script>
import {
	CnDetailCard,
	CnPageHeader,
	cnRenderMarkdown,
} from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcEmptyContent, NcNoteCard, NcTextField } from '@nextcloud/vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import ApplicationOutline from 'vue-material-design-icons/ApplicationOutline.vue'
import BookOpenPageVariantOutline from 'vue-material-design-icons/BookOpenPageVariantOutline.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import MaterialAttribution from '../components/openMaterial/MaterialAttribution.vue'
import { OPEN_MATERIAL_API } from '../services/openMaterial.js'
import { captionTrack } from '../utils/captionTrack.js'
import { buildCmi5LaunchUrl } from '../utils/cmi5Launch.js'
import { playerVisibleBlocks } from '../utils/lessonBlocks.js'
import { completionBelongsTo, currentEnrolment } from '../utils/lessonCompletion.js'
import {
	nextStepPath,
	previewFromQuery,
	previewQuery,
	writeHeaders,
} from '../utils/lessonPreview.js'
import { buildLtiLaunchForm, isLaunchForm } from '../utils/ltiLaunchForm.js'
import { mediaAlternatives } from '../utils/mediaAlternatives.js'
import { createScorm12Api } from '../utils/scorm12Runtime.js'

/**
 * Whether a cmi5 launch answer says the package cannot be played here: no
 * such launch (404) or no LRS behind it (503).
 *
 * @param {Response} res The launch response.
 * @return {boolean} True when cmi5 is unavailable.
 * @spec openspec/specs/course-management/spec.md
 */
function cmi5Unavailable(res) {
	return res.status === 404 || res.status === 503
}

/**
 * The objects a lesson's blocks reference: the block type, the block field
 * naming the object, its schema and the cache it is read into.
 */
const BLOCK_REFERENCES = [
	{ type: 'media', key: 'materialId', schema: 'Material', cache: 'materialsById' },
	{ type: 'quiz', key: 'assessmentId', schema: 'exam', cache: 'assessmentsById' },
	{
		type: 'assignment',
		key: 'assignmentId',
		schema: 'Assignment',
		cache: 'assignmentsById',
	},
]

/**
 * The text of a thrown value: its message, else the value itself.
 *
 * @param {Error|object|string} e What was thrown.
 * @return {string}
 */
function errorText(e) {
	return e?.message ?? String(e)
}

// learning-progress-and-analytics: contentTypes that do NOT emit xAPI
// statements and therefore need the learner self-serve manual-completion
// path (progress-tracking spec "Learners can self-report completion of
// non-xAPI content"). cmi5/scorm12/scorm2004 rely on the xAPI-sourced path
// (LessonProgressHandler); lti delegates to an external tool launch, which
// is a different render branch entirely (isLtiLesson) with no completion
// action of its own here.
const MANUAL_COMPLETION_CONTENT_TYPES = ['text', 'video', 'quiz']

export default {
	name: 'LessonPlayer',

	components: {
		CnDetailCard,
		CnPageHeader,
		NcEmptyContent,
		NcButton,
		AlertCircleOutline,
		ApplicationOutline,
		BookOpenPageVariantOutline,
		LockOutline,
		MaterialAttribution,
		NcNoteCard,
		NcTextField,
	},

	props: {
		/** Course UUID injected by CnAppRoot from the route :courseId param. */
		courseId: {
			type: String,
			required: true,
		},

		/**
		 * Lesson UUID injected by CnAppRoot from the route :lessonId param.
		 *
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-preview-as-learner/spec.md#requirement-preview-as-learner
		 */
		lessonId: {
			type: String,
			required: true,
		},
	},

	data() {
		return {
			loading: true,
			error: '',
			course: null,
			lesson: null,
			// LTI launch delegation state (contentType === 'lti').
			ltiLaunching: false,
			ltiError: '',
			ltiLaunch: null,
			ltiFrameName: 'learniq-lti-launch-frame',
			// learning-progress-and-analytics: manual (source: manual)
			// LessonCompletion self-report state for non-xAPI content types.
			manualCompletion: {
				checked: false,
				completed: false,
				saving: false,
				error: '',
			},

			// learniq#945: the learner's current Enrolment in this lesson's
			// course. Completion is judged against it, so a retake does not
			// start with the earlier enrolment's lessons already done.
			currentEnrolment: null,

			// adaptive-release-and-prerequisites: per-learner release-gate
			// decision from LessonReleaseController::status(). `available`
			// defaults true so a fetch failure never fails CLOSED and hides
			// content that was always meant to be open — best-effort, mirrors
			// checkExistingManualCompletion()'s own fail-open posture.
			releaseStatus: {
				checked: false,
				available: true,
				reason: '',
				availableAt: null,
			},

			// content-adaptive-next-step-and-preview: the lesson the next step
			// rules send this learner (or this preview) to, from
			// GET /api/lessons/{id}/next-step. Null lessonId: the last lesson.
			nextStep: {
				checked: false,
				lessonId: null,
				name: null,
			},

			// course-authoring-ux: referenced-object caches for block
			// rendering (contentType === 'text'), keyed by UUID.
			materialsById: {},
			/** Whether this course is paid or corporate, so NC material is not served. */
			commercialCourse: false,
			assessmentsById: {},
			assignmentsById: {},
			// Per-block LTI launch state, keyed by blockId — a lesson can
			// carry more than one ltiTool block (LtiToolPlacement.lessonId
			// is nullable, so multiple placements can target one Lesson),
			// so launch state cannot be a single shared object the way the
			// whole-lesson contentType='lti' branch uses.
			blockLtiState: {},

			// lesson-player-runtime (finding 5.6): SCORM 1.2 runtime state
			// (contentType === 'scorm12'). `apiMounted` gates rendering the
			// iframe only after window.API is assigned, so the SCO's own
			// findAPI() walk never races an unmounted shim.
			scorm12: {
				loading: true,
				error: '',
				contentUrl: '',
				apiMounted: false,
				completed: false,
			},

			// SCORM API shim instance, kept off `data` (Vue reactivity does not
			// need to track its internal Map) so it can be assigned to/deleted
			// from `window.API` directly in mounted/unmount hooks.
			scorm12Api: null,

			// cmi5 launch state (contentType === 'cmi5'). Degrades gracefully
			// (empty state, not a crash) while no cmi5 launch key is set up:
			// the launch endpoint then answers 503.
			cmi5: {
				launching: false,
				available: true,
				error: '',
				launchUrl: '',
			},
		}
	},

	computed: {
		/**
		 * The preview state from the route query (design D2): a preview is a
		 * mode of this player, `?preview=1&score=N`.
		 *
		 * @return {{active: boolean, score: number|null}}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-preview-as-learner/spec.md#scenario-a-teacher-walks-the-course-as-a-learner
		 */
		preview() {
			return previewFromQuery(this.$route?.query)
		},

		/**
		 * UUID of the learner's current Enrolment, or null (learniq#945).
		 *
		 * @return {string|null} The id.
		 * @spec openspec/specs/progress-tracking/spec.md#requirement-a-lesson-completion-belongs-to-one-enrolment
		 */
		currentEnrolmentId() {
			return this.currentEnrolment?.id ?? this.currentEnrolment?.uuid ?? null
		},

		/**
		 * True when this lesson's body is authored as blocks
		 * (contentType === 'text' — course-authoring-ux).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		isTextLesson() {
			return this.lesson?.contentType === 'text'
		},

		/**
		 * lesson.blocks sorted by order — the sequence LessonComposer.vue
		 * persists is trusted, but sort defensively so a manually-edited
		 * object still renders in the right sequence.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 * @spec openspec/specs/course-management/spec.md#scenario-notes-stay-out-of-the-player
		 */
		sortedBlocks() {
			// office-file-lesson-onboarding: teacher notes never render here.
			return playerVisibleBlocks(this.lesson?.blocks)
		},

		/**
		 * True when this lesson's content is an LTI 1.3 tool placement.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/course-management/spec.md#requirement-place-an-lti-1-3-tool-inside-a-lesson-via-a-dedicated-placement-object
		 */
		isLtiLesson() {
			return this.lesson?.contentType === 'lti'
		},

		/**
		 * True when this lesson's content is a SCORM 1.2 package
		 * (lesson-player-runtime, finding 5.6).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/course-management/spec.md#requirement-run-cmi5--xapi-natively-with-scorm-shim
		 */
		isScorm12Lesson() {
			return this.lesson?.contentType === 'scorm12'
		},

		/**
		 * True when this lesson's content is a cmi5 package
		 * (lesson-player-runtime, finding 5.6).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/course-management/spec.md#requirement-run-cmi5--xapi-natively-with-scorm-shim
		 */
		isCmi5Lesson() {
			return this.lesson?.contentType === 'cmi5'
		},

		/**
		 * True when this lesson's contentType does not emit xAPI statements
		 * and the learner should see a self-serve "Mark lesson complete"
		 * action, mirroring AssessmentResult's unrestricted self-serve create
		 * posture (progress-tracking spec).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/progress-tracking/spec.md#requirement-learners-can-self-report-completion-of-non-xapi-content
		 */
		showManualCompleteAction() {
			return MANUAL_COMPLETION_CONTENT_TYPES.includes(this.lesson?.contentType)
		},

		/**
		 * True once the release-status check has run and reported this
		 * lesson as unavailable to the current learner — renders the locked
		 * state instead of any content type (adaptive-release-and-prerequisites).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/course-management/spec.md#requirement-lesson-declares-per-learner-release-conditions
		 */
		isLocked() {
			return this.releaseStatus.checked && !this.releaseStatus.available
		},

		/**
		 * Human-readable locked-state description: the unmet-condition reason
		 * from the backend, plus a formatted unlock date when the gate is a
		 * drip delay.
		 *
		 * @return {string}
		 * @spec openspec/specs/course-management/spec.md#requirement-lesson-supports-drip-release-relative-to-each-learner-s-own-enrolment-date
		 */
		lockedDescription() {
			if (this.releaseStatus.reason) {
				return this.releaseStatus.reason
			}
			return this.t('learniq', 'This lesson is not yet available to you.')
		},
	},

	watch: {
		/**
		 * The router reuses this component when the next step button moves
		 * to another lesson of the course: start over for the new lesson.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-adaptive-path/spec.md#requirement-next-step-rules
		 */
		async lessonId() {
			this.clearScormApi()
			Object.assign(this.$data, this.$options.data.call(this))
			await this.loadLesson()
			await this.loadCommercialCourse()
		},
	},

	/**
	 * Load the Course + Lesson pair on mount for xAPI-instrumented playback.
	 *
	 * @return {Promise<void>}
	 * @spec openspec/specs/course-management/spec.md#requirement-course-module-lesson-hierarchy-in-openregister
	 */
	async mounted() {
		await this.loadLesson()
		await this.loadCommercialCourse()
	},

	/**
	 * Clear the SCORM API shim off `window` so a learner navigating between
	 * two SCORM lessons in the same SPA session never leaves a stale global
	 * behind (design.md Decision 1).
	 *
	 * @return {void}
	 * @spec openspec/changes/archive/2026-09-28-lesson-player-runtime/design.md#decision-1-scorm12runtimejs-is-a-factory-returning-a-plain-object-not-a-class-instance-mutating-window-itself
	 */
	beforeUnmount() {
		this.clearScormApi()
	},

	methods: {
		/**
		 * Whether this course is paid or corporate, as the server decides.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/open-learning-material/spec.md#scenario-non-commercial-material-is-flagged-in-a-paid-course
		 */
		async loadCommercialCourse() {
			try {
				const { data } = await axios.get(
					generateUrl(OPEN_MATERIAL_API + '/panel'),
					{ params: { courseId: this.courseId } },
				)
				this.commercialCourse = data?.commercialCourse === true
			} catch {
				this.commercialCourse = false
			}
		},

		/**
		 * @param {object} material A Material.
		 * @return {boolean} Whether NC material sits in a paid or corporate course.
		 * @spec openspec/specs/open-learning-material/spec.md#scenario-non-commercial-material-is-flagged-in-a-paid-course
		 */
		isBlockedMaterial(material) {
			return this.commercialCourse && material.nonCommercial === true
		},

		/**
		 * Load the Course + Lesson pair for xAPI-instrumented playback, then
		 * the release gate, the content-type runtime and the next step.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#requirement-course-module-lesson-hierarchy-in-openregister
		 */
		async loadLesson() {
			await this.fetchCourseAndLesson()

			if (this.lesson && !this.error) {
				// adaptive-release-and-prerequisites: MUST resolve before
				// rendering any contentType — checkReleaseStatus() itself never
				// throws (best-effort, see its own doc).
				await this.checkReleaseStatus()
			}

			if (this.isLocked && !this.preview.active) {
				// Locked: do not initiate the manual-completion check or the LTI
				// launch delegation call — the locked state renders instead of
				// any content-type renderer. A preview plays on (design D6).
				return
			}

			await this.openNextStepAndCompletion()
			await this.openContentRenderer()
			await this.openPackagePlayer()
		},

		/**
		 * Read the course and the lesson; a failure is the page's error.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md
		 */
		async fetchCourseAndLesson() {
			try {
				const [courseRes, lessonRes] = await Promise.all([
					fetch(
						generateUrl(
							'/apps/openregister/api/objects/learniq/Course/'
								+ this.courseId,
						),
					),
					fetch(
						generateUrl(
							'/apps/openregister/api/objects/learniq/Lesson/'
								+ this.lessonId,
						),
					),
				])
				this.assertCourseAndLessonRead(courseRes, lessonRes)
				this.course = await courseRes.json()
				this.lesson = await lessonRes.json()
			} catch (e) {
				this.error = e?.message ?? String(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Throw when the course or the lesson could not be read.
		 *
		 * @param {Response} courseRes The course read.
		 * @param {Response} lessonRes The lesson read.
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md
		 */
		assertCourseAndLessonRead(courseRes, lessonRes) {
			if (!courseRes.ok)
				throw new Error(
					this.t('learniq', 'Failed to load course (HTTP {status})', {
						status: courseRes.status,
					}),
				)
			if (!lessonRes.ok)
				throw new Error(
					this.t('learniq', 'Failed to load lesson (HTTP {status})', {
						status: lessonRes.status,
					}),
				)
		},

		/**
		 * Load the next step, and whether the lesson is already marked done.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md
		 */
		async openNextStepAndCompletion() {
			if (this.lesson && !this.error) {
				await this.loadNextStep()
			}

			if (this.showManualCompleteAction && !this.preview.active) {
				// Best-effort — checkExistingManualCompletion() catches its own
				// errors internally so a failed lookup never blocks the lesson
				// from rendering (the action simply defaults to "not completed").
				await this.checkExistingManualCompletion()
			}
		},

		/**
		 * Start the LTI tool of an LTI lesson and load the references of a
		 * text lesson's blocks.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md
		 */
		async openContentRenderer() {
			if (this.isLtiLesson && !this.preview.active) {
				await this.launchLti()
			}

			if (this.isTextLesson) {
				// Best-effort — a failed reference fetch degrades that one
				// block to its "unavailable" state rather than blocking the
				// whole lesson from rendering.
				await this.loadBlockReferences()
			}
		},

		/**
		 * Start the SCORM 1.2 runtime or the cmi5 package of a package lesson.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md
		 */
		async openPackagePlayer() {
			if (this.isScorm12Lesson) {
				this.initScorm12()
			}

			if (this.isCmi5Lesson && !this.preview.active) {
				await this.launchCmi5()
			}
		},

		/**
		 * Remove this player's SCORM API shim from `window`.
		 *
		 * @return {void}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-preview-as-learner/spec.md#requirement-preview-as-learner
		 */
		clearScormApi() {
			if (
				this.scorm12Api
				&& typeof window !== 'undefined'
				&& window.API === this.scorm12Api
			) {
				delete window.API
			}
		},

		/**
		 * Ask the server which lesson comes next for this learner, or for the
		 * preview's simulated score. Best-effort: a failed lookup shows no
		 * next step rather than blocking the lesson.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-adaptive-path/spec.md#scenario-a-learner-who-fails-is-sent-to-a-refresher
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-adaptive-path/spec.md#scenario-a-learner-who-passes-continues
		 */
		async loadNextStep() {
			try {
				const resp = await fetch(
					generateUrl(nextStepPath(this.lessonId, this.preview)),
					{
						headers: {
							'OCS-APIREQUEST': 'true',
							Accept: 'application/json',
						},
					},
				)
				if (!resp.ok) return
				const body = await resp.json()
				this.nextStep.lessonId = body?.nextLessonId ?? null
				this.nextStep.name = body?.nextLessonName ?? null
				this.nextStep.checked = true
			} catch {
				// Best-effort: no next step shown.
			}
		},

		/**
		 * Open the next lesson, keeping a preview a preview.
		 *
		 * @return {void}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-preview-as-learner/spec.md#scenario-a-teacher-walks-the-course-as-a-learner
		 */
		goToNextStep() {
			if (!this.nextStep.lessonId || !this.$router) return
			this.$router
				.push({
					name: 'LessonPlayer',
					params: {
						courseId: this.courseId,
						lessonId: this.nextStep.lessonId,
					},
					query: previewQuery(this.preview),
				})
				.catch(() => {})
		},

		/**
		 * Change the preview's simulated score and resolve the next step again.
		 *
		 * @param {string} value The score as typed.
		 * @return {Promise<void>}
		 * @spec openspec/changes/content-adaptive-next-step-and-preview/specs/content-preview-as-learner/spec.md#requirement-preview-as-learner
		 */
		async setSimulatedScore(value) {
			const score =
				value === '' || Number.isNaN(Number(value)) ? null : Number(value)
			await this.$router
				?.replace({ query: previewQuery({ active: true, score }) })
				.catch(() => {})
			await this.loadNextStep()
		},

		/**
		 * Navigate back to the parent course detail view.
		 *
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#requirement-course-module-lesson-hierarchy-in-openregister
		 */
		goBack() {
			if (this.$router) {
				this.$router
					.push({ name: 'CourseDetail', params: { id: this.courseId } })
					.catch(() => {})
			}
		},

		/**
		 * Fetch every object referenced by this lesson's blocks (Material
		 * for media blocks, Assessment for quiz blocks, Assignment for
		 * assignment blocks) so the block renderers below have data to
		 * show. ltiTool blocks resolve their placement lazily on click
		 * (launchLtiForBlock), mirroring the whole-lesson isLtiLesson path.
		 * Best-effort per reference — one failed fetch degrades only that
		 * block, never the whole lesson.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		async loadBlockReferences() {
			await Promise.all(
				BLOCK_REFERENCES.flatMap((reference) =>
					this.referencedIds(reference).map((id) =>
						this.fetchBlockReference(reference, id),
					),
				),
			)
		},

		/**
		 * The distinct ids one kind of block references, in block order.
		 *
		 * @param {{type: string, key: string}} reference The block type and its id field.
		 * @return {string[]}
		 */
		referencedIds(reference) {
			const ids = new Set()
			for (const block of this.sortedBlocks) {
				if (block.type === reference.type && block[reference.key]) {
					ids.add(block[reference.key])
				}
			}
			return [...ids]
		},

		/**
		 * Read one referenced object into its cache. Best-effort: a failed read
		 * leaves the block in its "unavailable" state.
		 *
		 * @param {{schema: string, cache: string}} reference The schema and the cache to fill.
		 * @param {string} id The object id.
		 * @return {Promise<void>}
		 */
		async fetchBlockReference(reference, id) {
			const target = this[reference.cache]
			try {
				const resp = await fetch(
					generateUrl(
						`/apps/openregister/api/objects/learniq/${reference.schema}/${id}`,
					),
					{
						headers: {
							'OCS-APIREQUEST': 'true',
							Accept: 'application/json',
						},
					},
				)
				if (!resp.ok) return
				const json = await resp.json()
				target[id] = json.object ?? json ?? {}
			} catch {
				// Best-effort — the block renders its "unavailable" state.
			}
		},

		/**
		 * Render a richText block's markdown as sanitised HTML.
		 *
		 * @param {string|null|undefined} text Markdown source.
		 * @return {string}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		renderBlockMarkdown(text) {
			return cnRenderMarkdown(text || '')
		},

		/**
		 * Resolve a media block's referenced Material, or null if not
		 * (yet) loaded.
		 *
		 * @param {object} block A media-type block.
		 * @return {object|null}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		materialFor(block) {
			return this.materialsById[block.materialId] ?? null
		},

		/**
		 * Resolve a quiz block's referenced Assessment, or null.
		 *
		 * @param {object} block A quiz-type block.
		 * @return {object|null}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		assessmentFor(block) {
			return this.assessmentsById[block.assessmentId] ?? null
		},

		/**
		 * Resolve an assignment block's referenced Assignment, or null.
		 *
		 * @param {object} block An assignment-type block.
		 * @return {object|null}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		assignmentFor(block) {
			return this.assignmentsById[block.assignmentId] ?? null
		},

		/**
		 * The captions track of a video material, or null when it names no
		 * captions file (WCAG 2.1 SC 1.2.2).
		 *
		 * @param {object} material The Material object.
		 * @return {object|null} The `<track>` attributes.
		 *
		 * @spec openspec/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-its-captions
		 */
		captionsFor(material) {
			return captionTrack(material, (lang) =>
				this.t('learniq', 'Captions ({language})', { language: lang }),
			)
		},

		/**
		 * The transcript and audio-described version of a material, as links
		 * (WCAG 2.1 SC 1.2.1, 1.2.3 and 1.2.5).
		 *
		 * @param {object} material The Material object.
		 * @return {Array<object>} The links, empty when it names none.
		 *
		 * @spec openspec/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-a-transcript-and-a-described-version
		 */
		alternativesFor(material) {
			return mediaAlternatives(material, {
				transcript: this.t('learniq', 'Transcript'),
				described: this.t('learniq', 'Version with audio description'),
			})
		},

		/**
		 * Human-readable label for a Material.kind value.
		 *
		 * @param {string} kind Material.kind value.
		 * @return {string}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		materialKindLabel(kind) {
			const labels = {
				slides: this.t('learniq', 'Slides'),
				reading: this.t('learniq', 'Reading'),
				video: this.t('learniq', 'Video'),
				scorm: this.t('learniq', 'SCORM package'),
				cmi5: this.t('learniq', 'cmi5 package'),
				lti: this.t('learniq', 'External tool'),
				link: this.t('learniq', 'Link'),
				document: this.t('learniq', 'Document'),
				other: this.t('learniq', 'File'),
			}
			return labels[kind] ?? kind
		},

		/**
		 * Navigate to TakeAssessmentView for a quiz block's referenced
		 * Assessment ("embeds the referenced Assessment's take-flow").
		 *
		 * @param {object} block A quiz-type block.
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		startQuiz(block) {
			if (this.$router && block.assessmentId && !this.preview.active) {
				this.$router
					.push({
						name: 'TakeAssessmentView',
						params: { assessmentId: block.assessmentId },
					})
					.catch(() => {})
			}
		},

		/**
		 * Navigate to AssignmentDetail for an assignment block's referenced
		 * Assignment ("a summary card linking to the referenced Assignment").
		 *
		 * @param {object} block An assignment-type block.
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		openAssignment(block) {
			if (this.$router && block.assignmentId) {
				this.$router
					.push({
						name: 'AssignmentDetail',
						params: { id: block.assignmentId },
					})
					.catch(() => {})
			}
		},

		/**
		 * Launch an ltiTool block's LtiToolPlacement — the same
		 * launch-delegation flow launchLti()/submitLtiLaunchForm() already
		 * use for the whole-lesson contentType='lti' branch
		 * (LessonPlayer.vue:238-298 at the time of writing), scoped to this
		 * one block's ltiToolPlacementId rather than lesson.contentRef, with
		 * PER-BLOCK state (blockLtiState) since a lesson may carry more than
		 * one ltiTool block.
		 *
		 * @param {object} block An ltiTool-type block.
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-renders-a-lesson-s-authored-blocks
		 */
		async launchLtiForBlock(block) {
			const placementId = block.ltiToolPlacementId
			if (!placementId) {
				this.blockLtiState[block.blockId] = {
					launching: false,
					error: this.t(
						'learniq',
						'This block has no LTI tool placement configured.',
					),
				}
				return
			}

			this.blockLtiState[block.blockId] = { launching: true, error: '' }

			try {
				const body = await this.requestLtiLaunch(placementId)
				this.blockLtiState[block.blockId] = { launching: false, error: '' }
				this.submitLtiLaunchForm(body)
			} catch (e) {
				this.blockLtiState[block.blockId] = {
					launching: false,
					error: e?.message ?? String(e),
				}
			}
		},

		/**
		 * Post a launch request with the request token (and the preview header
		 * in a preview).
		 *
		 * @param {string} path The app-relative launch path.
		 * @return {Promise<Response>} The response.
		 * @spec openspec/specs/course-management/spec.md
		 */
		postLaunch(path) {
			return fetch(generateUrl(path), {
				method: 'POST',
				headers: writeHeaders(this.preview, {
					requesttoken: window.OC?.requestToken ?? '',
				}),
			})
		},

		/**
		 * The body of a launch answer; a refusal throws the server's reason,
		 * else the given refusal message.
		 *
		 * @param {Response} res The launch response.
		 * @param {(status: number) => string} refusal The message for a refusal without a reason.
		 * @return {Promise<object>} The body.
		 * @spec openspec/specs/course-management/spec.md
		 */
		async launchBody(res, refusal) {
			const body = await res.json().catch(() => ({}))
			if (!res.ok) {
				throw new Error(body?.error || refusal(res.status))
			}
			return body
		},

		/**
		 * Ask integriq for the launch form of an LTI tool placement.
		 *
		 * @param {string} placementId The placement.
		 * @return {Promise<object>} The launch form.
		 * @spec openspec/specs/course-management/spec.md
		 */
		async requestLtiLaunch(placementId) {
			const res = await this.postLaunch(
				'/apps/learniq/api/lti-placements/' + placementId + '/launch',
			)
			const body = await this.launchBody(res, (status) =>
				this.t('learniq', 'Failed to start the tool (HTTP {status})', {
					status,
				}),
			)
			if (!isLaunchForm(body)) {
				throw new Error(
					this.t(
						'learniq',
						'Integriq returned an unexpected launch response.',
					),
				)
			}
			return body
		},

		/**
		 * Check whether the current learner already has a LessonCompletion
		 * for this lesson (fetch-all-then-filter convention, mirroring
		 * TakeAssessmentView.vue's checkExistingAttempt() — no field-filter
		 * query parameter is assumed to exist server-side). Best-effort: a
		 * failed lookup is swallowed so it never blocks the lesson from
		 * rendering; the action simply defaults to "not completed".
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/progress-tracking/spec.md#scenario-learner-marks-a-text-lesson-complete
		 */
		async checkExistingManualCompletion() {
			try {
				const learnerId = getCurrentUser()?.uid ?? ''
				if (!learnerId) return

				this.currentEnrolment = await this.loadCurrentEnrolment(learnerId)

				const results = await this.loadLessonCompletions(learnerId)
				if (results === null) return

				this.manualCompletion.completed = this.hasCurrentCompletion(
					results,
					learnerId,
				)
			} catch {
				// Best-effort — swallow, action defaults to "not completed".
			} finally {
				this.manualCompletion.checked = true
			}
		},

		/**
		 * The learner's LessonCompletions of this lesson, or null when the
		 * read is refused.
		 *
		 * @param {string} learnerId Nextcloud user id.
		 * @return {Promise<Array<object>|null>} The rows.
		 */
		async loadLessonCompletions(learnerId) {
			const resp = await fetch(this.lessonCompletionsUrl(learnerId), {
				headers: {
					'OCS-APIREQUEST': 'true',
					Accept: 'application/json',
				},
			})
			if (!resp.ok) return null
			const json = await resp.json()
			return json.results ?? json.objects ?? json ?? []
		},

		/**
		 * The list URL of the learner's completions of this lesson.
		 *
		 * @param {string} learnerId Nextcloud user id.
		 * @return {string}
		 */
		lessonCompletionsUrl(learnerId) {
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/lesson-completion',
			)
			const params = new URLSearchParams({
				learnerId,
				lessonId: this.lessonId,
				_limit: '100',
			})
			return `${url}?${params.toString()}`
		},

		/**
		 * Whether a row completes this lesson for this learner within the
		 * current enrolment. learniq#945: only a completion of the CURRENT
		 * enrolment counts, so a retake starts with this lesson open again.
		 *
		 * @param {Array<object>} results LessonCompletion rows.
		 * @param {string} learnerId Nextcloud user id.
		 * @return {boolean}
		 */
		hasCurrentCompletion(results, learnerId) {
			const existing = results.find(
				(row) =>
					row.learnerId === learnerId
					&& row.lessonId === this.lessonId
					&& completionBelongsTo(row, this.currentEnrolment),
			)
			return !!existing
		},

		/**
		 * The learner's current Enrolment in this lesson's course (newest
		 * active, else newest pending), or null.
		 *
		 * @param {string} learnerId Nextcloud user id.
		 * @return {Promise<object|null>} The enrolment.
		 * @spec openspec/specs/progress-tracking/spec.md#requirement-a-lesson-completion-belongs-to-one-enrolment
		 */
		async loadCurrentEnrolment(learnerId) {
			if (!this.courseId) return null
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/enrolment',
			)
			const params = new URLSearchParams({
				learnerId,
				courseId: this.courseId,
				_limit: '50',
			})
			const resp = await fetch(`${url}?${params.toString()}`, {
				headers: { 'OCS-APIREQUEST': 'true', Accept: 'application/json' },
			})
			if (!resp.ok) return null
			const json = await resp.json()
			return currentEnrolment(json.results ?? json.objects ?? [])
		},

		/**
		 * Resolve the current learner's release-gate decision for this
		 * lesson before rendering any content type (adaptive-release-and-
		 * prerequisites). Best-effort — a failed lookup is swallowed and
		 * defaults to `available: true` (fail-open, mirroring
		 * checkExistingManualCompletion()'s own posture) so a transient
		 * network error never hard-locks content that was always meant to
		 * be open.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#requirement-lesson-declares-per-learner-release-conditions
		 */
		async checkReleaseStatus() {
			try {
				const url = generateUrl(
					'/apps/learniq/api/lessons/' + this.lessonId + '/release-status',
				)
				const resp = await fetch(url, {
					headers: {
						'OCS-APIREQUEST': 'true',
						Accept: 'application/json',
					},
				})
				if (!resp.ok) return

				const body = await resp.json()
				this.releaseStatus.available = body?.available !== false
				this.releaseStatus.reason = body?.reason ?? ''
				this.releaseStatus.availableAt = body?.availableAt ?? null
			} catch {
				// Best-effort — swallow, defaults to available (fail-open).
			} finally {
				this.releaseStatus.checked = true
			}
		},

		/**
		 * Self-report completion of this (non-xAPI-instrumented) lesson —
		 * creates a LessonCompletion (source: manual) for the current
		 * learner, mirroring AssessmentResult's unrestricted self-serve
		 * create posture (progress-tracking spec).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/progress-tracking/spec.md#scenario-learner-marks-a-text-lesson-complete
		 */
		async markLessonComplete() {
			if (this.manualCompletion.completed || this.manualCompletion.saving)
				return

			if (this.preview.active) {
				// A preview records nothing (design D6): the screen changes only.
				this.manualCompletion.completed = true
				return
			}

			await this.saveManualCompletion()
		},

		/**
		 * Post the manual completion and keep its outcome on the screen.
		 *
		 * @return {Promise<void>}
		 */
		async saveManualCompletion() {
			this.manualCompletion.saving = true
			this.manualCompletion.error = ''

			try {
				await this.postManualCompletion()
				this.manualCompletion.completed = true
			} catch (e) {
				this.manualCompletion.error = errorText(e)
			} finally {
				this.manualCompletion.saving = false
			}
		},

		/**
		 * POST a LessonCompletion (source: manual) for the current learner.
		 *
		 * @return {Promise<void>}
		 * @throws {Error} When the server refuses it.
		 */
		async postManualCompletion() {
			const learnerId = getCurrentUser()?.uid ?? ''
			const url = generateUrl(
				'/apps/openregister/api/objects/learniq/lesson-completion',
			)
			const resp = await fetch(url, this.manualCompletionRequest(learnerId))
			if (!resp.ok) {
				throw this.completionRefused(resp.status)
			}
		},

		/**
		 * The error a refused manual completion shows.
		 *
		 * @param {number} status The HTTP status.
		 * @return {Error}
		 */
		completionRefused(status) {
			return new Error(
				this.t('learniq', 'Failed to mark lesson complete (HTTP {status})', {
					status,
				}),
			)
		},

		/**
		 * The POST that records a manual completion, with the preview headers.
		 *
		 * @param {string} learnerId Nextcloud user id.
		 * @return {object} The fetch options.
		 */
		manualCompletionRequest(learnerId) {
			return {
				method: 'POST',
				headers: writeHeaders(this.preview, {
					'OCS-APIREQUEST': 'true',
					Accept: 'application/json',
					'Content-Type': 'application/json',
				}),

				body: JSON.stringify(this.manualCompletionBody(learnerId)),
			}
		},

		/**
		 * The LessonCompletion a manual completion creates.
		 *
		 * @param {string} learnerId Nextcloud user id.
		 * @return {object} The body.
		 */
		manualCompletionBody(learnerId) {
			return {
				learnerId,
				lessonId: this.lessonId,
				courseId: this.courseId,
				enrolmentId: this.currentEnrolmentId,
				source: 'manual',
				completedAt: new Date().toISOString(),
				tenant_id: this.lesson?.tenant_id ?? this.course?.tenant_id ?? '',
			}
		},

		/**
		 * Delegate the LTI launch to the backend, which raises integriq's
		 * launch event and hands back its login initiation form (learniq never
		 * reads an LTI token). `lesson.contentRef` names the LtiToolPlacement
		 * UUID; the backend resolves it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#requirement-place-an-lti-1-3-tool-inside-a-lesson-via-a-dedicated-placement-object
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-delegates-the-lti-launch-to-integriq-through-a-typed-event
		 */
		async launchLti() {
			const placementId = this.lesson?.contentRef
			if (!placementId) {
				this.ltiError = this.t(
					'learniq',
					'This lesson has no LTI tool placement configured.',
				)
				return
			}

			this.ltiLaunching = true
			this.ltiError = ''
			this.ltiLaunch = null

			try {
				const body = await this.requestLtiLaunch(placementId)
				this.ltiLaunch = body
				this.$nextTick(() => this.submitLtiLaunchForm(body))
			} catch (e) {
				this.ltiError = e?.message ?? String(e)
			} finally {
				this.ltiLaunching = false
			}
		},

		/**
		 * Resolve `Lesson.contentRef` (an nc:files path, per the schema's own
		 * description) into a URL the browser can load in an iframe.
		 *
		 * Served by learniq's `GET /api/lessons/{lessonId}/package/{path}`
		 * (LessonPackageController), under the caller's read of the lesson.
		 * OpenRegister's per-object files download zips every file of the
		 * object and ignores `path`, so the SCO never loaded through it.
		 *
		 * @return {string}
		 * @spec openspec/specs/course-management/spec.md#scenario-a-single-sco-scorm-12-package
		 */
		resolveContentUrl() {
			// The package is unpacked under Learniq/<tenant>/<courseId>/scorm/ in the
			// importer's Files; learniq serves its files per lesson, so the SCO's
			// relative links (images, scripts, pages) resolve against the same route.
			const contentRef = String(this.lesson?.contentRef ?? '')
			const launch = contentRef.replace(
				/^\/?Learniq\/[^/]+\/[^/]+\/scorm\//,
				'',
			)
			return (
				generateUrl('/apps/learniq/api/lessons/{lessonId}/package/', {
					lessonId: this.lessonId,
				}) + launch.split('/').map(encodeURIComponent).join('/')
			)
		},

		/**
		 * Mount the SCORM 1.2 `window.API` shim and reveal the content iframe.
		 * Called once, from `mounted()`, when `isScorm12Lesson`.
		 *
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#scenario-a-scorm-12-packages-completion-status-produces-a-recognised-xapi-statement
		 */
		initScorm12() {
			if (!this.lesson?.contentRef) {
				this.scorm12.loading = false
				this.scorm12.error = this.t(
					'learniq',
					'This lesson has no SCORM package configured.',
				)
				return
			}

			const currentUser = getCurrentUser()
			this.scorm12Api = createScorm12Api({
				actorAccountName: currentUser?.uid ?? '',
				activityId: generateUrl('/apps/learniq/lessons/' + this.lessonId),
				onCompletion: (statement) => {
					this.scorm12.completed = true
					this.postXapiStatement(statement)
				},
			})
			window.API = this.scorm12Api

			this.scorm12.contentUrl = this.resolveContentUrl()
			this.scorm12.apiMounted = true
			this.scorm12.loading = false
		},

		/**
		 * POST an xAPI statement to learniq's LRS (`/api/lrs/statements`,
		 * cmi5-xapi-lrs-ingest). The server stamps the signed-in learner as
		 * `verified_actor_id`; the statement's own actor is never trusted.
		 * Failure is caught and logged, never surfaced as a blocking error
		 * over the lesson content itself (proposal Risk 2).
		 *
		 * @param {object} statement An xAPI statement object.
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#scenario-a-scorm-12-packages-completion-status-produces-a-recognised-xapi-statement
		 */
		async postXapiStatement(statement) {
			if (this.preview.active) {
				// A preview records nothing (design D6).
				return
			}

			try {
				const res = await fetch(
					generateUrl('/apps/learniq/api/lrs/statements'),
					{
						method: 'POST',
						headers: writeHeaders(this.preview, {
							'Content-Type': 'application/json',
							requesttoken: window.OC?.requestToken ?? '',
						}),
						body: JSON.stringify({
							...statement,
							lessonId: this.lessonId,
							courseId: this.courseId,
						}),
					},
				)
				if (!res.ok) {
					// eslint-disable-next-line no-console
					console.warn(
						'[LessonPlayer] xAPI statement POST failed (HTTP '
							+ res.status
							+ ')',
					)
				}
			} catch (e) {
				// eslint-disable-next-line no-console
				console.warn('[LessonPlayer] xAPI statement POST failed', e)
			}
		},

		/**
		 * Request a cmi5 launch and open the AU in an iframe. The endpoint
		 * (cmi5-xapi-lrs-ingest) answers 503 until an admin generates the
		 * cmi5 launch key; that, and a 404, render the "not yet available"
		 * empty state rather than a crash.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/course-management/spec.md#scenario-a-cmi5-lesson-gracefully-degrades-until-the-sibling-ingest-change-ships
		 */
		async launchCmi5() {
			if (!this.lesson?.contentRef) {
				this.cmi5.available = false
				return
			}

			this.cmi5.launching = true
			this.cmi5.error = ''
			try {
				const res = await this.postLaunch(
					'/apps/learniq/api/lessons/' + this.lessonId + '/cmi5-launch',
				)
				if (cmi5Unavailable(res)) {
					this.cmi5.available = false
					return
				}
				const body = await this.launchBody(res, (status) =>
					this.t(
						'learniq',
						'Failed to start the cmi5 package (HTTP {status})',
						{
							status,
						},
					),
				)
				this.cmi5.launchUrl = buildCmi5LaunchUrl(
					this.lesson.contentRef,
					body,
				)
			} catch (e) {
				this.cmi5.error = e?.message ?? String(e)
			} finally {
				this.cmi5.launching = false
			}
		},

		/**
		 * Submit integriq's LTI login initiation form in the browser: every
		 * field as a hidden input, with the form's method, in a new tab for
		 * launchMode='resource-link' and in the lesson frame for 'deep-linking'.
		 * Learniq reads none of the fields (content-lti-launch-through-integriq).
		 *
		 * @param {object} launch The {formActionUrl, method, fields, launchMode} response.
		 * @return {void}
		 * @spec openspec/specs/course-management/spec.md#requirement-lessonplayer-delegates-the-lti-launch-to-integriq-through-a-typed-event
		 */
		submitLtiLaunchForm(launch) {
			const form = buildLtiLaunchForm(document, launch, this.ltiFrameName)
			document.body.appendChild(form)
			form.submit()
			document.body.removeChild(form)
		},
	},
}
</script>

<style scoped>
.lesson-player__content {
	display: flex;
	flex-direction: column;
	gap: var(--cn-board-section-gap, 16px);
}

.lesson-player__loading,
.lesson-player__error,
.lesson-player__locked,
.lesson-player__placeholder {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	padding: 32px 16px;
}

.lesson-player__summary {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.lesson-player__body {
	line-height: 1.6;
}

.lesson-player__lti-frame-wrap {
	width: 100%;
	min-height: 480px;
}

.lesson-player__lti-frame {
	width: 100%;
	min-height: 480px;
	border: none;
}

.lesson-player__scorm-frame-wrap,
.lesson-player__cmi5-frame-wrap {
	width: 100%;
	min-height: 480px;
}

.lesson-player__scorm-frame,
.lesson-player__cmi5-frame {
	width: 100%;
	min-height: 480px;
	border: none;
}

.lesson-player__footer {
	margin-top: 32px;
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}

.lesson-player__manual-complete-error {
	color: var(--color-error-text);
	margin: 0;
	font-size: 0.9em;
}

.lesson-player__blocks {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

.lesson-player__block {
	line-height: 1.6;
}

.lesson-player__block-richtext :deep(p:first-child) {
	margin-top: 0;
}

.lesson-player__block-media,
.lesson-player__block-quiz,
.lesson-player__block-assignment,
.lesson-player__block-lti {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 4px);
}

.lesson-player__block-media-kind {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
	margin: 0;
}

.lesson-player__block-media-missing {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.lesson-player__block-video {
	max-width: 100%;
}

.lesson-player__block-media-alternatives {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 16px;
	margin: 8px 0 0;
	padding: 0;
	list-style: none;
}

.lesson-player__block-media-alternatives a {
	text-decoration: underline;
}

.lesson-player__block-empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>
