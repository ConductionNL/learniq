---
status: in-progress
openspec_changes:
  - privacy-reuse-openregister-register
---

# avg-verwerkingsregister Specification

## Purpose
Provides Scholiq's GDPR Article 30 processing-activities register (verwerkingsregister), declaring its processing catalogue — learner administration, attendance and leerplicht reporting, grading, compliance training, credentialing, data exchange, and AI features — as draft seed content that a privacy officer activates. The register slice is browsable through a declarative Compliance UI served over the platform's verwerkingsactiviteiten API, and its platform-generated Art. 30 export is included in the compliance audit pack. All storage, RBAC, review reminders, and export logic are owned by OpenRegister; Scholiq contributes only the seed catalogue and UI surface.

## Requirements

### Requirement: Scholiq MUST ship its processing catalogue as draft seed content

Scholiq SHALL declare its own processing activities via the `x-openregister-processing` dialect (OR-PA-2) in
`lib/Settings/scholiq_register.json` — at minimum: learner administration (LearnerProfile incl.
`bsnEncrypted`, `eckId`, `schoolId`, `address`, `emergencyContacts`, `medicalConditions`, `allergies`),
attendance and leerplicht reporting, grading and assessment, compliance training and signed attestations
(incl. `actorIp`), credentialing, data exchange (DUO/OSO/municipality/HR), AI features, and **everyday pupil
dossier notes, behaviour incidents, wellbeing check-ins, and first-aid incidents**
(`DossierNote`, `BehaviourIncident`, `WellbeingCheckIn`, `FirstAidIncident` — the `pupil-dossier` capability)
— each entry carrying the full Art. 30(1) field set keyed by `code`, plus
`ownerUserId`/`reviewIntervalMonths`/`nextReviewAt` so the platform's review-due notification (OR-PA-1)
fires. Seeds arrive as drafts; activation is the privacy officer's explicit decision in the platform
lifecycle. No seed entry copies personal-data values, and scholiq ships no notification rule, schema
definition, or validation code for this capability.

#### Scenario: Fresh install seeds the register as drafts
<!-- @e2e exclude covered by ProcessingActivityCatalogueTest::testFreshInstallSeedsTheLearnerAdministrationAndDossierActivitiesAsDrafts (phpunit: the register declares the seeded activities as drafts with their data categories); the import itself is OpenRegister's -->


- **GIVEN** a fresh scholiq install completing its register import
- **WHEN** the privacy officer opens the verwerkingsregister
- **THEN** the seeded entries are listed as drafts, including "Leerlingadministratie" naming BSN (encrypted),
  ECK iD, SchoolID, address, emergency contacts, medical conditions, and allergies among the personal-data
  categories
- **AND** the seeded entries also include the four `pupil-dossier` processing activities
  (`scholiq-pupil-dossier-notes`, `scholiq-behaviour-incidents`, `scholiq-wellbeing-checkins`,
  `scholiq-first-aid-incidents`)
- **AND** no seeded entry is active until an explicit platform-lifecycle activation

#### Scenario: Review reminders come from the platform

<!-- @e2e exclude OR-PA-1 review-due notification is OpenRegister's; the absence of a scholiq notification
     rule + presence of owner/review fields is verified by
     ProcessingActivityCatalogueTest::testOwnerReviewFieldsPresentAndNoLearniqNotificationRule -->

- **GIVEN** an activated entry whose `nextReviewAt` falls within the review window
- **WHEN** OpenRegister's review-due evaluation runs (OR-PA-1)
- **THEN** the entry's `ownerUserId` receives the notification
- **AND** `scholiq_register.json` contains no notification rule for processing-activity reviews

#### Scenario: Officer edits survive re-import

<!-- @e2e exclude upsert-by-code / never-overwrite-officer-edits is OR-PA-2 mechanics; asserted in
     OpenRegister's suite, not a scholiq UI surface -->

- **GIVEN** the privacy officer amended an activated entry
- **WHEN** scholiq's register configuration is re-imported
- **THEN** the upsert-by-code semantics (OR-PA-2) MUST preserve the officer's edits rather than resetting the
  entry to the seed

### Requirement: Scholiq MUST surface its register slice in declarative Compliance UI

Scholiq SHALL provide manifest index and detail pages for its verwerkingsregister slice under a Compliance navigation entry, consuming the platform verwerkingsactiviteiten API with the scholiq register filter (OR-PA-8 scoping). No PHP CRUD controllers and no app-side authorization code; write access is the platform's admin-default plus privacy-officer delegation.

#### Scenario: Privacy officer browses scholiq's register slice

<!-- @e2e tests/e2e/spec-coverage/avg-verwerkingsregister.spec.ts -->

- **GIVEN** a user holding the privacy-officer delegation in OpenRegister
- **WHEN** they open the section Verwerkingsregister (AVG artikel 30) on App-instellingen (learniq/LqAppSettings)
- **THEN** the section opens the learniq-slice activities in OpenRegister (index + detail), served over the platform API; the Compliance page carries no card for it

#### Scenario: Non-privileged user cannot edit

<!-- @e2e exclude access gating is OR-PA-8 (ProcessingLogController fails closed for non-admin/non-FG); asserted in OpenRegister's suite, not a scholiq UI surface (the section is admin-gated client-side as defence-in-depth) -->

- **GIVEN** an authenticated user without the privacy-officer or admin delegation
- **WHEN** they attempt to update a processing activity via the platform API
- **THEN** the request is rejected by OpenRegister's RBAC (OR-PA-8); scholiq enforces nothing itself

### Requirement: The compliance audit pack MUST include the platform-generated Art. 30 export

The compliance audit-pack ZIP SHALL include `verwerkingsregister.csv`, obtained from the platform's Art. 30 export (OR-PA-7) scoped to the scholiq register slice. Scholiq implements only the fetch-and-include artefact step — no export engine, serialisation, or column logic.

#### Scenario: Audit pack includes the register

<!-- @e2e exclude ZIP-stream backend artefact verified by ProcessingActivityCatalogueTest::testAuditPackIncludesVerwerkingsregisterAndFailsLoudly; no UI surface to drive -->

- **GIVEN** a compliance audit-pack export for any regulation and date range
- **WHEN** the ZIP is produced
- **THEN** it contains `verwerkingsregister.csv` whose content equals the OR-PA-7 export for the scholiq slice at generation time

#### Scenario: Platform capability absent fails loudly

<!-- @e2e exclude backend ZIP-stream warning path verified by ProcessingActivityCatalogueTest::testAuditPackIncludesVerwerkingsregisterAndFailsLoudly; no UI surface to drive -->

- **GIVEN** the deployed OpenRegister version lacks the processing-activity register
- **WHEN** an audit-pack export is requested
- **THEN** the pack generation MUST surface a clear "platform capability missing" warning for the verwerkingsregister artefact rather than silently omitting it

### Requirement: The school records its Privacyconvenant agreement and privacybijsluiter
The system SHALL provide a `Compliance` singleton schema (flat, un-lifecycled — mirrors `SovereigntyPolicy`'s
precedent) carrying `privacyconvenantSigned` (boolean), `privacyconvenantSignedAt`, `verwerkersovereenkomstUrl`,
`privacybijsluiterUrl`, `privacybijsluiterVersion`, `lastReviewedAt`, and `lastReviewedBy`. Create and update
SHALL be restricted to `compliance-officers`. This closes finding 15.5 (zero prior hits for a
verwerkersovereenkomst or privacybijsluiter anywhere in the app).

#### Scenario: A compliance officer records the signed Privacyconvenant agreement
- **GIVEN** a compliance officer opens the Compliance record
- **WHEN** they set `privacyconvenantSigned: true`, a `verwerkersovereenkomstUrl`, and a `privacybijsluiterUrl`
- **THEN** the record persists those fields and `lastReviewedAt`/`lastReviewedBy` reflect who made the change

<!-- @e2e exclude Schema shape and RBAC floor verified by PrivacyGovernanceRegisterTest; no bespoke controller — reads/writes go through OpenRegister's generic object endpoint per ADR-022, same as SovereigntyPolicy. -->

### Requirement: Staff can log and track a correction or deletion request
The system SHALL provide a `DataSubjectRequest` schema (`kind`: correction | deletion, `learnerId`, `submittedBy`,
`description`, an append-only `auditTrail` array of `{recordedBy, recordedAt, action, note}` entries — mirrors
`BehaviourIncident.followUpActions`' entry shape) with a declarative lifecycle `requested → in-review →
completed | rejected`. Creation SHALL be restricted to staff (`instructors`/`compliance-officers`). This
closes finding 15.3's documented gap ("no correction or deletion request workflow").

#### Scenario: Staff logs an incoming deletion request and tracks it to completion
- **GIVEN** a guardian has asked the school (by letter or email) to delete their child's record
- **WHEN** a compliance officer creates a `DataSubjectRequest` with `kind: deletion` for that `learnerId`
- **THEN** the request starts in `requested`, can move to `in-review` and then `completed` or `rejected`
- **AND** every transition appends an `auditTrail` entry naming who acted and when

<!-- @e2e exclude Schema/lifecycle shape verified by PrivacyGovernanceRegisterTest; the index+detail pages are declarative manifest entries (external-training-record precedent), no bespoke Vue. -->

### Requirement: A board-facing dashboard composes group, 2FA and integration-approval state
The system SHALL provide a read-only `PrivacyGovernanceController::overview()` endpoint composing: the eight
`rbac-declare-groups` group ids with live Nextcloud member counts, a best-effort two-factor-adoption count
(never fabricated — `null`/"unknown" when the registry is unavailable, not a false zero), and `DataExchangeJob`
counts by partner-approval status. Access SHALL be limited to `compliance-officers` at the navigation
layer (`visibleIf`); the endpoint itself requires only an authenticated session, mirroring
`AiProcessingDisclosureController`'s existing defence-in-depth posture.

#### Scenario: A compliance officer opens the privacy governance dashboard
<!-- @e2e exclude covered by PrivacyGovernanceControllerTest::testProvisionedGroupReportsMemberCount and PrivacyGovernanceControllerTest::testApprovalCountsAtEveryEdge (phpunit, the overview the dashboard renders) -->
- **GIVEN** the eight `rbac-declare-groups` groups exist with some members
- **WHEN** a compliance officer opens the Privacy governance dashboard
- **THEN** they see each group's member count and the count of `DataExchangeJob`s pending partner approval

#### Scenario: Two-factor adoption degrades to unknown rather than a fabricated zero
- **GIVEN** no two-factor provider is registered on the instance
- **WHEN** the dashboard loads
- **THEN** the two-factor adoption figure renders as unknown, never as `0`

<!-- @e2e exclude Controller composition verified by PHPUnit PrivacyGovernanceControllerTest (group counts, 2FA degrade-to-null, DataExchangeJob counts); the dashboard page itself is a thin declarative-data consumer with no client-side logic beyond rendering the payload. -->

### Requirement: LearnerProfile declares age-derived self-service-rights flags

`LearnerProfile` MUST carry a materialised `ageYears` (calculated via `dateDiff` from `birthDate` to `now` in
years), and two materialised booleans derived from it: `hasPartialSelfServiceRights` (true when
`ageYears >= 12`) and `hasFullSelfServiceRights` (true when `ageYears >= 16`) — finding 2.11. These are the
data-model half only; no portal UI or action gating is built by this requirement (a separate, `code`-kind
change's responsibility).

#### Scenario: A 13-year-old learner has partial but not full self-service rights
<!-- @e2e exclude covered by ExpiryAndDeadlineCalculationsTest::testAThirteenYearOldHasPartialButNotFullRights (phpunit, evaluates the shipped calculation) -->

- **GIVEN** a `LearnerProfile` with `birthDate` 13 years before today
- **WHEN** the row is read
- **THEN** `ageYears` is `13`, `hasPartialSelfServiceRights` is `true`, `hasFullSelfServiceRights` is `false`

#### Scenario: A learner under 12 has neither self-service right
<!-- @e2e exclude covered by ExpiryAndDeadlineCalculationsTest::testALearnerUnderTwelveHasNeitherRight (phpunit, evaluates the shipped calculation) -->

- **GIVEN** a `LearnerProfile` with `birthDate` 9 years before today
- **WHEN** the row is read
- **THEN** both `hasPartialSelfServiceRights` and `hasFullSelfServiceRights` are `false`

### Requirement: Six schemas declare a retention-and-destruction annotation

`LearnerProfile` and `AttendanceRecord` MUST declare `x-openregister-archival.retention.default: "P5Y"`;
`AttendanceFlag` MUST declare `"P3Y"`; `DossierNote`, `BehaviourIncident`, and `WellbeingCheckIn` MUST each
declare `"P2Y"` — each with a `category` naming the retention rationale and `action: "destroy"` (finding
2.9). OpenRegister's own `ArchivalRetentionTask` cron, destruction-list approval workflow, and
`archival.destroyed` audit-trail logging (all `status: done` in `openregister/openspec/specs/
archival-destruction-workflow`) implement the sweep, approval, and log — learniq declares only the
annotation.

#### Scenario: A LearnerProfile row's archiefactiedatum is calculated from its retention period
<!-- @e2e exclude covered by LearnerProfileRetentionTest::testALearnerProfileRetainsForFiveYearsThenIsDestroyed (phpunit, the declared period; OpenRegister computes the date) -->

- **GIVEN** the `LearnerProfile` schema declares `x-openregister-archival.retention.default: "P5Y"`
- **WHEN** a new `LearnerProfile` object is created
- **THEN** its `retention.archiefactiedatum` is set to its creation date plus 5 years, per OpenRegister's own
  default archival-metadata behaviour

#### Scenario: A user-driven delete on an archival schema is rejected

<!-- @e2e exclude the 403 SCHEMA_ARCHIVAL_IMMUTABLE rejection is OpenRegister's own platform mechanism,
     already covered by archival-annotation-vocabulary's own test suite; this requirement only asserts that
     learniq's six schemas correctly declare the annotation that triggers it -->

- **GIVEN** a `DossierNote` whose schema declares `x-openregister-archival`
- **WHEN** a user attempts to delete it directly (not via the platform's destruction-list workflow)
- **THEN** OpenRegister rejects the delete with HTTP 403 `SCHEMA_ARCHIVAL_IMMUTABLE`

### Requirement: LearnerProfile records per-purpose beeldmateriaal consent
`LearnerProfile` SHALL gain `beeldmateriaalConsent` (object with nullable-boolean sub-fields `website`, `socialMedia`,
`schoolgids`, `classPhoto`, `video`, closing finding 2.8) and `beeldmateriaalConsentReviewDueAt` (nullable date, the
yearly-reminder date `PA-new-3` names). Multi-guardian resolution (`PA-new-2`: one guardian's refusal means no
consent) is a staff process — when a second guardian refuses a purpose already granted, staff update that purpose to
`false`. This is a human attestation, not a computed verdict, named explicitly rather than implied to be more.

#### Scenario: A school records per-purpose consent for a learner

<!-- @e2e exclude covered by LearnerConsentRegisterTest::testEveryPurposeIsItsOwnUndecidedAnswer (phpunit) -->
- **GIVEN** a `LearnerProfile` with `beeldmateriaalConsent` unset
- **WHEN** staff set `website: true`, `socialMedia: false`, `schoolgids: true`, `classPhoto: true`, `video: false`
- **THEN** each purpose persists independently

#### Scenario: A second guardian's refusal is reflected by updating the combined record
- **GIVEN** `beeldmateriaalConsent.classPhoto: true` (one guardian consented)
- **WHEN** a second guardian refuses the same purpose and staff record it
- **THEN** `beeldmateriaalConsent.classPhoto` is set to `false` — the combined record reflects the refusal

<!-- @e2e exclude Schema-shape requirement, verified by GuardianAudienceRegisterTest; no bespoke controller — reads/writes go through OpenRegister's generic object endpoint per ADR-022, and the parent-facing read is exposed via portal-contribution's own requirement in this change. -->

### Requirement: Privacy requests live in OpenRegister's data subject request register

Learniq MUST NOT ship its own data subject request schema. The privacy request index and detail pages MUST read OpenRegister's `data-subject-requests` register, schema `dataSubjectRequest`, with `status` as the lifecycle field. On upgrade, a repair step MUST copy every existing learniq `data-subject-request` row into that register: `kind` correction becomes `type` rectification, deletion becomes erasure; the learniq lifecycle maps requested → received, in-review → in-progress, completed → fulfilled, rejected → refused; `learnerId` becomes `subjectId`, `requestedAt` becomes `receivedAt`, `submittedBy` becomes `handler`; the description and audit trail are kept in `notes`. The copy MUST be idempotent and MUST NOT delete the source rows.

#### Scenario: A completed deletion request is moved

<!-- @e2e exclude covered by MigrateDataSubjectRequestsToOpenRegisterTest::testARequestBecomesAnOpenRegisterCase (phpunit) -->

- **GIVEN** a learniq request with kind `deletion`, state `completed`, requested on 2026-03-01 for `leerling-001`
- **WHEN** the upgrade runs
- **THEN** OpenRegister holds a `dataSubjectRequest` case with type `erasure`, status `fulfilled`, received 2026-03-01, subject `leerling-001`
- **AND** its notes start with a line naming the learniq request

#### Scenario: A second upgrade does not duplicate cases

<!-- @e2e exclude covered by MigrateDataSubjectRequestsToOpenRegisterTest::testASecondRunMovesNothingTwice (phpunit) -->

- **GIVEN** the requests were already moved
- **WHEN** the upgrade runs again
- **THEN** no new case is created

#### Scenario: The index reads OpenRegister's register
<!-- @e2e exclude covered by PrivacyReuseOpenRegisterManifestTest::testThePrivacyRequestPagesReadOpenRegistersRegister (phpunit) -->

- **GIVEN** a compliance officer opens Privacy requests
- **WHEN** the page loads
- **THEN** it lists `dataSubjectRequest` cases from the `data-subject-requests` register

### Requirement: The privacy governance overview is a typed dashboard page

The privacy governance page MUST be a `type: "dashboard"` manifest page with no custom component. Its tiles MUST read `PrivacyGovernanceController::overview()` through `endpointSource`: two-factor adoption (with the eligible count in the caption), partner approvals pending, approved and rejected, and a table of the governance groups. A figure the endpoint reports as `null` MUST show as "unknown", never as 0.

#### Scenario: A compliance officer opens the overview
<!-- @e2e exclude covered by PrivacyReuseOpenRegisterManifestTest::testTheOverviewIsATypedDashboardWithNoCustomComponent, ::testEveryTileIsBoundToAFieldTheControllerReturns and PrivacyGovernanceControllerTest::testProvisionedGroupReportsMemberCount (phpunit) -->

- **GIVEN** the governance groups exist and two-factor authentication is registered
- **WHEN** a compliance officer opens Privacy governance
- **THEN** four tiles and the group table show the figures from the overview endpoint

#### Scenario: Two-factor adoption is unknown

<!-- @e2e exclude covered by tests/unit-js/privacyGovernanceUnknownTiles.test.mjs 'every stat tile reads the overview endpoint and renders null as unknown' and PrivacyGovernanceControllerTest::testTwoFactorRegistryFailureDegradesToUnknown (node unit test, npm run test:js-unit; phpunit) -->

- **GIVEN** no two-factor provider is registered
- **WHEN** the overview loads
- **THEN** the two-factor tile shows "unknown"

### Requirement: Reading a learner's record is logged, not only changing it

Every schema that holds sensitive learner data MUST declare `x-openregister-processing.logReads: true`, so that OpenRegister writes an audit entry for each read. This MUST hold at least for `LearnerProfile`, `DossierNote`, `BehaviourIncident` and `AttendanceRecord`.

#### Scenario: A read of a dossier note is logged
<!-- @e2e exclude covered by ProcessingActivityCatalogueTest::testDossierNoteAndGradeEntryAuditEntriesNameTheLearnerAndTheirPurpose (phpunit, the DossierNote declaration; OpenRegister writes the audit entry) -->

- **GIVEN** a dossier note about a learner
- **WHEN** a mentor opens it
- **THEN** the audit trail holds a read entry naming the mentor and the note

### Requirement: Each processing purpose carries a review date

A schema's processing block MUST be able to declare `reviewIntervalMonths` and `nextReviewAt`, so that every processing purpose learniq registers names when it is next reviewed.

#### Scenario: A purpose with a yearly review

<!-- @e2e exclude covered by ProcessingActivityCatalogueTest::testEveryPurposeNamesAnIntervalAndANextReviewDate (phpunit) -->

- **GIVEN** a schema whose processing block declares `reviewIntervalMonths: 12` and a `nextReviewAt`
- **WHEN** learniq registers that processing purpose
- **THEN** the registered purpose carries the review interval and the next review date

### Requirement: Every schema that holds personal data declares its processing

Every schema in learniq's register that has a field naming or pointing at a person MUST carry an `x-openregister-processing` block with `code`, `naam`, `doelbinding`, `rechtsgrond`, `dataCategories` and `retentionReference`. The `code` MUST name a processing activity in learniq's processing catalogue.

#### Scenario: Grades appear in the record

<!-- @e2e exclude covered by ProcessingCoverageTest::testGradesAreAssessmentAndResults (phpunit) -->

- **GIVEN** the register is imported on an instance with OpenRegister's processing register
- **WHEN** the privacy officer exports the record of processing
- **THEN** the export has an activity for assessment and results that lists `GradeEntry`, `FinalGrade` and `ReportCard`

#### Scenario: An audit entry carries its purpose
<!-- @e2e exclude covered by ProcessingActivityCatalogueTest::testDossierNoteAndGradeEntryAuditEntriesNameTheLearnerAndTheirPurpose (phpunit, the GradeEntry declaration; OpenRegister writes the audit entry) -->

- **GIVEN** a teacher publishes a grade entry
- **WHEN** the audit trail records the change
- **THEN** the entry carries the processing activity of `GradeEntry`

### Requirement: The new processing activities ship as drafts

The processing catalogue seed MUST contain each activity the register refers to, in state draft, so the privacy officer reviews and adopts it before it counts as the school's own.

#### Scenario: The privacy officer reviews a new activity
<!-- @e2e exclude covered by ProcessingActivityCatalogueTest::testTenActivitiesDeclaredWithCatalogueFields and ::testOwnerReviewFieldsPresentAndNoLearniqNotificationRule (phpunit) -->

- **GIVEN** learniq has registered its ten processing activities
- **WHEN** the privacy officer opens "Verwerkingen van learniq" in the app settings
- **THEN** "Toetsing en beoordeling" is there with the status "Concept" and "aangemeld door learniq, nog te beoordelen", with its purpose, its legal basis "Publieke taak" and its schemas filled in

### Requirement: The build fails on a personal-data schema without a processing block

The register check MUST fail when a schema has a property whose name is in the personal-data field list and no `x-openregister-processing` block, and MUST name the schema.

#### Scenario: A new schema without a block

<!-- @e2e exclude covered by tests/unit-js/processingRecordFollowsSchemas.test.mjs 'a new schema without a processing block is refused, named with its personal-data fields' (node unit test, npm run test:js-unit) -->

- **GIVEN** a developer adds a schema `MentorMeeting` with a `learnerId` property and no processing block
- **WHEN** `npm run check:register` runs
- **THEN** it fails with "MentorMeeting holds personal data and declares no x-openregister-processing"

### Requirement: A schema that is added or changed reaches the record of processing without anyone editing the record

The record of processing MUST be built from the `x-openregister-processing` blocks of learniq's schemas when the register is imported. A schema that is added or whose processing block changes MUST appear, or change, in the record on the next import. Nobody MUST have to edit the record by hand for it.

#### Scenario: A new schema shows up in the record

<!-- @e2e exclude covered by tests/unit-js/processingRecordFollowsSchemas.test.mjs 'a new schema with a processing block passes the check and names its activity for the record' (node unit test, npm run test:js-unit; learniq's half: the block is declared and checked, OpenRegister builds the record on import) -->

- **GIVEN** a release adds a schema `MentorMeeting` with a processing block naming the activity "Leerlingbegeleiding"
- **WHEN** the register is imported on an instance with OpenRegister's processing register
- **THEN** the exported record of processing lists `MentorMeeting` under "Leerlingbegeleiding"
- **AND** no person edited the record

#### Scenario: A changed data category shows up in the record

<!-- @e2e exclude covered by tests/unit-js/processingRecordFollowsSchemas.test.mjs 'a changed block keeps passing with its new data category, and a block that loses a field of the record is refused' (node unit test, npm run test:js-unit; learniq's half: the block is declared and checked, OpenRegister builds the record on import) -->

- **GIVEN** a release adds a health data category to the processing block of `SupportRequest`
- **WHEN** the register is imported again
- **THEN** the record's activity for `SupportRequest` lists the health data category
