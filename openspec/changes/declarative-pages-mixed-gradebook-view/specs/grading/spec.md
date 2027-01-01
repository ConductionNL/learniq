## MODIFIED Requirements

### Requirement: The cohort gradebook is a declared detail page over the shared widgets

The gradebook of one cohort for one curriculum plan MUST be a declared `type: "detail"` page (`GradebookView`, route `/grades/cohort/:cohortId/plan/:planId`) whose body is an editable `CnDataMatrix` widget with one row per learner of the cohort and one column per plan component. `GradebookView` MUST NOT be a routed `type: "custom"` page. Typing a mark MUST save a concept `GradeEntry`, as today, and a published mark MUST NOT be overwritten there. The batch publish panel MUST stay reachable from the page, under the same rights check as before.

#### Scenario: The gradebook is manifest config

- **GIVEN** the page `GradebookView` on `/grades/cohort/:cohortId/plan/:planId`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page of the cohort plan with an editable CnDataMatrix widget
- **AND** `CohortGradebookView` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page is still reachable

- **GIVEN** any function `GradebookView` offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: An unknown or hidden record shows the not-found state

- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
