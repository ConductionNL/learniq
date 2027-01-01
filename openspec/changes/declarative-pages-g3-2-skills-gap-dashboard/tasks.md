# Tasks

- [x] Write the OpenSpec change (proposal, spec delta, tasks, plan).
- [x] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3767: the pinned 2.313.0-dev.48 schema validates the page (`npm run check:manifest`), so no bump is needed. Not seen in a browser.
- [x] `SkillsGapService` and `SkillsGapController` with `GET /api/skills-gap` (learner and cohort), ported from `SkillsGapDashboard.vue` and `cohortSkillsGap.js`, with unit tests.
- [x] `SkillsGapDashboard`: declare as a dashboard page over the endpoint with gauge and table widgets.
- [x] Delete `SkillsGapDashboard.vue`, its registry line, unused CSS and its specs; update `tests` that named it.
- [x] Manifest assertion test, the diff-scoped Hydra gates, `npm run check:manifest` and eslint on the new test.
