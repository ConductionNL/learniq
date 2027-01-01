# The group trend heat map is manifest config

## Why
`GroupTrendHeatmap` is a hand-written page that lists cohorts and grade entries and averages them in the browser. The library's data matrix can draw the same grid from an app endpoint, so the page can be manifest config once that endpoint exists.

## What changes
- Step 1 (this change so far): `GET /api/analytics/group-trend` answers `{ rows, columns, cells }` with the average published grade per cohort and grading period, read as the caller (`GroupTrendController`, `GroupTrendMatrix`).
- Step 2 (next): the manifest page `GroupTrendHeatmap` becomes a dashboard/reports page with the data matrix over that endpoint, the cell colour bands move to a value-band option on the widget, and `GroupTrendHeatmap.vue` with its registry entry and specs is deleted.
