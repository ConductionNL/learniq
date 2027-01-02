## ADDED Requirements

### Requirement: The grade impact page is a declared detail page of GradeEntry

The `GradeImpactDetail` page (route `/grades/entries/:id/impact`) MUST be declared in the manifest as a `type: "detail"` page of the `grade-entry` schema, with no page component of its own. The entry's lifecycle MUST be the page's status pill and its fields MUST be widgets. The effective weight, the points contributed, the period average, the final grade and the what-if forecast MUST be one registered section mounted through `bodyWidgets`, reading with the reader's own rights as before. A record that does not exist or that the reader may not see MUST show the shared not-found state.

#### Scenario: The page is a detail page of GradeEntry
<!-- @e2e exclude covered by tests/unit-js/gradeImpactPage.test.mjs (node unit test, npm run test:js-unit: the entry's type, schema, status pill, facts widget and GradeImpact section, and that no custom page or view is left); the rendered page is covered by tests/e2e/grading-impact-page.spec.ts -->
- **GIVEN** the page `GradeImpactDetail` on `/grades/entries/:id/impact`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page of GradeEntry with the entry fields and lifecycle pill as widgets and the period average, final-grade delta and what-if forecast as one registered section, and `GradeImpactDetail` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page is still reachable
<!-- @e2e exclude covered by tests/e2e/grading-impact-page.spec.ts (the grade's value, weight, points, period average, final grade and the forecast in the section) and tests/e2e/grading-visibility-window-override.spec.ts (the scheduled notice), with the figures and reads in tests/unit-js/gradeImpactFigures.test.mjs and tests/unit-js/gradeImpactReads.test.mjs -->
- **GIVEN** any function `GradeImpactDetail` offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: A record the reader may not see
<!-- @e2e exclude the not-found state is the shared detail page's (CnDetailPage in @conduction/nextcloud-vue), reached through OpenRegister's own read; the page adds no code of its own for it -->
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
