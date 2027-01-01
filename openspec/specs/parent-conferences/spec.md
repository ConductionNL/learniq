# parent-conferences Specification

## Purpose
Plan a parent evening: a round with its scope and slot length, digital invitations and a booking window that closes on schedule. Guardians choose times, the schedule is generated, and the talk is recorded in the pupil's dossier.

## Requirements

### Requirement: Persist parent-conferences domain objects in OpenRegister

The system MUST persist `ConferenceRound`, `TeacherAvailability`, `ConferenceSignup`,
`ConferenceSlot`, `ConferenceReport` as OpenRegister objects, each with an
`x-openregister-lifecycle` block (`ConferenceRound`: `draft → invitations-sent → booking-open →
booking-closed → scheduled → completed | cancelled`; `TeacherAvailability`: `draft → submitted →
locked`; `ConferenceSignup`: `draft → submitted → scheduled | waitlisted → cancelled`;
`ConferenceSlot`: `proposed → confirmed → completed | no-show | cancelled`; `ConferenceReport`:
`draft → recorded`). Every UUID foreign key MUST use the property-level relation dialect already in
use across the register (`format: uuid` + `$ref: <SchemaTitle>` on the property itself — no
separate `x-openregister-relations` block). `ConferenceReport` MUST NOT be `appendOnly`, because its
`record` transition is an update, which Open Register refuses on an append-only schema.

#### Scenario: All five schemas persist with their declared lifecycles

<!-- @e2e exclude covered by DomainSchemaPersistenceTest::testTheFiveConferenceSchemasCarryTheirLifecycle (phpunit) -->

- **GIVEN** the parent-conferences schemas are registered
- **WHEN** a `ConferenceRound`, `TeacherAvailability`, `ConferenceSignup`, `ConferenceSlot`, and
  `ConferenceReport` are each created
- **THEN** each is stored as an OpenRegister object carrying its declared lifecycle state
- **AND** `ConferenceReport` is not `appendOnly`, so its `record` transition runs

### Requirement: A conference round declares its scope, slot duration, and buffer time

`ConferenceRound` MUST carry `cohortIds[]` (scope), `teacherIds[]` (eligible teachers),
`slotDurationMinutes` (default 10), `bufferMinutes` (walking-time gap between consecutive slots,
configurable per-round), and a booking window (`bookingOpensAt`/`bookingClosesAt`).

#### Scenario: A coordinator configures a round with a 10-minute slot and a 2-minute buffer
@e2e exclude partly covered by tests/Unit/Settings/ConferenceRoundTimingFieldsTest.php (phpunit: ConferenceRound holds slotDurationMinutes, default 10, and bufferMinutes as whole minutes the coordinator can set, and names its cohorts as a list of cohort ids, its teachers and its booking window). That every generated slot is exactly as long as the round says and keeps the buffer before the next slot of the same teacher is not asserted: the generator tests in tests/Unit/Listener/ConferenceScheduleGeneratorTest.php all use a buffer of 0.

- **GIVEN** a coordinator creates a `ConferenceRound` for a report period
- **WHEN** they set `slotDurationMinutes: 10` and `bufferMinutes: 2` for three cohorts
- **THEN** the round persists that scope and timing, and every free slot generated
  for the round is exactly 10 minutes long, and the next slot of the same availability block
  starts 2 minutes later (the round's `bufferMinutes`, which defaults to 0)
- @e2e exclude covered by ConferenceSlotSlicerTest::testATenMinuteSlotWithATwoMinuteBufferLeavesTwoMinutes (phpunit)

### Requirement: A booking window closes by itself at its time

A new booking MUST be refused once `ConferenceRound.bookingClosesAt` has passed, through the
`isBookingClosed` calculation and the booking check in `ConferenceSlotBookingStamp`. The round MUST also
move from `booking-open` to `booking-closed` by itself at that moment: the `close-booking` transition
declares `firesAt: "bookingClosesAt"`, so OpenRegister's timer sweep runs it on the system path, with no PHP
TimedJob. A declared `transition`-type `x-openregister-notifications` rule, `bookingAutoClosed`, tells the
`coordinators` group that the window has closed. A coordinator can still run `close-booking` earlier.

#### Scenario: Booking closes at the declared close time

- **GIVEN** a `ConferenceRound` in `booking-open` whose `bookingClosesAt` has passed
- **WHEN** a guardian tries to book a free time of that round
- **THEN** the booking is refused with `slot-round-closed`
- @e2e exclude covered by ConferenceSlotBookingStampTest::testATimeOutsideTheChildsOfferOrAClosedOrPlannedRoundIsRefused (phpunit)

#### Scenario: Booking closes automatically at the declared close time

- **GIVEN** a `ConferenceRound` in `booking-open` with `bookingClosesAt` in the past
- **WHEN** the declared time passes
- **THEN** the round moves to `booking-closed` without a coordinator, because `close-booking` declares `firesAt: "bookingClosesAt"`
- **AND** the declared `bookingAutoClosed` rule notifies the `coordinators` group on that transition
- @e2e exclude no screen: the move is made by the timer sweep; the declaration is asserted by ConferenceRoundBookingCloseRegisterTest (phpunit)

### Requirement: Digital invitations are a declared transition notification to the round's invited learners

Sending invitations MUST be the `ConferenceRound.send-invitations` transition (`draft →
invitations-sent`), computing `invitedLearnerIds[]` once from `cohortIds[]` → each `Cohort.learnerIds`
and persisting it onto the round, then declaring an `x-openregister-notifications` `transition`
rule with `recipients: [{kind: field, field: invitedLearnerIds}]` and an inline `subject` carrying
`nl` and `en` strings, per the verified dialect (`openspec/specs/scholiq-notifications/spec.md`).

#### Scenario: Every learner in the round's cohorts is invited
<!-- @e2e exclude covered by ConferenceInvitationActionTest::testTheRoundsCohortsAreInvitedOnce (phpunit) -->

- **GIVEN** a `ConferenceRound` scoped to two cohorts totalling 40 learners
- **WHEN** the round transitions `draft → invitations-sent`
- **THEN** `invitedLearnerIds` contains exactly the 40 learners' NC user ids
- **AND** each receives an `nc-notification` per the declared `transition` rule

### Requirement: A guardian or self-signup submission is gated by a per-object authorization guard

`ConferenceSignup`'s `submit` transition (`draft → submitted`) MUST be gated by
`ConferenceSignupGuardianGuard`, which resolves the caller's NC user id server-side (never a
client-supplied claim) and passes only when the caller is listed in the target learner's
`LearnerProfile.parentIds`, or the caller **is** the target learner (18+ self-signup). A `draft`
`ConferenceSignup` MUST NOT be considered by the scheduling generator.

#### Scenario: A linked guardian can submit a signup for their own child

<!-- @e2e exclude covered by RequestSubmitControllerTest::testAConferenceSignupTakesTenantAndLearnerRefFromTheServer, ConferenceSignupGuardianGuardTest::testLinkedGuardianPasses (phpunit) -->

- **GIVEN** a guardian whose NC user id is in `LearnerProfile.parentIds` for learner L
- **WHEN** they submit a `ConferenceSignup` naming learner L
- **THEN** the `submit` transition succeeds and the signup moves to `submitted`

#### Scenario: An unrelated user cannot submit a signup for someone else's child

<!-- @e2e exclude covered by ConferenceSignupGuardianGuardTest::testUnrelatedUserIsBlocked (phpunit) -->

- **GIVEN** an authenticated user whose NC user id is NOT in `LearnerProfile.parentIds` for learner L
  and who is not learner L
- **WHEN** they attempt to submit a `ConferenceSignup` naming learner L
- **THEN** the `submit` transition is blocked by `ConferenceSignupGuardianGuard`
- **AND** the signup remains `draft`, inert to the scheduling generator

### Requirement: Schedule generation is a declared greedy solver triggered by a round transition, not a PHP CRUD controller

`ConferenceRound`'s `generate`/`regenerate` transitions MUST be observed by an OR-event-driven
handler (`ConferenceScheduleGenerator`, an ADR-031 "cross-object write bridge" exception, matching
`ExcuseApprovalHandler`'s shape) that reads `submitted` `ConferenceSignup`s and
`submitted`/`locked` `TeacherAvailability` for the round, runs the greedy earliest-fit
submission-order algorithm (design.md), and writes `ConferenceSlot` objects. The algorithm MUST
guarantee no two `ConferenceSlot`s for the same teacher overlap, and no two `ConferenceSlot`s for
the same signup overlap. `regenerate` MUST be idempotent: it MUST NOT re-shuffle `confirmed`
`ConferenceSlot`s, and MUST re-fill only from availability freed by cancelled signups or newly
submitted availability.

#### Scenario: Conflict-free generation from sign-ups and availability

<!-- @e2e exclude covered by ConferenceScheduleGeneratorTest::testConflictFreeGenerationAcrossTeachersAndSignups (phpunit) -->

- **GIVEN** a `ConferenceRound` with submitted `TeacherAvailability` for 3 teachers and 20 submitted
  `ConferenceSignup`s each requesting 1–3 of those teachers
- **WHEN** the round transitions to `generate`
- **THEN** every produced `ConferenceSlot` is conflict-free per teacher and per signup
- **AND** every signup with all requested teachers satisfied moves to `scheduled`
- **AND** every signup with an unmet teacher-request moves to `waitlisted`, naming which request
  could not be met

#### Scenario: Republish after a last-minute cancellation does not disturb confirmed slots

<!-- @e2e exclude covered by ConferenceScheduleGeneratorTest::testRegenerateAfterCancellationFreesExactlyThatSignupsMinutes (phpunit) -->

- **GIVEN** a `scheduled` round with some `confirmed` `ConferenceSlot`s and one `ConferenceSignup`
  that just moved to `cancelled`, freeing its teacher's slot
- **WHEN** the round transitions `regenerate`
- **THEN** all `confirmed` slots are unchanged
- **AND** the freed slot becomes available to any still-`waitlisted` signup requesting that teacher

### Requirement: A gespreksverslag is recorded to the pupil dossier

A `ConferenceReport` MUST be creatable against a `completed` `ConferenceSlot`, MUST move
`draft → recorded` (the schema is not `appendOnly`, which would refuse that move), and MUST carry `narrative`, `attendeeIds[]`, `recordedBy`,
`recordedAt`, and the learner reference — mirroring `LearningPlanEvaluation`'s shape
(`lib/Settings/scholiq_register.json` `learning-plan-evaluation`) so it becomes part of the
learner's queryable record set the same way `LearningPlan`/`GradeEntry`/`AttendanceRecord` already
do (per the OSO dossier composer's existing field list, `openspec/specs/data-exchange/spec.md:25`;
adding `ConferenceReport` to that composer is an explicit future follow-up, not this change).

#### Scenario: A teacher records a conversation report after a completed slot

@e2e tests/e2e/po-parent-flows.spec.ts
<!-- @e2e exclude partly covered by ConferenceReportRegisterShapeTest::testAReportIsLinkedToItsSlotAndLearner, testRecordingMovesADraftToRecorded and testRecordingNotifiesTheLearner (phpunit: the report requires its slot, learner and teacher, moves draft to recorded through `record`, and declares a transition notification to the learner), and by conferenceReportDialog.test.mjs 'a first save creates the report from the form, records it when asked, announces and closes' (node: the dialog creates the report from the slot and records it). That the audit trail keeps each version is not asserted. -->

- **GIVEN** a `ConferenceSlot` in `completed` status
- **WHEN** the teacher records a `ConferenceReport` with a narrative and attendees
- **THEN** the report persists linked to the slot and the learner
- **AND** it transitions `draft → recorded`, and the audit trail keeps each version
- **AND** a declared `transition` notification informs the learner it was recorded

### Requirement: Frontend is declarative with two named custom views

The frontend MUST be declarative: `src/manifest.json` index+detail pages for `ConferenceRound`,
`TeacherAvailability`, `ConferenceSlot`, `ConferenceReport`. The only custom Vue views MUST be
`BookConferenceSlotsView` (the guardian/self slot-picker — genuine calendar-grid UI a generic form
cannot render) and `ConferenceScheduleBoard` (the coordinator's manual-override board for resolving
`waitlisted` signups and triggering `regenerate`). No PHP CRUD controller MUST be introduced.

#### Scenario: Booking and coordinator resolution use the two named custom views only

<!-- @e2e covered by tests/e2e/spec-coverage/manifest-declarative-surfaces.spec.ts (parent-conferences: BookConferenceSlotsView is one of exactly two custom pages; ConferenceScheduleBoard renders and no PHP CRUD controller answers) -->

- **GIVEN** the parent-conferences frontend is configured
- **WHEN** a guardian books slots and a coordinator resolves a waitlisted signup
- **THEN** the guardian's flow renders via `BookConferenceSlotsView` and the coordinator's via
  `ConferenceScheduleBoard`
- **AND** every other parent-conferences screen (round list/detail, availability list/detail, slot
  list/detail, report list/detail) is a declarative `src/manifest.json` page
- **AND** no PHP CRUD controller exists for any of the five schemas

### Requirement: A guardian without a Nextcloud account books from the parent portal
The `parent` portal contribution MUST list the conference rounds in `booking-open` that invited one of the guardian's children, the guardian's bookings, and the scheduled times for their children, and MUST offer the action `createConferenceSignup` with the round, the child and a note. A portal booking MUST be refused unless the child lists the guardian in `guardianRefs` and the round is `booking-open` and invited the child. An accepted portal booking MUST carry the child's `learnerId`, the guardian's `guardianRef`, the round's tenant, and the lifecycle `submitted`, so the scheduling generator considers it. When the guardian names no teacher the round offers, the booking MUST request the round's teachers of the child's group, or else all the round's teachers.

#### Scenario: A guardian books a conversation and sees the time
@e2e tests/e2e/po-parent-flows.spec.ts
- **GIVEN** a round for Groep 7 in `booking-open`, and guardian Fatima Hulstkamp of Vera (Groep 7) signed in to the portal
- **WHEN** she books a conversation for Vera
- **AND** the school closes booking and generates the schedule
- **THEN** her conference times list a slot with Vera's group teacher
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: A guardian cannot book for another child

<!-- @e2e exclude covered by ConferenceSlotBookingStampTest::testAGuardianCannotBookForAnotherFamilysChild (phpunit) -->
- **GIVEN** the same guardian
- **WHEN** she books naming a child that does not list her
- **THEN** the booking is refused and nothing is stored

### Requirement: Sending invitations fills the invited learners
The `send-invitations` transition MUST fill `invitedLearnerIds` (Nextcloud user ids) and `invitedLearnerRefs` (LearnerProfile uuids) from the round's cohorts, each learner once.

#### Scenario: A round for one group invites its pupils
<!-- @e2e exclude covered by ConferenceInvitationActionTest::testTheRoundsCohortsAreInvitedOnce (phpunit) -->
- **GIVEN** a round for Groep 7
- **WHEN** it moves to `invitations-sent`
- **THEN** every pupil of Groep 7 is in `invitedLearnerIds` and `invitedLearnerRefs`

### Requirement: The group teacher records the conversation report
Members of `instructors` MUST be able to create a `ConferenceReport`, and MUST be able to read and update only the reports whose `teacherId` is their own user id. Another teacher's reports stay closed to them, because a report is part of the pupil's dossier.

#### Scenario: The teacher records the gespreksverslag
@e2e tests/e2e/po-parent-flows.spec.ts
- **GIVEN** a completed slot
- **WHEN** the group teacher records a report
- **THEN** the report is stored and moves to `recorded`
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: A teacher cannot read another teacher's report
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testATeacherCannotReadAnotherTeachersReport (phpunit) -->
- **GIVEN** a report recorded by one group teacher
- **WHEN** a teacher of another group asks for it
- **THEN** it is not returned

### Requirement: A conference round books directly or by preference
A `ConferenceRound` MUST carry `bookingMode`, `direct` or `preference`. A new round without a value MUST get `direct` when the instance runs as a primary school (segment `po`) and `preference` otherwise. A round without a value MUST behave as `preference`, so a round stored before this requirement keeps its flow. A round with direct booking MUST NOT be planned by the scheduling generator.

#### Scenario: A primary school's new round books directly

<!-- @e2e exclude covered by ConferenceRoundBookingModeStampTest::testAPrimarySchoolRoundBooksDirectly (phpunit) -->

- **GIVEN** an instance running as a primary school
- **WHEN** a teacher creates a conference round without a booking mode
- **THEN** the round's `bookingMode` is `direct`
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: An old round keeps the preference flow
- **GIVEN** a round stored without `bookingMode`
- **WHEN** it moves to `scheduled`
- **THEN** the scheduling generator plans its signups as before
- @e2e exclude covered by PHPUnit `ConferenceRoundBookingModeStampTest::testAnOldRoundWithoutAModeKeepsThePreferenceFlow` and `ConferenceScheduleGeneratorTest`

### Requirement: Teachers publish free times from their availability
When a round with direct booking moves to `booking-open` (`open-booking`, or `create-free-slots` once open), every submitted or locked `TeacherAvailability` of the round MUST be cut into `free` slots of the round's `slotDurationMinutes` with `bufferMinutes` between them. A free slot MUST carry the pupils who may book it (`eligibleLearnerRefs`: the invited pupils of the teacher's own groups, or every invited pupil when the teacher teaches none of the round's groups), the teacher's name and a label in the school's time zone. A time that overlaps a slot the teacher already holds in the round MUST be skipped. A group of the round that cannot be read MUST NOT open a teacher's times to every invited pupil: when the teacher teaches none of the groups that can be read, no slot is written for that teacher and the failure is logged.

#### Scenario: The teacher creates free times
<!-- @e2e exclude covered by ConferenceFreeSlotGeneratorTest::testEveningAvailabilityIsCutIntoTenMinuteTimesWithFiveMinutesBetween (phpunit) -->
- **GIVEN** a direct round for Groep 7 and the group teacher's availability from 18:00 to 20:00
- **WHEN** booking opens
- **THEN** free slots of 10 minutes with 5 minutes between them exist for the group's pupils

#### Scenario: A group that cannot be read opens nothing
<!-- @e2e exclude covered by ConferenceFreeSlotGeneratorTest::testAnUnreadableGroupRefusesInsteadOfOpeningToEveryInvitedPupil (phpunit) -->
- **GIVEN** a direct round with a group that cannot be read, and a teacher who teaches none of its other groups
- **WHEN** booking opens
- **THEN** no free slot is written for that teacher and the failure is logged

#### Scenario: A teacher of a group without invited pupils offers nobody a time

<!-- @e2e exclude covered by ConferenceFreeSlotGeneratorTest::testATaughtGroupWithoutInvitedPupilsOffersNobody (phpunit) -->

- **GIVEN** a direct round where none of the invited pupils is in the group the teacher teaches
- **WHEN** booking opens
- **THEN** the teacher's free slots name no pupil who may book them

#### Scenario: Running it again adds only what is missing

<!-- @e2e exclude covered by ConferenceFreeSlotGeneratorTest::testRunningAgainAddsOnlyWhatIsMissing (phpunit) -->

- **GIVEN** free slots that already exist
- **WHEN** the teacher runs `create-free-slots`
- **THEN** no time is written twice

### Requirement: A parent claims one free time, atomically
A portal booking of a free time MUST be refused unless the child lists the guardian in `guardianRefs`, the round uses direct booking, is `booking-open`, invited the child and its window has not closed, and the slot is `free` and offered to the child. The check and the write MUST run under exclusive locks on the slot and on the child in the round, so two families never book the same time. A child MUST NOT hold more booked times in a round than `maxBookingsPerChild` (one when empty). An accepted booking MUST set the slot to `booked` with the child, the guardian and the booking, and the booking to `booked` with the time and the teacher.

#### Scenario: A guardian books a free time
@e2e tests/e2e/po-parent-flows.spec.ts
- **GIVEN** guardian Fatima Hulstkamp of Vera (Groep 7) signed in to the portal and a free time with Vera's teacher
- **WHEN** she books it
- **THEN** her conference times show the time as booked
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: A second booking of the same time is refused

<!-- @e2e exclude covered by ConferenceSlotBookingStampTest::testTheSecondFamilyOnTheSameTimeIsRefused (phpunit) -->

- **GIVEN** a time another booking already took
- **WHEN** a guardian books it
- **THEN** the booking is refused and the time stays with the first booking
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: A guardian cannot book for another family's child
- **GIVEN** a child that does not list the guardian
- **WHEN** she books a time naming that child
- **THEN** the booking is refused and nothing is written
- @e2e exclude covered by PHPUnit `ConferenceSlotBookingStampTest::testAGuardianCannotBookForAnotherFamilysChild` and portaliq's cross reference guard

#### Scenario: Two families at the same moment
- **GIVEN** two guardians booking the same free time at the same moment
- **WHEN** the second request arrives while the first is between its check and its write
- **THEN** the second is refused and only the first booking is written
- @e2e exclude a race cannot be timed from a browser; covered by PHPUnit `ConferenceSlotBookingStampTest::testTwoFamiliesAtTheSameMomentNeverBothGetTheTime`

### Requirement: The teacher acknowledges or declines a booked time
Only the slot's teacher, or a member of `admin`, `coordinators`, `team-leads` or `administration-managers`, MUST be able to `acknowledge` (`booked` to `acknowledged`) or `decline` (`booked` or `acknowledged` to `declined`, with a required `declineNote`). The booking MUST follow the slot, carrying the note on a decline. A declined or cancelled time MUST be offered again as a new free slot while the round is `booking-open`. A parent MUST be able to cancel a time they booked until the booking window closes, and not after.

#### Scenario: The teacher acknowledges and the parent sees it
@e2e tests/e2e/po-parent-flows.spec.ts
- **GIVEN** a time Fatima booked
- **WHEN** the teacher acknowledges it
- **THEN** Fatima's conference times show it as acknowledged
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: The teacher declines with a note

<!-- @e2e exclude covered by ConferenceSlotBookingSyncTest::testADeclinedTimeTellsTheParentWhyAndIsFreeAgain (phpunit) -->
- **GIVEN** a booked time
- **WHEN** the teacher declines it with a note
- **THEN** the booking is declined with that note, and the same time is free again

#### Scenario: Another teacher cannot answer the booking
<!-- @e2e exclude covered by ConferenceSlotTeacherGuardTest::testAnotherTeacherOrNoUserIsRefused (phpunit) -->
- **GIVEN** a time booked with one teacher
- **WHEN** another teacher acknowledges it
- **THEN** the transition is refused

#### Scenario: A late cancel is refused

<!-- @e2e exclude covered by ConferenceSlotBookingSyncTest::testEveryLatePortalCancelIsRefusedWithTheSameAnswer (phpunit) -->

- **GIVEN** a round whose booking window has closed
- **WHEN** the parent cancels her time in the portal
- **THEN** the cancel is refused

### Requirement: The guardian hears when the teacher answers a booking
The parent portal contribution MUST declare a change rule on the bookings collection (`parentConferenceSignups`, field `lifecycle`) that names its recipients by the learniq claim `guardianRef`, so the guardian who booked the time gets a message in the portal inbox when the teacher acknowledges or declines it. The acknowledgement MUST name the date and time and the teacher ("De leerkracht heeft uw gesprekstijd bevestigd: <datum tijd>, met <naam leerkracht>."). The decline MUST carry the teacher's note. Only the guardians whose portal account holds the booking's `guardianRef` and may read the booking MUST get it. Any other move of the booking MUST NOT be reported.

#### Scenario: The teacher acknowledges and Fatima reads it in her inbox
- **GIVEN** a free time Fatima booked for her child in the portal
- **WHEN** the teacher acknowledges it
- **THEN** Fatima's inbox ("Berichten") holds "De gesprekstijd is bevestigd" with the date, the time and the teacher's name
- @e2e exclude Needs the portaliq change claim-addressed-change-notices on the same instance and a DigiD stub session; checked live on the primary-school instance (conference-answer-notice T02), and the rule's shape is pinned by PHPUnit `ParentConferenceDirectBookingTest::testTheGuardianHearsWhenTheTeacherAnswersABooking`; portaliq pins the delivery in `ClaimAddressedChangeNoticeTest`

#### Scenario: A decline tells the guardian why
- **GIVEN** a time Fatima booked
- **WHEN** the teacher declines it with a note
- **THEN** Fatima's message says the time does not go ahead and carries the note
- @e2e exclude covered by PHPUnit `ParentConferenceDirectBookingTest::testTheGuardianHearsWhenTheTeacherAnswersABooking` (the rule carries `{declineNote}`) and portaliq `ClaimAddressedChangeNoticeTest::testADeclineCarriesTheTeachersNote`

#### Scenario: Another family hears nothing
- **GIVEN** a booking of another family's guardian
- **WHEN** the teacher acknowledges it
- **THEN** Fatima gets no message
- @e2e exclude covered by portaliq `ClaimAddressedChangeNoticeTest::testAnAccountThatMayNotReadTheRecordIsNotTold`; the rule addresses the booking's own `guardianRef`

### Requirement: The teacher's conference screens read words, not codes
The conference rounds, conference slots and school calendar lists MUST declare their columns, and no column MUST show the tenant, a uuid reference or a Nextcloud user id. The school calendar MUST render its start and end as dates. The slot page MUST show its readable fields first (time, teacher, status) and MUST NOT show the tenant, the signup, the eligible pupils, the teacher's user id or the guardian reference. Every status these screens show MUST have a label, and every label and schema title they show MUST have a Dutch entry.

#### Scenario: A teacher reads the list of conference slots
@e2e tests/e2e/conference-screens-read-words.spec.ts
- **GIVEN** Meester Daan opens Conference slots
- **WHEN** the list renders
- **THEN** it shows time, teacher, status, start and location
- **AND** no tenant id, uuid or user id
<!-- @e2e exclude Covered by node test tests/unit-js/conferenceSlotList.test.mjs (the five columns in order, no id columns) and conferenceScreensReadWords.test.mjs (no code columns, Dutch labels). Not asserted: the rendered table in a browser. -->

#### Scenario: A round's status reads as a word
@e2e tests/e2e/conference-screens-read-words.spec.ts
- **GIVEN** a round whose lifecycle is `booking-closed`
- **WHEN** a teacher reads the list of rounds in Dutch
- **THEN** the status reads "Boeken gesloten"
<!-- @e2e exclude covered by tests/unit-js/conferenceScreensReadWords.test.mjs 'a round\'s status reads as a word: booking-closed reads "Boeken gesloten" in the round list' (node unit test, npm run test:js-unit): the round list shows its status and the schema label translates to the Dutch word -->

#### Scenario: The school calendar reads dates
@e2e tests/e2e/conference-screens-read-words.spec.ts
- **GIVEN** a school event that starts at "2025-12-18T17:30:00+01:00"
- **WHEN** a coordinator opens the school calendar
- **THEN** the start reads as a date, not as the stored timestamp
<!-- @e2e exclude covered in part by tests/unit-js/conferenceScreensReadWords.test.mjs 'the school calendar reads its dates as dates' (node unit test, npm run test:js-unit): the calendar page formats its start and end columns as dates; the rendered text needs a browser -->

### Requirement: The teacher availability list reads words
The teacher availability list MUST show the round by name, the teacher by display name, the free time blocks as days and times in the reader's language and time zone, and the status as a label. It MUST NOT show the round's uuid, the teacher's user id or the stored JSON of the blocks. The server MUST write the teacher's display name on the availability on every create and update, replacing a value a client sends, and an upgrade MUST write it on stored availabilities.

#### Scenario: A coordinator reads the teacher availability list
@e2e tests/e2e/conference-teacher-availability-reads-words.spec.ts
- **GIVEN** Meester Daan submitted his availability for the autumn round, Thursday 15 October from 18:00 to 20:00
- **WHEN** a coordinator opens Teacher availability in Dutch
- **THEN** the row reads the round's name, "Meester Daan" and "di 10 nov 18:30 tot 20:00"
- **AND** no uuid, user id or JSON

#### Scenario: A sent teacher name is replaced
@e2e exclude Listener. Pinned by tests/Unit/Listener/ReadableCopyStampTest.php.
- **GIVEN** a client saves an availability for po-leerkracht-09 with teacherName "Iemand anders"
- **WHEN** the availability is stored
- **THEN** teacherName is the teacher's display name

### Requirement: The teacher availability page reads its times as words
The teacher availability detail page MUST show the free time blocks as days and times in the reader's language and time zone, through the same `timeBlocks` formatter as the list. It MUST NOT show the stored JSON or ISO timestamps of the blocks.

#### Scenario: A coordinator opens a teacher's availability

@e2e tests/e2e/conference-teacher-availability-reads-words.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/teacherAvailabilityReadsWords.test.mjs 'a block reads as a day and two times in Dutch' and 'the availability page leaves the user id and tenant out' (node unit test, npm run test:js-unit: the time-block formatter reads "do 15 okt, hh:00–hh:00" and the detail page lists the blocks without the user id or tenant). Not asserted: that the detail page's Times field uses that formatter -->
- **GIVEN** Meester Daan is free on Thursday 22 October from 18:00 to 20:00
- **WHEN** a coordinator opens his availability in Dutch
- **THEN** the Times field reads "do 22 okt, 18:00–20:00"
- **AND** no timestamp or JSON

### Requirement: A conference signup names its pupil's learner profile

`ConferenceSignup` MUST require `learnerRef` and MUST NOT accept a null value. The guardian's direct booking and preference request MUST send it as a required field, and the staff booking view MUST send the picked pupil's learner profile. `slotId` and `conferenceRoundId` MUST stay optional until Ruben decides how a preference request and a direct booking supply them.

#### Scenario: A staff booking names the pupil
- GIVEN a staff member who picks a round, a pupil and a teacher
- WHEN she books
- THEN the request body carries the pupil's learner profile as `learnerRef`
- @e2e exclude request body; covered by tests/unit-js/conferenceSignupBody.test.mjs

#### Scenario: A signup without the pupil is refused
- GIVEN a booking with a time but no `learnerRef`
- WHEN it is validated against the shipped `conference-signup` schema
- THEN it is refused, and the same booking with the pupil's `learnerRef` is accepted
- @e2e exclude schema contract; covered by tests/Unit/Settings/RequiredLearnerRefRegisterTest.php (testTheFragmentsAcceptThePupilAndRefuseItsAbsence)

### Requirement: A guardian books a free time or sends a preference in two forms

The parent audience MUST offer two forms. "Kies een tijd" (`bookConferenceSlot`) MUST require the child and the time (`requiredFields: [learnerRef, slotId]`). "Een gesprek met de docenten van uw kind aanvragen" (`createConferenceSignup`) MUST require the round and the child (`requiredFields: [conferenceRoundId, learnerRef]`) and MUST NOT ask for a time. Neither form may mark a field it needs as "niet verplicht". The child's "Oudergesprekken" page MUST show both forms.

#### Scenario: Book a free time
@e2e tests/e2e/po-parent-flows.spec.ts
- GIVEN a round with direct booking that invites Vera
- WHEN the guardian opens "Kies een tijd", picks Vera and a free time, and sends
- THEN the time is booked for Vera, and the time field read "Tijd" without "niet verplicht"
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: A booking without a time is refused before the write
- GIVEN the guardian on "Kies een tijd" with no time chosen
- WHEN she sends
- THEN the form names the missing time in its error summary and nothing is written
- @e2e exclude refused by portaliq's requiredFields guard (portaliq#1139, RequiredFieldsGuardTest); learniq's declaration is pinned by tests/Unit/Portal/GuardianSitePagesTest.php

#### Scenario: Send a preference
@e2e tests/e2e/po-parent-flows.spec.ts
- GIVEN a round where the school plans the times
- WHEN the guardian opens "Een gesprek met de docenten van uw kind aanvragen", picks the round and Vera, and sends
- THEN the request is stored without a time, and the form showed no time field
- @e2e exclude covered by tests/Unit/Portal/ParentPortalCollectionsTest.php::testThePreferenceFormHasNoTimeAndStoresNone (phpunit; the request form's fields are the round, the child and a note, with no slot, start or end and nothing the action sets itself), and the form is sent on the site in tests/e2e/po-parent-flows.spec.ts 'd0. the guardian books a conference through the form on the site'

### Requirement: A conference round says whether pupils may book

A conference round MUST carry `pupilMayBook`, default false. Only when it is true MAY a learner book a time of that round for herself; a guardian's booking for the same learner and round MUST then be refused as already booked, and the other way round. The round's invitation notice to a pupil MUST link to the booking page and MUST NOT carry the times themselves.

#### Scenario: Pupils may not book a parent evening
- **GIVEN** a round for groep 7 parents with `pupilMayBook: false`
- **WHEN** a pupil account tries to book a time
- **THEN** the booking is refused and no time changes
- @e2e exclude a security rule no page can show: a pupil's portal offers no booking when pupilMayBook is false, so the refusal is reachable only by a hand-made call (the guard's unit tests)

### Requirement: The guardian gets one task per child per open conference round

For every conference round in `booking-open`, the system MUST keep one invitation row per invited child. The row MUST be `open` while that child has no conversation time in the round, `booked` once the child has one, and `closed` when the round is no longer open for booking or the child is no longer invited. A booked, cancelled or declined time MUST move the child's row right after the write. The round itself MUST NOT be changed.

#### Scenario: One child booked, the other not
<!-- @e2e exclude covered by ConferenceInvitationsTest::testEachInvitedChildGetsARowAndOnlyTheOneWithoutATimeIsOpen (phpunit) -->
- **GIVEN** groep 7's round is open with Vera's time acknowledged, and groep 4's round is open with no time for Sami
- **WHEN** the invitations are written
- **THEN** Vera's row in groep 7's round is `booked` and Sami's row in groep 4's round is `open`

#### Scenario: A cancelled time asks again
<!-- @e2e exclude covered by ConferenceInvitationSyncTest::testABookedTimeEndsTheTaskAndACancelBringsItBack (phpunit) -->
- **GIVEN** Sami's row is `booked` through a booked time
- **WHEN** the guardian cancels that time
- **THEN** Sami's row is `open` again

#### Scenario: A closed round asks nothing

<!-- @e2e exclude covered by ConferenceInvitationsTest::testAClosedRoundAsksNothing (phpunit) -->
- **GIVEN** a round in `booking-closed`
- **WHEN** its invitations are synced
- **THEN** no new row is written and an open row becomes `closed`

### Requirement: A teacher enters and submits their own free times for a conference round

A teacher MUST be able to create a `TeacherAvailability` for a conference round with their user id as `teacherId` and one or more time blocks, and submit it. Submitting MUST move it from `draft` to `submitted`. Only a submitted or locked availability MUST be used when free slots are made or a schedule is planned.

#### Scenario: A teacher submits her free evening

@e2e tests/e2e/conference-teacher-submits-availability.spec.ts
- **GIVEN** a conference round "Oudergesprekken november" in `draft` or `invitations-sent`
- **WHEN** a teacher adds an availability for that round from 18:00 to 20:00 on Thursday and chooses "Submit"
- **THEN** the availability is stored with her as teacher, her display name and that block, and reads `submitted`

#### Scenario: A draft availability is not used

<!-- @e2e exclude covered by ConferenceScheduleGeneratorTest::testADraftAvailabilityIsNotUsed (phpunit) -->

- **GIVEN** a teacher's availability that is still `draft`
- **WHEN** booking opens for the round
- **THEN** no free slot is made from it

### Requirement: A guardian chooses which teachers they want to speak to in a signup

The booking page MUST let a guardian pick the round, the child and the teachers they want to speak to, in order of preference, from the round's `teacherIds`. The signup MUST store that order in `requestedTeacherIds`, and the scheduling generator MUST walk it in that order. A signup without a chosen teacher MUST NOT be submitted from that page.

#### Scenario: A guardian asks for the mentor and the maths teacher

<!-- @e2e exclude covered by tests/unit-js/conferenceTeacherOrder.test.mjs 'Scenario "A guardian asks for the mentor and the maths teacher"' (node unit test, npm run test:js-unit) -->

- **GIVEN** a round offering five teachers and a guardian linked to the child
- **WHEN** the guardian picks the round, the child, then the mentor and the maths teacher in that order, and submits
- **THEN** the signup is `submitted` with `requestedTeacherIds` holding the mentor first and the maths teacher second

#### Scenario: A teacher outside the round cannot be asked for

<!-- @e2e exclude covered by tests/unit-js/conferenceTeacherOrder.test.mjs 'Scenario "A teacher outside the round cannot be asked for"' (node unit test, npm run test:js-unit) -->

- **GIVEN** a round whose `teacherIds` do not include a certain teacher
- **WHEN** the guardian opens the teacher list
- **THEN** that teacher is not offered

### Requirement: Loading a set writes the invitations of its rounds

An example-set load writes its conference rounds without the create events that keep a round's invitation rows in step, so `occ learniq:example-set:load` MUST bring the invitation rows of every round in step once after the import (`ConferenceInvitations::syncAllRounds`) and print how many it wrote. A second load writes none. A failure is reported and does not fail the load.

#### Scenario: The vo set's mentor talks reach the pupils after one load

- **GIVEN** the vo set's round "Mentorgesprekken 3HV-B" lets pupils book and invites 27 pupils
- **WHEN** the set is loaded once
- **THEN** the load prints "Conference invitations: 27 written." and Fenna reads "Kies een tijd voor het mentorgesprek" in her Berichten
- @e2e exclude checked live on the vo set (NC 34, PostgreSQL 16); asserted in ConferenceInvitationsTest and ExampleSetLoadCommandTest
