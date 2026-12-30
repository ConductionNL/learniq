---
status: done
---

# ai-surface Specification

## Purpose
Consolidates Scholiq's AI surfaces into a single interactive "Assistant" navigation entry that opens the LLM chat companion, removing the duplicate standalone "AI features" menu entry. The EU AI Act AI features register and its detail pages remain routable via deep links and are reachable through a "Manage AI features" affordance on the Settings page, keeping the governance register discoverable.

## Requirements

### Requirement: REQ-SAI-005 — The system SHALL NOT present an inherited Assistant AI-chat surface
The system SHALL NOT present the inherited generic "Assistant" AI-chat surface. Specifically: `src/manifest.json.menu[]` SHALL contain no entry with `id: "AssistantMenu"`; `src/manifest.json.pages[]` SHALL contain no page with `id: "Assistant"` (`route: "/assistant"`, `type: "chat"`); `src/menu-layout.json#settingsSection` SHALL NOT list `AssistantMenu`; and consequently the nc-vue `CnAppRoot` floating "Open AI chat" FAB — which renders only while a `type: "chat"` page is declared — SHALL NOT be rendered. This removal does not touch the EU AI Act `AiFeature` governance register.

#### Scenario: Assistant menu entry is absent
<!-- @e2e exclude covered in part by tests/unit-js/assistantSurfaceAbsent.test.mjs (node test: no menu entry has the id AssistantMenu); that the shell draws nothing in a browser is not asserted -->
- **GIVEN** the parsed `src/manifest.json`
- **WHEN** its `menu[]` array is inspected
- **THEN** no entry with `id: "AssistantMenu"` is present

#### Scenario: Assistant chat page is absent
<!-- @e2e exclude covered in part by tests/unit-js/assistantSurfaceAbsent.test.mjs (node test: no page is the assistant and the settings section does not list AssistantMenu); that the shell draws nothing in a browser is not asserted -->
- **GIVEN** the parsed `src/manifest.json`
- **WHEN** its `pages[]` array is inspected
- **THEN** no page with `id: "Assistant"` (`route: "/assistant"`, `type: "chat"`) is present
- **AND** `src/menu-layout.json#settingsSection` does not list `AssistantMenu`

#### Scenario: No "Open AI chat" FAB is rendered
<!-- @e2e exclude covered in part by tests/unit-js/assistantSurfaceAbsent.test.mjs (node test: no page is of type chat, so the shell has no chat to open); that the shell draws nothing in a browser is not asserted -->
- **GIVEN** the Scholiq app shell has no `type: "chat"` page declared
- **WHEN** any Scholiq page is rendered
- **THEN** nc-vue's `CnAppRoot` renders no floating "Open AI chat" action button

### Requirement: REQ-SAI-004 — The system SHALL surface AI-feature governance from Settings via Hermiq
The system SHALL surface EU AI Act AI-feature governance from the Nextcloud **Admin Settings** page (`ScholiqSettings.vue`) by delegating to the central **Hermiq** app rather than a local register. When Hermiq is installed, the "AI Features" section SHALL present an affordance ("Open the AI-feature register in Hermiq") that full-navigates to `generateUrl('/apps/hermiq') + '/ai-features'`. When Hermiq is not installed, the section SHALL present an "install and enable Hermiq" notice instead, with no hard dependency and no crash. The same Settings page SHALL continue to render the AVG Art. 30 `scholiq-ai-features` AI-assisted-learning processing block.

#### Scenario: AI-feature governance reachable via Hermiq when installed
<!-- @e2e exclude covered in part by tests/e2e/spec-coverage/nextcloud-app.spec.ts (Playwright): the AI Features section shows either the Hermiq register button or the install notice, whichever the instance has, and the test requires one of them; that the button opens Hermiq's /ai-features register is not asserted, because the suite runs against one instance whose Hermiq state it does not control (the `hermiqInstalled` computed in LearniqSettings.vue reads window.OC.appswebroots.hermiq) -->

- **GIVEN** a user on the Scholiq Admin Settings page and Hermiq is installed
- **WHEN** they view the "AI Features" section
- **THEN** an "Open the AI-feature register in Hermiq" affordance is shown
- **AND** activating it navigates to Hermiq's `/ai-features` register

#### Scenario: Install notice when Hermiq is absent
<!-- @e2e exclude covered in part by tests/e2e/spec-coverage/nextcloud-app.spec.ts (Playwright): the AI Features section shows either the Hermiq register button or the install notice, whichever the instance has, and the test requires one of them; that the notice and no local table render when Hermiq is absent is not asserted, because the suite runs against one instance whose Hermiq state it does not control (the `hermiqInstalled` computed in LearniqSettings.vue reads window.OC.appswebroots.hermiq) -->

- **GIVEN** a user on the Scholiq Admin Settings page and Hermiq is not installed
- **WHEN** they view the "AI Features" section
- **THEN** an "install and enable Hermiq" notice is shown
- **AND** no local AI-features table is rendered and the page does not error

#### Scenario: Settings still shows the AVG Art. 30 AI processing block
<!-- @e2e exclude covered by tests/unit-js/aiProcessingSettingsBlock.test.mjs 'the settings page still lists the AI-assisted learning processing block' (node unit test, npm run test:js-unit) and AiFeatureGovernanceIsDelegatedTest::testTheProcessingDeclarationIsRetained (phpunit) -->
- **GIVEN** the Scholiq Admin Settings page is open
- **WHEN** the AVG Art. 30 processing register is rendered
- **THEN** the `scholiq-ai-features` AI-assisted learning processing block remains visible

### Requirement: REQ-SAI-006 — The system SHALL delegate AI-feature governance to Hermiq
The system SHALL NOT maintain a local EU AI Act AI-feature governance register. Specifically: `src/manifest.json.pages[]` SHALL contain no `AiFeatures` (`/ai-features`) or `AiFeatureDetail` (`/ai-features/:id`) page; `lib/Lifecycle/AiFeatureDpoAckGuard.php` SHALL NOT exist; and the `AiFeature` schema in `lib/Settings/scholiq_register.json` SHALL carry no `x-openregister-lifecycle` governance and no governance properties, retaining only `slug`/`name`/`description` and its `x-openregister-processing` (`scholiq-ai-features`) AVG Art. 30 annotation. Governance of high-risk AI features is delegated to the Hermiq app's `agentaifeature` register. The `AssessmentPublishGuard` SHALL enforce the ADR-005 DPO gate for `ai-assisted` proctoring by looking the feature up in Hermiq's register (`register=hermiq`, `schema=agentaifeature`, `slug=assessment-ai-proctor-review`, `lifecycle=enabled`), failing closed with actionable guidance when Hermiq is unavailable, while leaving manual proctoring and all other transitions unaffected. Scholiq SHALL declare no hard dependency on Hermiq.
<!-- @e2e exclude Static-manifest / file-absence / schema-shape / guard-source assertions — verified by the manifest validator (no AiFeatures/AiFeatureDetail pages), the register-contract unit tests (schema shape + retained processing annotation), phpcs/lint on the re-pointed guard, and the ADR-005 amendment; not positive route-smoke DOM behaviours. -->

#### Scenario: Local AI-feature governance pages are absent
@e2e exclude static manifest content with no page to open; covered by tests/Unit/Settings/AiFeatureGovernanceIsDelegatedTest.php::testNoLocalAiFeaturePagesAreDeclared (phpunit: neither AiFeatures nor AiFeatureDetail is declared in the manifest or its fragments)

- **GIVEN** the parsed `src/manifest.json`
- **WHEN** its `pages[]` array is inspected
- **THEN** no page with `id: "AiFeatures"` or `id: "AiFeatureDetail"` is present

#### Scenario: The DPO-acknowledgement guard is removed
@e2e exclude a file and a schema shape with no page to open; covered by tests/Unit/Settings/AiFeatureGovernanceIsDelegatedTest.php::testTheDpoAcknowledgementGuardIsRemovedAndTheSchemaHoldsNoGovernance (phpunit: AiFeatureDpoAckGuard.php does not exist, and the AiFeature schema has no lifecycle and only slug, name and description)

- **GIVEN** the repository
- **WHEN** `lib/Lifecycle/` is inspected
- **THEN** `AiFeatureDpoAckGuard.php` does not exist
- **AND** the `AiFeature` schema declares no `x-openregister-lifecycle` and no governance properties

#### Scenario: The AVG Art. 30 processing carrier is retained
@e2e exclude partly covered by tests/Unit/Settings/AiFeatureGovernanceIsDelegatedTest.php::testTheProcessingDeclarationIsRetained (phpunit: the AiFeature schema keeps the scholiq-ai-features processing declaration with its Art. 30 fields). The count of seven processing activities is not asserted; the register now declares more.

- **GIVEN** the `AiFeature` schema in `lib/Settings/scholiq_register.json`
- **WHEN** its `x-openregister-processing` annotation is inspected
- **THEN** it declares `code: "scholiq-ai-features"` with the required Art. 30 catalogue fields
- **AND** Scholiq's verwerkingsregister still declares seven processing activities

#### Scenario: The proctoring DPO gate is sourced from Hermiq (fail closed)
@e2e exclude covered by tests/Unit/Lifecycle/AssessmentPublishGuardTest.php::testHermiqNotInstalledBlocksAiAssistedPublish and ::testFeatureNotDpoEnabledBlocksAiAssistedPublish (phpunit: ai-assisted proctoring is refused without Hermiq or without the enabled feature) and ::testManualProctoringSkipsDpoAndLocalityChecks (manual proctoring is not gated)

- **GIVEN** an Assessment with `proctoring.flagReviewMode: "ai-assisted"` and a non-empty `itemRefs`
- **WHEN** it is published while Hermiq has no `enabled` `assessment-ai-proctor-review` feature (or Hermiq is not installed)
- **THEN** `AssessmentPublishGuard` blocks the publish and logs actionable guidance (install Hermiq / DPO-enable the feature)
- **AND** the same Assessment with `flagReviewMode: "manual"` publishes with only the itemRefs check applied
