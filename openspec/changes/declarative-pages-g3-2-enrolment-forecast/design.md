# Design: the enrolment forecast as manifest config

## Decisions

### The scenario list is an index page, a scenario is a detail page
The old page picked a scenario from a select and kept everything on one screen. The shared page types split that in two: an index page over `enrolment-forecast` (name, target year, target group size; Copy is the built-in row action) and a detail page per scenario. The route `/reports/enrolment-forecast` stays the entry, so the Reports page card keeps working.

### The two editable matrices read and write through an app endpoint
The triage note pointed at `cells.embedded`. That shape does not fit here. `embedded` expects one **row record** per matrix row, each holding its cells in an array. In a scenario, all the rows live inside the one record: `rates` is an array of `{ programmeId, programmeYear, upRate, repeatRate, leaveRate }`, and `intake` is an array of `{ programmeId, expected }`. So there is no row record to point `rowSource` at.

The widget's other mode fits: `source` (`{ url, params }`, read once) plus `save` (`{ url, method, payload }` with `{value}`, `{object.row}` and `{object.column}`). Two small endpoints carry it, in their own `EnrolmentForecastMatrixController` (the compute controller is at its coupling limit):
- `GET /api/enrolment-forecasts/{id}/matrix/{part}` (`part` is `rates` or `intake`) returns `{ rows, columns, cells }`. It resolves the programme names the old view looked up in the browser.
- `PUT /api/enrolment-forecasts/{id}/matrix/{part}` with `{ row, column, value }` writes one cell into the scenario record, as the caller, and validates that a rate is a number from 0 to 1.

Both sit behind the same `report.enrolment-forecast` check as compute. Saving per cell replaces the old Save scenario button, which then has no job left.

### Compute and the result
Compute forecast is an `api-call` header action on the detail page (`POST /api/enrolment-forecasts/@objectId/compute`, confirm off). A success sends `cn:page:refresh`, so the page reads the scenario again. The compute endpoint stores the result on the scenario. The result's two tables (per programme year and per subject, with column totals) are read-only `data-matrix` widgets over a third `source`: `GET /api/enrolment-forecasts/{id}/matrix/years` and `.../subjects`, built from the stored result.

### Export CSV
The old page built the CSV in the browser from the result. It moves to the server as `GET /api/enrolment-forecasts/{id}/export.csv`, linked as a header action, so no registered widget is needed.

## Risks
- `data-matrix` with `source` reads once. After Compute, the page refresh has to read the result matrices again. Check this on a running stack; if it does not, the result widgets need a `@object.computedAt` parameter, so the source address changes.
