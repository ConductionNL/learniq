## MODIFIED Requirements

### Requirement: Cohort/group test-score trend renders as a heat map over existing data

#### Scenario: The trend endpoint answers the matrix
- **GIVEN** published grade entries that carry a cohort and a period
- **WHEN** the caller reads `GET /api/analytics/group-trend`
- **THEN** it returns one row per cohort that has an entry, one column per period in natural order, and the average grade per cell, read with the caller's own rights

#### Scenario: The group trend page is manifest config
- **GIVEN** the page `GroupTrendHeatmap` on `/progress/group-trend-heatmap`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard/reports page with a data matrix over the trend endpoint, and `GroupTrendHeatmap` is no longer a routed `type: "custom"` page
