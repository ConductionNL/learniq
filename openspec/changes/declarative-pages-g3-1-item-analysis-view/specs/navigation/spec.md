## ADDED Requirements

### Requirement: The item analysis page is a declared reports page

The page `ItemAnalysisView` on `/assessments/items/:itemId/analysis` SHALL be declared in the manifest as a reports page whose statistic panel and distractor bar chart read one analysis endpoint, and SHALL NOT be a routed `type: "custom"` page. Every function of the former view SHALL stay reachable behind the same rights check.

#### Scenario: The manifest declares the page
- **GIVEN** the page `ItemAnalysisView` on `/assessments/items/:itemId/analysis`
- **WHEN** it loads
- **THEN** the manifest declares it as a reports page with statistic panel and distractor bar chart widgets, and `ItemAnalysisView` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function `ItemAnalysisView` offers today (the per-assessment statistics, the distractor bars, the reliability figure for `?assessmentId=`, the insufficient-data notices)
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: An unknown or hidden item
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
