# Tasks

- [x] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3765, ConductionNL/nextcloud-vue#3766 (2.313.0-dev.48 already renders endpoint sources and api-call row actions, used by the Activities page).
- [x] `ProctoringReviewQueue`: declare as index page with endpoint source (`GET /api/proctoring/review-queue`) and Allow and Annul row actions (`POST /api/proctoring/sessions/{sessionId}/flags/{flagId}/decision`).
- [x] Delete `ProctoringReviewQueue.vue` and `src/utils/proctoringFlags.js`, and update or remove their specs.
- [x] Write this change (proposal, tasks, spec delta), then the unit tests (ReviewQueue, ReviewSessions, ProctoringReviewController, manifest assertions).
- [x] Rewrite the Playwright specs `proctoring-review.spec.ts` and `proctoring-flag-decisions.spec.ts` for the row layout.
- [x] Screenshot of the converted page in the PR (taken on the sandbox stack).
