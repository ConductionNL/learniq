# The Leaderboard page is manifest config

`LeaderboardView` on `/engagement/leaderboard` becomes a declared `type: "dashboard"` page (story 4628, a slice of the declarative pages work). The shared header and description come from the manifest. A page filter reads the active Leaderboard rows (`optionsFrom`, valued by `cohortId`) and feeds `@workspace.cohort` into a table widget on `GET /api/leaderboard/{cohortId}`, which stays the narrow authorizing controller. The opt-out switch is the one registered widget, `LeaderboardOptOutWidget`, because no library widget writes a user preference; it keeps using `/api/preferences/{key}`.

`@conduction/nextcloud-vue` moves from 2.313.0-dev.48 to 2.313.0-dev.86, which carries the page filter `optionsFrom` and the shared `endpointSource` of nextcloud-vue#3767. `LeaderboardView.vue` and its load test are removed.
