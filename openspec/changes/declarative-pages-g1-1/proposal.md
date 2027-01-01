# Six hand-written pages become manifest config (part 1)

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app is manifest config over the shared nextcloud-vue widgets. Six Learniq pages are still routed `type: "custom"` views that draw their own root around `CnPageHeader` and `CnDetailCard`: the admissions review board, the AI processing disclosure, the accessibility statement, the conference schedule board, the proctoring review queue and the grade impact detail. They miss the fleet's shared header, actions, tabs and not-found state.

nextcloud-vue now reads an index or detail page from an app's own endpoint, including a singleton record, and runs row, bulk and header actions against app endpoints (ConductionNL/nextcloud-vue#3765, #3766, released in 2.313.0-dev.50). That closes the gap the fleet audit named for each of these pages.

## What changes

- `@conduction/nextcloud-vue` moves to 2.313.0-dev.50.
- Each of the six pages becomes a `type: "index"` or `type: "detail"` manifest page with `entitySource: "endpoint"`; its `type: "custom"` entry is removed and the component is deleted, or kept only as a registered widget the page mounts.
- Every function a page offers today stays reachable from that page, behind the same rights check.
- A detail page among them shows the shared not-found state for a record that does not exist or that the reader may not see.

## Out of scope

The other Learniq custom pages, which later parts of the same epic convert.
