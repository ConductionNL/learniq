## ADDED Requirements

### Requirement: The course quality report is a report template
The score trend of the course quality report SHALL be produced by the report template `course-quality` on OpenRegister's report engine.

#### Scenario: The template gives the same figures
- **GIVEN** the quality scores of a course
- **WHEN** the template `course-quality` renders for that course
- **THEN** it lists academic year, period, average score, responses, invitations and response rate per score, oldest year first

#### Scenario: A teacher narrows the trend
- **GIVEN** the quality scores of a course with scores for two teachers
- **WHEN** the template renders with the `teacher` parameter
- **THEN** only that teacher's scores are listed
