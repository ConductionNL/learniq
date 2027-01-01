# Proposal: the gradebook page is manifest config

## Why

`GradebookView` (`/grades/cohort/:cohortId/plan/:planId`) is a `type: "custom"` page that mounts the hand-written `CohortGradebookView`. It builds its own page chrome (`lq-board-page`, `CnPageHeader`, `CnDetailCard`) instead of the fleet's shared page type, so it misses the shared header, actions and not-found state.

## What changes

- `GradebookView` becomes a detail page of the cohort plan. The grid is the shared `data-matrix` widget (`CnDataMatrixWidget`, in `@conduction/nextcloud-vue` 2.313.0-dev.96), fed by the app's own endpoint through `source`, with `save` writing a concept grade entry and `readOnlyWhen` keeping published marks read only.
- The publish panel (preview and batch publish of a column or all columns) stays reachable from the page as a registered widget or as page actions, with the same rights check.
- `CohortGradebookView` is deleted, or reduced to the registered widget the page mounts.
- `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.96.

## Out of scope

Other pages of learniq#4161; they are separate stories.
