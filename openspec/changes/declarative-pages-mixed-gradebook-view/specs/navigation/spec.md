# Navigation (delta)

## MODIFIED Requirements

### Requirement: The gradebook page is manifest config

The page `GradebookView` on `/grades/cohort/:cohortId/plan/:planId` SHALL be declared in the manifest as a detail page of the cohort plan with the editable `data-matrix` widget, and `CohortGradebookView` SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The manifest declares the gradebook page
- **GIVEN** the page `GradebookView` on `/grades/cohort/:cohortId/plan/:planId`
- **WHEN** it loads
- **THEN** the manifest declares it as detail page of cohort plan with editable CnDataMatrix widget, and `CohortGradebookView` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function `GradebookView` offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: A missing or forbidden record shows the shared not-found state
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
