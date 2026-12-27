# first-time-setup Specification

## Purpose
The setup wizard takes an administrator from a fresh install to a working learniq. Each example data card loads its own set, and the setup status reports the same steps the manifest declares, so the wizard and the server agree on what is done.

## Requirements

### Requirement: Each example data card loads itself

The `example-set` setup step MUST be a cards choice step with `loadAction: load-example-set`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-example-set`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/Unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused

<!-- @e2e exclude covered by SetupControllerTest::testAnUnknownPostedSetIsRefusedAndNothingLoads, SetupControllerTest::testAnUnknownPostedSetIsNamedInTheRefusal (phpunit) -->

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-example-set`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-example-set` is called without a body
- THEN the stored dataset is loaded
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A failed load leaves the step open

<!-- @e2e exclude covered by SetupControllerTest::testAFailedCardLoadStoresNothing, SetupControllerTest::testAFailedImportNamesItsReason (phpunit) -->

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

<!-- @e2e exclude covered by SetupControllerTest::testStatusReportsEveryManifestStepId (phpunit) -->

- GIVEN the Learniq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

### Requirement: The page carries the reader's stored preferences

For a signed-in user, learniq's page SHALL carry every preference that user stored for learniq as the initial state `user_preferences`, shaped `{values: {<stored key>: <value>}}`, each key as `GET /api/preferences/{key}` stores it without `pref_`, with `values` always a JSON object. A key never set MUST be absent. When the boot reads cannot be resolved, nothing MUST be carried, so the shell asks the preferences endpoint as before.

#### Scenario: Stored preferences travel with the page

<!-- @e2e exclude covered by PageBootReadsTest::testUserPreferencesCarryEveryStoredPreference (phpunit: every stored pref_ value travels under its stored key, an empty one is left out, nothing stored is an empty object); the second half, nextcloud-vue answering those reads without GET /api/preferences/{key}, is the library's behaviour and is not tested here -->

- **GIVEN** a signed-in user with a stored saved-view menu and list columns
- **WHEN** the learniq page renders
- **THEN** `user_preferences.values` holds both under their stored keys
- **AND** nextcloud-vue answers those reads without `GET /api/preferences/{key}`
