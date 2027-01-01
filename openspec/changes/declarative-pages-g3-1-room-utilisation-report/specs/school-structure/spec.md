# school-structure Specification (delta)

## ADDED Requirements

### Requirement: The room use page is manifest config

The page `RoomUtilisationReport` on `/reports/room-use` SHALL be a manifest entry of type `dashboard` with no grid widgets, and SHALL no longer be a routed `type: "custom"` page. Its body SHALL be the one section `RoomUtilisationReport`, which keeps the filters, the room table, the weekday by hour grid, the lessons without a room, the opening hours editor and the CSV export, and SHALL draw no page header of its own.

#### Scenario: A planner opens the page

- GIVEN a period with lessons in rooms
- WHEN a planner opens `/reports/room-use`
- THEN the page shows the shared header with the intro, and the body shows the filters, the room table and the weekday grid

@e2e exclude covered by roomUsePageManifest.test.mjs (the manifest entry and the section registration) in node; room-use.spec.ts stays the Playwright scenario for the rendered page.

#### Scenario: The same rights check

- GIVEN a user the report endpoint refuses
- WHEN the section reads the report
- THEN the endpoint answers the same refusal as before

@e2e exclude the read and its rights check are unchanged and covered by the report controller tests in phpunit.
