# Design: the enrolment forecast as manifest config

## Decisions

### The scenario list is an index page, a scenario is a detail page
The old page picked a scenario from a select and kept everything on one screen. The shared page types split that in two: an index page over `enrolment-forecast` (name, target year, target group size; Copy is the built-in row action) and a detail page per scenario. The route `/reports/enrolment-forecast` stays the entry, so the Reports page card keeps working.

### The two editable matrices read and write through an app endpoint
The triage note pointed at `cells.embedded`. That shape does not fit here. `embedded` expects one **row record** per matrix row, each holding its cells in an array. In a scenario, all the rows live inside the one record: `rates` is an array of `{ programmeId, programmeYear, upRate, repeatRate, leaveRate }`, and `intake` is an array of `{ programmeId, expected }`. So there is no row record to point `rowSource` at.

The widget's other mode fits: `source` (`{ url, params }`, read once) plus `save` (`{ url, method, payload }` with `{value}`, `{object.row}` and `{object.column}`). Two small endpoints carry it, in their own `EnrolmentForecastMatrixController` (the compute controller is at its coupling limit):
- `GET /api/enrolment-forecasts/matrix/{part}?scenario=<id>` (`part` is `rates` or `intake`) returns `{ rows, columns, cells }`. It resolves the programme names the old view looked up in the browser.
- `PUT /api/enrolment-forecasts/matrix/{part}` with `{ row, column, value }` writes one cell into the scenario record, as the caller, and validates that a rate is a number from 0 to 1 and an intake a whole number. The row id is `<scenario id>:<index>` (see the notes below).

Both sit behind the same `report.enrolment-forecast` check as compute. Saving per cell replaces the old Save scenario button, which then has no job left.

### Compute and the result
Compute forecast is an `api-call` header action on the detail page (`POST /api/enrolment-forecasts/@objectId/compute`, confirm off). A success sends `cn:page:refresh`, so the page reads the scenario again. The compute endpoint stores the result on the scenario. The result's two tables (per programme year and per subject, with column totals) are read-only `data-matrix` widgets over the same endpoint: `GET /api/enrolment-forecasts/matrix/years?scenario=<id>` and `.../subjects`, built from the stored result.

### Export CSV
The old page built the CSV in the browser from the result. It moves to the server as `GET /api/enrolment-forecasts/{id}/export.csv` (`EnrolmentForecastExportController`), linked as a header action, so no registered widget is needed. The old page wrote `row.estimated`, a field the result does not have, so its estimated column was always empty; the server writes `yes` for an estimated subject.

## Risks
- `data-matrix` with `source` reads once. After Compute, the page refresh has to read the result matrices again. Check this on a running stack; if it does not, the result widgets need a `@object.computedAt` parameter, so the source address changes.

## Notes of 1 Jan 2027 (jc-8): what the widget actually does with `source` and `save`
Read in `CnDataMatrixWidget.vue` of nextcloud-vue 2.313.0-dev.96:
- `source.url` is used as written; only `source.params` resolve `@objectId` and `@object.<path>`. So the scenario id has to travel as a query parameter (`params: { scenario: "@objectId" }`), not in the path. The GET route is `/api/enrolment-forecasts/matrix/{part}?scenario=<id>`.
- A cell edit in source mode saves only when `cells.valueField` is declared (`cells: { valueField: "value" }`), and then calls `save` with the tokens `{value}`, `{object.row}` and `{object.column}`. No page token reaches the save call. So the row ids carry the scenario: `<scenarioId>:<index>`, and the PUT takes `{ row, column, value }` in its body and splits the row id. `EnrolmentForecastMatrix` and `EnrolmentForecastMatrixController` use that shape.
- Read in the code, `cells` without a register is safe: `load()` reads the `source` first, `list()` returns nothing for a `cells` without register and schema, `rowSource` is absent so the source rows stay, and `valueOf()` falls back to the source cells until a save stores the cell. It is not yet seen on a stack; if it fails there, that is a nextcloud-vue story (a `source` matrix that saves through `save` without a `cells` record store).
