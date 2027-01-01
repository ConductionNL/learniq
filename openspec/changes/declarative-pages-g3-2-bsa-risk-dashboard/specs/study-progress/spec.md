## MODIFIED Requirements

### Requirement: Frontend is declarative with one named custom view for the risk dashboard

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `BsaTrajectory`, `BsaProgressFlag`, `BsaWarning`, and `BsaDecision`. The BSA risk dashboard MUST be a manifest index page over `BsaProgressFlag`, listing at-risk learners against their trajectory's norm and interim-check window (story `bsa-risico-dashboard`, 10071), and MUST NOT be a custom Vue component. No PHP CRUD controllers.

#### Scenario: Coordinator sees at-risk learners on the risk dashboard

@e2e tests/e2e/spec-coverage/study-progress.spec.ts

- **GIVEN** the page `BsaRiskDashboard` on `/study-progress/risk-dashboard`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page over `bsa-progress-flag` opened on `lifecycle: open`, and `BsaRiskDashboard` is no longer a routed `type: "custom"` page
- **AND** each listed flag offers Draft warning, which opens the `BsaWarning` form with the flag's learner, programme, academic year and id in the address
