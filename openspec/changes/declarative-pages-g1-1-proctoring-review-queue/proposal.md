# The proctoring review queue is a declared index page

## Why

The proctoring review queue at `/assessments/proctoring/review` was a hand-written view (`ProctoringReviewQueue.vue`): a card per session built in the browser from several OpenRegister reads, with its own header, loading, empty and error states. It did not share the fleet's page chrome, and every fix to lists, actions or empty states had to be made twice. Ruben decided on 29 Dec 2026 that every page becomes manifest config over the shared widgets (story ConductionNL/learniq#4639, split from #4157).

## What changes

- A new endpoint, `GET /api/proctoring/review-queue`, answers staff (instructors, compliance officers, admins) with one row per flag that is still pending, oldest first, carrying the assessment's title, the learner's display name, the flag's kind, when it happened, the whole minutes into the attempt and the provider.
- A new endpoint, `POST /api/proctoring/sessions/{sessionId}/flags/{flagId}/decision` with `{decision: allowed|annulled}`, decides one pending flag. It saves through OpenRegister, so `ProctoringFlagReviewGuard` still refuses a non-staff caller and stamps who decided and when. A decision never changes the assessment result (EU AI Act Art. 14).
- The page becomes a manifest `index` page with `entitySource: "endpoint"` over the first endpoint, and Allow and Annul row actions calling the second. Annul asks first.
- `ProctoringReviewQueue.vue`, `src/utils/proctoringFlags.js` and their registry entry are removed.

## Impact

- One row per open flag replaces the card per session. A decided flag leaves the queue; the session keeps the decision, the reviewer and the date.
- The menu entries, their role gates and the link from the Proctoring sessions list are unchanged.
- The "no proctoring controller" guard in `SecureExamTestModeTest` is narrowed to exempt the review controller: that guard is about native test mode ingestion, which still goes through OpenRegister's object API.
