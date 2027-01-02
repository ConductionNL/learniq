## ADDED Requirements

### Requirement: The contact hours report is a declared reports page
The system MUST provide a `ContactHoursReport` page (route `/reports/contact-hours`, title "Contact hours") declared in the manifest as a `type: "reports"` page over the endpoint `/apps/learniq/api/reports/contact-hours`, so it renders with the fleet's page header and actions. It MUST keep every function the page offers today: the required date window and the optional group filter, the owed, given and attended figures per group and per learner with shortfalls marked, and the CSV export. The same rights check as before MUST apply.

#### Scenario: The report is declared in the manifest
<!-- @e2e exclude covered by a node unit test on the manifest (npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `ContactHoursReport` entry is read
- **THEN** its type is `reports`, it names an endpoint source and table or stat widgets, and it is no longer a routed `type: "custom"` page

#### Scenario: The report keeps its functions and its rights check
- **GIVEN** a coordinator with the contact hours right opens `/reports/contact-hours`
- **WHEN** the page loads
- **THEN** the window, the group filter, the owed, given and attended figures and the CSV export are reachable from the page, and a user without the right is refused as before
