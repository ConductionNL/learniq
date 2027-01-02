## ADDED Requirements

### Requirement: The enrolment forecast is manifest configuration

The page `EnrolmentForecast` on `/reports/enrolment-forecast` SHALL be declared in the manifest as a reports page of shared page types, with the scenario list and the compute action, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The enrolment forecast is a declared page
- **GIVEN** the page `EnrolmentForecast` on `/reports/enrolment-forecast`
- **WHEN** it loads
- **THEN** the manifest declares it as a reports page with the scenario list and the compute action, and `EnrolmentForecastView` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the enrolment forecast stays reachable
- **GIVEN** any function the old page offered (pick a scenario, copy it, edit the rates and the intake, save, compute, read the forecast per programme year and subject, export CSV)
- **WHEN** the new page is live
- **THEN** it is reachable from the page, behind the same rights check (`report.enrolment-forecast` on compute)
