# timetable-calendar-feed Specification

## Purpose
Subscribe to your own timetable in a calendar app through a private feed address, and revoke that address when you want to.

## Requirements

### Requirement: Calendar subscription feed

The system MUST let a signed-in user create a personal timetable feed address and MUST serve that user's sessions at that address as iCalendar without a session, protected by an unguessable token. A cancelled lesson MUST appear with the cancelled status, and a substitute teacher and a changed room MUST appear in the event. The feed MUST contain only what the user's timetable page shows, within the school's timetable visibility policy.

#### Scenario: A learner subscribes in their calendar
<!-- @e2e exclude covered by TimetableFeedControllerTest::testFeedServesTheOwnersLessonsAsICalendar (phpunit) -->

- **GIVEN** a learner on My timetable
- **WHEN** the learner chooses Subscribe in your calendar, copies the address and adds it to a calendar app
- **THEN** the calendar shows the learner's lessons for the coming twelve weeks with rooms

#### Scenario: A cancelled lesson is shown as cancelled
<!-- @e2e exclude covered by TimetableFeedControllerTest::testFeedServesTheOwnersLessonsAsICalendar (phpunit) -->

- **GIVEN** a lesson cancelled this morning
- **WHEN** the calendar app refreshes the feed
- **THEN** the event has the cancelled status

#### Scenario: A feed respects visibility

<!-- @e2e exclude covered by TimetableFeedControllerTest::testHiddenTeachersPolicyKeepsTheSubstitutesNameOut (phpunit) -->

- **GIVEN** a school policy that hides teacher names from learners
- **WHEN** a learner's feed is fetched
- **THEN** no teacher name is in the events

### Requirement: Revoking the feed address

The system MUST let the user reset the feed address, and the old address MUST answer 404 immediately.

#### Scenario: A leaked address is reset

<!-- @e2e exclude covered by TimetableFeedControllerTest::testResetMakesTheOldAddressAnswer404 (phpunit) -->

- **GIVEN** a user whose feed address was shared
- **WHEN** the user chooses Reset link
- **THEN** the old address answers 404 and a new address is shown

### Requirement: An administrator gives a user a feed address from the command line

The system MUST offer `occ learniq:timetable:feed-address <uid>`, which issues a new feed address for that user exactly as the user's own reset does (any earlier address answers 404 at once) and prints it on one line, so a seed or an administrator can subscribe the user's calendar with `occ dav:create-subscription`. `--base-url` MUST build the address on a given base instead of `overwrite.cli.url`, and `--webcal` MUST print the `webcal://` form. An unknown user MUST be refused without issuing anything.

#### Scenario: A seed subscribes a pupil's calendar to her timetable
@e2e exclude covered in part by tests/Unit/Command/TimetableFeedAddressCommandTest.php::testPrintsTheInstanceAddress, ::testBaseUrl and ::testUnknownUserIsRefused (phpunit): the command prints the address on the given base URL and refuses an unknown user; that `occ dav:create-subscription` then fills the calendar after a refresh is Nextcloud's own and needs a running calendar server
<!-- @e2e exclude a seed step on the command line, no DOM surface; covered by TimetableFeedAddressCommandTest::testPrintsTheInstanceAddress and ::testBaseUrl (the address the seed prints) and TimetableFeedControllerTest::testFeedServesTheOwnersLessonsAsICalendar (the feed that address serves) (phpunit) -->

- **GIVEN** the vo example set is loaded and pupil vo-leerling-121 exists
- **WHEN** the seed runs `occ learniq:timetable:feed-address vo-leerling-121 --base-url=http://localhost` and passes the printed address to `occ dav:create-subscription vo-leerling-121 Lesrooster <address>`
- **THEN** her calendar Lesrooster carries her lessons after the subscription refreshes, and no REST call was needed

#### Scenario: An unknown user is refused

<!-- @e2e exclude covered by TimetableFeedAddressCommandTest::testUnknownUserIsRefused (phpunit) -->

- **WHEN** an administrator runs the command for a user id that does not exist
- **THEN** the command fails with "No such user" and no token is stored
