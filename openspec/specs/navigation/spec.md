# navigation Specification

## Purpose
Bring scholiq into ADR-044 compliance by introducing the ADR-037 modular fragment
pipeline (`src/manifest.d/` + `require.context` collection) and wiring manifest
assembly through the shared `buildManifest(base, fragments, menuLayout)` helper from
`@conduction/nextcloud-vue`, with navigation layout data in `src/menu-layout.json`.
Lifts configuration/admin leaves into the settings foldout via
`menu-layout.json#settingsSection`. The hard invariant: every pre-existing menu entry
remains reachable and every page stays routable.

## Requirements

### Requirement: REQ-AMP-001 — scholiq MUST introduce the ADR-037 modular fragment pipeline

Per ADR-037, scholiq MUST add a `src/manifest.d/` directory as the fragment
collection root and MUST update `src/main.js` to gather fragment files via
`require.context('./manifest.d', true, /\.json$/)` (or equivalent webpack import
pattern), producing a `fragments` array passed to `buildManifest`. The base manifest
(`src/manifest.json`) MUST remain the canonical source of observability, deepLinks, and
pages; fragment files extend the menu only. No fragment file may duplicate a key
present in the base manifest.

#### Scenario: Fragment pipeline collects manifest.d files

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'every fragment in manifest.d reaches the effective manifest' (node unit test, npm run test:js-unit) -->

- GIVEN `src/manifest.d/` exists and contains one or more `.json` fragment files
- WHEN the scholiq bundle is built
- THEN `require.context` (or equivalent) collects every fragment in `manifest.d/`
- AND the collected fragments are forwarded to `buildManifest` as the `fragments` argument
- AND the resulting effective manifest contains the merged menu from base + fragments

#### Scenario: Empty fragment directory is safe

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'an empty fragment list gives the base manifest menu unchanged' (node unit test, npm run test:js-unit) -->

- GIVEN `src/manifest.d/` exists but contains no fragment files
- WHEN the scholiq bundle is built
- THEN `buildManifest` is called with an empty `fragments` array
- AND the effective manifest is identical to the base manifest menu

### Requirement: REQ-AMP-002 — scholiq MUST build its effective manifest via the shared buildManifest helper

Per ADR-044, scholiq MUST NOT inline its own manifest assembly logic in `src/main.js`.
Instead it MUST call `buildManifest(base, fragments, menuLayout)` imported from
`@conduction/nextcloud-vue`, where `base` is the parsed `src/manifest.json`, `fragments`
is the array collected by the ADR-037 pipeline (REQ-AMP-001), and `menuLayout` is the
parsed `src/menu-layout.json`. The return value of `buildManifest` MUST be the manifest
object passed to the Vue root as the `manifest` prop and used by `routesFromManifest`.

#### Scenario: buildManifest is called at bootstrap

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'boot builds the manifest through one buildManifest call' (node unit test, npm run test:js-unit) -->

- GIVEN `src/main.js` imports `buildManifest` from `@conduction/nextcloud-vue`
- WHEN the app boots
- THEN `buildManifest(base, fragments, menuLayout)` is called exactly once
- AND the result is assigned to the manifest variable used by the Vue root and router
- AND no second manifest assembly path exists in the file

#### Scenario: menu-layout.json controls relocations

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'a relocation in menu-layout.json moves the entry, the base menu stays as declared' (node unit test, npm run test:js-unit) -->

- GIVEN `src/menu-layout.json` contains a `relocations` entry moving a menu item
- WHEN the app boots and calls `buildManifest`
- THEN the effective manifest reflects the relocation declared in `menu-layout.json`
- AND the base `src/manifest.json` `menu[]` array is not modified to express the relocation

### Requirement: REQ-AMP-003 — scholiq's configuration/admin leaves MUST be lifted into the settings foldout via menu-layout.json#settingsSection

Per ADR-044, leaves that belong to the settings foldout MUST be declared in
`menu-layout.json#settingsSection` rather than through ad-hoc `section: "settings"`
flags scattered across individual menu entries. scholiq MUST declare the following
leaf ids in `settingsSection`: `DataExchange`, `XapiStatementsMenu`, `AssistantMenu`,
and `FeaturesRoadmapMenu`. After this change, `section: "settings"` flags on
individual `menu[]` entries for these leaves MAY be removed in favour of the
`settingsSection` list; the foldout content MUST be equivalent.

#### Scenario: Settings foldout contains the declared leaves

@e2e tests/e2e/navigation-settings-foldout-sections.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSettingsFoldout.test.mjs 'every id in settingsSection is a settings-foldout item of the effective manifest' and 'an administrator is shown the lifted leaves in the foldout' (node unit test, npm run test:js-unit) -->

- GIVEN `menu-layout.json#settingsSection` lists `DataExchange`, `XapiStatementsMenu`, `AssistantMenu`, `FeaturesRoadmapMenu`
- WHEN the app renders the settings foldout
- THEN all four leaves appear in the foldout
- AND no other primary-nav entry appears in the foldout unless also declared in `settingsSection`

#### Scenario: Admin-gated leaf respects existing visibleIf in foldout

@e2e tests/e2e/navigation-settings-foldout-sections.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSettingsFoldout.test.mjs 'a teacher and a learner are shown none of the lifted leaves' and 'the retired AdminHealth entry is in no menu and has no page' (node unit test, npm run test:js-unit) -->

- GIVEN `AdminHealthMenu` carries `visibleIf: { "user.primaryRole": { "eq": "admin" } }`
- WHEN a non-admin user opens the settings foldout
- THEN `AdminHealthMenu` is not visible in the foldout
- AND all non-gated foldout leaves remain visible

### Requirement: REQ-AMP-004 — INVARIANT: every pre-existing menu entry MUST remain reachable and every page MUST stay routable after the pipeline refactor

The refactor MUST NOT drop, hide, or reroute any pre-existing menu entry or page route
(ADR-044 hard invariant). Every leaf that was reachable before the refactor (whether in
primary nav, footer, or settings foldout) MUST remain reachable after it. Every
`pages[]` entry and its route MUST survive unchanged in the effective manifest produced
by `buildManifest`, so that existing deep links, bookmarks, and e2e test routes continue
to resolve.

#### Scenario: All pre-existing routes resolve after refactor

@e2e tests/e2e/navigation-route-resolution.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSettingsFoldout.test.mjs 'the routes the restructure names resolve to one page each' (node unit test, npm run test:js-unit) -->

- GIVEN the effective manifest produced by `buildManifest` after the refactor
- WHEN the vue-router is initialised from `routesFromManifest(effectiveManifest)`
- THEN every route that existed before the refactor is present in the router
- AND navigating to `/courses`, `/enrolments`, `/attendance/records`, `/grades/entries`, `/learning-plans`, `/assessments`, `/credentials`, `/learner-profiles`, `/data-exchange/jobs`, `/xapi-statements`, `/structure/rollover`, and `/` all resolve to their respective page components

#### Scenario: Deep link to a page survives the pipeline refactor

@e2e tests/e2e/navigation-route-resolution.spec.ts
- GIVEN the refactor is deployed
- WHEN a user opens `/apps/scholiq/#/courses/some-uuid` directly by URL
- THEN the Course detail page renders for `some-uuid`
- AND no 404 or redirect-to-dashboard occurs

<!-- @e2e exclude covered by tests/unit-js/courseDeepLink.test.mjs 'a course deep link resolves to the Course detail page for its id' and 'a course deep link is not caught by the redirect to the dashboard' (node unit test, npm run test:js-unit) -->

### Requirement: REQ-LPC-003 — INVARIANT: every former child leaf's page route MUST remain routable and every leaf MUST be reachable as a card or direct deep link

The cards-collapse MUST NOT remove any `pages[]` entry, rename any route, or prevent
direct deep-link navigation to any former child leaf. All ten former child leaf pages
(`Courses`, `Curriculum`/`Programmes`, `LearningPlans`, `Assignments`, `Assessments`,
`Grades`/`GradeEntries`, `LearnerProfiles`, `Enrolments`, `Attendance`/`AttendanceRecords`,
`Credentials`) MUST remain declared in `pages[]` with their existing routes unchanged.
Each MUST be reachable both by clicking its card on the landing page and by navigating
directly to its route (deep link).

#### Scenario: All former Learning leaf routes remain routable after collapse
<!-- @e2e exclude covered by tests/unit-js/navigationLeafRoutes.test.mjs 'every former Learning leaf keeps its route' (node unit test, npm run test:js-unit); a leaf is routable while its page stays declared at its route, which the node test pins; the page itself is drawn by the library's CnPageRenderer -->

- GIVEN the cards-collapse refactor is deployed
- WHEN a user navigates directly to `/courses`, `/curriculum/programmes`, `/learning-plans`, `/assignments`, `/assessments`, or `/grades/entries`
- THEN the corresponding page renders without error
- AND no redirect to a landing page or dashboard occurs for a direct deep-link navigation

#### Scenario: All former People leaf routes remain routable after collapse
<!-- @e2e exclude covered by tests/unit-js/navigationLeafRoutes.test.mjs 'every former People leaf keeps its route' (node unit test, npm run test:js-unit); a leaf is routable while its page stays declared at its route, which the node test pins; the page itself is drawn by the library's CnPageRenderer -->

- GIVEN the cards-collapse refactor is deployed
- WHEN a user navigates directly to `/learner-profiles`, `/enrolments`, `/attendance/records`, or `/credentials`
- THEN the corresponding page renders without error
- AND no redirect to a landing page or dashboard occurs for a direct deep-link navigation

#### Scenario: Card on a landing page navigates to the leaf's existing route

@e2e tests/e2e/navigation-landing-cards.spec.ts
- GIVEN the user is on the LearningCards or PeopleCards landing page
- WHEN the user activates any card
- THEN the browser navigates to the same route the corresponding leaf used before the collapse
- AND the URL is unchanged compared to pre-collapse navigation to that leaf

### Requirement: App health is not an in-app navigation surface
The system MUST NOT expose an `App health` page or menu entry inside the Scholiq app. The `AdminHealthMenu` menu entry and the `AdminHealth` page (route `/admin/health`) MUST be removed from `src/manifest.json`, and the `ScholiqAdminHealth` component and its registry entry MUST be removed. Schema/data-health MUST be governed from OpenRegister's admin Data-health settings form instead; Scholiq MUST NOT duplicate it.

#### Scenario: No App-health menu entry renders
@e2e tests/e2e/nav-settings-foldout-entries.spec.ts
<!-- @e2e exclude Absence of a menu entry is read from the manifest, without a browser: tests/unit-js/navigationLeafRoutes.test.mjs 'no page, menu entry or registry entry is left for App health' walks the whole menu tree (the settings foldout included) for AdminHealthMenu, and tests/unit-js/navigationSettingsFoldout.test.mjs 'the retired AdminHealth entry is in no menu and has no page' does the same. The footer is not asserted. -->
- **GIVEN** an authenticated admin user opens the Scholiq app
- **WHEN** the left navigation renders
- **THEN** no `App health` menu entry is present in the navigation, in the settings foldout, or in the footer

#### Scenario: The App-health route no longer resolves in-app
<!-- @e2e exclude Negative-route/absence assertion — verified by tests/unit-js/navigationLeafRoutes.test.mjs 'no page, menu entry or registry entry is left for App health' (node unit test), the manifest unit test (no `AdminHealth` page id, no `/admin/health` route) and the registry unit test (no `ScholiqAdminHealth` entry), not a positive DOM behaviour. -->
- **GIVEN** the App-health removal is deployed
- **WHEN** the manifest `pages[]` and `menu[]` and `src/registry.js` are inspected
- **THEN** there is no `AdminHealth` page, no `AdminHealthMenu` menu entry, and no `ScholiqAdminHealth` registry entry or import

### Requirement: The app opens on Vandaag at the top of a role-grouped sidebar
The system MUST land each user on the role-aware dashboard (route `/`, component `ScholiqDashboards`) at app root. The sidebar MUST show it as its first item, "Vandaag", in an unlabelled top block with "Mijn leren" (and "Groepen" for the roles that teach groups). The remaining items MUST sit in labelled groups named after what the role works on: "Onderwijs", then "Leerlingen" for the roles that work with pupils. No `Insight` group, and no `Dashboard`, `Learning` or `People` parent, MUST appear in the sidebar. The labels above are the Dutch ones the board `learniq/LqDashboard` draws.

#### Scenario: A teacher sees the top block and two groups
@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'each role sees its own menu' (the instructor's main entries, in order: Dashboard, My learning and Groups first, then the Learning and Learners blocks, no Insight, Learning or People parent) and 'the simple menu is flat, in order, and under two captions' (exactly the two captions Learning and Learners; node unit test, npm run test:js-unit); the sidebar is drawn by the library's CnAppNav from that menu -->
- **GIVEN** an authenticated teacher opens the app
- **WHEN** the sidebar renders
- **THEN** its unlabelled top block reads "Vandaag", "Mijn leren", "Groepen"
- **AND** below it follow the group "Onderwijs" and the group "Leerlingen"
- **AND** no `Insight` group and no `Dashboard`, `Learning` or `People` parent is shown

#### Scenario: App root lands on Vandaag
@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the page at / is the Today dashboard for the teaching roles, in the simple structure only' (the Dashboard page sits at route / for every role and is the Today dashboard for the teaching roles; node unit test, npm run test:js-unit); the active sidebar item follows the route in the library's CnAppNav -->
- **GIVEN** an authenticated user
- **WHEN** they open the app root
- **THEN** the role-aware `ScholiqDashboards` page renders and the active sidebar item is "Vandaag"

### Requirement: Learning pages are flat items in the Onderwijs group
The "Onderwijs" group MUST list its items one level deep: no item in it MUST be a navigable parent or carry a disclosure control. For a teacher the group reads "Mijn rooster", "Lessen en opdrachten", "Cijfers"; for a learner it reads "Mijn rooster", "Cursuscatalogus", "Mijn leerdossier", "Inchecken", "Mijn werkgroepen", "Mijn evaluaties", "Keuzelessen", "Vakken kiezen". The former Learning leaves (`Courses`, `Curriculum`, `LearningPlans`, `Assignments`, `Assessments`, `Grades`) that no drawn item opens MUST stay routable and MUST be reachable as a card or link on the page of the item that covers them. The `LearningCards` tile-grid landing stays retired.

#### Scenario: The teacher's Onderwijs group has no sub-items
@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the simple menu is flat, in order, and under two captions' (no menu item has children) and 'each role sees its own menu' (the instructor's Learning block is My timetable, the lessons group and Grades; node unit test, npm run test:js-unit) -->
- **GIVEN** an authenticated teacher opens the app
- **WHEN** the sidebar renders
- **THEN** the group "Onderwijs" lists "Mijn rooster", "Lessen en opdrachten" and "Cijfers"
- **AND** none of them shows a disclosure control

#### Scenario: A former Learning leaf still opens
<!-- @e2e exclude covered by tests/unit-js/navigationLeafRoutes.test.mjs 'the courses, enrolments and credentials leaves stay deep-linkable' (node unit test, npm run test:js-unit); a leaf opens while its page stays declared at its route, and the page is drawn by the library's CnPageRenderer -->
- **GIVEN** the sidebar shows no item for `Courses`
- **WHEN** a user opens `/courses` directly
- **THEN** the courses page renders without error

### Requirement: Pupil pages are flat items in the Leerlingen group
The "Leerlingen" group MUST list its items one level deep, with no navigable parent and no disclosure control, and MUST only render for the roles the boards draw it for. For a teacher, coordinator or study adviser it reads "Leerlingen", "Aanwezigheid", "Voortgang", "Zorg en dossier"; for hr and administrators "Leerlingen", "Aanwezigheid", "Personen", "Compliance"; for a compliance officer "Compliance"; for a team lead "Voortgang", "Aanmeldverzoeken"; for a confidential counsellor or care coordinator "Vertrouwelijke notities", "Vertrouwelijke meldingen". The former People leaves (`LearnerProfilesMenu`, `Enrolments`, `Attendance`, `Credentials`) MUST stay routable; the ones no drawn item opens MUST be reachable as a card or link on the page of the item that covers them. The `PeopleCards` tile-grid landing stays retired.

#### Scenario: The teacher's Leerlingen group has no sub-items
@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the simple menu is flat, in order, and under two captions' (no menu item has children) and 'each role sees its own menu' (the instructor's Learners block is Learners, Attendance, Progress and Care; node unit test, npm run test:js-unit) -->
- **GIVEN** an authenticated teacher opens the app
- **WHEN** the sidebar renders
- **THEN** the group "Leerlingen" lists "Leerlingen", "Aanwezigheid", "Voortgang" and "Zorg en dossier"
- **AND** none of them shows a disclosure control

#### Scenario: A learner has no Leerlingen group

@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs 'learners and guardians get no Learners caption' (node unit test, npm run test:js-unit: a learner's simple menu holds the teaching caption and no Learners caption). Not asserted: the top block being the only other block -->
- **GIVEN** an authenticated learner opens the app
- **WHEN** the sidebar renders
- **THEN** it shows the top block and the group "Onderwijs" only

### Requirement: Features & roadmap lives in the settings foldout, under Over de app
The `FeaturesRoadmapMenu` entry MUST stay in `src/menu-layout.json#settingsSection`. The foldout MUST show it as "Functies en roadmap" under "Over de app", next to "Marktplaats". The footer of the sidebar MUST hold only "Hulp en uitleg".

#### Scenario: Features & roadmap renders in the foldout

@e2e tests/e2e/navigation-settings-foldout-sections.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs 'the foldout groups as the board draws it: roadmap and marketplace under About the app' (node unit test, npm run test:js-unit: the foldout lists Marketplace then Features & roadmap under "About the app" and the footer holds the settings opener and help). Not asserted: the Dutch labels as rendered -->
- **GIVEN** an authenticated user opens the Learniq app
- **WHEN** they open the settings foldout
- **THEN** "Functies en roadmap" appears under "Over de app", next to "Marktplaats"
- **AND** the footer of the sidebar shows only "Hulp en uitleg"

### Requirement: School-year rollover lives in the Settings foldout
The `Rollover` entry (route `RolloverWizard`, admin-gated) MUST be added to `src/menu-layout.json#settingsSection` so it renders inside the settings foldout rather than as a top-level item. The foldout MUST show it as "Jaarovergang" under "De app inrichten".

#### Scenario: Rollover renders in the settings foldout for an admin

@e2e tests/e2e/navigation-settings-foldout-sections.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSettingsFoldout.test.mjs 'the rollover entry is a foldout item the administrator is shown' (node unit test, npm run test:js-unit) -->
- **GIVEN** an authenticated admin user opens the Learniq app
- **WHEN** they open the settings foldout
- **THEN** "Jaarovergang" appears under "De app inrichten"
- **AND** it is not present as a top-level navigation item

### Requirement: INVARIANT — all retained routes and deep links remain reachable after the restructure
The restructure MUST NOT remove or rename any retained `pages[]` route, and MUST NOT leave any manifest `deepLinks` entry pointing at a removed route. All ten former Learning/People leaf pages MUST remain declared and directly deep-linkable, and the four `deepLinks` entries (`course`, `enrolment`, `learner-profile`, `credential`) MUST resolve. Only the `AdminHealth` route is removed by this change; no other route may 404 as a result.

#### Scenario: Former leaf routes remain directly deep-linkable
<!-- @e2e exclude covered by tests/unit-js/navigationLeafRoutes.test.mjs 'the courses, enrolments and credentials leaves stay deep-linkable' (node unit test, npm run test:js-unit); a leaf opens while its page stays declared at its route, and the page is drawn by the library's CnPageRenderer -->
- **GIVEN** the restructure is deployed
- **WHEN** a user navigates directly to `/courses`, `/enrolments`, `/credentials`, or any other retained leaf route
- **THEN** the corresponding page renders without error and without redirect to a landing page or dashboard

#### Scenario: Manifest deep links reference no removed route
<!-- @e2e exclude Static manifest assertion — the four deepLinks urlTemplates are checked by tests/validate-manifest.js / the manifest unit test against pages[]; not a runtime DOM behaviour. -->
- **GIVEN** the restructure is deployed
- **WHEN** the manifest `deepLinks` array is inspected
- **THEN** every `urlTemplate` targets a route that still exists in `pages[]`
- **AND** none targets the removed `AdminHealth` (`/admin/health`) route

### Requirement: The sidebar shows the items drawn for the signed-in role

The main sidebar SHALL show, for each primary role, exactly the items its board draws, in three blocks: an unlabelled top block, the group "Onderwijs" and, where drawn, the group "Leerlingen". Footer and settings-foldout items are governed separately and are not part of this list.

| Role | Top block | Onderwijs | Leerlingen |
|---|---|---|---|
| teacher, study adviser | Vandaag, Mijn leren, Groepen | Mijn rooster, Lessen en opdrachten, Cijfers | Leerlingen, Aanwezigheid, Voortgang, Zorg en dossier |
| coordinator | Vandaag, Mijn leren, Groepen | Mijn rooster, Roosters, Lessen en opdrachten | Leerlingen, Aanwezigheid, Voortgang, Zorg en dossier |
| learner | Vandaag, Mijn leren | Mijn rooster, Cursuscatalogus, Mijn leerdossier, Inchecken, Mijn werkgroepen, Mijn evaluaties, Keuzelessen, Vakken kiezen | none |
| guardian | Vandaag, Leren van <child> | Rooster van <child>, Leerdossier van <child>, Vakken kiezen, Gesprek boeken | none |
| compliance officer | Vandaag, Mijn leren | Mijn rooster, Roosters, Cursuscatalogus, Mijn leerdossier | Compliance |
| team lead, manager | Vandaag, Mijn leren | Mijn rooster, Roosters, Cursuscatalogus, Mijn leerdossier | Voortgang, Aanmeldverzoeken |
| hr, administration, admin | Vandaag, Mijn leren | Mijn rooster, Cursuscatalogus, Mijn leerdossier | Leerlingen, Aanwezigheid, Personen, Compliance |
| confidential counsellor, care coordinator | Vandaag, Mijn leren | Mijn rooster, Mijn leerdossier | Vertrouwelijke notities, Vertrouwelijke meldingen |

#### Scenario: A teacher's sidebar holds ten items in three blocks

@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'a teacher\'s sidebar holds ten items in three blocks, Onderwijs and Leerlingen without sub-items' and 'each role sees its own menu' (node unit tests, npm run test:js-unit; the first pins the ten entries under the Onderwijs and Leerlingen captions in the table's order, built with buildManifest) -->
- GIVEN the effective manifest computed by `buildManifest()` for a teacher
- WHEN the main sidebar items (not footer, not settings) are counted
- THEN there are exactly 10, in the blocks and order of the table's teacher row

#### Scenario: GroupInsight no longer exists

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'GroupInsight is absent from the effective menu of the default profile' (node unit test, npm run test:js-unit) -->

- GIVEN the effective manifest computed by `buildManifest()`
- WHEN the menu tree is searched for an id `GroupInsight`
- THEN it is absent

### Requirement: The Dashboard Entry Resolves by Role Instead of Three Separate Rows

The top-level nav SHALL present exactly one dashboard entry, "Vandaag", routed to the existing role-aware `Dashboard` page (route `/`, component `ScholiqDashboards`). The three previously-separate role-gated rows (`DashboardAdmin`/"Administration", `DashboardTeacher`/"Teaching", `DashboardStudent`/"My learning") SHALL NOT appear in the nav; their pages SHALL remain routable at their existing routes (`/dashboards/admin`, `/dashboards/teaching`, `/dashboards/my-learning`) for deep links and e2e targets.

#### Scenario: One Dashboard entry replaces three role rows

@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSidebarGrouping.test.mjs 'one Dashboard entry replaces the three role rows' (node unit test, npm run test:js-unit) -->

- GIVEN an admin, a teacher, and a learner, each viewing the top-level nav
- WHEN they look for a dashboard entry
- THEN each sees exactly one "Vandaag" item (not three, not zero), landing on the shared role-aware `ScholiqDashboards` component

#### Scenario: Retired dashboard leaves stay deep-linkable

@e2e tests/e2e/menu-personas.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSidebarGrouping.test.mjs 'the retired dashboard pages keep their routes' (node unit test, npm run test:js-unit) -->

- GIVEN a bookmark to `/dashboards/admin`
- WHEN it is opened directly (not via nav click-through)
- THEN the page renders normally — the route was never removed from `pages[]`, only its nav leaf

### Requirement: The sidebar has one level of grouping

The sidebar SHALL group items one level deep: a group label ("Onderwijs", "Leerlingen") with flat items under it. A former group that has its own `children[]` (for example `GroupEngagement`, `GroupAdmissions`) SHALL NOT render as a nested sub-group or as a list of its former children in the sidebar. Its pages SHALL stay routable and SHALL be reached from the page of the drawn item that covers them, for example "Voortgang" for the engagement and study-progress pages, or "Aanmeldverzoeken" for admissions.

#### Scenario: No sidebar item has children of its own

@e2e tests/e2e/navigation-sidebar-groups-per-role.spec.ts
<!-- @e2e exclude covered by tests/unit-js/navigationSidebarGrouping.test.mjs 'no sidebar item has children of its own' (node unit test, npm run test:js-unit) -->

- GIVEN the effective manifest after this change
- WHEN the items under "Onderwijs" and "Leerlingen" are inspected
- THEN none of them has a `children[]` array

#### Scenario: A former engagement page still opens

<!-- @e2e exclude covered by tests/unit-js/navigationFormerEngagementPage.test.mjs 'the simple sidebar draws no leaderboard item and removes the manifest one' and 'the leaderboard page stays declared once, at its own route' (node unit test, npm run test:js-unit); the route stays declared while the page is drawn by the library's page renderer -->

- GIVEN the sidebar shows no item for `Leaderboard`
- WHEN a user opens its route directly
- THEN the page renders without error

### Requirement: No Page or Route Is Dropped by the Six-Group Collapse

Per ADR-044 §5, this change SHALL NOT remove any `pages[]` entry or make any previously-routable route unreachable. Every one of the 277 pages present before this change SHALL still resolve after it, whether or not a menu leaf still points at it directly.

#### Scenario: Full page-id set is unchanged

- GIVEN the effective `pages[]` array before this change
- AND the effective `pages[]` array after this change
- WHEN the two sets of page ids are compared
- THEN they are identical — same 277 ids, same routes, same components
- @e2e exclude Build-time verification script — see test-plan.md

#### Scenario: Every pre-change deep link still resolves
@e2e tests/e2e/pages.spec.ts
<!-- @e2e tests/e2e/pages.spec.ts ("<page> (<path>) loads without fatal error", one test per route of the table) -->

- GIVEN the existing Gate-19 e2e route table (`tests/e2e/pages.spec.ts`)
- WHEN it is run unmodified against the post-change build
- THEN every route resolves with no 404 and no missing-component error

### Requirement: Manifest Content Lives in Boundary-Scoped Fragments, Not the Monolith

`src/manifest.json` MUST carry only `$schema`, `version`, `dependencies`, `observability`, `deepLinks`, and menu/page entries that do not belong to one of the fourteen named `src/manifest.d/*.json` fragment boundaries (`dashboard`, `learning`, `people`, `progress`, `compliance`, `my-learning`, `work-placement`, `guardian-meetings`, `admissions`, `pupil-record`, `assessment-board`, `progress-decisions`, `data-exchange`, `payments`). Every top-level `menu[]` entry that belongs to one of the fourteen boundaries, together with the full `pages[]` entries it (or its children) reference, MUST live in exactly one fragment file — a single node's `children[]` array MUST NOT be split across two fragment files, because `buildManifest`'s fragment merge order depends on `require.context`'s sorted filenames and a cross-file split of one node's children risks silently reordering the rendered menu.

#### Scenario: A target-group fragment owns a full top-level subtree

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'learning.json alone declares the children of GroupLearning' (node unit test, npm run test:js-unit) -->

- GIVEN the `learning.json` fragment
- WHEN it declares the `GroupLearning` menu entry
- THEN it MUST include `GroupLearning`'s complete `children[]` array (all leaf entries, in their original order) in that single file, and no other fragment or the base manifest MAY also declare a `children` array for `GroupLearning`

#### Scenario: A leaving-app module is isolated to one file

<!-- @e2e exclude covered by tests/unit-js/manifestFragmentPipeline.test.mjs 'leaving out data-exchange.json removes its group and pages and nothing else' (node unit test, npm run test:js-unit) -->

- GIVEN the `data-exchange.json` fragment holding the `GroupDataExchange` menu entry and its associated pages
- WHEN a future change deletes Scholiq's in-app data-exchange surface (per `openconnector-flow-migration`)
- THEN deleting `src/manifest.d/data-exchange.json` alone MUST remove the group's menu entry and all its pages from the effective manifest, with no residual edits required in `src/manifest.json`, `src/menu-layout.json`, or any other fragment

### Requirement: Splitting the Manifest Into Fragments Is a No-Behaviour-Change Refactor

The effective manifest produced by `buildManifest(base, fragments, menuLayout)` after the fourteen-fragment split MUST be deep-equal to the effective manifest produced by the same function before the split — same top-level menu ids in the same order, same `children[]` order at every level, same `pages[]` entries (id, route, type, component, config) with no additions, removals, or reorderings. This MUST be verified by an actual computed diff of the two merged manifests, not by manual inspection or "the app still renders."

#### Scenario: Pre/post split diff is empty

- GIVEN the effective manifest computed from the pre-split tree (monolithic `manifest.json` + the 2 legacy fragments)
- AND the effective manifest computed from the post-split tree (skeleton `manifest.json` + the 14 new fragments)
- WHEN the two are deep-equal-compared (menu tree structure and order, full pages array)
- THEN the diff MUST be empty
- @e2e exclude Build-time/CI verification script, not a browser-observable behaviour — see test-plan.md

#### Scenario: Live nav is visually unchanged

- GIVEN an admin user viewing the Scholiq nav before this change ships
- AND the same admin user viewing the Scholiq nav after this change ships
- WHEN comparing the rendered top-level groups, their order, and each group's children
- THEN the two views MUST be identical — no group, leaf, or route appears, disappears, or moves
- @e2e exclude One-off before/after comparison made when the menu was split into fragments: the pre-split tree it compares against no longer exists and the menu has been restructured since (role-grouped sidebar, simple structure), so no test can show it identical to that state. The split itself is pinned by the "Pre/post split diff is empty" check, and what the menu shows today per role is asserted by menu-personas.spec.ts and navigation-sidebar-groups-per-role.spec.ts

### Requirement: Every role that reads absence reports reaches them from the menu
The menu MUST offer the absence reports list (`ExcuseRequests`) exactly once to every primary role whose group `ExcuseRequest` grants read (`instructor`, `coordinator`, `administration-manager`, `compliance-officer`) and to `admin`, and to no other role. The entry MUST stay visible on every install that did not choose the `corporate` segment.

#### Scenario: A group teacher opens the absence reports from the menu

@e2e tests/e2e/navigation-absence-reports-entry.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/absenceReportsMenu.test.mjs 'every role that reads absence reports finds them in the menu, once' (node unit test, npm run test:js-unit: an instructor's menu holds the `ExcuseRequests` entry exactly once). Not asserted: the entry sitting under "Aanwezigheid" in the group "Leerlingen" -->

- **GIVEN** `po-leerkracht-09` is a group teacher in a primary school
- **WHEN** they open "Aanwezigheid" in the group "Leerlingen"
- **THEN** it lists "Afwezigheidsmeldingen", which opens `/attendance/excuses`

#### Scenario: A compliance officer finds the reports under Compliance

@e2e tests/e2e/navigation-absence-reports-entry.spec.ts
<!-- @e2e exclude covered in part by tests/unit-js/absenceReportsMenu.test.mjs 'every role that reads absence reports finds them in the menu, once' (node unit test, npm run test:js-unit: a compliance officer's only entry is `AbsenceReportsComplianceMenu`). Not asserted: the entry's place under "Compliance" in the rendered sidebar -->

- **GIVEN** a compliance officer, whose group "Leerlingen" holds only "Compliance"
- **WHEN** they open "Compliance"
- **THEN** it lists "Afwezigheidsmeldingen"

#### Scenario: Roles without read access get no entry

@e2e tests/e2e/navigation-absence-reports-entry.spec.ts
<!-- @e2e exclude covered by tests/unit-js/absenceReportsMenu.test.mjs 'roles the register does not let read a report get no entry' and 'every school segment shows the entry; an install that chose corporate does not' (node unit test, npm run test:js-unit) -->

- **GIVEN** a user whose primary role is `hr`, `team-lead`, `learner` or `guardian`, or a school that chose `corporate`
- **WHEN** they open the menu
- **THEN** no entry opens the absence reports

### Requirement: REQ-SSP-001 Two structures are built from one manifest

learniq MUST build a simple structure and a full structure from the same manifest and the same fragments. The full structure MUST be exactly what `buildManifest` makes from the manifest, the fragments and `src/menu-layout.json`. Neither structure may add or remove a page or a route.

#### Scenario: The full structure is unchanged

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the full profile is exactly the plain manifest build' (node unit test, npm run test:js-unit) -->

- **GIVEN** `menu_structure` is `full`
- **WHEN** the manifest is built
- **THEN** it MUST equal what `buildManifest` makes from the manifest, the fragments and `src/menu-layout.json`
- **AND** the menu MUST count 119 entries: 109 in the main list, 4 in the footer and 6 in settings (the test holds the current count and names each change that moved it)

#### Scenario: Every page keeps its route

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'both profiles hold the same pages, and an overlay only appends' (node unit test, npm run test:js-unit) -->

- **GIVEN** either structure
- **WHEN** the manifest is built
- **THEN** it MUST hold the same 350 pages, with the same ids, in the same order

### Requirement: REQ-SSP-002 The simple menu shows at most ten entries per role under three captions

In the simple structure the main menu MUST be flat and MUST sit under the captions Home, Teaching and Learners. Each primary role MUST see at most ten main entries. A Nextcloud administrator MUST see at most twelve. A user who is also the confidential counsellor or a line manager MAY see two more. A gate written in the simple profile MUST NOT show a role a page the full menu does not show that role.

#### Scenario: An administrator opens learniq on the simple structure
- **GIVEN** `menu_structure` is unset or `simple`
- **WHEN** a Nextcloud administrator opens learniq
- **THEN** the main menu MUST show, in this order: the caption Home with Dashboard, My learning and Groups; the caption Teaching with My timetable, Timetables, Lessons and assignments and Grades; the caption Learners with Learners, Attendance, Progress, Care and dossier and Compliance
- **AND** it MUST NOT show Courses, Assignments, Today's register or Enrolments as menu entries
- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs ('an administrator is not offered Courses, Assignments, the register of today or Enrolments as menu entries': the MUST NOT half). Not asserted, and not true of the build today: the listed menu order. An administrator gets the administration menu (Today, My learning, My timetable, Course catalogue, My learning record, then Learners, Attendance, People, Compliance and Sign-up requests), so the THEN list of this scenario needs a spec change

#### Scenario: A teacher sees the teacher's ten

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'each role sees its own menu' (node unit test, npm run test:js-unit; the teacher's main list is the ten entries in that order, built with buildManifest) -->
- **GIVEN** a user whose primary role is `instructor`
- **WHEN** the simple menu is built
- **THEN** it MUST show Dashboard, My learning, Groups, My timetable, Lessons and assignments, Grades, Learners, Attendance, Progress and Care and dossier, and nothing else in the main list

#### Scenario: A learner keeps their own entries

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e tests/e2e/menu-structure-setting-and-brand.spec.ts ("a learner keeps their own entries and gets no primary button": the ten entries in this order, without Pick electives on a corporate workspace) -->

- **GIVEN** a user whose primary role is `learner`
- **WHEN** the simple menu is built
- **THEN** it MUST show Dashboard, My learning, My timetable, Course catalogue, My learning record, Check in, My work groups, My evaluations, Optional lessons and Pick electives

#### Scenario: No role goes over the ceiling in any segment

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'no role gets more than ten main entries, an administrator twelve, a flag two more' (node unit test, npm run test:js-unit) -->

- **GIVEN** any primary role and any chosen segment, or none
- **WHEN** the simple menu is built
- **THEN** the role MUST see at most ten main entries, an administrator at most twelve

#### Scenario: The simple menu never widens a gate

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the simple menu never shows a role a page the full menu does not show it' (node unit test, npm run test:js-unit) -->

- **GIVEN** any primary role
- **WHEN** both menus are built
- **THEN** every page a simple menu entry opens for that role MUST be a page the full menu opens for that role, except Cohorts, which had no entry

### Requirement: REQ-SSP-003 What leaves the menu is linked or named

Every entry the full menu offers a role MUST, in the simple structure, be in the menu, in settings or in the footer for that role, or be linked from a page the simple menu opens for that role, or be named for that role in the list of unlinked entries the test holds. That list MUST be exact: it fails when an entry is unlinked and not named, and when an entry is named and linked.

#### Scenario: A list that left the menu is one link away

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'Attendance offers a link to the register of today, and the page it names still has a route' (node unit test, npm run test:js-unit; seen failing when the link left the simple layout. The page opening by its own address is the route in the same build) -->
- **GIVEN** the simple structure
- **WHEN** somebody opens Attendance
- **THEN** the page MUST offer a link to Today's register
- **AND** a page that left the menu MUST still open by its own address

#### Scenario: The set-up lists are in settings

@e2e tests/e2e/navigation-settings-foldout-sections.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the settings foldout of the simple menu holds what the full one holds, and the set-up lists' (node unit test, npm run test:js-unit; seen failing when RoomsMenu left the simple settings) -->
- **GIVEN** the simple structure
- **WHEN** the manifest is built
- **THEN** the settings section MUST hold what it holds in the full structure
- **AND** it MUST hold the templates, periods, rooms, screens, locations, schools, staff, fees, rounds and the import, export and exchange tools

#### Scenario: The links exist in the simple structure only

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the page at / is the Today dashboard for the teaching roles, in the simple structure only' and 'both profiles hold the same pages, and an overlay only appends' (node unit test, npm run test:js-unit) -->

- **GIVEN** the full structure
- **WHEN** the manifest is built
- **THEN** every page MUST equal the manifest's page

#### Scenario: An unlinked entry is named

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'nothing the full menu offers a role is lost without being named' (node unit test, npm run test:js-unit) -->

- **GIVEN** a role and an entry of the full menu that nothing in the simple structure links for that role
- **WHEN** the test runs
- **THEN** the entry MUST be in the list of unlinked entries for that role

### Requirement: REQ-SSP-004 The structure is an app setting and simple is the default

learniq MUST show the simple structure unless the app setting `menu_structure` holds the word `full`. The admin settings page MUST offer the choice between Simple and Full. The page controller MUST provide the setting as initial state, so the menu is right on the first render. Only an administrator may change it.

#### Scenario: An administrator brings the full menu back

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered in part by tests/Unit/Service/Settings/MenuStructureTest.php::testTheWordFullBringsTheFullStructureBack, ::testAStoredFullReachesThePage and ::testTheSettingsWriteStoresTheKey (phpunit: `full` reads back as the full structure, reaches the page and the settings write stores the key). Not asserted: the Full choice on the admin settings page -->
- **GIVEN** an administrator on the admin settings page
- **WHEN** they choose Full under Menu structure
- **THEN** `menu_structure` MUST be stored as `full`
- **AND** the next time somebody opens learniq the menu MUST be the full one

#### Scenario: A stored value that is not a structure

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/Settings/MenuStructureTest.php::testAnythingThatIsNotFullReadsAsSimple (phpunit) -->

- **GIVEN** `menu_structure` holds `ful`
- **WHEN** somebody opens learniq
- **THEN** the menu MUST be the simple one

#### Scenario: A save the server did not keep is not reported as saved

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
- **GIVEN** the settings write answers success without the stored word
- **WHEN** the admin page saves a structure
- **THEN** it MUST report that the menu was not saved
- @e2e exclude covered in part by tests/unit-js/structureProfile.test.mjs ('the admin section reads the stored structure and refuses a save that stored nothing': a write that answers success without the stored word makes saveMenuStructure reject). Not asserted: the message the admin page shows when it rejects

#### Scenario: The start page survives a setting it cannot read

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/Settings/MenuStructureTest.php::testAFailingContainerFallsBackToTheSimpleStructure (phpunit) -->
- **GIVEN** the setting cannot be resolved
- **WHEN** somebody opens learniq
- **THEN** the page MUST render with the simple structure

### Requirement: REQ-SSP-005 A profile may change a page and never add or remove one

A structure profile MAY overlay a page by id. An overlay that names a page the manifest does not have MUST be skipped and reported. In this change an overlay MUST only append header links to a list page or cards to the Reports page, and each link MUST name an existing page whose address needs no parameter.

#### Scenario: An overlay only appends

<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'both profiles hold the same pages, and an overlay only appends' (node unit test, npm run test:js-unit) -->

- **GIVEN** the simple structure
- **WHEN** a page with an overlay is built
- **THEN** every item the page had MUST still be there, unchanged and in the same place

### Requirement: REQ-SSP-006 The simple navigation carries the brand of the instance and one primary action

In the simple structure the navigation MUST open with a brand block (the instance's logo, the app name and the instance's name as caption) and, for the roles the Today dashboard is for, a primary button that opens the register of today. The instance's name MUST come from the theming capabilities at boot, and the logo MUST be the active set's emblem (thematiq's `nldesign.logos.emblem`) or, without one, the theming logo; the app MUST NOT name a school. A value the instance does not answer MUST stay empty. A reader the button's gate does not pass for, or whose gate nothing can judge, MUST NOT get the button. The full structure MUST keep the navigation without them.

#### Scenario: The brand block names the instance

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the simple navigation opens with the brand block, named after the instance' (node unit test, npm run test:js-unit) -->

- **GIVEN** the simple structure on an instance whose theming capabilities name it
- **WHEN** the manifest is built
- **THEN** `nav.brand` MUST carry the app name, the instance's name as caption and its logo

#### Scenario: The button follows the role

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the primary button opens the register of today, for the Today roles only' (node unit test, npm run test:js-unit) -->

- **GIVEN** the simple structure
- **WHEN** the manifest is built for a teacher
- **THEN** `nav.primaryAction` MUST open the Today's register page
- **WHEN** the manifest is built for a learner, or without an evaluator for the gate
- **THEN** there MUST be no `nav.primaryAction`

#### Scenario: The instance has no theming answer

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'a theming value the instance does not answer stays empty, never a guess' (node unit test, npm run test:js-unit) -->

- **GIVEN** the simple structure on an instance without theming capabilities
- **WHEN** the manifest is built
- **THEN** the caption and the logo MUST be empty strings, not a guess

#### Scenario: The brand block shows the emblem, not the wordmark

@e2e tests/e2e/menu-structure-setting-and-brand.spec.ts
<!-- @e2e exclude covered by tests/unit-js/structureProfile.test.mjs 'the brand block shows the emblem, not the whole wordmark, when the set ships one' and 'the brand block falls back to the theming logo without an emblem, and is empty without either' (node unit test, npm run test:js-unit) -->

- **GIVEN** the simple structure on an instance whose thematiq set ships an emblem
- **WHEN** the manifest is built
- **THEN** `nav.brand.logo` MUST be that emblem
- **WHEN** the set ships no emblem
- **THEN** `nav.brand.logo` MUST be the theming logo

### Requirement: The admin page is one tabbed page

Learniq's admin page (`/settings/admin/learniq`) MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip whose first tab is General (`general`), holding the version card and the app settings. Menu (`menu`) MUST hold the menu structure, and Action authorization (`action-rights`) MUST be the strip's last tab. The open tab MUST be kept in the address fragment (`#<id>`), and only the open tab's panel MUST be mounted. An address in the old form (`?tab=<id>`, or `#section-<id>` without a tab) MUST be rewritten to `#<id>` without a new history entry, so the link still opens its tab.

#### Scenario: The page opens on General

- **GIVEN** an administrator
- **WHEN** they open the admin page without a fragment
- **THEN** the General tab MUST be selected and the version card MUST show above the app settings
- **AND** the strip's last tab MUST read Action authorization
- @e2e exclude covered in part by tests/unit-js/adminSettingsTabs.test.mjs ('the strip opens on General and ends on Action rights, as LqSettings and LqAdminPermissions draw': General is the first tab and Action rights the last; 'every tab after General has its panel slot, and General holds the app settings'). Not asserted: that the version card renders above the app settings, and the tab's label text as drawn

#### Scenario: A link opens its tab and a reload keeps it

- **GIVEN** an administrator
- **WHEN** they open `/settings/admin/learniq#menu`
- **THEN** the Menu tab MUST be selected and the menu structure section MUST show
- **AND** after a reload the Menu tab MUST still be selected
- **AND** opening General MUST put `#general` in the address and unmount the Menu panel
- @e2e exclude covered in part by tests/unit-js/adminSettingsTabs.test.mjs ('the shell keeps the tab in the fragment, mounts only the open tab and draws the underline strip': the shell is wired to keep the tab in the fragment and to mount only the open tab; 'created() opens the tab an old link names before the stores load'). Not asserted: a rendered reload that keeps the Menu tab, and the address changing to #general in a browser

#### Scenario: An old link still opens its tab

<!-- @e2e exclude covered by tests/unit-js/adminSettingsTabs.test.mjs 'an old ?tab= or #section- link names its tab; a fragment tab or an unknown id leaves the address', 'the old address is rewritten to #<id> in place, keeping other parameters' and 'created() opens the tab an old link names before the stores load' (node unit test, npm run test:js-unit) -->

- **GIVEN** an administrator with a link `/settings/admin/learniq?tab=lti#section-lti`
- **WHEN** they open it
- **THEN** the address MUST read `/settings/admin/learniq#lti` and the LTI tools tab MUST be selected
<!-- @e2e exclude Covered by node tests in tests/unit-js/adminSettingsTabs.test.mjs: 'the old address is rewritten to #<id> in place, keeping other parameters' (?tab=lti#section-lti becomes #lti) and 'created() opens the tab an old link names before the stores load'. Not asserted: the browser address bar. -->
