# Delta for declarative-pages

## ADDED Requirements

### Requirement: The curriculum coverage matrix is manifest config over the shared reports page type

The curriculum coverage matrix SHALL be declared in `src/manifest.json` as a reports page, not as a `type: "custom"` page.

#### Scenario: The matrix loads with its widgets

- GIVEN the page `CurriculumCoverageMatrix` on `/curriculum/coverage`
- WHEN it loads
- THEN the manifest declares it as a reports page with a `data-matrix` widget over the coverage endpoint and a table of the gaps per subject and year, and `CurriculumCoverageMatrixView` is no longer a routed `type: "custom"` page

#### Scenario: Every function the old page offered is still reachable

- GIVEN the old page let the reader pick a framework and a subject
- WHEN the new page is live
- THEN the same two pickers narrow the matrix and the gap table, and only readers allowed to see the page see it

#### Scenario: A goal shows whether it is planned, assessed, both or neither

- GIVEN a framework with goals and coverage rows
- WHEN the endpoint answers for a framework and subject
- THEN every active goal is a row under its domain, every year is a column, and each cell reads planned, assessed, planned and assessed, or not covered
