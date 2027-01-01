## MODIFIED Requirements

### Requirement: The contact hours report is a manifest page

The page `ContactHoursReport` on `/reports/contact-hours` MUST be declared in the manifest as a page of a shared type,
with the date window, the stat and table widgets and the CSV export declared, and MUST NOT be a routed `type: "custom"`
page. Every function the page offers today (the window and optional group, the per-group owed, given and difference
tables with shortfalls marked, the per-learner hours attended, the CSV export) MUST stay reachable from it, behind the
same rights check.

#### Scenario: The page is manifest config

<!-- @e2e exclude to be covered by tests/unit-js/contactHoursReportPage.test.mjs, written with the conversion (node unit test over src/manifest.json and src/manifest.d) -->

- **GIVEN** the page `ContactHoursReport` on `/reports/contact-hours`
- **WHEN** it loads
- **THEN** the manifest declares it as a reports page with an endpoint source and table and stat widgets, and `ContactHoursReport` is no longer a routed `type: "custom"` page

#### Scenario: Every function is still reachable

<!-- @e2e exclude to be covered by tests/unit-js/contactHoursReportPage.test.mjs, written with the conversion -->

- **GIVEN** any function `ContactHoursReport` offers today
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check
