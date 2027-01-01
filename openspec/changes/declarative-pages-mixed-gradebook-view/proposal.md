# The cohort gradebook as a declared page

## Why

The gradebook on `/grades/cohort/:cohortId/plan/:planId` is a routed `type: "custom"` page (`GradebookView`, component `CohortGradebookView`) with a hand-rolled header and cards (learniq#4631, split from learniq#4161). The shared widgets now carry an in-place editable data matrix (nextcloud-vue#3780), a page without app chrome (#3770) and several sources on one page (#3781), so the page can be manifest config.

## What changes

- `GradebookView` becomes a `type: "detail"` page of the cohort plan with one editable `CnDataMatrix` widget: one row per learner, one column per plan component, a typed mark saves a concept `GradeEntry`.
- The batch publish panel (spread preview, one confirmed `publish` transition per concept entry) stays reachable from the page, with the same rights check as today.
- A cohort or plan the reader may not see, or that does not exist, shows the shared not-found state.
- `CohortGradebookView` is deleted, or reduced to the registered widget the page mounts for the publish panel; its CSS goes with it.

## Impact

- `src/manifest.d/learning.json`, `src/registry.js`, `src/views/CohortGradebookView.vue` and its specs; `@conduction/nextcloud-vue` must be a release carrying #3770, #3772, #3780 and #3781.
- Spec `grading`: the gradebook requirement names the declared page instead of a custom view.
