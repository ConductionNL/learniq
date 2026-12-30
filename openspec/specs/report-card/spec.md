# report-card Specification

## Purpose
Compose report cards per period from a group's grades and template, review them in the report meeting (rapportvergadering) and publish them to parents once finalised. A grade never reaches a parent before its own visibility date.

## Requirements

### Requirement: Persist ReportPeriod and ReportCard domain objects in OpenRegister

The system MUST persist `ReportPeriod`, `ReportCard`, and `ReportCardParentNotification` as OpenRegister
objects. `ReportPeriod` MUST carry `x-openregister-lifecycle` (`open → composed → archived`).
`ReportCard` MUST carry `x-openregister-lifecycle` (`draft → rapportvergadering-review → finalised →
published-to-parents`, with `finalised → rapportvergadering-review` available as a `reopen` transition).
`ReportCardParentNotification` MUST be `appendOnly: true` (audit per ADR-008), mirroring `GradeNotification`'s
shape exactly (`event`, `recipient`, `sourceId` `$ref: ReportCard`, `learnerId`, `learnerRef`,
`idempotencyKey`, `visibleFrom`, `tenant_id`).

#### Scenario: ReportPeriod and ReportCard persist with their declared lifecycles

<!-- @e2e exclude Pure OpenRegister schema/lifecycle registration; no scholiq DOM surface for registration itself, covered by register-JSON assertion tests mirroring the established `*RegisterTest` convention (e.g. `VerzuimReportComposerRegisterTest`). -->

- **GIVEN** the `report-card` schemas are registered in OpenRegister
- **WHEN** a `ReportPeriod` and a `ReportCard` are each created
- **THEN** each is stored as an OpenRegister object carrying its declared lifecycle state
- **AND** `ReportCardParentNotification` is `appendOnly: true`

### Requirement: ReportPeriod scopes the subjects, cohorts, and window a report card is composed from

`ReportPeriod` MUST carry `periodCode` (a string matching `GradeEntry.period`/
`CurriculumPlan.components[].period`/the key used in `FinalGrade.breakdown.periods`), `academicYear`,
`startDate`/`endDate`, `curriculumPlanIds[]` (`$ref: CurriculumPlan` — which subjects count toward this
report), and `cohortIds[]` (`$ref: Cohort` — which cohorts this period's report cards cover).

#### Scenario: A ReportPeriod scopes exactly the declared subjects and cohorts

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a coordinator creates a `ReportPeriod` naming 3 `curriculumPlanIds` and 2 `cohortIds`
- **WHEN** the period is saved
- **THEN** it persists exactly those subjects and cohorts as its composition scope

### Requirement: Lock date is enforced by a materialised calculation and guards, not an automatic transition

`ReportPeriod` MUST carry a nullable `lockDate` (date-time) and a declared `x-openregister-calculations`
boolean `isLocked` (`lockDate` is set AND has passed `@now`) — `materialise: true`, mirroring
`ConferenceRound.isBookingClosed`'s `lt`/`now` idiom. `ReportPeriod` MUST NOT declare an automatic
`open → locked` lifecycle transition driven by a `scheduled` notification trigger: per this codebase's own
verified precedent (`ConferenceRound.isBookingClosed`'s description), a `scheduled`-type
`x-openregister-notifications` trigger can only fire a notification, never a lifecycle transition. Instead,
`isLocked` MUST be read directly by `ReportPeriodComposeGuard` (gating the `compose` transition) and
`ReportPeriodLockGuard` (see `grading`'s modified requirement) via `ObjectService`, and a `lockDatePassed`
reminder notification (mirroring `ConferenceRound.bookingAutoClosed`'s shape) MUST prompt a human to act.

#### Scenario: compose is blocked before the lock date

<!-- @e2e exclude Lifecycle guard is backend logic verified by PHPUnit ReportPeriodComposeGuardTest; no scholiq DOM surface for the guard itself. -->

- **GIVEN** a `ReportPeriod` with `lockDate` in the future
- **WHEN** a coordinator/mentor attempts the `compose` transition
- **THEN** `ReportPeriodComposeGuard` blocks it because `isLocked` is `false`

#### Scenario: compose succeeds once the lock date has passed

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a `ReportPeriod` with `lockDate` in the past
- **WHEN** a coordinator/mentor attempts the `compose` transition
- **THEN** `ReportPeriodComposeGuard` allows it and the period moves to `composed`

#### Scenario: A reminder notification fires once the lock date passes, without auto-transitioning

<!-- @e2e exclude Declared scheduled-trigger notification, no lifecycle side effect and no scholiq DOM surface; verified by reasoning over the register JSON (same scope boundary as ConferenceRound.bookingAutoClosed). -->

- **GIVEN** a `ReportPeriod` in `open` whose `lockDate` has just passed
- **WHEN** the declared `scheduled` trigger evaluates
- **THEN** a `lockDatePassed` reminder notification reaches the `mentor`/`coordinator` NC groups
- **AND** the `ReportPeriod`'s `lifecycle` remains `open` — no automatic transition occurs

### Requirement: Composition is a declared-transition-triggered PHP composer, not a DataExchangeJob and not a TimedJob

`ReportPeriod`'s `compose` transition (`open → composed`, requiring `ReportPeriodComposeGuard`) MUST
trigger `ReportCardComposer`, an OR-event-driven `Listener` (ADR-031 "cross-object write bridge"
exception, mirroring `ConferenceScheduleGenerator`'s shape), NOT a PHP `TimedJob` and NOT a
`data-exchange` `DataExchangeJob`. For every learner in `cohortIds[] → Cohort.learnerIds`, it MUST
create one `ReportCard` (`draft`), stamped with `templateId` copied from the learner's `Cohort.
reportCardTemplateId` when set. **When a template is assigned**, the composer populates exactly the
sections that template's `sections[]` declares: a `grades` section from `subjectGrades[]` (one entry
per `curriculumPlanIds[]` entry, populated from `FinalGrade.breakdown.periods[periodCode]` plus
`sourceGradeEntryIds[]`, unchanged from before), an `attendance` section from `attendanceSummary`
(unchanged, gated on `attendanceIncluded`, still composed from `AttendanceRecord`s within
`[startDate, endDate]`), a `narrative` section from `mentorComment` (unchanged field, now also
addressable as a named section), and `social-emotional`/`pupil-voice`/`portfolio`/`lvs-results`
sections stored as free-form mentor-edited text placeholders when the template declares them (no
automated data source for these four exists yet). A section kind the template does not declare is
not populated. **When no template is assigned** (`Cohort.reportCardTemplateId` is unset), the
composer MUST fall back to today's fixed shape unchanged: `subjectGrades[]` + `attendanceSummary` +
`mentorComment`, with `templateId` left null — existing, un-templated periods compose identically to
before this change. A `recompose` self-loop transition on `draft` `ReportCard`s MUST allow re-running
the composer for a single learner without recreating the object.
<!-- Previous behavior: The composer always populated the fixed subjectGrades[]/attendanceSummary/
mentorComment shape with no concept of a template or section kind. -->

#### Scenario: Composing a period creates one ReportCard per cohort learner

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a locked `ReportPeriod` covering 2 cohorts totalling 30 learners and 4
  `curriculumPlanIds`
- **WHEN** `compose` runs
- **THEN** exactly 30 `draft` `ReportCard`s are created, each with up to 4 `subjectGrades[]` rows
- **AND** no `DataExchangeJob` and no PHP `TimedJob` is involved in the composition

#### Scenario: A subject with no matching period component contributes no row, not an error

<!-- @e2e exclude Composer null-handling is backend logic verified by PHPUnit ReportCardComposerTest; no scholiq DOM surface. -->

- **GIVEN** a `curriculumPlanId` in `ReportPeriod.curriculumPlanIds` whose `CurriculumPlan.
  components[]` declares no component with `period` matching `ReportPeriod.periodCode`
- **WHEN** `ReportCardComposer` runs for a learner enrolled in that subject
- **THEN** no `subjectGrades[]` row is created for that subject and composition completes without
  error for the learner's other subjects

#### Scenario: An untemplated cohort composes exactly as before this change

<!-- @e2e exclude Regression/fallback path is backend logic verified by PHPUnit ReportCardComposerTest; no new scholiq DOM surface. -->

- **GIVEN** a `Cohort` with `reportCardTemplateId` unset, in an otherwise identical setup to the
  first scenario above
- **WHEN** `compose` runs
- **THEN** each resulting `ReportCard` has `templateId: null` and carries only `subjectGrades[]`,
  `attendanceSummary`, and `mentorComment` — identical in shape to composition before this change

#### Scenario: A templated cohort composes only the sections its template declares

<!-- @e2e exclude covered by ReportCardComposerTest::testAGradesAndNarrativeTemplateWritesOnlyThoseSections, ReportCardComposerTest::testComposeWithTemplateLimitsPopulatedSections and ReportCardComposerTest::testRecomposeWithTemplateLimitsPopulatedSections (phpunit): composition is backend logic in ReportCardComposer; report-card.spec.ts does not compose a templated cohort -->

- **GIVEN** a `Cohort` with `reportCardTemplateId` set to a template declaring only `grades` and
  `narrative` sections
- **WHEN** `compose` runs for that cohort
- **THEN** each resulting `ReportCard` carries `templateId` set, `subjectGrades[]` and
  `mentorComment` populated, and no `pupil-voice`/`social-emotional`/`portfolio`/`lvs-results`
  section content is written

### Requirement: The rapportvergadering review lifecycle gates parent visibility behind a finalise step

`ReportCard` MUST support `draft → rapportvergadering-review` (`pullIntoReview`, no guard) →
`finalised` (`finalise`, requiring `ReportCardFinaliseGuard`) → `published-to-parents`
(`publishToParents`, requiring `ReportCardVisibilityGuard` — see below). `finalised` MUST support a
`reopen` transition back to `rapportvergadering-review`, restricted via `x-openregister-authorization` to
`admin`/`mentor`/`principal`, for pre-publication correction. `ReportCardFinaliseGuard` MUST require
`mentorComment` to be non-empty and `subjectGrades[]` to be non-empty before allowing `finalise`.

#### Scenario: finalise is blocked without a mentor comment

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a `ReportCard` in `rapportvergadering-review` with `mentorComment` unset
- **WHEN** a mentor attempts `finalise`
- **THEN** `ReportCardFinaliseGuard` blocks the transition

#### Scenario: A mentor reopens a finalised report card to correct it before publication

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a `ReportCard` in `finalised`, not yet `published-to-parents`
- **WHEN** a mentor triggers `reopen`
- **THEN** it returns to `rapportvergadering-review` and its `subjectGrades[]`/`mentorComment` become
  editable again

### Requirement: publishToParents MUST NOT surface a grade before its own scheduled visibility window

`ReportCard`'s `publishToParents` transition (`finalised → published-to-parents`) MUST require
`ReportCardVisibilityGuard`, which resolves every `subjectGrades[].sourceGradeEntryIds[]` entry's *current*
`GradeEntry.visibleFrom` and blocks the transition unless every one has already passed `@now`. This check
MUST be performed at the moment of publication, not trusted from compose time, so a `CurriculumPlan.
gradeVisibilityPolicy.mode: nextSchoolDay` deferral already in effect for a contributing grade is honoured
even if the `ReportCard` was composed and finalised before that grade's window opened.

#### Scenario: Publish is blocked while a contributing grade's visibility window has not opened

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a `finalised` `ReportCard` whose Biologie `subjectGrades[]` row references a `GradeEntry` with
  `visibleFrom` still in the future
- **WHEN** a mentor attempts `publishToParents`
- **THEN** `ReportCardVisibilityGuard` blocks the transition and names the subject whose grade is not yet
  visible

#### Scenario: Publish succeeds once every contributing grade's window has opened

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** a `finalised` `ReportCard` whose every `subjectGrades[].sourceGradeEntryIds[]` entry's
  `visibleFrom` has already passed
- **WHEN** a mentor attempts `publishToParents`
- **THEN** the transition succeeds and the `ReportCard` moves to `published-to-parents`

### Requirement: Publication fans out a learner + parent notification, mirroring GradeNotification's reason

`ReportCard`'s `publishToParents` transition MUST declare an `x-openregister-notifications` `transition`-type
rule (`recipients: [{kind: "field", field: "learnerId"}]`) for the learner directly. A new
`ReportCardPublishHandler` (`Listener`, mirroring `GradeRollupHandler`'s parent fan-out half) MUST, on the
same transition, create one `ReportCardParentNotification` per `LearnerProfile.parentIds` entry for the
learner — because, per `GradeRollupHandler`'s own documented reason, OR's declarative notification system
addresses a single field, not a related array.

#### Scenario: Publishing notifies the learner directly and fans out to each parent

<!-- @e2e exclude Notification fan-out is backend/lifecycle logic verified by PHPUnit ReportCardPublishHandlerTest; no scholiq DOM surface for the fan-out itself (the resulting nc-notification is a platform-level surface, not a scholiq page). -->

- **GIVEN** a `ReportCard` about to transition `finalised → published-to-parents` for a learner with 2
  linked parents
- **WHEN** the transition completes
- **THEN** the learner receives one `nc-notification` via the declared `transition` rule
- **AND** exactly 2 `ReportCardParentNotification` records are created, one per parent, each carrying its
  own `idempotencyKey`

### Requirement: docudesk PDF rendering is fail-soft, non-blocking, and its contract is explicitly proposed

`ReportCard` MUST carry nullable `docudeskRenderStatus` (`requested | rendered | failed`),
`docudeskRequestedAt`, `docudeskDocumentRef`, and `docudeskRenderError`, mirroring `Credential`'s
wallet-offer-state field shape. A `renderToPdf` (`finalised → finalised`) and `rerenderToPdf`
(`published-to-parents → published-to-parents`) self-loop transition pair MUST each `require`
`OCA\Learniq\Service\ReportCardPdfDelegationService`, which MUST always return `true` (fail-soft — a
render failure is logged and recorded in `docudeskRenderError` but MUST NOT block any `ReportCard`
lifecycle transition, mirroring `bpv-praktijkovereenkomst`'s POK precedent that the OpenRegister
object is the legally complete record regardless of a rendered document's existence). The service
posts to filinq's `POST /apps/filinq/api/v1/documents/render` (filinq `ReportRenderService`), using the same `IClientService` + `IURLGenerator` + `IAppConfig`
bearer-token seam `DataExchangeRunHandler::callOpenConnector()`/`WalletOfferDelegationService`
already establish. **The `templateSlug` sent in that payload MUST be the `ReportCardTemplate.slug`
of the `ReportCardTemplate` referenced by the `ReportCard`'s `templateId`, resolved via
`ObjectService` at render time; when `templateId` is null, `templateSlug` MUST remain the literal
`'report-card'` (today's fixed value, unchanged for un-templated report cards).**
<!-- Previous behavior: templateSlug was always the literal 'report-card' constant
(ReportCardPdfDelegationService::TEMPLATE_SLUG), regardless of any template. -->

#### Scenario: A PDF render failure does not block publication

<!-- @e2e exclude Fail-soft backend hook; no scholiq DOM surface — the renderToPdf action behaves identically to a no-op from the user's perspective regardless of docudesk reachability. Covered by ReportCardPdfDelegationServiceTest per tasks.md. -->

- **GIVEN** a `finalised` `ReportCard` and docudesk unreachable or absent
- **WHEN** `renderToPdf` is triggered
- **THEN** the transition succeeds regardless, `docudeskRenderStatus` becomes `failed`,
  `docudeskRenderError` records the failure, and `lifecycle` remains `finalised`

#### Scenario: A successful render records the docudesk document reference

<!-- @e2e exclude Backend hook success path; no scholiq DOM surface beyond the existing generic lifecycleActions button. Covered by ReportCardPdfDelegationServiceTest per tasks.md. -->

- **GIVEN** a `finalised` `ReportCard` and a reachable docudesk endpoint accepting the proposed
  contract
- **WHEN** `renderToPdf` is triggered and docudesk returns 2xx with a document reference
- **THEN** `docudeskRenderStatus` becomes `rendered`, `docudeskDocumentRef` is set, and
  `docudeskRenderError` is cleared

#### Scenario: A report card with an assigned template sends that template's slug to docudesk

<!-- @e2e exclude Backend delegation payload assertion; no scholiq DOM surface for the outbound payload itself. Covered by ReportCardPdfDelegationServiceTest per tasks.md. -->

- **GIVEN** a `finalised` `ReportCard` whose `templateId` references a `ReportCardTemplate` with
  `slug: "huisstijl-groep-6"`
- **WHEN** `renderToPdf` is triggered
- **THEN** the outbound payload's `templateSlug` is `"huisstijl-groep-6"`, not the literal
  `"report-card"`

#### Scenario: A report card with no assigned template keeps sending the default slug

<!-- @e2e exclude Backend delegation payload assertion; no scholiq DOM surface for the outbound payload itself. Covered by ReportCardPdfDelegationServiceTest per tasks.md. -->

- **GIVEN** a `finalised` `ReportCard` with `templateId: null`
- **WHEN** `renderToPdf` is triggered
- **THEN** the outbound payload's `templateSlug` is the literal `"report-card"`, unchanged from
  today

### Requirement: ReportCard is exposed to guardians via the existing parent portal-contribution audience

`OCA\Scholiq\Portal\PortalContributionProvider::parentContribution()` MUST gain a fourth read collection,
`parentReportCards`, scoped `learnerRef`/`scopeClaim: guardianRef` through the same `childJoin`
reverse/scope-value `via` join (`match: 'scopeField'`) its three existing collections
(`parentGrades`/`parentAttendance`/`parentExcuseRequests`) already use, `minTrust: substantial`, listing
only `ReportCard`s in `lifecycle: published-to-parents` (never `draft`/`rapportvergadering-review`/
`finalised`).

#### Scenario: A guardian sees only their child's published report cards

<!-- @e2e exclude Backend-only contract class rendered by portaliq, not by any Scholiq UI — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php), same scope boundary as the existing parentGrades/parentAttendance/parentExcuseRequests scenarios. -->

- **GIVEN** a guardian whose `guardianRef` matches a `LearnerProfile.guardianRefs` entry, and that learner
  has one `published-to-parents` and one `draft` `ReportCard`
- **WHEN** portaliq resolves the guardian's `parentReportCards` collection
- **THEN** only the `published-to-parents` `ReportCard` is returned

### Requirement: Frontend is declarative with two named custom views

Frontend MUST be declarative: `src/manifest.json` pages for `ReportPeriod`/`ReportCard` index+detail. A
custom `ComposeReportPeriodModal` (triggering the `compose` transition with a confirmation of scope/lock
state — no manifest page can express a bulk cross-object action) and a `RapportvergaderingReviewView`
(the cohort-wide grid used during the review meeting — genuine UI, mirroring `GradebookView`'s existing
precedent for the same "a manifest page can't render a cohort grid" reason) are the only custom Vue
components. No PHP CRUD controllers.

#### Scenario: Pages and custom views are manifest-declared

<!-- @e2e tests/e2e/spec-coverage/report-card.spec.ts -->

- **GIVEN** the report-card frontend is configured
- **WHEN** the app renders `ReportPeriod`/`ReportCard` screens
- **THEN** index/detail pages come from `src/manifest.json` and only `ComposeReportPeriodModal` and
  `RapportvergaderingReviewView` exist as custom Vue components, with no PHP CRUD controllers

### Requirement: ReportCardTemplate declares typed sections with a scale from a shared library

The system MUST persist `ReportCardTemplate` as an OpenRegister object: `name`, `tenant_id`, a
`sections[]` array (each entry: `kind` — one of `grades`, `lvs-results`, `attendance`,
`social-emotional`, `narrative`, `pupil-voice`, `portfolio` — `label`, `order`, and `scale`, where
`scale` MUST be one of the shared scale-library values `steps` (trapjes), `dots` (bolletjes),
`smileys`, `grades-1-10` (cijfers), `letters`, `cito-level`, `text`), and a `lifecycle` of
`active`/`archived` mirroring `CourseTemplateDetail`'s existing template pattern. `sections[]` MUST
declare `minItems: 1` at the schema level (JSON Schema, not a runtime guard) — a `ReportCardTemplate`
with zero sections is invalid and cannot be saved, so it can never reach a group's
`reportCardTemplateId` assignment in the first place.

#### Scenario: A template with a scale from every library value validates

<!-- @e2e exclude Pure OpenRegister schema/enum validation; no scholiq DOM surface for schema registration itself, covered by a `*RegisterTest` per the established convention (e.g. `ReportCardComposerRegisterTest`). -->

- **GIVEN** the `report-card` schemas are registered in OpenRegister
- **WHEN** a `ReportCardTemplate` is created with one section per `kind`, each given a distinct
  `scale` value from `steps`/`dots`/`smileys`/`grades-1-10`/`letters`/`cito-level`/`text`
- **THEN** it persists as a valid OpenRegister object with all seven sections and their scales
  intact

#### Scenario: A template with no sections fails schema validation on save

<!-- @e2e exclude Pure JSON Schema `minItems` validation at the OpenRegister object-write layer; no scholiq DOM surface beyond the generic manifest form's own validation-error rendering, covered by PHPUnit ReportCardTemplateRegisterTest. -->

- **GIVEN** a `ReportCardTemplate` payload with `sections: []`
- **WHEN** it is saved
- **THEN** OpenRegister rejects it for violating `sections[]`'s declared `minItems: 1`, so it can
  never be reachable from a `Cohort.reportCardTemplateId` assignment

### Requirement: A template maps an imported test kind to a report section, per group

`ReportCardTemplate` MUST carry `testKindSectionMap[]` (each entry: `testKind` — a free-text
identifier for an imported methodetoets/LVS test kind, e.g. `cito-rekenen-groep-6` — and
`sectionKind`, one of the same section `kind` enum), so that once a test result exists under a
given `testKind` for a learner, `ReportCardComposer` knows which section of the template it belongs
to. This mapping is per-template (and therefore effectively per-group, since a template is assigned
per group), matching Easyrapport's own documented behaviour ("De leerkracht bepaalt welke toets bij
welk rapportonderdeel hoort", `compare/proposed-rows.md` R-new-3) and ParnasSys's structure settings
(`parnassys/round1/documented-column.md` row 7.4). No LVS test-result data source exists yet in this
register (`lvs-import-contract`, tier B, not built) — this mapping is declared now so that change
does not require a further schema revision to slot in.

#### Scenario: A test-kind mapping is declared without a corresponding data source present

<!-- @e2e exclude Pure schema declaration; nothing to render or exercise until lvs-import-contract lands. -->

- **GIVEN** a `ReportCardTemplate` with `testKindSectionMap: [{testKind: "cito-rekenen-groep-6",
  sectionKind: "lvs-results"}]`
- **WHEN** the template is saved
- **THEN** it persists the mapping even though no `AssessmentResult`-shaped LVS record exists yet to
  resolve it

### Requirement: A ReportCardTemplate is assigned per group, per period

`Cohort` MUST gain `reportCardTemplateId` (nullable, `$ref: ReportCardTemplate`) — the template used
whenever a `ReportPeriod` covering that cohort is composed. This mirrors ParnasSys's per-leerjaar
template setting (`parnassys/round1/documented-column.md` row 7.4: "per leerjaar instellen wat de
uiterlijke kenmerken van het rapport zijn"). A cohort with no `reportCardTemplateId` set composes
using today's fixed shape (see the MODIFIED composition requirement below) — this is additive, not a
forced migration.

#### Scenario: A cohort's assigned template determines its report cards' sections

<!-- @e2e exclude covered by ReportCardComposerTest::testComposeWithTemplateLimitsPopulatedSections (phpunit) -->

- **GIVEN** a `Cohort` with `reportCardTemplateId` set to a template declaring `grades` and
  `narrative` sections only
- **WHEN** its `ReportPeriod` is composed
- **THEN** every resulting `ReportCard` carries a `templateId` matching the cohort's assigned
  template and its populated sections are limited to `grades` and `narrative`

### Requirement: ReportPeriod declares holidays and study days
`ReportPeriod` MUST declare `holidays` (array of `{ name, startDate, endDate }`, default `[]`) and `studyDays` (array of `{ date, description }`, default `[]`) additively.

#### Scenario: A school year period records its holidays and study days

<!-- @e2e exclude covered by ReportPeriodHolidaysRegisterTest::testHolidaysAndStudyDaysHaveTheirShape (phpunit) -->
- **GIVEN** a `ReportPeriod`
- **WHEN** `holidays` is set with a named date range and `studyDays` is set with individual dates
- **THEN** both persist on the `ReportPeriod` object

#### Scenario: A pre-existing ReportPeriod without holidays or study days is unaffected

<!-- @e2e exclude covered by ReportPeriodHolidaysRegisterTest::testAPeriodWithoutThemReadsAsEmpty (phpunit) -->
- **GIVEN** a pre-existing `ReportPeriod` row with neither field set
- **WHEN** it is read
- **THEN** both resolve to empty arrays and the existing `startDate`/`endDate`/`periodCode` fields are unchanged

### Requirement: A composed report card carries the learner's profile as learnerRef

When a report period is composed, each ReportCard MUST carry `learnerRef`: the UUID of the learner's LearnerProfile, found on `ncUserId`. A learner without a profile gets `learnerRef: null`, which keeps the card out of the portal.

#### Scenario: The card names the pupil's profile
<!-- @e2e exclude covered by ReportCardComposerTest::testComposeStampsTheLearnerRefFromTheProfileKeyedOnNcUserId (phpunit) -->

- **GIVEN** pupil `leerling-001` with LearnerProfile `lp-001` in a cohort of the period
- **WHEN** the period is composed
- **THEN** the pupil's card has `learnerRef: "lp-001"`

#### Scenario: A pupil without a profile stays out of the portal

<!-- @e2e exclude covered by SubmissionLearnerRefsStampTest::testALearnerWithoutAProfileStaysOutOfThePortal, GradeEntryLearnerRefStampTest::testALearnerWithoutAProfileStaysOutOfThePortal (phpunit) -->

- **GIVEN** a pupil in the cohort without a LearnerProfile
- **WHEN** the period is composed
- **THEN** the pupil's card has `learnerRef: null`

### Requirement: Report card parent notifications find the learner's profile on ncUserId

Publishing a ReportCard MUST notify every parent in the learner's `LearnerProfile.parentIds`, where the profile is found on `ncUserId`. The lookup MUST NOT depend on the publisher's own read access to LearnerProfile.

#### Scenario: Both parents are notified

<!-- @e2e exclude covered by ReportCardPublishHandlerTest::testTwoParentsYieldTwoNotificationsWithDistinctIdempotencyKeys (phpunit) -->

- **GIVEN** pupil `leerling-001` whose profile lists `ouder-001` and `ouder-002`
- **WHEN** the pupil's report card is published
- **THEN** one parent notification is written for each of them

### Requirement: A report card carries its subject grades in readable form
A ReportCard MUST carry `periodName`, the name of its ReportPeriod, and `gradeLines`, one line per `subjectGrades` entry: the subject's course name, else its curriculum plan name, then a colon and the period average with one decimal and a decimal comma ("Rekenen: 7,9"), or the name alone when the entry has no average. An entry whose subject has no name MUST be left out rather than shown as a code. The server MUST write both on every create and update and replace any value a caller sends. When the names cannot be read, an update MUST keep the stored values and a create MUST store none, and the write MUST go through.

#### Scenario: A composed report card reads as a period and one line per subject
@e2e exclude Server-side derivation; pinned by tests/Unit/Service/ReportCardGradeLinesTest.php and tests/Unit/Listener/ReportCardGradeLinesStampTest.php.
- **GIVEN** a report card for Rapport 1 with Rekenen 7.9 and Taal 8
- **WHEN** it is saved
- **THEN** `periodName` is "Rapport 1" and `gradeLines` is ["Rekenen: 7,9", "Taal: 8,0"]

#### Scenario: A recompose updates the lines and a sent value is replaced
@e2e exclude Server-side derivation; pinned by tests/Unit/Listener/ReportCardGradeLinesStampTest.php testAnUpdateFollowsTheGradesAndReplacesSentLines.
- **GIVEN** a stored report card with "Rekenen: 7,9"
- **WHEN** it is saved with Rekenen 6.4 and a made-up `gradeLines`
- **THEN** `gradeLines` is ["Rekenen: 6,4"]

#### Scenario: The example sets carry what the server derives
@e2e exclude Seed data; pinned by tests/Unit/Service/ReportCardGradeLinesTest.php testTheExampleSetsCarryWhatTheServerDerives.
- **WHEN** the po or vo example set is loaded
- **THEN** every report card already carries the `periodName` and `gradeLines` the server would derive

### Requirement: Existing report cards get their readable grades
A post-migration repair step MUST write `periodName` and `gradeLines` on every existing ReportCard whose stored values differ from the derived ones, without a session, without changing any other field or the lifecycle, and MUST save nothing on a second run.

#### Scenario: A report card composed before the stamp gets its lines on upgrade
@e2e exclude Repair step; pinned by tests/Unit/Repair/BackfillReportCardGradeLinesTest.php.
- **GIVEN** a published report card without `gradeLines`
- **WHEN** learniq is upgraded
- **THEN** the card carries its period name and grade lines and is still published to parents
- **AND** a second run saves nothing

### Requirement: Publishing a report card renders its PDF

After `publishToParents` is saved, learniq MUST render the report card's PDF through filinq when `docudeskRenderStatus` is not `rendered`. A failed render MUST NOT undo or block the publish; it MUST record `docudeskRenderStatus: failed` and `docudeskRenderError`.

#### Scenario: Publish renders the PDF

<!-- @e2e exclude covered by ReportCardPdfTransitionListenerTest::testPublishToParentsRendersTheMissingPdf (phpunit) -->

- **GIVEN** a finalised report card without a PDF and filinq answering with a `documentRef`
- **WHEN** a mentor publishes it to parents
- **THEN** the card is `published-to-parents` and `docudeskRenderStatus` is `rendered`

#### Scenario: filinq is down

<!-- @e2e exclude covered by ReportCardPdfTransitionListenerTest::testAFailedRenderAtPublishLeavesTheCardPublished (phpunit) -->

- **GIVEN** a finalised report card and filinq not answering
- **WHEN** the mentor publishes it
- **THEN** the card is `published-to-parents`
- **AND** `docudeskRenderStatus` is `failed` with a reason in `docudeskRenderError`

### Requirement: The rendered PDF is a file on the report card

After a successful render learniq MUST attach the PDF to the report card as an OpenRegister file named after the period and the learner, and MUST replace a file attached by an earlier render of the same card.

#### Scenario: First render

<!-- @e2e exclude covered by ReportCardPdfAttacherTest::testFirstRenderWritesThePdfOnTheCard (phpunit) -->

- **GIVEN** a report card that was just rendered
- **WHEN** a mentor opens it in learniq
- **THEN** the files widget lists one PDF named after the period and the learner

#### Scenario: A re-render replaces the file

<!-- @e2e exclude covered by ReportCardPdfAttacherTest::testAReRenderRemovesTheEarlierPdfOnly (phpunit) -->

- **GIVEN** a published report card with an attached PDF
- **WHEN** a mentor runs "Render the PDF again"
- **THEN** the card still has one PDF, the new one

### Requirement: A guardian downloads the published report card

The guardian's `parentReportCards` collection MUST declare `filesDownload: true`, so a guardian MUST be able to download the PDF of a published report card of their own child and of no other child. A card that is not `published-to-parents` MUST NOT be downloadable.

#### Scenario: A guardian downloads her child's report card

<!-- @e2e exclude covered in part by ParentReportCardDownloadTest::testTheReportCardsCollectionDeclaresFilesDownload and ::testOnlyAPublishedCardIsDownloadable (phpunit: the collection opts in to the file download, behind the published filter). Not asserted: the served PDF bytes, which need a running portal. -->

- **GIVEN** a guardian signed in to the portal and a published report card with a PDF for her child
- **WHEN** she opens her child's report cards and chooses "Download as PDF"
- **THEN** she receives the PDF

#### Scenario: Another child's report card

<!-- @e2e exclude covered in part by ParentReportCardDownloadTest::testTheDownloadIsScopedToTheGuardiansOwnChildren (phpunit: the download is scoped by the guardian's claim over the child join). Not asserted: the 404 answer itself, which portaliq serves. -->

- **GIVEN** the same guardian and a published report card of a child who is not hers
- **WHEN** a download of that card's file is requested in her session
- **THEN** the portal answers 404

### Requirement: Staff retry a failed render from the page

`ReportCardDetail` MUST show `docudeskRenderStatus` and, when it is `failed`, offer "Render the PDF again" (`rerenderToPdf` on a published card, `renderToPdf` on a finalised one).

#### Scenario: Retry after a failure

<!-- @e2e exclude covered by ReportCardPdfTransitionListenerTest::testASuccessfulRenderAttachesThePdfToTheSavedCard (phpunit) -->

- **GIVEN** a published report card with `docudeskRenderStatus: failed` and filinq answering again
- **WHEN** a mentor chooses "Render the PDF again"
- **THEN** `docudeskRenderStatus` is `rendered` and the PDF is attached
