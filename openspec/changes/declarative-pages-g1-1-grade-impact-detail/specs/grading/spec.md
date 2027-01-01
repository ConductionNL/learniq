# grading Specification (delta)

## ADDED Requirements

### Requirement: The grade impact page is manifest config

The page `GradeImpactDetail` on `/grades/entries/:id/impact` SHALL be a manifest entry of type `dashboard` with no grid widgets, and SHALL no longer be a routed `type: "custom"` page. Its body SHALL be the one section `GradeImpactDetail`, which reads the route `:id` and keeps the grade, its lifecycle pill, the period average, the final-grade impact and the what-if forecast, and SHALL draw no page header of its own.

#### Scenario: A teacher opens the impact of a grade

- GIVEN a published grade entry
- WHEN a teacher opens `/grades/entries/<id>/impact`
- THEN the page shows the shared header and the body shows the grade, the period average, the final grade and the what-if forecast

@e2e exclude covered by gradeImpactPageManifest.test.mjs (the manifest entry and the section registration) in node; the rendered page stays covered by wcag-audit.spec.ts.

#### Scenario: The same rights check

- GIVEN a user the register refuses the entry to
- WHEN the section reads it
- THEN the register answers the same refusal as before and the section shows its error state
