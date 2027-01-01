# Accessibility statement as a declared page

## Why

The accessibility statement on `/accessibility` is a routed `type: "custom"` page. `LearniqAccessibilityStatement.vue` (635 lines) builds its own `lq-board-page` root around a `CnPageHeader` and a `CnDetailCard`, so it does not share the fleet's page header, actions and cards (learniq#4637, split from learniq#4157). The manifest can declare it as a detail page whose record is the one published statement, read from an endpoint, with the limitations as a related index.

## What changes

- `AccessibilityStatement` becomes a `type: "detail"` page with an endpoint source that answers the one published statement (no `:id` in the route), and its known limitations as a related index over `AccessibilityLimitation`.
- Every function the current page offers stays reachable from the declared page (inventory in `design.md`): the statement's mandatory fields, the limitations table, the conformance per WCAG criterion with the evidence downloads (CSV, JSON) and the link to the public statement page, recording a result per criterion for admin and compliance officer, the "Report an accessibility problem" entry point to `AccessibilityFeedbackCreate`, and the empty state when nothing is published.
- `src/views/LearniqAccessibilityStatement.vue` is deleted, or reduced to a registered widget for the conformance table when a shared widget cannot carry the per-row result dialog.
- `@conduction/nextcloud-vue` is bumped from 2.313.0-dev.48 to a release that carries the endpoint entity source and `visibleIf` on detail widgets and actions (nextcloud-vue#3765, #3766).

## Impact

- `src/manifest.d/dashboard.json`, `src/registry.js`, `src/views/LearniqAccessibilityStatement.vue`, `package.json`, `package-lock.json`.
- Spec `accessibility-conformance`: a requirement for the statement as a declared page.
