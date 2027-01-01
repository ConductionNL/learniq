---
slug: school-structure
title: School Structure — Programmes, Curriculum Plans, Cohorts, Sessions
status: done
feature_tier: must
depends_on_adrs: [ADR-022, ADR-024, ADR-031]
created: 2026-05-12
updated: 2026-05-12
profiles: [pta-vo, oer-he, opleidingsplan-mbo, training-curriculum]
---

# School Structure

## Purpose

Every educational institution — a school, a university faculty, or a corporate training department — runs the same backbone: a **programme** (a degree / diploma / certification track) is described by a **governing plan** (which courses are required, what the assessment components are, how component grades roll up to a final grade, what the period structure is), learners take courses inside **cohorts** (a klas, a werkgroep, a training group), and a cohort meets in scheduled **sessions** (a les, a hoorcollege, a workshop) that carry materials and assignments. Scholiq's built register has `Course` + `Lesson` but no programme, no governing plan, no cohort, no session — so it can hold *content* but cannot model how a real institution *runs*. This spec adds that backbone in a jurisdiction-neutral way: the Dutch **PTA** (Programma van Toetsing en Afsluiting) is one profile of `CurriculumPlan`; an HE **OER/studiegids**, an MBO **opleidingsplan**, and a corporate **training curriculum** are others.

## What

- **Programme** — a named track (`HBO-V bachelor`, `NIS2 board certification`, `vmbo-tl examenjaar`) that aggregates courses, declares a credential to issue on completion, and points at one `CurriculumPlan`.
- **CurriculumPlan** — the governing document: ordered list of required + elective courses, the assessment-component definitions (with per-component weights, periods, and a roll-up formula), the grading scale, and pass/fail rules. The Dutch PTA's "kolommen met weegfactor per periode feeding the SE-gemiddelde" is exactly this; so is an HE module's "deeltoetsen → eindcijfer" weighting. Consumed by the `grading` spec to compute `FinalGrade`.
- **Course** (extends the existing schema) — collapse the rigid `Course → Module → Lesson` 3-level hierarchy into a **recursive Course** (a Course may contain sub-Courses *or* Lessons directly; a "module" is just a Course used as a container). Add `Course.curriculumPlanId` and `Course.programmeIds`.
- **Cohort** — a group of learners doing a Course/Programme together in a given period, with one or more teachers/instructors. Members are `LearnerProfile`s; backed by an NC group for permissioning.
- **Session** — a scheduled occurrence: cohort + course + start/end datetime + location (room / online URL) + attached `Material`s + linked `Assignment`s. The unit a teacher takes attendance against.
- **Material** — metadata for a file/presentation/reading/video/SCORM-cmi5 package attached to a Course, Lesson, or Session. The bytes live in OpenRegister's native file attachments; this schema carries type, license, LOM-style tags, and ordering.

## User Stories

- As a programme coordinator, I want to define a Programme with its CurriculumPlan once, so that every cohort that runs it inherits the same required-course list and grade-weighting rules.
- As a teacher, I want to attach this week's slides, reading list, and the homework brief to a Session, so learners see everything for that class in one place.
- As an administrator, I want to clone a published Course as a draft for next year without breaking the live one or carrying over enrolments.
- As a learner, I want my cohort's schedule (sessions with times, rooms, and materials) on one page.
- As a Dutch VO exam secretary, I want to express the PTA — kolommen, weegfactoren, periods, SE-formula — as a CurriculumPlan, so grading and the SE-gemiddelde are computed automatically.

## Acceptance Criteria

- GIVEN a Programme with a CurriculumPlan listing 3 required courses, WHEN a Cohort is created for that Programme, THEN the cohort's required-course set equals the plan's and the grade-weighting formula is the plan's.
- GIVEN a teacher opens a Session, WHEN they attach a Material, THEN it appears in every cohort member's view of that session with the declared title, type, and order.
- GIVEN an administrator clicks "Clone for next year" on a published Course, THEN a draft copy is created with a new academic-year tag, the same Lesson tree, and zero enrolments.
- GIVEN a PTA expressed as a CurriculumPlan with a kolom of weegfactor 3, WHEN the `grading` spec computes the period average, THEN that kolom contributes 3× (see `grading`).

## Requirements

### Requirement: Persist school-structure domain objects in OpenRegister

The system MUST persist `Programme`, `CurriculumPlan`, `Cohort`, `Session`, `Material`, and `Room` as
OpenRegister objects with `x-openregister-lifecycle` (draft → published → archived for Programme/Course;
scheduled → in-progress → completed | cancelled for Session, plus the guarded `substitute-teacher` self-loop
transition described below) and `x-openregister-relations` (Cohort↔Programme/Course, Session↔Cohort/Course/
Room, Material↔Course/Lesson/Session). `Room` carries no workflow lifecycle of its own (see "Room is
persisted as a bookable resource").

#### Scenario: School-structure objects persisted in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the school-structure domain schemas are registered
- **WHEN** a coordinator creates a Programme, CurriculumPlan, Cohort, Session, Material, or Room
- **THEN** each is stored as an OpenRegister object carrying the declared lifecycle states and relations

### Requirement: Course schema is recursive with curriculumPlanId + programmeIds
The `Course` schema MUST be recursive (`parentCourseId` self-reference) and MUST carry `curriculumPlanId` + `programmeIds`.

#### Scenario: Course nests sub-courses and references plan and programmes

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the `Course` schema
- **WHEN** a Course is created as a container with sub-Courses and linked to a plan and programmes
- **THEN** it stores the `parentCourseId` self-reference plus `curriculumPlanId` and `programmeIds`

### Requirement: CurriculumPlan carries component list and roll-up formula
The `CurriculumPlan` MUST carry a structured component list `{ componentId, label, weight, period, kind: assignment|assessment|participation }[]` and a roll-up `formula` (named: `weighted-average` | `last-attempt` | `best-of-n` | `all-must-pass`).

#### Scenario: CurriculumPlan declares weighted components and formula

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `CurriculumPlan` expressing a PTA
- **WHEN** a kolom is defined with a weegfactor and a named roll-up formula
- **THEN** the plan carries the structured component list (with weight, period, kind) and the named `formula` that the `grading` spec consumes

### Requirement: Materials reference OpenRegister file attachments
Materials MUST reference OpenRegister file attachments; this app MUST NOT store file bytes itself.

#### Scenario: Material points at an OpenRegister file attachment

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a teacher attaches a file to a Session
- **WHEN** the Material is saved
- **THEN** it references the OpenRegister file attachment and this app stores no file bytes of its own

### Requirement: Frontend is declarative with cohort-timetable exception
Frontend MUST be declarative: `src/manifest.json` pages for Programme/CurriculumPlan/Cohort/Session index+detail; a custom Vue view only for the cohort timetable if a manifest page can't render it. No PHP CRUD controllers.

#### Scenario: Pages are manifest-declared with timetable exception

@e2e exclude code-structure rule: the manifest declares the pages; each page's behaviour is its own scenario

- **GIVEN** the school-structure frontend is configured
- **WHEN** the app renders Programme, CurriculumPlan, Cohort, and Session screens
- **THEN** index/detail pages come from `src/manifest.json` and the only custom Vue view is the cohort timetable (when a manifest page cannot render it), with no PHP CRUD controllers

### Requirement: Programme declares its required competencies for the skills-gap view

The `Programme` object MUST support a `requiredCompetencyIds` field (array of `format: uuid` `$ref:
Competency`, default `[]`) declaring which competencies a learner must attain to complete this programme —
the "required by Programme" half of the `competency` capability's skills-gap view (the other half,
"required by role," is declared on `Competency.requiredForRoles` in the `competency` capability itself).
The field MUST be additive and MUST NOT be required; it does not change `Programme`'s existing
`courseIds`/`curriculumPlanId`/`credentialTemplateId` relations or its `publish`/`archive`/`unarchive`
lifecycle.

#### Scenario: A programme declares its required competencies

<!-- @e2e exclude Pure OpenRegister schema field; consumed by the competency capability's SkillsGapDashboard.vue, whose own scenario and @e2e reference live in specs/competency/spec.md. Covered by ProgrammeRequiredCompetenciesRegisterTest::testAProgrammeDeclaresItsRequiredCompetencies (phpunit). -->

- **GIVEN** a `Programme` being authored
- **WHEN** the coordinator sets `requiredCompetencyIds` to the set of competencies the programme's
  qualification requires
- **THEN** the values persist on the `Programme` object

#### Scenario: An existing programme without declared required competencies is unaffected

<!-- @e2e exclude Additive-field default-value handling; no DOM surface. Covered by ProgrammeRequiredCompetenciesRegisterTest::testAProgrammeWithoutRequiredCompetenciesIsUnaffected (phpunit). -->

- **GIVEN** a pre-existing `Programme` row with no `requiredCompetencyIds` set
- **WHEN** it is read
- **THEN** `requiredCompetencyIds` resolves to an empty array, and the skills-gap view treats that
  programme as declaring no Programme-required competencies (role-required competencies via
  `Competency.requiredForRoles` are unaffected)

### Requirement: Cohort and Session expose a Nextcloud Talk conversation via linkedTypes

The `Cohort` schema MUST declare `linkedTypes: ["talk"]` and the `Session` schema MUST declare
`linkedTypes: ["talk"]`, consuming OpenRegister's existing Talk integration
(`TalkLinksController` + `TalkLinkService`, `Talk\Provider` id `talk`) rather than Scholiq building its
own Talk client or storing a conversation token on either object — the room↔object link is persisted in
OpenRegister's own link table, keyed by the Cohort's or Session's object uuid. `Course`, `Programme`, and
`CurriculumPlan` MUST NOT declare `linkedTypes` — they remain catalog/definition objects with no comms
leaf. `src/manifest.json` MUST render the resulting `integration`/`talk` widget on the Cohort detail page
(the persistent class space) and the Session detail page (the per-occurrence join-call action), visible to
teachers/coordinators and, per each object's existing RBAC, enrolled learners.

#### Scenario: Coordinator links a Talk conversation to a Cohort as its persistent class space

<!-- @e2e tests/e2e/spec-coverage/talk-classroom-spaces.spec.ts -->

- **GIVEN** an active Cohort with no Talk conversation linked yet
- **WHEN** a coordinator opens the Cohort detail page and creates-and-links a new Talk conversation via the
  talk widget
- **THEN** the conversation is stored as a link against the Cohort's object id
- **AND** the Cohort detail page shows the linked conversation as the cohort's class space

#### Scenario: Teacher links a Session's call to the parent Cohort's existing conversation

<!-- @e2e tests/e2e/spec-coverage/talk-classroom-spaces.spec.ts -->

- **GIVEN** a Session whose Cohort already has a linked Talk conversation, and the Session has none linked
  yet
- **WHEN** the teacher opens the Session detail page and links the Cohort's existing conversation via the
  talk widget's room picker
- **THEN** the Session detail page shows a join-call action for that conversation

#### Scenario: An enrolled learner sees and can use the join-call action on a Session

<!-- @e2e tests/e2e/spec-coverage/talk-classroom-spaces.spec.ts -->

- **GIVEN** a Session with a linked Talk conversation, and a learner enrolled (active) in its Cohort
- **WHEN** the learner opens the Session detail page
- **THEN** the join-call action for the linked conversation is visible and usable to them

#### Scenario: Talk not installed or not enabled degrades gracefully
<!-- @e2e tests/e2e/spec-coverage/talk-classroom-spaces.spec.ts -->


- **GIVEN** Nextcloud Talk (`spreed`) is not installed or not enabled for the current user
- **WHEN** a coordinator or teacher opens the Cohort or Session detail page
- **THEN** the talk widget renders a degraded/unavailable state instead of erroring
- **AND** every other widget on the page renders normally

#### Scenario: A Session without a linked conversation shows no dead action

<!-- @e2e tests/e2e/spec-coverage/talk-classroom-spaces.spec.ts -->

- **GIVEN** a Session with no Talk conversation linked
- **WHEN** anyone with access opens the Session detail page
- **THEN** no join-call action is shown

### Requirement: Enrolled learners sync as Talk room participants on Cohort membership changes

When an `Enrolment` with `cohortId` set transitions to `active`, the system MUST add
`Enrolment.learnerId` as a participant of every Talk conversation currently linked to that Cohort, if any.
When such an `Enrolment` transitions to `withdrawn`, the system MUST remove that learner from every Talk
conversation currently linked to that Cohort. The sync MUST fail soft (no-op, logged) — never raise an
error to the caller — when Talk is unavailable or the Cohort has no conversation linked at the time of the
transition; learners whose `Enrolment` was already `active` before a conversation was later linked are NOT
retroactively added (documented limitation — the coordinator adds the initial batch through Talk's own
participant UI after linking).

#### Scenario: Activating an enrolment adds the learner to the cohort's linked conversation

<!-- @e2e exclude Pure backend event-bridge (ObjectTransitionedEvent → Talk ParticipantService call); no scholiq DOM surface for the sync action itself — the resulting membership is a Talk-native surface, not a scholiq one. Verified by PHPUnit CohortTalkMembershipHandlerTest::testActivateAddsParticipant. -->

- **GIVEN** a Cohort with a linked Talk conversation
- **WHEN** a learner's `Enrolment` (`cohortId` = this Cohort) transitions from `pending` to `active`
- **THEN** the learner is added as a participant of the linked conversation

#### Scenario: Withdrawing an enrolment removes the learner from the cohort's linked conversation

<!-- @e2e exclude Pure backend event-bridge; verified by PHPUnit CohortTalkMembershipHandlerTest::testWithdrawRemovesParticipant. -->

- **GIVEN** a learner enrolled and synced as a participant of the Cohort's linked Talk conversation
- **WHEN** their `Enrolment` transitions to `withdrawn`
- **THEN** they are removed as a participant of the conversation

#### Scenario: No conversation linked yet is a no-op, not an error

<!-- @e2e exclude Pure backend fail-soft path; verified by PHPUnit CohortTalkMembershipHandlerTest::testActivateWithNoLinkedRoomIsNoop. -->

- **GIVEN** a Cohort with no Talk conversation linked
- **WHEN** a learner's `Enrolment` (`cohortId` = this Cohort) transitions to `active`
- **THEN** the system logs and continues without error
- **AND** no participant-sync call is attempted

#### Scenario: Talk unavailable is a no-op, not an error

<!-- @e2e exclude Requires Talk disabled at the instance level; verified by PHPUnit CohortTalkMembershipHandlerTest::testActivateWithTalkUnavailableIsNoop against TalkLinkService::isTalkAvailable() returning false. -->

- **GIVEN** Nextcloud Talk (`spreed`) is not installed or not enabled
- **WHEN** a learner's `Enrolment` transitions to `active` or `withdrawn` for a Cohort with a stale linked
  conversation record
- **THEN** the system logs and continues without error
- **AND** no participant-sync call is attempted

### Requirement: CurriculumPlan declares elective-selection validation rules

`CurriculumPlan` MUST carry an additive, nullable `electiveRules` object: `minElectives`/`maxElectives`
(nullable integers), `mandatoryCombinations` (array of course-id sets that must be chosen together),
`mutuallyExclusive` (array of course-id sets that cannot be chosen together), and `capacityByCourseId`
(nullable map of `courseId` → maximum seats; absence means uncapped). Every existing `CurriculumPlan` row
MUST remain valid with `electiveRules` unset.

#### Scenario: A PTA declares a profiel's mandatory vak combination and a capacity limit

<!-- @e2e exclude Pure OpenRegister schema addition; verified by reasoning over the register JSON and by PHPUnit schema-validation tests — no scholiq DOM surface for the field's presence itself. -->

- **GIVEN** a `CurriculumPlan` expressing a VO profiel
- **WHEN** the plan declares `mandatoryCombinations` naming two courses that must be chosen together and a
  `capacityByCourseId` limit for one of its electives
- **THEN** the plan persists `electiveRules` with that shape
- **AND** an existing `CurriculumPlan` row with no `electiveRules` set remains valid

### Requirement: Persist SubjectChoice domain objects in OpenRegister

The system MUST persist `SubjectChoice` as an OpenRegister object with `x-openregister-lifecycle`
(`draft → submitted → validated | needs-revision → approved → locked`; `needs-revision → draft`). Every
UUID foreign key MUST use the property-level relation dialect already in use across the register.

#### Scenario: SubjectChoice persists with its declared lifecycle

<!-- @e2e exclude Pure OpenRegister schema/lifecycle registration; verified by reasoning over the register JSON and by PHPUnit schema-validation tests. -->

- **GIVEN** the `SubjectChoice` schema is registered
- **WHEN** a `SubjectChoice` is created
- **THEN** it is stored as an OpenRegister object carrying its declared lifecycle state

### Requirement: Guardian consent gates a minor's subject-choice submission

`SubjectChoice`'s `submit` transition (`draft → submitted`) MUST be gated by `SubjectChoiceConsentGuard`,
which resolves the caller's Nextcloud user id server-side and passes only when the caller is listed in the
target learner's `LearnerProfile.parentIds`, or the caller **is** the target learner — the identical rule
`ConferenceSignupGuardianGuard` already enforces for conference sign-ups, reapplied here rather than
reimplemented.

#### Scenario: A linked guardian can submit a subject choice for their own child

<!-- @e2e exclude Lifecycle-transition guard is backend logic verified by PHPUnit SubjectChoiceConsentGuardTest::testLinkedGuardianCanSubmit, mirroring ConferenceSignupGuardianGuardTest. -->

- **GIVEN** a guardian whose Nextcloud user id is in `LearnerProfile.parentIds` for learner L
- **WHEN** they submit a `SubjectChoice` naming learner L's selected electives
- **THEN** the `submit` transition succeeds

#### Scenario: An unrelated user cannot submit a subject choice for someone else's child

<!-- @e2e exclude covered by SubjectChoiceConsentGuardTest::testUnrelatedUserCannotSubmit (phpunit) -->

- **GIVEN** an authenticated user whose Nextcloud user id is NOT in `LearnerProfile.parentIds` for learner
  L and who is not learner L
- **WHEN** they attempt to submit a `SubjectChoice` naming learner L
- **THEN** the `submit` transition is blocked
- **AND** the `SubjectChoice` remains `draft`

### Requirement: A submitted subject choice is validated against the plan's elective rules, not persisted unchecked

On a `SubjectChoice` reaching `submitted`, `SubjectChoiceValidator` MUST check
`selectedElectiveCourseIds` against the referenced `CurriculumPlan.electiveRules`
(`minElectives`/`maxElectives`, `mandatoryCombinations`, `mutuallyExclusive`) and against the current
`capacityByCourseId` occupancy (counting sibling `SubjectChoice` rows in `approved`/`locked` state for the
same `curriculumPlanId`), then write the object to `validated` on success or `needs-revision` with a
populated `validationErrors[]` naming each unmet rule on failure.

#### Scenario: A choice satisfying every rule validates

<!-- @e2e exclude Cross-object validation is backend logic verified by PHPUnit SubjectChoiceValidatorTest::testValidChoiceMovesToValidated. -->

- **GIVEN** a `CurriculumPlan` with `minElectives: 2`, `maxElectives: 2`, and no mandatory/exclusive
  combinations involving the chosen courses
- **AND** a `submitted` `SubjectChoice` selecting exactly those 2 electives, each under its
  `capacityByCourseId` limit
- **WHEN** `SubjectChoiceValidator` runs
- **THEN** the `SubjectChoice` transitions to `validated`

#### Scenario: A choice violating a mandatory combination is sent back for revision

<!-- @e2e exclude covered by SubjectChoiceValidatorTest::testMandatoryCombinationViolationMovesToNeedsRevision (phpunit) -->

- **GIVEN** a `CurriculumPlan` with a `mandatoryCombinations` entry requiring courses X and Y together
- **AND** a `submitted` `SubjectChoice` selecting X but not Y
- **WHEN** `SubjectChoiceValidator` runs
- **THEN** the `SubjectChoice` transitions to `needs-revision`
- **AND** `validationErrors` names the unmet mandatory combination

#### Scenario: A choice exceeding a course's capacity is sent back for revision

<!-- @e2e exclude covered by SubjectChoiceValidatorTest::testCapacityExceededMovesToNeedsRevision (phpunit) -->

- **GIVEN** a `CurriculumPlan` course with `capacityByCourseId` limit 1 already filled by another
  `locked` `SubjectChoice`
- **AND** a `submitted` `SubjectChoice` also selecting that course
- **WHEN** `SubjectChoiceValidator` runs
- **THEN** the `SubjectChoice` transitions to `needs-revision`
- **AND** `validationErrors` names the capacity conflict

### Requirement: An approved subject choice feeds Enrolment

When a `SubjectChoice` transitions `approved → locked`, `SubjectChoiceEnrolmentBridge` MUST create or update
an `Enrolment` (`source: "subject-choice"`) for each course in `selectedElectiveCourseIds` that the learner
is not already enrolled in.

#### Scenario: Locking a subject choice enrols the learner in the chosen electives

<!-- @e2e exclude Cross-object write bridge is backend logic verified by PHPUnit SubjectChoiceEnrolmentBridgeTest::testLockCreatesEnrolments. -->

- **GIVEN** an `approved` `SubjectChoice` selecting two elective courses the learner is not yet enrolled in
- **WHEN** it transitions to `locked`
- **THEN** two `Enrolment` objects are created with `source: "subject-choice"`, one per selected course

### Requirement: Frontend is declarative with one named subject-choice-picker exception

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `SubjectChoice`. The only
custom Vue component for subject choice MUST be `SubjectChoicePicker.vue` — an interactive elective picker
showing live rule and capacity feedback from the referenced `CurriculumPlan.electiveRules`, which a generic
manifest form cannot render. No PHP CRUD controllers.

#### Scenario: A learner picks electives with live rule feedback

<!-- @e2e tests/e2e/spec-coverage/admissions-and-subject-choice.spec.ts -->
<!-- Declarative page rendering + the one custom-view exception is the drivable DOM scenario, mirroring BookConferenceSlotsView's e2e coverage pattern; the underlying validation logic has no DOM surface and is covered by the PHPUnit tests referenced on the preceding scenarios. -->

- **GIVEN** a `CurriculumPlan` with declared `electiveRules`
- **WHEN** a learner opens `SubjectChoicePicker.vue` for that plan and selects electives
- **THEN** the picker shows live feedback against `minElectives`/`maxElectives`, mandatory combinations, and
  remaining capacity before submission
- **AND** every other subject-choice screen (list/detail) is a declarative `src/manifest.json` page

### Requirement: Room is persisted as a bookable resource

The system MUST persist `Room` as an OpenRegister object: `name`/`code`, `capacity` (integer), `kind`
(`classroom|lab|gym|auditorium|online|other`), `facilities` (array of strings), optional `buildingCode`/
`floor`, `tenant_id`. `Room` MUST NOT carry an `x-openregister-lifecycle` workflow beyond the standard active
toggle — it is a resource-metadata object, the same shape as `Material`, not a Session-like state machine.

#### Scenario: A coordinator creates a Room with capacity and facilities
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testARoomCarriesCapacityKindAndFacilities (phpunit, reads the shipped register schema) -->

- **GIVEN** a coordinator creating a bookable resource
- **WHEN** they set `name`, `capacity`, `kind`, and `facilities`
- **THEN** a `Room` object is persisted with those values and is available for a `Session` to reference

### Requirement: Session references a Room and carries substitution and import metadata

`Session` MUST gain the following additive fields, all nullable/optional so existing rows continue to
validate unchanged: `roomId` (`$ref Room`) — the canonical structured room reference, kept alongside the
existing free-text `location` (which remains the display label for an online-meeting URL or for a Session
with no `Room` row); `externalRef` (string) — an idempotency key used only by timetable import to upsert
without duplicating; `substituteTeacherId` (Nextcloud user id); `changeReasonKind` (enum:
`teacher-absence|room-unavailable|timetable-change|other`); `changeReason` (free text); `affectedLearnerIds`
/ `affectedParentIds` (materialised Nextcloud-user-id arrays, computed and persisted at the `cancel`/
`substitute-teacher` transitions, mirroring `ConferenceRound.invitedLearnerIds`). `Session.x-openregister-
lifecycle.transitions` MUST gain a `substitute-teacher` self-loop (`from: [scheduled, in-progress], to:` the
same state) alongside the existing `cancel` transition; both `cancel` and `substitute-teacher` MUST declare
`requires: SessionChangeGuard`.

#### Scenario: A Session references a real Room instead of only a free-text location
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testASessionReferencesARoomAndKeepsItsLocationField (phpunit, reads the shipped register schema) -->

- **GIVEN** a `Room` object with a declared `capacity`
- **WHEN** a coordinator sets a Session's `roomId` to that Room
- **THEN** the Session's structured room reference resolves to the Room's real capacity and facilities
- **AND** the Session's existing `location` field is left as-is (unchanged, still usable for an online URL
  or display label)

#### Scenario: An imported Session carries an externalRef without being user-visible as such

<!-- @e2e exclude Field-shape/idempotency-key invariant only; behaviour is covered by the timetabling capability's import scenarios. -->

- **GIVEN** a `Session` created via a `timetable-import` `DataExchangeJob`
- **WHEN** the Session is persisted
- **THEN** its `externalRef` is set to the source system's occurrence id
- **AND** the field is used only for import matching, never rendered as a primary user-facing value

#### Scenario: An existing Session without any new field set continues to validate

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testASessionWithoutTheLaterFieldsStillValidates (phpunit, reads the shipped register schema) -->

- **GIVEN** a pre-existing `Session` row with `roomId`, `externalRef`, `substituteTeacherId`,
  `changeReasonKind`, `changeReason`, `affectedLearnerIds`, and `affectedParentIds` all unset
- **WHEN** the row is read or re-saved unchanged
- **THEN** it validates without error — none of the new fields are required

### Requirement: Cohort declares a kind distinguishing standing care/plusklas subgroups from teaching cohorts

The `Cohort` schema MUST declare a `kind` property (enum: `teaching`, `care`, `plusklas`; default
`teaching`) so a standing, cross-period care or plusklas subgroup (finding 1.14 — ParnasSys "sublesgroep",
ESIS "instructiegroepen") can be represented without requiring a `GroupPlan`, which `GroupPlanSubgroup`
does (`groupPlanId` is required, so a `GroupPlanSubgroup` cannot outlive its plan).

`kind` MUST be additive: existing `Cohort` rows are valid without it (default `teaching` applies), and no
existing `Cohort` consumer (enrolment, attendance, rollover) is required to branch on it.

#### Scenario: A coordinator creates a standing plusklas group

<!-- @e2e exclude a single additive enum property on an already-manifest-declarative schema (Cohort);
     asserted by the register's JSON Schema shape and existing Cohort CRUD e2e coverage, not a new browser
     scenario -->

- **GIVEN** the `Cohort` schema declares `kind`
- **WHEN** a coordinator creates a `Cohort` with `kind: "plusklas"` and no `programmeId`/`courseId`
- **THEN** the cohort is created and persists across academic periods like any other `Cohort`, unlike a
  `GroupPlanSubgroup`, which requires and is scoped to one `GroupPlan`

#### Scenario: An existing Cohort without a declared kind defaults to teaching

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testACohortWithoutAKindDefaultsToTeaching (phpunit, reads the shipped register schema) -->

- **GIVEN** a `Cohort` row created before this change, with no `kind` value stored
- **WHEN** the row is read
- **THEN** `kind` resolves to its default, `"teaching"`

### Requirement: School and Location are persisted as OpenRegister records
The system MUST persist `School` (BRIN, name, pedagogical concept) and `Location` (vestigingscode, onderwijslocatiecode, address, `schoolId` reference) as OpenRegister objects, each a plain resource-metadata schema with no lifecycle. The `Location` schema's internal key/slug is `Vestiging` (`location` is already claimed by `shillinq` on the shared OpenRegister; see design.md Decision 4); this requirement uses "Location" throughout for the user-facing concept, matching the page title and menu label. — the same shape as `Room` (see "Room is persisted as a bookable resource"). No bestuur/board entity is introduced this round (decision D2); `School` is the top-level record.

#### Scenario: A school and its locations are recorded
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testALocationResolvesBackToItsSchool (phpunit, reads the shipped register schema) -->
- **GIVEN** the `School` and `Location` schemas are registered
- **WHEN** an administrator creates a `School` with a BRIN and a `Location` referencing it via `schoolId`
- **THEN** both persist as OpenRegister objects and the `Location` resolves back to its `School`

### Requirement: School declares a BRIN and a pedagogical concept
`School.brin` MUST be a pattern-validated DUO BRIN-nummer (4 characters: two digits followed by two alphanumeric characters). `School.pedagogicalConcept` MUST be one of `regular`, `montessori`, `dalton`, `jenaplan`, `freinet`, `vrijeschool`, `other`, defaulting to `regular`.

#### Scenario: A montessori school records its pedagogical concept
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testAMontessoriSchoolRecordsItsPedagogicalConcept (phpunit, reads the shipped register schema) -->
- **GIVEN** a `School` being created for a montessori primary school
- **WHEN** `pedagogicalConcept` is set to `montessori`
- **THEN** the value persists and later school-year/reporting changes can read it to select the montessori-shaped reporting profile

#### Scenario: An out-of-pattern BRIN is rejected

<!-- @e2e exclude covered by SchoolBrinPatternRegisterTest::testAnOutOfPatternBrinIsRejected (phpunit) -->
- **GIVEN** a `School` being created
- **WHEN** `brin` is submitted as a value that does not match the two-digit-plus-two-alphanumeric pattern
- **THEN** OpenRegister's schema validation rejects the write

### Requirement: Location declares vestigingscode and an independent onderwijslocatiecode
`Location.vestigingscode` MUST be a required string identifying the DUO/RIO vestiging. `Location.onderwijslocatiecode` MUST be an independent, nullable string — a vestiging MAY have more than one onderwijslocatie (`legal-po-2026-09-25.md`: "BRIN, vestigingscode, onderwijslocatie" are three distinct codes, not one).

#### Scenario: A vestiging with a separate onderwijslocatie is recorded
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testALocationKeepsBothCodesIndependently (phpunit, reads the shipped register schema) -->
- **GIVEN** a `Location` with `vestigingscode` "02VG00"
- **WHEN** `onderwijslocatiecode` is set to a different RIO onderwijslocatie code for a satellite building
- **THEN** both codes persist independently on the same `Location` object

#### Scenario: A location without a separate onderwijslocatie is unaffected

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `Location` with no `onderwijslocatiecode` set
- **WHEN** it is read
- **THEN** `onderwijslocatiecode` resolves to `null` and the location is otherwise complete with just its `vestigingscode`

### Requirement: Cohort names the one Location it runs at
`Cohort.locationId` MUST be an additive, nullable `$ref Location` field. This is the enforcement point for the DUO rule that a groep belongs to exactly one location (`legal-po-2026-09-25.md`: "one groep per location"): a `Cohort` object has at most one `locationId`, never an array.

#### Scenario: A groep is assigned to its location
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testACohortNamesExactlyOneLocation (phpunit, reads the shipped register schema) -->
- **GIVEN** a `Cohort` representing a PO groep
- **WHEN** `locationId` is set to a `Location` object's UUID
- **THEN** the cohort resolves to exactly that one location, never more than one

#### Scenario: A pre-existing Cohort without a location is unaffected

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testACohortWithoutALocationOrNotesResolvesThemToNull (phpunit, reads the shipped register schema) -->

- **GIVEN** a pre-existing `Cohort` row with no `locationId` set
- **WHEN** it is read
- **THEN** `locationId` resolves to `null` and the cohort's existing `programmeId`/`courseId`/`teacherIds`/`learnerIds` fields and lifecycle are unchanged

### Requirement: Frontend is declarative for School and Location
`School` and `Location` MUST render as manifest-declared index+detail page pairs under "Leerlingen, Scholen" in the menu (declared in `src/manifest.d/people.json`), matching the Enrolment/Credential convention: a data widget, a related widget, and an audit-history sidebar tab. No custom Vue view and no PHP CRUD controller.

#### Scenario: A coordinator opens a School's detail page
<!-- @e2e exclude covered by tests/unit-js/schoolAndGroupPages.test.mjs 'A coordinator opens a School's detail page' (node unit test, npm run test:js-unit) -->
- **GIVEN** the School/Location pages are configured
- **WHEN** a coordinator goes to "Leerlingen, Scholen" and opens a School
- **THEN** the detail page renders from the manifest (data + related widgets, audit tab), with no bespoke Vue component

### Requirement: Cohort carries free-text notes
`Cohort` MUST declare `notes` (nullable string) additively.

#### Scenario: A coordinator adds a note to a group
<!-- @e2e exclude covered by SchoolStructureRegisterScenariosTest::testACohortCarriesAFreeTextNote (phpunit, reads the shipped register schema) -->
- **GIVEN** a `Cohort`
- **WHEN** `notes` is set to a free-text observation
- **THEN** the value persists on the `Cohort` object

#### Scenario: A pre-existing Cohort without notes is unaffected

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testACohortWithoutALocationOrNotesResolvesThemToNull (phpunit, reads the shipped register schema) -->

- **GIVEN** a pre-existing `Cohort` row with no `notes` set
- **WHEN** it is read
- **THEN** `notes` resolves to `null`

### Requirement: CohortDetail surfaces notes and a today-scoped session view
`CohortDetail` MUST render a widget showing `Cohort.notes`, and a widget listing this cohort's `Session`s filtered to the current day using the manifest's `@today` filter-token grammar.

#### Scenario: A coordinator reads and edits the group's notes from the group page
<!-- @e2e exclude covered by tests/unit-js/schoolAndGroupPages.test.mjs 'A coordinator reads the group's notes on the group page' (node unit test, npm run test:js-unit) -->
- **GIVEN** `CohortDetail` for a cohort with `notes` set
- **WHEN** the page renders
- **THEN** the notes widget shows the current value

#### Scenario: A coordinator sees only today's sessions for this cohort
<!-- @e2e exclude covered by tests/unit-js/schoolAndGroupPages.test.mjs 'A coordinator sees only today's sessions for this cohort' (node unit test, npm run test:js-unit) -->
- **GIVEN** `CohortDetail` for a cohort with sessions on multiple days
- **WHEN** the page renders
- **THEN** the today's-sessions widget lists only sessions whose `startsAt` falls within the current day

### Requirement: CohortDetail's header already names the cohort
`CohortDetail`'s header MUST show the cohort's own `name`, not the static page-type label. This is satisfied by the current `@conduction/nextcloud-vue` `CnDetailPage` component's `objectDisplayName`/`displayTitle` resolution (which prefers `obj.name` over the `title` prop) consuming `Cohort.name` (already a required property); no manifest change is needed.

#### Scenario: A coordinator opens a cohort and sees its name in the header
<!-- @e2e exclude covered by tests/unit-js/cohortDetailHeader.test.mjs 'CohortDetail leaves the header to the cohort name' and 'every cohort has a name for the header to show' (node unit test, npm run test:js-unit); the name itself is drawn by @conduction/nextcloud-vue CnDetailPage, which prefers obj.name when the page sets no titleTemplate, titleField or header -->
- **GIVEN** `CohortDetail` for a cohort named "3HV-B"
- **WHEN** the page renders and the object has loaded
- **THEN** the header reads "3HV-B", not the literal string "Cohort"

### Requirement: A class x subject teacher join exists distinct from Cohort.teacherIds
The system MUST persist `SubjectTeacherAssignment` (`cohortId`, `courseId`, `teacherId`) as an OpenRegister object, distinct from `Cohort.teacherIds`. `Cohort.teacherIds` names who teaches the cohort generally; `SubjectTeacherAssignment` names who teaches a specific subject (`Course`) within that cohort.

#### Scenario: A VO class has a different teacher per subject
<!-- @e2e exclude covered by SchoolStructureStaffScenariosTest::testAnAssignmentNamesACohortACourseAndATeacher (phpunit, reads the shipped register schema) -->
- **GIVEN** a `Cohort` (a VO class) with two `Course`s, wiskunde and Engels
- **WHEN** two `SubjectTeacherAssignment` objects are created, each naming the same `cohortId` but a different `courseId` and `teacherId`
- **THEN** both persist independently, and neither depends on or duplicates `Cohort.teacherIds`

### Requirement: Cohort declares a duo-partner role and working days per teacher
`Cohort` MUST declare `teacherAssignments` additively: an array of `{ teacherId, role, days }`, where `role` is `primary` or `duo-partner` and `days` is an array of weekday values. `Cohort.teacherIds` MUST remain unchanged.

#### Scenario: A PO groep has a main teacher and a duo-partner on named days
<!-- @e2e exclude covered by SubjectAndTeacherAssignmentRegisterTest::testCohortTeacherAssignmentsIsAdditiveWithDuoPartnerRole and ::testSeedFixturesExerciseDuoPartnerSplitAndSubjectAssignments (phpunit) -->
- **GIVEN** a `Cohort` (a PO groep)
- **WHEN** `teacherAssignments` is set with one entry `role: primary` covering Monday-Wednesday and one entry `role: duo-partner` covering Thursday-Friday
- **THEN** both entries persist, and `Cohort.teacherIds` (if also set) is unaffected

#### Scenario: A pre-existing Cohort without teacherAssignments is unaffected

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testACohortWithoutTeacherAssignmentsResolvesToAnEmptyList (phpunit, reads the shipped register schema) -->

- **GIVEN** a pre-existing `Cohort` row with no `teacherAssignments` set
- **WHEN** it is read
- **THEN** `teacherAssignments` resolves to an empty array and `teacherIds` is unchanged

### Requirement: Staff is persisted as an OpenRegister record with roles, qualifications and working days
The system MUST persist `Staff` (`ncUserId`, `roles`, `qualifications`, `workingDays`) as an OpenRegister object, a plain resource-metadata schema with no lifecycle (same shape as `Room`).

#### Scenario: A staff member's roles, qualifications and working days are recorded
<!-- @e2e exclude covered by StaffRecordRegisterTest::testAStaffMembersRolesQualificationsAndWorkingDaysAreRecorded and SubjectAndTeacherAssignmentRegisterTest::testStaffIsAPlainResourceMetadataSchema (phpunit) -->
- **GIVEN** the `Staff` schema is registered
- **WHEN** a `Staff` object is created with `roles: ["teacher", "mentor"]`, one or more `qualifications`, and `workingDays`
- **THEN** all three persist on the `Staff` object

### Requirement: Frontend is declarative for Staff and SubjectTeacherAssignment
`Staff` and `SubjectTeacherAssignment` MUST render as manifest-declared index+detail page pairs (`Staff` under People in `src/manifest.d/people.json`; `SubjectTeacherAssignment` alongside Cohort in `src/manifest.d/learning.json`), and `CohortDetail` MUST surface an object-list widget of its `SubjectTeacherAssignment`s filtered by `cohortId`. No custom Vue view and no PHP CRUD controller.

#### Scenario: A coordinator sees which teacher covers which subject from the group page
<!-- @e2e exclude covered by tests/unit-js/subjectTeacherRoster.test.mjs 'Staff and SubjectTeacherAssignment are declarative index and detail pairs' and 'the group page lists its subject teachers, each linking to its own detail page' (node unit test, npm run test:js-unit); the object-list widget that draws the rows is the shared library widget -->
- **GIVEN** `CohortDetail` for a VO class with two `SubjectTeacherAssignment`s
- **WHEN** the page renders
- **THEN** the subject-teacher roster widget lists both assignments, each linking to its own detail page

### Requirement: Staff roles name the counsellor and exam functions a school staffs
`Staff.roles` MUST accept, in addition to `teacher`, `mentor`, `coordinator`, `teaching-assistant`, `support-staff`, `administrator` and `other`, the values `career-counsellor` (decaan, loopbaanbegeleider), `study-adviser` (studieadviseur), `remedial-teacher`, `care-coordinator` (intern begeleider, zorgcoördinator), `exam-secretary` (examensecretaris), `placement-coordinator` (stagecoördinator) and `confidential-counsellor` (vertrouwenspersoon). The seven original values MUST keep their position at the start of the enum, so no stored value changes meaning.

#### Scenario: A school records its exam secretary and its decaan
<!-- @e2e exclude covered by SchoolStructureStaffScenariosTest::testAStaffMemberCanHoldSeveralCounsellorAndExamRoles (phpunit, reads the shipped register schema) -->
- **GIVEN** the `Staff` schema is registered
- **WHEN** a `Staff` object is created with `roles: ["teacher", "career-counsellor", "exam-secretary"]`
- **THEN** the object validates and all three tags persist

#### Scenario: An existing Staff row stays valid

<!-- @e2e exclude covered by SchoolStructureAdditiveFieldsRegisterTest::testAStaffRowWithTheOriginalRolesStaysValid (phpunit, reads the shipped register schema) -->

- **GIVEN** a `Staff` row stored before this change with `roles: ["teacher", "mentor"]`
- **WHEN** it is read and saved again
- **THEN** it validates unchanged

### Requirement: Every Staff role has a readable, translated label
`Staff.roles.items` MUST declare an `x-enum-labels` map with an English label for every enum value, and every label MUST have a key in `l10n/en.json` and a Dutch value in `l10n/nl.json`.

#### Scenario: The roles picker shows labels, not codes
<!-- @e2e exclude covered by SchoolStructureStaffScenariosTest::testEveryStaffRoleHasALabelInBothCatalogues and ::testTheDutchCatalogueLabelsTheCounsellorAndExamRoles (phpunit, reads the shipped register schema and the l10n catalogues) -->
- **GIVEN** a Dutch-language user opens the `Staff` form
- **WHEN** the roles field renders its options
- **THEN** it shows "Examensecretaris" for `exam-secretary` and "Vertrouwenspersoon" for `confidential-counsellor`

### Requirement: A Staff role tag grants no access
A `Staff.roles` value MUST be descriptive metadata only. No schema `authorization` block and no manifest `visibleIf` MAY name a `Staff.roles` value that is not also a declared security group or a `DashboardRoleService` role, and the `roles` property description MUST state that a tag grants no access.

#### Scenario: Tagging someone confidential counsellor does not open confidential notes
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testTaggingSomeoneConfidentialCounsellorDoesNotOpenConfidentialNotes (phpunit) -->
- **GIVEN** a `Staff` object tagged `confidential-counsellor` whose Nextcloud user is in no confidential group
- **WHEN** that user reads a schema whose `authorization.read` is limited to a confidential group
- **THEN** the tag has no effect on the result; only group membership decides

### Requirement: Cohort activation provisions and maintains a real Nextcloud group

When a Cohort transitions `planned` → `active`, the system SHALL provision a
real Nextcloud group (`OCP\IGroupManager::createGroup()`), add every resolvable
user in `teacherIds` and `learnerIds` as a member, and write the provisioned
group's id back onto `Cohort.ncGroupId`. Provisioning SHALL be idempotent: a
Cohort whose `ncGroupId` is already set SHALL NOT be provisioned again. After
activation, an `Enrolment` transitioning `activate` or `withdraw` SHALL add or
remove that Enrolment's learner from its Cohort's Nextcloud group, when that
Cohort has already been provisioned (`ncGroupId` set); when the Cohort has not
yet been provisioned, the sync SHALL no-op rather than error. A user id that
does not resolve to a real Nextcloud user SHALL be skipped, never block the
provisioning or the sync.

#### Scenario: Activating a Cohort provisions its Nextcloud group

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testActivatingCohortProvisionsGroupAndAddsMembers (phpunit) -->

- **GIVEN** a `Cohort` with `teacherIds: ["teacher-1"]`, `learnerIds: ["learner-1", "learner-2"]`, and `ncGroupId: null`
- **WHEN** the Cohort's `activate` transition runs
- **THEN** a Nextcloud group is created, `teacher-1`, `learner-1`, and `learner-2` are added as members, and the Cohort's `ncGroupId` is saved as the provisioned group's id

#### Scenario: Activating an already-provisioned Cohort does not provision a second group

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testAlreadyProvisionedCohortIsNotReProvisioned (phpunit) -->

- **GIVEN** a `Cohort` whose `ncGroupId` is already set
- **WHEN** an `activate`-shaped event is handled for that Cohort again
- **THEN** no new group is created and no group-membership call is made

#### Scenario: Enrolling a learner into an active Cohort adds them to its group

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testActivatingEnrolmentAddsLearnerToProvisionedGroup (phpunit) -->

- **GIVEN** a `Cohort` with a provisioned `ncGroupId`
- **WHEN** an `Enrolment` referencing that Cohort transitions `activate`
- **THEN** the Enrolment's `learnerId` is added as a member of the Cohort's Nextcloud group

#### Scenario: Withdrawing an enrolment removes the learner from the group

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testWithdrawingEnrolmentRemovesLearnerFromGroup (phpunit) -->

- **GIVEN** a `Cohort` with a provisioned `ncGroupId` and a learner currently a member of it via an active `Enrolment`
- **WHEN** that `Enrolment` transitions `withdraw`
- **THEN** the learner is removed as a member of the Cohort's Nextcloud group

#### Scenario: An Enrolment change on a not-yet-provisioned Cohort is a no-op, not an error

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testEnrolmentChangeOnUnprovisionedCohortIsNoOp (phpunit) -->

- **GIVEN** a `Cohort` whose `ncGroupId` is still null
- **WHEN** an `Enrolment` referencing that Cohort transitions `activate` or `withdraw`
- **THEN** no group-membership call is made and no exception is raised

#### Scenario: An unresolvable user id is skipped, not fatal

<!-- @e2e exclude covered by CohortGroupProvisioningHandlerTest::testUnresolvableUserIdIsSkippedNotFatal (phpunit) -->

- **GIVEN** a `Cohort` with a `teacherIds` or `learnerIds` entry that does not resolve to a real Nextcloud user
- **WHEN** the Cohort's `activate` transition runs
- **THEN** the unresolvable id is skipped and every other resolvable id is still added as a group member

### Requirement: A programme has an hour plan over its whole length

Learniq MUST let a user in `instructors`, `team-leads` or `compliance-officers` keep, per programme and intake year, an hour plan that states for every course, year of the programme and period the contact hours and other hours a group must receive, and a norm per year. The plan MUST show its totals per year and MUST mark every year whose contact hours fall below that year's norm. A programme MUST have at most one active plan per intake year.

#### Scenario: A coordinator plans three years of a programme

<!-- @e2e exclude pure grid and totals logic; covered by tests/unit-js/hourPlan.test.mjs ('a coordinator fills six courses over three years and sees each year next to its norm'). -->

- **GIVEN** the programme "Medewerker marketing en communicatie" of three years with six courses
- **WHEN** a coordinator opens the programme, creates an hour plan for intake 2026-2027 and fills the hours per course, year and period
- **THEN** the plan shows the contact hours of year one, two and three next to each year's norm of 700 hours

#### Scenario: A year below its norm is marked

<!-- @e2e exclude pure totals logic; covered by tests/unit-js/hourPlan.test.mjs ('a year below its norm is marked with the hours it is short'). -->

- **GIVEN** an hour plan whose year two holds 640 contact hours and a norm of 700
- **WHEN** the coordinator opens the plan
- **THEN** year two is marked as 60 hours short of its norm

#### Scenario: A second active plan for the same intake is refused

<!-- @e2e exclude Lifecycle guard; covered by HourPlanActivationGuardTest. -->

- **GIVEN** an active hour plan for the programme and intake 2026-2027
- **WHEN** a coordinator activates a second plan for the same programme and intake
- **THEN** the activation is refused with a reason naming the active plan

### Requirement: A cohort knows which year of its programme it is in

`Cohort` MUST declare `programmeYear`. Moving a cohort up at the school year rollover MUST raise it by one.

#### Scenario: The rollover moves a group into its second year

<!-- @e2e exclude Rollover step over stored cohorts; covered by the rollover unit test. -->

- **GIVEN** cohort "MV1A" with `programmeYear` 1 in 2025-2026
- **WHEN** the school year rollover moves it up to 2026-2027
- **THEN** the new cohort has `programmeYear` 2

### Requirement: Learniq lists the teaching activities a school year needs

For a school year, learniq MUST list per cohort the hour plan lines that apply to it: the plan of the cohort's programme for the intake year the cohort started in, filtered on the cohort's programme year, with the teachers assigned to that cohort and course. The list MUST be derived on every read and MUST be available as a page with a CSV export, at `GET /api/hour-plans/activities` for staff, and through an in-process query event for another fleet app. Learniq MUST NOT place any activity in a week, a day or a room.

#### Scenario: A timetabler exports next year's activities
<!-- @e2e exclude covered by HourPlanActivityServiceTest::testActivitiesOfASchoolYear (phpunit) and tests/unit-js/hourPlan.test.mjs 'the activities CSV quotes what needs quoting' (node unit test, npm run test:js-unit) -->

- **GIVEN** cohort "MV2A" in its second year and an active hour plan for its intake
- **WHEN** a timetabler opens "Teaching activities", picks "This school year" (the endpoint reads `academicYear=current`; no year means the next school year, a year like 2026-2027 names one) and exports
- **THEN** the file holds a row per course of year two for MV2A with its period, contact hours and teacher

#### Scenario: A learner cannot read the activity list

<!-- @e2e exclude Access rule on an endpoint; covered by HourPlanControllerTest::testLearnerIsRefused. -->

- **GIVEN** a user who is in no staff group
- **WHEN** they request `GET /api/hour-plans/activities?academicYear=2026-2027`
- **THEN** the request is refused

### Requirement: A planner sees how well rooms are used

For a chosen period, learniq MUST report per room the hours in use (the duration of lessons in that room that were not cancelled, within opening hours), the hours the building is open (opening hours per weekday on teaching days, holidays left out), the occupancy rate, and the average fill of the room (group size against capacity), with a weekday by hour grid of the share of rooms in use. The report MUST be filterable by room kind and building, reachable from the Reports page, exportable as CSV, and readable by `instructors`, `team-leads` and `compliance-officers` only.

#### Scenario: A deputy head checks the gyms

<!-- @e2e exclude covered by RoomUtilisationServiceTest::testOpenHoursAndHoursInUse (phpunit) -->

- **GIVEN** two gyms used 32 and 33 of 35 open hours in a week, and three labs used 12 hours each
- **WHEN** the deputy head opens Reports, "Room use", picks that week and filters on gyms and labs
- **THEN** the gyms show above 90 percent occupancy and the labs about 34 percent
- **AND** the grid shows the hours in which every gym is taken

### Requirement: Lessons without a room are counted, not hidden

The report MUST state how many lessons in the period have no room and MUST link to them, so that missing data does not read as an empty room.

#### Scenario: Unassigned lessons are named

<!-- @e2e exclude covered by RoomUtilisationServiceTest::testLessonsWithoutARoomAreCounted (phpunit) -->

- **GIVEN** 14 lessons in the week with only a free-text location
- **WHEN** the report runs for that week
- **THEN** it says 14 lessons have no room and links to their list

### Requirement: Staff read the School schema through its own authorization

The `School` schema MUST declare its own `authorization` block granting `read` to the staff groups (`instructors`, `hr`, `compliance-officers`, `team-leads`, `coordinators`, `administration-managers`), so a signed-in staff member reads the school regardless of how OpenRegister applies multitenancy to a register-level role. `create` and `update` MUST stay with `instructors`, `hr`, `compliance-officers` and `team-leads`, and no group but administrators MAY delete.

#### Scenario: A teacher reads the school
- GIVEN a teacher in `instructors`
- WHEN they list `learniq/school`
- THEN the school is returned
- @e2e exclude declarative register shape pinned by `SchoolStaffReadRegisterTest`; live-checked on the primary-school instance

### Requirement: A pupil reads by name
The learner profile schema MUST declare `configuration.objectNameField` as `{{ givenName }} {{ familyName }}`, so OpenRegister names every saved profile after the pupil. A repair step MUST save every stored profile whose `@self.name` is not that name yet, without a session, and MUST save nothing on a second run. A teacher list that shows the pupil of a row MUST show the row's learner profile resolved to its name, never the Nextcloud user id, and every code such a list shows MUST have a label with a Dutch entry.

#### Scenario: A teacher reads the bookings to answer
@e2e exclude Manifest and register content; the list is nextcloud-vue's object list with the fkResolve cell. Pinned by tests/unit-js/pupilsReadByName.test.mjs; the live check on the primary-school instance is in the PR.
- **GIVEN** Vera Hulstkamp's guardian booked a conversation in a round
- **WHEN** her teacher opens the round and reads "Bookings to answer"
- **THEN** the row names the pupil "Vera Hulstkamp"
- **AND** not `po-leerling-147`

#### Scenario: A profile stored before the name existed gets it on upgrade
@e2e exclude Repair step. Pinned by tests/Unit/Repair/BackfillLearnerProfileNamesTest.php.
- **GIVEN** a learner profile stored while the schema had no display name, so it reads by its uuid
- **WHEN** the app is upgraded and BackfillLearnerProfileNames runs
- **THEN** the profile reads "Vera Hulstkamp"
- **AND** a second run saves nothing

#### Scenario: A teacher reads the absence reports
<!-- @e2e exclude covered by tests/unit-js/pupilsReadByName.test.mjs 'ExcuseRequests shows the pupil by name, not by user id' and 'every code a teacher list shows reads as a word, in Dutch too' (node unit test, npm run test:js-unit) -->
- **GIVEN** a guardian reported Vera ill
- **WHEN** her teacher opens the absence reports in Dutch
- **THEN** the row shows "Vera Hulstkamp", the dates, "Ziekte" and "Ingediend"

### Requirement: Every staff list reads a pupil by name
A staff list that shows the pupil of a row MUST show the pupil's learner profile by name. It MUST resolve the profile through the row's `learnerRef` when the row carries one, and otherwise by the row's Nextcloud user id (`ncUserId` on the learner profile). It MUST NOT show the Nextcloud user id of a pupil that has a profile, and MUST NOT show an empty cell for a pupil that has none: that pupil keeps the user id. Each profile MUST be fetched at most once per page load.

#### Scenario: A teacher reads a group's enrolments
<!-- @e2e exclude covered by tests/unit-js/listsReadPupilNames.test.mjs 'no staff list shows a bare learner id' and 'the resolver names a pupil through learnerRef' (node unit test, npm run test:js-unit) -->
- **GIVEN** Vera Hulstkamp (po-leerling-147) is enrolled in Groep 7
- **WHEN** her teacher opens Groep 7 and reads the enrolments
- **THEN** the row names the pupil "Vera Hulstkamp"
- **AND** not `po-leerling-147`

#### Scenario: A list over a schema without learnerRef reads the name
<!-- @e2e exclude covered by tests/unit-js/listsReadPupilNames.test.mjs 'the resolver names a pupil by user id when the row has no learnerRef' (node unit test, npm run test:js-unit) -->
- **GIVEN** an attendance signal for po-leerling-139, a schema that stores only the user id
- **WHEN** a coordinator opens the attendance threshold's signals
- **THEN** the row names the pupil whose profile has `ncUserId` po-leerling-139

#### Scenario: An enrolment made without learnerRef still reads the name
@e2e exclude Pure module. Pinned by tests/unit-js/listsReadPupilNames.test.mjs.
- **GIVEN** an enrolment created through the form, which stores `learnerId` but no `learnerRef`
- **WHEN** the teacher reads the course's enrolments
- **THEN** the row names the pupil, looked up by user id

#### Scenario: A pupil without a profile keeps the user id

<!-- @e2e exclude covered by tests/unit-js/listsReadPupilNames.test.mjs 'a pupil without a profile keeps the user id' (node unit test, npm run test:js-unit) -->

- **GIVEN** a grade for a user id no learner profile carries
- **WHEN** the teacher reads the grades
- **THEN** the cell shows the user id, not an empty cell

### Requirement: An index page on a schema with a pupil user id declares its columns
An index page whose schema holds a pupil's Nextcloud user id (`learnerId`, `learnerIds`, `affectedLearnerIds`, `checkedLearnerId`) MUST declare its columns, and MUST show that field through the `learnerName` cell. It MUST NOT show `learnerUserId` or `accusedLearnerUserId`. Where the schema stores the learner profile uuid in `learnerId` or `accusedLearnerId`, the column MUST resolve it to the profile's name. An index page MUST NOT show the tenant id.

#### Scenario: A coordinator reads the attendance flags
@e2e exclude covered by tests/unit-js/remainingListsReadPupilNames.test.mjs 'the three reported lists lead with the pupil and read as a teacher reads them' (node --test: the first column of AttendanceFlags is learnerId through the learnerName cell, and every uuid column such as the group reads by name through fkResolve) and 'every heading these lists add has a Dutch entry' (the heading reads Leerling in Dutch).
- **GIVEN** an attendance flag for po-leerling-139
- **WHEN** a coordinator opens the attendance flags
- **THEN** the first column is headed "Leerling" and names the pupil
- **AND** the list shows no `po-leerling-139`, no tenant id and the group by name

#### Scenario: The exam accommodations and the BSA flags
@e2e exclude covered by tests/unit-js/remainingListsReadPupilNames.test.mjs 'the three reported lists lead with the pupil and read as a teacher reads them' (node --test: ExamAccommodations and BsaProgressFlags lead with the pupil through the learnerName cell, and their assessment and programme columns read by name through fkResolve).
- **GIVEN** an exam accommodation and a BSA flag, each for a pupil with a learner profile
- **WHEN** a coordinator opens either list
- **THEN** the first column names the pupil
- **AND** the assessment and the programme read by name

#### Scenario: A list that only gains the name keeps its columns

<!-- @e2e exclude covered by tests/unit-js/remainingListsReadPupilNames.test.mjs 'a list that only gained the pupil name kept its other columns' (node unit test, npm run test:js-unit) -->

- **GIVEN** the dossier notes index page, which showed every property of its schema
- **WHEN** a mentor opens it
- **THEN** the pupil reads by name
- **AND** every other column it showed is still there, except the tenant id

#### Scenario: A new index page without columns fails the build
@e2e exclude Guard test. Pinned by tests/unit-js/remainingListsReadPupilNames.test.mjs ("an index page on a schema with a pupil user id declares its columns").
- **GIVEN** a new index page on a schema with `learnerId` and no `columns`
- **WHEN** the unit tests run
- **THEN** they fail and name the page

### Requirement: The school year starts on the day the school sets

The school year SHALL start on the day in the app setting `school_year_start` (`MM-DD`), and on 1 August when the
setting is missing or not a valid day. A date SHALL fall in the school year that started on the last such day on or
before it; the year is written `YYYY-YYYY` after the calendar years it spans, and ends the day before the next start.

#### Scenario: A school that starts in September

<!-- @e2e exclude covered by SchoolYearTest::testASchoolThatStartsInSeptember (phpunit) -->

- **GIVEN** `school_year_start` is `09-01`
- **WHEN** the contact hours of 20 August 2027 are counted
- **THEN** that day falls in school year 2026-2027, which runs from 1 September 2026 to 31 August 2027

#### Scenario: No setting

<!-- @e2e exclude covered by SchoolYearTest::testWithoutASettingTheYearStartsOnTheFirstOfAugust, SchoolYearTest::testAStandbySlotGetsTheSchoolYearAndTheTenant (phpunit) -->

- **GIVEN** no `school_year_start`
- **WHEN** a standby slot is planned on 21 October 2026 without validity dates
- **THEN** it is valid from 1 August 2026 to 31 July 2027

### Requirement: A new cohort gets its own Talk room automatically

When a Cohort becomes active and has no Talk conversation linked, Learniq MUST create a Talk conversation named after the cohort and link it to the Cohort through OpenRegister's Talk link. The cohort's active members MUST be its participants, as the membership sync already does for a linked room. A cohort that already has a linked conversation MUST NOT get a second one. When Talk is not available, nothing MUST be created and the coordinator can link a room by hand later.

#### Scenario: A coordinator activates a new cohort

<!-- @e2e exclude covered by CohortTalkRoomProvisionerTest::testANewActiveCohortGetsOneLinkedRoomWithItsLearners (phpunit) -->
- **GIVEN** a Cohort "Verpleegkunde 2027" with no Talk conversation linked and Talk enabled
- **WHEN** the cohort becomes active
- **THEN** a Talk conversation named "Verpleegkunde 2027" exists and is linked to the cohort
- **AND** the Cohort detail page shows it as the cohort's class space

#### Scenario: A cohort that already has a room

<!-- @e2e exclude covered by CohortTalkRoomProvisionerTest::testACohortWithARoomGetsNoSecondOne (phpunit) -->

- **GIVEN** an active Cohort with a linked Talk conversation
- **WHEN** the cohort is saved again
- **THEN** no new conversation is created

#### Scenario: Talk is not available

<!-- @e2e exclude covered by CohortTalkRoomProvisionerTest::testTalkOffCreatesNothing (phpunit) -->
- **GIVEN** Talk is not installed or not enabled
- **WHEN** a cohort becomes active
- **THEN** no conversation is created and the cohort saves normally

### Requirement: A lesson is scheduled with a time, a room and a teacher

A `Session` MUST carry its group, course, start and end time and a room. The group's teachers teach it, and a substitute teacher MAY be set through the `substitute-teacher` transition. A scheduled lesson MUST appear in the timetables of its group, its teachers and its room.

#### Scenario: A planner schedules a lesson
<!-- @e2e exclude covered by ScheduledLessonProjectionTest::testALessonShowsWithItsGroupRoomAndScheduledState (phpunit) and tests/unit-js/sessionStartsScheduled.test.mjs 'a new lesson starts scheduled' (node unit test, npm run test:js-unit) -->

- **GIVEN** the group 3HV-B with teacher j.devries and the room A1.12
- **WHEN** a planner schedules a lesson for 3HV-B on Tuesday 10:15 to 11:05 in A1.12
- **THEN** the lesson is `scheduled` and shows in the timetables of 3HV-B, j.devries and A1.12

### Requirement: A learner picks and submits their electives from the picker

In the subject choice picker, a learner MUST be able to pick a curriculum plan, an academic year and their electives, and submit them. Submitting MUST save the `SubjectChoice` and run its `submit` transition in the learner's own name, after which the choice is checked against the plan's elective rules.

#### Scenario: A learner submits a valid choice
<!-- @e2e exclude covered by tests/unit-js/subjectChoicePickerSubmit.test.mjs 'Scenario "A learner submits a valid choice"' (node unit test, npm run test:js-unit) and SubjectChoiceValidatorTest::testValidChoiceMovesToValidated (phpunit) -->

- **GIVEN** learner Sem and a curriculum plan that asks for exactly two electives
- **WHEN** Sem picks the plan, the year and two electives and chooses "Submit subject choice"
- **THEN** a `SubjectChoice` for Sem is submitted and then moves to `validated`
- **AND** the picker says the choice was submitted for review

#### Scenario: A learner submits too few electives

<!-- @e2e exclude covered by SubjectChoiceValidatorTest::testTooFewElectivesNameTheMinimum (phpunit) -->

- **GIVEN** the same plan
- **WHEN** Sem submits a choice with one elective
- **THEN** the choice moves to `needs-revision` with an error naming the minimum

### Requirement: A minor's own subject choice waits for a guardian's consent

When a learner under 18 submits their own subject choice, the system MUST hold it until a linked guardian gives consent. The choice MUST NOT be validated or approved before that consent is recorded, with the guardian named in `guardianConsentBy`.

#### Scenario: A 15-year-old submits their own choice

<!-- @e2e exclude covered by SubjectChoiceGuardianConsentTest::testAFifteenYearOldsOwnChoiceWaitsForConsent (phpunit) -->

- **GIVEN** learner Noor, aged 15, with a linked guardian
- **WHEN** Noor submits her subject choice
- **THEN** the choice waits for consent and is not validated yet

#### Scenario: The guardian consents

<!-- @e2e exclude covered by SubjectChoiceGuardianConsentTest::testTheLinkedGuardiansConsentLetsTheChoiceBeChecked (phpunit) -->

- **GIVEN** Noor's choice waiting for consent
- **WHEN** her linked guardian gives consent
- **THEN** `guardianConsentGiven` is true with the guardian as `guardianConsentBy`
- **AND** the choice is checked against the plan's elective rules

## Standards

Schema.org `EducationalOccupationalProgram`, `Course`, `CourseInstance`, `Syllabus`; NL LOM / VDEX for Material tags; ECTS / Bologna for HE workload; NL VO PTA convention as a `CurriculumPlan` profile; OOAPI 5.0 for HE catalog publication (deferred to a follow-up — out of scope here).

## Data Model

All in OpenRegister. New schemas: `Programme`, `CurriculumPlan`, `Cohort`, `Session`, `Material`. Modified: `Course` (recursive + curriculumPlanId + programmeIds), `Enrolment` (add optional `cohortId`). See `docs/ARCHITECTURE.md`.

## Out of Scope

- Room-booking conflict resolution and timetabling optimisation (a Session just records a location string).
- OOAPI 5.0 catalog publication endpoints (separate follow-up).
- The actual content runtime — cmi5/xAPI/SCORM execution is `course-management`'s job.
- Grading computation — that's the `grading` spec; this spec only *declares* the weighting in the CurriculumPlan.
