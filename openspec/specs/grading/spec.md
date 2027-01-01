---
slug: grading
title: Grading — Grade Entries, Scales, Final Grades, Soft-Publish
status: in-progress
feature_tier: must
depends_on_adrs: [ADR-022, ADR-024, ADR-031]
created: 2026-05-12
updated: 2026-05-12
profiles: [pta-se-vo, eindcijfer-he, ects-conversion, pass-fail-certification]
replaces: [grading-pta]
openspec_changes:
  - learner-lookup-and-learnerrefs-fixes
---

# Grading

## Purpose

Component grades have to roll up into a final grade, and the roll-up rule belongs to the governing plan, not the gradebook. Dutch VO does this with the **PTA**: each `kolom` has a `weegfactor`, kolommen group by `periode`, and the weighted average across periods is the **SE-gemiddelde** which (with the CE) gives the **eindcijfer**. An HE module does the same with `deeltoetsen → eindcijfer`. A certification track does it with `all-must-pass`. Magister/SOMtoday own the Dutch VO workflow today but draw systemic UX backlash (instant per-grade pings, no concept state, opaque impact). This spec generalises it: a `GradeEntry` is one mark on one component for one learner; a `FinalGrade` is computed from a learner's GradeEntries using the `CurriculumPlan`'s declared `formula` and `component weights` (from `school-structure`); soft-publish lets a teacher review the cohort distribution before any parent/learner notification fires; the learner sees each grade's weight and its impact on the running average.

## What

- **GradeScale** — a named scale: numeric `1.0–10.0` (NL), letter `A–F`, ECTS `A–F`, pass/fail, percentage, custom band sets. Carries the pass threshold and rounding rule.
- **GradeEntry** — one mark: learnerId, the CurriculumPlan `componentId` it scores, the source object (`assignmentSubmissionId` | `assessmentResultId` | `participationSessionId` | manual), `value` (on the component's GradeScale), `weight` (defaults from the CurriculumPlan component but overridable per entry), `period`, `lifecycle` (concept → published → revised), grader, gradedAt, comment.
- **FinalGrade** — a *calculated* schema: per learner per Course/Programme, recomputed (via `x-openregister-calculations` + the cross-schema-aggregation feature) whenever a GradeEntry for that learner publishes — applying the CurriculumPlan's `formula` (`weighted-average` | `last-attempt` | `best-of-n` | `all-must-pass`) over the published GradeEntries, producing the value, the pass/fail verdict, and a `breakdown` (per-period averages, per-component contributions).
- **Soft-publish** — GradeEntries start `concept`; a teacher batch-publishes a cohort's entries in one action *after* previewing the distribution. Only `published` entries notify (per the learner's / parent's notification-preference: instant ping vs daily digest, with the 18+-learner controlling their own per AVG-Onderwijs).
- **Impact view** — when a learner opens a new GradeEntry, the detail shows its weight, the points it contributed, and the resulting period-average and final-grade delta.

## User Stories

- As a teacher, I want the weegfactor per kolom to come from the PTA (CurriculumPlan) so the periode- and SE-gemiddelde compute automatically — and I want to override a single entry's weight when the situation warrants.
- As a teacher, I want to enter a cohort's grades in concept, preview the distribution, and publish them in one batch so parents and learners aren't pinged per deeltoetsje.
- As a parent, I want to choose instant push or a daily digest of new grades; as an 18+ learner, I want that choice to be mine, not my parent's.
- As a learner, I want each new grade shown with its weight, points contributed, and the resulting change to my period average and final grade.
- As a certification coordinator, I want an `all-must-pass` formula so a learner is only "passed" once every required component is at or above its threshold.

## Acceptance Criteria

- GIVEN a CurriculumPlan component with weight 3, WHEN a GradeEntry publishes for it, THEN the learner's FinalGrade recomputes with that entry counting 3× in the weighted average; a per-entry `weight` override takes precedence over the component default.
- GIVEN a teacher saves a cohort's GradeEntries as `concept` and opens the distribution preview, THEN no parent/learner notification has fired; on batch publish, exactly one notification per recipient fires according to their preference.
- GIVEN a parent set "daily digest", WHEN several grades publish during the day, THEN one summary notification fires at the configured time.
- GIVEN a learner opens a published GradeEntry, THEN the detail shows weight, points contributed, and the period-average and final-grade deltas.
- GIVEN a CurriculumPlan with `formula: all-must-pass` and one component below threshold, THEN the FinalGrade `passed` is false regardless of the average.

## Requirements

### Requirement: Persist grading domain objects in OpenRegister

The system MUST persist `GradeScale`, `GradeEntry`, `FinalGrade` as OpenRegister objects.
`GradeEntry` has `x-openregister-lifecycle` (concept → published → revised) and
`x-openregister-notifications` keyed so a re-publish/backfill doesn't double-notify. `FinalGrade`
is computed via `x-openregister-calculations` + cross-schema aggregation over the learner's
published `GradeEntry`s, parameterised by the `CurriculumPlan.formula` + component weights.
`GradeEntry.sourceKind` MUST include `portfolio` alongside the existing `assignment-submission`,
`assessment-result`, `participation`, `manual`, `exemption`, and `lti-ags` values, so a mark
originating from a graded `course-bound` `Portfolio` carries an honest, traceable origin rather
than being recorded as `manual`. When `sourceKind = portfolio`, `GradeEntry` MUST carry
`portfolioId` (the originating `Portfolio`, `$ref: Portfolio`), nullable and set only for this
`sourceKind` — the same additive, per-`sourceKind` reference-field shape `submissionId` /
`assessmentResultId` / `exemptionCaseId` / `fraudCaseId` / `ltiToolPlacementId` already use.

#### Scenario: Grading objects persisted in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the grading domain schemas are registered
- **WHEN** a `GradeEntry` is published for a learner
- **THEN** `GradeScale`, `GradeEntry`, and `FinalGrade` are stored as OpenRegister objects and the
  `FinalGrade` is computed via `x-openregister-calculations` over the learner's published entries

#### Scenario: A graded course-bound portfolio creates a traceable concept GradeEntry

<!-- @e2e exclude Cross-schema event-to-object-write bridge is backend logic verified by PHPUnit PortfolioGradeEmitHandlerTest::testGradedPortfolioCreatesConceptGradeEntry. -->

- **GIVEN** a `course-bound` `Portfolio` with `gradeValue` set, in `submitted` state
- **WHEN** the portfolio transitions to `graded`
- **THEN** a `GradeEntry` is created with `sourceKind: 'portfolio'`, `lifecycle: 'concept'`, and
  `portfolioId` set to the originating `Portfolio`
- **AND** it is NOT recorded with `sourceKind: 'manual'`

#### Scenario: Re-processing the graded transition does not create a duplicate GradeEntry

<!-- @e2e exclude Idempotency guard is backend logic verified by PHPUnit PortfolioGradeEmitHandlerTest::testNoDuplicateWhenGradeEntryIdAlreadySet, mirroring GradeRollupHandler::handleAssessmentResultGraded()'s existing `gradeEntryId already set` skip. -->

- **GIVEN** a `Portfolio` whose `gradeEntryId` is already set from a prior `graded` transition
- **WHEN** the `graded` transition is processed again for the same portfolio
- **THEN** no second `GradeEntry` is created

### Requirement: Notification dispatch honours per-parent/per-18+-learner preference

Notification dispatch MUST honour per-parent / per-18+-learner preference (instant vs daily digest),
backed by a `NotificationPreference` schema or the existing OR notification-preference mechanism
(whichever OR exposes). Dispatch additionally MUST NOT occur before the triggering `GradeEntry`'s resolved
`visibleFrom`, regardless of the recipient's instant-vs-digest preference — the preference controls
batching/timing of an already-eligible notification, not whether the visibility window has opened yet.

#### Scenario: Dispatch respects recipient preference

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a parent has set "daily digest" and an 18+ learner has set "instant"
- **WHEN** grades publish for that learner and their `visibleFrom` has already passed
- **THEN** the parent receives one batched digest notification and the learner receives an instant
  notification, each according to their own preference

#### Scenario: Night publish defers notification to the resolved visibleFrom

<!-- @e2e exclude covered by GradeRollupHandlerTest::testNightPublishUnderNextSchoolDayPolicyResolvesAndStampsVisibleFrom (the next school day at 10:00 is stamped on the entry and on every fanned-out notification) (phpunit) -->

- **GIVEN** a teacher batch-publishes a cohort's `GradeEntry`s at 23:40 under a `CurriculumPlan` whose
  `gradeVisibilityPolicy.mode` is `nextSchoolDay` at `10:00`
- **WHEN** the publish transition completes
- **THEN** no `nc-notification` is delivered to any learner or parent that night
- **AND** the learner's and parents' notifications (per their own instant/digest preference) are eligible
  to fire only once `visibleFrom` (the next school day, 10:00) has passed

#### Scenario: Teacher overrides the default visibility window
<!-- @e2e tests/e2e/grading-visibility-window-override.spec.ts; also covered by GradeRollupHandlerTest::testExplicitOverridePropagatesToGradeEntryAndNotifications (phpunit) -->

- **GIVEN** a teacher batch-publishes a cohort's `GradeEntry`s and explicitly sets `visibleFrom` to
  "right now" as part of the publish action
- **WHEN** the publish transition completes
- **THEN** the explicit override is used instead of the `CurriculumPlan.gradeVisibilityPolicy` default
- **AND** dispatch proceeds immediately (subject to each recipient's instant/digest preference)

### Requirement: Roll-up is a declared calculation, not a TimedJob
The roll-up MUST NOT be a PHP TimedJob — it MUST be a declared calculation that re-fires on `GradeEntry`
publish (the `calculatedChange` trigger feature). The only PHP exception allowed: a stateless
`GradeFormulaEvaluator` invoked by the calculation engine if a formula can't be expressed in JSON-logic
(ADR-031 "calculation engine above schema metadata"). `GradeFormulaEvaluator` is extended, not replaced, to
treat `sourceKind: exemption` entries as follows: excluded from `weightedAverage()`'s `weightedSum`/
`totalWeight` accumulation (both overall and per-period) so a `null` value never corrupts the average; in
`evaluatePassed()`'s `all-must-pass` branch, a component whose best entry is `sourceKind: exemption` is
treated as satisfying that component's `passRules` threshold without a numeric comparison.
`FinalGrade.breakdown.components[componentId]` gains an `exempt: true` marker on any component satisfied
this way, so the roll-up UI can show why the component counts.

#### Scenario: Roll-up re-fires on publish without a TimedJob

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a learner's `FinalGrade` is derived from a declared calculation
- **WHEN** a `GradeEntry` for that learner transitions to `published`
- **THEN** the `FinalGrade` recomputes via the `calculatedChange` trigger with no PHP TimedJob involved

#### Scenario: An exemption entry does not corrupt the weighted average
<!-- @e2e exclude covered by GradeFormulaEvaluatorTest::testExemptionEntryDoesNotCorruptWeightedAverage (phpunit) -->
- **GIVEN** a `CurriculumPlan` with `formula: weighted-average` and two components, one satisfied by a
  numeric `GradeEntry` (value 7.0, weight 2) and one satisfied by a `sourceKind: exemption` entry (value
  null, weight 3)
- **WHEN** `GradeFormulaEvaluator` computes the `FinalGrade`
- **THEN** the exemption entry contributes nothing to `weightedSum` or `totalWeight`
- **AND** the resulting `value` equals the numeric entry's own value (7.0), not a value dragged down by
  treating the null exemption value as zero
- **AND** `breakdown.components[componentId]` for the exempted component carries `exempt: true`

#### Scenario: An exemption satisfies an all-must-pass component without a numeric check
<!-- @e2e exclude covered by GradeFormulaEvaluatorTest::testExemptionSatisfiesAllMustPassWithoutNumericCheck (phpunit) -->
- **GIVEN** a `CurriculumPlan` with `formula: all-must-pass` and a `passRules` threshold for a component that
  is satisfied only by a `sourceKind: exemption` `GradeEntry`
- **WHEN** `GradeFormulaEvaluator.evaluatePassed()` runs
- **THEN** that component's `passRules` threshold is treated as satisfied without comparing the (null)
  exemption value against it, and `passed` is not forced to `false` solely because of that component

### Requirement: Frontend is declarative with named custom views
Frontend MUST be declarative: `src/manifest.json` pages for GradeEntry/FinalGrade index+detail per cohort; a custom `GradebookView` (the cohort grid with concept→publish — genuine UI) and `GradeImpactDetail` Vue component. No PHP CRUD controllers.

#### Scenario: Pages and custom views are manifest-declared

@e2e exclude code-structure rule: the manifest declares the pages; each page's behaviour is its own scenario

- **GIVEN** the grading frontend is configured
- **WHEN** the app renders GradeEntry and FinalGrade screens
- **THEN** index/detail pages come from `src/manifest.json` and only `GradebookView` and `GradeImpactDetail` exist as custom Vue components, with no PHP CRUD controllers

### Requirement: `GradeEntry`/`FinalGrade` read access includes the exam-board role
`GradeEntry.x-property-rbac.read` and `FinalGrade.x-property-rbac.read` MUST gain an `examboard` role
alongside the existing `admin`/self-match (`learnerId`) `anyOf`, so an exam-board member can read the specific
grade their `ExemptionCase` or `FraudCase` concerns — without widening read access to every grade in the
school.

#### Scenario: An exam-board member reads a grade tied to their case
<!-- @e2e exclude covered by ExamBoardGradeReadTest::testAnExamBoardMemberReadsAGradeTiedToTheirCase (phpunit) -->
- **GIVEN** a user in the `examboard` NC group, and a `GradeEntry` linked via `exemptionCaseId` or
  `fraudCaseId` to a case they are handling
- **WHEN** they request that `GradeEntry` or its `FinalGrade`
- **THEN** `x-property-rbac.read`'s `examboard` role clause grants access

### Requirement: `GradeEntry.invalidate` is a guarded terminal transition
`GradeEntry` MUST gain a new terminal lifecycle state `invalidated` and a transition `invalidate` (`concept →
invalidated`), guarded by `FraudCaseInvalidationGuard`, which permits the transition only when the entry's
`fraudCaseId` refers to a `FraudCase` that is `decided` with `verdict: fraud-proven`. The transition is fired
by `FraudCaseDecisionHandler` (an `exam-board` capability listener), never invoked directly by a user action.

#### Scenario: Invalidate is blocked without a fraud-proven decision

<!-- @e2e exclude covered by FraudCaseInvalidationGuardTest::testNotYetDecidedBlocks, FraudCaseInvalidationGuardTest::testDecidedUnfoundedBlocks (phpunit) -->

- **GIVEN** a `GradeEntry` in `concept` with `fraudCaseId` set to a `FraudCase` that is not yet `decided`, or
  `decided` with `verdict: unfounded`
- **WHEN** `invalidate` is attempted
- **THEN** `FraudCaseInvalidationGuard` blocks it

#### Scenario: Invalidate succeeds once the linked case is decided fraud-proven

<!-- @e2e exclude covered by FraudCaseInvalidationGuardTest::testDecidedFraudProvenAllowsInvalidate (phpunit) -->
- **GIVEN** a `GradeEntry` in `concept` with `fraudCaseId` set to a `FraudCase` that is `decided` with
  `verdict: fraud-proven`
- **WHEN** `FraudCaseDecisionHandler` drives `invalidate`
- **THEN** the `GradeEntry` transitions to `invalidated`, a terminal state from which no further transition is
  possible

### Requirement: GradeScale declares DLE and leerrendement as scale kinds, for later LVS data

`GradeScale.kind` MUST gain two additional enum values, `dle` (didactische leeftijd) and
`leerrendement`, alongside the existing `numeric`/`letter`/`ects`/`pass-fail`/`percentage`/`band`
values — a vocabulary declaration only, with no calculation attached, so the not-yet-built
`lvs-import-contract` change (tier B) has a scale kind to attach imported LVS results to rather
than inventing one alongside its own, larger scope.

#### Scenario: A GradeScale can be declared with the new kind values

<!-- @e2e exclude Pure OpenRegister enum declaration; no scholiq DOM surface for schema registration itself, covered by PHPUnit GradeScaleDleLeerrendementRegisterTest mirroring the established `*RegisterTest` convention. -->

- **GIVEN** the `grading` schemas are registered
- **WHEN** a `GradeScale` is created with `kind: "dle"` and another with `kind: "leerrendement"`
- **THEN** both persist as valid OpenRegister objects

### Requirement: A teacher previews and batch-publishes a cohort's concept grades

`CohortGradebookView` MUST offer, under the grid, a publish panel scoped to one plan component or to
all components. For the marks in scope that are `concept` or `published` it MUST show the count,
average, lowest and highest mark and a histogram with a text count per band, and, when the plan's
`GradeScale` has a `passThreshold`, how many pass. It MUST offer "Publish N marks", where N is the
number of `concept` entries in scope with a numeric value, and MUST ask for confirmation first. On
confirmation it MUST fire the existing `publish` transition for each of those entries, continue past
a refused entry, and then report how many were published and which were not, with the reason.

#### Scenario: The preview shows the spread before anything is published

<!-- @e2e exclude covered by tests/unit-js/gradebookPublish.test.mjs 'the preview shows the spread of one component' (node unit test, npm run test:js-unit) -->


- **GIVEN** a component with concept marks 4.5, 6.0, 7.5 and 8.0 on a scale with `passThreshold` 5.5
- **WHEN** the teacher picks that component
- **THEN** the panel shows 4 marks, average 6.5, lowest 4.5, highest 8.0 and 3 passing, and nothing
  is published yet

#### Scenario: Batch publish publishes every concept mark in scope

<!-- @e2e exclude Node test tests/unit-js/gradebookPublish.test.mjs covers which entries are publishable; the transition is the existing GradeEntry publish. -->

- **GIVEN** a component with 3 concept marks, 1 published mark and 1 concept entry without a value
- **WHEN** the teacher confirms "Publish 3 marks"
- **THEN** the `publish` transition fires for exactly those 3 entries

#### Scenario: A refused entry does not stop the batch

<!-- @e2e exclude Node test tests/unit-js/gradebookPublish.test.mjs (publishReport). -->

- **GIVEN** a batch of 3 where the server refuses one entry because its report period is locked
- **WHEN** the batch runs
- **THEN** the other 2 are published and the panel names the refused learner with the reason

### Requirement: Every GradeEntry carries a server-stamped learnerRef

`GradeEntryLearnerRefStamp` MUST set `GradeEntry.learnerRef` on every create and update of a
`grade-entry` object, derived from `learnerId` through `LearnerRefResolver`: the UUID of the
`LearnerProfile` whose `ncUserId` equals `learnerId`, preferring a profile whose `mergedInto` is
empty. A `learnerRef` sent by the client MUST be ignored, so no caller can point a grade at another
learner's portal subject. When no profile matches, `learnerRef` MUST be null, so the grade stays
out of the portal (fail-closed). The stamp MUST NOT block the write. On update, when the lookup
fails with an error, the stored `learnerRef` MUST be kept.

#### Scenario: A grade created without learnerRef gets it stamped

<!-- @e2e exclude Server-side write listener with no DOM surface; covered by PHPUnit GradeEntryLearnerRefStampTest. -->

- **GIVEN** a LearnerProfile `lp-1` with `ncUserId: "pupil-1"`
- **WHEN** a `GradeEntry` is created with `learnerId: "pupil-1"` and no `learnerRef`
- **THEN** the stored entry carries `learnerRef: "lp-1"`

#### Scenario: A forged learnerRef is replaced by the derived one

<!-- @e2e exclude covered by GradeEntryLearnerRefStampTest::testAForgedLearnerRefIsReplaced (phpunit) -->

- **GIVEN** LearnerProfiles `lp-1` (`ncUserId: "pupil-1"`) and `lp-2` (`ncUserId: "pupil-2"`)
- **WHEN** a `GradeEntry` is created with `learnerId: "pupil-1"` and `learnerRef: "lp-2"`
- **THEN** the stored entry carries `learnerRef: "lp-1"`

#### Scenario: A learner without a profile stays out of the portal

<!-- @e2e exclude covered by GradeEntryLearnerRefStampTest::testALearnerWithoutAProfileStaysOutOfThePortal (phpunit) -->

- **GIVEN** no LearnerProfile with `ncUserId: "pupil-9"`
- **WHEN** a `GradeEntry` is created with `learnerId: "pupil-9"` and a client-sent `learnerRef`
- **THEN** the write succeeds and the stored entry carries `learnerRef: null`

#### Scenario: The survivor of a merge wins over the merged-away profile

<!-- @e2e exclude covered by GradeEntryLearnerRefStampTest::testTheSurvivorOfAMergeIsStamped (phpunit) -->

- **GIVEN** LearnerProfiles `lp-old` (`ncUserId: "pupil-1"`, `mergedInto: "lp-new"`) and `lp-new`
  (`ncUserId: "pupil-1"`, `mergedInto` empty)
- **WHEN** a `GradeEntry` is created with `learnerId: "pupil-1"`
- **THEN** the stored entry carries `learnerRef: "lp-new"`

#### Scenario: A failed lookup on update keeps the stored learnerRef

<!-- @e2e exclude covered by GradeEntryLearnerRefStampTest::testAFailedLookupOnUpdateKeepsTheStoredValue (phpunit) -->

- **GIVEN** a stored `GradeEntry` with `learnerId: "pupil-1"` and `learnerRef: "lp-1"`
- **WHEN** it is updated while the LearnerProfile lookup throws
- **THEN** the write succeeds and the entry keeps `learnerRef: "lp-1"`

### Requirement: Existing GradeEntries are back-filled once

The `BackfillGradeEntryLearnerRef` repair step MUST stamp `learnerRef` on every existing
`grade-entry` object that has a `learnerId` and no `learnerRef`, using the same resolver. It MUST
skip rows that already carry a `learnerRef` and rows whose learner has no profile, and it MUST be
safe to run again: a second run writes nothing new.

#### Scenario: The backfill stamps unstamped rows and skips the rest

<!-- @e2e exclude Repair step with no DOM surface; covered by PHPUnit BackfillGradeEntryLearnerRefTest. -->

- **GIVEN** three GradeEntries: one for `pupil-1` without `learnerRef`, one for `pupil-1` with
  `learnerRef: "lp-1"`, and one for `pupil-9` who has no profile
- **WHEN** the repair step runs
- **THEN** only the first entry is saved, with `learnerRef: "lp-1"`, and a second run saves nothing

### Requirement: Parent grade notifications find the learner's profile on ncUserId

Publishing a GradeEntry MUST notify every parent in the learner's `LearnerProfile.parentIds`, where the profile is found on `ncUserId`. The lookup MUST NOT depend on the publisher's own read access to LearnerProfile, and MUST NOT pick up another learner's profile.

#### Scenario: The learner's own parents are notified

<!-- @e2e exclude covered by GradeRollupHandlerTest::testParentNotificationsReachTheParentsOnTheLearnersOwnProfile (only the learner's own parents receive a notice) (phpunit) -->

- **GIVEN** pupil `leerling-001` whose profile lists `ouder-001` and `ouder-002`, and another pupil whose profile lists `ouder-099`
- **WHEN** a grade for `leerling-001` is published
- **THEN** grade notifications are written for `ouder-001` and `ouder-002` only

### Requirement: Pass rules apply their declared minimum

For an `all-must-pass` CurriculumPlan, the pass verdict MUST compare each `passRules[]` entry's `minValue`, the property the register declares, and MUST NOT read any other key for the minimum. A rule with a `componentId` MUST be met by the learner's best published entry for that component. A rule with `componentId: null` MUST be met by the final value. A component whose best entry is an exemption MUST satisfy its rule without a numeric comparison.

#### Scenario: A component below its minimum fails the plan

<!-- @e2e exclude covered by tests/Unit/Grading/GradePassEvaluatorTest.php::testAComponentBelowItsMinValueFailsThePlan (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** an `all-must-pass` plan with rules `{componentId: "comp-a", minValue: 5.5}` and `{componentId: "comp-b", minValue: 5.5}`
- **AND** published entries `comp-a: 8.0` and `comp-b: 4.0`, so the average 6.0 clears a GradeScale threshold of 5.5
- **WHEN** the final grade is evaluated
- **THEN** `passed` is `false`

#### Scenario: Every component at or above its minimum passes

<!-- @e2e exclude covered by tests/Unit/Grading/GradePassEvaluatorTest.php::testEveryComponentAtItsMinValuePasses (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** the same plan with entries `comp-a: 6.0` and `comp-b: 5.5`
- **WHEN** the final grade is evaluated
- **THEN** `passed` is `true`

#### Scenario: A final-grade rule compares the final value

<!-- @e2e exclude covered by tests/Unit/Grading/GradePassEvaluatorTest.php::testAFinalGradeRuleComparesTheFinalValue (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** an `all-must-pass` plan with the single rule `{componentId: null, minValue: 5.5}` and entries on components `comp-a: 7.0` and `comp-b: 6.0`
- **WHEN** the final grade is evaluated
- **THEN** `passed` is `true`, because the final value 6.5 meets 5.5
- **AND** with entries `comp-a: 5.0` and `comp-b: 5.0` and no GradeScale threshold, `passed` is `false`

### Requirement: A plan satisfied entirely by exemptions passes

When a learner's published entries on a plan are all exemptions, the final value MUST stay `null` and `passed` MUST be `true`, provided an exemption covers every component the plan declares. A plan that declares no components MUST pass on its exemption entries alone. A declared component without an exemption or a graded entry MUST keep `passed: null`.

#### Scenario: An exempted unit passes

<!-- @e2e exclude covered by tests/Unit/Grading/GradePassEvaluatorTest.php::testAnExemptionOnlyPlanPasses (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** a plan with the single component `unit-1` and one published entry for `unit-1` with `sourceKind: exemption`
- **WHEN** the final grade is evaluated
- **THEN** the FinalGrade has `value: null` and `passed: true`

#### Scenario: A partial exemption with a missing component stays open

<!-- @e2e exclude covered by tests/Unit/Grading/GradePassEvaluatorTest.php::testAPartialExemptionStaysOpen (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** a plan with components `unit-1` and `unit-2`, and only an exemption entry for `unit-1`
- **WHEN** the final grade is evaluated
- **THEN** `passed` is `null`

### Requirement: The final grade roll-up writes only declared properties

`GradeRollupHandler` MUST write only properties the `FinalGrade` schema declares. It MUST NOT write `cohortId`, which the schema does not declare and no reader uses. When it merges an existing FinalGrade that still carries `cohortId`, the saved object MUST NOT carry it either.

#### Scenario: A recomputed final grade carries no cohortId

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a published GradeEntry with `cohortId: "cohort-1"`
- **AND** an existing FinalGrade for that learner and plan that still carries `cohortId`
- **WHEN** the roll-up recomputes the FinalGrade
- **THEN** the saved FinalGrade has no `cohortId` key
- **AND** it keeps `courseId`, `gradeScaleId` and `tenant_id`

### Requirement: One resolver finds a learner's profile

`LearnerRefResolver` MUST be the one class that turns a Nextcloud user id into the uuid of that learner's LearnerProfile, and a `learnerRef` into the active profile row, for the grade, submission and portal stamps. A signed-in caller MUST keep OpenRegister's tenant scoping (`resolve()`); a caller without a session MUST read across tenants (`resolveAcrossTenants()`, `byRef()`). `byRef()` MUST return null for a profile that is merged away, deleted, or names no user, and MUST let a read error propagate.

#### Scenario: A portal stamp and a teacher-side stamp find the same profile

<!-- @e2e exclude covered by LearnerRefResolverByRefTest::testOnlyTheAcrossTenantsLookupDropsTenantScoping and LearnerRefResolverTest::testResolvesTheProfileOfTheUser (phpunit) -->

- **GIVEN** pupil `pupil-1` with active profile `lp-1`
- **WHEN** a portal attempt is stamped (no session) and a teacher's grade is stamped (signed in)
- **THEN** both get `lp-1` from `LearnerRefResolver`
- **AND** only the portal lookup drops tenant scoping

#### Scenario: A merged-away profile is not a learner to act for

<!-- @e2e exclude covered by LearnerRefResolverByRefTest::testMergedDeletedAndUnknownProfilesAreNull (phpunit) -->

- **GIVEN** profile `lp-old` merged into `lp-new`
- **WHEN** a portal request names `lp-old`
- **THEN** `byRef()` returns null

### Requirement: The final grade roll-up writes the programme it belongs to

When the roll-up writes a `FinalGrade`, it MUST set `programmeId` to the id of the `Programme` whose `curriculumPlanId` is the grade's `curriculumPlanId`. When no programme uses that plan, `programmeId` MUST keep the value the row had, null for a new row.

#### Scenario: A final grade names the programme of its plan
@e2e exclude Listener write with no UI step of its own; pinned by tests/Unit/Listener/GradeRollupHandlerTest.php::testAFinalGradeNamesTheProgrammeOfItsPlan.
- **GIVEN** a programme with curriculum plan P
- **WHEN** a grade entry under plan P is published
- **THEN** the learner's final grade for P carries that programme's id as `programmeId`
- **AND** the programme page counts it

### Requirement: A learner reads their own grade only once it is released

A learner MUST read their own `GradeEntry` only when its `lifecycle` is `published` or `revised` and its `visibleFrom` is at or before the current time, or not set. The rule MUST be the schema's read authorization, so OpenRegister applies it before data is returned on the single-object read, the list query and every page built on them. Staff read access MUST stay as it is.

#### Scenario: A grade held back until tomorrow

<!-- @e2e exclude the read rule is the schema's authorization, evaluated by OpenRegister; covered by GradeEntryLearnerReadTest::testALearnerReadsTheirOwnEntryOnlyOnceReleased ('published, visible from tomorrow') (phpunit) -->

- **GIVEN** a published GradeEntry of learner Fenna with `visibleFrom` tomorrow at 08:00
- **WHEN** Fenna lists her grade entries through the objects API or opens /my-grades
- **THEN** the entry is not in the answer
- **AND** reading it by id returns no grade

#### Scenario: A grade whose moment has passed

<!-- @e2e exclude the read rule is the schema's authorization, evaluated by OpenRegister; covered by GradeEntryLearnerReadTest::testALearnerReadsTheirOwnEntryOnlyOnceReleased ('published, visible since yesterday') (phpunit) -->

- **GIVEN** a published GradeEntry of learner Fenna with `visibleFrom` yesterday
- **WHEN** Fenna lists her grade entries
- **THEN** the entry is in the answer

#### Scenario: A concept grade

<!-- @e2e exclude the read rule is the schema's authorization, evaluated by OpenRegister; covered by GradeEntryLearnerReadTest::testALearnerReadsTheirOwnEntryOnlyOnceReleased ('concept') (phpunit) -->

- **GIVEN** a concept GradeEntry of learner Fenna
- **WHEN** Fenna lists her grade entries
- **THEN** the entry is not in the answer

#### Scenario: A teacher reads before the moment

<!-- @e2e exclude the read rule is the schema's authorization, evaluated by OpenRegister; covered by GradeEntryLearnerReadTest::testInstructorsReadAnEntryBeforeItsMoment (phpunit) -->

- **GIVEN** a published GradeEntry with `visibleFrom` tomorrow
- **WHEN** a member of `instructors` reads it
- **THEN** the entry is returned

### Requirement: A school defines its own grade scales

A user allowed to create grade scales SHALL be able to add, change and archive a `GradeScale` with a name and a kind: `numeric`, `percentage`, `letter`, `ects`, `pass-fail` or `band`. A numeric or percentage scale SHALL carry its lowest and highest value and its pass limit. A letter, ECTS or band scale SHALL carry its ordered bands, each with a value range and a pass flag. A curriculum plan SHALL name the scale its marks use, and every mark on that plan SHALL be read on that scale. learniq SHALL ship no fixed scale that a school must use.

#### Scenario: A school sets up the Dutch 1 to 10

<!-- @e2e exclude covered by tests/unit-js/gradeScaleNumeric.test.mjs 'a numeric scale takes a range and a pass limit that fit 1 to 10 with 5.5' and 'a curriculum plan and a grade entry both name a scale by id' (node unit test, npm run test:js-unit); the scale form is generated from the register's properties -->

- **GIVEN** an examinations officer
- **WHEN** they add the scale "Cijfer 1 tot 10" as numeric from 1 to 10 with a pass at 5.5 and publish it
- **THEN** a curriculum plan can name it, and its marks are read from 1 to 10

#### Scenario: A training company marks pass or fail

@e2e tests/e2e/grading-pass-fail-scale.spec.ts
- **GIVEN** a training company with the scale "Behaald" of kind `pass-fail`
- **WHEN** a trainer marks a practical exam on it
- **THEN** the mark is recorded on "Behaald" and says passed or not passed

### Requirement: The scale decides how a final grade is rounded and whether it passes

The final grade SHALL be rounded by its scale's `roundingRule` before it is compared and stored: `none`, one decimal half up, a whole number half up, or the nearest half. On a numeric or percentage scale it SHALL pass when the rounded value is at or above the pass limit. On a letter, ECTS or band scale it SHALL pass when the band it falls in carries the pass flag. Pass rules a curriculum plan declares SHALL still apply on top.

#### Scenario: Rounding lifts a mark over the limit

<!-- @e2e exclude covered by tests/Unit/Grading/GradeFormulaEvaluatorTest.php::testRoundingLiftsAMarkOverTheLimit (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** a scale with a pass at 5.5 and rounding to one decimal half up
- **WHEN** a learner's weighted average is 5.45
- **THEN** the final grade is stored as 5.5 and passes

#### Scenario: A band without the pass flag

<!-- @e2e exclude covered by tests/Unit/Grading/GradeFormulaEvaluatorTest.php::testABandWithoutThePassFlagFails (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** a letter scale where band E has no pass flag
- **WHEN** a learner's final grade falls in band E
- **THEN** the final grade does not pass

### Requirement: A grade shows what it does to the final grade

The grade impact page of a `GradeEntry` MUST show the grade's value, its effective weight, the points it contributes, the period average and the current final grade with its pass status. A grade that is not yet visible MUST show the date it becomes visible to the learner.

#### Scenario: A teacher opens the impact of one grade

<!-- @e2e exclude partly covered by tests/unit-js/gradeImpactFigures.test.mjs (node: the page's weight, points contributed and period average for a grade of 7,5 with weight 2 and for a grade that takes its plan component's weight; broken code fails four cases) and tests/unit-js/gradeImpactReads.test.mjs (what the page reads). The final grade shown on the page is only read, not rendered, in a test. -->

- **GIVEN** a published grade of 7,5 in period 2 with weight 2
- **WHEN** the teacher opens its grade impact page
- **THEN** the page shows 7,5, the weight, the points contributed, the period 2 average and the current final grade

### Requirement: A teacher reads one grid of every learner and every component

The gradebook of a group MUST show one row per learner and one column per component of the group's plan, with each learner's mark per component and an average per column. A group without learners MUST say so.

#### Scenario: The gradebook of a class

<!-- @e2e exclude covered in part by tests/unit-js/cohortGradebookScenarios.test.mjs (node test: the grid is one row per learner and one averaged column per component); that the matrix renders the grid in a browser is not asserted -->

- **GIVEN** a group of 24 learners whose plan has four components
- **WHEN** the teacher opens the group's gradebook
- **THEN** a grid of 24 rows and four columns shows the marks, with an average under each column

#### Scenario: An empty group

<!-- @e2e exclude covered in part by tests/unit-js/cohortGradebookScenarios.test.mjs (node test: no learners give no rows and the view sets the text "No learners in this group."); the rendered page is not asserted -->

- **GIVEN** a group with no learners
- **WHEN** the teacher opens its gradebook
- **THEN** the page reads "No learners in this group."

### Requirement: The final grade is the weighted average of its component marks

For a curriculum plan with `formula: weighted-average`, the final grade MUST be the sum of each mark times its effective weight, divided by the sum of those weights. Each component's value, weight and contribution MUST appear in `FinalGrade.breakdown.components`.

#### Scenario: Two marks with different weights

<!-- @e2e exclude covered by tests/Unit/Grading/GradeAggregationEngineTest.php::testTwoMarksWithDifferentWeightsGiveTheirWeightedAverageAndBreakdown (phpunit); a calculation on register data, no screen of its own -->

- **GIVEN** a plan with component A of weight 1 and component B of weight 3
- **AND** published marks of 6.0 for A and 8.0 for B
- **WHEN** the final grade is computed
- **THEN** the final grade is 7.5
- **AND** the breakdown shows A contributing 6.0 and B contributing 24.0

### Requirement: A learner sees what one more mark would do to their average

On their own grades, a learner MUST be able to enter a possible next mark with its weight and see what their average and final grade would become. The system MUST show this as a forecast and MUST NOT save it as a grade.

#### Scenario: A learner tries a possible next mark

<!-- @e2e exclude covered by NextMarkEffectTest::testAPossibleNextMarkShowsTheAverageItWouldBecome (phpunit) -->

- **GIVEN** learner Fenna with an average of 5.4 in a subject
- **WHEN** she enters a possible next mark of 7.0 with weight 2
- **THEN** the page shows the average it would become and whether she would then pass
- **AND** no grade is saved

### Requirement: A final grade says what the next test does

When the roll-up writes a final grade whose plan uses the weighted average, it MUST also write, from the final grade's own breakdown and its curriculum plan: the marks times their weights added up (`weightedSum`, one decimal) and the weights added up (`weightTotal`); the plan's pass mark on the final value (`passMark`, its pass rule without a component); the plan's first component the learner has no mark for (`nextTestName`, its label; `nextTestWeight`); the earliest due date of an assignment of her group that tests that component (`nextTestDueAt`); the lowest mark, to one decimal and rounded up, that brings her average back to the pass mark (`markNeeded`, null when she passes already or no mark of the scale can); and three whole marks around that mark, or around her average when she passes, each with the average it would give (`ifLowerMark`/`ifLowerAverage`, `ifMark`/`ifAverage`, `ifHigherMark`/`ifHigherAverage`, averages to one decimal, halves up). It MUST copy the course's name (`courseName`) and mark the final grade it writes as `current`, and the learner's final grades of the same course under another plan as not current. A failure to read the plan or the assignments MUST NOT stop the final grade itself from being written. A grade entry MUST carry its component's label from the plan (`componentLabel`).

The pupil reads these as sentences (board vaartveld/Detail, D-4: a sentence instead of a calculator); the forecast she types herself stays the requirement above.

#### Scenario: Wiskunde A under 5,5
<!-- @e2e exclude covered by SubjectStandingTest::testTheBoardsWiskundeA (phpunit) -->

- **GIVEN** Fenna's Wiskunde A plan with SO hoofdstuk 1 (1×), Toets hoofdstuk 1 en 2 (3×), SO hoofdstuk 3 (1×) and Toets hoofdstuk 3 en 4 (3×), pass mark 5,5
- **AND** her marks 6,1, 4,7 and 5,8 on the first three
- **AND** her group's assignment for Toets hoofdstuk 3 en 4 is due on 10 November
- **WHEN** the roll-up writes her final grade
- **THEN** it holds `weightedSum` 26,0, `weightTotal` 5, value 5,2, `nextTestName` "Toets hoofdstuk 3 en 4", `nextTestWeight` 3 and `nextTestDueAt` 10 November
- **AND** `markNeeded` is 6,0, and a 5,0, 6,0 and 7,0 give 5,1, 5,5 and 5,9

#### Scenario: Last year's final grade is not current
<!-- @e2e exclude covered by SubjectStandingReaderTest::testOlderFinalGradesAreNoLongerCurrent, ::testRetireOthersSkipsRetiredAndForeignRows and ::testTheFieldsNameHerGroupsNextTest (phpunit) -->

- **GIVEN** Fenna's final grade for Engels of last year's plan
- **WHEN** the roll-up writes her Engels final grade of this year's plan
- **THEN** this year's is current and last year's is not

## Standards

Schema.org `Grade`; NL VO PTA/SE convention as a `CurriculumPlan` profile + `GradeScale` 1.0–10.0; ECTS A–F; AVG-Onderwijs (parent vs 18+-learner notification rights); Open Onderwijs API `results` endpoint shape for HE result publication (follow-up, out of scope here).

## Data Model

All in OpenRegister. New: `GradeScale`, `GradeEntry`, `FinalGrade`, (`NotificationPreference` if OR doesn't already provide one). Consumes: `CurriculumPlan` (`school-structure`), `Submission` (`assignments`), `AssessmentResult` (`assessment`), `Session` (participation), `LtiToolPlacement` (`course-management` — cross-referenced as the source of `GradeEntry.ltiToolPlacementId` for `sourceKind: lti-ags`). One ADR-031 PHP exception: `GradeFormulaEvaluator` (only if a formula exceeds JSON-logic). See `docs/ARCHITECTURE.md`.

## Out of Scope

- Centraal-Examen (CE) result import and the CE+SE→eindcijfer combination — that's a DUO/`data-exchange` concern.
- Cross-school cohort analytics and benchmarking (handled by launchpad via runtime GraphQL).
- Transcript / diploma-supplement document generation (the `certification` spec issues the credential; DocuDesk does templating).
- AI-assisted grading (would be an `AiFeature` registration; not in scope).
