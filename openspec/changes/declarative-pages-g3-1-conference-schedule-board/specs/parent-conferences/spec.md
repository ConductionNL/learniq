# parent-conferences Specification (delta)

## ADDED Requirements

### Requirement: The conference schedule board page is manifest config

The page `ConferenceScheduleBoard` on `/conferences/schedule-board` SHALL be a manifest entry of type `dashboard` with no grid widgets, and SHALL no longer be a routed `type: "custom"` page. Its body SHALL be the one section `ConferenceScheduleBoard`, which keeps the round picker, the waitlisted signups, the manual slot action and the regenerate trigger, and SHALL draw no page header of its own.

#### Scenario: A coordinator opens the board

- GIVEN a round with waitlisted signups
- WHEN a coordinator opens `/conferences/schedule-board`
- THEN the page shows the shared header and the body shows the waitlisted signups with their unmet teacher request

@e2e exclude covered by conferenceScheduleBoardPageManifest.test.mjs (the manifest entry and the section registration) in node; the rendered page stays covered by manifest-declarative-surfaces.spec.ts.

#### Scenario: The same rights check

- GIVEN a user the register refuses
- WHEN the section creates a manual slot or regenerates the round
- THEN the register answers the same refusal as before

@e2e exclude the writes and their rights checks are unchanged and covered by the conference guard tests in phpunit.
