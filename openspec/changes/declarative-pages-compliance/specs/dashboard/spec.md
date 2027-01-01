## ADDED Requirements

### Requirement: Compliance overview is a declared dashboard page
The system MUST provide a `Compliance` page (route `/compliance`, title "Compliance overview") declared in the manifest as a `type: "dashboard"` page, so it renders as one `CnDashboardPage` with no page component of its own. It MUST show the counts of regulations, signed attestations and external training, the compliance per department, the coverage per rule and the enrolments that are no longer in scope, MUST offer a button that opens LaunchPad in a new tab, and MUST draw no Actions menu on the page header or the cards.

#### Scenario: The overview shows its cards
- **GIVEN** a compliance officer opens `/compliance`
- **WHEN** the `Compliance` page renders
- **THEN** the three counts, "Compliance per department", "Coverage per rule", "No longer in scope" and the "View in LaunchPad" button are shown

#### Scenario: The page has no component of its own
<!-- @e2e exclude covered by tests/unit-js/compliancePage.test.mjs (node unit test, npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `Compliance` entry is read
- **THEN** its type is `dashboard`, it names no component, and `LearniqCompliance` is not in the registry
