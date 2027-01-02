## MODIFIED Requirements

### Requirement: The cohort gradebook is a declared detail page over the shared widgets

The gradebook of one cohort for one curriculum plan MUST be a declared `type: "detail"` page (`GradebookView`, route `/grades/cohort/:id/plan/:planId`, the cohort being the page's record) whose body is an editable `data-matrix` widget with one row per learner of the cohort and one column per plan component. `GradebookView` MUST NOT be a routed `type: "custom"` page. Typing a mark MUST save a concept `GradeEntry`, as today, and a published mark MUST NOT be overwritten there. The batch publish panel MUST stay reachable from the page, under the same rights check as before.

#### Scenario: The gradebook is manifest config

- **GIVEN** the page `GradebookView` on `/grades/cohort/:id/plan/:planId`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page of the cohort plan with an editable data-matrix widget reading and saving through `/api/gradebook/cells`
- **AND** `CohortGradebookView` is no longer a routed `type: "custom"` page
- @e2e exclude a manifest assertion: `tests/unit-js/cohortGradebookScenarios.test.mjs` reads the entry; the matrix renderer belongs to the library

#### Scenario: Every function of the old page is still reachable

- **GIVEN** any function `GradebookView` offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check: typing a mark saves a concept GradeEntry (`GradebookControllerTest`), a published mark is refused (409), and the batch publish panel is the registered section `GradebookPublishPanel` (`gradebookPublishPanel.test.mjs`)
- **AND** the one difference is the averages row under the columns, which the matrix widget does not offer
- @e2e exclude API and section logic are covered by `GradebookControllerTest`, `GradebookMatrixTest`, `GradebookEntryBodyTest` and `gradebookPublishPanel.test.mjs`; no stack was available for a Playwright case

#### Scenario: An unknown or hidden record shows the not-found state

- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders (the cohort is the page's record; an unknown or unreadable plan answers 404 from the cells route)
- @e2e exclude the route answers 404 for an unreadable cohort or plan (`GradebookControllerTest::testSignedOutIs401AndAnUnknownPlanIs404`); the not-found state is the library's detail page over the record, and no stack was available for a Playwright case
