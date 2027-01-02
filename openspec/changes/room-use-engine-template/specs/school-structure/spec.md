## MODIFIED Requirements

### Requirement: The room use report is an engine template
The room use figures SHALL be computed by OpenRegister's report engine from the template `room-use`, and learniq SHALL carry no report code of its own for them.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of objects and the figures the current room use report code produces for it
- **WHEN** the template `room-use` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the room use report in learniq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- **GIVEN** learniq main after this change
- **WHEN** the tree is searched for `RoomUtilisationController`, `RoomUtilisationService` and `RoomUtilisationReport.vue`
- **THEN** they no longer exist, their report route is removed or answers from the engine render, and gate-119's count for the app is not higher
