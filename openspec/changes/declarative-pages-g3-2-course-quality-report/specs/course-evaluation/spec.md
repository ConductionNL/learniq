## MODIFIED Requirements

### Requirement: Frontend is declarative, with one named custom view for the quality report

#### Scenario: The quality report is a declared page
- **GIVEN** the page `CourseQualityReport` on `/course-evaluation/quality-report`
- **WHEN** it loads
- **THEN** the manifest declares it as a reports page with the score trend as a table filtered by course and teacher, the free-text answers as a second table, and `CourseQualityReport` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function the old page offered (pick a course, pick a teacher, read the trend, read the free-text answers, draft an improvement action)
- **WHEN** the new page is live
- **THEN** it is reachable from the page, behind the same rights check
