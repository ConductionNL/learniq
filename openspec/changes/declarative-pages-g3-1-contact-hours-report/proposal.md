# The ContactHoursReport page is manifest config

## Why

`ContactHoursReport` (`/reports/contact-hours`) is a routed `type: "custom"` page backed by a 402-line hand-written view. It does not share the fleet's header, actions and cards. The shared `reports` page type and the dashboard widget registry can draw it from the manifest.

## What changes

- The page is declared as a manifest page of a shared type: a date window from `widgetsSection.dateRange`, the stat figures as widgets on the `/apps/learniq/api/reports/contact-hours` endpoint, and the CSV export as a `headerButtons` entry whose `headerActions` handler reuses the view's CSV rows.
- One card per group holds nested tables and an expandable learner list, which no library widget repeats. That part becomes one app-registered widget type (`docs/utilities/dashboard-widget-registry.md`) that the page mounts; the rest of the hand-written view is deleted, with its CSS and specs.
- `@conduction/nextcloud-vue` is bumped from `2.313.0-dev.48` to a release that carries nextcloud-vue#3767.
- The rights check (`report.contact-hours`) and the card on the Reports page stay as they are.

## Impact

- `src/manifest.d/learning.json`: the `ContactHoursReport` page loses `type: "custom"`.
- `src/views/ContactHoursReport.vue` and `src/registry.js`: the view is reduced to the registered widget, or deleted.
- Capability `attendance`: the report keeps every function it offers today.
