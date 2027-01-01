# The item analysis page is manifest config

## Why
`ItemAnalysisView` on `/assessments/items/:itemId/analysis` is a 436-line hand-written page. It reads the item's title, every `item-statistics` row and filters them to the item in the browser, and, with `?assessmentId=`, the assessment's `assessment-reliability` row. It draws a card per assessment with the sample size, p-value and item-total correlation, a bar pair per answer option (high-scoring against low-scoring group), and a reliability card with Cronbach's alpha. It shares none of the fleet's header, actions or cards, and it hides its content from non-staff in the browser only.

Story: ConductionNL/learniq#4623, split from #4159.

## What changes (plan, built over several runs)
- A small endpoint, `GET /api/items/{itemId}/analysis` (optional `assessmentId`), read as the caller, returns one answer for the page: the item's title, a statistics row per assessment (sample size, p-value, item-total correlation, whether there is enough data), the distractor counts flattened to chart series, and the reliability figure when an assessment is named. `item-statistics` and `assessment-reliability` stay staff-only through their schema authorization; the endpoint reads with the caller's rights, so a learner gets nothing.
- `ItemAnalysisView` becomes a declared `detail` page over the `item` schema (`objectId: @route.itemId`, because an endpoint source fills `@objectId` in its URL and has no route token) whose widgets share that one endpoint (`endpointSource`, nextcloud-vue#3767): a table of the per-assessment figures, a bar chart of the distractors, and a reliability table. An assessment select in the page header (`@workspace.assessmentId`) replaces the `?assessmentId=` query, which nothing linked to. An unknown item, or one the reader may not see, renders the shared not-found state.
- `@conduction/nextcloud-vue` moves to a dev release that carries #3767 (`2.313.0-dev.48`, the current pin, predates it).
- `ItemAnalysisView.vue`, its registry entry, its CSS and its specs are deleted; the link from `ItemAuthorView` keeps working because the route and page id stay the same.

## Impact
- Capability `navigation`: the item analysis page is declared, not custom.
- New route and controller for the analysis read, with unit tests. A Newman request (staff 200, learner refused) follows with the release-tier suite.
- `src/manifest.d/learning.json`, `src/registry.js`, `package.json` and its lock file.
