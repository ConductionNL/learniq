# personal-timetable Specification

## Purpose
Show each signed-in user their own lessons and today's changes, with room, substitute and cancellation. The school sets whose timetables each role may open, and a display screen shows today's lessons without personal data.

## Requirements

### Requirement: A signed-in user can see their own upcoming sessions

The system MUST provide a personal timetable that returns the caller's own scheduled
`Session` objects for a time window. The caller's sessions MUST be resolved by first
determining the cohorts the caller belongs to — as a teacher via `Cohort.teacherIds`, and
as a learner via `Cohort.learnerIds` and/or `Enrolment.cohortId` — then returning the
`Session` objects whose `cohortId` is one of those cohorts and whose `startsAt`/`endsAt`
fall within the requested window, ordered by `startsAt`. Each returned Session MUST additionally project
`roomId` and, when set, the referenced `Room`'s `name`/`capacity`/`facilities`, plus `lifecycle`,
`substituteTeacherId`, `changeReasonKind`, and `changeReason` — so a caller can see, from their own
timetable alone, that a Session has been cancelled or has a substitute teacher, without a separate lookup.
The response MUST also include a same-day `changes` list: `Session` objects belonging to the caller's own
cohorts whose `cancel` or `substitute-teacher` transition occurred today (regardless of whether the
Session's own `startsAt` falls inside the requested `from`/`to` window) — the "dagrooster" surface for
today's disruptions to a caller's schedule. All reads MUST go through OpenRegister `ObjectService` so RBAC
and tenancy scope the result; the caller MUST NOT receive a session for a cohort they do not belong to, and
MUST NOT receive another cohort's `TimetableConflict` data (that queue remains admin/coordinator-only). A
caller with no cohorts MUST receive an empty timetable (not an error) and an empty `changes` list.

#### Scenario: A learner sees this week's sessions for their enrolled cohorts

@e2e tests/e2e/spec-coverage/personal-timetable.spec.ts
<!-- @e2e exclude covered by TimetableControllerTest::testLearnerSeesEnrolledCohortSessions (phpunit) -->

- **GIVEN** a learner enrolled in one or more cohorts that have scheduled sessions this week
- **WHEN** the learner requests their timetable for the current week
- **THEN** the system MUST return the `Session` objects for those cohorts within the week, ordered by `startsAt`, each with `title`, `startsAt`, `endsAt`, `location`, `roomId` (and resolved Room detail when set), `lifecycle`, `substituteTeacherId`, `changeReasonKind`, and `changeReason`
- **AND** sessions of cohorts the learner is not in MUST NOT appear

#### Scenario: A teacher sees the sessions of the cohorts they teach

@e2e tests/e2e/spec-coverage/personal-timetable.spec.ts
<!-- @e2e exclude covered by TimetableControllerTest::testTeacherSeesTaughtCohortSessions (phpunit) -->

- **GIVEN** a teacher listed in `teacherIds` of one or more cohorts with scheduled sessions
- **WHEN** the teacher requests their timetable
- **THEN** the system MUST return the sessions of the cohorts they teach for the window, with the same
  Room/substitution detail projected

#### Scenario: A user with no cohorts gets an empty timetable

<!-- @e2e exclude covered by TimetableControllerTest::testNoCohortsReturnsEmptyOk (phpunit) -->

- **GIVEN** a signed-in user who is neither a teacher of nor enrolled in any cohort
- **WHEN** they request their timetable
- **THEN** the system MUST return an empty list (HTTP 200) and an empty `changes` list, never an error

#### Scenario: Today's cancellation surfaces in the dagrooster changes list even for a future Session

<!-- @e2e exclude covered by TimetableControllerTest::testTodaysCancellationSurfacesInChangesRegardlessOfWindow (phpunit) -->

- **GIVEN** a learner enrolled in a cohort with a Session scheduled for tomorrow
- **WHEN** a teacher cancels that Session today
- **THEN** the learner's timetable response for today includes the cancelled Session in its `changes` list,
  even though the requested window is "today" and the Session's own `startsAt` is tomorrow

### Requirement: The timetable is a read surface only, over existing objects

The personal timetable MUST NOT introduce a new schema, new storage, or a scheduling
engine. It MUST consume the existing `Session`, `Cohort`, and `Enrolment` objects through
`ObjectService`. Creating or editing sessions remains owned by the existing session /
attendance surfaces; the timetable only reads. Projecting `Room` detail, substitution fields, and the
same-day `changes` list added by this change MUST NOT change this invariant: every projected field is read
from the existing `Session`, `Cohort`, `Room`, and `Enrolment` objects (the `Room`/substitution fields being
additive `Session` fields introduced by the `school-structure` delta of this same change, and `Room` being a
pre-existing read-only lookup) through `ObjectService`; `TimetableController` gains no new write endpoint.

#### Scenario: No new persisted state is created by viewing a timetable

- **WHEN** any user opens their timetable
- **THEN** the system MUST only read existing `Session`/`Cohort`/`Enrolment` objects
- **AND** MUST NOT create or mutate any object

@e2e exclude read-only invariant asserted by the controller unit test (no write calls).

#### Scenario: Viewing the extended timetable, including the same-day changes list, still creates no persisted state
<!-- @e2e exclude covered by TimetableControllerTest::testReadOnlyNeverWrites (phpunit): the timetable read never calls saveObject; its three routes are all GET and the controller holds no save call -->


- **WHEN** any user opens their timetable, including the same-day `changes` list and Room/substitution
  projection
- **THEN** the system only reads existing `Session`/`Cohort`/`Room`/`Enrolment` objects
- **AND** MUST NOT create or mutate any object, and no new controller write endpoint is added


### Requirement: A teacher adds a note to a lesson

A teacher of a lesson's cohort, the lesson's substitute, or a user in `team-leads` or `compliance-officers` MUST be able to add a note with an optional topic to one lesson, or to every lesson of the same cohort and course in chosen weeks, for learners or for the covering teacher. An instructor who does not teach or cover the lesson MUST NOT be able to write a note on it.

#### Scenario: A teacher sets a topic for next week's lessons
<!-- @e2e exclude covered by tests/unit-js/lessonNotes.test.mjs 'a series note lands on the same lesson in the next weeks only' (node unit test, npm run test:js-unit) -->

<!-- @e2e tests/e2e/lesson-note.spec.ts ('a teacher adds a note for this lesson and next week'), with lessonNotes.test.mjs 'a series note lands on the same lesson in the next weeks only' (node test) for the weeks after it -->

- **GIVEN** the teacher of "Wiskunde B, 4 havo" on the lesson page of Tuesday's lesson
- **WHEN** the teacher chooses "Add note", enters "Hoofdstuk 4: kansrekening, neem je rekenmachine mee", ticks the next three weeks and saves
- **THEN** each of the four Tuesday lessons shows the note

#### Scenario: A teacher cannot write on another teacher's lesson

<!-- @e2e exclude Creating-event rule; covered by LessonNoteAuthorGuardTest::testOtherCohortTeacherIsRefused. -->

- **GIVEN** an instructor who does not teach or cover the lesson
- **WHEN** they create a `lesson-note` for it through the object API
- **THEN** the write is refused

### Requirement: Learners see a lesson's note in their timetable

The personal timetable MUST show learners the notes for learners on their own lessons, with the topic on the lesson and the text in its detail. A note for the covering teacher MUST NOT reach a learner through any route.

#### Scenario: A learner reads the topic before class
<!-- @e2e exclude covered by LessonNoteReaderTest::testPlanninqLessonMatchesOnTheReference (phpunit), which attaches the learner-audience notes to their lessons -->

<!-- @e2e exclude covered by LessonNoteReaderGoldenTest::testNotesPerCallerMatchGolden (phpunit: the learner reads the learner note on her lesson, topic and text; the marker itself is drawn by MyTimetable from that answer) -->

- **GIVEN** learner m.yilmaz in "Wiskunde B, 4 havo" and a learner note on Tuesday's lesson
- **WHEN** m.yilmaz opens "My timetable"
- **THEN** Tuesday's lesson shows a note marker and, opened, the topic and text

### Requirement: A substitute teacher sees the lessons they cover

The personal timetable MUST include the lessons where the caller is the substitute teacher, marked as cover, with all notes of those lessons, including the notes for the covering teacher.

#### Scenario: A substitute reads the cover note

<!-- @e2e exclude covered by TimetableControllerTest::testSubstituteSeesTheCoverNote (phpunit) -->

- **GIVEN** teacher e.devries assigned as substitute for Tuesday's "Wiskunde B, 4 havo", which has a cover note
- **WHEN** e.devries opens "My timetable"
- **THEN** Tuesday shows that lesson marked "Cover"
- **AND** its detail shows the cover note

### Requirement: A school sets whose timetables each role may see

A user in `team-leads` or `compliance-officers` MUST be able to set, for learners and for instructors, which group, teacher and room timetables they may open: own only, related (for a learner, the teachers and rooms of their own lessons), or all. Without a setting the defaults MUST apply: learners their own groups and related teachers and rooms, instructors all.

#### Scenario: A school lets learners see every room

<!-- @e2e exclude covered by TimetableVisibilityServiceTest::testSchoolPolicyOverridesTheDefaults (phpunit) -->

- **GIVEN** a team lead on the learniq settings page
- **WHEN** they set learners to see all rooms and save
- **THEN** a learner's timetable picker lists every room of the school

### Requirement: A user opens another timetable the school allows

Learniq MUST offer a Timetables page where a user picks a group, teacher or room and sees that week's lessons, listing only the timetables the policy allows the user, and `GET /api/timetable/of` MUST refuse any other with a reason.

#### Scenario: A learner looks up their maths teacher

<!-- @e2e exclude covered by TimetableVisibilityServiceTest::testLearnerRelatedTeachersAndRooms (phpunit) -->

- **GIVEN** learner m.yilmaz whose lessons include "Wiskunde B" taught by j.devries, and the default policy
- **WHEN** m.yilmaz opens "Timetables", chooses teachers and picks j.devries
- **THEN** the week shows j.devries's lessons

#### Scenario: A learner cannot open another group

<!-- @e2e exclude Access rule on an endpoint; covered by TimetableVisibilityServiceTest::testLearnerOwnGroupsOnly. -->

- **GIVEN** the default policy and learner m.yilmaz in 4 havo A
- **WHEN** m.yilmaz requests `GET /api/timetable/of?kind=cohort` for 5 vwo B
- **THEN** the answer is 403 saying the school does not allow it

### Requirement: The API follows the same line

`Session` MUST carry an authorization block under which only staff groups read sessions through the object API, so that a learner cannot read lessons outside the policy by calling the object API. Every learner-facing screen MUST read lessons through learniq's timetable endpoints.

#### Scenario: A learner cannot list all lessons

<!-- @e2e exclude Register authorization on the object API; covered by TimetableVisibilityRegisterTest. -->

- **GIVEN** a learner in no staff group
- **WHEN** they list `session` objects through OpenRegister's object API
- **THEN** no lesson comes back

### Requirement: An administrator sets up a display screen

A user in `team-leads` or `compliance-officers` MUST be able to create a display screen for a location, limited to chosen rooms or groups, choose whether it shows today, today and tomorrow, or changes only, and get its secret address once. They MUST be able to renew or revoke the address; a revoked address MUST stop working at once. The stored secret MUST be a hash that no route returns.

#### Scenario: A team lead puts the hall screen live
<!-- @e2e tests/e2e/spec-coverage/timetabling-display-screens.spec.ts (the address shown once is also pinned by DisplayScreenServiceTest::testHashStoredTokenReturnedOnce) -->

- **GIVEN** a team lead on the display screens page
- **WHEN** they create "Aula gebouw A" for the main location showing today, and choose "Create address"
- **THEN** the address is shown once, with a note that it will not be shown again

### Requirement: A display screen shows today's lessons and changes without a signed-in user

The screen's address MUST show, without a signed-in user, the day's lessons in its scope with time, group, subject, room and, when set, the teacher code, with cancelled lessons and lessons with another teacher or room marked. The page MUST refresh itself every minute and MUST keep showing the last data with the time it was updated when a refresh fails.

#### Scenario: The hall screen shows a cancelled lesson

<!-- @e2e exclude covered by DisplayScreenPublicControllerTest::testCancelledLessonIsMarked (phpunit: the 4 havo lesson Wiskunde B at 10:15 comes back from the screen's token address marked cancelled, with group and room) -->

- **GIVEN** the screen "Aula gebouw A" and the lesson "Wiskunde B, 4 havo" at 10:15 cancelled this morning
- **WHEN** the screen's browser opens its address
- **THEN** the list shows the 10:15 lesson for 4 havo marked cancelled

#### Scenario: A revoked address shows nothing

<!-- @e2e exclude covered by DisplayScreenServiceTest::testRevokedTokenIsRefused, DisplayScreenPublicControllerTest::testRevokedTokenIsNotFound (phpunit) -->

- **GIVEN** a screen whose address was revoked
- **WHEN** anyone requests `GET /api/public/display/{token}` with the old token
- **THEN** the answer is 404

### Requirement: A display screen never shows personal data

The screen's output MUST NOT contain a learner's name or id, a user id, the free-text reason of a change, or the people affected by a change.

#### Scenario: A sick teacher's reason stays private

<!-- @e2e exclude covered by DisplayScreenPublicControllerTest::testCancelledLessonIsMarked, DisplayScreenPublicControllerTest::testOutputKeysArePinned (phpunit) -->

- **GIVEN** a cancelled lesson with the reason "Meneer De Vries is ziek"
- **WHEN** the screen loads its data
- **THEN** the lesson is marked cancelled
- **AND** the answer holds no reason text and no names of learners

### Requirement: A teacher reads her week as day columns and lesson hours

learniq MUST offer a week page with the working days as columns and the school's lesson hours as rows, placing each session the user teaches or covers in its hour with subject, group and room, marking today, and marking a changed session (room, cancelled, substitute) with a pill in words. A moved session's pill MUST name its new room, and its line MUST name the room it left. A mentor MUST be able to switch to her mentor class's week. A session MUST open its own page.

#### Scenario: Week 41 for Sanne Kramer
<!-- @e2e exclude covered in part by tests/unit-js/weekGrid.test.mjs 'isoWeek numbers the week by ISO 8601' and 'the week reads as its working days in words, the month named once when they share it' (node unit test, npm run test:js-unit: 5 to 9 October 2026 is week 41 and reads "maandag 5 through vrijdag 9 oktober"). Not asserted: the lesson and meeting counts in the heading, Monday marked as today, and the rendered page -->
- **GIVEN** Sanne has 20 lessons and 1 meeting from Monday 5 to Friday 9 October
- **WHEN** she opens Weekrooster
- **THEN** the heading reads "Week 41 · maandag 5 tot en met vrijdag 9 oktober · 20 lessen en 1 overleg" and Monday is marked today

#### Scenario: A change from the roosterkamer

<!-- @e2e exclude covered by SessionMoveNoticeHandlerTest::testARoomMoveRecordsTheRoomItLeft, SessionMoveNoticeHandlerTest::testATimeMoveRecordsNoRoomItLeft, SessionMoveNoticeHandlerTest::testALocationMoveRecordsTheLocationItLeft (phpunit) -->
- **GIVEN** the roosterkamer moves Wednesday's third hour of V4c from room 1.12 to room 0.14
- **WHEN** the week is opened again
- **THEN** that lesson reads "Nederlands · niet in 1.12" with the pill "Lokaal 0.14"

#### Scenario: A school opens on the week as lesson hours
<!-- @e2e exclude covered by tests/unit-js/weekGrid.test.mjs 'a school opens its timetable on the lesson hours, any other segment on the week list', 'each session sits in its day and the row of its start time; the group leads, subject and room follow (board vaartveld/LqBoard)' and 'the week reads as its working days in words, the month named once when they share it' (node unit test, npm run test:js-unit) -->
- **GIVEN** the workspace segment is `po` or `vo`
- **WHEN** a teacher opens her timetable
- **THEN** the page is titled "Weekrooster" and shows the lesson-hour grid, with the week in words under the title ("Week 41 · maandag 5 tot en met vrijdag 9 oktober · 20 lessen"), the mentor switch and previous / "Deze week" / next beside it, and under the grid "Klik op een les voor de aanwezigheid, het huiswerk en de leerlingen. Wijzigingen komen van de roosterkamer en staan hier meteen."
- **AND** each lesson leads with its group ("H4b") and reads subject and room on the line below ("Nederlands · 1.12")
- **AND** the week list, today's view and the calendar subscription are in the page's options menu
- **AND** any other segment opens on the week list as before

#### Scenario: Today's registers, a test, the breaks and her next lesson
<!-- @e2e exclude covered by tests/unit-js/weekGrid.test.mjs 'a lesson's pill: its change first, then today's register, then its test', 'a quarter of an hour or more between two lesson hours is a break band; a shorter gap is not' and 'the next lesson is the first one still to start that is not cancelled; it is marked and says so' (node unit test) and WeekLessonStatesTest::testTodaysStartedLessonsSayWhatTheirRegisterSays and ::testALessonWithAPlannedAssignmentHoldsATest (phpunit) -->
- **GIVEN** it is Monday 11:00 and Sanne's first hour of today has a filled register and her second none, her Wednesday fifth hour holds a test and her next lesson is the fourth hour
- **WHEN** she opens Weekrooster
- **THEN** the first hour reads the pill "Ingevuld", the second "Nog invullen", Wednesday's fifth hour "Toets", and the fourth hour is outlined and its line ends in "straks"
- **AND** a band "Pauze · 10:10–10:30" lies across the week wherever a quarter of an hour or more falls between two lesson hours
- **AND** the register pill is given only for a started lesson of today that she teaches; a lesson's change (cancelled, cover, another room) goes before it

### Requirement: A training planner sees this week's course days with their occupancy

For a training provider, Today MUST show this week's five days with each course day's course, trainer, room and occupancy "{booked} van {capacity}" with a bar, and a day without a course day MUST read so in words.

#### Scenario: A free day
<!-- @e2e exclude covered by tests/unit-js/plannerWeekStrip.test.mjs 'a Monday without a course day is an empty day that is not past, and the page words it in Dutch' (node unit test) -->
- **GIVEN** no course day on Monday 5 October
- **WHEN** Sophie opens Today
- **THEN** Monday reads "Geen cursusdag. De hal is vrij."
