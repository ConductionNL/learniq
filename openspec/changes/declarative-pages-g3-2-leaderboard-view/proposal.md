# The Leaderboard page is manifest config

`LeaderboardView` on `/engagement/leaderboard` becomes a declared `type: "dashboard"` page (story 4628, a slice of the declarative pages work). The shared header and description come from the manifest. A page filter reads the active Leaderboard rows (`optionsFrom`, valued by `cohortId`) and feeds `@workspace.cohort` into a table widget on `GET /api/leaderboard/{cohortId}`, which stays the narrow authorizing controller. The opt-out switch is the one registered widget, `LeaderboardOptOutWidget`, because no library widget writes a user preference; it keeps using `/api/preferences/{key}`.

The page needs `@conduction/nextcloud-vue` 2.313.0-dev.86 or later, which carries the page filter `optionsFrom` and the shared `endpointSource` of nextcloud-vue#3767; main already pins a newer release. `LeaderboardView.vue` and its load test are removed.

## Differences from the old view

- The ranking shows learner ids, as before: the controller's projection is unchanged, and pupils do not see each other's names.
- With no active leaderboard the cohort select is empty and the table reads nothing; the old "No active leaderboards" empty state is gone.
- The table does not re-read the ranking when the switch changes; the page refresh does.
- A caller outside the cohort sees the library's refusal notice with the endpoint's message instead of the old fixed sentence.
