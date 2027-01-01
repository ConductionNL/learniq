## ADDED Requirements

### Requirement: My timetable is a declared dashboard page
The system MUST provide the `MyTimetable` page (route `/my-timetable`, title "My timetable") declared in the manifest as a `type: "dashboard"` page with no page component of its own. The week, its controls (whose timetable, previous, this and next week, the views, the calendar feed), today's changes and its session actions MUST be one registered widget. Every function the hand-written page offered MUST stay reachable with the same rights check, and over the lesson-hour grid the widget MUST keep the heading "Week timetable" ("Weekrooster") that the scenario "A school opens on the week as lesson hours" names.

#### Scenario: The page is declared, not hand-written
<!-- @e2e exclude covered by a node unit test over the assembled manifest (npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `MyTimetable` entry is read
- **THEN** its type is `dashboard`, it names no component, and it mounts the registered widget `MyTimetableWeekWidget`

#### Scenario: The week loads on the declared page
<!-- @e2e tests/e2e/my-timetable-declared.spec.ts -->
- **GIVEN** a teacher with lessons this week
- **WHEN** she opens `/my-timetable`
- **THEN** the week widget shows her lessons as day columns and lesson hours, with the previous, this and next week controls

#### Scenario: Every function of the old page is still reachable
<!-- @e2e tests/e2e/my-timetable-declared.spec.ts, with the session actions asserted in tests/unit-js/myTimetablePage.test.mjs -->
- **GIVEN** a mentor who may see her mentor class's timetable
- **WHEN** she opens `/my-timetable`
- **THEN** she can switch to the mentor class, open a session, join an online lesson, add a note, manage a session and subscribe in her calendar, and each reads the same endpoint with the same rights check as before

#### Scenario: Today's changes are listed on the page
<!-- @e2e exclude the changes card is the old page's markup moved unchanged into the widget; tests/unit-js/myTimetablePage.test.mjs asserts it stays -->
- **GIVEN** a lesson today was cancelled
- **WHEN** a learner opens `/my-timetable`
- **THEN** the "Today's changes" card in the week widget lists it with its reason
