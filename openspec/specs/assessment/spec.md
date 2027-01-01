---
slug: assessment
title: Assessment — Tests, Exams, Item Banks, Proctoring
status: done
feature_tier: must
depends_on_adrs: [ADR-002, ADR-005, ADR-022, ADR-024, ADR-031]
created: 2026-05-12
updated: 2026-05-12
profiles: [toets-vo, tentamen-he, examen, certification-exam, formative-quiz]
replaces: [assessment-engine, proctoring]
---

# Assessment

## Purpose

Beyond hand-in assignments, institutions run **structured tests**: a vmbo `toets`, an HBO `tentamen`, a state `examen`, a certification `exam`, a formative `quiz`. These have an item bank, a scoring scheme, often a time limit, sometimes proctoring. No open-source Dutch assessment platform exists today (Cito / DiatOets / IEP are all proprietary); IMS **QTI 3.0** is the lock-in escape hatch. And the **EU AI Act** (Reg. 2024/1689) classifies online proctoring as high-risk AI — so proctoring must be a *pluggable provider*, never a hard dependency on one US vendor, and any AI-assisted flag-review must register in the `AiFeature` gate (ADR-005). This spec merges what were two separate Dutch stubs (`assessment-engine` + `proctoring`) into one capability: proctoring is *configuration on an Assessment*, not a standalone schema.

## What

- **Assessment** — a structured test: title, Course/Session/CurriculumPlan-component it belongs to, item list (referenced from an item bank, or inline QTI 3.0), `scoringScheme` (points / IRT / pass-mark), `timeLimitMinutes`, attempt policy (`maxAttempts`, `keepScore: best|last|average`), availability window, and an optional `x-proctoring` config block (`provider`, `lockdownBrowser`, `recordWebcam`, `flagReviewMode: manual|ai-assisted`).
- **Item** / **ItemBank** — QTI 3.0 assessment items (multiple-choice, fill-in, essay, hotspot, ordering…), grouped into reusable banks; import from QTI 2.x/3.0 packages and Common Cartridge.
- **AssessmentResult** — a learner's attempt: answers, auto-scored points, manual-scored points (for essay items), `lifecycle` (in-progress → submitted → graded), `proctoringSessionId`. Becomes a `GradeEntry` (see `grading`).
- **ProctoringSession** — created when an Assessment is proctored: provider session id, status, recorded artefacts (URLs only — bytes stay with the provider or in OR attachments), flagged events. Reviewed by an invigilator; a flag never auto-fails — it surfaces for human decision (EU AI Act Art. 14 human oversight).
- **`ProctoringProviderInterface`** — the one PHP seam: `startSession()`, `endSession()`, `fetchFlags()`. No bundled provider; adapters (ProctorU / Honorlock / a SURF-hosted option) implement it. AI-assisted flag review, if ever enabled, MUST be registered as an `AiFeature` with a DPO acknowledgement (ADR-005).

## User Stories

- As an item author, I want to import a QTI 3.0 package and reuse those items across multiple Assessments and cohorts.
- As a teacher, I want to compose an Assessment from an item bank with a time limit and a pass mark, attach it to a CurriculumPlan component, and have the result feed the grade.
- As an exam coordinator, I want to enable proctoring on an Assessment, pick the provider, and have learners' sessions recorded — without locking the institution to one vendor.
- As an invigilator, I want flagged proctoring events queued for my review, with the decision (allow / annul) recorded, never applied automatically.
- As a learner, I want auto-scored items marked instantly and to see which items a teacher still has to grade by hand.

## Acceptance Criteria

- GIVEN a QTI 3.0 package, WHEN an item author imports it, THEN the items appear in the chosen ItemBank and validate against QTI 3.0.
- GIVEN an Assessment with `maxAttempts=2` and `keepScore=best`, WHEN a learner submits two attempts, THEN the `GradeEntry` value is the higher of the two.
- GIVEN a proctored Assessment with `provider="X"`, WHEN a learner starts, THEN a `ProctoringSession` is created via the X adapter; provider X is *not* hard-coded anywhere — swapping the config to `provider="Y"` uses the Y adapter with no code change.
- GIVEN a proctoring flag is raised, WHEN the invigilator opens the review queue, THEN the flag is shown for a human decision; no result is altered until the invigilator records one.
- GIVEN an Assessment with essay items, WHEN auto-scoring runs, THEN the `AssessmentResult` lifecycle is `submitted` (not `graded`) until the teacher scores the essay items.

## Requirements

### Requirement: Persist Assessment domain objects in OpenRegister
The system MUST persist `Assessment`, `Item`, `ItemBank`, `AssessmentResult`, `ProctoringSession` as OpenRegister objects with `x-openregister-lifecycle` (AssessmentResult: in-progress → submitted → graded), `x-openregister-relations`, and `x-openregister-calculations` (AssessmentResult `autoScore`, `totalScore`, `passed`).

#### Scenario: Assessment objects persist in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the assessment schemas are registered in OpenRegister
- **WHEN** an `Assessment`, `Item`, `ItemBank`, `AssessmentResult`, or `ProctoringSession` is created
- **THEN** it is stored as an OpenRegister object carrying its `x-openregister-lifecycle`, `x-openregister-relations`, and `x-openregister-calculations` metadata (AssessmentResult moving in-progress → submitted → graded)

### Requirement: Proctoring is a pluggable provider
Proctoring via an external vendor MUST be a declared `x-proctoring.provider` config resolving to
`ProctoringProviderInterface`; the app MUST ship NO concrete external provider. A proctoring flag — from an
external provider or from native test mode — MUST NOT auto-alter a result (EU AI Act Art. 14). Native test
mode (see "Native test mode" below) is a separate, always-available, non-pluggable path and is not a
`ProvidesProctoring` implementation; the "no concrete provider" rule applies to the external-adapter seam
only.

#### Scenario: Proctoring resolves to a pluggable provider without auto-altering results
- **GIVEN** an Assessment with an `x-proctoring.provider` config and no concrete provider bundled in the app
- **WHEN** the config resolves the provider through `ProctoringProviderInterface` and a proctoring flag is
  raised
- **THEN** the configured adapter handles the session and the flag never auto-alters a result (EU AI Act
  Art. 14 human oversight)

<!-- @e2e exclude Pre-existing external-provider path, unchanged by this proposal; no scholiq DOM surface
     to drive without a live vendor adapter (the canonical assessment spec's own top-level note already
     excludes this seam as pure backend/PHP-interface). -->

#### Scenario: Native test mode does not require or resolve an external provider
- **GIVEN** an Assessment with `proctoring.nativeTestMode: true` and no `provider` set
- **WHEN** a learner starts the assessment
- **THEN** no `ProvidesProctoring` implementation is resolved or required, and the assessment proceeds using
  only Scholiq's built-in browser-JS hardening

<!-- @e2e exclude Negative assertion (no ProvidesProctoring resolved) verified by TakeAssessmentView.vue's
     init() branch logic — there is no PHP adapter call in the native-mode branch to observe absence of at
     runtime; a live vendor would be required to assert non-invocation against. -->

### Requirement: AI-assisted flag review requires DPO acknowledgement
Any AI-assisted flag review MUST be registered via the `AiFeature` schema with a DPO acknowledgement before it can be enabled (ADR-005); v1 ships with `flagReviewMode: manual` only — `ai-assisted` is a future, gated feature.

#### Scenario: AI-assisted flag review gated behind AiFeature DPO acknowledgement
@e2e exclude partly covered by tests/Unit/Lifecycle/AssessmentPublishGuardTest.php::testHermiqNotInstalledBlocksAiAssistedPublish and ::testFeatureNotDpoEnabledBlocksAiAssistedPublish (phpunit: publishing an ai-assisted assessment is refused without Hermiq or without the DPO-enabled feature) and ::testManualProctoringSkipsDpoAndLocalityChecks (manual review is not gated). The gate now reads Hermiq's feature register, not the AiFeature schema this scenario names.
- **GIVEN** an attempt to enable `flagReviewMode: ai-assisted`
- **WHEN** the feature is activated
- **THEN** it is blocked unless the AI-assisted review is registered via the `AiFeature` schema with a DPO acknowledgement (ADR-005); v1 permits only `flagReviewMode: manual`

### Requirement: Graded AssessmentResult emits a GradeEntry
A graded `AssessmentResult` MUST emit (or update) a `GradeEntry` for its CurriculumPlan component (consumed by `grading`).

#### Scenario: Graded result emits a GradeEntry
<!-- @e2e exclude covered by GradeRollupAssessmentResultTest::testAGradedResultCreatesAConceptEntryAndLinksIt (phpunit) -->
- **GIVEN** an `AssessmentResult` that reaches the `graded` lifecycle state
- **WHEN** the result is graded
- **THEN** a `GradeEntry` for its CurriculumPlan component is emitted or updated for consumption by the `grading` spec

### Requirement: Frontend is declarative with named custom views
The frontend MUST be declarative: `src/manifest.json` pages for Assessment/ItemBank index+detail; a custom `TakeAssessmentView` (the timed test-taking surface — genuine UI), `ItemAuthorView`, and `ProctoringReviewQueue` Vue components. No PHP CRUD controllers. The only PHP: `ProctoringProviderInterface` + the auto-scoring lifecycle handler (an ADR-031 "calculation engine above schema metadata" exception) + QTI import.

#### Scenario: Frontend is declarative with named custom views

@e2e exclude code-structure rule: the manifest declares the pages; each page's behaviour is its own scenario

- **GIVEN** the assessment app frontend
- **WHEN** the UI is composed
- **THEN** Assessment/ItemBank index+detail are declarative `src/manifest.json` pages and the only custom Vue views are `TakeAssessmentView`, `ItemAuthorView`, and `ProctoringReviewQueue`, with no PHP CRUD controllers (PHP limited to `ProctoringProviderInterface`, the auto-scoring lifecycle handler, and QTI import)

### Requirement: Native test mode provides browser-JS delivery hardening for low/mid-stakes assessments
When `Assessment.proctoring.nativeTestMode` is `true`, the system SHALL, without any external adapter:
present a pre-start screen to the learner stating in plain language what is logged (fullscreen exits, tab/
window focus loss, blocked navigation), what is never captured (no camera, no microphone, no page content
outside the assessment), and that this is deterrence rather than guaranteed prevention; request the browser
Fullscreen API when `lockdownBrowser: true`; and block/warn on back-navigation and tab close/reload when
`navigationLock: true`. The system MUST NOT request camera or microphone access, and MUST NOT perform any
biometric, gaze, or emotion inference, under native test mode — native test mode is out of EU AI Act
Annex III §3 scope precisely because it performs no such inference.

#### Scenario: Learner sees the native test-mode disclosure before starting
- **GIVEN** an Assessment with `proctoring.nativeTestMode: true`
- **WHEN** a learner opens `TakeAssessmentView` for that Assessment
- **THEN** a pre-start screen states what is logged, what is never captured, and that the mode deters rather
  than prevents circumvention, before any attempt is created
- **AND** the learner must actively choose to start before an `AssessmentResult` is created

<!-- @e2e tests/e2e/spec-coverage/secure-exam-test-mode.spec.ts -->

#### Scenario: Native test mode never captures camera or microphone
- **GIVEN** an Assessment with `proctoring.nativeTestMode: true`
- **WHEN** the learner takes the assessment
- **THEN** no camera or microphone permission is requested and no audio/video is captured at any point

<!-- @e2e exclude Negative code-absence assertion — no getUserMedia/mediaDevices call exists anywhere in
     TakeAssessmentView.vue (grep-verifiable); a live permission-prompt-absence check is flaky and
     browser/instance-dependent, not a stable e2e assertion. -->

### Requirement: Native test-mode events log into the existing ProctoringSession review queue
When native test mode is active, the system SHALL create a `ProctoringSession` (`provider:
"native-test-mode"`) scoped to the learner's `AssessmentResult`, and SHALL append fullscreen-exit,
tab/window-focus-loss, and blocked-navigation events to `ProctoringSession.flags[]` using the schema's
existing flag shape (`flagId`, `kind`, `occurredAt`, `severity`, `reviewDecision: "pending"`). These sessions
and flags SHALL appear, unmodified, in the existing `ProctoringReviewQueue` alongside externally-provided
proctoring sessions. A native test-mode flag MUST NOT auto-alter the associated `AssessmentResult` — only an
invigilator's decision, recorded through the existing review queue, changes a flag's `reviewDecision` (EU AI
Act Art. 14, same discipline as the external-provider path).

#### Scenario: A fullscreen exit is logged as a reviewable flag
<!-- @e2e exclude covered by tests/unit-js/takeAssessmentFlags.test.mjs 'leaving fullscreen appends a pending-review fullscreen-exit flag', 'no fullscreen listener is attached without lockdownBrowser' and 'the flag path never writes to the assessment result' (node unit test, npm run test:js-unit); the browser's fullscreenchange event itself is not drivable in a headless run -->
- **GIVEN** a learner taking an Assessment with `proctoring.nativeTestMode: true` and `lockdownBrowser: true`
- **WHEN** the learner exits fullscreen during the attempt
- **THEN** a `fullscreen-exit` flag with `reviewDecision: "pending"` is appended to the associated
  `ProctoringSession.flags[]`
- **AND** the flag never alters the `AssessmentResult`'s lifecycle, score, or `passed` value

#### Scenario: Native test-mode sessions appear in the existing review queue unchanged
- **GIVEN** a `ProctoringSession` created by native test mode with at least one pending flag
- **WHEN** an invigilator opens `ProctoringReviewQueue`
- **THEN** the session and its flags are listed exactly as an externally-provided session would be, and the
  invigilator's `allowed`/`annulled` decision is recorded the same way

<!-- @e2e tests/e2e/spec-coverage/secure-exam-test-mode.spec.ts -->

### Requirement: Single-attempt window guard prevents concurrent duplicate attempts
The system SHALL prevent a learner from having more than one non-terminal (`in-progress`) `AssessmentResult`
open concurrently for the same `Assessment`: before creating a new `AssessmentResult`, `TakeAssessmentView`
SHALL check for an existing `in-progress` result for the same learner and Assessment and resume it instead of
creating a duplicate. When a second browser tab or window attaches to an `Assessment` that already has an
active native test-mode session open in another tab on the same device, the system SHALL block that second
tab from proceeding and SHALL log a `concurrent-session-detected` flag on the associated `ProctoringSession`
when one exists.

#### Scenario: Reloading the assessment resumes the in-progress attempt instead of duplicating it

<!-- @e2e exclude covered by PortalAttemptServiceTest::testAnOpenAttemptIsResumedNotDuplicated (phpunit) -->
- **GIVEN** a learner has an `in-progress` `AssessmentResult` for an Assessment
- **WHEN** the learner reloads or reopens `TakeAssessmentView` for the same Assessment
- **THEN** the existing `in-progress` `AssessmentResult` is resumed and no second `AssessmentResult` is
  created

#### Scenario: A second tab on the same device is blocked and logged
- **GIVEN** a learner has an active native test-mode attempt open in one browser tab
- **WHEN** the learner opens the same Assessment in a second tab in the same browser
- **THEN** the second tab is blocked from rendering assessment items
- **AND** a `concurrent-session-detected` flag with `severity: "high"` is appended to the `ProctoringSession`
  for review
<!-- @e2e exclude a browser-storage lock with no screen of its own; covered by tests/unit-js/takeAssessmentFlags.test.mjs 'a second tab is blocked from the items and flagged when another tab holds a live lock' and 'a blocked second tab flags the attempt's session as concurrent, severity high' (node unit tests, npm run test:js-unit; seen red with the lock's freshness window set to zero) -->

### Requirement: An attempt starts only inside the availability window and with the access code
The server SHALL refuse to create an `AssessmentResult` (start an attempt) when the current time is before
the Assessment's `availableFrom` or after its `availableUntil`, evaluated live from the two dates rather
than from the stored `isAvailable` calculation. When the Assessment carries an `accessCode`, the server
SHALL refuse the create unless the same code is supplied with it, and SHALL NOT keep the supplied code on
the `AssessmentResult`. `Assessment.accessCode` SHALL be write-only, so no read returns it. The check runs
in `AssessmentAttemptGateListener` on OpenRegister's `ObjectCreatingEvent`, fails closed when the
Assessment cannot be read, and exempts Nextcloud admins and system context. `TakeAssessmentView` SHALL ask
the release-status endpoint first and show why a closed test cannot be started, or ask for the code.

#### Scenario: An attempt before the window opens is refused
- **GIVEN** an Assessment whose `availableFrom` is tomorrow
- **WHEN** an enrolled learner opens the take screen, or posts an `AssessmentResult` for it directly
- **THEN** no attempt is created and the learner is told the test is not open yet

<!-- @e2e exclude The refusal is a server-side create veto; AssessmentAttemptGateListenerTest asserts it
     (testAttemptBeforeWindowOpensIsRefused, testAttemptAfterWindowClosedIsRefusedEvenWithStaleIsAvailable)
     without needing a clock-shifted live instance. -->

#### Scenario: A test behind an access code needs the code
- **GIVEN** an Assessment with an `accessCode`
- **WHEN** a learner starts it without the code, or with a wrong one
- **THEN** no attempt is created
- **AND** with the right code the attempt is created and the code is not stored on it

<!-- @e2e exclude Asserted in tests/Unit/Listener/AssessmentAttemptGateListenerTest.php
     (testMissingAccessCodeIsRefused, testWrongAccessCodeIsRefused, testRightAccessCodeIsAcceptedAndCleared)
     and tests/Unit/Controller/LessonReleaseControllerTest.php
     (testAssessmentStatusReportsAccessCodeAndWindowReason). -->

### Requirement: A teacher scores open answers question by question and a finished attempt stays immutable
`AssessmentResult` SHALL NOT be `appendOnly`, because Open Register refuses every update on an append-only
schema, lifecycle transitions included, which made saving answers, `submit`, a manual score and `grade`
impossible. `AssessmentResultIntegrityListener` SHALL keep the attempt trustworthy instead, on Open
Register's `ObjectUpdatingEvent` and `ObjectDeletingEvent`: while `in-progress` only the learner changes the
attempt and cannot score it; once `submitted` the answers, auto scores and attempt fields are frozen and only
staff (a teacher or admin dashboard view) write `responses[].manualScore`, a number of zero or more, and fire
`grade`; a `graded` attempt is final apart from the GradeEntry back-link and a learner merge; a delete is
refused. Nextcloud admins and system context are exempt. `AssessmentScoringView` SHALL let a teacher take one
open question across every submitted attempt of an assessment, save the scores and grade the attempts whose
open questions are all scored.

#### Scenario: A teacher scores an essay and grades the attempt
- **GIVEN** a submitted attempt with an unscored essay answer
- **WHEN** a teacher opens Score open answers from the results list, enters a score and saves
- **THEN** the attempt's `manualScore` for that item is stored and the attempt can be graded
@e2e tests/e2e/assessment-scoring.spec.ts

#### Scenario: A finished attempt's answers cannot be changed
- **GIVEN** a submitted attempt
- **WHEN** the learner writes a score, or anyone changes an answer or an auto score, or deletes the attempt
- **THEN** the write is refused

<!-- @e2e exclude A server-side write veto; asserted in
     tests/Unit/Listener/AssessmentResultIntegrityListenerTest.php (testLearnerMayNotScoreTheirOwnSubmittedAttempt,
     testTeacherMayNotChangeTheAnswers, testTeacherMayNotChangeAnAutoScore, testAGradedAttemptIsFinal,
     testDeleteIsRefusedForNonAdmins). -->

### Requirement: Assessment results are read by the learner, their manager and the course's teachers
An `AssessmentResult` (the learner's answers and score) SHALL be readable by the learner who took it, the
learner's manager (`LearnerProfile.managerId`), the teachers of the assessment's course (the `teacherIds` of
the Assessment's cohort, or of every cohort of its course), and admins, and by nobody else. The rule SHALL
be expressed in the schema's `authorization` block, which OpenRegister enforces on every read and list;
`x-property-rbac` is not read by OpenRegister and is documentation only. Because an authorization `match`
compares a field on the object with the caller, `AssessmentResultAudience` (run by
`AssessmentAttemptGateListener` for every create it lets through) SHALL stamp `teacherIds` and `managerId`
on the result when it is created, overwriting any client value; when a lookup fails it
stamps an empty audience, which narrows rather than widens. The learner and the course's teachers MAY
update a result; only admins delete.

#### Scenario: A manager and a course teacher see a learner's result, a peer does not
<!-- @e2e exclude covered by AssessmentResultAudienceTest::testStampsTheCourseTeachersAndTheLearnersManager and ConditionalReadEntriesTest::testAManagerAndACourseTeacherSeeAResultAPeerDoesNot (phpunit) -->
- **GIVEN** a learner whose LearnerProfile names a manager, enrolled in a course whose cohort lists a teacher
- **WHEN** the learner takes and submits a test
- **THEN** the manager and the teacher each see the attempt in the assessment's results list
- **AND** another learner of the same course does not

### Requirement: Assessment declares which competencies it assesses, and Item carries competency tags for authoring

The `Assessment` object MUST support a `competencyIds` field (array of `format: uuid` `$ref: Competency`,
default `[]`) declaring which competencies a graded `AssessmentResult` for this assessment provides
evidence for, following the same shape as `Assignment.competencyIds`. The `Item` object MUST support the
same field for authoring/analytics purposes (cross-bank filtering by competency, alongside the existing
free-text `subjectTags`) — `Item.competencyIds` is NOT consumed by the `competency` capability's roll-up
in this change, because `AssessmentResult` produces one `GradeEntry` per attempt at `Assessment` grain,
not per `Item`; `Item.subjectTags` MUST remain unchanged. Both new fields MUST be additive and MUST NOT be
required.

#### Scenario: A published GradeEntry from an aligned Assessment feeds the competency roll-up

<!-- @e2e exclude Pure OpenRegister schema field; the roll-up behaviour is covered by the competency capability's PHPUnit CompetencyAttainmentRollupHandlerTest, not a scholiq DOM surface here. -->

- **GIVEN** an `Assessment` with `competencyIds` set to one `Competency` UUID
- **WHEN** a learner's `AssessmentResult` for that assessment is graded and its `GradeEntry` transitions to
  `published`
- **THEN** the `competency` capability's roll-up handler creates or updates a `CompetencyAttainment` row
  for that learner and competency

#### Scenario: An item author tags items by competency for cross-bank search without affecting grading
@e2e exclude partly covered by tests/Unit/Settings/AssessmentResultAndItemFieldsTest.php::testAnItemCarriesCompetencyIdsBesideItsSubjectTags (phpunit: Item declares competencyIds and subjectTags as two separate list fields that start empty). The cross-bank filter itself is not driven there.

- **GIVEN** an `Item` being authored in an `ItemBank`
- **WHEN** the author sets `competencyIds` alongside the existing `subjectTags`
- **THEN** both fields persist independently, and `competencyIds` is available for cross-bank filtering
  without being consumed by the `competency` roll-up

### Requirement: Assessment declares per-learner release conditions

The `Assessment` object MUST support a `releaseConditions` field: an array of condition objects, each with
a `kind` (`lesson-completed` | `assessment-min-score`), and — depending on `kind` — a `lessonId` (`$ref
Lesson`, cross-referencing the `course-management` capability's schema), an `assessmentId` (`$ref
Assessment`), and/or a `minScore` (number). The field MUST be additive (default `[]`) and AND-combined,
mirroring the `course-management` capability's equivalent `Lesson.releaseConditions` requirement exactly.
An `assessment-min-score` condition MUST be satisfied by a `graded` `AssessmentResult` for the referenced
`Assessment` and the evaluating learner whose summed item scores (`responses[].autoScore` falling back to
`responses[].manualScore`, summed across all items) meet or exceed `minScore`. This score sum MUST be
computed directly by `LessonReleaseEvaluator` at evaluation time — it MUST NOT depend on a `GradeEntry`
having been created or soft-published, since coupling per-learner release-gating to the grading capability's
soft-publish review workflow is out of scope for this requirement (a candidate follow-up, not a dependency).
`releaseConditions` gating is layered ON TOP of `Assessment`'s existing `availableFrom`/`availableUntil`
absolute window and its materialised `isAvailable` calculation (unchanged) — an `Assessment` is available to
a given learner only when both the absolute window and every listed `releaseConditions` entry are satisfied.
An `Assessment` with an empty/absent `releaseConditions` array is gated by the absolute window alone,
matching today's behaviour.

#### Scenario: An assessment is unavailable until a minimum score on a prior assessment is met

<!-- @e2e exclude covered by LessonReleaseEvaluatorTest::testUnmetAssessmentMinScoreConditionBlocks (phpunit) -->

- **GIVEN** an `Assessment` B with `releaseConditions: [{kind: "assessment-min-score", assessmentId: <Assessment A's id>, minScore: 60}]`
- **AND** a learner whose graded `AssessmentResult` for Assessment A sums to less than 60
- **WHEN** `LessonReleaseEvaluator` evaluates availability for that learner
- **THEN** it reports Assessment B as unavailable, naming the unmet minimum-score condition

#### Scenario: An assessment unlocks once the learner meets the minimum score on the prior assessment

<!-- @e2e exclude Score-summation verified by PHPUnit against LessonReleaseEvaluator; no distinct DOM surface beyond the Lesson scenarios already covering LessonPlayer's gating call. -->

- **GIVEN** the same `Assessment` B from the scenario above
- **AND** the learner's graded `AssessmentResult` for Assessment A now sums to 60 or more
- **WHEN** `LessonReleaseEvaluator` evaluates availability for that learner
- **THEN** it reports Assessment B as available (subject to its own absolute `availableFrom`/`availableUntil`
  window, unchanged)

### Requirement: Assessment supports drip release relative to each learner's own enrolment date

The `Assessment` object MUST support an `availableAfterDays` field: a nullable, non-negative integer
declaring the number of days after the learner's OWN `Enrolment.created` timestamp (for the assessment's
`courseId`) before the assessment becomes available to that learner, mirroring the `course-management`
capability's equivalent `Lesson.availableAfterDays` requirement exactly. `availableAfterDays` MUST NOT be
materialised as a schema-level calculated field, for the same reason `Lesson.availableAfterDays` cannot be:
the resolved per-learner instant differs per learner sharing the same `Assessment` row. When set, this gate
applies in addition to both the existing absolute `availableFrom`/`availableUntil` window and any
`releaseConditions` — an `Assessment` is available to a learner only once all three are satisfied.

#### Scenario: An assessment is locked until N days after the learner's own enrolment date, even within its absolute availability window

<!-- @e2e exclude covered by LessonReleaseEvaluatorTest::testAssessmentAbsoluteWindowBlocksEvenWhenDripElapsed, LessonReleaseEvaluatorTest::testAssessmentDripBlocksEvenWhenAbsoluteWindowOpen (phpunit) -->

- **GIVEN** an `Assessment` with `availableFrom` already in the past (its absolute window is open) and
  `availableAfterDays: 7`
- **AND** a learner whose `Enrolment` for the course was created 3 days ago
- **WHEN** `LessonReleaseEvaluator` evaluates availability for that learner
- **THEN** it reports the assessment as unavailable, naming the remaining drip delay (4 days), despite the
  absolute window already being open

### Requirement: Assessment supports a pooled random item draw as an alternative to a fixed item list
The system SHALL support `Assessment.itemSelectionMode` of `fixed` (existing behaviour — `itemRefs` is used
as-is) or `random-draw`. When `random-draw`, `Assessment.itemPoolConfig` MUST declare `itemBankId` (the
source `ItemBank`), `drawCount` (integer ≥ 1), and MAY declare `subjectTags` and/or
`difficultyMin`/`difficultyMax` to restrict the pool. The draw MUST be resolved only from `published`
`Item`s in the referenced bank matching the declared filters, and MUST include at most one `Item` per
`variantGroupId` in a single drawn set.

#### Scenario: A random-draw assessment draws the configured number of items from the filtered pool

<!-- @e2e exclude covered by AssessmentDrawResolverTest::testRandomDrawDrawsConfiguredCountFromFilteredPool (phpunit) -->

- **GIVEN** an `ItemBank` with 10 `published` items tagged `subjectTags: ["algebra"]` and an `Assessment`
  with `itemSelectionMode: random-draw`, `itemPoolConfig: {itemBankId, drawCount: 5, subjectTags:
  ["algebra"]}`
- **WHEN** a learner starts the assessment
- **THEN** exactly 5 items are drawn, each `published` and tagged `algebra`

#### Scenario: A drawn set never includes two items from the same variant group

<!-- @e2e exclude covered by AssessmentDrawResolverTest::testDrawnSetNeverIncludesTwoItemsFromTheSameVariantGroup (phpunit) -->

- **GIVEN** an `ItemBank` where items A and B share `variantGroupId: "v1"`
- **WHEN** a random draw resolves a set that would otherwise include both A and B
- **THEN** at most one of A or B is included in the drawn set

### Requirement: Per-attempt item-order and answer-option shuffle are independently configurable
`Assessment.shuffleItemOrder` and `Assessment.shuffleAnswerOptions` SHALL each be independently settable
booleans that apply regardless of `itemSelectionMode` (`fixed` or `random-draw`). When
`shuffleAnswerOptions` is true, the presented option order for a choice-bearing item MUST respect the QTI
3.0 `fixed` attribute on any `simpleChoice` that must not move.

#### Scenario: A learner taking a fixed-list assessment with shuffle enabled sees a permuted item order
- **GIVEN** an `Assessment` with `itemSelectionMode: fixed`, a 5-item `itemRefs` list, and
  `shuffleItemOrder: true`
- **WHEN** two different learners each start an attempt
- **THEN** `TakeAssessmentView` renders the 5 items for each learner, and the two learners' presented
  orders are independently resolved (not guaranteed identical)

<!-- @e2e tests/e2e/spec-coverage/assessment-item-pools-and-analysis.spec.ts -->

#### Scenario: A pinned distractor never moves when answer options shuffle

<!-- @e2e exclude covered by AssessmentDrawResolverTest::testFixedSimpleChoiceNeverMovesWhenAnswerOptionsShuffle (phpunit) -->

- **GIVEN** a choice item whose `qtiBody` marks one `simpleChoice` as `fixed`
- **WHEN** `shuffleAnswerOptions` is true and the item is drawn into an attempt
- **THEN** the fixed choice's position in `drawnItemRefs[].optionOrder` is unchanged relative to `qtiBody`'s
  declared order, while the other choices may be permuted

### Requirement: Every AssessmentResult persists a frozen, server-resolved snapshot of what was presented
The system SHALL populate `AssessmentResult.drawnItemRefs` (`{itemId, points, optionOrder}[]`) once, at
attempt creation, for every `AssessmentResult` regardless of `itemSelectionMode` or shuffle settings. Once
written, `drawnItemRefs` MUST NOT be recomputed or altered by any later process, so that a review or appeal
can reconstruct exactly what the learner saw independent of later edits to the `Assessment`, `ItemBank`, or
`Item` objects.

#### Scenario: The drawn snapshot survives a later edit to the source Assessment
<!-- @e2e exclude covered by AssessmentDrawResolverTest::testALaterUpdateEventLeavesTheDrawnSnapshotAlone (phpunit) -->
- **GIVEN** a learner's `AssessmentResult` with a populated `drawnItemRefs`
- **WHEN** the parent `Assessment`'s `itemRefs` or `itemPoolConfig` is edited afterward
- **THEN** the existing `AssessmentResult.drawnItemRefs` is unchanged

### Requirement: Item draw and shuffle resolution runs server-side and never trusts a client-supplied value
The system MUST resolve `AssessmentResult.drawnItemRefs` server-side only, via `AssessmentDrawResolver` (an
OpenRegister `ObjectCreatedEvent` listener, ADR-031 exception — the same trust boundary
`AssessmentScoringHandler` already enforces for `autoScore`), which MUST be the sole writer of the field. A
`drawnItemRefs` value supplied in the client's `AssessmentResult` create request MUST be ignored/overwritten,
not trusted.

#### Scenario: A client-supplied drawnItemRefs value is overwritten by the server-resolved draw
- **GIVEN** a crafted `AssessmentResult` create request that includes a `drawnItemRefs` value chosen by the
  client
- **WHEN** the object is created and `AssessmentDrawResolver` fires
- **THEN** the persisted `drawnItemRefs` reflects the server-side resolution, not the client-supplied value

<!-- @e2e exclude Negative-trust assertion requiring a crafted raw API request bypassing the normal UI
     flow and inspecting the persisted object server-side; covered by AssessmentDrawResolverTest
     (PHPUnit), consistent with how AssessmentScoringHandler's equivalent autoScore guarantee is verified
     (no DOM surface exists for "the server ignored what I sent"). -->

### Requirement: Publishing an Assessment requires a resolvable item source
`AssessmentPublishGuard`'s existing non-empty-`itemRefs` check MUST be extended: an `Assessment` with
`itemSelectionMode: random-draw` MAY publish instead when `itemPoolConfig.itemBankId` resolves to an
existing `ItemBank` that has at least `itemPoolConfig.drawCount` matching `published` `Item`s (after
applying `subjectTags`/`difficulty` filters and variant-group exclusivity — i.e. at least `drawCount`
*distinct variant groups* are available, not merely `drawCount` items that might collapse into fewer groups
after exclusivity is applied).

#### Scenario: A random-draw assessment with an insufficient pool cannot publish
- **GIVEN** an `Assessment` with `itemSelectionMode: random-draw` and `itemPoolConfig.drawCount: 10`, but
  its referenced `ItemBank` has only 6 matching `published` items
- **WHEN** the assessment's `publish` transition is attempted
- **THEN** the transition is blocked by `AssessmentPublishGuard`

<!-- @e2e exclude Lifecycle-guard rejection verified against the transition's return value/persisted
     lifecycle state; covered by an extended AssessmentPublishGuard PHPUnit test (mirrors the existing
     non-empty-itemRefs guard test shape), no DOM surface for a blocked transition's internal reason. -->

### Requirement: Per-item statistics are computed from graded results, gated by a minimum sample size
The system SHALL compute, per `(itemId, assessmentId)`, an `ItemStatistics` object from `graded`
`AssessmentResult`s referencing that item: `sampleSize`, `pValue` (proportion-correct), `itemTotalCorrelation`
(the corrected item-rest Pearson correlation — total score computed *excluding* the item's own
contribution), and, for choice-type items with a declared `correctResponse`, a `distractorAnalysis`
(per-option selection counts split by the top/bottom 27% scoring groups). `pValue`, `itemTotalCorrelation`,
and `distractorAnalysis` MUST be `null` (with `insufficientData: true`) when `sampleSize < 20`. This
computation MUST run in a PHP service (`ItemAnalysisService`) — it is not expressible via
`x-openregister-aggregations`, which supports only `count`/`sum`/`avg`/`min`/`max` over a single flat field
per matching row, not a group-by over elements of the nested `AssessmentResult.responses[]` array nor a
correlation/variance formula.

#### Scenario: An item's statistics remain null below the minimum sample

<!-- @e2e exclude covered by ItemAnalysisServiceTest::testItemStatisticsInsufficientDataBelowMinimumSample (phpunit) -->

- **GIVEN** an `Item` referenced by only 12 `graded` `AssessmentResult`s for a given `Assessment`
- **WHEN** `ItemStatistics` for that `(itemId, assessmentId)` is computed
- **THEN** `pValue`, `itemTotalCorrelation`, and `distractorAnalysis` are `null` and `insufficientData` is
  `true`

#### Scenario: An item's p-value and discrimination are computed once the minimum sample is met
- **GIVEN** an `Item` referenced by 25 `graded` `AssessmentResult`s for a given `Assessment`
- **WHEN** `ItemAnalysisRecomputeHandler` fires on the 25th result reaching `graded`
- **THEN** `ItemStatistics.pValue` reflects the proportion of respondents who scored full marks on the item,
  and `ItemStatistics.itemTotalCorrelation` reflects the Pearson correlation between the item's score vector
  and each respondent's item-excluded total score

<!-- @e2e exclude Statistical-formula correctness (p-value, corrected item-total correlation) requires a
     seeded fixture with known expected outputs; covered by ItemAnalysisServiceTest against hand-computed
     reference values, not a DOM assertion. -->

### Requirement: Per-assessment reliability (Cronbach's alpha) is computed with a minimum sample size
The system SHALL compute `AssessmentReliability.cronbachAlpha` for an `Assessment` from its `graded`
`AssessmentResult`s once `sampleSize ≥ 30` and the assessment has `≥ 2` items; below that,
`cronbachAlpha` is `null` and `insufficientData` is `true`. Both `ItemStatistics` and
`AssessmentReliability` carry no `x-openregister-lifecycle` and are fully derived — recomputed by
`ItemAnalysisRecomputeHandler`, never set directly by any client request.

#### Scenario: Reliability is null until 30 graded attempts exist

<!-- @e2e exclude covered by ItemAnalysisServiceTest::testReliabilityInsufficientDataBelowMinimumSample (phpunit) -->

- **GIVEN** an `Assessment` with 22 `graded` `AssessmentResult`s
- **WHEN** `AssessmentReliability` for that assessment is inspected
- **THEN** `cronbachAlpha` is `null` and `insufficientData` is `true`

### Requirement: A quality-threshold breach opens an ItemRevisionFlag routed to the exam board
The system SHALL create an `ItemRevisionFlag` (`open` lifecycle state) when an `ItemStatistics`
computation with `insufficientData: false` crosses a configured quality threshold (too-difficult, too-easy,
low-discrimination, or negative-discrimination), referencing the item and the triggering
`ItemStatistics`, unless an `open` flag for the same `(itemId, reason)` already exists. `ItemRevisionFlag`
creation MUST NOT alter the flagged `Item` automatically — it is a review signal, not an automatic
retirement. Its `x-openregister-notifications` recipients MUST be the `examboard` and `admin` groups (the
same groups the `exam-board` capability's `FraudCase` notifications already use).

#### Scenario: A low-discrimination item opens a flag for the exam board, without altering the item

<!-- @e2e exclude covered by ItemAnalysisRecomputeHandlerTest::testNegativeCorrelationOpensNegativeDiscriminationFlag, ItemAnalysisRecomputeHandlerTest::testTooDifficultyOpensDedupedFlagWithoutMutatingItem, AssessmentItemPoolsRegisterTest::testItemRevisionFlagShapeAndNotifications (phpunit) -->
- **GIVEN** an `ItemStatistics` computation with `sampleSize: 40` and `itemTotalCorrelation: -0.15`
- **WHEN** `ItemAnalysisRecomputeHandler` evaluates the thresholds
- **THEN** an `ItemRevisionFlag` (`open`, `reason: negative-discrimination`) is created, the `examboard`
  and `admin` groups are notified, and the flagged `Item`'s own fields are unchanged

#### Scenario: A resolved ItemRevisionFlag is reviewed through the standard flag queue
- **GIVEN** an `open` `ItemRevisionFlag`
- **WHEN** an `examboard` user opens its manifest-declared detail page and transitions it to `revised` or
  `dismissed`
- **THEN** the flag's lifecycle state updates and the review is recorded, using the same declarative
  list+detail surface `AttendanceFlag`/`BsaProgressFlag` already use

<!-- @e2e tests/e2e/spec-coverage/assessment-item-pools-and-analysis.spec.ts -->

### Requirement: Item and assessment statistics are read-restricted to staff roles
`ItemStatistics`, `AssessmentReliability`, and `ItemRevisionFlag` MUST carry `x-property-rbac` restricting
read access to `admin`/`teacher`/`examboard` roles, mirroring `AssessmentResult`'s existing property-level
RBAC. A learner MUST NOT be able to read an item's difficulty/discrimination statistics.

#### Scenario: A learner cannot read an item's psychometric statistics
- **GIVEN** a learner account with no `admin`/`teacher`/`examboard` role
- **WHEN** the learner requests an `ItemStatistics` object via the OpenRegister object API
- **THEN** the request is denied by RBAC

<!-- @e2e tests/e2e/spec-coverage/assessment-item-pools-and-analysis.spec.ts -->

### Requirement: Submission carries a plagiarism-check result landing spot

`Submission` MUST carry `plagiarismStatus` (enum: `not-requested`, `pending`, `completed`; default
`not-requested`), a nullable `plagiarismScore` (0.0–1.0), and a nullable `plagiarismCheckedAt` (date-time) —
the data-model landing spot for a `ProvidesPlagiarismCheck` provider's `getSimilarityScore()` result (finding
6.11). No provider implementation ships with this change; these fields exist so one can write its result
somewhere once configured.

#### Scenario: A Submission with no plagiarism check requested defaults to not-requested

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `Submission` created without explicit plagiarism fields
- **WHEN** the row is read
- **THEN** `plagiarismStatus` resolves to `"not-requested"` and `plagiarismScore`/`plagiarismCheckedAt` are
  null

#### Scenario: A completed check's score is stored in range

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `Submission` whose `Assignment.plagiarismProvider` is set
- **WHEN** a provider (out of scope for this change) writes `plagiarismStatus: "completed"`,
  `plagiarismScore: 0.12`, `plagiarismCheckedAt: <timestamp>`
- **THEN** the schema accepts a `plagiarismScore` value between 0.0 and 1.0 inclusive

### Requirement: GradeEntry records a method-test result per subject per block

`GradeEntry.sourceKind` MUST include `method-test` alongside its existing origins, and `GradeEntry` MUST
carry nullable `methodName` (the teaching method, e.g. "Wereld in Getallen", "Snappet") and `methodBlock`
(e.g. "blok 3") properties, populated only when `sourceKind` is `method-test` — finding 6.6 ("no method-test
model"; PO methodetoetsen scored per subject per block).

#### Scenario: A method-test mark carries its method and block
<!-- @e2e exclude covered by GradeEntryMethodTestMarkTest::testAMethodTestMarkCarriesItsMethodAndBlock (phpunit, reads the shipped schema) -->

- **GIVEN** a `GradeEntry` with `sourceKind: "method-test"`
- **WHEN** `methodName` and `methodBlock` are set
- **THEN** the entry is valid and distinguishable from every other `sourceKind` by those two fields being
  populated

#### Scenario: A non-method-test entry leaves methodName/methodBlock null

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `GradeEntry` with `sourceKind: "assignment-submission"` (or any non-`method-test` value)
- **WHEN** the row is read
- **THEN** `methodName` and `methodBlock` are null — the fields are additive and do not affect any existing
  source kind

### Requirement: ItemBankDetail exposes a QTI export action

`ItemBankDetail` MUST declare a header action that downloads the item bank's QTI 2.1 export package via the
already-built `GET /api/assessment/qti-export` route (finding 6.3 — the backend existed with no UI trigger).

#### Scenario: A coordinator exports an item bank as QTI

<!-- @e2e exclude covered by tests/Unit/Controller/QtiExportControllerTest.php::testThePackageDownloads and ::testRequestsWithoutAUserOrBankAreRefused, with tests/Unit/Manifest/ItemBankQtiExportActionTest.php::testTheItemBankPageOffersTheQtiExport (phpunit): the action navigates to the export route with the bank's id and the route answers a zip package as a download named after the bank; the contents of the package are the export service's and are not run here -->

- **GIVEN** an `ItemBank` with items
- **WHEN** a coordinator clicks the "Export QTI package" action on `ItemBankDetail`
- **THEN** a QTI 2.1 ZIP download begins (`item-bank_<id>_qti21.zip`), sourced from the existing `/api/assessment/qti-export` endpoint

### Requirement: AssessmentDetail surfaces exam accommodations

`AssessmentDetail` MUST include an `object-list` widget listing `ExamAccommodation` rows scoped to the
assessment being viewed (`filter: { assessmentId: "@objectId" }`) — finding 6.4 ("no proctoring/
accommodation surface on the assessment itself").

#### Scenario: A teacher sees a learner's approved accommodation on the assessment

- **GIVEN** an approved `ExamAccommodation` naming a specific `assessmentId`
- **WHEN** a teacher opens that `Assessment`'s detail page
- **THEN** the accommodation appears in the assessment's accommodations list
@e2e tests/e2e/assessment-detail-surfaces.spec.ts

### Requirement: AssessmentResult tracks referentieniveau

`AssessmentResult` MUST carry a nullable `referentieniveau` property (enum: `1F`, `1S`, `2F`, `2S`, `3F`,
`3S` — the standard Dutch referentieniveau taxonomy) so a learner's achieved reference level per attempt can
be tracked over time by querying their `AssessmentResult` history (finding 6.8).

#### Scenario: An AssessmentResult records the referentieniveau achieved
@e2e exclude covered by tests/Unit/Settings/AssessmentResultAndItemFieldsTest.php::testAnAssessmentResultRecordsTheReferentieniveauAchieved (phpunit: AssessmentResult declares referentieniveau as an optional field holding 1F, 1S, 2F, 2S, 3F and 3S). OpenRegister persists the saved value.

<!-- @e2e exclude covered by AssessmentResultReferentieniveauRegisterTest::testEveryStatutoryLevelIsAcceptedAndNoOtherOne and testAResultWithoutALevelIsValid (phpunit; they hold what the schema accepts, the save is OpenRegister's) -->

- **GIVEN** an `AssessmentResult` for a taal or rekenen assessment
- **WHEN** it is saved with `referentieniveau: "1F"`
- **THEN** the value is persisted and readable on that attempt

#### Scenario: A learner's referentieniveau history is visible over time
@e2e exclude partly covered by tests/Unit/Settings/AssessmentResultAndItemFieldsTest.php::testALearnersLevelHistoryNeedsNoSchemaBeyondTheResultsThemselves (phpunit: every result names its learner and keeps its own level, which is all the query needs). Reading them back over time is not driven there.

<!-- @e2e exclude covered by AssessmentResultReferentieniveauRegisterTest::testTheLevelSitsOnTheResultNextToTheLearner (phpunit; it holds that no new mechanism is declared, the learnerId query is OpenRegister's) -->

- **GIVEN** a learner with multiple `AssessmentResult` rows across different academic periods, each carrying
  a `referentieniveau`
- **WHEN** those rows are queried by `learnerId`
- **THEN** the progression of referentieniveau values over time is visible — no new schema or mechanism is
  needed beyond the existing append-only `AssessmentResult` history

### Requirement: Portal test requests are accepted only from portaliq's signed forward

`PortalAssessmentController` MUST verify the `X-Portal-Subject` assertion before any read, with
`PortalAssertionVerifier`: HS256 with portaliq's dedicated `jwt_signing_secret` (at least 16
characters), `use: assertion`, `iss: portaliq`, `exp` in the future, `iat` not in the future and a
non-empty `sub`. A request without a valid assertion MUST get 401 and register a failed attempt for
brute-force throttling. The claim `audience` MUST be `student`, else 403. The learner MUST be taken
only from the body's `learnerRef`, which portaliq stamps from the subject's own account; a request
without it MUST get 403. A `learnerRef` that names no active LearnerProfile, or a profile whose
Nextcloud account does not exist, MUST get 403 `not_available`. No Nextcloud session MUST be used
as a fallback. Every write MUST run as the pupil's own account through `ObjectService::runAs()`.

#### Scenario: A request without a valid assertion is refused

<!-- @e2e exclude Server-to-server receiver with no DOM surface; covered by PHPUnit PortalAssessmentControllerTest and PortalAssertionVerifierTest. -->

- **GIVEN** a request to any of the five endpoints
- **WHEN** the assertion is missing, forged, expired or a session token
- **THEN** the response is 401 `unauthorized` and nothing is read

#### Scenario: Another audience or a missing learner is refused
<!-- @e2e exclude covered by PortalAssessmentControllerTest::testAnotherAudienceOrNoLearnerIsForbidden (phpunit) -->

- **GIVEN** a valid assertion for audience `parent`, or a body without `learnerRef`
- **WHEN** it reaches an endpoint
- **THEN** the response is 403 `forbidden`

### Requirement: A portal attempt follows every test rule inside the endpoints

The portal endpoints MUST enforce, themselves, every rule a portal attempt is subject to, because
the attempt gate and the integrity listener exempt a caller without a Nextcloud user. `available`
MUST list only tests that are `published`, have no `proctoring` configuration, belong to a course or
cohort the pupil holds an active or pending Enrolment in, pass `LessonReleaseEvaluator` (window,
drip, release conditions) and have attempts left, plus any attempt in progress. `start` MUST refuse
with 403 `not_available` whatever `available` would not list, MUST refuse a missing or wrong access
code with 403 `access_code_required` or `access_code_wrong`, MUST resume an attempt in progress
instead of creating a second one, and MUST allow a new attempt only while the pupil's attempts are
fewer than `maxAttempts` (default 1). The deadline MUST be `startedAt + timeLimitMinutes × (1 +
p / 100)`, where `p` is the value of an approved or active `extra-time-percentage`
`ExamAccommodation` for the pupil, one for this test before a generic one. `answer` MUST save one
question at a time, only on the pupil's own attempt in progress, only for an item the attempt drew,
only in the shape the item's type takes, and MUST refuse with 409 `attempt_closed` after hand-in or
after the deadline plus 30 seconds. The first request that finds an attempt past that point MUST hand
it in. `submit` MUST fire the attempt's `submit` transition, so closed items are auto-scored, and
MUST refuse a second hand-in with 409.

#### Scenario: A test outside its window cannot be started

<!-- @e2e exclude covered by PortalAttemptServiceTest::testATestOutsideItsWindowIsNotAvailable (phpunit) -->

- **GIVEN** a published test whose `availableFrom` is tomorrow
- **WHEN** an enrolled pupil starts it through the portal
- **THEN** the response is 403 `not_available` and no attempt is created

#### Scenario: The access code is required

<!-- @e2e exclude covered by PortalAttemptServiceTest::testTheAccessCodeIsRequired (phpunit) -->

- **GIVEN** a test with an access code
- **WHEN** the pupil starts it without the code, or with a wrong one
- **THEN** the response is 403 `access_code_required` or `access_code_wrong`
- **AND** with the right code an attempt is created as the pupil, carrying the typed code for the attempt gate

#### Scenario: One attempt unless retakes are allowed

<!-- @e2e exclude covered by PortalAttemptServiceTest::testASecondAttemptIsRefusedWhenOnlyOneIsAllowed (phpunit) -->

- **GIVEN** a test with `maxAttempts: 1` and a handed-in attempt by this pupil
- **WHEN** the pupil starts it again
- **THEN** the response is 403 `not_available`

#### Scenario: Extra time moves the deadline

<!-- @e2e exclude covered by PortalAttemptServiceTest::testExtraTimeMovesTheDeadline (phpunit) -->

- **GIVEN** a 30 minute test and an active 25% extra-time accommodation for the pupil
- **WHEN** the pupil starts at 09:00
- **THEN** `deadlineAt` is 09:37:30 and the task shows 7.5 minutes of extra time

#### Scenario: Answers are saved per question and never after hand-in

<!-- @e2e exclude the after-deadline refusal needs the clock 30 seconds past a test's deadline, which a browser run cannot wait for or move; PHPUnit PortalAttemptServiceTest pins it with a fixed clock (save, unknown item, invalid response, after submit, after deadline). -->

- **GIVEN** an attempt in progress
- **WHEN** the pupil saves an answer to one drawn item
- **THEN** only that item's response changes, stored as `{value: …}` with no score
- **AND** after hand-in, or after the deadline plus 30 seconds, the save is refused with 409 `attempt_closed`

#### Scenario: Handing in scores the closed items

<!-- @e2e exclude covered by AssessmentScoringHandlerTest::testFindAllEntitiesAreReadAsRows (phpunit) -->

- **GIVEN** an attempt in progress with a correct multiple-choice answer
- **WHEN** the pupil hands it in
- **THEN** the `submit` transition runs as the pupil and the answer's `autoScore` is the item's points

### Requirement: A portal result is shown only once the teacher released it

`result` MUST answer `{released: false}` until the attempt is `graded` and, when it fed a
GradeEntry, that entry is `published` or `revised` with no `visibleFrom` in the future. Once
released it MUST return the total score, the maximum from the drawn points, `passed` (only for a
pass-mark test) and per item the prompt, the pupil's answer, the score and the maximum, and never a
correct answer.

#### Scenario: A graded attempt waits for the published grade

<!-- @e2e exclude covered by PortalResultReaderTest::testNothingIsShownBeforeRelease, PortalResultReaderTest::testAPublishedGradeReleasesTheResult (phpunit) -->

- **GIVEN** a graded attempt whose GradeEntry is still `concept`
- **WHEN** the pupil asks for the result
- **THEN** the response is `{released: false}`
- **AND** once the GradeEntry is published, the score and the per-item scores are returned

### Requirement: Auto scoring reads the stored answer shape

`AssessmentScoringHandler` MUST score a response stored as `{value: X}` (the shape
`TakeAssessmentView` and the portal store, and `ItemAnalysisService` and `AssessmentScoringView`
read) by comparing `X` with the item's correct response. A bare value MUST keep scoring as before.

#### Scenario: A wrapped correct answer earns its points
<!-- @e2e exclude covered by AssessmentScoringHandlerTest::testTheStoredValueShapeIsScored (phpunit) -->

- **GIVEN** a choice item worth 2 points with correct response `B`
- **WHEN** an attempt with `response: {value: "B"}` is handed in
- **THEN** its `autoScore` is 2

### Requirement: Every attempt carries a server-stamped learnerRef and assessment title

The attempt gate MUST stamp `AssessmentResult.learnerRef` (the LearnerProfile of `learnerId`,
preferring one not merged away) and `assessmentTitle` (the test's title) on every create it lets
through, overwriting client values, so the portal can list a pupil's attempts. A failed lookup MUST
stamp null and MUST NOT stop the create. Both properties MUST be `readOnly`.

#### Scenario: An attempt made in the app shows up in the portal

<!-- @e2e exclude PHPUnit AssessmentResultPortalStampTest and AssessmentAttemptGateListenerTest. -->

- **GIVEN** a pupil with LearnerProfile `lp-1`
- **WHEN** the pupil starts a test in the app, sending `learnerRef: "lp-2"`
- **THEN** the stored attempt carries `learnerRef: "lp-1"` and the test's title

### Requirement: Items are stored as QTI 2.1 and labelled as QTI 2.1

`Item.qtiBody` MUST hold QTI 2.1 item XML: the element names every reader in the app parses (`assessmentItem`, `responseDeclaration`, `choiceInteraction`, `simpleChoice`, `extendedTextInteraction`). Every writer MUST label that XML with the QTI 2.1 namespace `http://www.imsglobal.org/xsd/imsqti_v2p1`: the item editor, the Moodle quiz mapper, and the exporter. Descriptions in the register, the import dialog and the export package MUST name QTI 2.1 wherever they describe what is stored, and MUST NOT claim QTI 3.0. Importing QTI 2.x and Common Cartridge packages stays required; the importer stores the item XML as found.

<!-- Previous behaviour: the requirement said items are canonically QTI 3.0 and converted on import. No
     conversion existed: every writer produced QTI 2.1 markup under the QTI 3.0 namespace, and every reader
     parses 2.1 element names only. Reading real QTI 3.0 markup (qti-assessment-item, qti-simple-choice) is
     out of scope for grading-defects-from-example-sets. -->

#### Scenario: The editor writes and labels QTI 2.1
<!-- @e2e exclude covered by tests/unit-js/qtiItemXml.test.mjs 'a choice item is QTI 2.1 markup in the QTI 2.1 namespace' (node unit test, npm run test:js-unit; ItemAuthorView builds qtiBody with buildItemXml) -->

- **GIVEN** an item author saves a choice item in the item editor
- **WHEN** the Item is stored
- **THEN** its `qtiBody` root is `assessmentItem` in the namespace `http://www.imsglobal.org/xsd/imsqti_v2p1`
- **AND** its options are `simpleChoice` elements

#### Scenario: A Moodle quiz question becomes a QTI 2.1 item

<!-- @e2e exclude covered by MoodleQuizQuestionMapperTest::testAMappedQuestionIsLabelledQti21 (phpunit) -->

- **GIVEN** a Moodle multiple-choice question in a course package
- **WHEN** the question is mapped to an Item
- **THEN** its `qtiBody` carries the QTI 2.1 namespace and `simpleChoice` options

### Requirement: ItemBank exports its items as a QTI 2.1 package

The system MUST support exporting an `ItemBank` and its `Item`s as a QTI 2.1 package: a ZIP containing an `imsmanifest.xml` that declares QTI 2.1 (`imsqti_v2p1` namespace, resource type `imsqti_item_xmlv2p1`) and one `assessmentItem` XML per `Item`. The exporter MUST wrap the stored `qtiBody` rather than re-deriving it from `interactionType`/`correctResponse`, so export fidelity is not limited by the import-side interaction-type parsing gap. The one rewrite allowed is the label: an item stored with the old hybrid label (QTI 2.1 elements under the QTI 3.0 namespace `http://www.imsglobal.org/xsd/imsqtiasi_v3p0`) MUST be exported with the QTI 2.1 namespace, and nothing else in its XML may change. The export MUST be usable independently of course-package export and MUST be the same code path `course-management`'s course export calls for embedded assessment items.

#### Scenario: Exporting an ItemBank produces a QTI 2.1 package

<!-- @e2e exclude covered by QtiExportServiceTest::testThePackageDeclaresQti21 (phpunit) -->

- **GIVEN** an `ItemBank` containing `Item`s of mixed `interactionType`
- **WHEN** an authorised user exports the `ItemBank`
- **THEN** the ZIP's `imsmanifest.xml` declares QTI 2.1 and references one `assessmentItem` XML per `Item`
- **AND** each item XML is that item's stored `qtiBody`

#### Scenario: An item stored under the old label is exported with the QTI 2.1 namespace

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** an Item whose `qtiBody` is `assessmentItem` markup in the namespace `http://www.imsglobal.org/xsd/imsqtiasi_v3p0`
- **WHEN** its ItemBank is exported
- **THEN** the exported item XML carries `http://www.imsglobal.org/xsd/imsqti_v2p1`
- **AND** the rest of the XML equals the stored `qtiBody`

#### Scenario: Export fidelity is not limited by the import-side parsing gap

<!-- @e2e exclude Verifies a data-fidelity property (stored qtiBody is exported byte-for-byte regardless of
     interactionType) via PHPUnit comparing the exported XML to the stored qtiBody; no DOM surface for XML
     byte-equality. -->

- **GIVEN** an `Item` whose `interactionType` was imported with the "raw qtiBody preserved, correctResponse pending a future parser extension" degradation
- **WHEN** that `Item`'s `ItemBank` is exported
- **THEN** the exported `assessmentItem` XML matches the stored `qtiBody` exactly

### Requirement: The in-app test screen shows the server's deadline and saves answers as the learner works

When a learner starts an attempt with a time limit, the server MUST stamp `deadlineAt` on the AssessmentResult: its start plus the time limit plus the learner's granted extra time, the moment the late-answer rule measures against without the grace. The learner MUST NOT change it. The test screen MUST count down to `deadlineAt`, corrected for a wrong browser clock, also when the attempt is resumed, and MUST save the learner's answers on the attempt shortly after each change while it is in progress, telling the learner whether they are saved.

#### Scenario: The timer counts down to the server's deadline

<!-- @e2e exclude covered by AssessmentAttemptLimitsTest::testTheDeadlineCountsExtraTime, AssessmentAttemptTimeLimitListenerTest::testTheLearnerCannotMoveTheDeadline (phpunit) -->
- **GIVEN** a 30-minute test and a learner with 50 percent extra time
- **WHEN** the learner starts at 09:10
- **THEN** the attempt's `deadlineAt` is 09:55
- **AND** the screen shows 45:00 remaining
- **AND** a save that moves `deadlineAt` is refused

#### Scenario: Answers are saved while the learner works
@e2e exclude Autosave payload and resume are pinned by tests/unit-js/attemptClock.test.mjs; the save runs through the rules pinned in AssessmentResultIntegrityListenerTest.
- **GIVEN** an attempt in progress
- **WHEN** the learner answers a question and pauses
- **THEN** the answers are saved on the attempt, without scores
- **AND** reopening the attempt shows them

### Requirement: The in-app test screen enforces attempts and time on the server

An attempt a learner starts or saves through the app, not the portal, MUST be held by the server to the same rules as a portal attempt, with the same parts: a new attempt MUST start only inside the window, with the access code, and while the learner has used fewer attempts than the test's `maxAttempts` (default one); the server MUST set the attempt's `startedAt` from its own clock and its `attemptNumber` from the attempts already made; the learner MUST NOT change either afterwards; and after the deadline (start plus time limit plus the learner's extra time) plus 30 seconds, the attempt's answers MUST NOT change, while the save that carries them, a hand-in included, goes through with the answers stored in time. Scores the server adds to unchanged answers MUST be kept. Nextcloud admins and system context are not held to these rules.

#### Scenario: A second attempt on a one-attempt test is refused

<!-- @e2e exclude covered by AssessmentAttemptLimitsTest::testStartCountsAttemptsAndStampsTheServerClock, AssessmentAccessPolicyAttemptsTest::testAttemptsBlock, AssessmentAttemptGateListenerTest::testASecondAttemptOnAOneAttemptTestIsRefused (phpunit) -->

- **GIVEN** a test with `maxAttempts: 1` and a learner who has handed in one attempt
- **WHEN** the learner starts another attempt from the test screen
- **THEN** the server refuses it with reason `attempts-used`
- **AND** the screen says the attempts are used

#### Scenario: The server starts the clock

<!-- @e2e exclude covered by AssessmentAttemptLimitsTest::testStartCountsAttemptsAndStampsTheServerClock (the server stamps startedAt and attemptNumber 2) and AssessmentAttemptTimeLimitListenerTest::testTheLearnerCannotMoveTheStartOrTheNumber (a later save that moves them is refused) (phpunit) -->

- **GIVEN** a test with `maxAttempts: 3` and one earlier attempt by the learner
- **WHEN** the screen creates an attempt with `startedAt` in the future and `attemptNumber: 1`
- **THEN** the attempt is stored with the server's time as `startedAt` and `attemptNumber: 2`
- **AND** a later save by the learner that moves `startedAt` or `attemptNumber` is refused

#### Scenario: Answers after the deadline are not saved

<!-- @e2e exclude covered by AssessmentAttemptTimeLimitListenerTest::testAnswersAfterTheDeadlineAreNotSaved, AssessmentAttemptTimeLimitListenerTest::testAnswersInsideTheGraceOrExtraTimeAreSaved (phpunit) -->

- **GIVEN** a 30-minute test and an attempt started at 09:00
- **WHEN** the learner saves changed answers at 09:30:31
- **THEN** the save goes through with the answers that were stored
- **AND** at 09:30:20, or at 09:44 with 50 percent extra time, the changed answers are saved

#### Scenario: A late hand-in keeps the answers given in time

<!-- @e2e exclude covered by AssessmentAttemptTimeLimitListenerTest::testALateHandInKeepsTheAnswersGivenInTime, AssessmentAttemptTimeLimitListenerTest::testScoringALateHandInKeepsTheScores (phpunit) -->

- **GIVEN** the same attempt, still in progress at 09:40
- **WHEN** the learner hands it in with changed answers
- **THEN** the attempt is handed in with the stored answers
- **AND** the submit save that adds auto scores to those answers keeps the scores

### Requirement: Staff reach the proctoring flag review page

Learniq MUST offer a page at `/assessments/proctoring/review` that lists every `ProctoringSession` with at least one flag whose `reviewDecision` is `pending`. The page MUST be reachable from the Assessments menu and from the Proctoring sessions list for users in `instructors` or `compliance-officers`, and the menu entry MUST NOT show for anyone else.

#### Scenario: A teacher opens the queue

- **GIVEN** a native test-mode session with two pending flags and a user in `instructors`
- **WHEN** the user opens Assessments and chooses "Proctoring review"
- **THEN** the page lists that session with "2 open flags"
@e2e tests/e2e/proctoring-review.spec.ts

#### Scenario: A learner does not see the entry

- **GIVEN** a user in no staff group
- **WHEN** the user opens the navigation
- **THEN** no proctoring review entry is shown
@e2e tests/e2e/proctoring-review.spec.ts

### Requirement: Each session card says whose test it was and what happened

A session card MUST show the assessment title, the learner's display name, the provider and the number of open flags. Each flag MUST show its kind in words, the date and time it happened and, when the attempt has a start time, the whole minutes since the start. A decided flag MUST show the decision, the reviewer's name and the date instead of the buttons.

#### Scenario: A flag reads as a sentence

- **GIVEN** a `tab-hidden` flag at 10.14 on an attempt that started at 10.02
- **WHEN** the reviewer opens the queue
- **THEN** the flag reads "Switched tab or minimised the window" with "12 minutes in"
@e2e tests/e2e/proctoring-flag-decisions.spec.ts

#### Scenario: A decided flag shows who decided

- **GIVEN** a flag Pieter Jansen allowed on 6 October at 15.20
- **WHEN** another reviewer opens the session
- **THEN** the flag reads "Allowed by Pieter Jansen on 6 October" and offers no buttons
@e2e tests/e2e/proctoring-review.spec.ts

### Requirement: Only staff decide a flag, and the server records who did

A write to `proctoring-session` by a user outside `instructors` and `compliance-officers` MUST be refused when it changes or removes a stored flag, or adds a flag whose `reviewDecision` is not `pending`. A staff write MAY move a flag's `reviewDecision` from `pending` to `allowed` or `annulled` once; the server MUST set `reviewedBy` to the caller and `reviewedAt` to the server time, ignoring any value in the body. A write with no user or by an administrator MUST NOT be checked.

#### Scenario: A learner tries to allow their own flag

- **GIVEN** a learner with an active session holding a pending `fullscreen-exit` flag
- **WHEN** the learner PATCHes the session with that flag's `reviewDecision` set to `allowed`
- **THEN** the write is refused and the flag stays `pending`
@e2e tests/e2e/proctoring-review.spec.ts

#### Scenario: Native test mode still appends a flag

- **GIVEN** a learner with an active session
- **WHEN** the browser appends a new `window-blur` flag with `reviewDecision: "pending"`
- **THEN** the write is accepted
@e2e tests/e2e/proctoring-review.spec.ts

#### Scenario: A reviewer annuls a flag

- **GIVEN** a user in `compliance-officers` and a pending flag
- **WHEN** the user chooses Annul
- **THEN** the flag is `annulled`, `reviewedBy` is that user and `reviewedAt` is the server time
- **AND** the linked `AssessmentResult` is unchanged
@e2e tests/e2e/proctoring-flag-decisions.spec.ts

#### Scenario: A decision is not changed afterwards

- **GIVEN** a flag already `allowed`
- **WHEN** a staff user writes `annulled` on it
- **THEN** the write is refused
@e2e tests/e2e/proctoring-flag-decisions.spec.ts

### Requirement: Items in an item bank are reused by more than one test

An `ItemBank` MUST hold `Item`s that any number of `Assessment`s reference, through `itemRefs` or through a random draw from the bank. Changing which tests use an item MUST NOT copy the item.

#### Scenario: Two tests use the same item

<!-- @e2e exclude covered by AssessmentItemReferencesRegisterTest::testTwoTestsReferToTheSameItemById and testAReferenceWithoutAnItemIdIsRefused (phpunit; they hold the reference by id, the bank's single copy follows from it) -->

- **GIVEN** an item bank "Breuken" with a published item "1/2 + 1/4"
- **WHEN** a teacher adds that item to the tests "Toets blok 3" and "Herkansing blok 3"
- **THEN** both tests reference the same item and the bank still holds one copy

### Requirement: A QTI package is imported into an item bank

`POST /api/assessment/qti-import` MUST accept a QTI 2.1 package and a target item bank, and MUST create one `Item` in that bank per `assessmentItem` in the package, with its title, body, correct response and maximum score.

#### Scenario: A package with three items
<!-- @e2e exclude covered by QtiThreeItemPackageTest::testAPackageWithThreeItemsCreatesThreeItemsWithTheirTitles (phpunit, imports a zipped QTI 2.1 package) -->

- **GIVEN** a QTI 2.1 package with three choice items
- **WHEN** a teacher imports it into the item bank "Breuken"
- **THEN** the bank holds three new items with the titles from the package

### Requirement: A test is assembled from items with a time limit and a scoring scheme

An `Assessment` MUST take its items as a fixed list or a random draw from a bank. It MUST be able to carry `timeLimitMinutes`, `maxAttempts` and a `scoringScheme` of `points`, `passMark` or `irt`, with a `passMark` where that scheme needs one. Publishing MUST pass `AssessmentPublishGuard`.

#### Scenario: A teacher builds a timed test with a pass mark

<!-- @e2e exclude covered by AssessmentItemReferencesRegisterTest::testATimedTestKeepsItsTimeLimitAndPassMark (phpunit; it holds what the schema accepts, the publish transition is the lifecycle's) -->

- **GIVEN** an item bank with ten published items
- **WHEN** a teacher creates a test with five of them, a time limit of 45 minutes, scoring scheme `passMark` and pass mark 5.5, and publishes it
- **THEN** the test is `published` with those five items, the time limit and the pass mark

### Requirement: A teacher scores the same open question across every learner's attempt before the next question

The scoring page MUST show one open question at a time, with every submitted attempt's answer to it in one list, each with a score field up to the question's maximum. A teacher MUST be able to save the scores for that question and move to the next or previous open question. A score above the maximum, or below zero, MUST be refused before it is saved.

#### Scenario: A teacher marks question 3 for the whole class

<!-- @e2e exclude covered by tests/unit-js/scoringPerQuestion.test.mjs 'Scenario "A teacher marks question 3 for the whole class": one question, every attempt, saved on each' (node unit test that mounts AssessmentScoringView, npm run test:js-unit) -->

- **GIVEN** a test with two open questions and 25 submitted attempts
- **WHEN** a teacher opens "Score open answers", which shows "Question 1 of 2", scores all 25 answers and saves
- **THEN** each attempt's `manualScore` for question 1 is stored
- **AND** after "Next question" the page shows question 2 with the 25 answers to it

#### Scenario: A score above the maximum is refused

<!-- @e2e exclude covered by tests/unit-js/scoringPerQuestion.test.mjs 'Scenario "A score above the maximum is refused": the field says so and nothing is saved' (node unit test that mounts AssessmentScoringView, npm run test:js-unit) -->

- **GIVEN** an open question with a maximum score of 4
- **WHEN** the teacher enters 5 for one learner
- **THEN** the field says the score is higher than the maximum and that score is not saved

### Requirement: Each learner gets their own random draw from the item pool

For an assessment with `itemSelectionMode: random-draw`, the server MUST draw the items for each attempt on its own, so two learners starting the same assessment MUST be able to receive different sets of items. Each set MUST be stored in that attempt's `drawnItemRefs`.

#### Scenario: Two learners start the same random-draw test

<!-- @e2e exclude covered by AssessmentDrawResolverTest::testTwoLearnersEachGetTheirOwnDraw (phpunit) -->

- **GIVEN** an assessment that draws 5 items from a pool of 20 published items
- **WHEN** two learners each start an attempt
- **THEN** each attempt stores its own 5 drawn items in `drawnItemRefs`
- **AND** the two sets are drawn independently and need not match

### Requirement: Each learner sees the answer options in their own order

When `shuffleAnswerOptions` is true, the server MUST shuffle the movable answer options of each choice item per attempt, so two learners MUST be able to see the options of the same item in a different order. Options marked `fixed` MUST keep their place.

#### Scenario: Neighbours open the same question

<!-- @e2e exclude covered by AssessmentDrawResolverTest::testNeighboursGetIndependentAnswerOptionOrders (phpunit) -->

- **GIVEN** an assessment with `shuffleAnswerOptions: true` and a choice item with four movable options
- **WHEN** two learners each start an attempt
- **THEN** each attempt stores its own `optionOrder` for that item
- **AND** the two orders are shuffled independently and need not match

### Requirement: Cronbach's alpha is computed once 30 graded attempts exist

Once an assessment with at least two items has 30 or more `graded` results, the system MUST compute `AssessmentReliability.cronbachAlpha` as a number and set `insufficientData` to false.

#### Scenario: The 30th graded attempt

<!-- @e2e exclude covered by ItemAnalysisServiceTest::testReliabilityCronbachAlphaHandComputedFixture (phpunit): 30 graded results give sampleSize 30, a numeric cronbachAlpha and insufficientData false -->

- **GIVEN** an assessment with 10 items and 29 graded results
- **WHEN** a 30th result is graded
- **THEN** `AssessmentReliability` for that assessment carries a numeric `cronbachAlpha` and a `sampleSize` of 30
- **AND** `insufficientData` is false

## Standards

IMS QTI 3.0 (canonical), QTI 2.x + Common Cartridge (import), LTI 1.3 (external tool launch), Caliper (events), AICC/SCORM/cmi5 for content-embedded quizzes (via `course-management`); EU AI Act Reg. 2024/1689 Annex III §3 (proctoring = high-risk) → ADR-005 gate; ISO/IEC 23988 (computer-based assessment) for proctoring conduct.

## Data Model

All in OpenRegister. New: `Assessment`, `Item`, `ItemBank`, `AssessmentResult`, `ProctoringSession`. Touches: `GradeEntry` (`grading`), `AiFeature` (existing — proctoring AI registration). ADR-031 PHP exceptions: `ProctoringProviderInterface`, the auto-scoring handler, the QTI import service. See `docs/ARCHITECTURE.md`.

## Out of Scope

- AI item generation, AI essay scoring, adaptive testing (EU AI Act Annex III §3 — explicitly deferred; would each be an `AiFeature` registration).
- Building a QTI authoring editor as a separate product (we run + import; a basic in-app item editor is in scope, a full standalone editor is not).
- Hand-in assignments (the `assignments` spec).
- The actual proctoring vendor implementations (interface only here).
