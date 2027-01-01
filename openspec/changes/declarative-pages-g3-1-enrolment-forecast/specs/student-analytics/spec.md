# student-analytics Specification (delta)

## ADDED Requirements

### Requirement: The enrolment forecast page is manifest config

The page `EnrolmentForecast` on `/reports/enrolment-forecast` SHALL be a manifest entry of type `dashboard` with no grid widgets, and SHALL no longer be a routed `type: "custom"` page. Its body SHALL be the one section `EnrolmentForecastView`, which keeps the scenario picker, Copy scenario, the rates and intake matrices, the compute action and the forecast tables, and SHALL draw no page header of its own.

#### Scenario: A planner opens the page

- GIVEN a saved forecast scenario
- WHEN a planner opens `/reports/enrolment-forecast`
- THEN the page shows the shared header and the body shows the scenario picker, the matrices and the computed forecast

@e2e exclude covered by enrolmentForecastPageManifest.test.mjs (the manifest entry and the section registration) in node; timetabling-enrolment-forecast.spec.ts stays the Playwright scenario for the rendered page.

#### Scenario: The same rights check

- GIVEN a user the compute endpoint refuses
- WHEN the planner chooses Compute
- THEN the endpoint answers the same refusal as before

@e2e exclude the endpoint and its rights check are unchanged and covered by EnrolmentForecastControllerTest in phpunit.
