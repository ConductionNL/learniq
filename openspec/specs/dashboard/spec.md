---
slug: dashboard
title: Role-Aware Dashboards
status: done
feature_tier: must
depends_on_adrs: [adr-001, adr-003, adr-012, adr-009]   # TODO until ADRs land
created: 2026-05-11
openspec_changes:
  - fix-dashboards-settings-notifications
---

# Role-Aware Dashboards

## Purpose

Present per-role dashboard surfaces (ADR-009 §6) as **three group-gated menu items** — Administration / Teaching / My learning — each routing to the shared dashboard component in its role view (admin / teacher / student); menu visibility follows `scholiq-{role}` Nextcloud group membership (admins see all three). The one "Vandaag" item carries the role choice the board learniq/LqDashboard draws (Docent, Mentor) on the page. Built exclusively on `@conduction/nextcloud-vue` dashboard primitives. Exactly one `CnDashboardPage` renders per route (no dashboard-in-dashboard nesting), and heavy cross-tenant analytics deep-link into launchpad rather than being reimplemented.

## Why
"Analytics dashboard" (#17, 39 demand) and "Student Analytics" (#18, 34 demand) score in the top 20 canonical features. Insight #16: OSS LMS leaders share dated UX — a modern Vue / NL-Design dashboard surface is the structural differentiator. Eight stories across six roles (mentor pattern view, manager team progress, board compliance %, board renewal report, principal Cito overview, parent grade digest, pupil grade-impact view, civil-servant RADIO progress) anchor this spec.

## What
Per-role landing dashboards composed via `@conduction/nextcloud-vue` primitives (CnDashboardPage, CnIndexPage) over Pinia stores reading OpenRegister + GraphQL: **teacher** (cohort distribution, soft-publish queue), **student/pupil** (next exams, grade impact, RADIO progress), **parent** (digest preferences, OPP signing tasks, sick reports), **HR/manager** (team learning progress, time-to-competence), **compliance officer / board** (live coverage % per regulation, NIS2 board proof, renewal status), **inspector / principal** (Cito overview per leerjaar, audit log access). Heavier analytics (cross-tenant trends) delegate to launchpad.

## User Stories
- As a mentor, I want a dashboard with absence patterns of my mentor class so I can spot a pupil with rising absence early.
- As a manager, I want one dashboard with each report row showing assigned, in-progress, completed, overdue counts. The cohort test-score trend heat map is a separate view of `student-analytics` (`GroupTrendHeatmap`), not part of the team tab.
- As a board member, I want live coverage % per regulation (BIO, AVG, NIS2, integriteit) with red/amber/green bands and 12-month trend.
- As a school principal, I want to export an inspectie-ready overview of Cito results per leerjaar to demonstrate basisvaardigheden to the Onderwijsinspectie.
- As a pupil, I want to see each new grade together with its weight and impact on my period average so I understand what to focus on next.

## Acceptance Criteria
- GIVEN a user logs in, WHEN their role resolves, THEN the matching dashboard layout loads as the default route (no manual selection).
- GIVEN a board member opens the compliance dashboard, WHEN data loads, THEN coverage % per regulation renders with red/amber/green bands within 2 seconds.
- GIVEN a manager opens the team tab, WHEN the page loads, THEN every report row shows assigned/in-progress/completed/overdue counts. The team tab draws no skill-area heat map; the trend heat map is the `GroupTrendHeatmap` view of `student-analytics`.
- GIVEN heavier cross-tenant analytics are needed, WHEN the user requests them, THEN the dashboard deep-links into launchpad (single-sign-on session shared).

## Requirements

### Requirement: Per-role group-gated dashboard menu items
The system MUST present one dashboard menu item, "Vandaag", for every role (the boards learniq/LqDashboard and the Vandaag boards per role). A user with more than one role chooses the view on the page with the role choice the board draws (Docent, Mentor); a user with one role gets that view without a choice. Per ADR-009 §6 the view is still resolved per role. Each item MUST be visible only to users whose resolved dashboard-view set includes that role, derived server-side from `scholiq-{role}` Nextcloud group membership (with the NC admin group short-circuiting to all three); an admin therefore sees all three items, and the view set always includes `student` so every Scholiq user reaches their own My-learning view. In the simple structure the role choice is the Today page's view switch: "Docent" holds the Today grid and "Mentor" the open attendance flags of the pupils the reader mentors (`AttendanceFlag.mentorId`), with their count. Each menu item routes to the shared dashboard component rendering that role's view (exactly one `CnDashboardPage` per route). The application root route MUST land each user on the dashboard view matching their resolved `primaryRole`; when the role cannot be resolved the system MUST fall back to the least-privileged (student) view.

#### Scenario: Learner sees only the My learning item and lands on it
@e2e tests/e2e/dashboard-role-menu-items.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'a learner sees Today with no role choice, and Today is the role dashboard that opens on the student view' (node unit test, npm run test:js-unit) and DashboardRoleServiceTest::testNoGroupResolvesToLearnerStudent (phpunit) -->
- **GIVEN** a signed-in user in the `scholiq-student` group only
- **WHEN** they open the Scholiq app
- **THEN** the navigation shows "Vandaag" and no role choice
- **AND** the app root lands on the student dashboard (my enrolments, my grades, due assignments, mandatory training)

#### Scenario: Instructor sees Teaching + My learning
@e2e tests/e2e/dashboard-role-menu-items.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'an instructor opens Today on the teacher view with Docent and Mentor to choose, and keeps My learning' (node unit test, npm run test:js-unit) and DashboardRoleServiceTest::testInstructorResolvesToTeacher (phpunit) -->
- **GIVEN** a signed-in user in the `scholiq-teacher` group
- **WHEN** they open the navigation
- **THEN** "Vandaag" opens the teacher view, with the role choice offering the views this user has (Docent, and Mentor when they mentor a group)
- **AND** the Teaching item renders the teacher dashboard (my courses, assignments to grade, sessions to mark, my cohorts)

#### Scenario: A teacher switches Today to the mentor view
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'Today offers the role choice Docent | Mentor as the board draws it' (node unit test, npm run test:js-unit) -->
- **GIVEN** a teacher who mentors 3B, on "Vandaag" in the simple structure
- **WHEN** they choose "Mentor" in the role choice
- **THEN** the page shows the open attendance flags of the pupils whose mentor they are, with their count, and the choice is kept for their next visit

#### Scenario: Admin sees all three dashboard items
@e2e tests/e2e/dashboard-role-menu-items.spec.ts
- **GIVEN** a signed-in user in the Nextcloud admin group
- **WHEN** they open the navigation
- **THEN** "Vandaag" opens the administrator view
- **AND** the role choice on the page switches to the teacher and learner views; there is no menu item per role

### Requirement: Use @conduction/nextcloud-vue dashboard components
The system MUST use `@conduction/nextcloud-vue` dashboard components (`CnDashboardPage` et al.) — no custom equivalents. A `type: "dashboard"` manifest page MUST declare its tiles directly in `config.widgets` / `config.layout` / `slots`, each slot resolving to a plain widget component (KPI card, list, chart). A dashboard page or any widget component it hosts MUST NOT render a nested `CnDashboardPage` (the dashboard-in-dashboard antipattern); exactly one `CnDashboardPage` MUST render per dashboard route.

#### Scenario: Single CnDashboardPage per route
@e2e tests/e2e/dashboard-single-page-per-route.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardSinglePage.test.mjs (node unit test, npm run test:js-unit): the three route-level views each open one CnDashboardPage and no widget opens another -->

- **GIVEN** the Scholiq dashboard route is rendered
- **WHEN** the component tree is inspected
- **THEN** exactly one `CnDashboardPage` is present and the page heading appears once

#### Scenario: Widgets declared on the manifest page

<!-- @e2e exclude covered by tests/unit-js/dashboardWidgetsDeclared.test.mjs 'every dashboard page lists its widgets, each with its own id and type' and 'no widget wraps a whole dashboard' (node unit test, npm run test:js-unit); a static manifest assertion with no screen of its own -->

- **GIVEN** a manifest page of `type: "dashboard"`
- **WHEN** its `config` is read
- **THEN** each KPI / manage tile is a distinct entry in `config.widgets` with its own widget `type`, and there is no single wrapper widget that re-renders the whole dashboard

### Requirement: Delegate heavy analytics to launchpad via deep links
The system MUST delegate cross-tenant or heavy-aggregation analytics to launchpad via deep links rather than reimplementing.

#### Scenario: Heavy analytics deep-link to launchpad
@e2e tests/e2e/dashboard-role-entry-points.spec.ts
- **GIVEN** a user viewing a Scholiq dashboard that surfaces a cross-tenant or heavy-aggregation analytics affordance
- **WHEN** the user requests that analytics view
- **THEN** the dashboard deep-links into launchpad (shared single-sign-on session) rather than rendering a Scholiq-local cross-tenant aggregation

### Requirement: Learning domain dashboard
The system MUST provide a `LearningDashboard` page (component `LearningDashboard`, route `/learning`) rendered as exactly one `CnDashboardPage`. It MUST surface the learning domain's KPIs (courses, curriculum/programmes, assignments, assessments, grades) as KPI tiles and MUST offer manage-list entry points into the learning leaves (e.g. courses, assignments). It MUST reuse existing `src/views/widgets/*` components (KPI cards, `ManageListWidget`) rather than custom equivalents, and MUST NOT be rendered as a widget inside another dashboard.

#### Scenario: Learning dashboard renders one CnDashboardPage with learning KPIs
@e2e tests/e2e/domain-dashboards.spec.ts
- **GIVEN** an authenticated user navigates to `/learning`
- **WHEN** the `LearningDashboard` renders
- **THEN** exactly one `CnDashboardPage` is present and its heading appears once
- **AND** learning-domain KPI tiles (e.g. courses, assignments, assessments, grades) are shown as distinct widgets
<!-- @e2e exclude covered in part by tests/unit-js/dashboardConfigs.test.mjs 'the Learning dashboard page declares the tiles and grid its component built' (node unit test, npm run test:js-unit): the page declares its course count tile, six lists and grid; the single rendered CnDashboardPage and its heading need a browser -->

#### Scenario: Learning dashboard manage-lists link into the learning leaves
@e2e tests/e2e/domain-dashboards.spec.ts
- **GIVEN** the user is on the `LearningDashboard`
- **WHEN** they use a manage-list entry point (e.g. the courses list)
- **THEN** the browser navigates to the corresponding learning leaf route (e.g. `/courses`)
<!-- @e2e exclude Covered by node test tests/unit-js/learningDashboardManageLists.test.mjs (each manage list links to an existing leaf page, the courses list to /courses, and opens an existing detail page). Not asserted: the browser click. -->

#### Scenario: Learning dashboard is not a nested dashboard
<!-- @e2e exclude Structural/anti-pattern assertion — enforced by the hydra dashboard-antipattern gate and the manifest/component unit tests (LearningDashboard is a page component, never referenced as a widget slot on another dashboard); not a positive DOM behaviour distinct from the single-CnDashboardPage scenario above. -->
- **GIVEN** the `LearningDashboard` component tree
- **WHEN** it is inspected
- **THEN** it renders a single `CnDashboardPage` and no widget it hosts renders a nested `CnDashboardPage`

### Requirement: People domain dashboard
The system MUST provide a `PeopleDashboard` page (component `PeopleDashboard`, route `/people`) rendered as exactly one `CnDashboardPage`. It MUST surface the people domain's KPIs (learners, enrolments, attendance, credentials) as KPI tiles and MUST offer manage-list entry points into the people leaves (e.g. learners, enrolments). It MUST reuse existing `src/views/widgets/*` components rather than custom equivalents, and MUST NOT be rendered as a widget inside another dashboard.

#### Scenario: People dashboard renders one CnDashboardPage with people KPIs
@e2e tests/e2e/domain-dashboards.spec.ts
- **GIVEN** an authenticated user navigates to `/people`
- **WHEN** the `PeopleDashboard` renders
- **THEN** exactly one `CnDashboardPage` is present and its heading appears once
- **AND** people-domain KPI tiles (e.g. learners, enrolments, attendance, credentials) are shown as distinct widgets
<!-- @e2e exclude covered in part by tests/unit-js/dashboardConfigs.test.mjs 'the People dashboard page declares the tiles and grid its component built' (node unit test, npm run test:js-unit): the page declares its stat tiles as distinct widgets on one grid; the single rendered CnDashboardPage and its heading need a browser -->

#### Scenario: People dashboard manage-lists link into the people leaves
@e2e tests/e2e/domain-dashboards.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs 'the People dashboard is a declared page whose lists open the people leaves' (node unit test, npm run test:js-unit: the four lists of the declared `PeopleDashboard` page each carry a view-all route to LearnerProfiles, Enrolments, AttendanceRecords and Credentials, and their columns and row routes resolve). Not asserted: following the link in the browser -->
- **GIVEN** the user is on the `PeopleDashboard`
- **WHEN** they use a manage-list entry point (e.g. the learners list)
- **THEN** the browser navigates to the corresponding people leaf route (e.g. `/learner-profiles`)

### Requirement: Every manifest role-visibility literal MUST resolve to a value the role resolver can emit

`DashboardRoleService::resolvePrimaryRole()` is the single source of `runtime.user.primaryRole`, the value every
`src/manifest.json` `visibleIf.user.primaryRole.in[]` gate is evaluated against. The system MUST guarantee that
the resolver's set of producible values is a superset of every role literal named across every `visibleIf`
gate in the app's effective manifest (base + `manifest.d/*.json` fragments). A `visibleIf` predicate is
fail-safe by construction — any mismatch hides the menu entry rather than erroring — so an unproducible literal
is a silent access-control misrepresentation, not a visible bug: the menu claims delegated access it can never
actually grant. The resolver MUST derive role membership from Nextcloud group membership using the unprefixed
group ids declared by the app's RBAC scope-map configuration (never a `scholiq-`-prefixed convention that no
declaration provisions), checked admin-first. The producible role vocabulary MUST be the canonical,
product-neutral set (`learner`, `instructor`, `team-lead`, `coordinator`, `hr`, `compliance-officer`,
`guardian`, `administration-manager`) shared with the `rbac-declare-groups` change — school-specific words
(`teacher`, `principal`, `mentor`, `parent`) MUST NOT appear as `visibleIf` literals or resolver return values.

#### Scenario: An instructor-group member sees the teaching entries and no administration entry
- **GIVEN** a signed-in user who is a member of the `instructors` Nextcloud group and no other privileged group
- **WHEN** they open the Scholiq navigation
- **THEN** Courses, Assignments, Assessments, Grades, Roll call and Conference rounds are visible
- **AND** App settings, Compliance, Data exchange, the Timetable conflicts queue and Book a conversation are not
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs 'an instructor sees the teaching entries and none of the administration ones' (node unit test, npm run test:js-unit) -->

#### Scenario: A coordinator-group member also sees the timetable conflict queue and the admissions entries
- **GIVEN** a signed-in user who is a member of the `coordinators` Nextcloud group and no other privileged group
- **WHEN** they open the Scholiq navigation
- **THEN** everything an instructor sees is visible, and so are the Timetable conflicts queue, Report card
  templates, Applications and Schools
- **AND** App settings, Compliance and Data exchange are not
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs 'a coordinator also sees the timetable conflict queue and the admissions entries' (node unit test, npm run test:js-unit) -->

#### Scenario: A guardian-group member sees none of the role-gated entries
- **GIVEN** a signed-in user who is a member of the `guardians` Nextcloud group and no other privileged group
- **WHEN** they open the Scholiq navigation
- **THEN** not one of the menu items gated on `visibleIf.user.primaryRole` is visible, so neither Conference
  rounds nor any staff-only item appears
- **AND** My timetable, which is not role-gated, remains visible
- **AND** conference booking is not a menu entry for a guardian: the guardian portal offers it
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs 'a guardian sees none of the role-gated entries' (node unit test, npm run test:js-unit) -->

#### Scenario: A learner with no privileged group membership sees exactly the learner entries
- **GIVEN** a signed-in user with the `learner` role and no membership in `instructors`, `coordinators`,
  `team-leads`, `guardians`, `hr`, `compliance-officers`, or `administration-managers`, and not in the
  Nextcloud admin group
- **WHEN** they open the Scholiq navigation
- **THEN** of the menu items gated on `visibleIf.user.primaryRole`, exactly six are visible (My evaluations,
  Course catalogue, My work groups, Check in, Optional lessons and Timetables) and every other one is individually
  confirmed absent
- **AND** My timetable remains visible (it is not gated on `primaryRole`)
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs 'a learner sees exactly the six learner entries of the role-gated menu' (node unit test, npm run test:js-unit) -->

### Requirement: Administrators MUST retain access to every role-gated menu item

A `visibleIf.user.primaryRole.in[]` gate that omits `admin` is unreachable by the one role Nextcloud always
guarantees exists, on every installation, from first boot. The system MUST include `admin` in the `in[]` list
of every menu item gated on `user.primaryRole`, with no exception, so that an administrator can always reach
every feature the app ships regardless of which delegated roles are or are not yet populated with users.
`tests/validate-menu-role-gates.js` (`npm run check:menu-role-gates`, rule 8) fails when a menu gate leaves `admin` out.

#### Scenario: Admin sees the Compliance item
@e2e tests/e2e/dashboard-role-menu-items.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs (node unit test, npm run test:js-unit): the built menu shows the entry to the admin role -->

- **GIVEN** a signed-in user in the Nextcloud admin group
- **WHEN** they open the Scholiq navigation
- **THEN** the Compliance menu item is visible under Insight
- **AND** opening it renders `/apps/scholiq/compliance` with the seeded regulation, attestation, and
  external-training coverage data

#### Scenario: Admin sees Book Conference Slots
@e2e tests/e2e/dashboard-admin-book-conversation.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleMenus.test.mjs (node unit test, npm run test:js-unit): the built menu shows the entry to the admin role -->

- **GIVEN** a signed-in user in the Nextcloud admin group
- **WHEN** they open the Scholiq navigation
- **THEN** the Book Conference Slots menu item is visible under Conferences

### Requirement: A CI gate MUST reject a manifest role literal the resolver cannot emit, and a group name no declaration provisions

Because a `visibleIf` mismatch is silent in the running app, the guarantee in the two requirements above MUST
be enforced mechanically before merge, not only by manual review. The fleet's manifest cross-reference gate
MUST fail a pull request that either (a) introduces or leaves a `visibleIf.user.primaryRole.in[]` literal in
the effective manifest that the app's role resolver cannot emit, or (b) introduces or leaves an
`IGroupManager::isInGroup()` call site naming a group id that is not declared anywhere the app's RBAC group
collector reads (its OAS scope map or `authorization` blocks).

#### Scenario: Gate fails on a role literal the resolver cannot produce

@e2e exclude covered in part by tests/validate-menu-role-gates.js (npm run check:menu-role-gates): it parses the roles `DashboardRoleService::resolvePrimaryRole()` can emit and fails naming the menu item id and the literal, seen failing with `auditor` in a `visibleIf` of DashboardMentorMenu. The `role-resolvable` finding and the `failed` status are the fleet manifest cross-reference gate's (hydra-gates, run on pull requests), not learniq code, so no learniq test can hold them
@e2e exclude the gate itself is the fleet's manifest cross-reference gate (hydra-gate-effective-manifest-crossref), run in CI against the pull request diff, and no test in this repository drives a failing run of it; this app's side of it is proven by tests/Unit/Manifest/PrimaryRoleLiteralsAreEmittableTest.php::testEveryNamedRoleIsOneTheResolverCanEmit (phpunit: every role a `user.primaryRole` gate names in the manifest and its fragments is one the resolver can return, so an unproducible literal such as `auditor` fails that test).
- **GIVEN** a pull request adds `"in": ["admin", "auditor"]` to a manifest `visibleIf.user.primaryRole` gate
- **AND** `DashboardRoleService::resolvePrimaryRole()` has no path that can return `"auditor"`
- **WHEN** the manifest cross-reference gate runs against the PR diff
- **THEN** the gate reports a `role-resolvable` finding naming the gate's menu item id and the unproducible
  literal
- **AND** the gate's overall status is `failed`

#### Scenario: Gate fails on a group name no declaration provisions

@e2e exclude not learniq behaviour: the `group-declared` finding on an undeclared `isInGroup()` group is reported by the fleet manifest cross-reference gate (hydra-gates, run on pull requests); learniq holds only the call sites and the group declarations the gate reads, and no test of its own can fail on it
@e2e exclude the gate itself is the fleet's manifest cross-reference gate (hydra-gate-effective-manifest-crossref), run in CI against the pull request diff, and no test in this repository drives a failing run of it; this app's side of it is proven by tests/Unit/Service/DashboardRoleServiceTest.php::testEveryRoleGroupIsADeclaredScope (phpunit: every group behind a role, and the confidential counsellor group, is declared in the register's scope map).
- **GIVEN** a pull request adds a new `isInGroup($uid, 'auditors')` call to `DashboardRoleService`
- **AND** no register/schema `authorization` block or OAS scope map anywhere in the app declares the group id
  `auditors`
- **WHEN** the manifest cross-reference gate runs against the PR diff
- **THEN** the gate reports a `group-declared` finding naming the call site and the undeclared group id
- **AND** the gate's overall status is `failed`

#### Scenario: Gate passes when every literal and every group are accounted for

@e2e exclude covered in part by tests/validate-menu-role-gates.js (npm run check:menu-role-gates), which passes today for the role literals (10 emittable roles, every `visibleIf` literal among them). The group half and the `passed` status are the fleet manifest cross-reference gate's (hydra-gates, run on pull requests), not learniq code
@e2e exclude covered for this app by tests/Unit/Manifest/PrimaryRoleLiteralsAreEmittableTest.php::testEveryNamedRoleIsOneTheResolverCanEmit and tests/Unit/Service/DashboardRoleServiceTest.php::testEveryRoleGroupIsADeclaredScope (phpunit: every named role is emittable and every group behind a role is declared); a passing run of the fleet gate itself is not driven here.
- **GIVEN** a pull request's manifest names only role literals `DashboardRoleService::resolvePrimaryRole()` can
  emit, and every `isInGroup()` call site names a group declared in the app's RBAC configuration
- **WHEN** the manifest cross-reference gate runs against the PR diff
- **THEN** the `role-resolvable` and `group-declared` checks both report zero findings
- **AND** the gate's overall status is `passed`

### Requirement: Mentor, IB-er, and director each get a named, role-gated entry point to the operational dashboard

The system MUST present three additional nav entries under the existing dashboard menu group:
`DashboardMentorMenu` (label "Mentor"), `DashboardIbMenu` (label "IB-er"), and
`DashboardDirectorMenu` (label "Director"), each routing to the existing `DashboardTeacher` page.
Each entry MUST be gated on `user.primaryRole` via the already-resolved, already-exposed
`primaryRole` runtime value (`DashboardRoleService::resolvePrimaryRole()`), NOT a new
`canXDashboard` boolean: `DashboardMentorMenu` on `instructor`/`admin`, `DashboardIbMenu` on
`coordinator`/`admin`, `DashboardDirectorMenu` on `administration-manager`/`admin` — mirroring the
existing `Compliance`/`AiProcessingDisclosure` entries' own `user.primaryRole`-gated pattern in the
same manifest file. These entries render the SAME operational dashboard content
`DashboardTeacher`/`LearniqDashboards.vue` already ships (distinct per-role widget content is
explicitly out of scope for this requirement — see the change's proposal.md).

#### Scenario: An instructor sees the Mentor entry point
@e2e tests/e2e/dashboard-role-entry-points.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleEntryPoints.test.mjs 'an instructor is shown the Mentor entry and neither of the other two' and 'each entry opens the page the Teaching entry opens' (node unit test, npm run test:js-unit) -->

- **GIVEN** a signed-in user whose resolved `primaryRole` is `instructor`
- **WHEN** they open the navigation
- **THEN** a **Mentor** nav entry is shown, routing to the same page the existing **Teaching**
  entry routes to

#### Scenario: A coordinator sees the IB-er entry point, and an administration-manager sees the Director entry point
@e2e tests/e2e/dashboard-role-entry-points.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleEntryPoints.test.mjs 'a coordinator is shown the IB-er entry and an administration manager the Director entry' (node unit test, npm run test:js-unit) -->

- **GIVEN** a signed-in user whose resolved `primaryRole` is `coordinator`
- **WHEN** they open the navigation
- **THEN** an **IB-er** nav entry is shown
- **GIVEN** a signed-in user whose resolved `primaryRole` is `administration-manager`
- **WHEN** they open the navigation
- **THEN** a **Director** nav entry is shown

#### Scenario: An admin sees all three new entries
@e2e tests/e2e/dashboard-admin-entry-points.spec.ts
<!-- @e2e exclude covered by tests/unit-js/dashboardRoleEntryPoints.test.mjs 'an administrator is shown all three entries' (node unit test, npm run test:js-unit) -->

- **GIVEN** a signed-in user in the Nextcloud admin group
- **WHEN** they open the navigation
- **THEN** **Mentor**, **IB-er**, and **Director** entries are all shown, alongside the existing
  **Administration**, **Teaching**, and **My learning** entries

### Requirement: A fast-finder query builder splits one search term into per-kind OpenRegister requests

`src/utils/globalSearch.js` MUST export `buildGlobalSearchRequests(term, options)`, a pure function that,
given a non-blank search term, returns exactly two OpenRegister request descriptors — one for the
`learner-profile` schema and one for the `cohort` schema, both `x-openregister.searchable: true` — each
carrying an OpenRegister `_search` param set to the trimmed term and a `_limit` (default 8). A blank or
whitespace-only term MUST return an empty array (no unfiltered request is ever issued).

`classifyPersonKind(roles)` MUST classify a `learner-profile` row as `'staff'` when its `roles` array
contains any of `instructor`, `hr`, `manager`, `compliance-officer`, `admin`, `mentor`, `principal`, or
`inspector`, and `'learner'` otherwise (including an empty, missing, or `learner`/`parent`-only `roles`
array) — findings G-new-1 (learniq has no dedicated `Staff` schema; a staff member is a `LearnerProfile`).

#### Scenario: A blank term builds no requests

<!-- @e2e exclude covered by tests/unit-js/globalSearch.test.mjs 'a blank search term builds no requests' (node unit test, npm run test:js-unit) -->

- **GIVEN** an empty or whitespace-only search term
- **WHEN** `buildGlobalSearchRequests` is called
- **THEN** it returns an empty array

#### Scenario: A real term builds one learner-profile and one cohort request

<!-- @e2e exclude covered by tests/unit-js/globalSearch.test.mjs 'a real term builds exactly one learner-profile and one cohort request, both searchable schemas' (node unit test, npm run test:js-unit) -->

- **GIVEN** a non-blank search term
- **WHEN** `buildGlobalSearchRequests` is called
- **THEN** it returns a `learner-profile` request and a `cohort` request, each carrying `_search` set to the
  trimmed term

#### Scenario: Every declared staff role classifies as staff, not learner

<!-- @e2e exclude covered by tests/unit-js/globalSearch.test.mjs 'classifyPersonKind: every declared staff role classifies as staff' (node unit test, npm run test:js-unit) -->

- **GIVEN** a `learner-profile` row whose `roles` array contains a staff role (`instructor`, `hr`, `manager`,
  `compliance-officer`, `admin`, `mentor`, `principal`, or `inspector`)
- **WHEN** `classifyPersonKind` is called with that row's `roles`
- **THEN** it returns `'staff'`

#### Scenario: A row with no roles set defaults to learner

<!-- @e2e exclude covered by tests/unit-js/globalSearch.test.mjs 'classifyPersonKind: no roles at all defaults to learner, not staff' (node unit test, npm run test:js-unit) -->

- **GIVEN** a `learner-profile` row with an empty or missing `roles` array
- **WHEN** `classifyPersonKind` is called
- **THEN** it returns `'learner'`

### Requirement: A fast-finder widget on the People dashboard

`PeopleDashboard.vue` MUST include a full-width `GlobalSearchWidget` above its existing KPI row, searching
across `LearnerProfile` (grouped into Learners/Staff by `classifyPersonKind`) and `Cohort`, with results
grouped by kind and each result keyboard-reachable (a real router-link, not a mouse-only click target). No
new top-level menu entry is added.

#### Scenario: A search finds a learner, a staff member, and a cohort in one box

@e2e tests/e2e/people-global-search.spec.ts
- **GIVEN** the People dashboard is open
- **WHEN** a user types a name matching a learner, a staff member, and a cohort
- **THEN** all three appear, grouped under "Learners", "Staff", and "Cohorts" headings
- **AND** each result is reachable by keyboard (Tab to focus, Enter to navigate) and navigates to the
  matching detail page

#### Scenario: No new top-level menu entry is added

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'no menu entry is named for global search, in either profile and for any role' (node unit test, npm run test:js-unit) -->

- **GIVEN** the app's menu manifest
- **WHEN** it is read after this change
- **THEN** no new top-level or `GroupPeople`-child menu entry named for global search exists — the widget
  lives only on the existing People dashboard page

### Requirement: The engagement tiles of a group teacher count only their own groups
The boards draw the engagement tiles school-wide on learniq/LqTeacherToday (team leader); the teacher's own-groups version and the no-number case have no board yet.
When the user's primary role is `instructor`, the teacher dashboard's "Avg. engagement score" and "Open engagement flags" tiles MUST aggregate only engagement rows whose `learnerId` is listed in `learnerIds` of a cohort whose `teacherIds` lists the user. Any other role that reaches the teacher view MUST keep the school-wide tiles. While the scope is loading, and when the scope holds no pupils, a tile MUST NOT ask the server for an unfiltered aggregate.

#### Scenario: The teacher of Groep 7 sees the engagement of Groep 7
<!-- @e2e exclude covered by tests/unit-js/teacherScope.test.mjs 'an engagement tile of a group teacher counts only the pupils of their groups' (node unit test, npm run test:js-unit) -->
- **GIVEN** `po-leerkracht-09` teaches Groep 7 and no other group
- **WHEN** they open the teacher dashboard
- **THEN** "Avg. engagement score" averages the scores of Groep 7's pupils only
- **AND** "Open engagement flags" counts the open flags of Groep 7's pupils only

#### Scenario: A coordinator keeps the school-wide tiles
@e2e tests/e2e/dashboard-teacher-engagement-scope.spec.ts
<!-- @e2e exclude covered by tests/unit-js/teacherScope.test.mjs 'an engagement tile of a school-wide role keeps counting the whole school' (node unit test, npm run test:js-unit) -->
- **GIVEN** `po-ib-01` is a coordinator
- **WHEN** they open the teacher dashboard
- **THEN** both tiles aggregate every engagement row in the school

#### Scenario: A teacher without pupils gets no school-wide number
@e2e tests/e2e/dashboard-teacher-engagement-scope.spec.ts
<!-- @e2e exclude covered by tests/unit-js/teacherScope.test.mjs 'an engagement tile never asks for the whole school while the scope loads or is empty' (node unit test, npm run test:js-unit) -->
- **GIVEN** a teacher whose cohorts list no pupils, or who teaches no cohort
- **WHEN** they open the teacher dashboard
- **THEN** both tiles show no number
- **AND** the dashboard never asks for an unfiltered engagement aggregate

### Requirement: The HR Today subtitle names the school

The Today page MUST end an HR employee's subtitle with the name of the school when the instance holds exactly one `school` row the reader can see. With no school, several schools or a failed read, the subtitle MUST stay the line without a name. The page MUST read the school only for a role whose manifest config has a line that names it.

#### Scenario: One school

<!-- @e2e exclude covered by tests/unit-js/schoolName.test.mjs 'the HR line names the school on every dashboard page, in Dutch' (node unit test, npm run test:js-unit) -->
- **GIVEN** an instance with the one school Zuiddrecht College
- **WHEN** an HR employee opens Today in Dutch
- **THEN** the line after the date reads "hr-medewerker · schoolbreed, alle locaties van Zuiddrecht College"

#### Scenario: Several schools

<!-- @e2e exclude covered by tests/unit-js/todayTitles.test.mjs 'the line after the date says what the board says, in Dutch' and tests/unit-js/schoolName.test.mjs 'no school, several schools or no name give no name' (node unit test, npm run test:js-unit) -->
- **GIVEN** an instance with two schools
- **WHEN** an HR employee opens Today in Dutch
- **THEN** the line after the date reads "hr-medewerker · schoolbreed, alle locaties"

### Requirement: HR reads learners, enrolments, attendance and diplomas on one searchable page

The People dashboard MUST show counts and short lists of learners, enrolments, attendance and certificates for the whole school, and a search across them. The menu entry MUST be visible to `hr` among the staff groups.

#### Scenario: An HR officer searches the People dashboard

@e2e tests/e2e/people-dashboard-global-search.spec.ts
- **GIVEN** an HR officer
- **WHEN** they open the People dashboard and type a learner's name
- **THEN** the page shows the four counts and the matching learner

## Standards
NL Design System, WCAG 2.1 AA, Schema.org `Dataset` / `Observation`, Caliper Analytics for event source.

## Data Model
See `docs/ARCHITECTURE.md`. Uses: `RoleAssignment`, `DashboardPreference`. Reads from every other spec's entities via OpenRegister read-only views.

## Out of Scope
- Custom-report builder (V2; launchpad territory).
- Cross-tenant benchmarking / sectoraal vergelijken (launchpad + Specter feeds).
- Mobile-native apps (responsive Vue is MVP).

### Requirement: REQ-STD-001 The start page is Today for the teaching roles in the simple structure

In the simple structure the page at `/` MUST be a typed dashboard titled Today for a user whose primary role is `instructor`, `coordinator`, `administration-manager` or `admin`. For every other role, and in the full structure, the page MUST be the role dashboard the manifest declares. The page MUST keep its id and its address, and MUST hold library widgets only.

#### Scenario: An administrator opens learniq on the simple structure and lands on Today
- **GIVEN** `menu_structure` is unset or `simple`
- **WHEN** a Nextcloud administrator opens learniq
- **THEN** the page MUST be titled Today
- **AND** it MUST open on the School today view, because an administrator's Today role is the head (see "A head's Today holds only what a head acts on"): the First today card with the head's tiles right under it, and none of the Teacher view's lessons
- **AND** the Teaching dashboard MUST be one card away
<!-- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs 'the page at / is the Today dashboard for the teaching roles, in the simple structure only' (node unit test, npm run test:js-unit): in the simple structure the admin's page at / is a dashboard titled Today; the card contents and the Teaching dashboard link need a browser -->

#### Scenario: A school's teacher reads the counters of her own day
<!-- @e2e exclude not driven: tests/unit-js/structureProfile.test.mjs pins the Today tiles' endpoints and captions, but no test renders the primary and secondary school wording for a teacher -->
- **GIVEN** a teacher in an example school set
- **WHEN** she opens Today
- **THEN** in the primary school she reads "Verwacht in de klas" and "Wacht op u"
- **AND** in the secondary school she reads "Na te kijken" and "Afwezig gemeld"

#### Scenario: A learner keeps the role dashboard

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the page at / is the Today dashboard for the teaching roles, in the simple structure only' (node unit test, npm run test:js-unit) -->

- **GIVEN** a user whose primary role is not one of the four
- **WHEN** the simple structure is built
- **THEN** the page at `/` MUST equal the manifest's page

#### Scenario: The full structure is unchanged

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the page at / is the Today dashboard for the teaching roles, in the simple structure only' (node unit test, npm run test:js-unit) -->

- **GIVEN** `menu_structure` is `full`
- **WHEN** the manifest is built for any role
- **THEN** the page at `/` MUST equal the manifest's page

#### Scenario: A condition nobody can judge leaves the page alone
@e2e exclude A rule on the build function; asserted in tests/unit-js/structureProfile.test.mjs.
- **GIVEN** an overlay with a `when` and no evaluator
- **WHEN** the manifest is built
- **THEN** the overlay MUST be skipped

### Requirement: REQ-STD-002 Every number on Today opens the list it counts

Each of the four counts "Lessen vandaag", "Deze week", "In te leveren" and "Ongeoorloofd" MUST be a filter on fields the schema has, and MUST open a list of the same schema with the same filter: either a list that carries that filter itself, or a list opened with the filter in the address. "Na te kijken" and "Aanwezig vandaag" are figures and open nothing. A tile label MUST be at most eighteen characters. The First today card MUST show only when its count is above zero, and its button MUST open exactly the records it counts.

#### Scenario: A tile and its list agree

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'every number on Today uses the filter of the list it opens' (node unit test, npm run test:js-unit) -->

- **GIVEN** a count on Today
- **WHEN** its filter and its link are read
- **THEN** every field in the filter MUST exist on the schema
- **AND** the list it opens MUST show the same schema with the same filter

#### Scenario: Nothing open, no card

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the First today card shows for open flags and hides for none, by the library own rule' (node unit test, npm run test:js-unit) -->

- **GIVEN** no attendance flag is open
- **WHEN** Today renders
- **THEN** the First today card MUST NOT show

### Requirement: REQ-STD-003 Today links no page a role could not already reach

Every page Today links for a role MUST be a page the full menu puts within one step for that role.

#### Scenario: The links follow the role

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'Today links no page the full menu keeps from a role it is for' (node unit test, npm run test:js-unit) -->

- **GIVEN** one of the four roles
- **WHEN** the links on Today are read
- **THEN** each MUST open a page the full menu offers that role, in the menu or one step from it

### Requirement: REQ-STD-004 Today is laid out in two columns as the board draws it

Under the attention card, Today MUST show a main column with "Mijn lessen vandaag" and "Signalen in mijn groepen", and a side column with the six counters in two columns, then "Nakijken" and "Berichten van ouders", so no label is cut. The lessons list MUST read sessions that start today and open a lesson and the Lessons today list; the flags list MUST read open flags and open a flag and the Attendance flags list with the same filter. Both lists MUST be library widgets. Other dashboards MUST follow below at full width.

#### Scenario: The two lists open what they show

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the two lists on Today open what they show' (node unit test, npm run test:js-unit) -->

- **GIVEN** the Today dashboard
- **WHEN** its lists are read
- **THEN** each row opens a detail page of the schema the list reads
- **AND** "View all" opens an index page of that schema with the same filter

#### Scenario: The columns hold what the board draws
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'Today sits in two columns as the board draws it' (node unit test, npm run test:js-unit) -->
- **GIVEN** the Today dashboard
- **WHEN** its layout is read
- **THEN** the lessons and the signals sit at the left
- **AND** the six counters sit at the right in two columns, with "Nakijken" and "Berichten van ouders" under them

### Requirement: The teacher dashboard of a group teacher lists only their own groups
When the user's primary role is `instructor`, the teacher dashboard's cohort list MUST show only cohorts whose `teacherIds` lists the user. Its session and assignment lists MUST show only rows whose `cohortId` is one of those cohorts. Its course list MUST show only the courses those cohorts run: their `courseId`, and the `courseIds` of their programme. Any other role that reaches the teacher view MUST keep the school-wide lists. A list whose scope is empty MUST show no rows and MUST NOT ask the server for an unfiltered list. Each list MUST show fields its schema declares, never a raw reference id.

#### Scenario: The teacher of Groep 7 sees Groep 7
<!-- @e2e exclude covered by tests/unit-js/dashboardTeacherScope.test.mjs 'a group teacher gets the cohorts they teach and the courses those cohorts and programmes run' (node unit test, npm run test:js-unit) -->
- **GIVEN** `po-leerkracht-09` teaches Groep 7 and no other group
- **WHEN** they open the teacher dashboard
- **THEN** "Mijn groepen" lists Groep 7 only
- **AND** the session and assignment lists show only Groep 7's rows
- **AND** the course list shows only the courses Groep 7 runs

#### Scenario: A coordinator keeps the school-wide view
@e2e tests/e2e/dashboard-teacher-lists-school-wide.spec.ts
<!-- @e2e exclude covered by tests/unit-js/teacherScope.test.mjs 'school-wide roles get no filter' (node unit test, npm run test:js-unit) -->
- **GIVEN** `po-ib-01` is a coordinator
- **WHEN** they open the teacher dashboard
- **THEN** the lists show every group in the school

#### Scenario: A teacher without a group sees empty lists

<!-- @e2e exclude covered by tests/unit-js/teacherScope.test.mjs 'a teacher without a group gets lists that match nothing, not the whole school' (node unit test, npm run test:js-unit) -->

- **GIVEN** a new teacher who teaches no group yet
- **WHEN** they open the teacher dashboard
- **THEN** the session, assignment and course lists are empty
- **AND** the dashboard never asks for those lists without a filter

#### Scenario: The lists show names, not ids
<!-- @e2e exclude not driven: tests/unit-js/teacherScope.test.mjs 'every column of the teacher widgets is a field the schema has' checks the columns exist, not that a rendered row shows a name instead of a uuid -->
- **WHEN** a teacher opens the teacher dashboard
- **THEN** the cohort list shows each group's name, period and status, not a programme uuid
- **AND** the session and assignment lists show each row's title

### Requirement: Today shows one First today card per role, from the role's ordered rules

For the group teacher, subject teacher, mentor, intern begeleider and head of school, Today MUST show at most one First today card: the first rule of that role's ordered list (design.md) that has at least one row, as one sentence, one line of context and at most two actions. When no rule has a row, no card MUST show.

#### Scenario: Meester Daan before 8.45
<!-- @e2e exclude covered by FirstTodayRulesTest::testTheFirstRuleWithARowWinsAndLaterRulesAreNotRead and FirstTodayCardTest::testTheOpenRegisterNamesTheParentReports (phpunit) -->
- **GIVEN** groep 7's register for Monday 5 October is not filled and two pupils were reported absent by their parents
- **WHEN** Daan opens Today at 8.30
- **THEN** the card reads "Het register van vandaag is nog niet ingevuld" with "Twee leerlingen zijn afgemeld door hun ouders" and the action "Register invullen"

#### Scenario: Nothing first

<!-- @e2e exclude covered by FirstTodayServiceTest::testNothingFirstAnswersNoRule (phpunit) -->

- **GIVEN** the register is filled and nothing waits
- **WHEN** Daan opens Today
- **THEN** no First today card shows

### Requirement: A mentor switches Today to her mentor class

A teacher who is the mentor of a cohort MUST be able to switch Today between Docent and Mentor; the Mentor view MUST narrow signals, conference counts and messages to the pupils of her mentor class. A teacher who is no mentor MUST NOT see the switch.

#### Scenario: Mevrouw Kramer as mentor
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the Mentor view lists the signals in her class per pupil and counts her open attendance flags' and 'Today offers the role choice Docent | Mentor as the board draws it' (node unit test, npm run test:js-unit) -->
- **GIVEN** Sanne Kramer is mentor of H4b
- **WHEN** she switches to Mentor
- **THEN** she reads "Mentorgesprekken volgende week, 16 van 27 gepland" and the signals of H4b only

### Requirement: Each role tile counts what that role acts on and opens the list it counts

Today MUST offer per role the tiles of the proposal's table that learniq can count: registers not filled, parent reports waiting, submissions to mark, conference times chosen and to confirm, plans ending without evaluation, registers filled per group, pupils with three or more insufficient grades per year, lessons cancelled today, leave to decide. Each tile MUST open the list it counts with the same filter, and MUST count only rows the user may read.

#### Scenario: The directeur at 9.05
<!-- @e2e exclude covered by TodayCountFactsTest::testRegistersFilledPerGroupReadsSevenOfEight (phpunit) -->
- **GIVEN** seven of eight groups filled their register
- **WHEN** the directeur opens Today
- **THEN** "Aanwezigheid per groep" reads "7 van 8 registers ingevuld", and opening it lists groep 3 as not filled

### Requirement: A teacher's Today lists her own lessons of the day with what each register says

Today's "My lessons today" (board vaartveld/LqToday, "Mijn lessen vandaag") MUST list the reader's own lessons of today in order: a lesson she covers, a lesson whose course the group's subject teacher assignments give her, a lesson without a course in a group she mentors, and every lesson of a group without subject teacher assignments. Each row MUST show its lesson hour and time, subject and group, its room and what its register says: Filled in with the saved marks (present, ill, late, absent), To fill in when it started without marks with an action that opens the roll call of that lesson, Later with the group's size, or Cancelled. Her first lesson still to start that is not cancelled MUST say it is her next lesson. A lesson hour between two of her lessons MUST show as a free period. The list MUST read only groups whose register she may open (GET /api/today/lessons).

#### Scenario: Pieter Jansen at the break
<!-- @e2e exclude covered by LessonsTodayTest::testSheSeesHerOwnLessonsWithWhatEachRegisterSays (phpunit) -->
- **GIVEN** Pieter Jansen teaches Nederlands in 3HV-B in the 1st and 4th hour, mentors it, and filled the register of the 1st hour (25 present, 1 ill, 1 late)
- **WHEN** he opens Today at 10:15
- **THEN** he reads "1 · Nederlands · 3HV-B · 08:30 - 09:20 · Lokaal 1.12 · 25 aanwezig, 1 ziek, 1 te laat" with "Ingevuld", then "Tussenuur" for the 2nd and 3rd hour, then the 4th hour with "uw volgende les" and "Straks", and the Mentoruur in the 6th hour; Wiskunde A and Economie of 3HV-B are not in his list

### Requirement: A lesson on a teacher's Today that holds a test says so

On Today's "My lessons today" a lesson of hers that holds a test (a published assignment on that lesson that counts in a plan, curriculumPlanComponentId) MUST name the test on its line after the pupils, and a lesson still to come MUST read "Test" ("Toets") in its pill instead of "Later" (board vaartveld/LqToday, "Lokaal 1.12 · 25 leerlingen · SO spelling" with pill Toets). A lesson whose register is filled in or to fill in keeps that state in its pill; a cancelled lesson names no test.

#### Scenario: Sander Bos's SO
<!-- @e2e exclude covered by LessonsTodayTest::testALessonWithATestSaysSo and LessonsTodayTest::testACancelledLessonDoesNotNameItsTest (phpunit) -->
- **GIVEN** Sander Bos teaches Wiskunde A in 3HV-B in the 3rd hour today and the published assignment "SO paragraaf 3.2" on that lesson counts in the plan
- **WHEN** he opens Today before that lesson
- **THEN** its row reads "Lokaal 2.14 · 27 leerlingen · SO paragraaf 3.2 · uw volgende les" with the pill Toets

### Requirement: A teacher's Today lists the hand-ins she has to mark, per assignment

Today's "Marking" (board vaartveld/LqToday, "Nakijken") MUST list, per published or closed assignment of the reader's own groups whose course is hers (by the group's subject teacher assignments, as for her lessons), how many pupils handed in out of the pupils it is for, how many of those hand-ins she marked (a hand-in is marked when it carries a grade or was returned), and what its deadline says: today is the last day, the day it closes, or the day it closed. Each row MUST show a bar of the marked share and open the assignment. An assignment MUST show while it holds hand-ins she has not marked, or while it is published and due within a week; the latest deadline comes first, at most five rows. An assignment with double marking MUST also count for a teacher its hand-ins name as a marker (`markerIds`), when it is not of her own groups: only those hand-ins count, and one is marked once it carries a grade, was returned or holds her own submitted mark. The answer MUST also carry the hand-ins to mark, the assignments with work to mark and the hand-ins that came in today (GET /api/today/review).

#### Scenario: Pieter Jansen's reading reports

<!-- @e2e exclude covered by ReviewTodayTest::testSheSeesWhatSheHasToMarkPerAssignment (phpunit) -->

- **GIVEN** Pieter Jansen teaches Nederlands in 3HV-B, the Leesverslag of 3HV-B (27 pupils) is due today and 19 pupils handed it in, none marked, and Wiskunde A of 3HV-B (taught by Sander Bos) has hand-ins too
- **WHEN** he opens Today
- **THEN** Nakijken reads "Leesverslag · 3HV-B", "19 van 27 ingeleverd · vandaag is de laatste dag" and "0 van 19 nagekeken" with an empty bar, and the Wiskunde A assignment is not in his list

#### Scenario: Anna Bakker marks the Betoog of 3HV-B as second marker

<!-- @e2e exclude covered by ReviewTodayTest::testASecondMarkerCountsTheHandInsAllocatedToHer (phpunit) -->

- **GIVEN** the Betoog schrijven of 3HV-B (Nederlands, Pieter Jansen) has two markers per hand-in, Pieter Jansen and Anna Bakker, who teaches English and no Nederlands; 14 pupils handed it in and Anna submitted her mark on one of them
- **WHEN** Anna opens Today
- **THEN** Nakijken lists "Betoog schrijven · 3HV-B" with "1 van 14 nagekeken", and her Na te kijken tile counts 13 of them

### Requirement: A teacher's Today lists the pupils absent in her lessons, with why

Today's "Absent in my lessons" (board vaartveld/LqToday, "Afwezig in mijn lessen") MUST list the pupils who miss one of the reader's own lessons of today (her lessons as in My lessons today, cancelled lessons left out): a pupil with an approved or open absence report that covers today and that lesson's hour (a report without lesson hours covers the whole day), and a pupil the lesson's register marks absent. Each row MUST show the pupil and group with their initials and why: for an illness that began before today since when ("Ziek sinds vrijdag"); otherwise the reason (Ziek for an illness, else the reporter's own words, else its category), its lesson hours when the report names them, and who reported it at what time when that was today ("gemeld door een ouder om 07:48 uur") or that it was reported in advance; a pupil without a report reads as absent, or absent without a report, in that lesson hour. Rows MUST follow her lessons in order, then the pupil's name. The answer MUST also carry the pupils absent and the pupils of her groups with a lesson of hers today (GET /api/today/absent).

#### Scenario: Pieter Jansen's 3HV-B on Monday

<!-- @e2e exclude covered by AbsentTodayTest::testSheSeesWhoMissesHerLessonsAndWhy (phpunit) -->

- **GIVEN** Pieter Jansen teaches Nederlands in 3HV-B in the 1st hour; Daan Visser's mother reported him ill at 07:48 today, Lotte de Jong was reported last week for the dentist in the 2nd hour, and the register of his lesson marks Tim Bos absent without a report
- **WHEN** he opens Today
- **THEN** Afwezig in mijn lessen reads "Daan Visser · 3HV-B" with "Ziek · gemeld door een ouder om 07:48 uur" and "Tim Bos · 3HV-B" with "Afwezig zonder melding in het 1e uur", and not Lotte de Jong, whose report covers only the 2nd hour

### Requirement: A teacher's Today shows how much she has to mark and how many pupils are reported absent, as two tiles

Today's side column (board vaartveld/LqToday) MUST start with two tiles side by side: "To mark" ("Na te kijken") with the hand-ins of her own assignments she has not marked yet and under it how many of those came in today ("19 kwamen vandaag binnen", "vandaag niets binnengekomen" at zero), and "Reported absent" ("Afwezig gemeld") with the pupils absent in her lessons today and under it the pupils of her groups with a lesson of hers today ("van 102 leerlingen"). Each tile MUST read the same answer as the list under it (GET /api/today/review, GET /api/today/absent), which words the line under the number (arrivedLine, pupilsLine) so one and zero read right. They replace the four register counters Lessons today, Lessons this week, Assignments due and Unexcused today, which the board no longer draws.

#### Scenario: Pieter Jansen's two tiles
<!-- @e2e exclude partly covered by tests/unit-js/structureProfile.test.mjs 'the two side tiles read the endpoints of the lists under them, as LqToday draws them' (node unit test): the endpoints, value fields and captions are pinned, the numbers 31, 19, 3 and 102 come from the register and are not driven -->
- **GIVEN** Pieter Jansen has 31 hand-ins to mark, 19 of which came in today, and 3 of the 102 pupils with a lesson of his today are absent
- **WHEN** he opens Today
- **THEN** the side column starts with "Na te kijken 31 / 19 kwamen vandaag binnen" beside "Afwezig gemeld 3 / van 102 leerlingen", with Afwezig in mijn lessen under them

### Requirement: A mentor's Today lists what happens in her mentor group's lessons today

The Mentor view of Today (board vaartveld/LqRoleB, "Vandaag in H4b") MUST list, as "Today in my mentor group", the lessons of today of the groups whose mentor is the reader that she should know about, first lesson first: the lessons she teaches herself (she covers it, the group's subject teacher assignments name her for its course, or it has no course: the mentor hour), and every lesson that is cancelled, moved to another room (it carries the room it left, or its change reason is room-unavailable) or taught by a substitute other than her. The group's other lessons MUST be left out. Each row MUST show its lesson hour ("1e uur"), its title, a line and, for a change, a pill: a cancelled lesson its change reason (pill Vervalt); a moved lesson "<subject> in <room>" with "Niet in <old room>" (pill Ander lokaal); a lesson a substitute teaches its change reason (pill Invaller); her own lesson "<subject>, bij u" with what its register says once it has marks, the pupils present and then up to three pupils by given name ("26 aanwezig, Lucas afwezig", "25 aanwezig, Daan ziek, Yusuf 12 minuten te laat"; with more it counts them), else its room and the group's size. A mentor of several groups reads each title with its group. GET /api/today/mentor-group answers `{rows, groupName}`; a teacher who mentors no group gets no rows.

#### Scenario: Pieter Jansen's 3HV-B on Monday (mentor's Today lists what happens in her mentor group's)
<!-- @e2e exclude covered by GroupDayTodayTest::testTheMentorReadsHerOwnAndTheChangedLessonsInOrder and GroupDayTodayTest::testTheRegisterLineNamesUpToThreePupils (phpunit) -->
- **GIVEN** Pieter Jansen mentors 3HV-B and teaches its Nederlands in the 1st hour, whose register marks 26 pupils present and Lucas van Dijk absent; Economie in the 3rd hour moved from Lokaal 1.08 to Lokaal 0.21; the 6th hour is the mentor hour; Lichamelijke opvoeding in the 7th hour is cancelled because the teacher is absent; the other lessons are as planned
- **WHEN** he opens the Mentor view of Today
- **THEN** Vandaag in mijn mentorklas reads, in order, "1e uur · Nederlands, bij u · 26 aanwezig, Lucas afwezig", "3e uur · Economie in Lokaal 0.21 · Niet in Lokaal 1.08" with pill Ander lokaal, "6e uur · Mentoruur, bij u" and "7e uur · Lichamelijke opvoeding · De docent is afwezig." with pill Vervalt, and no row for the 2nd, 4th or 5th hour

### Requirement: A mentor's Today counts her mentor group in four tiles

The Mentor view of Today (board vaartveld/LqRoleB) MUST show, right under the first card, four tiles over the pupils of the groups whose mentor is the reader: "Present today" (Aanwezig vandaag), her pupils less those a register of today's lessons that are not cancelled marks away (any mark other than present, late or left early) or a parent reported for today, "of <pupils>"; "Pupils with a signal" (Leerlingen met een signaal), her pupils with an attendance flag that is open, being handled or reported; "Talks planned" (Gesprekken gepland), her pupils with a time chosen (booked, acknowledged or confirmed) in one of her conference slots that starts today or later, "of <pupils>"; and "Class average" (Gemiddelde van de klas), the mean of her pupils' current final grades to one decimal, left out when there is none. GET /api/today/counts?view=mentor answers them as the mentor role's tiles (`present-today`, `pupils-with-signal`, `talks-planned`, `class-average`); a teacher who mentors no group counts zero. Each tile opens the list it counts.

#### Scenario: Pieter Jansen's tiles on Monday
<!-- @e2e exclude covered by TodayTilesTest::testTheMentorCountsHerMentorGroupInFourTiles (phpunit) -->
- **GIVEN** Pieter Jansen mentors 3HV-B, 27 pupils; the 1st-hour register marks Lucas van Dijk absent; one pupil has an absence flag reported to the municipality; two parents booked a mentor talk next week; Fenna de Jong's eight current final grades average 6,72
- **WHEN** he opens the Mentor view of Today
- **THEN** the tiles read "Aanwezig vandaag 26 van 27", "Leerlingen met een signaal 1", "Gesprekken gepland 2 van 27" and "Gemiddelde van de klas 6,7"

### Requirement: A team leader's Today counts her pupils in four tiles

In secondary education (school kind `vo`) the head's Today (board vaartveld/LqRoleC, teamleider; the directeur and the teamleider read the head's rules) MUST show, right under the first card, four tiles over the pupils of every group the reader may open, in this order: "Present today" (Aanwezig vandaag), those pupils less the ones a register of today's lessons that are not cancelled marks away or a parent reported for today, "of <pupils> · <n> reported absent, <n> without notice" (reported: a parent reported her for today; without notice: a register marks her absent-unexcused and no parent reported her); "Without notice, this week" (Zonder melding, deze week), the lesson hours those pupils were marked absent-unexcused from Monday 00:00 up to now (a record counts its `lesuren`, else one), "lesson hours · last week <n>" for the week before; "Lessons cancelled today" (Lessen vervallen vandaag); and "Pupils with 3+ insufficient" (Leerlingen met 3+ onvoldoendes). GET /api/today/counts answers them as the head's tiles (`pupils-present-today`, `unexcused-hours-this-week`, `lessons-cancelled-today`, `insufficient-per-year`); a head of another school kind keeps the head's tiles. Each tile opens the list it counts.

#### Scenario: Jeroen Smit's tiles on Monday
<!-- @e2e exclude covered by TodayTilesTest::testTheHeadOfASecondarySchoolCountsTheTeamLeadersTiles and TodayCountFactsTest::testUnexcusedHoursCountsThisWeekAndLastWeek (phpunit) -->
- **GIVEN** Jeroen Smit is teamleider bovenbouw (group team-leads) of a vo school; in his groups three pupils are in school today, of whom a register marks Yusuf absent without notice and a parent reported Tim ill; Yusuf missed one lesson hour without notice this morning
- **WHEN** he opens Today
- **THEN** the tiles read "Aanwezig vandaag 1 · van 3 · 1 afgemeld, 1 zonder melding" and "Zonder melding, deze week 1 · lesuren · vorige week 0", followed by Lessen vervallen vandaag and Leerlingen met 3+ onvoldoendes

### Requirement: A head's Today holds only what a head acts on

Today MUST offer a reader whose Today role is the head (the directeur, the teamleider and an administrator: GET /api/today/counts answers `role: head`) the School today view (board vaartveld/LqRoleC), opened by default: the First today card across the full width, the head's tiles right under it and then the other dashboards. The Teacher view MUST NOT be offered to a head, because its lessons, marking and absences are a teacher's own and read empty for her; with no other view offered the page draws no view switch, as the board draws none. Every other reader MUST keep the Teacher view, opened by default, and MUST NOT be offered the School today view. A head who mentors a group is still offered the Mentor view.

#### Scenario: Jeroen Smit opens Today
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'a head gets the School today view, the first card with her tiles right under it, and no Teacher view' (node unit test, npm run test:js-unit) -->
- **GIVEN** Jeroen Smit is teamleider bovenbouw (group team-leads) of a vo school and mentors no group
- **WHEN** he opens Today
- **THEN** the page shows the First today card and right under it the four tiles Aanwezig vandaag, Zonder melding deze week, Lessen vervallen vandaag and Leerlingen met 3+ onvoldoendes, with no view switch and none of the Teacher view's lessons, marking or absences

#### Scenario: Pieter Jansen opens Today
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'Today offers the role choice Docent | Mentor as the board draws it' and 'a head gets the School today view, the first card with her tiles right under it, and no Teacher view' (the School view is offered only to the head role) (node unit test, npm run test:js-unit) -->
- **GIVEN** Pieter Jansen teaches Nederlands and mentors 3HV-B
- **WHEN** he opens Today
- **THEN** the Teacher view opens, the switch offers Teacher and Mentor, and School today is not offered

### Requirement: A head's Today lists the leave requests to decide

The School today view (board vaartveld/LqRoleC, "Verlofaanvragen") MUST list, as "Leave requests", the leave requests that wait for a decision (lifecycle `submitted`) that the reader may read, the one with the earliest decide-by date first (then the earliest first day), at most five. Each row MUST be titled with the pupil's name and group ("Lisa van Dijk · H4b"), MUST read the reason with the day asked ("Bruiloft in de familie op vrijdag 30 oktober") or, for more days, the first and the last day ("van donderdag 26 tot en met vrijdag 27 november"), and MUST carry "Assess request" (Beoordelen), which opens the request, where Allow, Refuse and Forward decide it. The card's header MUST carry a pill with the number of requests that wait, read from the answer ("2 nieuw", teal, as the board draws it), and no pill when none waits. The requests are read with the reader's own rights; the pupil's name and group, and nothing else of her profile, are read without them, because a teamleider decides leave but may not read a pupil's profile. GET /api/today/leave answers `{rows, waiting, pill}`, each row `{id, title, line, openPath}`; `pill` is the waiting count in the reader's language (plural forms, "%n new"), empty when none waits.

#### Scenario: Two requests wait for Jeroen Smit

<!-- @e2e exclude covered by LeaveToDecideTest::testTheBoardsTwoRequestsTheOneToDecideFirstOnTop (phpunit) -->
- **GIVEN** Lisa van Dijk (H4b) asked leave for a wedding in the family on Friday 30 October, to decide by 20 October, and Tim Bos (V4c) for a top-sport match day on Thursday 5 November, to decide by 15 October; an older request was allowed
- **WHEN** Jeroen Smit, teamleider, opens Today
- **THEN** Verlofaanvragen carries the pill "2 nieuw" and lists "Tim Bos · V4c · Wedstrijddag topsport op donderdag 5 november" above "Lisa van Dijk · H4b · Bruiloft in de familie op vrijdag 30 oktober", each with Beoordelen

### Requirement: A head's Today lists the lessons cancelled today per teacher

The School today view (board vaartveld/LqRoleC, "Lesuitval vandaag") MUST list, as "Lessons cancelled today", today's cancelled lessons (lifecycle `cancelled`) of every group the reader may open, read with her own rights, one row per teacher, the teacher with the most cancelled lesson hours first (then by name), at most five. A lesson's teacher is the group's subject teacher of the lesson's course, else the group's mentor. Each row MUST be titled with the teacher's name and, after a comma, what the cancelled lessons are ("Rachid El Idrissi, Lichamelijke opvoeding"), MUST read why ("Afwezig" for an absent teacher, else the reason the timetable gave) and for which groups ("Afwezig. Vervalt voor H4b, H5a en V4c."), and MUST end with the lesson hours ("4 lesuren"). The tile "Lessons cancelled today" MUST count the same lessons, in lesson hours. GET /api/today/dropped answers `{rows, hours, teachers}`, each row `{id, title, line, hours, count}`.

#### Scenario: Two teachers are absent on Monday
<!-- @e2e exclude covered by LessonsDroppedTodayTest::testOneRowPerTeacherMostHoursFirst and TodayCountFactsTest::testLessonsCancelledTodayCountsEachLessonOnce (phpunit) -->
- **GIVEN** Rachid El Idrissi (lichamelijke opvoeding) is absent and his lessons for H4b, H5a, V4c and V5a are cancelled, and Claire Dubois (Frans) is ill and her lessons for V4a, V5b and H5b are cancelled
- **WHEN** Jeroen Smit, teamleider, opens Today
- **THEN** the tile Lessen vervallen vandaag reads 7 lesuren and Lesuitval vandaag lists "Rachid El Idrissi, Lichamelijke opvoeding · Afwezig. Vervalt voor H4b, H5a, V4c en V5a. · 4 lesuren" above Claire Dubois's row with 3 lesuren


### Requirement: A head's Today shows absence and results per year

The School today view (board vaartveld/LqRoleC, "Afwezigheid en resultaten per leerjaar") MUST show, as "Absence and results per year", the first card of its left column, a table with one row per year of a programme over the groups the reader may open (the groups the head's tiles count), the lowest year first. A group belongs to its cohort's `programmeYear` and its programme; the row is labelled with the year and the programme's name ("4 havo"); a group without a year is left out. Its columns MUST be "Year group" (Leerjaar), "Present today" (Aanwezig vandaag, "76 van 82", counted as the tile Present today), "Without notice" (Zonder melding, the lesson hours marked absent-unexcused in the last four weeks, a record counting its `lesuren`, else one: "61 lesuren"), "Average" (Gemiddelde, the average of the pupils' current final grades with one decimal, "6,5") and "3 or more insufficient" (3 of meer onvoldoendes, the pupils with three or more final grades not passed, counted as the tile Pupils with 3+ insufficient: "12 leerlingen"). The card's note reads "Absence over four weeks". GET /api/today/per-year answers `{rows}`, each row `{id, year, pupilsLabel, pupils, present, unexcused, unexcusedHours, average, insufficient, insufficientCount}`, the cells formatted in the reader's language.

#### Scenario: The teamleider reads her years
<!-- @e2e exclude covered by YearOverviewTest::testOneRowPerYearOfAProgramme and YearOverviewTest::testOnlyAbsencesWithoutNoticeCount (phpunit) -->
- **GIVEN** 4 havo has 82 pupils of whom 76 are present today, 61 lesson hours without notice in the last four weeks, an average of 6,5 and 12 pupils with three or more insufficient final grades
- **WHEN** Jeroen Smit, teamleider, opens Today
- **THEN** Afwezigheid en resultaten per leerjaar has a row "4 havo · 76 van 82 · 61 lesuren · 6,5 · 12 leerlingen", above the row of 5 havo

### Requirement: A head's Today shows the mentor talks over the school

The School today view (board vaartveld/LqRoleC, "Mentorgesprekken 13 en 15 oktober") MUST show, as "Mentor talks", the last card of its right column, how far the mentor talks over the school are planned. Over the groups the reader may open (the groups the head's tiles count), a pupil counts when her group's cohort is invited by a current conference round (lifecycle not `draft`, `cancelled` or `completed`; the cohort in its `cohortIds`); she is planned when a slot of such a round from today on, not cancelled or declined, is chosen for her (`booked`, `acknowledged` or `confirmed`). The card MUST read the planned count with "of 342 talks planned" (nl "214 van 342 gesprekken gepland") and a bar of planned over invited. Under it, it MUST name the days of the talks of those rounds from today on, the days of one month sharing its name ("Op 13 en 15 oktober."), and, while one of the rounds is open for booking and somebody still has to choose, the last day a time can be chosen ("Kiezen kan tot en met vrijdag 9 oktober."). Without a current round for any of her groups the card shows "No mentor talks planned". GET /api/today/school-talks answers `{rows, planned, total, days, closing}`, `rows` one row `{id, count, line, planned, total}` or none.

#### Scenario: The teamleider sees how far the talks are planned

<!-- @e2e exclude covered by SchoolTalksTest::testCountsTheInvitedPupilsWithATime (phpunit) -->

- **GIVEN** a round open for booking until Friday 9 October invites the bovenbouw groups, 342 pupils, of whom 214 chose a time on 13 or 15 October
- **WHEN** Jeroen Smit, teamleider, opens Today
- **THEN** Mentorgesprekken reads "214 van 342 gesprekken gepland" over a bar filled to 63%, and "Op 13 en 15 oktober. Kiezen kan tot en met vrijdag 9 oktober."

### Requirement: A head's Today lists the pupils to report to the attendance officer

The School today view (board vaartveld/LqRoleC, "Te melden bij leerplicht") MUST list, as "To report to the attendance officer", the pupils whose absence the school must still report: an attendance flag of long relative absence (`langdurig-relatief-verzuim`) or of a pupil at home (`thuiszitter`), or a 16-hour flag (`signal-verzuim`) whose `metricValue` holds at least the statutory 16 lesson hours, while its lifecycle is `open` or `in-handling`. A flag under a school's own lower limit and a course's attendance requirement do not count. The flags MUST be read with the reader's own rights (the teamleider, group `team-leads`, reads attendance flags); the pupil's name and group, and nothing else of her profile, are read without them. One row per pupil (her flag with the most hours), the most lesson hours first, at most five. Each row MUST be titled with the pupil's name and group ("Kevin de Groot · H5b"), MUST name her mentor and where the contact with home stands, the day the school last wrote down a step on the flag ("Mentor Thomas Willems · laatste contact op 29 september") or "nog geen contact met thuis" when nobody did yet, and MUST end with the lesson hours ("19 lesuren"). The card's header link "All absence" (Alle afwezigheid) opens the attendance records. The First today card's head rule "over the attendance limit and not reported" MUST count the same pupils. GET /api/today/to-report answers `{rows, pupils}`, each row `{id, name, title, line, hours, count, openPath}`.

#### Scenario: Three pupils missed 16 lesson hours or more

<!-- @e2e exclude covered by AbsenceToReportTest::testTheBoardsThreePupilsMostHoursFirst (phpunit) -->

- **GIVEN** Kevin de Groot (H5b, 19 lesuren, his mentor spoke to his parents on 29 September), Sara Yildiz (H4c, 17 lesuren) and Milan Peeters (V6a, 16 lesuren, no step written down) each have an open 16-hour flag, and a pupil of 4 havo has an open flag of 11 lesuren under the school's own limit
- **WHEN** Jeroen Smit, teamleider, opens Today
- **THEN** Te melden bij leerplicht lists Kevin, Sara and Milan in that order, Kevin's row reading "Kevin de Groot · H5b", "Mentor Thomas Willems · laatste contact op 29 september" and "19 lesuren", Milan's reading "nog geen contact met thuis", and the First today card counts the same three pupils

### Requirement: A mentor's Today lists what parents and colleagues wrote about her class

The Mentor view of Today (board vaartveld/LqRoleB, "Van ouders en collega's") MUST title its messages card "From parents and colleagues" and list, besides the conversations with parents about the pupils of the groups whose mentor is the reader, what a colleague wrote in the dossier of one of those pupils in the last 14 days up to today: a dossier note by somebody other than the reader that is team-visible or names her on its care team. A colleague's row MUST be titled with the colleague's name and, after a comma, the subject they teach her class (the course of their subject teacher assignment), else their first qualification ("Sander Bos, Wiskunde A"); its line is the note. The rows MUST be ranked together, newest first, and the card MUST keep its limit of three. Every row is read with the reader's own rights; the Teacher view reads no dossier notes. GET /api/today/parent-messages?view=mentor answers the colleague rows in `threads` with `kind: colleague` (a conversation has `kind: parent`); they are never unread. Without portaliq the colleague rows still come back.

#### Scenario: Pieter Jansen's 3HV-B on Monday (mentor's Today lists what parents and colleagues wrote about)
<!-- @e2e exclude covered by ColleagueNotesTest::testATeamVisibleNoteBecomesARow and ParentMessagesTest::testTheNewestThreeByTheirLastMessage (phpunit) -->
- **GIVEN** Pieter Jansen mentors 3HV-B, and Sander Bos, who teaches 3HV-B Wiskunde A, wrote today in Joep Boekweitrode's dossier "Joep Boekweitrode komt morgen naar de steunles." (team-visible)
- **WHEN** Pieter opens the Mentor view of Today
- **THEN** Van ouders en collega's lists "Sander Bos, Wiskunde A · Joep Boekweitrode komt morgen naar de steunles." beside the parents' conversations, newest first

### Requirement: A mentor's Today lists the signals in her class, one row per pupil

The Mentor view of Today (board vaartveld/LqRoleB, "Signalen in mijn klas") MUST list, as "Signals in my class", one row per pupil of the groups whose mentor is the reader who has a signal, with its kind as a pill. A pupil's kind MUST be the first that applies of: Absence (Afwezigheid: an attendance flag on her that is open, in handling or reported; the line counts the lesson hours it was raised for, "4 lesuren afwezig zonder melding"), Grades (Cijfers: a current final grade below its pass mark, 5.5 when it names none; one subject reads "<subject> staat op <grade>", more read "Staat <n> vakken onvoldoende, gemiddeld <mean of her current final grades>"), Illness (Ziekte: an absence report with reason illness that covers today; the line counts the school days reported ill since 1 August, today included, "Vandaag ziek. 6 dagen ziek sinds de zomer") and Care (Zorg: a dossier note on her by somebody other than the reader of the last 14 days, "Nieuwe notitie van <name>, <first qualification>", else a support request that is sent and not yet decided, "Ondersteuningsvraag: <domain>"). The rows MUST be listed in that order of kinds. Each row MUST show the pupil's initials, full name, the line and the pill; every row is read with the reader's own rights. The Pupils with a signal tile MUST count the same rows. GET /api/today/mentor-signals answers `{rows, groupName}`; a teacher who mentors no group gets no rows.

#### Scenario: Pieter Jansen's 3HV-B on Monday (mentor's Today lists the signals in her class, one)
<!-- @e2e exclude covered by MentorSignalsTest::testOneSignalPerPupilInTheOrderOfKinds and MentorSignalsTest::testTheRowsReadAsTheBoard (phpunit) -->
- **GIVEN** Pieter Jansen mentors 3HV-B; Joep Boekweitrode has a reported attendance flag over 5 lesson hours; Fenna de Jong's current final grade for Wiskunde A is 5.2 and her other seven are sufficient; Daan Visser has no flag or failing grade, no report for today, a dossier note Pieter wrote himself and a support request in deliberation on "Gedrag en sociaal-emotionele ontwikkeling"
- **WHEN** he opens the Mentor view of Today
- **THEN** Signalen in mijn klas reads, in order, "Joep Boekweitrode · 5 lesuren afwezig zonder melding" (Afwezigheid), "Fenna de Jong · Wiskunde A staat op 5,2" (Cijfers) and "Daan Visser · Ondersteuningsvraag: Gedrag en sociaal-emotionele ontwikkeling" (Zorg), and Leerlingen met een signaal reads 3

#### Scenario: A pupil reported ill today
<!-- @e2e exclude covered by MentorSignalsTest::testTheRowsReadAsTheBoard (Daan's single Illness row, 'Ill today. 5 days ill since the summer') (phpunit) -->
- **GIVEN** a parent reported Daan Visser ill for today, and earlier this school year for a Thursday to the next Tuesday
- **WHEN** his mentor opens the Mentor view of Today
- **THEN** his row reads "Vandaag ziek. 5 dagen ziek sinds de zomer" with pill Ziekte, and no second row for his support request

### Requirement: A mentor's Today lists her mentor talks of next week per day

The Mentor view of Today (board vaartveld/LqRoleB, "Mentorgesprekken volgende week") MUST show, as "Mentor talks next week", the reader's own conference slots (`teacherId` is the reader) in the week after the current one, of the rounds in which she holds talks (`teacherIds`) for a group she mentors (`cohortIds`), leaving out draft, cancelled and completed rounds and cancelled or declined slots. The slots MUST be grouped per day, earliest first, each day titled by its weekday and date in the reader's language ("Dinsdag 13 oktober"). A day MUST list its first four times with who comes: a chosen time (booked, acknowledged or confirmed) the pupil's full name, followed by the name of the parent who booked it when a parent did ("Noor Bakker en Arjen Bakker"); a free time "Nog vrij". The rest of the day MUST be one line: the talks chosen in it and the start of its last time ("En 5 gesprekken tot 19:10 uur"), or, when none is chosen, its free times. Above the days the card MUST read the planned count of the Talks planned tile out of her pupils, and the room most of the week's talks are in ("16 van 27 gepland · Lokaal 1.12"). While one of those rounds is open for booking and a pupil of hers has no chosen time, the card MUST say how many have not and until when they can ("11 leerlingen kozen nog geen tijd. Kiezen kan tot en met maandag 12 oktober."). Every row is read with the reader's own rights. GET /api/today/mentor-talks answers `{groups, line, room, planned, total, open, pending, canRemind}`; a teacher who mentors no group gets no groups.

#### Scenario: Pieter Jansen's talks for 3HV-B

<!-- @e2e exclude covered by MentorTalksTest::testTheDaysListTheFirstFourTimesAndOneLineForTheRest and MentorTalksTest::testTheCardCountsThePlannedTalksAndThePupilsWithoutATime (phpunit) -->
- **GIVEN** Pieter Jansen mentors 3HV-B (27 pupils), it is Monday 5 October, and his round of mentor talks has times on Tuesday 13 October from 16:10 to 19:10 and Thursday 15 October from 18:30 to 21:30, every 20 minutes in Lokaal 1.12, of which 16 are booked and the round is open for booking until Monday 12 October
- **WHEN** he opens the Mentor view of Today
- **THEN** the card reads "16 van 27 gepland · Lokaal 1.12", a group "Dinsdag 13 oktober" with 16:10, 16:30, 16:50 and 17:10 and who comes or "Nog vrij", a line "En 5 gesprekken tot 19:10 uur", a group "Donderdag 15 oktober" likewise, and "11 leerlingen kozen nog geen tijd. Kiezen kan tot en met maandag 12 oktober."

#### Scenario: No talks next week

<!-- @e2e exclude covered by MentorTalksTest::testNoTalksNextWeekGivesNoDays (phpunit) -->
- **GIVEN** a mentor with no slot in the week after this one
- **WHEN** she opens the Mentor view of Today
- **THEN** the card reads "Volgende week geen mentorgesprekken"

### Requirement: A mentor reminds the pupils who chose no time yet

The card "Mentor talks next week" MUST carry the button "Send a reminder" (Herinnering sturen) while `canRemind` holds. POST /api/today/mentor-talks/reminders MUST write `reminder` `sent` and `remindedAt` on the open conference invitation of every pupil of the groups the caller mentors who has no chosen time, in her rounds that are open for booking, at most once a day per invitation (a later reminder first clears the mark, so the change fires again). The pupil's portal MUST tell her through the rule `conference.reminder` on her mentor talk messages ("Kies nog een tijd voor je mentorgesprek"). The answer is `{reminded, skipped, message}`; 404 when nobody waits or no round is open; nothing is taken from the request.

#### Scenario: Pieter reminds the 11 pupils without a time
<!-- @e2e exclude covered by MentorTalkRemindersTest::testThePupilsWithoutAChosenTime and MentorTalkRemindersTest::testAFirstReminderWritesTheMarkOnce (phpunit) -->
- **GIVEN** 11 pupils of 3HV-B have no time in the open round
- **WHEN** Pieter Jansen presses Herinnering sturen
- **THEN** their 11 open invitations read reminder sent, each pupil gets the notice in Mijn Zuiddrecht, and the answer reads "11 leerlingen kregen een herinnering om een tijd te kiezen."; pressed again the same day it reminds nobody
