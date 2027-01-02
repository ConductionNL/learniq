## MODIFIED Requirements

### Requirement: Frontend is declarative with one named admissions-review exception

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `AdmissionsRound` and
`Application`. There is no custom Vue component for admissions: the admissions review board is a manifest
`index` page over `GET /api/admissions/review-board`, a coordinator's queue of applications in
`intake-completed`, each joined to its round's deadline, kind, and remaining capacity. No PHP CRUD controllers.

#### Scenario: A coordinator reviews pending applications on the review board
- **GIVEN** one or more `Application`s in `intake-completed` state for the coordinator's scope
- **WHEN** the coordinator opens the admissions review board
- **THEN** the pending applications are listed with their round's deadline, kind, and remaining capacity
- **AND** the coordinator can navigate from a listed application to record its decision
- @e2e tests/e2e/spec-coverage/admissions-and-subject-choice.spec.ts

#### Scenario: The review board is a manifest index over an endpoint
- **GIVEN** the page `AdmissionsReviewBoard` on `/admissions/review-board`
- **WHEN** it loads
- **THEN** the manifest declares it as a read-only `index` page over `/apps/learniq/api/admissions/review-board`, and `AdmissionsReviewBoard` is no longer a routed `type: "custom"` page
- **AND** every function the old page offered is still reachable: a row and the "Record decision" action open the application, and the menu entry keeps its role gate.
- @e2e tests/e2e/spec-coverage/admissions-and-subject-choice.spec.ts

#### Scenario: The review board lists pending applications over an endpoint
- **GIVEN** applications in `intake-completed`, `placed`, `converted` and `draft`, and rounds with and without a capacity
- **WHEN** the endpoint is read
- **THEN** only the `intake-completed` applications are returned, oldest submission first, each with its round's kind, deadline and capacity
- **AND** the seats remaining are the round's capacity less its placed and converted applications, never below zero, and empty for a round without a capacity; an unknown round has the kind `unknown`.
- @e2e exclude covered by `AdmissionsReviewBoardControllerTest` (phpunit); the join has no screen of its own
