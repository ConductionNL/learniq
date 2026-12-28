---
slug: attendance
title: Attendance & Threshold Reporting
status: done
feature_tier: must
depends_on_adrs: [ADR-008, ADR-022, ADR-024, ADR-031]
created: 2026-05-12
updated: 2026-05-12
profiles: [leerplicht-16uur, college-aanwezigheid, training-attendance, compliance-presence]
replaces: [absence-leerplicht]
---

# Attendance & Threshold Reporting

## Purpose

Institutions record who was present, and some are obliged to act when absence crosses a threshold. The Dutch **Leerplichtwet** art. 21a obliges every school to report `ongeoorloofd verzuim` of 16 lesuren in 4 weeks to the `leerplichtambtenaar`; HE programmes track `college-aanwezigheid` for attendance-based credit; corporate compliance training needs presence proof for an audit; some certifications require N hours of attended instruction. The structure is the same: an `AttendanceRecord` per (Session, learner) with a status, and an `AttendanceThreshold` rule that watches a learner's records over a window and fires a trigger when crossed. This generalises the Dutch `absence-leerplicht` stub: the 16-uur leerplicht rule is one `AttendanceThreshold` profile; the *report to the leerplichtambtenaar* is a `data-exchange` adapter (Digikoppeling), not part of this spec.

## What

- **AttendanceRecord** — per Session per learner: `status` (`present` | `absent-unexcused` | `absent-excused` | `late` | `left-early`), `minutesAttended`, `markedBy`, `markedAt`, optional `reason`/`excuseRef`. Bulk-markable from a Session roster.
- **ExcuseRequest** — a learner (or parent, or 18+ learner self) submits an absence excuse for a date range, with a reason and optional attachment; a coordinator approves/rejects; an approved one flips matching `AttendanceRecord`s to `absent-excused`. The submission may go through an external authenticated flow (Dutch: DigiD sick-reporting) — the auth strength is configurable.
- **AttendanceThreshold** — a rule: `scope` (per learner / per cohort), `window` (rolling N weeks / a fixed term), `metric` (unexcused lesuren / unexcused sessions / attendance-%), `limit`, and an `onCross` action (notify mentor + coordinator; create a flag; trigger a `data-exchange` job to a `target`). Reuses the same threshold/`calculatedChange` machinery as `Regulation` coverage thresholds in the compliance wedge.
- **AttendanceFlag** — created when a threshold crosses: the learner, the rule, the window, the breaching records, and a workflow (`open → in-handling → reported → resolved`) — so a mentor's intervention and the leerplicht report are tracked. Every version is kept by the audit trail per ADR-008.
- A mentor dashboard widget: which learners in my cohort are trending toward a threshold.

## User Stories

- As a teacher, I want to mark a Session's attendance for the whole cohort in one screen, including late and left-early.
- As a parent (or an 18+ learner for themselves), I want to submit a sick report for a date range via the authenticated flow, and have it flip those days to excused once a coordinator approves.
- As an attendance coordinator, I want a threshold rule that watches for 16 unexcused lesuren in any rolling 4-week window and flags the learner when it's crossed.
- As a mentor, I want a dashboard of learners in my cohort approaching a threshold so I can intervene before it triggers.
- As a coordinator, I want a crossed threshold to produce a flag with a workflow, and (where the rule says so) to kick off the report to the leerplichtambtenaar — with the report attempt recorded for audit.

## Acceptance Criteria

- GIVEN a Session, WHEN a teacher bulk-marks the roster, THEN one `AttendanceRecord` per cohort member is created/updated with the chosen status and `minutesAttended`.
- GIVEN an approved `ExcuseRequest` covering a date range, WHEN it's approved, THEN matching `AttendanceRecord`s flip to `absent-excused`; the affected threshold metrics recompute.
- GIVEN an `AttendanceThreshold` of 16 unexcused lesuren in a rolling 4 weeks, WHEN a learner's count reaches 16 in any such window, THEN an `AttendanceFlag` is created (`open`) and the `onCross` notification fires to the mentor + coordinator (idempotency-keyed — re-crossing the same window doesn't re-flag).
- GIVEN a threshold rule with `onCross` including a `data-exchange` target, WHEN the flag is created, THEN a `DataExchangeJob` (see `data-exchange`) is queued to that target; the flag moves `open → reported` only after the job succeeds, and the attempt is in the audit trail.
- GIVEN a mentor opens the cohort attendance widget, THEN learners are shown with their current count against each applicable threshold, sorted by proximity to the limit.

## Requirements

### Requirement: Persist Attendance domain objects in OpenRegister

The system MUST persist `AttendanceRecord`, `ExcuseRequest`, `AttendanceThreshold`, `AttendanceFlag` as
OpenRegister objects with `x-openregister-lifecycle` (ExcuseRequest: submitted → approved | rejected;
AttendanceFlag: open → in-handling → reported → resolved), `x-openregister-relations` (AttendanceRecord↔
Session/learner, Flag↔learner/threshold), `x-openregister-calculations` (per-learner rolling counts vs
each threshold), and `x-openregister-notifications` (`onCross` mentor/coordinator alert,
idempotency-keyed). `AttendanceFlag` MUST NOT be `appendOnly` (Open Register refuses every update on an append-only schema,
transitions included; the audit trail keeps each version per ADR-008). `AttendanceFlag` MUST
additionally persist an `interventions` list — each entry timestamped, attributed to the acting
mentor/coordinator (Nextcloud user ID), and carrying a free-text note — recording the school's handling
history (contact attempts, agreements reached, escalations) while the flag is `open`/`in-handling`.
Appending an intervention MUST NOT bypass the audit trail: each addition is a new, audited version
of the flag (ADR-008), never an in-place edit of a prior entry.

#### Scenario: Attendance objects persist in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** the attendance schemas are registered in OpenRegister
- **WHEN** an `AttendanceRecord`, `ExcuseRequest`, `AttendanceThreshold`, or `AttendanceFlag` is created
- **THEN** it is stored as an OpenRegister object with its lifecycle, relations, calculations, and
  notifications metadata, and `AttendanceFlag` is not `appendOnly`, its versions kept by the audit trail (ADR-008)

#### Scenario: A mentor's intervention is recorded on the flag
<!-- @e2e exclude covered by AttendanceFlagDeadlineCountRegisterTest::testAnInterventionCarriesItsAuthorAndTime (phpunit; the audited-version write is OpenRegister's own) -->


- **GIVEN** an `AttendanceFlag` in `in-handling`
- **WHEN** a mentor records a contact attempt with the learner as an intervention note
- **THEN** the note is appended to the flag's `interventions` list with its author and timestamp, as a new
  audited version of the flag

### Requirement: Threshold crossing is a declared calculation trigger

The threshold-crossing detection MUST be a declared calculation +
`calculatedChange` trigger — NOT a PHP TimedJob. It MUST reuse the same
threshold machinery as compliance-`Regulation` coverage thresholds (no
parallel mechanism — ADR-022).

`AttendanceThreshold.x-openregister-calculations.unexcusedLesuren` is a
materialised, `x-openregister-aggregations`-backed per-cohort aggregate
(count of `attendance-record` rows where `cohortId == @self.cohortId` and
`status == 'absent-unexcused'`, scaled by `lessonHourMinutes`), and
`isThresholdCrossed` is `unexcusedLesuren >= limit` — the same
aggregate-then-compare shape `Regulation.coveragePercent`/`ragStatus` already
use. The existing `thresholdCrossed` notification's `calculatedChange`
trigger on `unexcusedLesuren` now fires for real.

A true per-INDIVIDUAL-learner (as opposed to per-cohort) continuously-live
crossing figure is NOT achievable by this mechanism alone —
`AttendanceThreshold` has no `learnerId` field to parameterise a per-learner
aggregate against, and this is a named, open platform gap (see
`openspec/changes/archive/2026-09-29-attendance-threshold-calculation/proposal.md`), not a
silent limitation.

#### Scenario: Threshold crossing fires via declared calculation trigger

<!-- @e2e exclude covered by AttendanceThresholdRegisterTest::testThresholdCrossedNotificationNotifiesTheCoordinators (phpunit: the rule is a declared calculatedChange on unexcusedLesuren that notifies the coordinators; OpenRegister fires it) -->

- **GIVEN** an `AttendanceThreshold` rule expressed as a declared calculation
- **WHEN** a cohort's aggregated unexcused-lesuren count crosses the limit
- **THEN** detection fires through a `calculatedChange` trigger (not a PHP TimedJob), reusing the same
  threshold machinery as compliance-`Regulation` coverage thresholds (ADR-022)

#### Scenario: A guarded manual check records a real per-learner crossing and creates an AttendanceFlag

<!-- @e2e exclude covered by AttendanceThresholdCrossingGuardTest::testCrossingAtOrAboveLimitIsAllowed, AttendanceFlagCreationHandlerTest::testCheckThresholdCreatesAttendanceFlag (phpunit) -->

- **GIVEN** an `AttendanceThreshold` and a specific learner's externally-computed unexcused-lesuren value
  that meets or exceeds the threshold's `limit`
- **WHEN** the `check-threshold` transition is invoked with that learner id and metric value as inputs
- **THEN** `AttendanceThresholdCrossingGuard` allows the transition, `ObjectTransitionedEvent` fires with
  `action: check-threshold`, and `AttendanceFlagCreationHandler` creates an `AttendanceFlag` for that
  learner

#### Scenario: A guarded manual check below the limit is refused

<!-- @e2e exclude covered by AttendanceThresholdCrossingGuardTest::testCrossingAtOrAboveLimitIsAllowed, AttendanceThresholdCrossingGuardTest::testBelowLimitIsRefused (phpunit) -->

- **GIVEN** an `AttendanceThreshold` and a learner's metric value below the threshold's `limit`
- **WHEN** the `check-threshold` transition is invoked with that value
- **THEN** `AttendanceThresholdCrossingGuard` refuses the transition and no `AttendanceFlag` is created

### Requirement: Sick-reporting auth strength is declarative config
The external authenticated sick-reporting flow's auth strength MUST be declarative config; the DigiD handshake itself is a `data-exchange`/openconnector concern.

#### Scenario: Sick-reporting auth strength is declarative config

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** an external authenticated sick-reporting flow
- **WHEN** its required auth strength is set
- **THEN** the auth strength is declarative config while the DigiD handshake remains a `data-exchange`/openconnector concern

### Requirement: External authority reporting via DataExchangeJob

The report to an external authority (leerplichtambtenaar via Digikoppeling, etc.) MUST be a
`DataExchangeJob` (see `data-exchange`), not implemented inline here. When the target is `leerplicht` (the
verzuimloket melding), the composed report MUST draw on the originating `AttendanceFlag`'s
`breachingRecordIds` (the underlying `AttendanceRecord`s) and its `interventions` history, not only the
flag's summary metrics — mirroring `data-exchange`'s OSO dossier-composer pattern of assembling a dossier
from multiple linked objects rather than a flat field-mapped export. `AttendanceFlag` MUST additionally
carry a declared statutory reporting-deadline calculation: 5 school days after the threshold crossing,
where a school day is a calendar day on which the tenant has at least one scheduled `Session` (reusing
`Session` occurrence as the school-day source of truth — vacation weeks and closure days already carry no
`Session`s and are excluded without a separate vacation calendar). Reaching or passing the deadline while
the flag has not reached `reported` MUST raise a distinct, idempotency-keyed overdue signal to the mentor
and coordinator, additive to the existing `onCross` alert. This deadline calculation is informational and
MUST NOT alter the existing `in-handling → reported` transition guard.

#### Scenario: External authority report runs as a DataExchangeJob

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- **GIVEN** a crossed threshold whose `onCross` includes an external-authority target
- **WHEN** the report to the authority (e.g. leerplichtambtenaar via Digikoppeling) is dispatched
- **THEN** it runs as a `DataExchangeJob` (see `data-exchange`) and is not implemented inline in this spec

#### Scenario: Verzuimloket report composes from records and intervention history
<!-- @e2e exclude covered by DataExchangePayloadBuilderQueryTest::testALeerplichtFileResolvesItsBreachingRecords (phpunit) -->

- **GIVEN** an `AttendanceFlag` with populated `breachingRecordIds` and two recorded `interventions`
- **WHEN** its `leerplicht`-target `DataExchangeJob` composes the verzuimloket dossier
- **THEN** the composed dossier includes the breaching `AttendanceRecord`s and the intervention history,
  not just the flag's summary metrics

#### Scenario: Deadline countdown skips a vacation week
<!-- @e2e exclude covered by AttendanceFlagDeadlineCountRegisterTest::testTheCountOnlyHoldsDaysWithAScheduledSession and testTheOverdueSignalReadsFiveSchoolDays (phpunit; they hold the declaration, the count is OpenRegister's) -->


- **GIVEN** an `AttendanceFlag` raised on the last school day before a one-week vacation with no scheduled
  `Session`s
- **WHEN** the 5-school-day reporting deadline is calculated
- **THEN** the vacation week contributes zero school days to the countdown, and the deadline lands on the
  5th day on which the tenant has a scheduled `Session` after the crossing

#### Scenario: Unreported flag past deadline raises an overdue signal

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** an `AttendanceFlag` that has not reached `reported` by its calculated `reportDeadlineAt`
- **WHEN** the deadline calculation flips to overdue
- **THEN** a distinct, idempotency-keyed overdue notification reaches the mentor and coordinator, in
  addition to the original `onCross` alert, and the flag's existing report-transition guard is unaffected

### Requirement: Frontend is declarative with named custom views
The frontend MUST be declarative: `src/manifest.json` pages for AttendanceRecord/ExcuseRequest/AttendanceThreshold/AttendanceFlag index+detail; a custom `MarkAttendanceView` (the Session roster grid — genuine UI), `SubmitExcuseModal`, and a `cohort-attendance` dashboard widget. No PHP CRUD controllers.

#### Scenario: Frontend is declarative with named custom views

@e2e exclude code-structure rule: the manifest declares the pages; each page's behaviour is its own scenario

- **GIVEN** the attendance app frontend
- **WHEN** the UI is composed
- **THEN** AttendanceRecord/ExcuseRequest/AttendanceThreshold/AttendanceFlag index+detail are declarative `src/manifest.json` pages, the only custom views are `MarkAttendanceView`, `SubmitExcuseModal`, and the `cohort-attendance` dashboard widget, and there are no PHP CRUD controllers

### Requirement: AttendanceFlag classifies its statutory flagKind

`AttendanceFlag` MUST carry a `flagKind` enum property (`signal-verzuim`, `langdurig-relatief-verzuim`,
`thuiszitter`; default `signal-verzuim`) classifying which statutory concern the flag represents (finding
4.9). SWV notification reuses the existing `dataExchangeJobId` field — no new field is needed for that half
of the finding.

#### Scenario: A langdurig-relatief-verzuim flag is classified distinctly from a routine signal

<!-- @e2e exclude covered by AttendanceFlagKindTest::testALangdurigRelatiefVerzuimFlagIsItsOwnKind (phpunit) -->

- **GIVEN** an `AttendanceThreshold` crossing that represents a langdurig relatief verzuim case
- **WHEN** the resulting `AttendanceFlag` is created with `flagKind: "langdurig-relatief-verzuim"`
- **THEN** it is distinguishable from a routine `signal-verzuim` flag by that field alone

#### Scenario: An existing AttendanceFlag without a declared flagKind defaults to signal-verzuim

<!-- @e2e exclude covered by AttendanceFlagKindTest::testALangdurigRelatiefVerzuimFlagIsItsOwnKind (phpunit: the schema declares signal-verzuim as the default and validates each declared kind) -->

- **GIVEN** an `AttendanceFlag` row created before this change, with no `flagKind` value stored
- **WHEN** the row is read
- **THEN** `flagKind` resolves to its default, `"signal-verzuim"`

### Requirement: A crossed threshold notifies each recipient group once

The `thresholdCrossed` notification of `AttendanceThreshold` MUST name the mentor and the coordinator in one recipient entry, and no group MAY appear in more than one of its entries, so nobody receives the same notification twice.

#### Scenario: The mentor is notified once
@e2e exclude Register-content invariant; pinned by tests/Unit/Settings/AttendanceThresholdRegisterTest.php (testThresholdCrossedNotificationNotifiesMentorAndCoordinator).
- **GIVEN** an `AttendanceThreshold` whose unexcused hours rise to its limit
- **WHEN** the `thresholdCrossed` notification fires
- **THEN** its recipients are one entry naming `mentor` and `coordinator`
- **AND** no group is named in a second entry

### Requirement: An attendance flag outside the leerplicht carries a neutral kind

`AttendanceFlag.flagKind` MUST offer `attendance-requirement` next to the school concerns (`signal-verzuim`, `langdurig-relatief-verzuim`, `thuiszitter`), for a learner who falls below an attendance requirement of a course, programme or training that is not a statutory school concern. The flag created for a threshold crossing MUST take its kind from the threshold: `leerplicht-16uur` gives `signal-verzuim`; `college-aanwezigheid`, `training-attendance` and `compliance-presence` give `attendance-requirement`. A `generic` threshold MUST keep the schema default, so existing school installs see no change.

#### Scenario: A university workgroup requirement is not a leerplicht signal

<!-- @e2e exclude covered by AttendanceFlagCreationHandlerTest::testTheFlagKindFollowsTheThresholdKind (phpunit) -->

- **GIVEN** an active AttendanceThreshold with `kind: college-aanwezigheid`
- **WHEN** a guarded `check-threshold` records a crossing for a student
- **THEN** the created AttendanceFlag has `flagKind: attendance-requirement`

#### Scenario: A company compliance presence requirement is neutral

<!-- @e2e exclude covered by AttendanceFlagCreationHandlerTest::testTheFlagKindFollowsTheThresholdKind (phpunit) -->

- **GIVEN** an active AttendanceThreshold with `kind: compliance-presence`
- **WHEN** a crossing is recorded for an employee
- **THEN** the created AttendanceFlag has `flagKind: attendance-requirement`

#### Scenario: The leerplicht profile still raises a verzuim signal

<!-- @e2e exclude covered by AttendanceFlagCreationHandlerTest::testTheFlagKindFollowsTheThresholdKind (phpunit) -->

- **GIVEN** an active AttendanceThreshold with `kind: leerplicht-16uur`
- **WHEN** a crossing is recorded for a pupil
- **THEN** the created AttendanceFlag has `flagKind: signal-verzuim`

### Requirement: The municipality's feedback on a leerplicht report is recorded on the attendance flag
A coordinator or administrator MUST record the municipality's case route (MAS route) on the reported `AttendanceFlag` through a `recordMunicipalityFeedback` transition that keeps the flag `reported`. The actor and the time MUST be stamped server-side. The report itself is sent by integriq; the flag moves to `reported` only once integriq concluded its job `succeeded`.

#### Scenario: a coordinator records the MAS route
<!-- @e2e exclude covered in part by tests/Unit/Lifecycle/MunicipalityFeedbackGuardTest.php::testCoordinatorOnLeerplichtJobIsAllowed (phpunit) and tests/Unit/Register/LifecycleWriteActionsTest.php::testRecordMunicipalityFeedbackAcceptsTheFeedback (phpunit): a coordinator is allowed, the transition keeps the flag `reported` and accepts the MAS route and note; the stamped `recordedBy` value is not asserted -->
- GIVEN an attendance flag in `reported`
- WHEN a coordinator records the municipality's feedback with MAS route "casusoverleg"
- THEN the flag stays `reported` and `municipalityFeedback.recordedBy` is that coordinator

#### Scenario: the report is not sent yet

<!-- @e2e exclude covered by AttendanceFlagReportGuardTest::testTheReportIsNotSentYet (phpunit) -->
- GIVEN an attendance flag in `in-handling` whose integriq job is `queued`
- WHEN someone tries to move it to `reported`
- THEN the transition is refused until integriq concluded the job `succeeded`

### Requirement: The server stamps who an excuse request is about and who filed it

`ExcuseRequest.required` MUST list only what every caller sends: `dateFrom`, `dateTo`, `reason` and `reasonKind`. OpenRegister validates `required` before any listener runs, so the owner fields MUST be filled and enforced by a pre-write listener instead. For a portal report (no Nextcloud session, no `learnerId`, a `learnerRef`) the server MUST take `learnerId`, `learnerRef` and `tenant_id` from the pupil's LearnerProfile, and MUST refuse the report when that profile is unknown or cannot be read. A pupil's own report MUST name the pupil as submitter and record `submittedAuthLevel` `basic`. A guardian's report (`submittedByRef` set) MUST be refused unless the pupil's profile lists that guardian in `guardianRefs`; it MUST record the guardian's user id in `submittedBy` when the guardian has one and `submittedAuthLevel` `substantial`. Every other write MUST have its `learnerRef` derived from `learnerId`, ignoring a client value, and MUST get `submittedAuthLevel` `basic` when it sends none. Every write that still lacks `learnerId`, a submitter (`submittedBy` or `submittedByRef`) or `tenant_id` MUST be refused.

#### Scenario: A pupil reports an absence through the portal
@e2e exclude Pre-write listener with no screen of its own in learniq; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAPupilReportIsStampedFromTheProfile).
- **GIVEN** pupil `pupil-1` with LearnerProfile `lp-1`
- **WHEN** portaliq creates an ExcuseRequest with the dates, reason and kind, and `learnerRef: "lp-1"`
- **THEN** it is stored with `learnerId: "pupil-1"`, `submittedBy: "pupil-1"`, the pupil's school and `submittedAuthLevel: "basic"`

#### Scenario: A guardian reports an absence for their child
@e2e exclude Pre-write listener; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAGuardianReportNamesTheChildAndTheGuardian).
- **GIVEN** the pupil's profile lists guardian `gp-1`, whose user is `ouder-1`
- **WHEN** portaliq creates an ExcuseRequest with `learnerRef: "lp-1"` and `submittedByRef: "gp-1"`
- **THEN** it is stored with `learnerId: "pupil-1"`, `submittedBy: "ouder-1"` and `submittedAuthLevel: "substantial"`

#### Scenario: A guardian cannot report for somebody else's child
@e2e exclude Pre-write listener; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAGuardianOfAnotherChildIsRefused).
- **GIVEN** the pupil's profile does not list guardian `gp-9`
- **WHEN** portaliq creates an ExcuseRequest with `learnerRef: "lp-1"` and `submittedByRef: "gp-9"`
- **THEN** the write is refused with reason `excuse-guardian-unknown`

#### Scenario: Staff are still held to the owner fields
@e2e exclude Pre-write listener; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAStaffCreateWithoutItsOwnerFieldsIsRefused).
- **GIVEN** a signed-in mentor
- **WHEN** they create an ExcuseRequest without `learnerId`, without a submitter or without `tenant_id`
- **THEN** the write is refused with reason `excuse-owner-missing`

### Requirement: A coordinator compares owed, given and attended contact hours

For a chosen period, learniq MUST show per cohort and course the contact hours owed by the cohort's hour plan, the hours given (the duration of the cohort's sessions for that course that were not cancelled) and the difference, with a total per cohort. A course whose given hours fall below its owed hours MUST be marked with the number of hours short. A cohort without an active hour plan MUST show owed hours as missing, not as zero. The report MUST be reachable from the Reports page and exportable as CSV, and MUST be readable only by `instructors`, `team-leads` and `compliance-officers`.

#### Scenario: A coordinator finds a group short on English
<!-- @e2e exclude covered in part by tests/Unit/Service/ContactHoursServiceTest.php::testCancelledLessonsAreNotGiven (phpunit): the English row shows 60 owed, 57 given and 3 hours short, marked; the Reports screen, the period and cohort pickers and the export holding the same numbers are not asserted -->

- **GIVEN** cohort "MV2A" owed 60 hours of "Engels" in periods 1 and 2, and three of its English lessons were cancelled
- **WHEN** a coordinator opens Reports, chooses "Contact hours", picks periods 1 and 2 and cohort MV2A
- **THEN** the row for "Engels" shows 60 owed, 57 given and 3 hours short, marked
- **AND** the export holds the same numbers

#### Scenario: A learner cannot open the report

<!-- @e2e exclude Access rule on an endpoint; covered by ContactHoursControllerTest::testLearnerIsRefused. -->

- **GIVEN** a user in no staff group
- **WHEN** they request `GET /api/reports/contact-hours`
- **THEN** the request is refused

### Requirement: A learner who attended too little is marked

Per learner of a cohort, the report MUST show the hours attended (the `lesuren` of their records with status present, late or left-early in the period) next to the hours given to the group, and MUST mark a learner who attended less than the given hours minus a configurable margin (default 10 percent).

#### Scenario: A mentor sees a learner at seventy percent
<!-- @e2e exclude covered in part by tests/Unit/Service/ContactHoursServiceTest.php::testALearnerAtSeventyPercentIsMarked (phpunit): the learner's attended share is marked as below the margin; the mentor's row and learner view on screen are not asserted -->

- **GIVEN** 40 hours of "Marketing" given to MV2A in period 1, and learner r.visser attended 28 of them
- **WHEN** the mentor opens the MV2A row and the learner view
- **THEN** r.visser shows 28 of 40 hours, marked as below the margin

### Requirement: A teacher opens a self check-in window for a lesson

A user in `instructors` or `compliance-officers` MUST be able to open a self check-in window for a session from the register screen, choosing `rotating-qr` for a lesson in a room or `link` for an online lesson. A window MUST close at its `closesAt`, which MUST NOT be later than the session's end, or earlier when the teacher closes it. A learner MUST NOT be able to read a `CheckInWindow` through any route.

#### Scenario: A teacher shows the check-in code on the board
<!-- @e2e tests/e2e/self-check-in.spec.ts (the code that changes every thirty seconds is pinned by CheckInCodeServiceTest::testOnlyTheRotatingCodeChangesWithTheClock) -->

- **GIVEN** a teacher on the register screen of "Wiskunde B, 4 havo" on Tuesday at 08:30
- **WHEN** the teacher chooses "Open self check-in" in the room mode
- **THEN** a full-screen QR code appears with the number of learners checked in so far
- **AND** the code changes every thirty seconds

### Requirement: The check-in code changes every thirty seconds in the room

In `rotating-qr` mode the code MUST be derived from the window id and the current thirty-second step and MUST NOT be stored; the server MUST accept the current and the previous step only. In `link` mode one code MUST hold for the whole window.

#### Scenario: An old photo of the code does not work

<!-- @e2e exclude Time-based code rule; covered by CheckInServiceTest::testTheRotatingCodeLivesTwoSteps with a fixed clock. -->

- **GIVEN** a code taken from the board two minutes ago
- **WHEN** a learner of the group sends it
- **THEN** the check-in is refused with the reason that the code has expired

### Requirement: A learner checks in with the code

A signed-in learner who is in the `learnerIds` of the session's cohort MUST be able to check in with a valid code while the window is open. The server MUST write one `AttendanceRecord` with `status` `present`, or `late` when the check-in comes after the session start plus `lateAfterMinutes`, with `markedVia: self-check-in`. A caller outside the cohort, after the window closed, or with an invalid code MUST be refused with a plain reason and nothing written.

#### Scenario: A learner scans the code at the start of the lesson
<!-- @e2e tests/e2e/self-check-in.spec.ts (CheckInServiceTest::testALearnerChecksInPresent pins the present record) -->

- **GIVEN** learner m.yilmaz in the cohort of "Wiskunde B, 4 havo" and an open window
- **WHEN** m.yilmaz scans the QR code on the board and taps "Check in"
- **THEN** m.yilmaz sees that attendance is recorded
- **AND** the teacher's register shows m.yilmaz as present, labelled checked in

#### Scenario: A learner checks in after the grace period

<!-- @e2e exclude Status rule in the service; covered by CheckInServiceTest::testAfterTheGracePeriodTheRecordIsLate. -->

- **GIVEN** a session starting at 08:30 with `lateAfterMinutes: 5`
- **WHEN** a learner of the cohort checks in at 08:41
- **THEN** the record is written with status `late`

#### Scenario: A learner of another group is refused

<!-- @e2e exclude Access rule in the service; covered by CheckInServiceTest::testRefusalsWriteNothing (the not-in-group refusal). -->

- **GIVEN** a learner who is not in the session's cohort
- **WHEN** they post a valid code to `POST /api/check-in/{windowId}`
- **THEN** the answer says they are not in this lesson's group and no record is written

### Requirement: A self check-in never overwrites a mark

The check-in endpoint MUST NOT create a second record or change an existing `AttendanceRecord` for the same session and learner. The teacher MUST be able to change a self check-in record like any other; saving it MUST set `markedVia` to `teacher`.

#### Scenario: The teacher already marked a learner absent

<!-- @e2e exclude covered by CheckInServiceTest::testATeachersExcusedAbsenceSurvivesTheLearnersCheckIn (phpunit) -->

- **GIVEN** the teacher marked learner t.devries `absent-excused` for the session
- **WHEN** t.devries checks in with a valid code
- **THEN** t.devries is told the attendance is already recorded
- **AND** the register still shows `absent-excused`

### Requirement: A decision on an absence report records who decided and when
When an `ExcuseRequest` moves to `approved` or `rejected`, the transition MUST stamp `decidedBy` with the signed-in user who made the decision and `decidedAt` with the time of the decision.

#### Scenario: The guardian sees who approved the report and when
<!-- @e2e exclude partly covered by tests/e2e/po-parent-flows.spec.ts 'b. an absence report goes from the guardian to the teacher and back': the report ends approved with a decidedAt; the teacher's id in decidedBy, the "Goedgekeurd" line with name and time and the inbox sentence are not asserted -->
- **GIVEN** a guardian's absence report in `submitted`
- **WHEN** the group teacher approves it
- **THEN** the report carries `decidedBy` = the teacher's user id and a `decidedAt`
- **AND** the guardian's portal list shows the report as "Goedgekeurd" with the teacher's name and the date and time of the decision, for example "Meester Daan, 1 oktober 8:20 uur"
- **AND** the guardian's inbox names the teacher who approved it, for example "Meester Daan heeft de melding voor donderdag 1 oktober goedgekeurd"
- @e2e tests/e2e/po-parent-flows.spec.ts

### Requirement: An absence report is read by the teachers of the pupil's group and by school-wide staff
Every `ExcuseRequest` write MUST stamp `teacherIds` on the server with the teachers of the pupil's current groups: the `teacherIds` and `teacherAssignments[].teacherId` of every cohort whose `learnerIds` lists the report's `learnerId` and whose lifecycle is not `completed` or `archived`. A value the client sends MUST be replaced. When the lookup fails, a create MUST stamp an empty list, and an update whose pupil did not change MUST keep the stored list. A member of `instructors` MUST read and update only the reports whose `teacherIds` contains them. Members of `coordinators`, `administration-managers` and `compliance-officers` MUST read every report. Members of `coordinators` and `compliance-officers` MUST be able to update, and so approve or reject, every report.

#### Scenario: A parent's report reaches the group teacher and nobody else's
@e2e exclude Pre-write listener and register rule with no screen of their own; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAPortalReportListsTheTeachersOfThePupilsGroup) and tests/Unit/Settings/ExcuseRequestRegisterTest.php (testATeacherReadsOnlyTheReportsOfTheirOwnGroups), and checked live per role.
- **GIVEN** pupil `pupil-1` is in Groep 7, taught by `juf-7` with duo-partner `duo-7`, and was in last year's archived Groep 6 with `juf-6`
- **WHEN** a guardian reports `pupil-1` absent through the portal
- **THEN** the report is stored with `teacherIds` `["juf-7", "duo-7"]`
- **AND** `juf-7` sees it in the list of absence reports, and the teacher of Groep 8 does not

#### Scenario: Coordinators and directors see every report
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testCoordinatorsAndDirectorsSeeEveryReport (phpunit) -->
- **GIVEN** absence reports for pupils in several groups
- **WHEN** a member of `coordinators` or `administration-managers` opens the list of absence reports
- **THEN** they see the reports of every group
- **AND** only the coordinator can approve or reject them

#### Scenario: Nobody adds themselves to a report's audience
@e2e exclude Pre-write listener; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAClientCannotAddItselfToTheAudience).
- **GIVEN** a teacher of Groep 7
- **WHEN** they save a report for a pupil of Groep 8 with `teacherIds` `["juf-7"]`
- **THEN** the report is stored with the teachers of Groep 8 only

#### Scenario: A failed lookup never widens the audience
@e2e exclude Pre-write listener; pinned by tests/Unit/Listener/ExcuseRequestOwnerStampTest.php (testAFailedGroupLookupStampsNobodyOnCreate, testAnUpdateKeepsTheStoredTeachersWhenTheLookupFails).
- **GIVEN** the cohorts cannot be read
- **WHEN** a report is created
- **THEN** it is stored with an empty `teacherIds`, so only school-wide staff see it
- **AND** an update of a report for the same pupil keeps the teachers it had

### Requirement: Existing absence reports get their group teachers
A repair step MUST stamp `teacherIds` on every existing `ExcuseRequest` the same way the write path does. It MUST save only reports whose stored teachers differ from the derived ones, so a second run saves nothing. A report whose lookup fails MUST be left as it was.

#### Scenario: An old report reaches the group teacher
@e2e exclude Repair step with no screen; pinned by tests/Unit/Repair/BackfillExcuseRequestTeachersTest.php (testStampsWhatTheServerWouldStampToday).
- **GIVEN** a report for `pupil-1` written before this change, without `teacherIds`
- **WHEN** the app is upgraded
- **THEN** the report carries the teachers of `pupil-1`'s group

#### Scenario: A second run changes nothing
@e2e exclude Repair step with no screen; pinned by tests/Unit/Repair/BackfillExcuseRequestTeachersTest.php (testASecondRunSavesNothing).
- **GIVEN** the repair step ran once
- **WHEN** it runs again
- **THEN** it saves no report

### Requirement: An absence report names its pupil's learner profile

`ExcuseRequest` MUST require `learnerRef`, the learner profile of the pupil whose absence it reports, and MUST NOT accept a null value. Every create path MUST send it before OpenRegister validates: the pupil's portal action through its scope field, the guardian's action as a required field, and the staff form from the picked pupil.

#### Scenario: A report without the pupil is refused
- GIVEN an absence report with dates, a reason and a kind, but no `learnerRef`
- WHEN it is validated against the shipped `excuse-request` schema
- THEN it is refused, and the same report with the pupil's `learnerRef` is accepted
- @e2e exclude schema contract; covered by tests/Unit/Settings/RequiredLearnerRefRegisterTest.php (testTheFragmentsAcceptThePupilAndRefuseItsAbsence)

#### Scenario: The guardian picks her child from cards, never a free field
<!-- @e2e exclude partly covered by tests/e2e/po-parent-flows.spec.ts 'b0. the guardian reports the absence through the form on the site': it picks the child on the card group and sends the report; it does not assert the group and teacher on each card, the absence of "niet verplicht", the day cards or that a report without a child is refused -->
- GIVEN the guardian's absence form on the Wilgenboom site, Fatima with Vera and Sami
- WHEN she opens it
- THEN "Wie is er afwezig?" offers one card per child of hers, with group and teacher, and no "niet verplicht"; a report without a child is not sent
- AND "Wanneer?" offers day cards: "Vandaag", "Morgen", "Een paar lessen vandaag", "Tot ... weer beter is" and "Een andere dag of een deel van de dag", the last one opening a date and time
- @e2e tests/e2e/po-parent-flows.spec.ts

### Requirement: Stored rows get the pupil's learner profile before it is required

The upgrade MUST write `learnerRef` on every stored absence report and conference signup that lacks it, resolved from `learnerId`, before any other repair step writes those rows. A row whose pupil has no learner profile MUST be counted and left as it is. A second run MUST save nothing.

#### Scenario: An old report gets its pupil
- GIVEN a stored absence report with a `learnerId` and no `learnerRef`
- WHEN the upgrade runs
- THEN the report carries the pupil's learner profile, and a second run saves nothing
- @e2e exclude repair step; covered by tests/Unit/Repair/BackfillRequiredLearnerRefsTest.php

### Requirement: Staff see the unauthorised hours against the limit before a flag exists

For each pupil with an attendance threshold, `attendance-summary` MUST carry the lesuren without permission in the threshold's window ending today, the limit, and a line "{n} van {limit} uur". A pupil whose count is at or above the threshold's `warnAtHours` and under its limit MUST be listed as nearing the limit to the teachers of the pupil's groups, the mentor and the head of the school. Reaching the warning level MUST NOT create an `attendance-flag` or any report.

#### Scenario: Sem at 14 of 16

<!-- @e2e exclude covered by AttendanceWindowExampleSetTest::testTheCollegeWarnsAboutSemAtFourteen (phpunit) -->

- **GIVEN** Sem missed 14 lesuren without permission in the last four weeks, and the threshold warns at 12
- **WHEN** his teacher opens Today
- **THEN** Sem is listed with "14 van 16 uur" and no flag exists for him

#### Scenario: The count drops
<!-- @e2e exclude covered by tests/Unit/Service/Attendance/UnauthorisedHoursWindowTest.php::testAPupilNearingAndDroppingBelow (phpunit): Finn at 14 of 16 is nearing, a lesson excused back to 10 is not any more -->
- **GIVEN** Finn is at 12 of 16
- **WHEN** two of his hours are excused afterwards
- **THEN** his count reads 10 of 16 and he is no longer listed

### Requirement: A trainer registers attendance per part of the day

A course day's session MAY be split into parts (morning, afternoon); attendance MUST then be registered per participant per part, with an arrival time when late, and the trainer's Today MUST name the part that has begun and is not yet registered.

#### Scenario: The afternoon has begun

<!-- @e2e exclude covered by SessionPartAttendanceTest::testTheAfternoonHasBegunAndWaitsForItsRegister (phpunit) -->
- **GIVEN** the morning of "Storingen zoeken aan warmtepompen" is registered (8 of 9, Mehmet Kaya at 10.15)
- **WHEN** Henk Dekker opens Today at 13.05
- **THEN** the card reads "De middag is begonnen. Vul de aanwezigheid in." with "Vanochtend waren er 8 van de 9"

### Requirement: An attendance mark records late and excused next to present and absent

An `AttendanceRecord` MUST carry a `status` of `present`, `absent-unexcused`, `absent-excused`, `late` or `left-early`. A `late` mark MAY carry `lateMinutes`. Only `absent-unexcused` MUST count as an unexcused absence.

#### Scenario: A teacher marks a learner late
<!-- @e2e tests/e2e/attendance-roll-call-register.spec.ts -->

- **GIVEN** a lesson in progress
- **WHEN** the teacher marks a learner `late` with 10 minutes
- **THEN** the record has status `late` and `lateMinutes` 10, and it does not count as an unexcused absence

#### Scenario: An excused absence
<!-- @e2e exclude covered by RollCallMarksTest::testAnApprovedNoteReadsAsAnExcusedAbsence (phpunit) -->

- **GIVEN** an approved absence note for a learner
- **WHEN** the learner's attendance for that lesson is read
- **THEN** the status is `absent-excused`

### Requirement: A reported attendance flag is not closed until the municipality's feedback is recorded

An `AttendanceFlag` in `reported` MUST NOT move to `resolved` until `municipalityFeedback` holds the municipality's case route. The refusal MUST say that the municipality's answer is still missing.

#### Scenario: Closing a flag without the municipality's answer
<!-- @e2e exclude covered by tests/Unit/Lifecycle/AttendanceFlagResolveGuardTest.php::testClosingAReportedFlagWithoutTheAnswerIsRefused (phpunit): the guard refuses with the missing-answer reason; the flag staying `reported` is OpenRegister's lifecycle engine, not asserted here -->

- **GIVEN** an attendance flag in `reported` with no `municipalityFeedback`
- **WHEN** a coordinator resolves the flag
- **THEN** the transition is refused with the reason that the municipality's answer is not recorded yet
- **AND** the flag stays `reported`

#### Scenario: Closing a flag after the municipality answered
<!-- @e2e exclude covered by tests/Unit/Lifecycle/AttendanceFlagResolveGuardTest.php::testClosingAfterTheMunicipalityAnsweredIsAllowed (phpunit): the guard allows the transition once the MAS route is recorded; the move to `resolved` is OpenRegister's lifecycle engine, not asserted here -->

- **GIVEN** a reported flag on which a coordinator recorded the MAS route "casusoverleg"
- **WHEN** the coordinator resolves the flag
- **THEN** the flag moves to `resolved`

### Requirement: A school sets its own absence limit next to the statutory one

A coordinator or administrator MUST be able to create and change an `AttendanceThreshold` with its own `limit`, `metric`, `window` and `scope`, for example a lower early-warning limit next to the statutory 16 hours. Each active threshold MUST be checked on its own, so a learner can cross the school's own limit while still below the statutory one. A change to a threshold MUST be kept in its history.

#### Scenario: A school warns at eight hours

<!-- @e2e exclude covered by OwnAbsenceLimitTest::testASchoolWarnsAtEightHours (phpunit) -->

- **GIVEN** the statutory threshold of 16 unexcused lesson hours in a rolling four weeks
- **WHEN** a coordinator adds an active threshold "Vroeg signaal bij verzuim" of 8 unexcused lesson hours in a rolling four weeks
- **THEN** a learner with 9 unexcused lesson hours in that window gets a flag from the school's own threshold
- **AND** no report goes to the authority, because the statutory threshold is not crossed

#### Scenario: The school lowers its limit

<!-- @e2e exclude covered by OwnAbsenceLimitTest::testTheSchoolLowersItsLimit (phpunit) -->

- **GIVEN** the school's own threshold at 10 lesson hours
- **WHEN** a coordinator changes it to 8 and saves
- **THEN** the threshold checks against 8 from then on, and its history shows the change with who made it

## Standards

Schema.org `Event` / `Schedule` for sessions; NL Leerplichtwet art. 21a (the 16-uur rule as an `AttendanceThreshold` profile); Digikoppeling / StUF for the leerplicht report (a `data-exchange` adapter); eIDAS / DigiD assurance for authenticated sick-reporting.

## Data Model

All in OpenRegister. New: `AttendanceRecord`, `ExcuseRequest`, `AttendanceThreshold`, `AttendanceFlag`. Consumes: `Session`, `Cohort` (`school-structure`), the `Regulation`/threshold/`calculatedChange` machinery (compliance wedge), `DataExchangeJob` (`data-exchange`). No PHP service classes — fully declarative. See `docs/ARCHITECTURE.md`.

## Out of Scope

- The wire protocol of the leerplicht report (Digikoppeling/StUF) — a `data-exchange` / openconnector adapter.
- The DigiD authentication handshake — openconnector / NC auth.
- Geofenced / NFC / biometric attendance capture (a follow-up if a buyer needs it).
- Truancy-pattern prediction (would be an `AiFeature` registration).

### Requirement: A leave request is asked in advance and decided by the head of the school

learniq MUST keep a `leave-request` per pupil and range of days, with who asked, the kind, the reason, the number of school days in the range and the date by which the school must decide. A request of at most ten school days MUST be decided ("Toestaan" or "Afwijzen") by a member of staff with the `administration-manager` or `team-lead` role (the directeur or the teamleider) for the pupil's school; a request of more than ten school days MUST be marked `forwarded` and MUST NOT be allowed or refused by the school itself. A refusal MUST carry a decision note. Every decision MUST record who decided and when.

#### Scenario: The directeur allows a wedding
@e2e exclude partly covered by tests/Unit/Service/Attendance/RollCallServiceTest.php::testAllowedLeavePrefillsAnAbsenceWithPermission (phpunit: allowed leave of kind wedding opens the register as absent with permission, leave still waiting or of another day changes nothing). Deciding the request and stamping the directeur's name and moment are not driven there.
- **GIVEN** Hamza's parents asked leave for Thursday 29 and Friday 30 October for a wedding, on Wednesday 30 September
- **WHEN** the directeur allows it on Monday 5 October
- **THEN** the request reads allowed, with the directeur's name and the moment, and Hamza's attendance on those two days reads as absent with permission

#### Scenario: More than ten school days

<!-- @e2e exclude covered by LeaveDecisionGuardTest::testMoreThanTenSchoolDaysIsForwardedOnly (phpunit) -->
- **GIVEN** a request for twelve school days
- **WHEN** the directeur opens it
- **THEN** it offers no "Toestaan" or "Afwijzen", only "Doorsturen naar de leerplichtambtenaar"

#### Scenario: A refusal without a reason

<!-- @e2e exclude covered by LeaveDecisionGuardTest::testARefusalWithoutAReasonIsNotSaved (phpunit) -->

- **GIVEN** an open request
- **WHEN** the teamleider chooses "Afwijzen" with an empty note
- **THEN** the refusal is not saved, and the message reads "Afwijzen zonder reden kan niet: de ouders lezen uw reden in het bericht."

### Requirement: The decider sees what waits, oldest first, with the deadline in words

The staff list of open leave requests MUST show the pupil, the group, the days, the kind and "Beslis uiterlijk" with the deadline date, oldest request first, and MUST be readable only by staff who may decide for that pupil's school.

#### Scenario: Two requests wait
@e2e exclude partly covered by tests/Unit/Service/Today/LeaveToDecideTest.php::testTheBoardsTwoRequestsTheOneToDecideFirstOnTop (phpunit: the request with the earliest decide-by date is listed first) and tests/Unit/Service/Leave/LeaveCalendarTest.php::testTheSchoolAnswersWithinFiveSchoolDays (phpunit: a request asked Wednesday 30 September is to be decided by Wednesday 7 October). The staff list's "Beslis uiterlijk" wording is not driven there.
- **GIVEN** the requests of the El Idrissi family (asked Wednesday) and the Jansen family (asked Friday)
- **WHEN** the directeur of De Wilgenboom opens "Verlof te beslissen"
- **THEN** the El Idrissi request is first, with "Beslis uiterlijk woensdag 7 oktober"

### Requirement: A teacher's first look at an absence report is recorded

An `excuse-request` MUST record `seenBy` and `seenAt` the first time a member of staff in its `teacherIds` opens it, alone or inside the register that lists it. Later openings MUST NOT change them, and seeing MUST NOT change the lifecycle.

#### Scenario: Juf Esra opens the register

<!-- @e2e exclude covered by RollCallServiceTest::testAGroupTeachersFirstLookIsRecordedOnce (phpunit) -->

- **GIVEN** Fatima reported Sami ill at 7.40 on Monday 5 October
- **WHEN** juf Esra opens the register of groep 4 at 8.12
- **THEN** the report reads seen by juf Esra at 8.12 and is still `submitted`

### Requirement: A report may cover lesson hours, and an illness may stay open until the pupil is better

An `excuse-request` MAY name `fromLessonHour` and `toLessonHour` on a single day; then only the attendance of the lessons in those hours MUST follow its decision. An illness MAY leave `dateTo` empty; it then covers each following school day until `reportRecovered` sets the last day, which MUST NOT be before `dateFrom`.

#### Scenario: Noor leaves after the fourth hour

<!-- @e2e exclude covered by ExcuseApprovalLessonHoursTest::testNoorLeavesAfterTheFourthHour (phpunit) -->
- **GIVEN** Erik reports Noor for hours 5 to 7 on Monday 5 October
- **WHEN** the report is approved
- **THEN** only the attendance of hours 5, 6 and 7 reads absent with permission

#### Scenario: Better on Wednesday

<!-- @e2e exclude covered by RollCallServiceTest::testAnOpenIllnessCoversEachDayUntilEnded (phpunit) -->
- **GIVEN** an open illness report from Monday without a last day
- **WHEN** the parent reports recovery with last day Tuesday
- **THEN** the report ends on Tuesday and Wednesday's register no longer lists it

### Requirement: A group teacher takes the day's register of their group in one screen
The roll-call page MUST list every pupil of one group for one day, each starting as present. A teacher MUST be able to mark a pupil late with a number of minutes (quick choices 5, 10 and 15, or any whole number from 1 to 600), absent with permission with a reason (`illness`, `appointment` or `other`), or absent without permission, with one tap or key per pupil. One save MUST write one `AttendanceRecord` per changed pupil, carrying `lateMinutes` for a late mark and `absenceReasonKind` for an absence, and MUST leave unchanged pupils alone. A late mark MUST name its minutes and an absence with permission MUST name its reason, or the save is refused. The page MUST work at phone width, with the keyboard alone, and with a screen reader.

#### Scenario: The teacher marks one pupil late and one absent without permission

<!-- @e2e exclude covered by tests/Unit/Service/Attendance/RollCallServiceTest.php::testSaveWritesLateMinutesAndAnUnauthorisedAbsence (phpunit) -->

- **GIVEN** the teacher of Groep 7 opens today's register
- **WHEN** they mark Vera late by 10 minutes and Daan absent without permission, and save
- **THEN** Vera's record has status `late` and `lateMinutes` 10
- **AND** Daan's record has status `absent-unexcused`
- **AND** the other pupils are recorded present

#### Scenario: A late mark without minutes is refused
@e2e exclude Validation on the endpoint; covered by tests/Unit/Service/Attendance/RollCallServiceTest.php (testALateMarkNeedsItsMinutes).
- **GIVEN** a roll-call save with a late mark and no minutes
- **WHEN** it reaches the server
- **THEN** nothing is written and the answer names the pupil

### Requirement: Who may open which group's register
A member of `instructors` MUST open only the registers of groups whose `teacherIds` or `teacherAssignments` list them. Members of `coordinators`, `administration-managers`, `team-leads` (the teamleider, who reads the head's Today) and `admin` MUST open the register of any group. Anyone else MUST be refused. The server MUST check this on every read and save, and MUST write the records itself.

#### Scenario: A teacher cannot open another group

<!-- @e2e exclude covered by tests/Unit/Service/Attendance/RollCallServiceTest.php::testATeacherCannotOpenAnotherGroup (phpunit; open and save both refused with 403) -->

- **GIVEN** the teacher of Groep 7
- **WHEN** they ask for the register of Groep 3
- **THEN** the answer is refused and nothing is shown

#### Scenario: A coordinator opens any group

<!-- @e2e exclude covered by tests/Unit/Service/Attendance/RollCallServiceTest.php::testACoordinatorOpensAnyGroup (phpunit) -->

- **GIVEN** a member of `coordinators`
- **WHEN** they open the roll-call
- **THEN** they can choose every group of the school

### Requirement: An approved absence report fills in the register
For a pupil without a saved mark that day, an `ExcuseRequest` in `approved` that covers the day MUST pre-fill "absent with permission", with `absenceReasonKind` taken from the report (`illness` stays `illness`, `medical-appointment` becomes `appointment`, anything else `other`) and the report's reason as the note. Saving it MUST link the record to the report through `excuseRequestId`. A report still in `submitted` MUST be shown next to the pupil and MUST NOT change the mark.

#### Scenario: A parent's approved sick report shows up
@e2e exclude covered by tests/Unit/Service/Attendance/RollCallServiceTest.php::testAnApprovedReportPrefillsAnAuthorisedAbsence (phpunit: an approved illness report covering the day opens as absent with permission, kind illness, note Griep, and a report still waiting changes nothing)
- **GIVEN** an approved report for Vera from Monday to Wednesday, reason "Griep", kind `illness`
- **WHEN** the teacher opens Tuesday's register
- **THEN** Vera is marked absent with permission, reason ill, note "Griep"

### Requirement: The register can be changed the same day
A group teacher MUST be able to save today's register as often as needed. An earlier day MUST be read-only for a group teacher once a teacher saved it, and MUST stay open to them while nobody saved it. Coordinators, administration-managers and admins MUST be able to save any day up to today. Nobody MUST save a day after today.

#### Scenario: Yesterday is read-only for the teacher

<!-- @e2e exclude covered by RollCallServiceTest::testAnEarlierSavedDayIsReadOnlyForTheTeacher (phpunit) -->
- **GIVEN** the teacher saved yesterday's register
- **WHEN** they open it today
- **THEN** it is shown read-only, with a note to ask a coordinator

### Requirement: A day without a lesson gets one when the register is saved
When the group has no lesson that day, saving the register MUST create one `Session` for the group and day, titled with the group's name and the date, and timed like the group's most recent earlier lesson on the same weekday, or 08:30 to 14:30 when it has none. It MUST NOT create a second lesson when one exists.

#### Scenario: The first register of a new school year

<!-- @e2e exclude covered by RollCallServiceTest::testSavingADayWithoutALessonCreatesOne (phpunit) -->
- **GIVEN** Groep 7 has no lesson on 2 October 2026
- **WHEN** the teacher saves that day's register
- **THEN** a lesson "Groep 7, 2 October 2026" exists and the records point at it

### Requirement: The teacher reaches the register from the menu and the dashboard
The menu MUST offer "Today's register" to `instructors`, `coordinators` and `administration-managers`. On the teacher dashboard, "Lessen om in te vullen" MUST list lessons that started today or earlier, newest first, and a click MUST open the roll-call for that lesson's group and day.

#### Scenario: The newest lesson comes first
<!-- @e2e exclude partly covered by RollCallLessons, which sorts the group's lessons newest first (lib/Service/Attendance/RollCallLessons.php) and is exercised by tests/Unit/Service/Attendance/RollCallLessonsTest.php; no test asserts the order of the dashboard list or the roll-call a click opens -->
- **GIVEN** a group teacher with lessons on Monday and Tuesday
- **WHEN** they open the teacher dashboard on Tuesday
- **THEN** Tuesday's lesson is first in "Lessen om in te vullen"
- **AND** a click opens Tuesday's roll-call for that group

### Requirement: Absence and lateness are counted per learner per school year
The system MUST keep one `AttendanceSummary` per learner per school year with `absentDays`, `absentAuthorisedDays`, `absentUnauthorisedDays`, `lateCount`, `lateMinutes` and `updatedAt`. A school year MUST run from 1 August to 31 July. The day of a record MUST be the date of its Session's `startsAt`, or of its `markedAt` when the Session cannot be read. A date with at least one `absent-excused` or `absent-unexcused` record MUST count as one absent day; it MUST count as without permission when at least one of its absences is `absent-unexcused`, otherwise as with permission. Every `late` record MUST add one to `lateCount` and its `lateMinutes` to `lateMinutes`; a late record without `lateMinutes` MUST add its lesson length minus `minutesAttended` when both are known, and nothing otherwise. A `left-early` record MUST NOT be counted.

#### Scenario: A primary school pupil's year adds up

<!-- @e2e exclude covered by AttendanceSummaryCalculatorTest::testCountsDaysPermissionAndLateness (phpunit) -->

- **GIVEN** a pupil ill on two days (excused), absent without permission on one day, late twice by 10 and 5 minutes, and once left early
- **WHEN** the summary is counted
- **THEN** it shows 3 absent days, 2 with permission, 1 without, 2 times late and 15 minutes late

#### Scenario: A day with an excused and an unexcused lesson counts once, without permission
@e2e exclude Pure counting rule; covered by tests/Unit/Service/Attendance/AttendanceSummaryCalculatorTest.php (testADayWithMixedAbsencesCountsOnceWithoutPermission).
- **GIVEN** a secondary school pupil excused for the first lesson and absent without permission for the third lesson on the same day
- **WHEN** the summary is counted
- **THEN** the day adds 1 to `absentDays` and 1 to `absentUnauthorisedDays`

#### Scenario: July and August fall in different school years
@e2e exclude Pure counting rule; covered by tests/Unit/Service/Attendance/AttendanceSummaryCalculatorTest.php (testTheSchoolYearTurnsOnTheFirstOfAugust).
- **GIVEN** an absence on 10 July 2026 and one on 24 August 2026
- **WHEN** the summaries are counted
- **THEN** the first counts in 2025-2026 and the second in 2026-2027

### Requirement: The summary follows every attendance write
Every create, update and delete of an `AttendanceRecord` MUST lead to a recount of that learner's school year, deferred to a background job. The recount MUST count the whole school year from the records, never add to the stored numbers, and MUST save only when a number changed. An update that moves a record to another lesson MUST recount the school year of the old lesson too.

#### Scenario: A teacher's roll-call updates the summary
@e2e exclude Listener and deferred job with no screen of their own; covered by tests/Unit/Listener/AttendanceSummaryListenerTest.php (testACreatedRecordDefersARecount, testADeletedRecordDefersARecount) with the real OpenRegister event classes, by tests/Unit/BackgroundJob/AttendanceSummaryRecomputeJobTest.php, and checked live.
- **GIVEN** a pupil with no absences this school year
- **WHEN** the teacher marks the pupil absent without permission and the background job runs
- **THEN** the pupil's summary shows 1 absent day without permission

#### Scenario: Approving an absence report moves the day to with permission
@e2e exclude Covered by tests/Unit/Service/Attendance/AttendanceSummaryServiceTest.php (testARecountReplacesTheStoredNumbers).
- **GIVEN** a pupil's day counted without permission
- **WHEN** an absence report for that day is approved and the record becomes `absent-excused`
- **THEN** the summary counts the day with permission

### Requirement: Who reads an attendance summary
A member of `instructors` MUST read only the summaries whose `teacherIds` contains them; the server MUST stamp `teacherIds` with the teachers of the pupil's current groups on every recount. Members of `coordinators`, `administration-managers` and `compliance-officers` MUST read every summary. Nobody MUST create or update a summary through the API.

#### Scenario: A teacher reads the summaries of their own pupils
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testATeacherReadsTheSummariesOfTheirOwnPupils (phpunit) -->
- **GIVEN** the teacher of Groep 7
- **WHEN** they list attendance summaries
- **THEN** they see the summaries of Groep 7 pupils only

### Requirement: Existing records get their summaries
A repair step MUST count the summary of every learner with attendance records, with the same rules. A second run MUST save nothing.

#### Scenario: An upgraded school gets its summaries
@e2e exclude Repair step with no screen; covered by tests/Unit/Repair/BackfillAttendanceSummariesTest.php (testCountsEveryLearnerOnce).
- **GIVEN** a school with a year of attendance records and no summaries
- **WHEN** the app is upgraded
- **THEN** every learner with records has a summary for each school year they were marked in

### Requirement: A flag is handled from its own page

`AttendanceFlagDetail` MUST show the transitions OpenRegister allows the caller on the flag's current state, in the page header. The flag's fields MUST stay read only. A user in `instructors` or `compliance-officers` MUST be able to take up an open flag, mark an in-handling flag as reported and close a flag, without using the API.

#### Scenario: A mentor takes up an open flag
<!-- @e2e exclude covered in part by tests/Unit/Register/AttendanceFlagLifecycleShapeTest.php::testTakeUpMovesAnOpenFlagToInHandling (phpunit): the Take up transition moves open to in-handling; the exchange gate releasing the linked job is not asserted -->

- **GIVEN** an attendance flag in state `open` and a user in `instructors`
- **WHEN** the user opens the flag and chooses "Take up"
- **THEN** the flag's lifecycle is `in-handling`
- **AND** the exchange job linked to the flag is no longer held by the exchange gate

#### Scenario: A closed flag offers nothing
<!-- @e2e exclude covered in part by tests/Unit/Register/AttendanceFlagLifecycleShapeTest.php::testNoTransitionLeavesAResolvedFlag (phpunit): no transition leaves resolved, so the header has nothing to offer; the rendered header is not asserted -->

- **GIVEN** an attendance flag in state `resolved`
- **WHEN** a user in `instructors` opens it
- **THEN** the header shows no transition

#### Scenario: The fields stay read only
<!-- @e2e exclude covered by tests/unit-js/attendanceFlagPages.test.mjs 'Scenario "The fields stay read only"' (node unit test, npm run test:js-unit): both the list and the detail page are declared read only, with lifecycle transitions as the only actions -->

- **GIVEN** an attendance flag in any state
- **WHEN** a user in `compliance-officers` opens it
- **THEN** the page offers no edit of the flag's fields

### Requirement: Marking a flag as reported waits for the exchange

The "Mark as reported" action MUST succeed only when `AttendanceFlagReportGuard` allows it. When the guard refuses, the page MUST show the refusal reason and leave the flag in `in-handling`. The page MUST show the linked exchange job and its status.

#### Scenario: The exchange has succeeded
<!-- @e2e exclude covered in part by tests/Unit/Lifecycle/AttendanceFlagReportGuardTest.php::testASucceededJobAllowsTheReport (phpunit): the guard allows the report for a succeeded job; the flag moving to `reported` is OpenRegister's lifecycle engine, not asserted here -->

- **GIVEN** a flag in `in-handling` whose linked integriq job has `exchangeStatus` `succeeded`
- **WHEN** the user chooses "Mark as reported"
- **THEN** the flag's lifecycle is `reported`

#### Scenario: The exchange is still running
<!-- @e2e exclude covered in part by tests/Unit/Lifecycle/AttendanceFlagReportGuardTest.php::testTheReportIsNotSentYet (phpunit): the guard refuses the report with its reason for a job that is not succeeded (a queued job is the fixture, a running one is not); the page showing the reason is not asserted -->

- **GIVEN** a flag in `in-handling` whose linked job has `exchangeStatus` `running`
- **WHEN** the user chooses "Mark as reported"
- **THEN** the flag stays `in-handling`
- **AND** the page shows the guard's reason

#### Scenario: No exchange is linked
<!-- @e2e exclude covered by AttendanceFlagReportGuardTest::testAManualReportNeedsNoJob (phpunit; the report guard lets the `report` transition through) -->

- **GIVEN** a flag in `in-handling` without a `dataExchangeJobId`
- **WHEN** the user chooses "Mark as reported"
- **THEN** the flag's lifecycle is `reported`

### Requirement: The municipality's answer is recorded from the page

On a `reported` flag the page MUST offer "Record the municipality's answer", which asks for the MAS route and a note and runs `recordMunicipalityFeedback`. The dialog MUST NOT ask for `receivedAt` or `recordedBy`.

#### Scenario: A coordinator records the MAS route (municipality's answer is recorded from the page)
<!-- @e2e exclude partly covered by tests/Unit/Listener/MunicipalityFeedbackStampListenerTest.php::testRecorderAndReceivedAtAreSavedOntoTheJob and tests/e2e/attendance-flag-closing.spec.ts 'after the MAS route is recorded the flag can be closed': the recorder is stamped and a recorded route lets the flag close, but no test chooses "Record the municipality's answer" on the page and types the route -->

- **GIVEN** a flag in `reported`
- **WHEN** a user in `compliance-officers` chooses "Record the municipality's answer", types a MAS route and saves
- **THEN** `municipalityFeedback.masRoute` holds that route
- **AND** `municipalityFeedback.recordedBy` is that user and the flag stays `reported`

### Requirement: The flags list shows where each flag stands

The `AttendanceFlags` list MUST show the lifecycle as a column and MUST let the user filter on it.

#### Scenario: Filter on open flags
<!-- @e2e exclude covered by tests/unit-js/attendanceFlagPages.test.mjs 'Scenario "Filter on open flags"' (node unit test, npm run test:js-unit): the Open quick filter selects the open lifecycle only; the listing itself is OpenRegister's -->

- **GIVEN** flags in `open`, `in-handling` and `resolved`
- **WHEN** the user filters the list on `open`
- **THEN** only the open flags are listed
