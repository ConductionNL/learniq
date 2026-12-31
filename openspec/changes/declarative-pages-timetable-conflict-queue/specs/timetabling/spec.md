## ADDED Requirements

### Requirement: The timetable conflict queue is a declared index page
The system MUST provide a `TimetableConflictQueue` page (route `/timetable-conflict-queue`) declared in the manifest as a `type: "index"` page on the `timetable-conflict` schema, so it renders with no page component of its own. It MUST list open conflicts by default, offer "Acknowledged" as a second filter, offer Acknowledge on an open conflict and Resolve on an open or acknowledged one as lifecycle transitions, and MUST offer "Import a timetable" as a header action that opens the import dialog. It MUST NOT edit a Session.

#### Scenario: A coordinator acknowledges and resolves a conflict
<!-- @e2e exclude covered by tests/unit-js/timetableConflictQueuePage.test.mjs (node unit test, npm run test:js-unit) -->
- **GIVEN** a conflict with lifecycle `open`
- **WHEN** the coordinator uses Acknowledge and then Resolve on its row
- **THEN** the page posts the `acknowledge` and then the `resolve` transition on that conflict and writes nothing else

#### Scenario: The page has no component of its own
<!-- @e2e exclude covered by tests/unit-js/timetableConflictQueuePage.test.mjs (node unit test, npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `TimetableConflictQueue` entry is read
- **THEN** its type is `index`, it names no component, and `TimetableConflictQueue` is not in the registry
