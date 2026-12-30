---
slug: compliance-audit
title: Compliance Training & Audit
status: done
feature_tier: must
depends_on_adrs: [adr-001, adr-005]   # TODO until ADRs land
created: 2026-05-11
---

# Compliance Training & Audit

## Purpose

Deliver Scholiq's wedge promise: audience-targeted bulk-enrolment in mandatory compliance training, signed attestation capture with full provenance, an append-only signed evidence log, a live coverage % per regulation, and an audit-ready ZIP export per regulation and date range. Coverage counts a learner as covered when they hold a signed Attestation, a valid Credential, OR a verified external-training record for the regulation, and the audit pack carries each evidence class distinctly.

## Why
"Compliance management" is the **#1 canonical feature** (166 demand, 44 tenders, 17 competitors). NIS2 / Cyberbeveiligingswet compels Dutch boards to demonstrate cyber-awareness training of every member. AVG/BIO mandate annual refresher cycles. This spec is the primary purchasing reason for corporate, government, and HE buyers.

## What
Audience-targeted bulk-enrol of compliance modules (all employees / by department / by role); 10-minute video-based microlearning delivery with knowledge check; signed attestation capture (timestamp, IP, employee ID, regulation code, score); escalation to line manager + HR when a deadline passes; live coverage % per regulation with red/amber/green and 12-month trend; export of audit-ready ZIP per regulation and date range; immutable, append-only, digitally signed evidence log; board-cohort proof for NIS2.

## User Stories
- As a compliance officer, I want to bulk-enrol every active employee in the annual refresher with deadlines T-30, T-7, T-1 days so coverage is automatic.
- As a learner, I want my completion to be captured as a signed attestation with timestamp, IP, employee ID, regulation code, and score so audit evidence is unambiguous.
- As an auditor, I want to request evidence for AVG and receive a ZIP with CSV, PDF certificates, and attestation log per learner for the chosen date range.
- As a board member, I want to open the compliance dashboard and see live coverage % per regulation (BIO, AVG, NIS2, integriteit) with red/amber/green bands and 12-month trend.
- As an auditor, I want to see attendance, content version, certificate, and date for every board member of a NIS2 cyber-awareness training so I can verify Cyberbeveiligingswet conformity.

## Acceptance Criteria
- GIVEN a refresher campaign opens, WHEN the compliance officer picks the audience and deadline, THEN every active employee is enrolled and notifications fire at T-30, T-7, T-1.
- GIVEN a learner finishes the module, WHEN they tick the attestation checkbox and submit, THEN the system records timestamp, IP, employee ID, regulation code, and score.
- GIVEN an auditor requests AVG evidence for Q1, WHEN the export tool runs, THEN it produces a ZIP with CSV summary, PDF certificates, and attestation log per learner.
- GIVEN any training event happens, WHEN it is recorded, THEN the entry is append-only, digitally signed, and any tampering attempt produces an alert.

## Requirements

### Requirement: Capture attestations with full provenance
The system MUST capture attestations with timestamp, IP, employee ID, regulation code, and score.

#### Scenario: Attestation captured with provenance

<!-- @e2e exclude partly built: once signed the evidence fields, actorIp among them, are frozen (AttestationFreezeListenerTest::testEveryEvidenceFieldIsFrozen, phpunit), but nothing in lib/ writes actorIp at signing yet, tracked in learniq#3705 -->

- **GIVEN** a learner completing a mandatory compliance lesson
- **WHEN** the attestation is signed
- **THEN** the signed record carries timestamp, actor IP, employee/learner ID, regulation code, and score
- **AND** the actor IP is the address of the signing request, stamped on the server, and an address the client sent is replaced

@e2e exclude no screen shows the stamped address; AttestationActorIpStampTest (testSigningReplacesAClientSentIpWithTheRequestsAddress, testAnAttestationCreatedSignedIsStamped, testADraftIsNotStamped, testAWriteOnAnAlreadySignedAttestationIsNotRestamped) (phpunit)

### Requirement: Maintain an append-only signed evidence log
The system MUST maintain an append-only digitally signed evidence log; any mutation attempt MUST raise an alert.

#### Scenario: Evidence log is append-only
<!-- @e2e exclude Append-only + HMAC-chain semantics are OpenRegister audit-trail behaviour (AuditHashService); verified by reasoning + the audit-pack signature-verification artefact. No scholiq DOM surface. -->

- **GIVEN** a signed attestation in the evidence log
- **WHEN** a mutation of an existing entry is attempted
- **THEN** the append-only log rejects the change and the signature-verification report flags the break

### Requirement: Export audit-ready ZIP per regulation and date range
The system MUST export an audit-ready ZIP per regulation and date range, holding only the caller's own tenant's evidence.

The audit trail has no tenant column, and OpenRegister's `AuditTrailMapper::findAll()` drops any filter outside its column allowlist, so the audit-trail query is filtered on the period only. An audit-trail entry MUST reach the pack only when the object it is about is a learniq object whose `tenant_id` equals the caller's tenant (as `CallerTenantResolver` resolves it): the builder loads those objects, grouped by schema, with RBAC and multitenancy off, and keeps an entry by its object's tenant. An entry whose regulation does not match MUST be left out; the regulation is the object's own `regulationSlug`, else the value the entry itself changed (OpenRegister records `changed` as `{field: {old, new}}`, read new then old).

An entry that cannot be attributed to a tenant (its object no longer exists, lies outside the learniq register, carries no `tenant_id`, or the entry names no object) MUST be left out, because it cannot be shown to be the caller's, and MUST be counted in the manifest as `unattributed_entries_excluded`. The external-training query MUST filter on the record's own `tenant_id`, and the verwerkingsregister MUST be read with the caller's own session.

`AuditPackExportController::export()` MUST have a controller-level automated test asserting the pack holds only the caller's tenant's entries, with an audit-trail double that drops unknown filters as the real mapper does, and that a date range with no matching entries produces a header-only ZIP rather than an error.

#### Scenario: Audit pack exported for a regulation
<!-- @e2e exclude covered by AuditPackBuilderGoldenTest::testEveryScenarioBuildsTheRecordedPack (audit trail as ndjson and csv, manifest, signature-verification report, verwerkingsregister and external training in each pack) and AuditPackContentTest::testABrokenChainHidesTheKeyFingerprint (phpunit) -->

<!-- @e2e exclude a streamed ZIP; covered by AuditPackBuilderGoldenTest::testEveryScenarioBuildsTheRecordedPack (phpunit: the recorded files of the pack) and AuditPackExportControllerTest::testExternalTrainingEvidenceReachesThePack -->

- **GIVEN** a regulation slug and a date range
- **WHEN** an authorized officer requests the audit pack
- **THEN** a ZIP streams containing the audit trail (ndjson + csv), manifest, signature-verification report, verwerkingsregister, and external-training artefacts

#### Scenario: Audit pack export is tenant-scoped and covered by a controller-level test
<!-- @e2e exclude Controller-level PHPUnit test (AuditPackExportControllerTest), no scholiq DOM surface. -->

- **GIVEN** two tenants A and B each have audit-trail entries within the requested date range
- **WHEN** a user bound to tenant A calls `export()`
- **THEN** the produced ZIP contains only the entries whose object belongs to tenant A
- **AND** this behaviour is asserted by a controller-level automated test whose audit-trail double drops a `tenant_id` filter, as OpenRegister's mapper does, not only by reasoning about the code

#### Scenario: Unattributable audit-trail entries are excluded and counted
<!-- @e2e exclude Controller-level PHPUnit test (AuditPackExportControllerTest), no scholiq DOM surface. -->

- **GIVEN** audit-trail entries in the period whose object was deleted, lies outside the learniq register, or carries no `tenant_id`
- **WHEN** a user calls `export()`
- **THEN** none of those entries is in the pack
- **AND** the manifest's `unattributed_entries_excluded` equals the number left out

#### Scenario: The regulation comes from the object or the change
<!-- @e2e exclude Controller-level PHPUnit test (AuditPackExportControllerTest), no scholiq DOM surface. -->

- **GIVEN** an entry about an object without a `regulationSlug`, whose recorded change set `regulationSlug` to the requested regulation, and an entry about an object of another regulation
- **WHEN** the pack is exported for the requested regulation
- **THEN** the first entry is in the pack and the second is not

### Requirement: Coverage computation MUST include verified external training records

A learner MUST count as covered for a Regulation when they have a signed Attestation, OR a valid Credential, OR a `verified` ExternalTrainingRecord with a matching `regulationSlug` whose `validUntil` (when set) has not passed. The coverage view MUST show which evidence class covers each learner. `submitted` and `rejected` records MUST NOT affect coverage.

#### Scenario: Verified classroom training turns coverage green
<!-- @e2e exclude covered by ExternalTrainingServiceTest::testVerifiedExternalRecordCovers and ::testVerifiedExternalRecordWithoutExpiryCovers (phpunit) -->

<!-- @e2e exclude coverage is computed server-side; covered by ExternalTrainingServiceTest::testVerifiedExternalRecordWithoutExpiryCovers (phpunit). The evidence-class label in the coverage view has no test yet. -->

- **GIVEN** a Regulation `NIS2` whose coverage shows a board member as uncovered
- **AND** a `verified` ExternalTrainingRecord for that learner with `regulationSlug: NIS2` and no `validUntil`
- **WHEN** coverage is recomputed
- **THEN** the learner counts as covered
- **AND** the coverage view labels the evidence class as external training

#### Scenario: Expired external validity drops coverage
<!-- @e2e exclude Coverage-expiry predicate verified by PHPUnit ExternalTrainingServiceTest::testExpiredExternalRecordDoesNotCover. No scholiq DOM surface. -->

- **GIVEN** a learner covered solely by a `verified` ExternalTrainingRecord with `validUntil` in the past
- **WHEN** coverage is recomputed
- **THEN** the learner counts as uncovered for that Regulation

### Requirement: The audit-pack ZIP MUST include external training evidence as a separate class

The audit-pack export for a regulation and date range MUST include `external-training.csv` (record fields, submitter, verifier, evidence file references) and the evidence attachments for matching `verified` ExternalTrainingRecords, labelled separately from in-app attestation artefacts. Signed-attestation content and the append-only evidence-log semantics MUST remain untouched.

#### Scenario: Auditor sees both evidence classes distinctly
<!-- @e2e exclude Audit-pack ZIP artefact (AuditPackExportController::buildExternalTrainingCsv); the ZIP stream is a backend artefact verified by reasoning + the existing audit-pack export path. No DOM surface to drive. -->

- **GIVEN** a regulation with both in-app attestations and verified external records in the requested date range
- **WHEN** the audit-pack ZIP is produced
- **THEN** it contains the existing attestation artefacts unchanged
- **AND** `external-training.csv` plus the external evidence files in a separately-named folder

### Requirement: Action-authorization matrix admin API MUST be covered by a controller-level test
Both `ActionMatrixController::getMatrix()` and `::setMatrix()` MUST have a controller-level automated test, since these endpoints gate every other controller's authorization decision in the app via `ActionAuthService::requireAction()`. The test MUST assert: the seeded default matrix is returned when no override exists; a valid write
round-trips; and a malformed write is rejected without corrupting the stored matrix.

#### Scenario: A malformed action-matrix write does not corrupt the stored matrix
<!-- @e2e exclude Admin-only backend API gated by AuthorizedAdminSetting; no scholiq DOM surface — covered by ActionMatrixControllerTest. -->

- **GIVEN** a previously-stored valid action-authorization matrix
- **WHEN** an admin calls `setMatrix()` with a payload missing a required action key
- **THEN** the endpoint returns a 4xx response
- **AND** the previously-stored matrix is unchanged

### Requirement: A signed attestation cannot be edited

The system MUST refuse any update that changes an evidence field of an `Attestation` in state `signed` or `revoked`. The refusal MUST apply to every user, administrators included. The evidence fields are `learnerId`, `lessonId`, `courseId`, `regulationSlug`, `actorIp`, `employeeId`, `score`, `xapiStatementId`, `signature`, `signingKeyId`, `signedAt` and `tenant_id`. An attestation in state `drafted` MUST stay editable for hr and compliance-officers.

#### Scenario: A compliance officer edits a signed attestation
<!-- @e2e exclude an update listener, no screen of its own; covered by AttestationFreezeListenerTest::testAnEditOfASignedScoreIsRefused (phpunit: the save is stopped with the 'cannot be changed' message, so nothing is written) -->

- **GIVEN** an attestation in state `signed`
- **WHEN** a compliance officer saves it with a different `score`
- **THEN** the save is refused with a message that a signed attestation cannot be changed
- **AND** the stored attestation keeps its original `score` and `signature`

#### Scenario: An administrator edits a signed attestation
<!-- @e2e exclude an update listener that reads no user, so it refuses administrators too; covered by AttestationFreezeListenerTest::testEveryEvidenceFieldIsFrozen (phpunit, learnerId among the fields) -->

- **GIVEN** an attestation in state `signed`
- **WHEN** a Nextcloud administrator saves it with a different `learnerId`
- **THEN** the save is refused

#### Scenario: A drafted attestation is corrected
<!-- @e2e exclude an update listener, no screen of its own; covered by AttestationFreezeListenerTest::testADraftedAttestationStaysEditable (phpunit: a courseId change on a drafted attestation passes) -->

- **GIVEN** an attestation in state `drafted`
- **WHEN** an hr user changes its `courseId`
- **THEN** the save succeeds

### Requirement: Revoking a signed attestation records a reason and changes nothing else

The `revoke` transition MUST require a non-empty `revocationReason` and MUST stay available to hr and compliance-officers. It MUST write only `lifecycle` and `revocationReason`. The signing transition MUST stamp `signedAt`.

#### Scenario: Revoke with a reason
<!-- @e2e exclude a lifecycle guard and an update listener, no screen of their own; covered by AttestationRevocationGuardTest::testRevokeWithAReasonIsAllowed and ::testTheRegisterWiresTheGuardAndTheInput, and by AttestationFreezeListenerTest::testRevokingWithAReasonPasses and ::testRevokingCannotChangeEvidence (phpunit) -->

- **GIVEN** an attestation in state `signed`
- **WHEN** a compliance officer runs `revoke` with the reason "Signed for the wrong course"
- **THEN** the attestation moves to `revoked` with that reason
- **AND** its evidence fields and signature are unchanged

#### Scenario: Revoke without a reason
<!-- @e2e exclude a lifecycle guard, no screen of its own; covered by AttestationRevocationGuardTest::testRevokeWithoutAReasonIsRefused (phpunit: a missing, empty, blank or non-string reason is refused with the guard's message) -->

- **GIVEN** an attestation in state `signed`
- **WHEN** a compliance officer runs `revoke` without a reason
- **THEN** the transition is refused

### Requirement: The audit pack states the freeze

The audit pack MUST state, for each signed or revoked attestation, its `signedAt` and that its evidence fields have been frozen since then.

#### Scenario: An auditor opens the pack

<!-- @e2e exclude covered by FrozenAttestationLinesTest::testEachSignedAttestationShowsItsSignedAtAndTheFreeze and AuditPackBuilderGoldenTest::testEveryScenarioBuildsTheRecordedPack (phpunit) -->

- **GIVEN** an audit pack exported for a regulation with two signed attestations
- **WHEN** the auditor opens `signature-verification.txt`
- **THEN** each attestation line shows its `signedAt` and the words "frozen since signing"

### Requirement: A learner confirms and signs their own attestation after the training

When a learner finishes a mandatory compliance lesson, the system MUST ask the learner to confirm that they read and understood the training. The learner MUST be able to sign that attestation themselves, and the `sign` transition MUST then record their confirmation with the signed evidence.

#### Scenario: A learner signs after finishing the training

<!-- @e2e exclude covered by AttestationSigningGuardTest::testTheLearnerSignsTheirOwnAttestationOnceTheyConfirm (phpunit) -->

- **GIVEN** a learner who completed a mandatory compliance lesson and has a `drafted` `Attestation` for it
- **WHEN** the learner confirms they read and understood the training and chooses to sign
- **THEN** the attestation moves to `signed` in the learner's own name
- **AND** the signed record carries the learner's confirmation, the timestamp and the signature

#### Scenario: A learner who has not finished cannot sign

<!-- @e2e exclude covered by AttestationSigningGuardTest::testALearnerWhoHasNotFinishedCannotSign (phpunit) -->

- **GIVEN** a learner with no completion statement for the lesson
- **WHEN** the learner tries to sign the attestation
- **THEN** the signing is refused with a message that the lesson is not completed yet

### Requirement: The audit pack report says the evidence chain is intact when nothing changed

The `signature-verification.txt` file in an exported audit pack MUST state status `valid`, the number of entries verified and the sentence "All HMAC signatures verified. Evidence log is intact." when the HMAC chain over the exported range has no break. When the chain breaks, it MUST state status `broken` and name the entry id where it broke.

#### Scenario: An auditor reads an untouched pack

<!-- @e2e exclude covered by AuditPackBuilderGoldenTest::testEveryScenarioBuildsTheRecordedPack (phpunit) -->

- **GIVEN** a regulation whose evidence entries in the period were never changed after they were recorded
- **WHEN** an authorised officer exports the audit pack and the auditor opens `signature-verification.txt`
- **THEN** the report shows status `valid`, the number of entries verified and "Evidence log is intact."

#### Scenario: An auditor reads a pack with a broken chain

<!-- @e2e exclude covered by AuditPackBuilderGoldenTest::testEveryScenarioBuildsTheRecordedPack (phpunit) -->

- **GIVEN** an evidence entry in the period that was changed after it was recorded
- **WHEN** the auditor opens `signature-verification.txt` in the exported pack
- **THEN** the report shows status `broken` and names the entry id where the chain broke

## Standards
NIS2 / Cyberbeveiligingswet, AVG, AVG-Onderwijs, BIO/BIO2, Schema.org `EducationalOccupationalCredential`, ISO 27001 evidence patterns.

## Data Model
See `docs/ARCHITECTURE.md`. Uses: `ComplianceCampaign`, `Attestation`, `EvidenceLog`, `RegulationCoverage`. All in OpenRegister; signing key managed via Nextcloud key storage.

## Out of Scope
- Authoring of the regulation content itself (sourced from RADIO / Kennisnet / vendor library).
- Whistleblower / integrity-incident reporting (separate app: decidesk).
- SaaS-style multi-tenant compliance benchmarking (V2).
