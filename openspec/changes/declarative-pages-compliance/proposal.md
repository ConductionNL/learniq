# Compliance overview as a declared page

## Why

The compliance overview on `/compliance` is a routed `type: "custom"` page whose component only wraps `CnDashboardPage` around stat tiles, two roll-up cards, an object table and a button (learniq#4154). The manifest can declare that page itself.

## What changes

- `Compliance` becomes a `type: "dashboard"` page in `src/manifest.d/dashboard.json`: three stat tiles, the out-of-scope enrolments as an object table, and no Actions menu.
- The two roll-ups, `DepartmentComplianceWidget` and `RegulationCoverageWidget`, and the new `LaunchPadLinkWidget` are registered `kind: "widget"` entries. The manifest header actions can only navigate inside the app, so the "View in LaunchPad" button, which opens another app in a new tab, is a small widget on the grid instead of a header action.
- `src/views/LearniqCompliance.vue` is removed.

## Impact

- `src/manifest.d/dashboard.json`, `src/registry.js`, `src/views/widgets/LaunchPadLinkWidget.vue`.
- Spec `dashboard`: a requirement for the compliance overview as a declared page.
