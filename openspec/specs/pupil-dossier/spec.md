# pupil-dossier Specification

## Purpose
Keep one dossier per pupil with notes, behaviour incidents, wellbeing check-ins and first-aid incidents on a shared timeline. The server enforces each note's confidentiality, and a correction to a note is a new record.

## Requirements

### Requirement: Persist DossierNote, BehaviourIncident, and WellbeingCheckIn domain objects in OpenRegister

The system MUST persist `DossierNote`, `BehaviourIncident`, and `WellbeingCheckIn` as OpenRegister objects.
`DossierNote` and `WellbeingCheckIn` MUST be `appendOnly: true` (ADR-008 — a correction is a new record, never
an in-place edit of prior evidence about a named minor). `BehaviourIncident` MUST NOT be `appendOnly`, because
its `open → in-handling → resolved` transitions are updates, which Open Register refuses on an append-only
schema; the audit trail keeps each version.

`DossierNote` MUST carry `learnerId`, `authorId`, `date`, `category` (enum: `observation`, `conversation`,
`phone-call-home`, `concern`, `positive`), `body`, and `confidentiality` (enum: `team-visible`,
`care-team-only`, `private-to-author`; default `care-team-only`), plus `tenant_id`. It has no
`x-openregister-lifecycle` — it is a flat record, not a workflow.

`BehaviourIncident` MUST carry `learnerId`, `reportedBy`, `occurredAt`, `what`, a nullable `location`, a
nullable `involvedUserIds` array, `severity` (enum: `low`, `medium`, `high`), an append-only
`followUpActions` array (each entry: `recordedBy`, `recordedAt`, `action` — same shape as
`AttendanceFlag.interventions`, `lib/Settings/scholiq_register.json:8554-8592`), a nullable `resolution`,
a nullable `escalatedSupportRequestId` (`$ref: SupportRequest`), `tenant_id`, and an
`x-openregister-lifecycle` (`open → in-handling → resolved`).

`WellbeingCheckIn` MUST carry `learnerId`, `submittedAt`, `moodScale` (integer, 1-5), a nullable `comment`,
and `tenant_id`. It has no `x-openregister-lifecycle` — each check-in is a single point-in-time record.

#### Scenario: A mentor records a dossier note

<!-- @e2e tests/e2e/spec-coverage/pupil-dossier.spec.ts -->

- **GIVEN** the `pupil-dossier` schemas are registered
- **WHEN** a mentor saves a `DossierNote` for a learner with a `category` and `confidentiality`
- **THEN** the note is stored as an `appendOnly` OpenRegister object and cannot subsequently be edited
  in place

#### Scenario: A behaviour incident tracks follow-up to resolution

<!-- @e2e exclude Lifecycle transitions on a BehaviourIncident are backend/register mechanics with no
     distinct DOM surface beyond the timeline view already covered by
     tests/e2e/spec-coverage/pupil-dossier.spec.ts; transition correctness is asserted by PHPUnit
     schema-validation coverage, not a second Playwright path. -->

- **GIVEN** an open `BehaviourIncident`
- **WHEN** staff record a `followUpActions` entry and later transition it to `resolved`
- **THEN** the incident carries the full audited follow-up history and its final `resolution`, and the
  `open → in-handling → resolved` transitions are enforced by `x-openregister-lifecycle`

#### Scenario: A learner submits a wellbeing check-in

<!-- @e2e tests/e2e/spec-coverage/pupil-dossier.spec.ts -->

- **GIVEN** an authenticated learner
- **WHEN** they submit a `WellbeingCheckIn` with a `moodScale` and optional `comment`
- **THEN** the check-in is stored as an `appendOnly` OpenRegister object with `learnerId` set

### Requirement: DossierNote confidentiality is enforced server-side at the object level; per-tier RBAC beyond that floor is a named platform gap

`DossierNote.x-property-rbac.read` MUST restrict every row to `anyOf`: `role: admin`, `role: mentor`,
`role: coordinator`, or a `match` of `authorId` against `$userId` — the same `anyOf`-role-plus-self-match
shape already used by `SupportRequest`/`FraudCase`/`ExternalTrainingRecord`. This is a real, enforced,
fail-closed server-side boundary: no parent, pupil, or unrelated Nextcloud account can read a `DossierNote`
via the OpenRegister object API, regardless of its `confidentiality` value.

The `confidentiality` field's three-way distinction (`team-visible` / `care-team-only` /
`private-to-author`) MUST NOT be implemented as a UI-only filter that silently hides rows a user's object-
level grant can still fetch directly from the object API — that would contradict this requirement's premise
that confidentiality is server-enforced. At the same time, the specification MUST NOT claim a row-conditional
RBAC capability the platform does not have: `x-property-rbac` applies one static `read` policy per schema,
uniformly to every row (verified across all 22 `x-property-rbac` occurrences in `lib/Settings/
scholiq_register.json`; the register's only `allOf` usage, line 5612, is JSON-Schema field-validity
conditioning, not an RBAC combinator). Full per-row tiering between `team-visible` and `care-team-only`
therefore is NOT achievable with `x-property-rbac` at HEAD and MUST be filed as a named OpenRegister
platform-capability gap (row-conditional `x-property-rbac`, e.g. a `match` comparing one object field against
another rather than only against `$userId`) rather than approximated with client-side hiding presented as
enforcement.

#### Scenario: A user outside the enforced floor cannot read a DossierNote at all

<!-- @e2e exclude RBAC-floor denial is asserted by PHPUnit/OpenRegister RBAC coverage, not a scholiq UI
     surface — mirrors FraudCase's identical "uninvolved user cannot read at all" scenario
     (openspec/specs/exam-board/spec.md:141-145). -->

- **GIVEN** a user who is not `admin`, not `mentor`, not `coordinator`, and not the note's `authorId`
- **WHEN** that user requests the `DossierNote` object via the OpenRegister API
- **THEN** the request is denied by `x-property-rbac.read` (fail-closed), independent of the note's
  `confidentiality` value

#### Scenario: The three-way confidentiality tier is a documented gap, not a fabricated guarantee

<!-- @e2e exclude Documents an absence of capability; there is nothing to drive in a browser. Tracked as a
     tasks.md follow-up item (file an OpenRegister platform-capability issue), not a scholiq test. -->

- **GIVEN** two `DossierNote`s for the same learner, one `team-visible` and one `care-team-only`, both
  authored by different `coordinator`-role staff
- **WHEN** a third `coordinator`-role staff member (not the author of either) requests both via the object
  API
- **THEN** both are currently returned (the enforced floor from the prior scenario is the same for both
  values) — this is the honest, current behaviour, and this requirement records it as a follow-up
  platform-capability gap rather than a documentation error to be silently "fixed" by a client-side filter

### Requirement: A behaviour incident escalates by referencing SupportRequest, never duplicating it

When a `BehaviourIncident` warrants formal support, staff MUST set `escalatedSupportRequestId` to the UUID of
a `SupportRequest` (`lib/Settings/scholiq_register.json:7151-7319`) created for that purpose. The incident
schema MUST NOT re-declare `supportDomain`, `urgency`, or any other `SupportRequest` field — escalation is a
reference, not a data fork. `BehaviourIncident`'s own lifecycle (`open → in-handling → resolved`) is
independent of the linked `SupportRequest`'s lifecycle; resolving the incident does not require the
`SupportRequest` to be closed, and vice versa.

#### Scenario: An incident escalates into a SupportRequest by reference

<!-- @e2e tests/e2e/spec-coverage/pupil-dossier.spec.ts -->

- **GIVEN** a `BehaviourIncident` with no `escalatedSupportRequestId`
- **WHEN** a coordinator creates a `SupportRequest` for the same learner and links it back to the incident
- **THEN** `BehaviourIncident.escalatedSupportRequestId` is set to the new `SupportRequest`'s UUID
- **AND** no `SupportRequest` field is duplicated onto `BehaviourIncident`

### Requirement: Creation is role-restricted; WellbeingCheckIn is learner-authored

`DossierNote` and `BehaviourIncident` creation MUST be restricted via `x-openregister-authorization.create`
to `admin`/`mentor`/`coordinator` — a learner or parent MUST NOT be able to author a dossier note or
behaviour incident about themselves or anyone else. `WellbeingCheckIn` creation carries no
`x-openregister-authorization` restriction — any authenticated learner may submit their own check-in;
server-side enforcement that `learnerId` matches the submitting user is a known platform gap at create time
(the same documented gap as `SupportRequest.raisedBy`, `lib/Settings/scholiq_register.json:7274`), not a new
one introduced by this change.

#### Scenario: A learner cannot author a DossierNote about another learner

<!-- @e2e exclude Create-time role authorization is asserted by PHPUnit/OpenRegister RBAC coverage, the same
     pattern as BsaWarning/BsaDecision's create-restriction tests; no distinct DOM surface. -->

- **GIVEN** an authenticated user holding only the `learner` role
- **WHEN** they attempt to create a `DossierNote` or `BehaviourIncident`
- **THEN** the request is rejected by `x-openregister-authorization.create`

### Requirement: Frontend is declarative, surfaced on the learner dossier page, with one shared custom timeline view

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `DossierNote`,
`BehaviourIncident`, and `WellbeingCheckIn`. `LearnerProfileDetail` MUST gain three new `object-list`
widgets (one per new schema, each `filter: { learnerId: "@objectId" }`, matching the existing `lprof-*`
widget pattern, e.g. `lprof-plans`). The only custom page is `PupilDossierTimelineView` (`type: "custom"`),
needed because merging `DossierNote` + `BehaviourIncident` + `WellbeingCheckIn` with the existing
`LearningPlan`/`SupportRequest`/`DeliberationRecord` care-chain objects into one chronological feed is
conditional cross-schema composition no `object-list` widget filter can express (single-schema, single-value
equality only). No PHP CRUD controllers.

#### Scenario: Pages are manifest-declared with one shared timeline-view exception

<!-- @e2e tests/e2e/spec-coverage/pupil-dossier.spec.ts -->

- **GIVEN** the `pupil-dossier` frontend is configured
- **WHEN** the app renders `DossierNote`/`BehaviourIncident`/`WellbeingCheckIn` screens and the learner
  dossier page
- **THEN** index/detail pages and the three `LearnerProfileDetail` widgets come from `src/manifest.json`,
  the only custom page is `PupilDossierTimelineView`, and no PHP CRUD controller is added

#### Scenario: The timeline view merges notes, incidents, check-ins, and the care chain

<!-- @e2e tests/e2e/spec-coverage/pupil-dossier.spec.ts -->

- **GIVEN** a learner with a mix of `DossierNote`, `BehaviourIncident`, `WellbeingCheckIn`, `LearningPlan`,
  and `SupportRequest` records
- **WHEN** a mentor opens `PupilDossierTimelineView` for that learner
- **THEN** all of them appear in one chronologically ordered feed

### Requirement: Persist FirstAidIncident as a fourth pupil-dossier domain object

The system MUST persist `FirstAidIncident` as an OpenRegister object, `appendOnly: true` (ADR-008 — a
correction is a new record, never an in-place edit of prior evidence about a named minor), separate from
`DossierNote`, `BehaviourIncident`, and `WellbeingCheckIn`, and separate from `LearnerProfile`'s standing
`medicalConditions`/`allergies` fields (a first-aid incident is a single dated event, not a standing
condition — finding G-new-15).

`FirstAidIncident` MUST carry `learnerId`, `reportedBy`, `occurredAt`, `whatHappened`, a nullable
`treatmentGiven`, `notifiedGuardian` (boolean, default `false`), a nullable `notifiedGuardianAt`, an
append-only `followUpActions` array (each entry: `recordedBy`, `recordedAt`, `action` — same shape as
`BehaviourIncident.followUpActions`), a nullable `resolution`, `tenant_id`, and an
`x-openregister-lifecycle` (`open → in-handling → resolved`, mirroring `BehaviourIncident`).

Read access MUST be restricted server-side to admin/mentor/coordinator/the incident's own `reportedBy` (the
same tightest-common-floor `x-property-rbac` pattern as `DossierNote`/`BehaviourIncident`), and creation
MUST fire an `nc-notification` to the `mentor`/`coordinator` groups, mirroring
`BehaviourIncident.x-openregister-notifications.incidentRecorded`.

#### Scenario: A staff member records a first-aid incident

<!-- @e2e exclude a manifest-declarative object-list/detail page over an already-covered pupil-dossier
     pattern (DossierNote/BehaviourIncident); asserted by PHPUnit register-shape tests
     (ProcessingActivityCatalogueTest) and manifest validation (npm run check:manifest), not a distinct
     browser scenario beyond what pupil-dossier.spec.ts already exercises for the sibling schemas -->

- **GIVEN** the `FirstAidIncident` schema is registered
- **WHEN** a staff member saves a `FirstAidIncident` for a learner with `whatHappened` and `occurredAt`
- **THEN** the incident is stored as an `appendOnly` OpenRegister object with `lifecycle: "open"`
- **AND** a notification is sent to the `mentor`/`coordinator` groups

#### Scenario: A first-aid incident tracks follow-up to resolution

<!-- @e2e exclude lifecycle transitions on an appendOnly object are backend/register mechanics with no
     distinct DOM surface; transition correctness is asserted by the register's own
     x-openregister-lifecycle declaration, the same pattern already relied on for BehaviourIncident -->

- **GIVEN** a `FirstAidIncident` with `lifecycle: "open"`
- **WHEN** staff append a `followUpActions` entry and transition it through `startHandling` to `resolve`
- **THEN** `lifecycle` becomes `"resolved"` and `resolution` is set
- **AND** every prior `followUpActions` entry remains unchanged (append-only)

#### Scenario: Only admin, mentor, coordinator, or the reporting staff member can read an incident

<!-- @e2e exclude server-side x-property-rbac enforcement is OpenRegister's read-time gate, asserted by the
     schema's own x-property-rbac declaration plus the platform's existing RBAC test suite, not a new
     scholiq-side check -->

- **GIVEN** a `FirstAidIncident` reported by staff member A
- **WHEN** a user who is not admin, mentor, coordinator, or staff member A requests the record
- **THEN** OpenRegister's `x-property-rbac` read gate rejects the request

### Requirement: A first-aid incident is read by its reporter and runs its lifecycle

`FirstAidIncident.authorization.read` MUST grant the staff member who reported the incident, as `{"group": "authenticated", "match": {"reportedBy": "$userId"}}`, next to its `instructors` and `compliance-officers` entries. Its create and update grants MUST stay `instructors` and `compliance-officers`. `FirstAidIncident` MUST NOT be `appendOnly`, because Open Register runs `startHandling` and `resolve` as updates and refuses every update on an append-only schema. Each version of the incident stays in Open Register's audit trail.

#### Scenario: The reporter reads the incident they recorded
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testTheReporterReadsTheIncidentTheyRecorded (phpunit) -->

- **GIVEN** a `FirstAidIncident` with `reportedBy: "medewerker-007"`
- **AND** `medewerker-007` is in no staff group
- **WHEN** `medewerker-007` opens the incident
- **THEN** the incident is returned

#### Scenario: An open incident moves to in-handling
@e2e exclude Register-content invariant; pinned by tests/Unit/Register/LifecycleSchemasAreNotAppendOnlyTest.php.
- **GIVEN** a `FirstAidIncident` in `open`
- **WHEN** an instructor fires `startHandling`
- **THEN** the incident lands in `in-handling` instead of being refused as an update on an append-only schema

### Requirement: A behaviour incident is logged with what was done about it

A `BehaviourIncident` MUST record the learner, who reported it, when and where it happened, what happened, its severity, the follow-up actions and the resolution. It MUST run `open`, `in-handling` and `resolved`. It MUST NOT be append-only, so its handling transitions run, and the audit trail MUST keep each version.

#### Scenario: A mentor logs an incident and its follow-up
<!-- @e2e exclude covered by PupilDossierNotesRegisterTest::testBehaviourIncidentLifecycleAndFollowUpShape (phpunit) -->

- **GIVEN** a learner in the mentor's group
- **WHEN** the mentor logs an incident with severity `medium`, starts handling it, adds the follow-up "Gesprek met ouders" and resolves it
- **THEN** the incident is `resolved` with that follow-up, and its history shows each step

### Requirement: The pupil list shows what the school kind acts on, and its saved views count

The staff list of pupils of a group MUST offer the columns its school kind declares (po: today, absence this year, late, conference time, care; vo: signal, attendance this year, average, mentor talk; mbo: company, approved BPV hours, attendance, placement state), each in words, and saved views that show how many pupils they hold. Pupils with an open signal MUST sort first in the vo mentor view.

#### Scenario: Groep 7 on Monday morning

<!-- @e2e exclude covered by PupilListServiceTest::testGroep7OnMondayMorning (phpunit) -->
- **GIVEN** Lina has a dentist appointment until 11.30 and Hamza was reported ill
- **WHEN** Daan opens the list of groep 7
- **THEN** Lina's Vandaag reads "Tandarts tot 11.30", Hamza's "Ziek gemeld", and the view "Afwezig vandaag" reads 2

#### Scenario: The mentor's list of a vo school reads as board vaartveld/LqList

<!-- @e2e exclude covered in part by PupilListTest::testVerasRowCarriesWhatThePrimaryListShows, ::testThreeInsufficientGradesAreASignal, ::testTheSavedViewsCount and ::testPresentThisYearIsAShareOfTheSchoolDaysHeld, PupilListHeadingTest::testTheMentorClass (phpunit) and tests/unit-js/pupilListCells.test.mjs 'the signal pill names the signal, and insufficient grades their count', 'the mentor talk reads its day and time, or that no time is chosen yet' and 'under present this year: days absent and times late, nothing when neither' (node unit test, npm run test:js-unit). Not asserted: the page as drawn, with no Add, import or delete -->
- **GIVEN** the vo segment and Sanne, mentor of H4b, whose pupil Lisa has three insufficient grades, was absent one day and late twice, and booked no mentor talk
- **WHEN** Sanne opens the list of her group
- **THEN** the page is titled "Leerlingen" and offers "Mentorklas", "Al mijn klassen", "Met een signaal", "Afwezig vandaag" and "Nog geen gesprek", each with its count, and no Add, import or delete
- **AND** Lisa's row reads the pill "3 vakken onvoldoende", "97%" with "1 dag afwezig, 2 keer te laat" under it, her average with one decimal ("5,4") and "Nog niet gekozen"; a booked talk reads "di 13 okt, 16:10 uur", an open attendance flag "Afwezig zonder melding" in the error colour, and a pupil without a signal "Geen"

#### Scenario: The mentor opens her mentor class and all her classes

<!-- @e2e exclude covered by PupilListServiceTest::testTheMentorClassOpensFirst, PupilListServiceTest::testScopeAllListsEveryGroupsPupilsOnce, PupilListHeadingTest::testTheMentorClass and PupilListHeadingTest::testAnotherGroup (phpunit) -->
- **GIVEN** the vo segment and Sanne, mentor of H4b (27 pupils, 5 with a signal), who also teaches 4V1 and 5H2
- **WHEN** Sanne opens the list without naming a group
- **THEN** it lists H4b, the group she mentors, even when another of her groups sorts first, and the line under the title reads "Uw mentorklas H4b: 27 leerlingen, 5 met een signaal" (a group she does not mentor: "Klas 4V1: …"; the counts in the reader's plural forms)
- **WHEN** she picks "Al mijn klassen"
- **THEN** the list holds the pupils of every group she may open, each pupil once, and the view's count is that number

### Requirement: The pupil's page opens with a header, one next step and the people around the pupil

The pupil's page MUST open with the pupil's name, a state pill, group, age and number (and the profile or qualification with crebo where there is one), then a "Wat nu?" card with the first applicable next step (a booked conference within 14 days, a placement assessment or visit, an open signal) with at most three preparatory lines and one action. The side column MUST name the mentor, the care coordinator (or that no plan runs) and, for a student in a placement, the praktijkopleider and the BPV-begeleider.

#### Scenario: Vera's page

<!-- @e2e exclude covered by NextStepTest::testVerasBookedConferenceIsTheNextStep (phpunit) -->
- **GIVEN** Fatima booked 18.00 on 29 October and Daan confirmed it
- **WHEN** Daan opens Vera's page
- **THEN** "Wat nu?" reads "Oudergesprek op donderdag 29 oktober, 18.00 uur" with "De tijd is gekozen door Fatima Hulstkamp en door u bevestigd"


#### Scenario: A vo pupil's key figures as board vaartveld/LqDetail draws them
<!-- @e2e exclude the figures are computed server-side and the page only draws them; covered by tests/Unit/Service/Pupil/PupilFiguresTest.php::testTheFiguresReadAsTheBoard, PupilFiguresTest::testAPupilWithoutRecords, PupilFiguresTest::testOpenHomeworkCountsWorkDueThatSheDidNotHandIn and PupilNotesTest (phpunit); the tile layout and the guardian card are not asserted -->
- **GIVEN** the vo segment and Noor, whose counting grades average 6,7 with 7 of her 8 subjects sufficient, who was absent one day of the school days held so far and late twice, last on Monday 28 September
- **WHEN** her mentor opens Noor's page
- **THEN** a row of tiles above the page reads "Gemiddelde 6,7 · 7 van 8 vakken voldoende", "Aanwezig 98% · 1 dag afwezig" and "Te laat 2 · laatst op ma 28 sep", and the header reads her age as "16 jaar"
- **AND** a pupil without grades shows no line under the average, and one never absent reads "Geen dagen afwezig"
- **AND** the Overview's first card after "Wat nu?" is "Cijfers per vak": per subject a bar out of 10 with the average at its end, and "Onder 5,5" on a subject whose average is under 5,5 ("Voldoende vanaf 5,5" in the card header)
- **AND** a grade on a scale that is no number from 1 to 10 (a band such as onvoldoende/voldoende/goed) counts in no average, on the page or in the list, and the list's signal pill counts subjects: "1 vak onvoldoende", "3 vakken onvoldoende"
- **AND** a fourth tile reads "Open huiswerk 1 · Leesverslag inleveren, vandaag": her published work due today or earlier that she has not handed in (a hand-in submitted, late or returned closes it; a test, an assignment with a curriculum plan component, is no homework), naming the open work due last with "vandaag" or "sinds <dag>"; with nothing open it reads "0 · Niets open"
- **AND** the side column opens with "Ouder of verzorger": each guardian of her profile (guardianRefs) by name with initials and "Heeft gezag" or "Geen gezag", above the people around her; a pupil without a linked guardian reads "Er is nog geen ouder of verzorger gekoppeld" (GET /api/pupils/{id}/page answers `guardians`)
- **AND** after "Cijfers per vak" the Overview shows "Notities van docenten" ("Alleen zichtbaar voor het team"): her dossier notes the team may read (confidentiality team-visible) plus the reader's own of any tier, the newest three in the order they were written, each with the author's initials, a line "Mehmet Demir, Wiskunde A · do 1 okt" naming the subject the author teaches her group (the author alone when they teach it nothing, "U" for the reader's own note) and the note; a care-team-only or private note of someone else never shows there; with none it reads "Nog geen notities van docenten" (GET /api/pupils/{id}/page answers `notes`)

### Requirement: The pupil's page shows her attendance this school year per week

The vo pupil's page MUST show a card "Aanwezigheid dit schooljaar" (board vaartveld/LqDetail): a row per week from the school year's first week (at most the latest 18 weeks) up to this week, a column per weekday Monday to Friday, and per school day a square: grey for a day held, outlined for today, blank for a day to come or before the school year. A day with an attendance record that is absent without permission, absent with permission, left early or late (the first of these the day has) MUST carry that kind's one-letter mark in the reader's language (nl O, G, V, L; en U, A, E, L) in its tone, with the kind and the reasons given as its tooltip. Under the grid a legend MUST count each kind this school year ("1 dag geoorloofd afwezig", "2 keer te laat"), naming the reason when the kind had only one, and, when she was never absent without permission, the line "Geen uren zonder melding". GET /api/pupils/{id}/page answers it as `attendanceWeeks` (`columns`, `rows`, `legend`, `note`), drawn by nextcloud-vue's `mark-grid` widget. A kind is a record status, never read from the free-text reason.

#### Scenario: Fenna's autumn
<!-- @e2e exclude covered by PupilAttendanceWeeksTest::testWeeksAndWeekdays, ::testMarkedDaysTodayAndDaysToCome and ::testLegendAndNote (phpunit) -->
- **GIVEN** the vo segment, the school year starting on Monday 17 August 2026, and Fenna, absent with permission on one day ("Ziek gemeld door ouder") and late twice in the first hour
- **WHEN** her mentor opens Fenna's page in week 50
- **THEN** the card shows Week 34 to Week 50 under "ma di wo do vr", a G on the sick day and an L on each late day, today outlined and the rest of week 50 blank
- **AND** the legend reads "G · 1 dag geoorloofd afwezig: Ziek gemeld door ouder" and "L · 2 keer te laat: Te laat in het eerste uur", above "Geen uren zonder melding"

### Requirement: The conversation with the guardians is on the pupil's page

The pupil's page MUST show the newest messages between staff and this pupil's guardians, read through portaliq's staff message endpoints for conversations about this pupil, and MUST let a member of staff who is a participant reply from the page. Staff who are no participant MUST NOT read them.

#### Scenario: A question about topography
- **GIVEN** Fatima asked on 27 September whether Vera must know the topography by heart
- **WHEN** Daan opens Vera's page
- **THEN** he reads the question and his answer of 28 September, and can send a new message to Vera's parents
- @e2e exclude cross-app read; spec-only proposal
