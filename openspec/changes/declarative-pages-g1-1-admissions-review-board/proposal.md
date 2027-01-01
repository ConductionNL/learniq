# Proposal: The admissions review board is a manifest page

## Why
The coordinator's review board was a hand-written Vue view in its own page shell. It shared none of the fleet's header, actions or list behaviour. Its one real job, joining each application to its round and seats left, belongs on the server.

## What changes
- `AdmissionsReviewBoard` becomes a manifest `index` page over `GET /api/admissions/review-board`, a new endpoint that returns pending applications joined to their round (kind, deadline, seats remaining).
- A row and its "Record decision" action open the application, where the decision is recorded.
- The view `src/views/AdmissionsReviewBoard.vue`, its registry entry and its unit tests are removed.

## Rights
Unchanged. The menu entry keeps its role gate, and the endpoint reads through OpenRegister as the signed-in user, as the old page did.

## Out of scope
The decision itself (ApplicationDetail) and the admissions lifecycle.
