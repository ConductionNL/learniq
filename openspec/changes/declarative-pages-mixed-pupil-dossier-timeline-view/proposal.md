# The pupil dossier timeline is a detail page of the learner

## Why

`PupilDossierTimelineView` was the last hand-written page of the pupil dossier. It merged six schemas into one feed because no manifest widget could do that. The library's timeline widget now can: a related source can match a field of the host record (`hostField`) and reach rows through an intermediate schema (`via`, ConductionNL/nextcloud-vue#4027, released in 2.313.0-dev.106).

## What changes

- `PupilDossierTimelineView` becomes a `detail` page of the learner profile on `/pupil-dossier/timeline/:id` with one `timeline` widget. Its sources are the learner's dossier notes, behaviour incidents, wellbeing check-ins, learning plans and support requests (each matched on `learnerId` against the profile's `ncUserId`), and the deliberation records of those support requests (through `via`), newest first.
- The learner page gets a "Dossier timeline" header action that opens it for that learner.
- `src/views/PupilDossierTimelineView.vue` and its registry entry are deleted. Its learner-id picker goes with it: the page is always opened for one learner.
- `@conduction/nextcloud-vue` goes to 2.313.0-dev.106.

## Out of scope

Rights stay as they were: each source is read through OpenRegister with the reader's own rights, as the old view did.
