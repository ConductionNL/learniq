# Declarative pages

## Why

Nine Learniq pages are routed `type: "custom"` pages although the shared page types and widgets can express them (learniq#4154). Each hand-rolled page carries its own header, actions and cards, so it drifts from every other page in the fleet and costs work on every library change.

## What changes

- Each page in learniq#4154 becomes a manifest entry of a shared page type (`dashboard`, `detail` or `index`) over built-in widgets.
- A part no built-in widget expresses is registered once as a `kind: "widget"` entry with a `_note`, and the page mounts it by type.
- The page component is deleted, or reduced to the registered widget.

First slice: `PeopleDashboard` on `/people`. Its KPI tiles are built-in `stat` widgets, its four lists are built-in `object-table` widgets that link into the people leaves, and its fast finder is the registered `GlobalSearchWidget` widget.

## Impact

- `src/manifest.d/people.json`, `src/registry.js`; `src/views/PeopleDashboard.vue` is removed.
- Spec `dashboard`: the people dashboard requirements name a declared page instead of a component.
