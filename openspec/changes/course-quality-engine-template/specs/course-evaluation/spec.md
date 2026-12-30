## MODIFIED Requirements

### Requirement: The course quality report is an engine template
The course quality figures SHALL be computed by OpenRegister's report engine from the template `course-quality`, and learniq SHALL carry no report code of its own.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of CourseQualityScore objects and the figures the current course quality report produces for it
- **WHEN** the template `course-quality` renders through the engine for the same course and teacher
- **THEN** every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the course quality report
- **WHEN** a user opens it or asks for an export
- **THEN** the figures and the csv, xlsx, ods, html and pdf exports come from the engine, limited by the user's read rights

#### Scenario: The app's own report code is gone
- **GIVEN** learniq main after this change
- **WHEN** the tree is searched for `CourseQualityReport`
- **THEN** the view no longer exists and gate-119's count for the app is not higher
