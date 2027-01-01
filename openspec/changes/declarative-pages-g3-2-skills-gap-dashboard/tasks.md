# Tasks

- [x] Write the OpenSpec change (proposal, spec delta, tasks, plan).
- [ ] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3767; bump it if not.
- [x] `SkillsGapService` and `SkillsGapController` with `GET /api/skills-gap` (learner and cohort), ported from `SkillsGapDashboard.vue` and `cohortSkillsGap.js`, with unit tests.
- [x] `SkillsGapDashboard`: declare as a dashboard page over the endpoint with gauge and table widgets.
- [x] Delete `SkillsGapDashboard.vue`, its registry line, unused CSS and its specs; update `tests` that named it.
- [x] Manifest assertion test; still to run: `composer check:strict` and `npm run lint` once before push.
