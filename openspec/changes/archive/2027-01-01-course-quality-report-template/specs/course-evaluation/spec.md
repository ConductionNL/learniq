## ADDED Requirements

### Requirement: The course quality report is a report template
The score trend of the course quality report SHALL be produced by the report template `course-quality` on OpenRegister's report engine.

#### Scenario: The template gives the same figures
- **GIVEN** the quality scores of a course
- **WHEN** the template `course-quality` renders for that course
- **THEN** it lists academic year, period, average score, responses, invitations and response rate per score, oldest year first

#### Scenario: A teacher narrows the trend
- **GIVEN** the quality scores of a course with scores for two teachers
- **WHEN** the template renders for the course and a teacher is chosen on the screen
- **THEN** only that teacher's rows are listed, narrowed on the screen from the one engine answer

#### Scenario: A coordinator downloads the report in one of the engine's writers
- **GIVEN** a course chosen on the course quality screen
- **WHEN** the coordinator chooses to download it as csv, xlsx, ods, html or pdf
- **THEN** the screen asks the engine to render the template `course-quality` for that course in that format, and the browser saves the engine's file under the engine's file name
- **AND** a failed render shows an error message and changes nothing on the screen
