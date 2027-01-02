# The grade impact page is a declared detail page of GradeEntry

## Why

`GradeImpactDetail.vue` is a hand-written page: its own header, a hand-rolled lifecycle badge and four cards inside an `lq-board-page` root. It does not share the fleet's detail-page header, status pill or not-found state. Story ConductionNL/learniq#4640 moves it onto manifest config.

## What changes

- `GradeImpactDetail` (route `/grades/entries/:id/impact`, unchanged) becomes a `type: "detail"` page of `grade-entry`. The lifecycle is the same status pill as on `GradeEntryDetail`, and the entry's value, part, period, weight, grader, date, visibility and comment are a facts widget.
- The effective weight, the points contributed, the period average, the learner's final grade and the what-if forecast are computed in the browser over other grade entries, the curriculum plan and the final grade. No library widget computes them, so they move, with the view's existing computation, into one registered section, `GradeImpact`, mounted through `bodyWidgets`.
- The hand-rolled "scheduled" badge becomes a notice in the section: while a published grade's `visibleFrom` is in the future, the section says it is scheduled and from when the learner sees it.
- `src/views/GradeImpactDetail.vue` is gone; the grade entries list keeps opening a row on the page.
- `@conduction/nextcloud-vue` moves from 2.313.0-dev.48 to 2.313.0-dev.97.

No new endpoint: every read is the one the old page made, through OpenRegister with the reader's own rights.
