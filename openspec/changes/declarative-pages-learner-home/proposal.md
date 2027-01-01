# Learner home as a declared page

## Why

The learner home on `/learner` is a routed `type: "custom"` page whose component only wraps `CnDashboardPage` around two cards (learniq#4154). The manifest can declare that page itself.

## What changes

- `LearnerHome` becomes a `type: "dashboard"` page in `src/manifest.d/my-learning.json`, with the same two cards side by side and no Actions menu.
- The two cards, `MyMandatoryTrainingWidget` and `MyProgrammeProgressWidget`, are registered `kind: "widget"` entries, because each reads its own endpoint and no built-in widget expresses that.
- `src/views/LearniqLearnerHome.vue` is removed.

## Impact

- `src/manifest.d/my-learning.json`, `src/registry.js`.
- Spec `dashboard`: a requirement for the learner home as a declared page.
