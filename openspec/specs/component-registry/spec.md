# component-registry Specification

## Purpose
Every custom page in learniq's manifest renders a real component. `src/registry.js` registers each
component a `type: "custom"` page names, in `src/manifest.json` or any `src/manifest.d/*.json` fragment,
because the page renderer looks nowhere else and an unregistered name leaves the page body empty. A
regression test fails as soon as a custom page names a component the registry does not hold.

## Requirements

### Requirement: Every `type: "custom"` manifest page's component MUST be registered

`src/registry.js` SHALL export a `kind: "page"` entry, keyed by the exact
`component` string, for every page declared with `"type": "custom"` across
`src/manifest.json` and every fragment under `src/manifest.d/*.json`.
`CnPageRenderer.resolveCustomComponent()` resolves a custom page's component only
against the app-supplied `registry` prop (with a deprecated `customComponents`
fallback); it has no path back to a shared library's own export catalogue. A
`component` string with no matching registry key renders an empty page body and
logs `[CnPageRenderer] Custom component "${name}" not found in registry`.

#### Scenario: A manifest page names a library component

<!-- @e2e exclude covered by tests/unit-js/registryComponentCoverage.test.mjs 'every type:"custom" page names a component registered as kind:"page"' (node unit test, npm run test:js-unit) -->

- **GIVEN** a `type: "custom"` page in `src/manifest.json` or a `src/manifest.d/*.json` fragment names a `component`
- **WHEN** `src/registry.js` is read and its `kind: "page"` keys are listed
- **THEN** the `component` string is one of those keys

#### Scenario: The eight shared components no page names are not registered

<!-- @e2e exclude covered by tests/unit-js/registryComponentCoverage.test.mjs 'no registry key shadows a library component or widget that no manifest names' (node unit test, npm run test:js-unit) -->

- **GIVEN** the pages that once named `CnDataMatrix`, `CnWizardDialog`, `CnRichSubmitDialog`, `CnExportWizard`, `CnSignatureCapture`, `CnTimelineView`, `CnStructuredDocReview` and `CnRelationshipGraph` now mount thin learniq views
- **WHEN** the manifest and `src/registry.js` are read
- **THEN** no custom page names any of the eight and none of them is a registry key, so a page naming one again fails the test until it is registered

### Requirement: A regression test MUST fail when a custom page names an unregistered component

A test SHALL exist that reads every manifest page with `"type": "custom"`, collects
its `component` string, and asserts that string is a key in `src/registry.js`'s
exported map — so that adding a new custom page (or renaming/removing a registry
entry) without wiring the corresponding registry entry fails the test rather than
shipping an empty page.

#### Scenario: A hypothetical unregistered custom component fails the test

<!-- @e2e exclude covered by tests/unit-js/registryComponentCoverage.test.mjs 'a fixture registry missing one component is caught by the same check used above' (node unit test, npm run test:js-unit) -->

- **GIVEN** a manifest page declares `"type": "custom"` with a `component` string
  that has no matching key in `src/registry.js`'s exported map
- **WHEN** the registry-coverage test runs
- **THEN** the test fails and names the offending page id and component string

#### Scenario: The real manifest passes after the fix

<!-- @e2e exclude covered by tests/unit-js/registryComponentCoverage.test.mjs 'every type:"custom" page names a component registered as kind:"page"' (node unit test, npm run test:js-unit) -->

- **GIVEN** the eight components from REQ-001 are registered
- **WHEN** the registry-coverage test runs against the real
  `src/manifest.json` and `src/manifest.d/*.json`
- **THEN** the test passes with zero missing components
