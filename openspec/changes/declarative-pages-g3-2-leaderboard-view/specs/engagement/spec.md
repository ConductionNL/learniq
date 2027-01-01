# engagement Specification (delta)

## ADDED Requirements

### Requirement: The leaderboard page is manifest config

The page `LeaderboardView` on `/engagement/leaderboard` SHALL be a manifest entry of type `dashboard` and SHALL no longer be a routed `type: "custom"` page. A page filter SHALL offer the active leaderboards by name, valued by their `cohortId`. A table widget SHALL read the ranking for the chosen cohort from `GET /api/leaderboard/{cohortId}`, showing rank, learner id, level and points, so the rights check and the projection stay the controller's: the ranking carries no field beyond `{learnerId, totalPoints, level, rank}`, so pupils do not learn each other's names (archived design 2026-07-16-engagement-gamification). The opt-out switch SHALL be a registered widget on the page that reads and writes the caller's own `leaderboardoptout` preference and says so when a save fails, leaving the switch as it was.

#### Scenario: A cohort member opens the page

- GIVEN an active leaderboard for a cohort the caller belongs to
- WHEN the caller opens `/engagement/leaderboard`
- THEN the page shows the shared header, the cohort select on that leaderboard, the opt-out switch and the ranked table

@e2e exclude covered by tests/unit-js/leaderboardPage.test.mjs (node: the manifest entry, the cohort select's source, the table's endpoint and columns, the registered widget); tests/e2e/spec-coverage/engagement.spec.ts keeps the rendered page scenario.

#### Scenario: The caller hides themselves

- GIVEN the page is open
- WHEN the caller turns on Hide me from this leaderboard
- THEN the preference is saved through `/api/preferences/leaderboardoptout` and the switch shows the saved state, and a failed save shows an error and leaves the switch unchanged

@e2e exclude covered by tests/unit-js/leaderboardPage.test.mjs 'toggling saves the preference and then moves the switch' (node).

#### Scenario: The same rights check

- GIVEN a caller who is not a member of the chosen cohort
- WHEN the table reads the ranking
- THEN the endpoint answers the same 403 as before and the table shows the refusal instead of rows

@e2e exclude the read and its rights check are unchanged and covered by the LeaderboardController tests in phpunit.
