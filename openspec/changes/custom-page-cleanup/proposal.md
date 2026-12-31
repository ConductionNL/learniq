# Remove the three dashboard pass-through components

## Why

`DashboardAdmin`, `DashboardTeacher` and `DashboardStudent` were 20-line components whose only job was to render `LearniqDashboards` with one `role` value. Every Conduction app is moving its pages to manifest config over shared widgets, so a wrapper that only fixes a prop is dead weight.

## What changes

- The three pages keep their ids, routes and group-gated menu entries, but name `LearniqDashboards` as their component and carry the role in `config.role` (`admin`, `teacher`, `student`). The page renderer forwards `config` to the component as props, so the page behaves as before.
- The three wrapper components and their registry entries are deleted.

## Impact

None for users: the routes, menu entries, visibility rules and widgets are the same.
