---
slug: course-management
title: Course Management
status: done
feature_tier: must
depends_on_adrs: [adr-001, adr-002, adr-011]   # TODO until ADRs land
created: 2026-05-11
---

# Course Management

## Purpose
Course Management ranks #2 of 354 canonical features (153 demand, 43 tenders, 12 competitors). All 13 OSS LMS leaders ship it; the differentiator is a modern Vue/NL-Design surface — insight #16 says "OSS LMS leaders all share dated UX". Without authoring, Scholiq cannot anchor the LVS, eLearning, training, and certification surfaces above it.

## What
Authoring of courses, modules, and lessons; cloning of templates; ordered learning paths; published-vs-draft state; ECTS workload declaration for HE; programme-committee approval workflow for HE catalog changes; Open Onderwijs API publication so external sites and student portals consume one source. Content runtime is cmi5 + xAPI primary, with a SCORM 1.2/2004 shim for legacy packages.

## User Stories
- As an HE administrator, I want the course catalog exposed via Open Onderwijs API so external apps and the institution website pull from one source.
- As a board member, I want catalog changes to go through programme committee approval so curriculum governance is auditable.
- As an administrator, I want each module to declare ECTS workload so totals match the 60-credit-per-year Bologna rule.
- As a student, I want the catalog to tell me up-front whether I meet a course prerequisite so I do not waste time on a denied registration.
- As an instructional designer, I want to clone a published course as a draft so I can prepare next year's edition without breaking the live one.

## Acceptance Criteria
- GIVEN an instructional designer opens a published course, WHEN they click "Clone for next year", THEN a draft copy is created with a new academic year tag and zero enrolments.
- GIVEN a student opens the catalog, WHEN a course has unmet prerequisites, THEN the enrol button is disabled and the failing prerequisite is named in plain text.
- GIVEN a programme committee approves a catalog change, WHEN approval is recorded, THEN the change becomes visible in OOAPI within 5 minutes.
- GIVEN a `Course` transitions to `published`, WHEN the publication contract's field mapping is applied, THEN a `DataExchangeJob` (`target: ooapi-catalog`) carries the OOAPI 5.0 `course` resource fields (ECTS, language, level) to the catalog publication surface hosted by opencatalogi — Scholiq itself serves no `/ooapi/v5/*` endpoint.

## Requirements

### Requirement: Course/Module/Lesson hierarchy in OpenRegister
The system MUST support Course → Module → Lesson hierarchy persisted as OpenRegister objects.

#### Scenario: Persist course hierarchy as OpenRegister objects

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** an instructional designer authoring a course with modules and lessons
- **WHEN** the course, its modules, and their lessons are saved
- **THEN** the system persists the Course → Module → Lesson hierarchy as related OpenRegister objects

### Requirement: Publish course catalog via OOAPI 5.0

The system MUST NOT serve OOAPI 5.0 endpoints itself. Instead it MUST define the OOAPI 5.0 catalog
**publication contract**: (a) which objects are eligible for publication — `Course` and `Programme` with
`lifecycle: published`, with `Cohort` representing a specific "run" of a course or programme; (b) the
**field mapping** from Scholiq's objects to OOAPI 5.0 resources — `Course → course`, `Programme → program`,
`Cohort → offering` — keyed to RIO `opleidingseenheid` / `aangeboden opleiding` identifiers where the
institution has recorded them, and omitted otherwise; and (c) the **publication lifecycle** — a `publish`
transition on `Course` or `Programme` MUST queue a `DataExchangeJob` (`direction: sync`,
`target: ooapi-catalog`, per the `data-exchange` spec's delegation mechanism) so the catalog reflects the
change, and an `archive` transition MUST queue the matching unpublish/removal sync. The public `/ooapi/v5/*`
HTTP surface and the OOAPI 5.0 wire protocol are served by **opencatalogi**; the field-mapping adapter is
hosted in **openconnector**. Scholiq implements neither.

#### Scenario: Publishing a course queues a catalog-sync job, not a scholiq-served endpoint

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a `Course` with `lifecycle: draft` and its required OOAPI mapping fields populated (`code`,
  `name`, `level`, `language`)
- **WHEN** an instructional designer transitions it to `published`
- **THEN** the system queues a `DataExchangeJob` with `direction: sync` and `target: ooapi-catalog` carrying
  the OOAPI 5.0 `course` resource field mapping
- **AND** Scholiq itself exposes no `/ooapi/v5/*` route — the catalog request is served by opencatalogi

#### Scenario: Unpublishing removes the catalog entry

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a `Course` or `Programme` with `lifecycle: published`
- **WHEN** it is archived
- **THEN** the system queues a corresponding unpublish `DataExchangeJob` (`target: ooapi-catalog`) so the
  opencatalogi-hosted OOAPI 5.0 catalog removes or deprecates the entry

#### Scenario: Field mapping covers course, program, and offering resources keyed to RIO where available

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `Programme` that aggregates `Course`s and a `Cohort` representing one specific run of a course
- **WHEN** the publication contract's field mapping is applied
- **THEN** the `Course` maps to the OOAPI `course` resource, the `Programme` maps to the OOAPI `program`
  resource, and the `Cohort` maps to the OOAPI `offering` resource
- **AND** each mapped resource carries its RIO `opleidingseenheid` / `aangeboden opleiding` identifier when
  the source object has one, and omits the RIO identifier field otherwise

### Requirement: Run cmi5 + xAPI natively with SCORM shim

The system MUST run cmi5 + xAPI content natively via a real LRS ingest endpoint
(`POST /api/lrs/statements`, `GET /api/lrs/statements`) that authenticates the caller (a signed cmi5 launch
JWT minted by `Cmi5LaunchTokenService`, or a Nextcloud session that passes the CSRF check), stamps
`verified_actor_id` server-side from the authenticated identity, NEVER from the posted statement's `actor.*`
fields, and persists the statement as an `XapiStatement` OpenRegister object. The `xapi-statement` schema MUST
NOT let a learner create statements through the generic object API; learners read only their own statements.
Launching a cmi5 AU MUST mint a signed RS256 launch token once an administrator has provisioned the key-pair,
hand the token to the AU only through a single-use fetch URL (never in the launch URL), and the launch endpoint
MUST return HTTP 503 with a human-readable body while `Cmi5LaunchTokenService::isEnabled()` is false. A
statement whose actor cannot be authenticated MUST NOT be stored. The SCORM 1.2 shim posts its statements to the
same endpoint; the SCORM 2004 shim and a cmi5 package importer remain follow-ups.

#### Scenario: Run cmi5/xAPI content with SCORM fallback

<!-- @e2e exclude covered by tests/unit-js/lessonPlayerLaunch.test.mjs 'a cmi5 package launches, is unavailable without a package or service, and reports a refusal' (the cmi5 launch against the LRS; node unit test, npm run test:js-unit) and tests/unit-js/scorm12Runtime.test.mjs (the SCORM 1.2 shim and the statement it posts); SCORM 2004 is a follow-up and has no test -->
- **GIVEN** a lesson backed by a content package
- **WHEN** a learner launches the lesson
- **THEN** the system runs cmi5 + xAPI content natively
- **AND** it runs SCORM 1.2 packages through the compatibility shim, which posts to the same LRS endpoint (SCORM 2004 is a follow-up)


#### Scenario: A SCORM 1.2 package's completion status produces a recognised xAPI statement

<!-- @e2e exclude covered by tests/unit-js/scorm12Runtime.test.mjs 'completed/passed map to the XapiCompletionHandler-recognised verbs' (node unit test, npm run test:js-unit) and LrsControllerTest::testSessionCallerIsStamped (phpunit) -->

- **GIVEN** a `Lesson` with `contentType: "scorm12"` and a learner has launched it
- **WHEN** the package calls `LMSSetValue('cmi.core.lesson_status', 'completed')` (or `'passed'`)
- **THEN** an xAPI statement is built with `verb.id` equal to `http://adlnet.gov/expapi/verbs/completed` or
  `.../passed`, the same IRIs `XapiCompletionHandler` already recognises
- **AND** the statement is POSTed to learniq's LRS endpoint `POST /api/lrs/statements`, which stamps the
  signed-in learner as `verified_actor_id`

#### Scenario: A cmi5 lesson gracefully degrades until the sibling ingest change ships

<!-- @e2e exclude covered by tests/unit-js/lessonPlayerLaunch.test.mjs 'a cmi5 package launches, is unavailable without a package or service, and reports a refusal' (a 404 and a 503 both set cmi5.available to false and end the launching state; seen failing with the 503 no longer treated as unavailable; the template shows the empty state when cmi5.available is false, its wording is not asserted) -->

- **GIVEN** a `Lesson` with `contentType: "cmi5"` and the launch endpoint answers 503 (no cmi5 launch key
  provisioned yet) or 404
- **WHEN** a learner opens the lesson
- **THEN** `LessonPlayer.vue` shows a clear "cmi5 playback is not yet available for this lesson" empty state
- **AND** no unhandled error or infinite loading spinner is shown


#### Scenario: A learner's completed AU produces a queryable xAPI statement

- **GIVEN** a Lesson with `contentType: cmi5` and a learner with a valid, unexpired launch JWT
- **WHEN** the AU posts a `completed` statement to `POST /api/lrs/statements`
- **THEN** the statement is persisted as an `XapiStatement` with `verified_actor_id` set to the
  authenticated learner's identity
- **AND** the statement is queryable via `GET /api/lrs/statements`, scoped to that learner for a non-admin caller

<!-- @e2e exclude Server-to-server AU call with a launch token, no UI; pinned by tests/Unit/Controller/LrsControllerTest.php. -->

#### Scenario: A forged actor claim in the statement body is ignored

- **GIVEN** a learner is authenticated with their own valid launch JWT
- **WHEN** they post a statement whose `actor.account.name` claims a different learner's identifier
- **THEN** the persisted `XapiStatement.verified_actor_id` is the authenticated caller's own identity
- **AND** it is NOT the identifier claimed in `actor.account.name`

<!-- @e2e exclude Trust boundary of the ingest endpoint, no UI; pinned by tests/Unit/Controller/LrsControllerTest.php. -->

#### Scenario: Launch is unavailable before the signing key is provisioned

- **GIVEN** `Cmi5LaunchTokenService::isEnabled()` returns false (no RS256 key-pair provisioned yet)
- **WHEN** a learner attempts to launch a `cmi5` Lesson
- **THEN** the launch endpoint returns HTTP 503 with a human-readable error body
- **AND** no launch token is issued

<!-- @e2e exclude Depends on instance key state; pinned by tests/Unit/Controller/Cmi5LaunchControllerTest.php, and the lesson player empty state by tests/e2e/spec-coverage/progress-tracking.spec.ts. -->

#### Scenario: The launch token never travels in the launch URL

- **GIVEN** a provisioned key and a learner who may read the lesson
- **WHEN** the learner launches the cmi5 lesson
- **THEN** the answer carries `endpoint`, `fetchUrl`, `actor`, `activityId` and `registration`, and no token
- **AND** the fetch URL hands out the token once, and a second call is refused

<!-- @e2e exclude Token hand-off, no UI; pinned by tests/Unit/Controller/Cmi5LaunchControllerTest.php. -->

#### Scenario: SCORM 2004 is not claimed done

- **GIVEN** a Lesson with `contentType: scorm2004`
- **WHEN** the wedge plan is read
- **THEN** `openspec/WEDGE-PLAN.md` names the SCORM 2004 shim as a follow-up rather than a blanket "built" status

<!-- @e2e exclude Documentation state, no UI; checked by reading openspec/WEDGE-PLAN.md. -->

### Requirement: Place an LTI 1.3 tool inside a lesson via a dedicated placement object

The system MUST support placing an external LTI 1.3 tool inside a Course or Lesson as an
`LtiToolPlacement` OpenRegister object: `lessonId` (reference to the placing `Lesson`, nullable
when the placement is course-level), `courseId` (reference to the placing `Course`, nullable
when the placement is lesson-level), `openconnectorDeploymentId` (the UUID of the corresponding
`lti_deployment` registration in openconnector's register), `launchMode`
(`resource-link | deep-linking`), and, when AGS grade passback is desired,
`curriculumPlanId` / `gradeEntryComponentId` / `gradeScaleId` naming which grading component the
tool's scores feed. A `Lesson` with `contentType: lti` MUST set `contentRef` to the UUID of its
`LtiToolPlacement`, not a raw URL — a static link cannot carry a signed OIDC launch.

@e2e exclude Pure backend/data-model requirement — no dedicated browser journey; covered by PHPUnit schema tests

#### Scenario: An LtiToolPlacement names its openconnector registration

- **GIVEN** an instructional designer places an external LTI tool inside a Lesson
- **WHEN** the `LtiToolPlacement` is saved with `lessonId` and `openconnectorDeploymentId` set
- **THEN** the Lesson's `contentType` is `lti` and its `contentRef` equals the
  `LtiToolPlacement`'s UUID

#### Scenario: A placement configured for grade passback names its curriculum mapping
<!-- @e2e exclude covered by LtiToolPlacementGradePassbackFieldsTest::testAPlacementConfiguredForGradePassbackNamesItsCurriculumMapping (phpunit); no screen of its own is driven -->

- **GIVEN** an `LtiToolPlacement` intended to feed AGS scores into the gradebook
- **WHEN** it is saved with `curriculumPlanId`, `gradeEntryComponentId`, and `gradeScaleId` set
- **THEN** those three fields are persisted on the placement, not inferred from any LTI protocol
  metadata

### Requirement: Course declares an ECTS credit value

The `Course` object MUST support an `ectsCredits` field (nullable number, `minimum: 0`) declaring the
Bologna-style credit value the course/module contributes toward a learner's cumulative EC total. The field
MUST be additive — existing `Course` rows leave it `null` — and MUST NOT be required, since `po`/`vo`/
`corporate` courses (which do not participate in ECTS-bearing programmes) never need to set it. Any
consumer summing a learner's earned credits MUST treat a `null` `ectsCredits` as `0`, not as an error.

#### Scenario: A course declares its ECTS value

<!-- @e2e exclude Pure OpenRegister schema field; no scholiq DOM surface. Consumed by the study-progress capability's BsaProgressEvaluator, itself covered by PHPUnit as referenced in that spec. -->

- **GIVEN** an HBO/WO course being authored
- **WHEN** the instructional designer sets `ectsCredits` to a positive number
- **THEN** the value persists on the `Course` object
- **AND** it is available to any downstream credit-summing calculation (e.g. the `study-progress`
  capability's `BsaProgressEvaluator`)

#### Scenario: An existing course without a declared credit value defaults to zero for summation

<!-- @e2e exclude Null-handling verified by the study-progress capability's BsaProgressEvaluatorTest; no scholiq DOM surface here. -->

- **GIVEN** a pre-existing `Course` row with `ectsCredits` unset (`null`)
- **WHEN** a downstream calculation sums a learner's earned credits across their passed courses
- **THEN** that course contributes `0` EC to the total
- **AND** the calculation does not error

### Requirement: A Lesson's body is authored as an ordered list of typed content blocks

The system SHALL support authoring a `Lesson`'s body as `blocks`, an ordered array of typed content blocks,
each `{blockId, type, order}` plus exactly one payload matching `type`: `richText` (inline markdown text),
`media` (a pointer to an existing `Material` UUID — covers image, video, file attachment, and cmi5/SCORM
package reference blocks via `Material.kind`), `quiz` (a pointer to an existing `Assessment` UUID),
`assignment` (a pointer to an existing `Assignment` UUID), or `ltiTool` (a pointer to an existing
`LtiToolPlacement` UUID). `Lesson.contentType: text` denotes a native, block-composed lesson; `contentRef`
remains required for every other `contentType` value (`video`, `scorm12`, `scorm2004`, `cmi5`, `lti`,
`quiz`) exactly as before, but is NOT required when `contentType: text` and `blocks` is populated — no
existing packaged-content lesson's validation changes.

#### Scenario: An instructional designer composes a lesson from mixed blocks

- **GIVEN** a `Lesson` with `contentType: text`
- **WHEN** the instructional designer adds a `richText` block, a `media` block pointing at an existing
  `Material`, and a `quiz` block pointing at an existing `Assessment`, in that order
- **THEN** `Lesson.blocks` persists all three blocks with their `order` and type-specific payload
- **AND** `contentRef` is not required for this `Lesson`

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: A media block references an existing Material rather than duplicating file metadata

- **GIVEN** a `Material` already exists (`kind: video`, `fileRef` set) attached to the same `Lesson`
- **WHEN** the instructional designer adds a `media` block and selects that `Material`
- **THEN** the block persists only the `Material`'s UUID — no `fileRef`, `kind`, or file bytes are
  duplicated onto the block

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: Packaged-content lessons are unaffected

- **GIVEN** an existing `Lesson` with `contentType: cmi5` and `contentRef` set to a launch URL
- **WHEN** the `Lesson` is saved without any change
- **THEN** `contentRef` is still required and validation is unchanged — the conditional relaxation applies
  only to `contentType: text`

<!-- @e2e exclude Schema-level regression on an unrelated contentType; covered by PHPUnit schema validation tests (CourseAuthoringRegisterTest), no new browser journey -->

### Requirement: Lessons within a Course and blocks within a Lesson are reorderable by drag-and-drop and by keyboard

The system SHALL provide drag-and-drop reordering of `Lesson`s within a `Course` (writing `Lesson.order`)
and of blocks within a `Lesson` (writing each block's `order`), AND SHALL provide an equivalent
keyboard-operable reordering control (move up / move down) for both, so that reordering is never
drag-only. This satisfies WCAG 2.1 AA success criterion 2.1.1 (Keyboard) — a legal duty for an app serving
publicly funded Dutch schools (po/vo/mbo/hbo) under the Tijdelijk besluit digitale toegankelijkheid
overheid / EN 301 549, and a commitment `nextcloud-app`'s own spec already declares (WCAG 2.1 AA).

#### Scenario: A teacher reorders lessons within a course by drag-and-drop

- **GIVEN** a `Course` with three `Lesson`s in order 1, 2, 3
- **WHEN** the teacher drags the third lesson to the first position in `CourseBuilder`
- **THEN** the three `Lesson`s persist with `order` 1, 2, 3 reflecting the new sequence

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: A teacher reorders lessons within a course using only the keyboard

- **GIVEN** a `Course` with three `Lesson`s in order 1, 2, 3
- **WHEN** the teacher tabs to the third lesson's "Move up" control and activates it twice, using no
  pointer device
- **THEN** the same `order` mutation as the drag-and-drop scenario is persisted
- **AND** the move is announced to assistive technology (e.g. "Lesson moved to position 1 of 3")

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: A teacher reorders blocks within a lesson using only the keyboard

- **GIVEN** a `Lesson` with a `richText` block followed by a `quiz` block
- **WHEN** the teacher moves the `quiz` block up using its keyboard-operable control
- **THEN** `Lesson.blocks` persists the `quiz` block's `order` ahead of the `richText` block's `order`

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

### Requirement: A Course declares its display order among sibling modules

The system SHALL support an `order` field (nullable integer) on `Course`, used to sequence sibling child
`Course`s ("modules") sharing the same `parentCourseId`. The field MUST be additive — existing `Course` rows
leave it `null` — and any UI listing sibling modules MUST treat `null` as sorting after every module with an
explicit `order` value (append-to-end), never as an error or as position zero.

#### Scenario: A designer sets module order in the course builder

- **GIVEN** a `Course` with two child modules, both `order: null`
- **WHEN** the designer arranges them in `CourseBuilder` and saves
- **THEN** both modules persist explicit, distinct `order` values reflecting the arrangement

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: A pre-existing module without an order value sorts last, not first

<!-- @e2e exclude covered by CourseTemplateServiceTest::testAModuleWithANullOrderIsListedAfterOrderOne (phpunit) -->

- **GIVEN** two sibling modules, one with `order: 1` and one with `order: null`
- **WHEN** `CourseBuilder` renders the module list
- **THEN** the `order: 1` module is listed first and the `order: null` module is listed after it

### Requirement: A Course structure can be saved as a reusable template and instantiated

The system SHALL support a `CourseTemplate` object capturing a Course→Module→Lesson skeleton (module and
lesson names, order, `contentType`, and lightweight block placeholders — not live content references or
learner data) plus an optional `CurriculumPlan` skeleton (`kind`, `formula`, `components`, `periods`,
`passRules`, in the same shape `CurriculumPlan` itself already uses), captured either from an existing
`Course` ("Save as template") or authored from scratch, and instantiated into a new, independent `Course`
tree (and, when the skeleton is present, a new `CurriculumPlan`) that shares no object references with the
source.

#### Scenario: An instructional designer saves a published course as a template

- **GIVEN** a published `Course` with two modules and several lessons
- **WHEN** the designer chooses "Save as template" in `CourseBuilder`
- **THEN** a `CourseTemplate` is created capturing the module/lesson names, order, and content types
- **AND** the source `Course` and its `Lesson`s are unchanged

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: Instantiating a template creates a fresh, independent course tree

- **GIVEN** a `CourseTemplate` with two modules and three lessons across them
- **WHEN** the designer instantiates it as a new course
- **THEN** a new `Course` in `lifecycle: draft` is created, with new child `Course`s and `Lesson`s matching
  the template's structure, each with a freshly generated UUID
- **AND** the new `Course` has zero enrolments — fulfilling the "Clone for next year" acceptance criterion
  this spec declared above

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

#### Scenario: The server builds the template and the new course, with the user's own permissions

- **GIVEN** a designer in `CourseBuilder`
- **WHEN** they save the course as a template, or create a course from a template
- **THEN** one request to learniq does the work (`POST /api/courses/{id}/save-as-template` or
  `POST /api/course-templates/{id}/instantiate`), and every object it reads or writes goes through
  OpenRegister with the designer's own permissions
- **AND** the tenant of what is written comes from the source course or the template, not from the request
- **AND** a designer OpenRegister does not let create the objects is refused with 403 and nothing is written

<!-- @e2e exclude Server-side authorization and payload shape; verified by PHPUnit CourseTemplateServiceTest (testSaveAsTemplateWithoutPermissionIsForbidden, testInstantiateWithoutPermissionIsForbidden, testInstantiateCreatesAnIndependentDraftTree) and CourseTemplateControllerTest. The happy paths through the CourseBuilder buttons stay covered by course-authoring-ux.spec.ts. -->

#### Scenario: A failed instantiation leaves no partial course behind

- **GIVEN** a template with modules and lessons
- **WHEN** one of the writes fails while the new course is being built
- **THEN** every object that request already created is removed again, newest first
- **AND** the designer sees that the course could not be created

<!-- @e2e exclude A write failing half way cannot be provoked from the browser; verified by PHPUnit CourseTemplateServiceTest::testAFailedInstantiationRemovesWhatItCreated. -->

#### Scenario: The course builder reads all lessons of a course in one query

- **GIVEN** a course with several modules
- **WHEN** `CourseBuilder` opens it
- **THEN** it makes one request (`GET /api/courses/{id}/structure`), and the server reads the lessons of every
  module in one OpenRegister query on the list of module ids
- **AND** modules and lessons arrive sorted by `order`, with a missing order last

<!-- @e2e exclude The number of queries is not visible in the DOM; verified by PHPUnit CourseTemplateServiceTest::testStructureReadsAllLessonsInOneQuery. The rendered order stays covered by course-authoring-ux.spec.ts. -->

### Requirement: LessonPlayer renders a Lesson's authored blocks

When `Lesson.contentType` is `text`, `LessonPlayer.vue` SHALL render `lesson.blocks` in `order`, dispatching
each block to a renderer by `type`: `richText` renders its markdown as sanitised HTML, `media` resolves and
renders the referenced `Material` (image/video/file/link per `Material.kind`), `quiz` embeds the referenced
`Assessment`'s take-flow, `assignment` renders a summary card linking to the referenced `Assignment`, and
`ltiTool` triggers the same opaque launch-delegation flow the existing `contentType: lti` branch already
uses, scoped to that one block rather than the whole lesson.

#### Scenario: A learner opens a native lesson and sees its composed blocks in order

- **GIVEN** a `Lesson` with `contentType: text` and three blocks (`richText`, `media`, `quiz`) in that order
- **WHEN** a learner opens the lesson in `LessonPlayer`
- **THEN** the three blocks render in their persisted order, each via its type-specific renderer

<!-- @e2e tests/e2e/spec-coverage/course-authoring-ux.spec.ts -->

### Requirement: Course and Lesson declare which competencies they teach

The `Course` object MUST support a `competencyIds` field (array of `format: uuid` `$ref: Competency`,
default `[]`) declaring which competencies (from the `competency` capability's taxonomy) this course
teaches, and the `Lesson` object MUST support the same field at lesson granularity. Both fields MUST be
additive — existing `Course`/`Lesson` rows leave `competencyIds` as an empty array — and MUST NOT be
required. `Lesson.learningObjectives` (the existing free-text `string[]`) MUST remain unchanged and
continue to accept free text; its description gains a note pointing authors at `competencyIds` for
anything that needs to roll up into a learner's `CompetencyAttainment` or be queried structurally, since
`learningObjectives` itself is not linked to the taxonomy and never rolls up.

#### Scenario: A course declares the competencies it teaches

<!-- @e2e exclude Pure OpenRegister schema field; no scholiq DOM surface beyond the declarative manifest pages the course-management spec already covers. Consumed by the competency capability's alignment view. -->

- **GIVEN** a `Course` being authored
- **WHEN** the instructional designer sets `competencyIds` to one or more `Competency` UUIDs
- **THEN** the values persist on the `Course` object
- **AND** they are queryable by the `competency` capability's alignment and skills-gap views

#### Scenario: An existing course or lesson without declared competencies is unaffected

<!-- @e2e exclude Additive-field default-value handling; no DOM surface. -->

- **GIVEN** a pre-existing `Course` or `Lesson` row with no `competencyIds` set
- **WHEN** it is read
- **THEN** `competencyIds` resolves to an empty array and the row behaves exactly as it did before this
  change

### Requirement: Course declares prerequisite courses via a relation, not a separate `Prerequisite` entity

The `Course` object MUST support a `prerequisiteCourseIds` field: an array of `$ref Course` UUIDs
(additive, default `[]`), naming the courses a learner MUST hold a `completed` `Enrolment` for before they
may enrol in this course. This corrects the Data Model claim elsewhere in this spec that a separate
`Prerequisite` OpenRegister entity exists — no such schema exists, was ever built, or is being introduced by
this requirement; the relation is a plain array-of-`$ref` field on `Course`, structurally identical to the
existing `CurriculumPlan.requiredCourseIds`/`electiveCourseIds` and `Course.programmeIds` fields. The field
MUST NOT be required — existing `Course` rows leave it `[]`/absent, and courses with no prerequisites are
unaffected. Enforcement (blocking enrolment when a prerequisite is unmet) is specified in the `enrolment`
capability's "Validate prerequisites before persistence" requirement, not here — this requirement covers
only the relation's existence and shape.

#### Scenario: A course declares one or more prerequisite courses

<!-- @e2e exclude Pure OpenRegister schema field; no scholiq DOM surface for declaring the relation itself. Consumed by the enrolment capability's EnrolmentPrerequisiteListener, covered by PHPUnit as referenced in that spec. -->

- **GIVEN** an instructional designer authoring a course
- **WHEN** they set `prerequisiteCourseIds` to one or more existing `Course` UUIDs
- **THEN** the value persists on the `Course` object
- **AND** it is available to the `enrolment` capability's prerequisite check

#### Scenario: A course with no declared prerequisites is unaffected

<!-- @e2e exclude Pure OpenRegister schema field; null-handling verified by PHPUnit against EnrolmentPrerequisiteListener. -->

- **GIVEN** a pre-existing `Course` row with `prerequisiteCourseIds` unset (`[]`/absent)
- **WHEN** a learner attempts to enrol
- **THEN** no prerequisite check blocks the enrolment

### Requirement: Lesson declares per-learner release conditions

The `Lesson` object MUST support a `releaseConditions` field: an array of condition objects, each with a
`kind` (`lesson-completed` | `assessment-min-score`), and — depending on `kind` — a `lessonId` (`$ref
Lesson`), an `assessmentId` (`$ref Assessment`, cross-referencing the `assessment` capability's schema),
and/or a `minScore` (number). The field MUST be additive (default `[]`) and AND-combined: a `Lesson` is
available to a learner only when every listed condition is satisfied for that learner. A `lesson-completed`
condition MUST be satisfied by the existence of an `XapiStatement` for the referenced `Lesson` whose
`verified_actor_id` matches the learner and whose `verb` indicates completion or passing. An
`assessment-min-score` condition MUST be satisfied per the `assessment` capability's equivalent requirement
on `Assessment.releaseConditions`. Evaluation MUST happen per-learner at request time via the shared
`LessonReleaseEvaluator` service — it MUST NOT be materialised as a schema-level calculation, because
availability differs per learner while the `Lesson` row is shared across every learner enrolled in the
course. A `Lesson` with an empty/absent `releaseConditions` array is available to every enrolled learner as
soon as it is published, matching today's behaviour. When a learner opens a `Lesson` in `LessonPlayer.vue`
regardless of its `contentType` (`text`, `video`, `scorm12`, `scorm2004`, `cmi5`, `lti`, `quiz`), the system
MUST evaluate `releaseConditions` before rendering the lesson's content and render a locked state naming
the unmet condition when unavailable.

#### Scenario: A lesson is unavailable until its prerequisite lesson is completed

- **GIVEN** a `Lesson` B with `releaseConditions: [{kind: "lesson-completed", lessonId: <Lesson A's id>}]`
- **AND** a learner enrolled in the course who has not completed Lesson A
- **WHEN** the learner opens Lesson B in `LessonPlayer`
- **THEN** the system renders a locked state naming Lesson A as the unmet condition instead of the lesson
  content

<!-- @e2e tests/e2e/spec-coverage/adaptive-release.spec.ts#lesson-locked-until-prerequisite-lesson-completed -->

#### Scenario: A lesson unlocks once its prerequisite lesson is completed

- **GIVEN** the same `Lesson` B from the scenario above
- **AND** the learner now holds a completion `XapiStatement` for Lesson A
- **WHEN** the learner opens Lesson B in `LessonPlayer`
- **THEN** the lesson content renders normally

<!-- @e2e tests/e2e/spec-coverage/adaptive-release.spec.ts#lesson-unlocks-once-prerequisite-lesson-completed -->

### Requirement: Lesson supports drip release relative to each learner's own enrolment date

The `Lesson` object MUST support an `availableAfterDays` field: a nullable, non-negative integer declaring
the number of days after the learner's OWN `Enrolment.created` timestamp (for the lesson's course) before
the lesson becomes available to that learner. `availableAfterDays` MUST NOT be materialised as a
schema-level calculated field — the resolved per-learner instant (`enrolment.created + N days`) differs per
learner sharing the same `Lesson` row, so only the static duration is stored on the schema; the per-learner
resolution happens in `LessonReleaseEvaluator` at request time, reading the requesting learner's own
`Enrolment`. When set, this gate applies in addition to any `releaseConditions` — a `Lesson` is available
to a learner only once both are satisfied.

#### Scenario: A lesson is locked until N days after the learner's own enrolment date

- **GIVEN** a `Lesson` with `availableAfterDays: 7`
- **AND** a learner whose `Enrolment` for the course was created 3 days ago
- **WHEN** the learner opens the lesson in `LessonPlayer`
- **THEN** the system renders a locked state showing the date it becomes available (4 days from now)

<!-- @e2e tests/e2e/spec-coverage/adaptive-release.spec.ts#lesson-locked-until-drip-delay-elapses -->

#### Scenario: Two learners with different enrolment dates see different unlock dates for the same lesson

<!-- @e2e exclude Per-learner date arithmetic verified by PHPUnit against LessonReleaseEvaluator; the single-learner locked-state rendering path is already covered by the scenario above. -->

- **GIVEN** a `Lesson` with `availableAfterDays: 7`
- **AND** learner A enrolled 10 days ago and learner B enrolled 1 day ago
- **WHEN** `LessonReleaseEvaluator` evaluates availability for each
- **THEN** the lesson is available to learner A and unavailable to learner B, from the same `Lesson` row

### Requirement: Import a Common Cartridge or Moodle course package into the Course/Lesson/Material hierarchy

The system MUST support importing an IMS Common Cartridge 1.3 package or a Moodle backup (`.mbz`) archive via
a `CoursePackageImportService` (ADR-031 "External-format import" exception, mirroring `QtiImportService`).
The importer MUST walk the package's manifest (`imsmanifest.xml` for Common Cartridge; `moodle_backup.xml`
for Moodle) and materialise its organization tree as `Course`/`Lesson` objects (a folder-level organization
node becomes a child `Course` via `parentCourseId`, a leaf item becomes a `Lesson`), its web content and
weblink resources as `Material` objects, and MUST delegate any embedded QTI or Common-Cartridge-format
assessment items to the existing item-import machinery (`QtiImportService::importFromDirectory()`) rather
than re-implementing item parsing. `LtiToolPlacement` objects MUST be created for embedded LTI resources,
reusing the placement shape the "Place an LTI 1.3 tool inside a lesson" requirement already defines. The
importer MUST NOT implement any wire protocol — parsing an uploaded archive is a one-shot file transform, not
a conversation with a live external system (see `design.md` "Routing: scholiq, not openconnector").

@e2e exclude Package parsing and object-graph creation is backend logic verified by PHPUnit against fixture
archives; no scholiq DOM surface for the parse itself (the resulting report and course ARE drivable — see the
"names every resource's outcome" and frontend requirements below).

#### Scenario: A Common Cartridge package materialises its course structure
<!-- @e2e exclude covered by CommonCartridgeImportGoldenTest::testEveryScenarioMakesTheRecordedCalls, CommonCartridgeImportGoldenTest::testPendingQtiEntriesResolveAgainstTheCreatedItems, CoursePackageImportServiceTest::testImportCommonCartridgeFixtureProducesExpectedReport (phpunit); no screen of its own is driven -->

- **GIVEN** a valid IMS Common Cartridge 1.3 archive with an organization tree, web content resources, and
  embedded QTI assessment items
- **WHEN** an authorised user imports the package
- **THEN** the system creates a `Course` (and child `Course`s for nested organization folders), `Lesson`
  objects in manifest order, `Material` objects for the web content resources, and `Item`/`ItemBank` objects
  for the embedded QTI content via the existing item-import machinery

#### Scenario: A Moodle backup materialises the same structural shapes
<!-- @e2e exclude covered by CoursePackageImportServiceTest::testImportMoodleFixtureProducesExpectedReport (phpunit); no screen of its own is driven -->

- **GIVEN** a valid Moodle `.mbz` archive with sections, modules, and a quiz module using single-answer
  questions
- **WHEN** an authorised user imports the package
- **THEN** the system creates the equivalent `Course`/`Lesson`/`Material`/`Item` objects from the Moodle
  section/module structure and the supported quiz-question subset

#### Scenario: An LTI resource becomes a placement, not an inline link
<!-- @e2e exclude covered by CommonCartridgeResourceRouterTest::testBasicLtiCreatesDegradedPlacement, CommonCartridgeResourceRouterTest::testFailedLtiLessonRemovesItsPlacement, CommonCartridgeResourceRouterTest::testMaterialWithoutIdDropsTheResource, CommonCartridgeResourceRouterTest::testPlacementWithoutIdDropsTheResource (phpunit); no screen of its own is driven -->

- **GIVEN** a Common Cartridge package containing a `basiclti` resource
- **WHEN** the package is imported
- **THEN** an `LtiToolPlacement` object is created and the corresponding `Lesson.contentType` is set to `lti`
  with `contentRef` naming the placement, matching the shape a manually-placed LTI tool would have

### Requirement: Every course-package import produces a CoursePackageImportReport naming every resource's outcome

The system MUST persist a `CoursePackageImportReport` OpenRegister object for every import attempt, carrying
`sourceFormat`, `sourceFilename`, `courseId` (nullable until a `Course` exists), `lifecycle`
(`running → succeeded | partial | failed`), summary counts (`resourcesTotal`, `resourcesImported`,
`resourcesDegraded`, `resourcesDropped`), and an `entries` array with one row per source-package resource:
`resourceIdentifier`, `resourceType`, `title`, `outcome` (`imported` | `degraded` | `dropped`), `targetType`,
`targetId`, and a human-readable `reason`. The system MUST NOT omit a resource from `entries` for any reason
— a resource type the importer does not support MUST still produce a `dropped` entry naming why, never a
silent absence. `lifecycle` MUST resolve to `succeeded` only when zero entries are `degraded` or `dropped`;
any package with at least one non-`imported` entry MUST resolve to `partial`, which is a normal, non-error
terminal state.

#### Scenario: A package with unsupported content still reports every resource

<!-- @e2e exclude Report-content correctness (one entry per source resource, zero omissions) is a data
     invariant verified by PHPUnit against fixture archives with a known resource count; the rendered report
     IS drivable — see the frontend requirement below for the DOM-facing scenario. -->

- **GIVEN** a Common Cartridge package containing a discussion-topic resource (no scholiq schema represents
  discussions)
- **WHEN** the package is imported
- **THEN** the `CoursePackageImportReport` contains an entry for that resource with `outcome: dropped` and a
  `reason` naming why, and the report's `lifecycle` resolves to `partial`, not `succeeded`

#### Scenario: A fully-supported package resolves to succeeded

<!-- @e2e exclude covered by CoursePackageImportReporterTest::testPersistReportSucceededWhenEverythingImported (phpunit) -->

- **GIVEN** a Common Cartridge package containing only resource types this importer fully supports
- **WHEN** the package is imported
- **THEN** every entry has `outcome: imported`, `resourcesDegraded` and `resourcesDropped` are both `0`, and
  the report's `lifecycle` resolves to `succeeded`

#### Scenario: A corrupt or unrecognised archive fails loudly, not silently

<!-- @e2e exclude Error-path verified by PHPUnit against a deliberately corrupt fixture archive; no DOM
     surface for the parse failure itself beyond the report the frontend requirement below covers. -->

- **GIVEN** an archive that is not a valid ZIP/gzipped-tar or has no recognisable manifest
- **WHEN** an import is attempted
- **THEN** the `CoursePackageImportReport` resolves to `lifecycle: failed` with a non-empty `errorMessage`,
  `courseId` remains `null`, and no partial `Course`/`Lesson`/`Material` objects are left behind

### Requirement: Export a full course as Common Cartridge and scholiq-native JSON with resolved file attachments

The system MUST support exporting a `Course` (and its `Lesson`/`Material`/`Item`/`Rubric`/`LtiToolPlacement`
descendants) as (a) an IMS Common Cartridge 1.3 package for interoperability with other LMS platforms and (b)
a scholiq-native JSON tree for lossless round-trip back into Scholiq, via a `CoursePackageExportController`
mirroring the existing `AuditPackExportController`'s in-memory-ZIP streaming pattern. `Material.fileRef`
bytes MUST be resolved through OpenRegister's native file-attachment API and included in the exported
package — the export MUST NOT reference file paths the recipient cannot resolve. Embedded assessment items
MUST be exported in QTI 3.0 form via the `assessment` capability's item-export capability, not re-serialised
by the course exporter. Export MUST respect the exporting user's own read authorization: a field an
OpenRegister `x-property-rbac` rule would hide from that user in the UI MUST NOT appear in the export.

#### Scenario: Exporting a course produces a portable Common Cartridge package

<!-- @e2e exclude covered by CoursePackageExportServiceTest::testExportCommonCartridgeContainsManifestAndResolvedFiles (phpunit) -->

- **GIVEN** a `Course` with `Lesson`s, `Material`s (including file-backed materials), and an `Assessment` with
  `Item`s
- **WHEN** an authorised user requests a Common Cartridge export
- **THEN** the system streams a ZIP containing an `imsmanifest.xml` organization tree, the resolved material
  file bytes, and the assessment items in QTI 3.0 form

#### Scenario: Exporting a course produces a lossless scholiq-native JSON tree

<!-- @e2e exclude covered by CoursePackageExportServiceTest::testExportScholiqJsonProducesALosslessTree, CoursePackageRoundTripTest::testScholiqJsonExportReimportsToAnEquivalentObjectGraph (phpunit) -->

- **GIVEN** the same `Course` as above
- **WHEN** an authorised user requests a scholiq-native export
- **THEN** the system streams a JSON document that, when re-imported into a Scholiq tenant, reproduces the
  same `Course`/`Lesson`/`Material`/`Item`/`Rubric` object graph

#### Scenario: Export never leaks a field the exporting user cannot already see

<!-- @e2e exclude RBAC-boundary verification is backend authorization logic tested by PHPUnit against a
     user without a privileged role, mirroring FinalGrade's existing x-property-rbac PHPUnit coverage; no
     DOM surface distinguishes "field present" from "field correctly redacted" without inspecting the raw
     response body, which PHPUnit does directly. -->

- **GIVEN** a `Course` containing a `GradeEntry`-adjacent field an unprivileged exporting user is not
  authorized to read
- **WHEN** that user requests an export
- **THEN** the exported package does not contain the restricted field, matching what OpenRegister's own
  object-read API would have returned to that user

### Requirement: Course-package frontend is declarative with one named custom view for the import report

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `CoursePackageImportReport`. The
only custom Vue component MUST be `CoursePackageImportView` — an upload surface that submits the package and
then renders the resulting `CoursePackageImportReport`'s `entries` table (filterable by `outcome`) so an
instructional designer sees every imported, degraded, and dropped resource in one place. No PHP CRUD
controller — `CoursePackageImportController`/`CoursePackageExportController` are thin per ADR-022, delegating
all parsing/generation to `CoursePackageImportService`/`CoursePackageExportService`.

<!-- @e2e exclude tests/e2e/spec-coverage/course-package-import-export.spec.ts was never created during this change's apply pass (tasks.md task 7.2 was left unchecked with no other file covering this flow) — verify-archive correction 2026-07-16: the file did not exist in the working tree, so the original @e2e reference was a false coverage claim. The upload/report/filter flow is exercised by CoursePackageImportServiceTest.php at the PHPUnit level (fixture-archive imports asserting entries/outcome counts); live-browser e2e coverage for CoursePackageImportView.vue remains outstanding follow-up work. -->

#### Scenario: An instructional designer uploads a package and sees the report

- **GIVEN** `CoursePackageImportView`
- **WHEN** an instructional designer uploads a course package
- **THEN** the resulting `CoursePackageImportReport` renders with its `entries` table, and the designer can
  filter it to `degraded`/`dropped` rows to see exactly what needs manual attention

### Requirement: A course leaves the school only through the sharing gate
The system MUST offer a share export, separate from the regular export, that refuses with the full list of reasons unless all of these hold: the course has a `license` that is an open Creative Commons licence or CC0; the course has an `author`; no lesson has its own non-open `license`; no material has a non-empty `license` outside the open set; the exporting user confirmed `noPupilData`; the exporting user confirmed `rightsCleared`. A lesson without its own licence MUST be judged by the course licence.

#### Scenario: A course with no licence is refused

@e2e tests/e2e/course-package-share-blockers.spec.ts
<!-- @e2e exclude covered by CourseSharingGateTest::testMissingLicenceAndAuthorAreNamed (phpunit: no licence names `licence-missing` with the course id and name) and CourseSharingControllerTest::testARefusalCarriesTheBlockers (phpunit: a blocked share answers 422 and carries the blockers) -->
- **GIVEN** a course with an author and no `license`
- **WHEN** a teacher requests a share export with both confirmations
- **THEN** the response is 422 and `blockers` holds `licence-missing`

#### Scenario: All rights reserved is refused

@e2e tests/e2e/course-package-share-blockers.spec.ts
<!-- @e2e exclude covered by CourseSharingGateTest::testAllRightsReservedIsRefused (phpunit: `all-rights-reserved` gives exactly `licence-not-open`) -->
- **GIVEN** a course with `license: "all-rights-reserved"`
- **WHEN** a share export is requested
- **THEN** `blockers` holds `licence-not-open`

#### Scenario: A publisher-licensed material blocks the course

@e2e tests/e2e/course-package-share-blockers.spec.ts
<!-- @e2e exclude covered by CourseSharingGateTest::testClosedLessonAndMaterialLicencesAreNamed (phpunit: a material licensed `© Uitgeverij Voorbeeld` gives `material-licence-not-open` with that material's id) -->
- **GIVEN** an openly licensed course with one material whose `license` is `© Uitgeverij Voorbeeld`
- **WHEN** a share export is requested
- **THEN** `blockers` holds `material-licence-not-open` naming that material

#### Scenario: Missing confirmations are named

<!-- @e2e exclude covered by CourseSharingGateTest::testMissingConfirmationsAreNamed (phpunit) -->
- **GIVEN** an openly licensed course with an author
- **WHEN** a share export is requested without `noPupilData` and without `rightsCleared`
- **THEN** `blockers` holds `pupil-data-not-confirmed` and `rights-not-confirmed`, and no consent record is written

### Requirement: A share package carries no school-bound or personal fields
The share package MUST be learniq JSON without `@self`, `tenant_id`, material `fileRef`, `sessionId`, `cohortId`, `curriculumPlanId`, `curriculumPlanComponentId`, `programmeIds`, `gradeEntryComponentId`, `gradeScaleId` or an assessment's `accessCode`, and with an empty LTI placement list. It MUST add a `sharing` block with the licence, author, subject, education levels, language, goals covered and the share date, and MUST NOT name the Nextcloud user who confirmed.

#### Scenario: An assessment access code does not travel

<!-- @e2e exclude covered by CourseSharePackageBuilderTest::testSchoolBoundPersonalAndSecretFieldsAreRemoved (phpunit) -->
- **GIVEN** an assessment with `accessCode: "KLAS3B"` and `cohortId` set
- **WHEN** its course is share-exported
- **THEN** the package's assessment has neither `accessCode` nor `cohortId`

### Requirement: Every share export leaves a consent record
A successful share export MUST write a `CourseShareConsent` with the course, the course name, purpose `download`, the confirming user, the time, both confirmations and the licence. If the record cannot be written, the export MUST fail. `CourseShareConsent` MUST be readable by `instructors`, `team-leads`, `coordinators`, `administration-managers`, `compliance-officers` and the confirming user, creatable by the four course-authoring groups, and updatable by `administration-managers` only.

#### Scenario: A school leader sees who shared what

<!-- @e2e exclude covered by CourseShareExportServiceTest::testAnOpenCourseIsStrippedAndRecorded (phpunit) -->
- **GIVEN** teacher `docent-07` share-exported course "Nederlands havo 4"
- **WHEN** a user in `administration-managers` lists course share consents
- **THEN** a record shows `docent-07`, the time, both confirmations and `CC-BY-SA-4.0`

### Requirement: The export page offers sharing with the confirmations
The course package export page MUST offer a "Share outside the school" switch that shows the two confirmations, sends the share request, and lists the refusal reasons in the user's language.

Sharing is the ADR-023 action `course-package.share` (seed `["admin", "team-leads"]`); a teacher shares only after an administrator adds their group to that row in Action authorization. Without the right, the request is refused before the sharing gate runs.

#### Scenario: A teacher sees why sharing is refused
@e2e tests/e2e/course-package-share-refusal.spec.ts
- **GIVEN** a teacher whose group the action matrix admits for `course-package.share`
- **AND** the switch is on and the course has no author
- **WHEN** the teacher submits
- **THEN** the page lists "Name the author on the course, so others can credit them."

### Requirement: The Store page lists shared courses through the store plane
Learniq MUST declare a `StoreDescriptor` for schema `shared-course-package` (default register `learniq`) and MUST search and resolve shared courses only through OpenRegister's `GenericStoreService`. `GET /api/store/items` MUST answer `{outcome, cards, kinds, builtIn}`; each card MUST carry `slug`, `title`, `description`, `subject`, `level`, `goals`, `language`, `license`, `author`, `version`, `typeName` and `kind`, and nothing else. With no registry configured it MUST answer `not_configured` without a network call.

#### Scenario: No registry configured
@e2e tests/e2e/course-store-page-states.spec.ts
<!-- @e2e exclude covered in part by tests/Unit/Controller/StoreControllerTest.php::testNoRegistryAnswersNotConfiguredWithNoCards (phpunit): the Store search answers the plane's not_configured outcome with an empty card list. Not asserted here: that no request leaves the server, which OpenRegister's GenericStoreService decides -->
- **GIVEN** `registry_url` is empty for learniq
- **WHEN** a signed-in user opens the Marketplace page
- **THEN** the response outcome is `not_configured`, the card list is empty, and no request left the server

#### Scenario: A teacher finds a shared course
<!-- @e2e exclude covered by CourseStoreRegistryObjectTest::testASharedHavoCourseCardShowsTitleLineAndAuthor (the registry object carries the card's title, line and author; the search itself is the store plane) (phpunit) -->
- **GIVEN** a configured registry holding a shared package "Betoog schrijven, havo 4" licensed CC BY-SA 4.0
- **WHEN** the teacher searches "betoog"
- **THEN** a card shows the title, `Nederlandse taal · havo · CC-BY-SA-4.0` under it, and the author

#### Scenario: An anonymous request is refused

<!-- @e2e exclude covered by StoreControllerTest::testAnonymousCallsAreRefused (search, install and publish answer 401 and reach no service) (phpunit) -->

- **GIVEN** no session
- **WHEN** `GET /api/store/items` is called
- **THEN** the response is 401

### Requirement: Installing a shared course creates an independent copy that keeps the credit
`POST /api/store/items/{slug}/install` MUST require the `course-package.import` action, MUST refuse a malformed slug with 400 and an unresolvable one with 404, and MUST import the resolved package through `CoursePackageImportService` as learniq JSON. The import MUST create new objects and MUST carry the course `license`, `author`, `subject`, `educationalLevels`, `language`, `level` and `description` onto the new course when their values are valid. The response MUST list each imported resource with status `installed`, `degraded` or `refused`.

#### Scenario: A shared course is installed as a copy
@e2e exclude partly covered by tests/Unit/Service/CourseStore/CourseStoreInstallerTest.php::testThePackageIsImportedAsACopy (phpunit: the package is imported from a temporary file under the installer's own user and tenant, the file is gone afterwards, and the entries become installed, degraded or refused components) and tests/Unit/Service/CoursePackage/LearniqJsonCourseImporterTest.php::testBareCourseSucceeds (the imported course keeps its licence and gets a new object). That the author is kept, the course lands as a draft with a new code and its lessons are copied is not asserted by name.
- **GIVEN** a resolvable shared package whose course is licensed CC BY-SA 4.0 by "Sectie Nederlands, OSG De Vaart"
- **WHEN** an administrator installs it
- **THEN** a new draft course exists with that licence and author, a new course code, and its own lessons

#### Scenario: A package without a package body is refused

<!-- @e2e exclude covered by CourseStoreInstallerTest::testRefusedPackagesNameTheReason (the failure names the reason and nothing is imported) (phpunit) -->

- **GIVEN** a registry object with no `package`
- **WHEN** it is installed
- **THEN** the response reports failure and nothing is written

### Requirement: Publishing sends a gated package to the registry
`POST /api/store/publish` MUST require the `course-package.share` action and MUST run the sharing gate with the two confirmations; a refusal MUST be 422 with `blockers`. On a pass it MUST record a `CourseShareConsent` with purpose `store`, then POST the registry object to `<registry_url>/index.php/apps/openregister/api/objects/<register>/shared-course-package` with the registry token as a Bearer header only, after `SecurityService::assertSafeFetchUrl()`, with redirects refused and 10 second timeouts. A package over 20 MB MUST be refused without a request.

#### Scenario: Publishing without a registry

<!-- @e2e exclude covered by CourseStorePublicationTest::testNotConfigured (phpunit) -->
- **GIVEN** the gate passes and `registry_url` is empty
- **WHEN** the teacher publishes
- **THEN** the outcome is `not_configured` and no request is made

#### Scenario: A private registry address is refused

<!-- @e2e exclude covered in part by StoreControllerTest::testEveryPlaneOutcomeMapsToAStatus ('store_unreachable' answers 502, phpunit) and StoreControllerTest::testASearchFailureIsUnreachable (a failing plane is a generic unreachable outcome without the upstream detail, phpunit); the address check itself (`SecurityService::assertSafeFetchUrl()` refusing `http://192.168.1.10`) is OpenRegister's, and learniq has no test that hands it a private address -->

- **GIVEN** `registry_url` is `http://192.168.1.10`
- **WHEN** the teacher publishes
- **THEN** the outcome is `store_unreachable` and no request is made

#### Scenario: A published course is findable

<!-- @e2e exclude covered by CourseStorePublicationTest::testPublished (phpunit) -->
- **GIVEN** the gate passes and the registry accepts the POST
- **WHEN** the teacher publishes "Betoog schrijven, havo 4"
- **THEN** the response carries outcome `ok` and a slug starting with `course-package-`

### Requirement: Any learniq instance can act as the registry
The register MUST declare `SharedCoursePackage` (slug `shared-course-package`) holding the card fields as strings, `levels` and `goalsCovered` as arrays, `kind` `course-package`, `sharedAt` and the `package` object. None of the fields the publisher cannot fill (such as `tenant_id`) MAY be required. Read MUST be `authenticated`; create MUST be `instructors`, `team-leads`, `coordinators` and `administration-managers`; update MUST be `administration-managers`.

#### Scenario: A school board runs the registry

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- **GIVEN** a learniq instance whose admin created a service account in `instructors` and handed its token to member schools
- **WHEN** a member school publishes
- **THEN** the package is stored as a `SharedCoursePackage` on the board's instance and every member school's store lists it

### Requirement: Courses and lessons carry sharing metadata aligned to NL-LOM
`Course` and `Lesson` MUST declare four optional properties: `license` (one of `CC0-1.0`, `CC-BY-4.0`, `CC-BY-SA-4.0`, `CC-BY-NC-4.0`, `CC-BY-NC-SA-4.0`, `CC-BY-ND-4.0`, `CC-BY-NC-ND-4.0`, `all-rights-reserved`), `author` (the name to credit), `subject` (the subject name as the Onderwijsbegrippenkader (OBK) gives it) and `educationalLevels` (an array of `po`, `so`, `vmbo`, `havo`, `vwo`, `mbo-1`, `mbo-2`, `mbo-3`, `mbo-4`, `hbo`, `wo`, `adult-education`, `professional-training`). None of them MAY be required, and `license` MUST have no default.

#### Scenario: A teacher marks a course as openly licensed
@e2e tests/e2e/course-licence-metadata.spec.ts
<!-- @e2e exclude covered by tests/unit-js/courseLicenceMetadata.test.mjs 'a course takes a licence, author, subject and levels' (node unit test, npm run test:js-unit); the four properties and their values are the register's, which the node test pins; the form is generated from them -->
- **GIVEN** a `Course` in draft
- **WHEN** the teacher sets `license: "CC-BY-SA-4.0"`, `author: "Sectie wiskunde, OSG De Vaart"`, `subject: "Rekenen/wiskunde"` and `educationalLevels: ["havo", "vwo"]`
- **THEN** the course validates and all four values persist

#### Scenario: An existing course without metadata stays valid

<!-- @e2e exclude covered by CourseSharingMetadataRegisterTest::testACourseAndALessonWithoutTheFourFieldsStayValid (phpunit, reads the shipped register schema) -->

- **GIVEN** a `Course` stored before this change
- **WHEN** it is read and saved again
- **THEN** it validates with the four properties absent

#### Scenario: A lesson without a licence falls back to its course

<!-- @e2e exclude covered by CourseSharingGateTest::testLessonLicenceFallsBackToTheCourse (phpunit) -->
- **GIVEN** a `Lesson` with no `license` in a `Course` with `license: "CC-BY-4.0"`
- **WHEN** a consumer resolves the lesson's licence
- **THEN** it uses `CC-BY-4.0`, as the lesson `license` description states

### Requirement: Licence and level values have translated labels
`license` and `educationalLevels.items` MUST declare `x-enum-labels` for every value, and every label MUST have an English key and a Dutch value in the catalogue.

#### Scenario: A Dutch teacher picks a licence
@e2e tests/e2e/course-licence-metadata.spec.ts
<!-- @e2e exclude covered by tests/unit-js/courseLicenceMetadata.test.mjs 'every licence value has a label, and the Dutch one reads for all-rights-reserved' (node unit test, npm run test:js-unit); the label and its Dutch catalogue value are what the test pins; the form shows the translated label -->
- **GIVEN** a Dutch-language user opens the course form
- **WHEN** the licence field renders
- **THEN** `all-rights-reserved` shows as "Alle rechten voorbehouden"

### Requirement: The lesson composer offers four AI assist actions through hermiq, only when hermiq can answer

<!-- @e2e exclude The actions need hermiq PR 962 merged and a DPO-acknowledged feature on a live instance, neither exists yet. The decision logic (visibility, payloads, outcome classes) is covered by tests/unit-js/lessonAssist.test.mjs. -->

`LessonComposer` MUST offer four assist actions: draft an outline from one or more goals, suggest questions
for the lesson, rewrite one rich text block at a lower reading level, and suggest which goals the lesson
covers. Each action MUST call hermiq's `lesson-authoring` delegate
(`POST /apps/hermiq/api/lesson-authoring/{outline|questions|simplify|goal-suggestions}`) and MUST NOT call
any model or vendor directly. The actions MUST NOT render when the hermiq app is not enabled for the user,
read from `window.OC.appswebroots.hermiq` exactly as `LearniqSettings.vue` reads it, so learniq keeps no hard
dependency on hermiq. When hermiq answers `available: false` with `reason: feature-not-enabled`, or the route
answers 404, the actions MUST collapse to a note saying AI help is switched off and MUST stay hidden for the
rest of the browser session. A `provider-error`, a 429 or any other failure MUST show a plain message and
MUST leave the lesson and the actions unchanged.

#### Scenario: A teacher without hermiq sees no assist actions

<!-- @e2e exclude covered in part by tests/unit-js/lessonAssist.test.mjs 'isHermiqEnabled reads the enabled-apps web roots' (node unit test, npm run test:js-unit: without hermiq among the enabled apps the assist is off). Not asserted: the composer hiding its panel and block action, or that no request is sent -->

- **GIVEN** a Nextcloud instance where the hermiq app is not enabled
- **WHEN** a teacher opens `LessonComposer` for a lesson
- **THEN** no assist panel and no "rewrite simpler" block action render
- **AND** no request is sent to `/apps/hermiq/`

#### Scenario: Hermiq answers that the feature is switched off

- **GIVEN** hermiq is enabled but its `lesson-authoring` AI feature is `disabled`
- **WHEN** the teacher runs "Suggest questions"
- **THEN** hermiq answers `{available: false, reason: "feature-not-enabled"}`
- **AND** the panel collapses to a note that AI help is switched off
- **AND** no block is added to the lesson
- @e2e exclude covered in part by tests/unit-js/lessonAssistPanel.test.mjs ('a feature that is not enabled also switches the panel off': the answer {available: false, reason: 'feature-not-enabled'} switches the panel off) (also no draft block is emitted) and tests/unit-js/lessonAssist.test.mjs ('each outcome carries its reason, and only ok carries the answer'). Not asserted: the note's wording

#### Scenario: The model gives no usable answer

<!-- @e2e exclude covered in part by tests/unit-js/lessonAssist.test.mjs 'every answer falls into one outcome class' and 'each outcome carries its reason, and only ok carries the answer' (node unit test, npm run test:js-unit: a `provider-error` answer is classed `retry` with that reason and carries no data). Not asserted: the panel's note and the actions staying available -->

- **GIVEN** hermiq's feature is enabled and the model call fails
- **WHEN** the teacher runs "Draft an outline"
- **THEN** hermiq answers `{available: false, reason: "provider-error"}`
- **AND** the panel shows that the AI model gave no usable answer
- **AND** the actions stay available for another try

### Requirement: Assist requests carry lesson content and goal titles only

<!-- @e2e exclude Request shape is a pure function of the lesson state; asserted by tests/unit-js/lessonAssist.test.mjs ("request bodies carry only the contract fields", "goal ids never leave learniq"). -->

Every assist request body MUST be built from an allowlist per action and MUST carry only `lessonText`,
`goalTitles`, `language`, `questionCount` and `readingLevel` as hermiq's contract defines them for that
action. It MUST NOT carry a pupil name, number, grade, note, any other pupil data, or any object id. Goal ids
MUST be mapped to their titles before the call, and the `index` values hermiq returns MUST be mapped back to
goal ids after it; an index outside the list sent MUST be ignored. `lessonText` MUST be the rich text of the
lesson's blocks that are not pending drafts, cut to 20,000 characters; `goalTitles` MUST hold at most 100
titles of at most 300 characters each. Next to the actions the panel MUST say that the text goes to an AI
model and must not contain pupil data, and before the first call in a browser the teacher MUST confirm a
notice that says the same.

#### Scenario: Goal suggestions map back to goal ids

- **GIVEN** a lesson whose course links three goals, sent in the order A, B, C
- **WHEN** hermiq answers `suggestedGoals: [{index: 0}, {index: 2}, {index: 7}]`
- **THEN** learniq offers goals A and C as suggestions
- **AND** index 7 is ignored
- **AND** the request body held the three titles and no goal id
- @e2e exclude covered by tests/unit-js/lessonAssist.test.mjs ('goal ids never leave learniq: titles go out in a fixed order, ids stay behind' and 'suggested indexes map back to goal ids; out-of-range, non-integer and repeated indexes are ignored', node unit tests, npm run test:js-unit) and tests/unit-js/lessonAssistPanel.test.mjs ('goal suggestions list the suggested goals, marking those already linked')

#### Scenario: The first assist call asks for confirmation

- **GIVEN** a teacher who has never confirmed the AI notice in this browser
- **WHEN** they run any assist action
- **THEN** a dialog says the lesson text goes to an AI model and must not contain pupil data
- **AND** the request is sent only after they choose to continue
- **AND** a later action in the same browser runs without the dialog
- @e2e exclude covered in part by tests/unit-js/lessonAssistPanel.test.mjs ('the first run waits for the notice, and runs once it is confirmed': no request before the notice is confirmed, one after; 'a cancelled notice runs nothing'; 'a confirmed notice holds for the session even when storage is blocked'). Not asserted: the dialog's wording, and a second action running without the dialog in the panel itself (only the stored confirmation is checked)

### Requirement: Every assist result is a draft the teacher keeps or discards


An outline, a question list or a rewrite MUST be inserted as a `richText` block marked as an AI draft: an
outline or question list at the end of the lesson, a rewrite directly after the block it came from. A draft
block MUST show that it is an AI draft, MUST name the model service hermiq reports in `provider`, and MUST
offer "Keep" and "Discard". Keeping MUST turn it into an ordinary `richText` block; discarding MUST remove it.
The lesson MUST NOT be saved while any draft is pending, and the draft marker MUST never be written to
`Lesson.blocks`. A goal suggestion MUST be added to `Lesson.competencyIds` only when the teacher adds it, and
the addition MUST be saved with the next "Save lesson". No assist result MUST change `Lesson.lifecycle`.

#### Scenario: A teacher keeps an AI outline
<!-- @e2e exclude covered by tests/unit-js/lessonAssist.test.mjs 'drafts are marked, can be kept, and never reach OpenRegister with the marker' and tests/unit-js/lessonAssistPanel.test.mjs 'an outline posts the picked goals plus the typed one, and becomes a draft' (node unit test, npm run test:js-unit) -->

- **GIVEN** hermiq returns an outline for the goal "De leerling kan breuken vergelijken en ordenen"
- **WHEN** the draft block appears at the end of the lesson labelled as an AI draft with its model service
- **AND** the teacher edits it and chooses "Keep"
- **THEN** the block becomes an ordinary rich text block
- **AND** "Save lesson" writes it to `Lesson.blocks` without any draft marker

#### Scenario: A pending draft blocks the save
<!-- @e2e exclude covered by tests/unit-js/courseLessonRequests.test.mjs 'a pending AI draft blocks the save: nothing is sent and the composer asks to keep or discard it' (node unit test, npm run test:js-unit) -->

- **GIVEN** a lesson with one AI draft block not yet kept or discarded
- **WHEN** the teacher chooses "Save lesson"
- **THEN** nothing is sent to OpenRegister
- **AND** the composer asks the teacher to keep or discard the AI drafts first

#### Scenario: A teacher adds a suggested goal
<!-- @e2e exclude covered by tests/unit-js/courseLessonRequests.test.mjs 'an added suggested goal is saved in competencyIds, and the lifecycle is not sent' (node unit test, npm run test:js-unit) -->

- **GIVEN** goal suggestions list a goal the lesson does not yet link
- **WHEN** the teacher adds it and saves the lesson
- **THEN** `Lesson.competencyIds` holds that goal's id
- **AND** `Lesson.lifecycle` is unchanged

### Requirement: Any teacher installs a shared course as a copy
Installing from the course marketplace MUST require the ADR-023 action `course-store.install`, seeded `["admin", "instructors", "team-leads"]`, and MUST NOT require `course-package.import`, which stays the right to import Canvas and Moodle packages. The seed MUST name only groups that may create the objects an install writes (course, lesson, material). FEATURES tier: should (sharing, D27).

#### Scenario: A teacher installs a shared course
<!-- @e2e exclude covered by StoreAccessServiceTest::testATeacherInstallsButDoesNotPublish and StoreControllerTest::testInstallReturnsTheReport (phpunit) -->
- **GIVEN** a user in the `instructors` group only, and a configured registry holding "Betoog schrijven, havo 4"
- **WHEN** the user installs it from the Marketplace
- **THEN** the install passes the action check and the course is imported as the user's own copy

#### Scenario: The package import stays with administrators

<!-- @e2e exclude covered by StoreActionDefaultsSeedTest::testPackageImportNamesOnlyAdmin, PackageImportControllersGoldenTest::testCoursePackageRefusalsInOrder (phpunit) -->
- **GIVEN** the same teacher
- **WHEN** the teacher uploads a Moodle backup on the import page
- **THEN** the request is refused, because `course-package.import` still names only `admin`

### Requirement: Publishing to the store defaults to team leads
The ADR-023 action `course-package.share` MUST be seeded `["admin", "team-leads"]`, and the store's publish groups MUST be read from that row (store-publish-through-plane).

#### Scenario: A team lead publishes

<!-- @e2e exclude covered by StoreAccessServiceTest::testATeamLeadInstallsAndPublishes (phpunit) -->
- **GIVEN** a user in `team-leads` and a course that passes the sharing gate
- **WHEN** the user publishes it to the store
- **THEN** the matrix and the plane both admit the user

#### Scenario: A teacher cannot publish

<!-- @e2e exclude covered by CourseStorePublicationTest::testForbidden, StoreActionDefaultsSeedTest::testSharingNamesAdminAndTeamLeadsOnly (phpunit) -->
- **GIVEN** a user in `instructors` only
- **WHEN** the user calls `POST /api/store/publish`
- **THEN** the response is 403 and nothing leaves the school

### Requirement: Existing installs get the new store defaults once
An upgrade MUST apply the store defaults to an existing matrix exactly once: it MUST add `course-store.install` with its seed groups when the matrix has no such row, and MUST replace `course-package.share` with its seed groups only when that row is exactly `["admin"]`. It MUST record that it ran and MUST NOT change either row on a later upgrade. A fresh install MUST get the defaults from the seed.

#### Scenario: An untouched instance upgrades

<!-- @e2e exclude covered by ApplyStoreRightsDefaultsTest::testAnUntouchedInstanceGetsBothDefaults (both rows written, other rows untouched, marker set) (phpunit) -->

- **GIVEN** a matrix where `course-package.share` is `["admin"]` and `course-store.install` is absent
- **WHEN** the upgrade runs
- **THEN** `course-store.install` is `["admin", "instructors", "team-leads"]` and `course-package.share` is `["admin", "team-leads"]`

#### Scenario: An administrator's choice survives

<!-- @e2e exclude covered by ApplyStoreRightsDefaultsTest::testTheStepRunsOnlyOnce (with the marker set nothing is written) (phpunit) -->

- **GIVEN** the step ran once, and the administrator then set `course-package.share` back to `["admin"]`
- **WHEN** a later upgrade runs
- **THEN** `course-package.share` stays `["admin"]`

#### Scenario: A customised row is left alone

<!-- @e2e exclude covered by ApplyStoreRightsDefaultsTest::testACustomisedShareRowIsLeftAlone (the customised share row stays, the install row is still added) (phpunit) -->

- **GIVEN** a matrix where `course-package.share` is `["admin", "coordinators"]`
- **WHEN** the upgrade runs for the first time
- **THEN** `course-package.share` stays `["admin", "coordinators"]`

### Requirement: The Store page shows each user the actions they may take
The app MUST provide initial state `storeAccess` as `{install, publish}` for the signed-in user: `install` is whether the matrix admits `course-store.install`; `publish` is whether the matrix admits `course-package.share`, the installed OpenRegister can publish, and the store plane admits the user. The app MUST pass `canInstall` and `canPublish` from that state to every `type: "store"` page, and the Marketplace page MUST name `publishRoute: "CoursePackageExport"`. The export screen MUST show its publish button only when `storeAccess.publish` is true, and the export menu entry MUST admit `team-lead`. With a `CnStorePage` that predates these props, the page MUST keep showing Install to administrators only.

#### Scenario: A teacher opens the Store
@e2e tests/e2e/course-store-page-states.spec.ts
- **GIVEN** a user in `instructors` only
- **WHEN** the user opens the Marketplace page
- **THEN** `storeAccess` is `{install: true, publish: false}` and the page config carries `canInstall: true` and `canPublish: false`

#### Scenario: A team lead opens the export screen
@e2e tests/e2e/course-store-roles-and-registry.spec.ts
- **GIVEN** a user in `team-leads` whose primary role is `team-lead`
- **WHEN** the user opens the menu (in the default simple structure: the settings foldout, where the course-package tools live)
- **THEN** "Export course package" is listed, and the export screen shows "Publish to the course marketplace"

### Requirement: An administrator connects the course registry in the admin settings
The Learniq admin settings page MUST offer a "Marketplace" section with the registry address, the register and the token. `GET /api/admin/store-registry` and `PUT /api/admin/store-registry` MUST be admin-only. The GET MUST return the address, the register and whether a token is set, and MUST NOT return the token. The PUT MUST accept an empty address (which disconnects the store) or an absolute `http` or `https` URL without user credentials, a register that is empty or a lowercase slug, and a token that is kept when omitted, replaced when given, and removed when `clearToken` is true. The token MUST be stored as a sensitive app config value under `registry_token`; the address and register under `registry_url` and `registry_register`, the keys the store plane reads.

#### Scenario: An administrator connects a registry

@e2e tests/e2e/course-store-roles-and-registry.spec.ts
<!-- @e2e exclude covered in part by StoreRegistrySettingsControllerTest::testConnectingStoresTheTokenAsSensitive and ::testShowNeverReturnsTheToken (phpunit: saving stores the address, the register and the token, the token as sensitive, and the answer says a token is set without returning it). Not asserted: the admin settings section showing "A token is set" -->
- **GIVEN** an administrator on the Learniq admin settings page
- **WHEN** they enter `https://store.example.nl`, register `learniq` and token `YOUR_TOKEN_HERE`, and save
- **THEN** the three keys are stored, the token as sensitive, and the section shows "A token is set" without the value

#### Scenario: A malformed address is refused

@e2e tests/e2e/course-store-roles-and-registry.spec.ts
<!-- @e2e exclude covered by StoreRegistrySettingsControllerTest::testMalformedInputIsRefused (phpunit: ftp, no scheme, credentials in the address, no host and a bad register each answer 400 and store nothing) -->
- **GIVEN** an administrator
- **WHEN** they save the address `ftp://store.example.nl` or `https://user:CHANGE_ME@store.example.nl`
- **THEN** the response is 400 and nothing is stored

#### Scenario: A non-administrator cannot read the connection

<!-- @e2e exclude covered by StoreRegistrySettingsControllerTest::testBothMethodsAreAdminOnly (both methods carry no NoAdminRequired attribute, so Nextcloud refuses a non-admin before the controller runs) (phpunit) -->

- **GIVEN** a teacher
- **WHEN** they call `GET /api/admin/store-registry`
- **THEN** Nextcloud refuses the request before the controller runs

### Requirement: A course store publish travels through the store plane's write path
Learniq MUST publish a shared course only through OpenRegister's `GenericStoreService::publish()`, with the `CourseStoreDescriptor` descriptor and the registry object `CourseStoreRegistryObject` builds. Learniq MUST NOT build a registry URL, read the registry token, or open an HTTP client for a publish. The descriptor MUST name the object properties that may leave the server (`publishFields`) and the groups that may send them (`publishGroups`), and `publishGroups` MUST be the groups learniq's own permission matrix holds for the action `course-package.share`. This supersedes the transport sentence of "Publishing sends a gated package to the registry" (lesson-sharing-via-store-plane): the sharing gate and the `CourseShareConsent` record with purpose `store` still run first, but the SSRF guard, the redirect refusal, the timeouts, the Bearer token and the 20 MiB cap are the plane's. FEATURES tier: should (sharing, D22).

#### Scenario: A passing course is published through the plane

<!-- @e2e exclude covered by StoreControllerTest::testAPassingCourseIsPublished (phpunit) -->
- **GIVEN** a configured registry, a user the matrix and the plane both admit, and a course that passes the sharing gate
- **WHEN** the user publishes "Betoog schrijven, havo 4"
- **THEN** learniq calls `GenericStoreService::publish()` once with the course marketplace descriptor and a payload whose `slug` starts with `course-package-`
- **AND** the response carries outcome `ok` and that slug

#### Scenario: Only listed properties may travel

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the registry object for a shared course
- **WHEN** the descriptor is built
- **THEN** every property of that object is in `publishFields`, and `publishFields` names nothing the object does not carry

#### Scenario: The matrix is the source of the publish groups

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the matrix holds `course-package.share: ["admin", "team-leads"]`
- **WHEN** the descriptor is built on an OpenRegister that can publish
- **THEN** its `publishGroups` are `["admin", "team-leads"]`

### Requirement: The plane decides who may publish before a package is built
`POST /api/store/publish` MUST keep `requireAction('course-package.share')` and MUST then ask OpenRegister's `StoreActionAuthorizer::canPublish()` with the course marketplace descriptor. When the plane refuses, learniq MUST answer 403 with outcome `forbidden` and MUST NOT run the sharing gate, record consent or send anything. Every other plane outcome MUST map to a status: `ok` and `not_configured` 200, `too_large` 413, `rate_limited` 429, `store_unreachable`, `store_rejected` and `store_invalid_response` 502, `not_publishable` 500 (a learniq defect: the descriptor did not opt in).

#### Scenario: The plane refuses a user the matrix admitted

<!-- @e2e exclude covered by StoreControllerTest::testThePlaneRefusesBeforeAnythingIsBuilt (403 forbidden, no package built, nothing published) (phpunit) -->

- **GIVEN** the matrix entry for `course-package.share` is an empty list, so the plane names nobody
- **WHEN** an administrator publishes
- **THEN** the response is 403 with outcome `forbidden`, and no gate, consent or request ran

#### Scenario: A rate-limited registry says wait

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- **GIVEN** the registry answers the publish with 429
- **WHEN** the user publishes
- **THEN** the response is 429 with outcome `rate_limited`, and the publish screen says to try again in a few minutes

### Requirement: Publishing degrades cleanly on an OpenRegister without the write path
Learniq MUST probe the installed OpenRegister before it uses the publish path: `StoreDescriptor` must declare `publishFields`, `GenericStoreService` must have `publish()`, and `StoreActionAuthorizer` must have `canPublish()`. When any is missing, search and install MUST keep working, the descriptor MUST be built without the publish arguments, and `POST /api/store/publish` MUST answer 501 with outcome `publish_not_supported` without running the gate or sending a request.

#### Scenario: An older OpenRegister

<!-- @e2e exclude covered by StoreControllerTest::testAnOpenRegisterWithoutThePublishPathIsNotImplemented (501 publish_not_supported and no gate or package build) (phpunit) -->

- **GIVEN** an OpenRegister whose `StoreDescriptor` has no `publishFields`
- **WHEN** a user searches the store
- **THEN** the search answers as before
- **AND** WHEN the user publishes, the response is 501 with outcome `publish_not_supported` and no request left the server

### Requirement: Teacher notes live in a store only staff can read
Learniq MUST keep every teacher note as a `LessonTeacherNote` object (`schema:Comment`), never inside a `Lesson`. Its `authorization` MUST grant read, create, update and delete only to staff groups (`instructors`, `team-leads`, `coordinators`, `hr`, `compliance-officers`, `administration-managers` for read; the groups that may write lessons for create, update and delete) and MUST NOT contain `authenticated`, `learners` or `guardians`, with or without a match. The schema MUST NOT be searchable. FEATURES tier: must (privacy of pupil-related staff notes).

#### Scenario: A learner asks for the notes of a lesson

<!-- @e2e exclude covered by TeacherNoteLearnerAccessTest::testALearnerAndAGuardianCannotReachATeacherNote (phpunit) -->
- **GIVEN** a learner in the `learners` group, and a lesson with the note "Sem heeft hier extra uitleg nodig"
- **WHEN** the learner lists `lesson-teacher-note` objects filtered on that lesson
- **THEN** OpenRegister's authorization gives the learner no read rule to match, and nothing is returned

#### Scenario: A guardian asks for a note by id

<!-- @e2e exclude covered by TeacherNoteLearnerAccessTest::testALearnerAndAGuardianCannotReachATeacherNote (phpunit) -->

- **GIVEN** a guardian in the `guardians` group who knows a note's id
- **WHEN** the guardian requests it
- **THEN** no read rule admits the guardian

#### Scenario: A teacher reads the notes of a lesson

@e2e tests/e2e/lesson-teacher-notes.spec.ts
<!-- @e2e exclude covered in part by TeacherNoteLearnerAccessTest::testTeachersReadAndWriteNotes (phpunit: the teacher groups the register names can read and write a note). Not asserted: the composer listing them -->
- **GIVEN** a teacher in `instructors`
- **WHEN** the composer lists the lesson's notes
- **THEN** the notes are returned

### Requirement: A lesson a learner can read cannot hold a teacher note
`Lesson.blocks[].type` MUST NOT accept `teacherNote`, so OpenRegister refuses any lesson write that carries a note, whoever sends it. This replaces the office-file-lesson-onboarding requirement that `Lesson.blocks[].type` accepts `teacherNote`; the composer label and the player filter stay.

#### Scenario: A stale client saves a note inside a lesson

<!-- @e2e exclude covered by TeacherNoteLearnerAccessTest::testTheLessonALearnerReadsCannotHoldANote (phpunit: the lesson schema's block type enum no longer lists teacherNote, so OpenRegister refuses it) -->

- **GIVEN** a lesson body with a `teacherNote` block
- **WHEN** it is saved to the objects API
- **THEN** schema validation refuses it and the stored lesson is unchanged

### Requirement: The composer shows notes inline and saves them to the staff store
`LessonComposer` MUST load the lesson's `LessonTeacherNote` objects and show each at its place among the blocks: after the block named by `afterBlockId`, or first when that is empty or no longer exists, ordered by `position`. On save it MUST write the lesson's blocks without any note, then create each new note, update each changed note, and delete each note the teacher removed, matched by `blockId`. A failed note write MUST report that the lesson was saved but a note was not.

#### Scenario: A teacher adds a note after the second block

@e2e tests/e2e/lesson-teacher-notes.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/teacherNotes.test.mjs 'notes leave the lesson blocks with their anchor and position', 'the serialiser never sends a note inside a lesson, whatever it is given' and 'diff creates new notes, updates changed ones and removes deleted ones by blockId' (node unit test, npm run test:js-unit: the notes leave the blocks with their anchor, the serialiser never sends one inside a lesson, and the note is created with its `afterBlockId`). Not asserted: the composer's save against the live objects API -->
- **GIVEN** a lesson with blocks A and B
- **WHEN** the teacher adds a note after B and saves
- **THEN** the lesson's `blocks` are A and B only, and one `LessonTeacherNote` exists with `afterBlockId` B

#### Scenario: A teacher deletes a note

@e2e tests/e2e/lesson-teacher-notes.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/teacherNotes.test.mjs 'diff creates new notes, updates changed ones and removes deleted ones by blockId' (node unit test, npm run test:js-unit: a note the teacher removed is in the diff's delete list). Not asserted: the composer's save against the live objects API -->
- **GIVEN** a lesson with one stored note
- **WHEN** the teacher removes it in the composer and saves
- **THEN** that `LessonTeacherNote` is deleted

### Requirement: Imported slide notes land in the staff store
When the onboarding importer turns a presentation into a lesson draft, the lesson MUST receive only learner-facing blocks, and every slide's speaker note MUST be written as a `LessonTeacherNote` on that lesson, following the block of its slide.

#### Scenario: A presentation with speaker notes

<!-- @e2e exclude covered by LessonOnboardingImporterTest::testSlideNotesGoToTheStaffStoreNotTheLesson (phpunit) -->
- **GIVEN** a confirmed presentation whose slide 3 has the note "Vraag naar de rol van licht"
- **WHEN** it is imported
- **THEN** the lesson's blocks carry no note, and one `LessonTeacherNote` with that text follows slide 3's block

### Requirement: An upgrade moves the notes lessons already hold
An upgrade MUST move every `teacherNote` block of every lesson into a `LessonTeacherNote` with the block's `blockId`, `text`, the preceding block as `afterBlockId` and its order among the notes as `position`, and MUST then save the lesson without it. A note whose `lessonId` and `blockId` already exist MUST NOT be created again. A lesson whose note could not be created MUST keep its note block. The app `<version>` MUST move so `occ upgrade` runs the step.

#### Scenario: An imported lesson from before this change

<!-- @e2e exclude covered by MoveTeacherNotesOutOfLessonsTest::testANoteMovesAndTheLessonIsStripped (note N is created after block A, the lesson keeps A and B) (phpunit) -->

- **GIVEN** a lesson with blocks A, a note N, and B
- **WHEN** the upgrade runs
- **THEN** the lesson's blocks are A and B, and a `LessonTeacherNote` with `blockId` N and `afterBlockId` A exists

#### Scenario: The upgrade runs again after a partial failure

<!-- @e2e exclude covered by MoveTeacherNotesOutOfLessonsTest::testARerunCreatesNothingTwice (an existing note is not created again, the lesson is saved without N) (phpunit) -->

- **GIVEN** the note for N was created but the lesson save failed
- **WHEN** the upgrade runs again
- **THEN** no second note is created and the lesson is saved without N

### Requirement: A Word file is read by OpenRegister's document reader when there is one

When OpenRegister provides `DocumentExtractor`, a confirmed Word file MUST be read through it into the lesson structure: a section per heading, paragraph, list and table blocks as paragraph text, pictures with their bytes within the existing limits, and a note when the read was cut off. When OpenRegister has no `DocumentExtractor`, or it fails or reads nothing, learniq's own Word reader MUST be used as before.

#### Scenario: OpenRegister's reader is used when present
@e2e exclude Server-side read with no UI step of its own; pinned by tests/Unit/Service/LessonOnboarding/DocumentLessonReaderTest.php::testTheExtractorPrefersOpenRegistersReader.
- **GIVEN** an OpenRegister with `DocumentExtractor`
- **WHEN** a teacher confirms a Word file
- **THEN** the lesson draft comes from `DocumentExtractor`'s sections
- **AND** learniq's own Word reader does not run

#### Scenario: Learniq's own reader is the fallback
@e2e exclude Server-side read with no UI step of its own; pinned by tests/Unit/Service/LessonOnboarding/DocumentLessonReaderTest.php::testTheExtractorFallsBackToDocxLessonReader.
- **GIVEN** an OpenRegister without `DocumentExtractor`
- **WHEN** a teacher confirms a Word file
- **THEN** `DocxLessonReader` reads it as before

### Requirement: A teacher chooses one lesson onboarding folder in their own files

<!-- @e2e exclude The folder picker is Nextcloud's own file picker; the setting's validation is server-side and covered by LessonOnboardingControllerTest (testSetFolderStoresTheIdOfAFolderInTheUsersFiles, testSetFolderRefusesAFile, testSetFolderWithAnEmptyPathClearsIt) and OnboardingFolderSettingTest. -->

A teacher MUST be able to choose one folder in their own Nextcloud files as their lesson onboarding folder,
through `PUT /apps/learniq/api/lesson-onboarding/folder` with a `path` relative to their files. The system
MUST resolve the path in the calling user's own file tree, MUST refuse a path that is not a folder, and MUST
store the folder's file id as a per-user setting, so a rename keeps the choice. An empty `path` MUST clear the
setting. `GET` on the same route MUST return the stored folder's id and current path, or nulls when none is
set or the folder no longer exists.

#### Scenario: A teacher picks a folder

- **GIVEN** a teacher with a folder `Lessen inbox` in their files
- **WHEN** they choose it as their onboarding folder
- **THEN** the setting holds that folder's file id
- **AND** `GET /api/lesson-onboarding/folder` answers its id and the path `/Lessen inbox`
<!-- @e2e exclude covered in part by OnboardingFolderSettingTest::testChooseStoresTheFolderId and OnboardingFolderSettingTest::testDescribeResolvesTheCurrentPath (phpunit): the setting holds the folder's file id and the path resolves back; the GET answer itself is the controller's -->

#### Scenario: A file is not a folder

- **GIVEN** a teacher who passes the path of a `.docx` file
- **WHEN** the request is handled
- **THEN** it is refused with 400 and the setting is unchanged
<!-- @e2e exclude covered in part by OnboardingFolderSettingTest::testChooseRefusesAFileAMissingPathAndTheRoot (phpunit): a file, a missing path and the root are refused and nothing is stored; the 400 status is the controller's -->

### Requirement: A new Word or PowerPoint file in the folder is detected and the teacher is notified, and nothing is read

<!-- @e2e exclude A file event cannot be raised from a browser test without driving the shared instance; the listener is covered by LessonOnboardingFileListenerTest (testADocxInTheFolderIsRecordedForItsOwner, testAFileOutsideTheFolderIsIgnored, testAnotherTypeIsIgnoredBeforeAnyLookup, testAFileRecordedBeforeIsNotRecordedTwice, testAFailureNeverReachesTheUpload) and the notification shape by LessonOnboardingRegisterTest. -->

The system MUST listen for `OCP\Files\Events\Node\NodeCreatedEvent`, and for `NodeRenamedEvent` so a file moved
into the folder counts too (its target node). For a file whose name ends in `.docx` or
`.pptx` (case-insensitive) and whose parent folder is the onboarding folder of the file's owner, it MUST
create one `LessonOnboardingFile` row in state `detected` carrying `teacherId` (the owner), `fileId`,
`fileName`, `filePath`, `mimeType`, `format` (`docx` or `pptx`) and `detectedAt`. It MUST NOT open or read
the file's content. It MUST NOT create a second row for a file id it already recorded for that teacher. Every
other node MUST be ignored before any setting or object lookup, and no failure in the listener MUST reach the
file operation that raised the event. The `LessonOnboardingFile` schema MUST declare a notification on
creation to the `teacherId` user with an action that opens the import page (`course-packages/import`).

#### Scenario: A teacher drops a Word file in the folder
<!-- @e2e exclude covered by LessonOnboardingFileListenerTest::testADocxInTheFolderIsRecordedForItsOwner (phpunit); no screen of its own is driven -->

- **GIVEN** a teacher whose onboarding folder is `Lessen inbox`
- **WHEN** `Breuken.docx` is created in that folder
- **THEN** one `LessonOnboardingFile` row exists with `teacherId` the teacher, `format: docx` and `lifecycle: detected`
- **AND** the teacher gets a Nextcloud notification that links to the review page
- **AND** the file content has not been read

#### Scenario: A file elsewhere or of another type is ignored
<!-- @e2e exclude covered by LessonOnboardingFileListenerTest::testAFileOutsideTheFolderIsIgnored, LessonOnboardingFileListenerTest::testAnotherTypeIsIgnoredBeforeAnyLookup (phpunit); no screen of its own is driven -->

- **GIVEN** the same teacher
- **WHEN** `Breuken.docx` is created in another folder, or `foto.png` in the onboarding folder
- **THEN** no row is created

### Requirement: Nothing is extracted until the teacher confirms one file on the review page

<!-- @e2e exclude Needs a detected row and a live file on the shared instance; the confirmation guard is covered by LessonOnboardingControllerTest (testImportRefusesARowOfAnotherTeacher, testImportRefusesARowThatIsNotDetected) and the page's request shapes by tests/unit-js/lessonOnboarding.test.mjs. -->

The review section on the "Import course package" page (`/course-packages/import`) MUST list the calling teacher's `LessonOnboardingFile` rows in state
`detected`, each with a course picker, an "Import as lesson draft" action and a "Dismiss" action. Next to the
import action the page MUST say that a lesson is visible to everyone in the school and that a file with pupil
names, marks or notes about a pupil does not belong in a lesson. Extraction MUST happen only through
`POST /apps/learniq/api/lesson-onboarding/files/{id}/import` with a `courseId`, and that endpoint MUST refuse
a row that belongs to another teacher (404) or that is not `detected` (409). Dismissing MUST move the row to
`dismissed` without reading the file.

#### Scenario: A teacher dismisses a file

<!-- @e2e exclude covered by tests/unit-js/lessonOnboarding.test.mjs ('dismissing sends only the lifecycle, and the lifecycle can take it', node test): the request carries only `lifecycle: dismissed` and the row schema's `dismiss` transition ends in `dismissed`; not asserted here: that the page's button sends it, or that the file is left unread. -->

- **GIVEN** a detected row for `Rooster.docx`
- **WHEN** the teacher chooses "Dismiss"
- **THEN** the row moves to `dismissed`
- **AND** no lesson is created and the file is not read

#### Scenario: Another teacher's row cannot be imported

- **GIVEN** a detected row whose `teacherId` is another user
- **WHEN** a teacher posts an import for it
- **THEN** the answer is 404 and no lesson is created
<!-- @e2e exclude covered by LessonOnboardingImporterTest::testRefusalsWriteNothing (phpunit): another teacher's row answers 404 not-found and nothing is written -->

### Requirement: A confirmed Word file becomes one lesson draft

<!-- @e2e exclude Covered by DocxLessonReaderTest (headings split sections, lists and tables become text, images are returned with their bytes, the core title names the lesson), LessonDraftBuilderTest and LessonOnboardingImporterTest (testADocxBecomesOneDraftLessonWithMaterials, testTheLessonIsNeverPublished). -->

On confirmation of a `docx` row the system MUST read the document's structure and create one `Lesson` in the
chosen course with `contentType: text`, the next free `order` in that course, and no lifecycle other than the
initial `draft`. Each heading (a paragraph styled `Heading1` to `Heading6` or `Title`, or with an outline
level) MUST start a section; the section MUST become one `richText` block whose markdown starts with the
heading, followed by its paragraphs, list items as `- ` lines and table rows as `cell | cell` lines. Text
before the first heading MUST become an untitled first section. Each embedded image MUST be written to the
teacher's files, recorded as a `Material` with its `fileRef` and the lesson id, and placed as a `media` block
after its section's text. The original document MUST become a `Material` with `kind: document`, its own
`fileRef` and the lesson id. The lesson name MUST be the document's core title, else its first `Title`
paragraph, else the file name without extension. When the structure yields no text, the system MUST fall back
to OpenRegister's `WordExtractor` flat text, one section, when that class is available. The row MUST move to
`imported` with `lessonId` and `courseId`.

#### Scenario: A lesson plan with two headings and an image
<!-- @e2e exclude covered by DocxLessonReaderTest::testHeadingsSplitSectionsAndContentStaysInPlace, LessonDraftBuilderTest::testSectionsBecomeOrderedBlocks, LessonOnboardingImporterTest::testADocxBecomesOneDraftLessonWithMaterials, LessonOnboardingImportGoldenTest (phpunit); no screen of its own is driven -->

- **GIVEN** `Breuken.docx` with the headings "Start" and "Instructie", three paragraphs and one image under "Instructie"
- **WHEN** the teacher imports it into the course "Rekenen groep 6"
- **THEN** one draft lesson "Breuken" exists with a `richText` block starting "## Start", a `richText` block starting "## Instructie" and a `media` block after it
- **AND** two `Material` rows exist for the image and for `Breuken.docx`, both linked to the lesson
- **AND** the row is `imported` with the lesson's id

### Requirement: A confirmed PowerPoint file becomes one lesson draft, or waits when the reader is missing

<!-- @e2e exclude Covered by PresentationLessonReaderTest (testMissingExtractorIsReportedAsUnavailable, testSlidesMapToSections, testHiddenSlidesAreLeftOut), LessonDraftBuilderTest (notes become a teacherNote block) and LessonOnboardingImporterTest (testAPptxWithoutTheReaderLeavesTheRowDetected). -->

On confirmation of a `pptx` row the system MUST call OpenRegister's
`OCA\OpenRegister\Service\TextExtraction\PresentationExtractor::extract()` only when that class exists. Each
visible slide MUST become a section: one `richText` block starting with the slide title as a markdown heading
(or "Slide N" when it has none), followed by its body paragraphs; non-empty speaker notes MUST become a
`teacherNote` block directly after it. Hidden slides MUST be left out and counted in the row's `importNote`,
and a truncated deck MUST say so there too. The lesson MUST be created as for a Word file (course, order,
`contentType: text`, `draft`), named after the first slide title or the file name, and the deck MUST become a
`Material` with `kind: slides` and its `fileRef`. When the class is missing, the import MUST answer 503 with
`reason: reader-unavailable`, MUST create nothing, and MUST leave the row `detected`.

#### Scenario: A deck with speaker notes
<!-- @e2e exclude covered by PresentationLessonReaderTest::testSlidesMapToSections (phpunit); no screen of its own is driven -->

- **GIVEN** `Fotosynthese.pptx` with three slides, the second hidden, the third with speaker notes
- **WHEN** the teacher imports it
- **THEN** the draft lesson has a block for slide 1, a block for slide 3 and a `teacherNote` block with slide 3's notes
- **AND** the row's `importNote` says one hidden slide was left out

#### Scenario: OpenRegister has no presentation reader yet

- **GIVEN** an OpenRegister without `PresentationExtractor`
- **WHEN** the teacher imports a `pptx` row
- **THEN** the answer is 503 with `reason: reader-unavailable`
- **AND** no lesson exists and the row stays `detected`
<!-- @e2e exclude covered by LessonOnboardingImporterTest::testAPptxWithoutTheReaderLeavesTheRowDetected (phpunit): the import answers 503 with reason reader-unavailable, nothing is created and no transition runs -->

### Requirement: A teacher note is shown to staff in the composer and never rendered by the lesson player

<!-- @e2e exclude Covered by tests/unit-js/teacherNotes.test.mjs ("notes leave the lesson blocks with their anchor and position", "merge puts each note back after its block, in position order", "the serialiser never sends a note inside a lesson, whatever it is given") and tests/unit-js/lessonOnboarding.test.mjs ("the player's block list leaves teacher notes out and keeps the order"). -->

A teacher note is not a lesson block. It is kept as a `LessonTeacherNote` object (staff-only, see "Teacher notes live in a store only staff can read"), tied to its lesson by `lessonId` and to the block it follows by `afterBlockId`. `Lesson.blocks[].type` MUST NOT accept `teacherNote`. `LessonComposer` MUST load the lesson's notes and show each one inline after the block it follows, with a label saying learners do not see it in the lesson player, MUST let a teacher add one, and MUST save the notes to `LessonTeacherNote` separately from the lesson's blocks. `LessonPlayer` MUST NOT render a note.

#### Scenario: Notes stay out of the player

<!-- @e2e exclude The player's block list is a pure function; proven by tests/unit-js/lessonOnboarding.test.mjs ("the player's block list leaves teacher notes out and keeps the order"). -->

- **GIVEN** a lesson with a `richText` block and a teacher note that follows it
- **WHEN** a learner opens it in the lesson player
- **THEN** only the `richText` block renders

#### Scenario: A note is shown after the block it follows

<!-- @e2e exclude Placement is a pure merge of blocks and notes; proven by tests/unit-js/teacherNotes.test.mjs ("merge puts each note back after its block, in position order"). -->

- **GIVEN** a lesson with two blocks and a note whose `afterBlockId` is the first block
- **WHEN** a teacher opens the lesson in `LessonComposer`
- **THEN** the note is shown between the two blocks

#### Scenario: A note is never saved inside the lesson

<!-- @e2e exclude The save payload is built by a pure function; proven by tests/unit-js/teacherNotes.test.mjs ("the serialiser never sends a note inside a lesson, whatever it is given") and tests/unit-js/lessonOnboarding.test.mjs ("a teacher note is not a lesson block any more (teacher-notes-protection)"). -->

- **GIVEN** a teacher who added a note in `LessonComposer`
- **WHEN** the teacher saves the lesson
- **THEN** the lesson's blocks hold no note and the note is stored as a `LessonTeacherNote`

### Requirement: LessonPlayer delegates the LTI launch to integriq through a typed event

When a user opens a lesson or block that places an LTI tool, learniq MUST raise integriq's `LtiLaunchRequestedEvent` with the placement, deployment, user, message type, role and course, and MUST hand the browser the login initiation form the event returns, submitting every field to the form's address with its method, in a new tab for a resource link launch and in the lesson frame for deep linking. Learniq MUST NOT build, sign, read or verify an LTI token. When integriq is not installed, or no listener handles the event, the launch MUST fail with a plain message and no request leaves the server; a refusal from integriq MUST be shown with its reason.

#### Scenario: A learner opens an external tool from a lesson

<!-- @e2e exclude Needs integriq with an approved tool and a live LTI tool, not in the e2e instance; the launch contract is pinned by tests/Unit/Controller/LtiToolPlacementControllerTest.php and the form by tests/unit-js/ltiLaunchForm.test.mjs. -->

- **GIVEN** integriq is installed with an approved tool, and a lesson whose content is an LTI placement on that tool's deployment
- **WHEN** a learner opens the lesson and chooses "Open tool"
- **THEN** the tool opens in a new tab with the learner signed in to it

#### Scenario: Without integriq the lesson says why

<!-- @e2e exclude Depends on an app being absent; covered by LtiToolPlacementControllerTest::testWithoutIntegriqAnswers503. -->

- **GIVEN** integriq is not installed
- **WHEN** a learner posts to `POST /api/lti-placements/{placementId}/launch`
- **THEN** the answer is 503 with the message that LTI tools need integriq

### Requirement: A returned grade lands on the placement that launched it

When the grade pull receives a score, learniq MUST match it to the placement named by the score's line item when that placement belongs to the score's deployment, and MUST fall back to the deployment only when the line item is missing. A score MUST create at most one concept grade per placement and result.

#### Scenario: Two lessons use the same tool

<!-- @e2e exclude Background job over pulled events; covered by LtiAgsScorePollJobTest::testLineItemPicksThePlacement. -->

- **GIVEN** two placements on one deployment, in the lessons "Kwis hoofdstuk 1" and "Kwis hoofdstuk 2"
- **WHEN** the tool sends a score for the line item of "Kwis hoofdstuk 2"
- **THEN** the concept grade is linked to the placement of "Kwis hoofdstuk 2"

### Requirement: The connection registry says whether LTI works

The connection registry MUST report LTI tools as available when integriq's launch event exists, and as unavailable with the message that LTI tools need integriq otherwise. The `lti` row is reported by learniq (like the timetable row), because integriq's registry page shows what the owning app reports. An administrator MUST be able to set the event subscription the grade pull reads, in an LTI section of learniq's admin settings that the row links to.

#### Scenario: An administrator sees LTI as working

@e2e tests/e2e/connection-registry.spec.ts

- **GIVEN** integriq with the platform launch installed
- **WHEN** an administrator opens the connections page
- **THEN** the LTI tools row shows as available
- **AND** the row links to the admin section with the field for the grade subscription

### Requirement: A course day has a minimum, a decision date and a status that moves by itself

A course day (`cohort` of a training course) MUST carry a minimum and a maximum number of participants, the date by which the provider decides whether it goes ahead, and a status derived from its bookings, enrolments, decision and date (open, goes ahead, full, rounding off, done, cancelled), recomputed on every change. A day that reaches its minimum MUST move to goes ahead without anyone dragging it. A planner MUST be able to decide go or no-go, and on no-go move its participants to another day of the same course with free places.

#### Scenario: Four of six

<!-- @e2e exclude covered by tests/unit-js/plannerToday.test.mjs 'four of six: the card names the course, the day, the minimum, the decision date and the next day with places' (node unit test, npm run test:js-unit) -->
- **GIVEN** Hybride warmtepomp on 22 October has 4 participants, minimum 6, decide by Thursday 8 October
- **WHEN** Sophie opens Today on Monday 5 October
- **THEN** the card reads "Hybride warmtepomp op 22 oktober heeft 4 deelnemers. Het minimum is 6." and names the next day of that course with places

#### Scenario: The sixth booking

<!-- @e2e exclude covered by CourseDayStatusTest::testTheSixthBookingMakesTheDayGoAhead (phpunit) -->

- **GIVEN** the same day at 5 participants
- **WHEN** a sixth participant is booked
- **THEN** the day's status is goes ahead

### Requirement: A course says what to bring

A course MAY list what a participant brings; a participant's next course day and the public course page MUST show that list.

#### Scenario: F-gassen

<!-- @e2e exclude covered by ParticipantSitePagesTest::testTomReadsWhatToBringOnHisNextCourseDay (phpunit) -->
- **GIVEN** F-gassen: herhaling en examen lists a valid ID, the current certificate and work shoes
- **WHEN** Tom opens his next course day on his phone
- **THEN** he reads the three lines under "Meenemen"
- @e2e tests/e2e/portal-design/warmtepompacademie.spec.ts

### Requirement: A course is worked on in draft and published when ready

A `Course` MUST start in `draft`. Learners MUST NOT see a draft course in the catalogue. The `publish` transition (`draft` to `published`) MUST pass `CoursePublishGuard`. A published course MAY be archived, and an archived course MAY return to `draft`.

#### Scenario: A new course stays out of sight until it is published
@e2e tests/e2e/course-draft-publish-and-dutch-name.spec.ts
<!-- @e2e exclude covered by tests/unit-js/courseLifecycleRegister.test.mjs 'a new course starts in draft' and 'a signed-in user reads a course only once it is published' (node unit test, npm run test:js-unit); the catalogue list and the read rule are the register's, which the node test pins -->

- **GIVEN** a teacher creates the course "Excel basis"
- **WHEN** a learner opens the catalogue
- **THEN** "Excel basis" is not listed and the course is in `draft`

#### Scenario: Publishing makes the course available
@e2e tests/e2e/course-draft-publish-and-dutch-name.spec.ts
<!-- @e2e exclude covered by tests/unit-js/courseLifecycleRegister.test.mjs 'publishing moves draft to published through CoursePublishGuard' (node unit test, npm run test:js-unit); the guard's own logic is covered by its PHPUnit test -->

- **GIVEN** the course "Excel basis" in `draft` that passes `CoursePublishGuard`
- **WHEN** the teacher publishes it
- **THEN** the course is `published`

### Requirement: A course carries a Dutch name next to its English name

A `Course` MUST be able to carry `name_nl` next to `name`, and a `language`. The course settings form MUST offer both names, and both MUST be stored on the course.

#### Scenario: A teacher gives a course its Dutch name
@e2e tests/e2e/course-draft-publish-and-dutch-name.spec.ts
<!-- @e2e exclude covered by tests/unit-js/courseLifecycleRegister.test.mjs 'a course keeps a Dutch name next to its name' (node unit test, npm run test:js-unit); the settings form is generated from the schema's properties, so the stored properties are what the test pins -->

- **GIVEN** a course with `name` "Working at height"
- **WHEN** the teacher enters "Werken op hoogte" as the Dutch name and saves
- **THEN** the course stores `name` "Working at height" and `name_nl` "Werken op hoogte"

### Requirement: Material carries source, attribution and access rights

`Material` MUST carry `source` (`own`, `edurep`, `edusources`), `sourceId`, `sourceUrl`, `authors`,
`accessRights` and `nonCommercial` next to the existing `license`, and `fileRef` MUST be optional so a
linked material has no file. The register `info.version` MUST be bumped (0.21.0 to 0.22.0) with the Material
schema at 0.2.0. A media block MUST be able to reference a linked Material the same way it references a
file-backed one: by UUID only. The media block in the lesson editor MUST offer Zoek open lesmateriaal next
to Nieuw bestand uploaden, opening the search panel of `open-learning-material`.

#### Scenario: A media block references a linked open material
<!-- @e2e exclude partly covered by tests/unit-js/lessonMediaOpenMaterial.test.mjs 'a media block keeps a linked material by its UUID only' (node): the stored media block carries only the Material's UUID; the learner view's link and attribution are not driven -->
- **GIVEN** a `Material` with `kind: link`, `source: edurep` and no `fileRef`
- **WHEN** the instructional designer picks it in a media block
- **THEN** the block persists only the Material's UUID
- **AND** the learner view renders the link with the attribution sentence and opens the source

#### Scenario: The media block opens the search panel
<!-- @e2e exclude partly covered by tests/unit-js/lessonMediaOpenMaterial.test.mjs 'the media block offers the search beside the upload' and 'the search panel opens with the lesson as its target and adds into the block that opened it' (node): the button sits beside the upload, the panel opens on the page with the lesson as its target, and an added Material is put in the block that opened it by its UUID; the rendered panel is not driven -->
- **GIVEN** a teacher editing a lesson with a media block
- **WHEN** she clicks Zoek open lesmateriaal
- **THEN** the search panel opens with the lesson preselected as the target
- **AND** adding a result selects the new Material in the block without leaving the editor

### Requirement: A designer attaches a new file to a lesson as a Material

In a media block of the lesson composer, an instructional designer MUST be able to pick a file from their Nextcloud files. The system MUST then create a `Material` linked to the lesson, with the file's name as title, a kind that fits the file type and the file path as `fileRef`, and MUST select that Material in the block.

#### Scenario: A designer adds a video to a lesson

@e2e tests/e2e/lesson-media-file-picker.spec.ts
<!-- @e2e exclude covered by tests/unit-js/lessonFileAsMaterial.test.mjs, scenario "A designer adds a video to a lesson" (node test: the picked file becomes the lesson's Material and the block points at it) -->

- **GIVEN** an instructional designer editing a lesson with a media block
- **WHEN** they choose "Upload a new file…" and pick `intro.mp4` from their files
- **THEN** a `Material` with title `intro.mp4`, kind `video` and that `fileRef` exists for the lesson
- **AND** the media block now points at that Material

#### Scenario: The designer closes the picker

@e2e tests/e2e/lesson-media-file-picker.spec.ts
<!-- @e2e exclude covered by tests/unit-js/lessonFileAsMaterial.test.mjs, scenario "The designer closes the picker" (node test: no Material is created and no error is shown) -->

- **GIVEN** the file picker is open from a media block
- **WHEN** the designer closes it without choosing a file
- **THEN** no Material is created and no error is shown

### Requirement: An import report marks a reduced resource as degraded with its reason

When the importer keeps a resource only in reduced form, the report entry for it MUST have outcome `degraded`, name the object it became and give a reason that says what is missing. The report MUST count it in `resourcesDegraded` and MUST resolve to `partial`.

#### Scenario: An LTI link arrives without a deployment

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- **GIVEN** a Common Cartridge package with a `basiclti` resource
- **WHEN** the package is imported
- **THEN** the report entry for that resource has outcome `degraded` and target type `lti-tool-placement`
- **AND** its reason says an admin must bind a deployment before the tool can be launched
- **AND** the report counts one degraded resource and resolves to `partial`

## Standards
SCORM, xAPI, cmi5, LTI 1.3, Common Cartridge, NL LOM, VDEX, OAI-PMH, OOAPI 5.0, Schema.org `Course` / `CourseInstance`, ECTS, Bologna. LTI 1.3 / LTI Advantage (Assignment & Grade Services, Deep Linking 2.0) protocol implementation lives entirely in openconnector's `lti-13-platform` adapter; Scholiq covers only the consuming-app placement and launch-delegation contract. WCAG 2.1 AA (reorder keyboard-operability, course-authoring-ux).

## Data Model
See `docs/ARCHITECTURE.md`. Uses entities: `Course`, `Module`, `Lesson`, `LearningPath`, `Prerequisite`, `CatalogChangeRequest`, `LtiToolPlacement`, `CourseTemplate`. All persisted via OpenRegister; no Scholiq tables. `CourseTemplate` (course-authoring-ux) captures a reusable Course→Module→Lesson (+ optional CurriculumPlan) skeleton, instantiated via frontend orchestration against OpenRegister's object-create endpoint — no new PHP controller.

## Out of Scope
- Authoring tool for SCORM packages themselves (use external authoring; we run, not author).
- Real-time collaborative lesson editing (V2).
- Marketplace / paid course storefront (separate spec if pursued).

### Requirement: The package import accepts a SCORM zip

The course package import MUST accept a zip whose root holds an `imsmanifest.xml` declaring SCORM 1.2 or SCORM 2004. It MUST read the manifest's organizations and resources, create one lesson per SCO in manifest order, and unpack the package into the course's folder in Nextcloud Files. Each lesson MUST get `contentType` `scorm12` or `scorm2004` by the manifest's schema version and `contentRef` set to the SCO's launch file.

#### Scenario: A single-SCO SCORM 1.2 package

- **GIVEN** a course and a SCORM 1.2 zip with one SCO whose launch file is `index.html`
- **WHEN** a teacher uploads it on the import screen and chooses "Pakket importeren"
- **THEN** the course has one new lesson with `contentType: scorm12` and a `contentRef` that points at the unpacked `index.html`
- **AND** the import report lists the SCO as imported
<!-- @e2e exclude covered in part by ScormCourseImporterTest::testASingleScoPackageBecomesOneScorm12Lesson (phpunit): the zip becomes one scorm12 lesson pointing at the unpacked index.html and the report lists the SCO as imported; the upload screen and the "Pakket importeren" button need a browser -->

#### Scenario: A package with three SCOs

<!-- @e2e exclude covered by ScormCourseImporterTest::testThreeScosBecomeThreeLessonsInOrder (phpunit) -->

- **GIVEN** a SCORM 1.2 zip whose manifest lists three SCOs
- **WHEN** it is imported
- **THEN** the course gets three lessons in the manifest's order

#### Scenario: A zip that is not a SCORM package

<!-- @e2e exclude covered in part by ScormCourseImporterTest::testAZipWithoutAScormManifestIsNotScorm and CoursePackageImportServiceTest::testATooShortFileIsUnrecognised (phpunit: a zip without a SCORM manifest is not taken as SCORM, and an unrecognised file fails with a message); the message naming all three accepted formats is not asserted -->

- **GIVEN** a zip without `imsmanifest.xml` and without a Common Cartridge or Moodle signature
- **WHEN** it is uploaded
- **THEN** the import is refused with a message that names the accepted formats

### Requirement: An imported SCORM 1.2 lesson reports its own completion

A lesson imported from a SCORM 1.2 package MUST play through the SCORM 1.2 runtime, and its completion MUST reach the learner's enrolment through the existing statement ingest.

#### Scenario: The learner finishes the SCO

- **GIVEN** a learner enrolled in a course with an imported SCORM 1.2 lesson
- **WHEN** the package sets `cmi.core.lesson_status` to `completed`
- **THEN** the lesson counts as completed for that enrolment

### Requirement: The import report is honest about what does not play

The import report MUST list a SCORM 2004 SCO as reduced with the reason "SCORM 2004 is not played yet", and MUST list a zip entry outside the package root, with `..` or an absolute path, as dropped. Such an entry MUST NOT be written.

#### Scenario: A SCORM 2004 package

<!-- @e2e exclude covered by ScormCourseImporterTest::testAScorm2004ScoIsDegradedWithTheReason (phpunit) -->

- **GIVEN** a SCORM 2004 zip with one SCO
- **WHEN** it is imported
- **THEN** the lesson exists with `contentType: scorm2004`
- **AND** the report lists it as reduced with the reason

#### Scenario: A zip entry tries to escape the folder

<!-- @e2e exclude covered by ScormCourseImporterTest::testAnEscapingEntryIsDroppedAndNotWritten (the entry is not written anywhere and the report lists it as dropped) (phpunit) -->

- **GIVEN** a SCORM zip with an entry `../../config.php`
- **WHEN** it is imported
- **THEN** that entry is not written anywhere
- **AND** the report lists it as dropped
