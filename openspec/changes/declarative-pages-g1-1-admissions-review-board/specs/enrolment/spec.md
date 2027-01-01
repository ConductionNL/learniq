## MODIFIED Requirements

### Requirement: A coordinator reviews pending applications on the review board

The review board SHALL be a manifest index page that lists the applications in `intake-completed`, each with its round's kind and deadline and the seats the round has left, and SHALL NOT be a routed custom page.

#### Scenario: The review board is a manifest index over an endpoint
- **GIVEN** the page `AdmissionsReviewBoard` on `/admissions/review-board`
- **WHEN** it loads
- **THEN** the manifest declares it as an `index` page over `/apps/learniq/api/admissions/review-board`, and `AdmissionsReviewBoard` is no longer a routed `type: "custom"` page
- **AND** every function the old page offered is still reachable: a row and the "Record decision" action open the application, and the menu entry keeps its role gate.

#### Scenario: The review board lists pending applications over an endpoint
- **GIVEN** applications in `intake-completed`, `placed`, `converted` and `draft`, and rounds with and without a capacity
- **WHEN** the endpoint is read
- **THEN** only the `intake-completed` applications are returned, oldest submission first, each with its round's kind, deadline and capacity
- **AND** the seats remaining are the round's capacity less its placed and converted applications, never below zero, and empty for a round without a capacity or an unknown round.
