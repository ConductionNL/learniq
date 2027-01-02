# Contact hours report as a declared page

## Why

The contact hours report on `/reports/contact-hours` is a routed `type: "custom"` page (`src/views/ContactHoursReport.vue`, 402 lines). It reads `GET /apps/learniq/api/reports/contact-hours` and draws its own header, filter form, cards and CSV export, so it does not share the fleet's page header, actions or cards (learniq#4622).

## What changes

- `ContactHoursReport` becomes a `type: "reports"` page in `src/manifest.d/learning.json` with a date window (`widgetsSection.dateRange`, required) and the stat figures as widgets on the endpoint as a shared `endpointSource`.
- The CSV export becomes a `headerActions` entry with a registry `handler` that reuses the view's CSV rows, named by a `headerButtons` entry.
- The per-group cards with nested course tables and the expandable learner list have no library widget, so they move into an app-registered widget type that the page mounts. The view is reduced to that widget; its `type: "custom"` route entry goes.
- `@conduction/nextcloud-vue` in `package.json` is bumped from `2.313.0-dev.48` to a build that carries ConductionNL/nextcloud-vue#3767.

## Impact

- `src/manifest.d/learning.json`, `src/registry.js`, `src/views/ContactHoursReport.vue` (reduced), `package.json`.
- Spec `attendance`: a requirement for the report as a declared page. The owed, given and attended comparison itself does not change.
