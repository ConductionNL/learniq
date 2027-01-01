## ADDED Requirements

### Requirement: The admissions review board is a manifest index page

The page `AdmissionsReviewBoard` on `/admissions/review-board` MUST be declared in the manifest as a `type: "index"` page with `entitySource: "endpoint"` over the joined application, round and capacity rows, with the decision actions as row actions. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The review board loads from the manifest

- **GIVEN** the page `AdmissionsReviewBoard` on `/admissions/review-board`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with an endpoint entity source and decision row actions, and `AdmissionsReviewBoard` is no longer a routed `type: "custom"` page

### Requirement: The AI processing disclosure is a manifest detail page

The page `AiProcessingDisclosure` on `/ai-processing-disclosure` MUST be declared as a `type: "detail"` page over a singleton endpoint record, with its content as info and table widgets. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The disclosure loads from the manifest

- **GIVEN** the page `AiProcessingDisclosure` on `/ai-processing-disclosure`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with a singleton endpoint source and info and table widgets, and `LearniqAiProcessingDisclosure` is no longer a routed `type: "custom"` page

#### Scenario: A school explains one AI feature from its row

- **GIVEN** a compliance officer or an administrator on the AI processing disclosure page, with Hermiq listing at least one AI feature
- **WHEN** they pick "Explain" on a feature's row, write an explanation and save it
- **THEN** the explanation is stored under that feature's slug in the school's disclosure text, the other features' explanations stay as they were, and the row shows the new explanation
- **AND** an empty explanation removes that feature's explanation
- **AND** for any other role the row has no "Explain" action, and the endpoint refuses the write

### Requirement: The accessibility statement is a manifest detail page

The page `AccessibilityStatement` on `/accessibility` MUST be declared as a `type: "detail"` page over a singleton endpoint record, with the statement's limitations as a related index. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The statement loads from the manifest

- **GIVEN** the page `AccessibilityStatement` on `/accessibility`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with a singleton endpoint source and a limitations related index, and `LearniqAccessibilityStatement` is no longer a routed `type: "custom"` page

### Requirement: The conference schedule board is a manifest index page

The page `ConferenceScheduleBoard` on `/conferences/schedule-board` MUST be declared as a `type: "index"` page with an endpoint source, the waitlist rows, and the manual-slot and regenerate actions. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The schedule board loads from the manifest

- **GIVEN** the page `ConferenceScheduleBoard` on `/conferences/schedule-board`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with an endpoint source, waitlist rows and manual-slot and regenerate actions, and `ConferenceScheduleBoard` is no longer a routed `type: "custom"` page

### Requirement: The proctoring review queue is a manifest index page

The page `ProctoringReviewQueue` on `/assessments/proctoring/review` MUST be declared as a `type: "index"` page with an endpoint source, and the playback and flagged events as a detail widget. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The review queue loads from the manifest

- **GIVEN** the page `ProctoringReviewQueue` on `/assessments/proctoring/review`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with an endpoint source and a playback and flagged-event detail widget, and `ProctoringReviewQueue` is no longer a routed `type: "custom"` page

### Requirement: The grade impact detail is a manifest detail page

The page `GradeImpactDetail` on `/grades/entries/:id/impact` MUST be declared as a `type: "detail"` page of a `GradeEntry`, with the factor breakdown and the override history as widgets. No routed `type: "custom"` page MUST remain for it.

#### Scenario: The grade impact loads from the manifest

- **GIVEN** the page `GradeImpactDetail` on `/grades/entries/:id/impact`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page of `GradeEntry` with the factor breakdown and override history as widgets, and `GradeImpactDetail` is no longer a routed `type: "custom"` page

### Requirement: A converted page keeps every function and its rights check

Every function one of these six pages offers before the conversion MUST still be reachable from the converted page, behind the same rights check. A detail page among them MUST show the shared not-found state for a record that does not exist or that the reader may not see.

#### Scenario: Functions stay reachable

- **GIVEN** any function one of these pages offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: A missing or hidden record shows the shared not-found state

- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** a detail page among these loads
- **THEN** the shared not-found state renders
