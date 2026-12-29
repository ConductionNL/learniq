# Timetable conflict queue as a declared page

## Why

The timetable conflict queue on `/timetable-conflict-queue` is a routed `type: "custom"` page that lists conflicts, offers Acknowledge and Resolve per row and opens an import dialog (learniq#4154). The manifest can declare all three.

## What changes

- `TimetableConflictQueue` becomes a `type: "index"` page on `timetable-conflict` in `src/manifest.d/learning.json`, with the quick filters "Waiting for review" and "Acknowledged", and the row actions Acknowledge and Resolve as lifecycle transitions.
- "Import a timetable" is a header action that opens `TimetableImportDialog`, now a registered modal. The dialog asks the server whether the user may import and whether planninq is installed, and says so instead of the page doing it.
- `src/views/TimetableConflictQueue.vue` is removed.

## Impact

- `src/manifest.d/learning.json`, `src/registry.js`, `src/dialogs/TimetableImportDialog.vue`, `l10n/source/{en,nl}.json`.
- Spec `timetabling`: the queue is a declared page.
