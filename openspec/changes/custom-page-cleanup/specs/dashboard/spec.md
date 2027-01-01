## MODIFIED Requirements

### Requirement: Per-role group-gated dashboard menu items

The per-role dashboard pages (`DashboardAdmin`, `DashboardTeacher`, `DashboardStudent`) SHALL be declared in the manifest as pages of the shared dashboard component with the role in `config.role`; no per-role wrapper component SHALL exist. Their routes, titles and group-gated menu entries are unchanged.

#### Scenario: A role page is only configuration
- **GIVEN** the manifest pages `DashboardAdmin`, `DashboardTeacher` and `DashboardStudent`
- **WHEN** the page renderer mounts one of them
- **THEN** it mounts `LearniqDashboards` with `role` taken from the page's `config.role`
- **AND** the component registry holds no `DashboardAdmin`, `DashboardTeacher` or `DashboardStudent` component
- test: `tests/unit-js/dashboardRolePages.test.mjs`
