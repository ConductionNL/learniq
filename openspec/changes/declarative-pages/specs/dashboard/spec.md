## MODIFIED Requirements

### Requirement: People domain dashboard
The system MUST provide a `PeopleDashboard` page (route `/people`) declared in the manifest as a `type: "dashboard"` page, so it renders as exactly one `CnDashboardPage` with no page component of its own. It MUST surface the people domain's KPIs (learners, active enrolments, cohorts, open attendance flags) as built-in `stat` widgets and MUST offer a built-in `object-table` widget per people leaf (learners, enrolments, attendance records, credentials) whose rows open the record and whose "View all" opens the leaf. It MUST NOT be rendered as a widget inside another dashboard.

#### Scenario: People dashboard renders one CnDashboardPage with people KPIs
- **GIVEN** an authenticated user navigates to `/people`
- **WHEN** the `PeopleDashboard` page renders
- **THEN** exactly one `CnDashboardPage` is present and its heading appears once
- **AND** people-domain KPI tiles (learners, active enrolments, cohorts, open attendance flags) are shown as distinct widgets

#### Scenario: People dashboard manage-lists link into the people leaves
- **GIVEN** the user is on the `PeopleDashboard` page
- **WHEN** they use a list's "View all" (e.g. the learners list)
- **THEN** the browser navigates to the corresponding people leaf route (e.g. `/learner-profiles`)

### Requirement: A fast-finder widget on the People dashboard

The `PeopleDashboard` page MUST place the registered `GlobalSearchWidget` widget (component `GlobalSearchWidget`) full-width above its KPI row, searching across `LearnerProfile` (grouped into Learners/Staff by `classifyPersonKind`) and `Cohort`, with results grouped by kind and each result keyboard-reachable (a real router-link, not a mouse-only click target). No new top-level menu entry is added.

#### Scenario: A search finds a learner, a staff member, and a cohort in one box

- **GIVEN** the People dashboard is open
- **WHEN** a user types a name matching a learner, a staff member, and a cohort
- **THEN** all three appear, grouped under "Learners", "Staff", and "Cohorts" headings
- **AND** each result is reachable by keyboard (Tab to focus, Enter to navigate) and navigates to the matching detail page

#### Scenario: No new top-level menu entry is added

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'no menu entry is named for global search, in either profile and for any role' (node unit test, npm run test:js-unit) -->

- **GIVEN** the app's menu manifest
- **WHEN** it is read after this change
- **THEN** no new top-level or `GroupPeople`-child menu entry named for global search exists — the widget
  lives only on the existing People dashboard page
