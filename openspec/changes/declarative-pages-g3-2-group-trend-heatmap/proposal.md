# The group trend heat map is manifest config

## Why
`GroupTrendHeatmap` is a hand-written page that lists cohorts and grade entries and averages them in the browser. The library's data matrix can draw the same grid from an app endpoint, so the page can be manifest config once that endpoint exists.

## What changes
- The endpoint: `GET /api/analytics/group-trend` answers `{ rows, columns, cells }` with the average published grade per cohort and grading period, read as the caller (`GroupTrendController`, `GroupTrendMatrix`).
- The page: `GroupTrendHeatmap` becomes a dashboard page with the data matrix over that endpoint, and `GroupTrendHeatmap.vue` with its registry entry and specs is deleted. The five-step cell colour bands of the old view are not carried over.
