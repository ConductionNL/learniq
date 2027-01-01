## ADDED Requirements

### Requirement: Learner home is a declared dashboard page
The system MUST provide a `LearnerHome` page (route `/learner`, title "My learning") declared in the manifest as a `type: "dashboard"` page, so it renders as one `CnDashboardPage` with no page component of its own. It MUST show the learner's mandatory training and their programme progress as two registered widgets side by side, and MUST draw no Actions menu on the page header or the cards.

#### Scenario: The learner home shows both cards
- **GIVEN** a learner opens `/learner`
- **WHEN** the `LearnerHome` page renders
- **THEN** the cards "My mandatory training" and "My programmes" are shown side by side

#### Scenario: The page has no component of its own
<!-- @e2e exclude covered by tests/unit-js/learnerHomePage.test.mjs (node unit test, npm run test:js-unit) -->
- **GIVEN** the app's manifest
- **WHEN** the `LearnerHome` entry is read
- **THEN** its type is `dashboard`, it names no component, and `LearniqLearnerHome` is not in the registry
