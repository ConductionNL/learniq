## ADDED Requirements

### Requirement: My timetable is a declared dashboard page
The system MUST provide the `MyTimetable` page (route `/my-timetable`, title "My timetable") declared in the manifest as a `type: "dashboard"` page with no page component of its own. The week, its controls (whose timetable, previous, this and next week, the views, the calendar feed) and its session actions MUST be one registered widget, and the week's changes a second one. Every function the hand-written page offered MUST stay reachable with the same rights check.

#### Scenario: The page is declared, not hand-written
<!-- @e2e exclude covered by a node unit test over the assembled manifest (npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `MyTimetable` entry is read
- **THEN** its type is `dashboard`, it names no component, and `MyTimetable` is not in the registry

#### Scenario: The week loads on the declared page
- **GIVEN** a teacher with lessons this week
- **WHEN** she opens `/my-timetable`
- **THEN** the week widget shows her lessons as day columns and lesson hours, with the previous, this and next week controls

#### Scenario: Every function of the old page is still reachable
- **GIVEN** a mentor who may see her mentor class's timetable
- **WHEN** she opens `/my-timetable`
- **THEN** she can switch to the mentor class, open a session, join an online lesson, add a note, manage a session and subscribe in her calendar, and each reads the same endpoint with the same rights check as before

#### Scenario: Changes are listed in their own widget
- **GIVEN** a lesson this week was cancelled
- **WHEN** a learner opens `/my-timetable`
- **THEN** the "Changes this week" widget lists it with its reason
