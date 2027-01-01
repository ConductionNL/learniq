## MODIFIED Requirements

### Requirement: Skills gap view compares required competencies by programme and by role against attained ones

The skills gap view MUST be a declared `type: "dashboard"` page (`SkillsGapDashboard`, route `/competencies/skills-gap`) over `GET /api/skills-gap`, with no page component of its own. The endpoint MUST compare the competencies required by the learner's programme(s) and by the learner's roles against the learner's `CompetencyAttainment` rows, and list each required competency without a non-null proficiency level as a gap. With `?cohortId=` it MUST instead list, per competency the cohort's programme requires, how many of the cohort's learners are below the target level. Another learner MUST be readable only where the property-level rights on `CompetencyAttainment` and `LearnerProfile` allow it.

#### Scenario: The page is declared and loads the comparison

<!-- @e2e exclude covered by tests/Unit/Service/SkillsGapServiceTest.php (composer test:unit) and the manifest assertion in tests/unit-js/skillsGapPageDeclared.test.mjs (npm run test:js-unit) -->

- **GIVEN** the page `SkillsGapDashboard` on `/competencies/skills-gap`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard page over the skills gap endpoint with table and gauge widgets
- **AND** `SkillsGapDashboard` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page stays reachable

<!-- @e2e exclude covered by tests/Unit/Service/SkillsGapServiceTest.php (composer test:unit) -->

- **GIVEN** any function the old page offered: programme gaps, role gaps, attained list, the `?learnerId=` deep link and the `?cohortId=` cohort view
- **WHEN** the declared page is live
- **THEN** each is still answered by the endpoint and shown by a widget of the page, under the same rights check
