## ADDED Requirements

### Requirement: The pupil dossier timeline is a detail page of the learner

Learniq MUST declare `PupilDossierTimelineView` in the manifest as a `detail` page of the learner profile on `/pupil-dossier/timeline/:id`, with one `timeline` widget that lists, newest first, the learner's dossier notes, behaviour incidents, wellbeing check-ins, learning plans, support requests and the deliberation records of those support requests. It MUST NOT be a `type: "custom"` page. The learner page MUST offer a "Dossier timeline" action that opens it for that learner, and each source MUST be read with the reader's own rights.

#### Scenario: The dossier timeline is a detail page of the learner

- **GIVEN** the page `PupilDossierTimelineView` on `/pupil-dossier/timeline`
- **WHEN** it loads
- **THEN** the manifest declares it as detail page of Learner with a multi-schema timeline widget, and `PupilDossierTimelineView` is no longer a routed `type: "custom"` page

#### Scenario: What the old page offered is still reachable

- **GIVEN** any function `PupilDossierTimelineView` offered
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check: every entry of the six schemas is in the timeline, read through OpenRegister with the reader's rights, and the page opens from the learner page's "Dossier timeline" action
