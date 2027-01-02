# The enrolment forecast is manifest config

## Why
`EnrolmentForecast` (`/reports/enrolment-forecast`) is a 494-line hand-written page (`EnrolmentForecastView.vue`) on a hand-rolled `lq-board-page` root. It shares none of the fleet's header, actions or cards. It lets a planner pick a scenario, copy it, edit its rates per programme year and its expected intake in year 1, save it, compute the forecast, read the forecast per programme year and subject, and export it as CSV.

## What changes (plan, built over several runs)
- `@conduction/nextcloud-vue` moves from `2.313.0-dev.48` to a release that carries ConductionNL/nextcloud-vue#3767 and the editable `data-matrix` widget.
- The scenario list becomes an index page over the `enrolment-forecast` schema. Copy is the built-in index row action.
- Each scenario opens on a detail page. It holds two editable `data-matrix` widgets, rates per programme year and expected intake in year 1. Their cells are stored inside the scenario record (`cells.embedded`), so an edit saves the scenario, as Save scenario did.
- Compute forecast becomes a header action on the scenario detail page: `POST /apps/learniq/api/enrolment-forecasts/{id}/compute`, behind the same `report.enrolment-forecast` check in the controller. The stored result renders as two read-only `data-matrix` widgets (per programme year, per subject) with column totals.
- Export CSV stays reachable from the detail page. Whether that is a header action or a small registered widget is decided on a running stack and recorded in design.md.
- `EnrolmentForecastView.vue`, its registry entry, its CSS and its specs are deleted. `src/utils/enrolmentForecastMatrix.js` stays only if a registered widget still uses it.

## Out of scope
- The compute endpoint, the forecast model and the `enrolment-forecast` schema.
- The other pages of the original story ConductionNL/learniq#4160; each has its own story.
