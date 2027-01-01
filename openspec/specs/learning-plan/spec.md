---
slug: learning-plan
title: Individual Learning Plan
status: in-progress
feature_tier: must
depends_on_adrs: [ADR-022, ADR-024, ADR-031]
created: 2026-05-12
updated: 2026-05-12
profiles: [opp-passend-onderwijs, handelingsplan, iep, pdp-he, idp-corporate]
replaces: [opp-cycle]
openspec_changes:
  - learner-lookup-and-learnerrefs-fixes
---

# Individual Learning Plan

## Purpose

Some learners need an individualised plan: a school pupil with extra ondersteuningsbehoeften, a university student on a remediation track, an employee on a personal-development plan. The structure is the same everywhere — a set of **goals**, the **support measures** in place to reach them, a **review cycle** with dated **evaluations**, and **signatures** (the learner / parent / coordinator co-sign each version). In the Netherlands the **Wet Passend Onderwijs** makes the **Ontwikkelingsperspectief (OPP)** mandatory for every pupil with extra needs, and `handelingsplannen` sit underneath it; ParnasSys owns ~65% of the PO market but the OPP UI is widely criticised. This spec generalises it: `LearningPlan` is the abstract document, the Dutch **OPP** is one profile (with its sector-template structure and DigiD parent-signing), an **IEP** (US), a higher-ed **PDP**, and a corporate **IDP** are others.

## What

- **LearningPlan** — per learner: `kind` (the profile: `opp` | `handelingsplan` | `iep` | `pdp` | `idp`), a `templateId` (sector/institution template that pre-structures the sections), `goals` (`{ goalId, description, targetDate, domain, baseline, target, status }[]`), `supportMeasures` (`{ measureId, description, responsibleId, startDate, endDate }[]`), `period`, `lifecycle` (draft → active → under-evaluation → closed | superseded), and a `version` chain (each material revision is a new version that must be re-signed).
- **LearningPlanEvaluation** — a dated review point: which goals were met / adjusted / dropped, narrative, attendees, next-review date. Created on the plan's review cadence (a `quarterlyReviewReminder` notification driven off the plan's `period` — no TimedJob).
- **Signature** — a co-sign on a specific LearningPlan version by the learner, a parent/guardian, and the coordinator. Signing may go through an external authenticated flow (Dutch: DigiD) — the *signing-strength* is configurable; the plan only records who signed which version when and with what assurance level.
- Linking to evidence: a LearningPlan goal may reference `AssessmentResult`s, `GradeEntry`s, attendance, or uploaded artefacts as progress evidence.

## User Stories

- As a learning-support coordinator, I want to create a LearningPlan from a sector template so the required sections are pre-structured and I just fill them in.
- As a coordinator, I want a reminder when a plan's quarterly evaluation is due, and a place to record the evaluation outcome against each goal.
- As a parent, I want to review a new plan version and co-sign it (via DigiD where required) before it becomes active.
- As a teacher, I want to see the active LearningPlan goals for a pupil in my cohort so my teaching reflects the support measures.
- As an auditor (inspectie / accreditation body), I want the full version + signature history of a plan so I can verify it was co-signed and reviewed on cadence.

## Acceptance Criteria

- GIVEN a sector template `opp-vo`, WHEN a coordinator creates a LearningPlan with `kind=opp` and that template, THEN the plan is pre-populated with the template's sections and goal domains.
- GIVEN an active LearningPlan with a quarterly review cadence, WHEN the next-review date arrives, THEN a `quarterlyReviewReminder` notification fires to the coordinator (idempotency-keyed so a re-tick doesn't double-fire).
- GIVEN a plan moves to a new version, WHEN it is presented for signing, THEN it is `draft` until all required co-signers have signed; only then does it become `active` and supersede the prior version.
- GIVEN a DigiD-required signature, WHEN a parent signs, THEN the Signature records the assurance level; a signature without the required level does not satisfy the co-sign requirement.
- GIVEN an evaluation records a goal as "met", WHEN the plan is viewed, THEN that goal shows `status: met` with the evaluation that closed it linked.

## Requirements

### Requirement: Persist LearningPlan domain objects in OpenRegister
The system MUST persist `LearningPlan`, `LearningPlanEvaluation`, `Signature` as OpenRegister objects with `x-openregister-lifecycle` (LearningPlan: draft → active → under-evaluation → closed | superseded), `x-openregister-relations` (LearningPlan↔learner/template/cohort, Evaluation↔LearningPlan, Signature↔LearningPlan-version), `x-openregister-calculations` (LearningPlan `goalsMetCount`, `nextReviewDue`, `isFullySigned`), and `x-openregister-notifications` (`quarterlyReviewReminder`, `signatureRequested`, idempotency-keyed).

#### Scenario: LearningPlan objects persisted in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own; covered by LearningPlanSchemasRegisterTest::testThePlanEvaluationAndSignatureArePersistedObjects (phpunit)

- **GIVEN** the learning-plan domain schemas are registered
- **WHEN** a coordinator saves a `LearningPlan` with its evaluations and signatures
- **THEN** `LearningPlan`, `LearningPlanEvaluation`, and `Signature` are stored as OpenRegister objects carrying the declared lifecycle, relations, calculations, and notification config

### Requirement: Review reminder is a declared notification
The review-reminder MUST be a declared notification off the plan's period — not a PHP TimedJob.

#### Scenario: Review reminder fires from a declared notification

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive; the declaration is asserted by tests/Unit/Settings/CareAndSupportIndexRegisterTest.php::testQuarterlyReviewReminderNotificationShape (phpunit)

- **GIVEN** an active LearningPlan with a quarterly review cadence
- **WHEN** the next-review date arrives
- **THEN** a `quarterlyReviewReminder` notification fires to the coordinator via the declared notification mechanism, idempotency-keyed so a re-tick does not double-fire, with no PHP TimedJob

### Requirement: Append-on-version with immutable prior versions
LearningPlan MUST be effectively append-on-version: a material change creates a new version requiring re-sign; prior versions and their signatures are immutable (`appendOnly: true` on the version records, or an OR versioning mechanism if available).

#### Scenario: New version supersedes immutable prior version

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own; the stored fields are covered by LearningPlanVersioningRegisterTest::testAPlanVersionPointsAtItsPredecessorAndASignatureAtItsVersion (phpunit)

- **GIVEN** an active LearningPlan version with recorded signatures
- **WHEN** a material change is made and the new version is co-signed
- **THEN** a new version is created and activated while the prior version and its signatures remain immutable

### Requirement: Signing assurance level is declarative config
Signing assurance-level capture MUST be declarative config; the actual DigiD/eIDAS handshake is an external auth concern (see `data-exchange` / openconnector), not implemented here.

#### Scenario: Assurance level captured as declarative config

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own; the stored fields are covered by LearningPlanVersioningRegisterTest::testASignatureRecordsOneOfTheDeclaredAssuranceLevels (phpunit)

- **GIVEN** a LearningPlan version requiring a DigiD-strength signature
- **WHEN** a parent co-signs through the external auth flow
- **THEN** the `Signature` records the assurance level from declarative config, and a signature below the required level does not satisfy the co-sign requirement

### Requirement: Frontend is declarative with named custom views

The frontend MUST be declarative: `src/manifest.json` pages for `SupportRequest`/`TlvApplication`/
`DeliberationRecord` index+detail, following the same `<Schema>s`/`<Schema>Detail` convention as the
existing `LearningPlans`/`LearningPlanDetail` pages. The SWV dossier review step MUST reuse the existing
parent review pages (`DossierReviews`, `DossierReviewDetail`, which replaced the `OsoDossierReviewView`
custom view when the exchanges moved to integriq) rather than introduce a new bespoke component. There MUST be no PHP CRUD controllers.

#### Scenario: Pages are manifest-declared and reuse the existing dossier-review view

@e2e exclude code-structure rule: the manifest declares the pages; each page's behaviour is its own scenario

- **GIVEN** the support-chain frontend is configured
- **WHEN** the app renders `SupportRequest`/`TlvApplication`/`DeliberationRecord` screens and the SWV
  dossier review step
- **THEN** index/detail pages come from `src/manifest.json`, the dossier review step reuses the existing
  `DossierReviewDetail` page, and there are no PHP CRUD controllers

### Requirement: Persist SupportRequest, TlvApplication, and DeliberationRecord domain objects in OpenRegister

The system MUST persist `SupportRequest`, `TlvApplication`, and `DeliberationRecord` as OpenRegister
objects with `x-openregister-lifecycle` (`SupportRequest`: draft → submitted → routed-to-swv →
in-deliberation → decided → closed; `TlvApplication`: draft → submitted → under-review → decided
(approved | rejected | conditional) → expired; `DeliberationRecord`: not `appendOnly`, scheduled →
recorded), `x-openregister-relations` (`SupportRequest`↔learner/optional-`LearningPlan`/optional-
`GroupPlanSubgroup`, `TlvApplication`↔`SupportRequest`, `DeliberationRecord`↔`SupportRequest`/
`TlvApplication`), `x-openregister-calculations` (`TlvApplication.tlvExpiringSoon`), and
`x-openregister-notifications` (`supportRequestRouted`, `tlvDecisionReceived`, `tlvExpiringSoon`,
idempotency-keyed). `DeliberationRecord` MUST NOT be `appendOnly`, because Open Register refuses every update
on an append-only schema and its `record` transition is one; the audit trail keeps each version (ADR-008,
see the nextcloud-app requirement "A schema with lifecycle transitions is not append-only"). `SupportRequest` MUST additionally carry a nullable
`originGroupPlanSubgroupId` ($ref `GroupPlanSubgroup`), alongside the existing nullable `learningPlanId`,
recording that this zorgvraag was raised because a group-level differentiated approach proved insufficient
for this learner — nullable and independent of `learningPlanId`, since a request may originate from a
`GroupPlanSubgroup`, from an existing `LearningPlan`, from both, or from neither.

#### Scenario: Support-chain objects persisted in OpenRegister

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own; covered by LearningPlanSchemasRegisterTest::testTheSupportChainIsPersistedAndADeliberationRecordStaysEditable (phpunit)

- **GIVEN** the learning-plan domain schemas are registered
- **WHEN** a coordinator creates a `SupportRequest`, a `TlvApplication`, and records a `DeliberationRecord`
- **THEN** all three are stored as OpenRegister objects carrying their declared lifecycle, relations,
  calculations, and notification config, and `DeliberationRecord` is not `appendOnly`

#### Scenario: SupportRequest raised from a GroupPlanSubgroup carries its origin, independent of any LearningPlan link

<!-- @e2e exclude covered by GroepsplanRegisterTest::testSupportRequestOriginGroupPlanSubgroupIdIsAdditiveAndIndependent (phpunit) -->

- **GIVEN** a learner with no `LearningPlan` but who is a member of a `GroupPlanSubgroup`
- **WHEN** a coordinator raises a `SupportRequest` for that learner from the subgroup context
- **THEN** the `SupportRequest` is created with `originGroupPlanSubgroupId` set and `learningPlanId` left
  null
- **AND** the request is not blocked by the absence of a `LearningPlan`

### Requirement: SupportRequest raised from the pupil dossier, optionally linked to a LearningPlan

A `SupportRequest` MUST be raisable directly from a pupil's dossier by a coordinator, independently of
whether a `LearningPlan` already exists for that pupil — a zorgvraag can precede the OPP that follows
from it. When a `LearningPlan` exists, the `SupportRequest` MUST link to it; when it does not, the link
field MUST be nullable and the request MUST still be creatable.

#### Scenario: SupportRequest created without a prior LearningPlan

<!-- @e2e exclude covered by GroepsplanRegisterTest::testSupportRequestOriginGroupPlanSubgroupIdIsAdditiveAndIndependent (phpunit) -->

- **GIVEN** a pupil with no existing `LearningPlan`
- **WHEN** a coordinator raises a `SupportRequest` from the pupil's dossier
- **THEN** the `SupportRequest` is created with its `LearningPlan` link left null, and it is not blocked
  by the absence of a plan

#### Scenario: SupportRequest linked to an existing LearningPlan

<!-- @e2e exclude covered by SupportRequestLinksTest::testASupportRequestLinksToTheLearningPlan (phpunit) -->

- **GIVEN** a pupil with an active `LearningPlan`
- **WHEN** a coordinator raises a `SupportRequest` for that pupil
- **THEN** the `SupportRequest` links to the existing `LearningPlan` so its goals/support measures are
  visible as context to the SWV

### Requirement: SWV routing reuses DataExchangeJob and the existing pending-parent-review gate

Submitting a `SupportRequest` MUST auto-queue a `data-exchange` `DataExchangeJob` with `target: swv` and
`scope.schema: support-request`, composing the OSO-format care-request dossier from the `SupportRequest`
plus the linked `LearnerProfile` (and `LearningPlan`, when present) using the same dossier-composition
approach the existing OSO PO→VO overstapdossier uses. The job MUST enter `pending-parent-review` before
the send to the SWV proceeds, identically to the existing OSO gate — this MUST NOT be a new, parallel
lifecycle mechanism. The wire send to the SWV MUST be delegated entirely to an OpenConnector connection
(see `data-exchange` delta below); this spec MUST NOT implement any wire protocol.

#### Scenario: Submitting a SupportRequest queues a gated SWV dossier job

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a `SupportRequest` in `draft` with all required fields set
- **WHEN** the coordinator submits it
- **THEN** the `SupportRequest` moves to `submitted`, a `DataExchangeJob` is auto-queued with
  `target: swv` and `scope.schema: support-request`
- **AND** the job enters `pending-parent-review` before any send to the SWV proceeds

#### Scenario: SupportRequest tracks the routed job through to decision

<!-- @e2e exclude covered by ExchangeGateListenerTest::testTheSwvHandOffSucceeded (phpunit) -->

- **GIVEN** a `DataExchangeJob` for a `SupportRequest` has succeeded
- **WHEN** the SWV's dossier has been delivered
- **THEN** the `SupportRequest` moves to `routed-to-swv`, and subsequent `DeliberationRecord`s and the
  resulting `TlvApplication` reference this `SupportRequest`

### Requirement: TLV decision and validity period are recorded, not adjudicated

`TlvApplication` MUST record the SWV's `decision` (`approved | rejected | conditional`), the requested
arrangement type, the SWV's own case reference, and — once decided — a `validFrom`/`validUntil` validity
period plus a `decisionDocumentRef` OR file attachment. The system MUST NOT implement any logic that
auto-approves, auto-rejects, or predicts the SWV's decision — the SWV is the sole deciding authority; this
spec only records the externally-issued outcome.

#### Scenario: TLV decision recorded with validity period

<!-- @e2e exclude covered by ZorgvraagSwvTlvChainRegisterTest::testTlvApplicationDecideTransitionHasNoAdjudicationGuard (phpunit) -->

- **GIVEN** a `TlvApplication` in `under-review`
- **WHEN** the coordinator records the SWV's decision as `approved` with a `validFrom`/`validUntil` and
  the decision document
- **THEN** the `TlvApplication` moves to `decided`, the validity period and document reference are
  persisted, and no automated approval/rejection logic ran

### Requirement: TLV expiry is a declared calculation trigger, not a PHP TimedJob

`TlvApplication.tlvExpiringSoon` MUST be a declared `x-openregister-calculations` expression evaluated
against `validUntil`, reusing the same declared-calculation-trigger pattern as `attendance`'s threshold
crossings and `certification`'s renewal reminders (ADR-022) — NOT a PHP TimedJob.

#### Scenario: Approaching TLV expiry fires a declared notification

<!-- @e2e exclude covered by ZorgvraagSwvTlvChainRegisterTest::testTlvExpiringSoonCalculationShape and testTlvExpiringSoonNotificationShape (phpunit: the calculation and the idempotent calculatedChange notification are declared on the shipped register; OpenRegister fires them) -->

- **GIVEN** a `TlvApplication` decided `approved` with a `validUntil` date
- **WHEN** the calculated `tlvExpiringSoon` window is entered
- **THEN** a `tlvExpiringSoon` notification fires to the coordinator via the declared notification
  mechanism, idempotency-keyed, with no PHP TimedJob involved

### Requirement: Deliberation records are structured and corrected by a new record

`DeliberationRecord` MUST capture role-tagged `attendees` (at minimum: parent, pupil, municipality,
care-partner, school, swv-coordinator), a `scheduledAt`/`recordedAt`, an `outcome`/recommendation, and a
link to the `SupportRequest`/`TlvApplication` it concerns. Once `recorded`, a correction to a
`DeliberationRecord` MUST be a new record referencing the one it supersedes (`correctsId`), mirroring
`LearningPlanEvaluation`. The schema is not `appendOnly`, because that would refuse the `record`
transition itself; the audit trail keeps each version.

#### Scenario: Deliberation round recorded as immutable
@e2e exclude partly covered by tests/Unit/Settings/ZorgvraagSwvTlvChainRegisterTest.php::testDeliberationRecordAppendOnlyAndRequiredOneOfShape (phpunit: DeliberationRecord is deliberately not appendOnly, it must name a support request or a TLV application, and the `record` transition goes from scheduled to recorded behind the pupil voice guard) and tests/Unit/Lifecycle/PupilVoiceGuardTest.php (the guard). That a correction creates a new record that points at the original through `correctsId` is not asserted by name, and the attendees and outcome are not driven.

<!-- @e2e exclude register declaration; covered by ZorgvraagSwvTlvChainRegisterTest::testDeliberationRecordAppendOnlyAndRequiredOneOfShape (phpunit: the record transition lands in recorded and a correction is a new record) -->

- **GIVEN** a consultation round with parents, the municipality, and a care partner
- **WHEN** the coordinator records the `DeliberationRecord` with attendees and an outcome
- **THEN** the record is persisted and lands in `recorded`, and any later correction creates a new record
  referencing the original rather than mutating it

### Requirement: The pupil's own voice (hoorrecht) is a first-class, non-optional field

`DeliberationRecord` MUST carry a `pupilVoice` field distinct from parent consent — `heard: boolean` plus
a `statementNote`, OR an explicit `waived: true` with a `waiverReason` for the cases where directly
hearing the pupil is not appropriate (e.g. very young children) — per the 2025 Wet versterking positie
ouders en leerlingen in passend onderwijs (insight 1145). A `DeliberationRecord` MUST NOT reach `recorded`
unless `pupilVoice.heard` is true or `pupilVoice.waived` carries a non-empty reason — enforced by a
lifecycle guard, mirroring how `LearningPlanSignatureGuard` blocks `LearningPlan.activate` without the
required signatures.

#### Scenario: Deliberation blocked from recording without pupil voice or a waiver

<!-- @e2e exclude covered by PupilVoiceGuardTest::testBlocksWhenNeitherHeardNorWaivedIsSet, PupilVoiceGuardTest::testAllowsWhenHeardIsTrue, PupilVoiceGuardTest::testAllowsWhenWaivedWithNonEmptyWaiverReason (phpunit) -->

- **GIVEN** a `DeliberationRecord` being finalised with `pupilVoice.heard: false` and no `waived`/
  `waiverReason` set
- **WHEN** the coordinator attempts to transition it to `recorded`
- **THEN** the transition is blocked by the lifecycle guard until `pupilVoice.heard` is set true or a
  `waiverReason` is supplied

#### Scenario: Deliberation records the pupil's own statement independently of parent consent

<!-- @e2e exclude covered by ZorgvraagSwvTlvChainRegisterTest::testPupilVoicePropertyShape (phpunit) -->

- **GIVEN** a `DeliberationRecord` for a pupil old enough to be heard directly
- **WHEN** the pupil is consulted separately from their parents
- **THEN** `pupilVoice.heard` is set true with the pupil's own `statementNote`, distinct from any parent
  `Signature`/consent recorded elsewhere on the chain

### Requirement: Minimal disclosure to the SWV via a field-whitelisting DataMappingProfile

The `DataMappingProfile` used for `target: swv` MUST whitelist only the fields the OSO care-request
dossier schema requires; the full `LearnerProfile`/`LearningPlan`/`SupportRequest` objects MUST NOT be
handed to OpenConnector wholesale. This mirrors the existing `data-exchange` `DataMappingProfile` pattern
and reflects that zorg (care/support) data is the most sensitive category this application handles.

#### Scenario: SWV dossier composition drops non-whitelisted fields

@e2e exclude pure data rule: what the register stores (schema fields, defaults, invariants), no screen of its own

- **GIVEN** a `SupportRequest`'s `DataExchangeJob` for `target: swv` is composed
- **WHEN** the dossier payload is built from `LearnerProfile`/`LearningPlan`/`SupportRequest` data
- **THEN** only fields present in the `swv` `DataMappingProfile` whitelist appear in the payload — no
  field outside that whitelist reaches OpenConnector

### Requirement: Persist GroupPlan, GroupPlanSubgroup, and GroupPlanEvaluation domain objects in OpenRegister

The system MUST persist `GroupPlan`, `GroupPlanSubgroup`, and `GroupPlanEvaluation` as OpenRegister objects.
`GroupPlan` MUST carry `x-openregister-lifecycle` (`draft → active → under-evaluation → closed |
superseded`, identical to the existing `LearningPlan` lifecycle), `x-openregister-relations`
(`GroupPlan`↔`Cohort`, `GroupPlanSubgroup`↔`GroupPlan`, `GroupPlanEvaluation`↔`GroupPlan`), and
`x-openregister-calculations` (`periodEndDue`, mirroring `LearningPlan.nextReviewDue`'s pattern). A
`periodEndReminder` notification MUST be declared via `x-openregister-notifications`, idempotency-keyed,
firing off `GroupPlan.periodEndDate` — reusing the same declared-notification/calculation-trigger machinery
as `LearningPlan.quarterlyReviewReminder`, NOT a PHP `TimedJob` (ADR-022).

#### Scenario: GroupPlan objects persisted with the same lifecycle shape as LearningPlan

<!-- @e2e exclude Pure OpenRegister schema/lifecycle registration; no scholiq DOM surface exercises schema registration itself — verified by reasoning over the register JSON plus PHPUnit schema-validation coverage at apply time. -->

- **GIVEN** the `learning-plan` domain schemas are registered
- **WHEN** a coordinator saves a `GroupPlan` with its subgroups and evaluations
- **THEN** `GroupPlan`, `GroupPlanSubgroup`, and `GroupPlanEvaluation` are stored as OpenRegister objects
  carrying the declared lifecycle, relations, and calculation config
- **AND** `GroupPlan.lifecycle` starts `draft` and follows `draft → active → under-evaluation → closed |
  superseded`

#### Scenario: Period-end reminder is a declared notification, not a TimedJob

<!-- @e2e exclude Declared-notification trigger behaviour is backend/lifecycle logic with no DOM surface; verified by PHPUnit at apply time, mirroring the existing quarterlyReviewReminder coverage. -->

- **GIVEN** an active `GroupPlan` with a `periodEndDate` set
- **WHEN** `periodEndDate` arrives
- **THEN** a `periodEndReminder` notification fires to the `coordinatorId` via the declared notification
  mechanism, idempotency-keyed so a re-tick does not double-fire, with no PHP `TimedJob` involved

### Requirement: GroupPlan's results analysis references existing grade/assessment evidence, not a duplicate results schema

`GroupPlan.resultsAnalysis` MUST be a narrative plus `evidenceRefs` — an array of UUIDs of existing
evidence objects (`GradeEntry`, `AssessmentResult`, `FinalGrade`, or a prior `GroupPlanEvaluation`) the
analysis is based on, following the exact pattern already established by
`LearningPlan.goals[].evidenceRefs`. The system MUST NOT introduce a Cito/LVS-specific results schema in
this change: no such schema exists anywhere in the register at the time of this change, and importing
actual Cito/LVS toets scores is out of scope here — it is a follow-up `data-exchange`/`openconnector`
connector that would land scores as ordinary `GradeEntry` rows (`sourceKind`), reusable by this same
`evidenceRefs` mechanism without any schema change to `GroupPlan`.

#### Scenario: Results analysis references existing GradeEntry/AssessmentResult evidence

<!-- @e2e exclude Reference-array persistence with no cross-schema validation logic beyond the existing evidenceRefs pattern; no new DOM surface beyond the standard object-list/data widgets already covered by the frontend requirement below. -->

- **GIVEN** a `Cohort` with published `GradeEntry`s and `AssessmentResult`s for its learners
- **WHEN** a teacher creates a `GroupPlan` for that cohort and records a `resultsAnalysis`
- **THEN** the `evidenceRefs` array stores UUIDs of the referenced `GradeEntry`/`AssessmentResult`/
  `FinalGrade` objects
- **AND** no new results/toets schema is created — the existing objects are referenced, not re-entered

#### Scenario: No Cito/LVS import exists yet — analysis degrades to the generic evidence reference, not a blocked create

<!-- @e2e exclude Absence-of-a-feature assertion with no behaviour to drive through the DOM; verified by the repo-wide grep recorded in proposal.md "Why" and re-checked at apply time. -->

- **GIVEN** a school whose Cito/LVS toets results have not been imported into Scholiq (no import path
  exists at the time of this change)
- **WHEN** a teacher creates a `GroupPlan`'s `resultsAnalysis`
- **THEN** the analysis MAY still be recorded, referencing whatever `GradeEntry`/`AssessmentResult`
  evidence already exists, or as narrative-only with an empty `evidenceRefs`
- **AND** the `GroupPlan` creation is NOT blocked on a Cito/LVS import that does not exist

### Requirement: GroupPlanSubgroup differentiates instructieniveau and links to, without duplicating, LearningPlan and SupportRequest

`GroupPlanSubgroup` MUST carry `learnerIds` (array of Nextcloud user IDs, same convention as
`Cohort.learnerIds`), `instructieniveau` (`intensief | basis | verdiept | custom`), a `differentiatedGoal`,
an `approach`, and an `intendedOutcome`. The system MUST NOT store a denormalised link from
`GroupPlanSubgroup` to a learner's `LearningPlan` or `SupportRequest` — a learner already carries both via
their own `learnerId`; `GroupPlanSubgroup` MUST instead be resolvable to those objects at read time via a
learner-ID lookup (see the frontend requirement below for the endpoint this requires, since the
manifest's equality-only filter DSL cannot express an array-membership match against `learnerIds`).

#### Scenario: A subgroup member's existing LearningPlan is surfaced without a duplicate field

<!-- @e2e tests/e2e/spec-coverage/groepsplan.spec.ts -->

- **GIVEN** a `GroupPlanSubgroup` with `instructieniveau: intensief` whose `learnerIds` includes a learner
  who already has an `active` `LearningPlan`
- **WHEN** a coordinator opens the `GroupPlanSubgroup` detail page
- **THEN** that learner's active `LearningPlan` is shown as context
- **AND** `GroupPlanSubgroup`'s own schema carries no `learningPlanId`/`learningPlanIds` field — the link is
  resolved, not stored

#### Scenario: Insufficient group-level differentiation escalates to a SupportRequest, linked back to its origin

<!-- @e2e exclude covered by SupportRequestLinksTest::testARequestFromASubgroupIsListedOnThatSubgroupsPage (phpunit) -->

- **GIVEN** a learner in a `GroupPlanSubgroup` for whom the subgroup's differentiated approach is judged
  insufficient
- **WHEN** a coordinator raises a `SupportRequest` for that learner from the subgroup context
- **THEN** the `SupportRequest` is created with `originGroupPlanSubgroupId` set to that `GroupPlanSubgroup`
- **AND** the `GroupPlanSubgroup` detail page can list SupportRequests raised from it via a standard
  equality-filtered object-list widget (`originGroupPlanSubgroupId: @objectId`) — no schema change to
  `GroupPlanSubgroup` itself

### Requirement: GroupPlanEvaluation closes the HGW cycle and the next period's plan supersedes the prior one

`GroupPlanEvaluation` MUST record, at period end, a per-subgroup `outcomes` array (`subgroupId`, `outcome`:
`met | partially-met | not-met`, narrative) plus an overall narrative, `evaluatedBy`, and `evaluatedAt`.
Starting the next period's `GroupPlan` MUST reuse `GroupPlan.supersedesId` (the same version-chain field
`LearningPlan` already has) to link forward from the prior period's plan — the system MUST NOT introduce a
second, forward-pointing "seeds next plan" field on `GroupPlanEvaluation`; the new period's `GroupPlan`
typically references the prior plan's final `GroupPlanEvaluation` in its own `resultsAnalysis.evidenceRefs`
instead.

#### Scenario: Evaluating a GroupPlan records a per-subgroup outcome

<!-- @e2e exclude Pure object-create/lifecycle-transition behaviour, no new DOM interaction beyond the standard object-list/data widgets already exercised by the frontend requirement's e2e scenario. -->

- **GIVEN** an active `GroupPlan` with two `GroupPlanSubgroup`s, moved to `under-evaluation`
- **WHEN** a coordinator records a `GroupPlanEvaluation` with an `outcome` for each subgroup
- **THEN** the `GroupPlanEvaluation` persists the per-subgroup outcomes and overall narrative
- **AND** the `GroupPlan` can transition to `closed`

#### Scenario: A new period's GroupPlan supersedes the prior one and can cite its evaluation as evidence

<!-- @e2e exclude Version-chain assertion identical in shape to LearningPlan.supersedesId, already the established pattern; no new DOM surface. -->

- **GIVEN** a `closed` `GroupPlan` for a cohort/subject/period with a recorded `GroupPlanEvaluation`
- **WHEN** a coordinator creates the next period's `GroupPlan` for the same cohort/subject
- **THEN** the new `GroupPlan.supersedesId` references the prior plan
- **AND** the new plan's `resultsAnalysis.evidenceRefs` MAY include the prior plan's
  `GroupPlanEvaluation` UUID as analysis evidence

### Requirement: GroupPlan frontend is declarative, with the cross-schema learner lookup behind a staff-only endpoint

Frontend MUST be declarative: `src/manifest.json` index+detail pages for `GroupPlan`/`GroupPlanSubgroup`/
`GroupPlanEvaluation`, following the same page-and-sub-object-list-widget convention already used by
`LearningPlan`/`LearningPlanEvaluation`/`Signature`. The learner context of a subgroup MUST be a declared
`type: "detail"` page (`GroupPlanSubgroupLearnerContext`, route `/group-plans/subgroups/:id/learner-context`) that reads one
record from `GET /api/group-plan-subgroups/{id}/learner-context` (`entitySource: "endpoint"`) and lists each
member learner with their active `LearningPlan` (if any), the one lookup the manifest's equality-only
`object-list` filter DSL cannot express, since `learnerIds` is a multi-value array. The endpoint MUST be
readable by staff only (admin and teacher views) and MUST answer 404 for an unknown subgroup. The `GroupPlanSubgroup`
detail page MUST open it from a "Learner context" header action. There MUST be no PHP CRUD controller for the schemas.

#### Scenario: Pages are manifest-declared; the one array-membership lookup uses a staff-only endpoint

<!-- @e2e tests/e2e/spec-coverage/groepsplan.spec.ts -->

- **GIVEN** the `learning-plan` frontend is configured
- **WHEN** the app renders `GroupPlan`/`GroupPlanSubgroup`/`GroupPlanEvaluation` index and detail screens
- **THEN** index/detail pages come from `src/manifest.json`
- **AND** the `GroupPlanSubgroup` learner context is a declared detail page over the learner-context endpoint, with no page component of its own
- **AND** there is no PHP CRUD controller for any of the three new schemas

#### Scenario: A reader who is not staff is refused
<!-- @e2e exclude covered by tests/Unit/Controller/SubgroupLearnerContextControllerTest.php (composer test:unit) -->

- **GIVEN** a signed-in user whose learniq views hold neither `admin` nor `teacher`
- **WHEN** they request the learner context of a subgroup
- **THEN** the answer is 403, and 404 when the subgroup does not exist

### Requirement: LearningPlan declares a materialised six-week activation clock

`LearningPlan` MUST carry a nullable `sixWeekDeadline` (date), coordinator-set at plan creation, and
a materialised `isOverdueForActivation` boolean calculation (`true` when `lifecycle` is `draft` AND
`sixWeekDeadline` is set AND has passed `@now`), mirroring `TlvApplication.tlvExpiringSoon`'s
declared-calculation idiom (a `dateDiff`/`now` expression, not a PHP TimedJob). A
`sixWeekDeadlineApproaching` declared notification (`scheduled` trigger, filtered to
`lifecycle: draft` with `sixWeekDeadline` within 7 days) MUST reach the plan's `coordinatorId`, the
same shape `TlvApplication`'s own expiry notification already uses.

#### Scenario: isOverdueForActivation is true once the deadline has passed on a still-draft plan

<!-- @e2e exclude Pure OpenRegister calculation expression; no scholiq DOM surface for the calculation itself, verified by reasoning over the register JSON mirroring TlvApplicationRegisterTest's established pattern for tlvExpiringSoon. -->

- **GIVEN** a `LearningPlan` in `draft` with `sixWeekDeadline` set to a date in the past
- **WHEN** `isOverdueForActivation` is evaluated
- **THEN** it is `true`

#### Scenario: isOverdueForActivation is false once the plan has activated, regardless of the deadline

<!-- @e2e exclude Pure calculation expression; same scope as above. -->

- **GIVEN** a `LearningPlan` with `sixWeekDeadline` in the past that has since transitioned to
  `active`
- **WHEN** `isOverdueForActivation` is evaluated
- **THEN** it is `false`

### Requirement: LearningPlan declares OPP uitstroombestemming and a tracked growth bandwidth

`LearningPlan` MUST carry a nullable `uitstroombestemming` (string) and a nullable
`outflowBandwidth` object (`lowerVaardigheidsscore`, `upperVaardigheidsscore`, `scale`), plus a
`trackedGrowth[]` array of dated vaardigheidsscore entries a coordinator logs against that band
(each: `recordedAt`, `vaardigheidsscore`), extending the existing OPP (`kind: opp`) shape
additively — both fields are independent of `sixWeekDeadline`/`isOverdueForActivation` above.

#### Scenario: A tracked growth entry persists against the declared bandwidth

<!-- @e2e exclude Pure schema/array persistence; no scholiq DOM surface beyond the generic manifest form's array widget, covered by PHPUnit CareAndSupportIndexRegisterTest. -->

- **GIVEN** a `LearningPlan` (`kind: opp`) with `outflowBandwidth` set to a lower/upper
  vaardigheidsscore pair
- **WHEN** a coordinator appends a `trackedGrowth[]` entry
- **THEN** the entry persists with its `recordedAt` and `vaardigheidsscore`, independent of the
  plan's `lifecycle` state

### Requirement: ObservationInstrument records structured kleuter leerlijn observations

The system MUST persist `ObservationInstrument` as an OpenRegister object: `learnerId`,
`academicYear`, `period`, `entries[]` (each: `leerlijn` — one of `taal`, `rekenen`,
`sociaal-emotioneel`, `motoriek`, `spel`, `leren-leren` — `observedAt`, `level` — one of the four
IEP-documented kleuter-scale values `toont-geen-interesse`, `is-aan-het-ontdekken`,
`kan-het-met-hulp`, `kan-het-zelfstandig` — `observedBy`, and a nullable `note`), `tenant_id`, and a
`lifecycle` of `active`/`archived`.

#### Scenario: An ObservationInstrument persists one entry per leerlijn per observation moment

<!-- @e2e exclude Pure OpenRegister schema persistence; no scholiq DOM surface for schema registration itself, covered by CareAndSupportIndexRegisterTest mirroring the established `*RegisterTest` convention. -->

- **GIVEN** the `care-and-support-index` schemas are registered
- **WHEN** an `ObservationInstrument` is created for a learner with one entry per each of the six
  leerlijnen, each carrying a distinct `level` value
- **THEN** it persists as a valid OpenRegister object with all six entries intact

### Requirement: Trajectory tracks a bovenschoolse-voorziening placement lifecycle, with an append-only status log

The system MUST persist `Trajectory` (`learnerId`, nullable `supportRequestId` — `$ref
SupportRequest`, extending its existing pattern rather than duplicating it — `voorzieningType`,
`referredAt`, `tenant_id`) with `x-openregister-lifecycle` `referral → preparation → scheduled →
running → stopped`, and `TrajectoryStatusUpdate` (`trajectoryId`, `recordedAt`, `recordedBy`,
`note`) as `appendOnly: true`, mirroring `LearningPlanEvaluation`/`DeliberationRecord`'s
append-only review-log precedent (ADR-008).

#### Scenario: A Trajectory moves through its full lifecycle with a status update at each stage

<!-- @e2e exclude Pure OpenRegister lifecycle/appendOnly persistence; no scholiq DOM surface for the transitions themselves, covered by CareAndSupportIndexRegisterTest asserting the declared transition table and TrajectoryStatusUpdate's appendOnly flag. -->

- **GIVEN** a `Trajectory` created in `referral`
- **WHEN** it transitions `referral → preparation → scheduled → running → stopped`, with one
  `TrajectoryStatusUpdate` recorded at each transition
- **THEN** every transition succeeds in declared order and every `TrajectoryStatusUpdate` remains
  immutable (`appendOnly: true`)

### Requirement: A care-team lens surfaces pupils in support without a duplicate index page

`LearningPlans` MUST declare `columns` for the learner, `kind`, `coordinatorId`, `lifecycle`, and
`nextReviewAt` (reusing the already-shipped `nextReviewDue` materialised calculation, per the
existing `learning-plan` spec's own "Persist LearningPlan domain objects" requirement). A
`CareTeamOverviewMenu` nav entry MUST deep-link to the same `LearningPlans` route with a
`lifecycle: "active"` `menu[].query` preset — the manifest v2 schema's own documented mechanism
("deep-links a nav entry to a pre-filtered index page") — rather than declaring a second `type:
"index"` page over `learning-plan`, per ADR-097 Decision 5 ("a second index over an already-indexed
schema is a role lens, not a page") and its enforcing ratchet, gate-68 `duplicate-index-pages`.

#### Scenario: LearningPlans carries the care-team-relevant columns, with no duplicate index page

<!-- @e2e exclude Declarative manifest column/menu-query addition, no new component behaviour to exercise; verified by reasoning over the built effective manifest (build_effective_manifest.js) and gate-68 duplicate-index-pages, mirroring how report-card-templates verified its own new manifest pages. -->

- **GIVEN** the manifest is built
- **WHEN** `LearningPlans` is inspected
- **THEN** its `columns` include the learner, `kind`, `coordinatorId`, `lifecycle`, and
  `nextReviewAt`
- **AND** `CareTeamOverviewMenu` routes to `LearningPlans` with `query: {lifecycle: "active"}`, and
  no second `type: "index"` page exists over the `learning-plan` schema (gate-68 reports 0
  findings)

### Requirement: Differentiation forms speak of support needs, level and goal
The teacher-facing titles and property descriptions of `GroupPlan`, `GroupPlanSubgroup`, `SupportRequest` and `ExamAccommodation` MUST describe differentiation by level, goal, time or material and the recording of support needs, in plain sentences without engineering rationale. Engineering rationale MUST live in the property's `x-notes`, which the form does not show. Every rewritten title and description MUST have an English catalogue key and a Dutch value.

#### Scenario: A teacher fills in a subgroup

<!-- @e2e exclude covered by SupportNeedsVocabularyTest::testTheDifferentiationFormsReadPlainly (phpunit: the subgroup's title and its approach description, each with a Dutch value) -->
- **GIVEN** a Dutch-language teacher chooses "Subgroep toevoegen" on a group plan
- **WHEN** the form renders
- **THEN** the title reads "Subgroep" and the field "Aanpak" explains, in Dutch, how the group is taught to reach its goal

#### Scenario: Engineering notes stay out of the form

<!-- @e2e exclude covered by SupportNeedsVocabularyTest::testTheDifferentiationFormsReadPlainly (phpunit) -->
- **GIVEN** the `GroupPlan.supersedesId` property
- **WHEN** its description is read
- **THEN** it is one plain sentence, and the version-chain rationale sits in `x-notes`

### Requirement: Style-matching wording never reaches a product surface
A unit test MUST scan `lib/`, `src/`, `templates/`, `appinfo/`, `docs/`, `openspec/specs/` and `l10n/en.json` and `l10n/nl.json` for wording that claims pupils have fixed styles of learning to match, in English and Dutch, and MUST fail naming each file and line with a hit.

#### Scenario: Someone adds a style field

<!-- @e2e exclude covered by SupportNeedsVocabularyTest::testNoProductSurfaceCarriesStyleMatchingWording and ::testTheMatcherCatchesTheWordingAndNothingElse (phpunit) -->
- **GIVEN** a change that adds a property described as the pupil's preferred style of learning using the forbidden wording
- **WHEN** the unit tests run
- **THEN** the scan test fails and names the register file and line

### Requirement: Settings explain the evidence once
The AI features section in Settings MUST show one note that Learniq does not profile how a pupil prefers to learn, that research finds no benefit in matching lessons to such a profile, and that teachers differentiate by level, goal, time and material and record support needs instead.

#### Scenario: An administrator reads the AI section
- **GIVEN** an administrator opens Learniq settings
- **WHEN** the AI features section renders
- **THEN** the note is shown with the NRO Kennisrotonde reference
- @e2e exclude covered by SupportNeedsVocabularyTest::testSettingsCarryTheEvidenceNote (phpunit: the settings view carries the note with NRO Kennisrotonde)

### Requirement: Parent co-signs are verified against the learner's profile found on ncUserId

Activating a LearningPlan MUST apply the required signer roles of its template, where the template is found by its id. A `parent` signature MUST count only when its signer is in the `parentIds` of the learner's LearnerProfile, found on `ncUserId`. The profile lookup MUST NOT depend on the signer's own read access to LearnerProfile.

#### Scenario: A co-sign by the learner's parent activates the plan

<!-- @e2e exclude covered by LearningPlanSignatureGuardTest::testACoSignByAParentOnTheLearnersProfileActivatesThePlan (phpunit) -->

- **GIVEN** a template requiring a `teacher` and a `parent` signature
- **AND** signatures by the teacher and by `ouder-001`, who is on the learner's profile
- **WHEN** the plan is activated
- **THEN** the guard allows it

#### Scenario: A co-sign by another pupil's parent is refused

<!-- @e2e exclude covered by LearningPlanSignatureGuardTest::testACoSignByAParentOfAnotherLearnerIsRefused (phpunit) -->

- **GIVEN** the same template and a `parent` signature by `ouder-099`, who is not on the learner's profile
- **WHEN** the plan is activated
- **THEN** the guard refuses it

#### Scenario: A plan without the required signatures stays in draft

<!-- @e2e exclude covered by LearningPlanSignatureGuardTest::testAPlanWithoutSignaturesStaysInDraftWhenTheTemplateRequiresThem (phpunit) -->

- **GIVEN** a template requiring signatures and no signatures on the plan
- **WHEN** the plan is activated
- **THEN** the guard refuses it

### Requirement: A signature is recorded by the server in a role the signer holds

A Signature on a LearningPlan and a PokSignature on a work placement agreement MUST be written by learniq's sign endpoint (`POST /api/sign/{learning-plan|placement-agreement}/{id}`), never by the browser. The server MUST set `signerId` from the session, `signedAt` from its own clock, `subjectVersion` and `tenant_id` from the signed record, and MUST refuse a role the signer does not hold on that record: `learner`, `coordinator` and `student` come from the record, `parent` from the learner's `LearnerProfile.parentIds`, `teacher` from the `instructors` group, `school` from the placement's school coach or the `coordinators` group. Both signature schemas MUST deny direct creation. A signature MUST carry an affirmed typed or drawn capture, and the same signer MUST NOT sign the same version twice in the same role.

#### Scenario: The coordinator signs a learning plan

<!-- @e2e exclude covered by SigningServiceTest::testTheCoordinatorSignsAndTheServerSetsTheFacts (phpunit) -->

- **GIVEN** a draft learning plan whose `coordinatorId` is the signed-in user
- **WHEN** they sign it with a typed signature and the affirmation
- **THEN** a Signature is recorded with `signerRole: coordinator`, their user id, the server's time and the plan's version and tenant

#### Scenario: A role the signer does not hold is refused

<!-- @e2e exclude covered by SigningServiceTest::testARoleTheSignerDoesNotHoldIsRefused (phpunit) -->

- **GIVEN** a draft learning plan on which the signed-in user is neither learner nor coordinator, nor a listed parent, nor in `instructors`
- **WHEN** they ask to sign it as `coordinator`
- **THEN** the endpoint answers 403 and no Signature is recorded

#### Scenario: A listed parent signs a work placement agreement
<!-- @e2e exclude covered by SigningServiceTest::testTheRolesOnAnAgreementAndAParentSigning (phpunit) -->

- **GIVEN** an agreement awaiting signatures for a student whose learner profile lists the signed-in user in `parentIds`
- **WHEN** they sign it as `parent`
- **THEN** a PokSignature with `signerRole: parent` is recorded for that version

#### Scenario: A signature cannot be created through the objects API

<!-- @e2e exclude covered by SigningServiceTest::testTheSignatureSchemasDenyDirectCreation (phpunit: both schemas declare an authorization block with no group allowed to create) -->

- **GIVEN** a user who is not an administrator
- **WHEN** they create a Signature or PokSignature through OpenRegister's objects API
- **THEN** OpenRegister refuses the creation

### Requirement: A learning plan starts from a template for its kind

A `LearningPlanTemplate` MUST carry a `kind` (`opp`, `handelingsplan`, `iep`, `pdp`, `idp` or `generic`), its sections, goal domains, required signer roles and a default review cadence. Only an `active` template MUST be offered. A plan made from a template MUST carry its `templateId` and the template's kind.

#### Scenario: A coordinator starts a plan from a template

<!-- @e2e exclude a save-time copy with no screen of its own; proven by tests/Unit/Listener/LearningPlanTemplateStampTest.php (testAPlanFromAnActiveTemplateTakesItsKindAndSections: kind opp and three sections; testSectionsTheCoordinatorAlreadyGaveAreKept; testAnEditNeverRestampsThePlan) (phpunit) -->

- **GIVEN** an active template of kind `opp` with three sections
- **WHEN** a coordinator creates a learning plan for a learner from that template
- **THEN** the plan names the template, has kind `opp` and opens with the three sections

### Requirement: A learning plan is evaluated on its agreed date and the outcome is recorded

A `LearningPlanEvaluation` MUST record the plan, the date and who evaluated, the outcome per goal, a narrative and the next review date. Its `record` transition (`draft` to `recorded`) MUST apply the goal outcomes to the plan's goals.

#### Scenario: A coordinator records the evaluation

<!-- @e2e exclude server-side transition listener; covered by LearningPlanEvaluationHandlerTest::testOutcomesAndNextReviewAreSaved and LearningPlanEvaluationOutcomesTest::testOnlyAMappedDifferentStatusChangesAGoal (phpunit) -->

- **GIVEN** an active plan with two goals and a review date of today
- **WHEN** the coordinator records an evaluation with "achieved" for the first goal and "partly achieved" for the second
- **THEN** the evaluation is `recorded` and the plan's goals carry those outcomes

### Requirement: A coordinator writes a plan of a chosen kind for a named learner and it shows on that learner

A coordinator MUST be able to create a `LearningPlan` with a `kind` (`opp`, `handelingsplan`, `iep`, `pdp`, `idp` or `generic`), the learner's user id in `learnerId` and themselves as `coordinatorId`. The learner's profile page MUST list that plan in its learning plans panel, with its kind, period and next review date, and open the plan from the row.

#### Scenario: A coordinator writes an action plan for a pupil

<!-- @e2e exclude register and manifest declaration; covered by LearningPlanActionPlanTest::testAnActionPlanIsADraftNamingLearnerAndCoordinator and ::testThePupilsProfileListsThePlanAndOpensIt (phpunit) -->

- **GIVEN** a learner profile for the pupil "leerling-001"
- **WHEN** a coordinator creates a learning plan of kind `handelingsplan` with `learnerId` "leerling-001"
- **THEN** the plan is stored as `draft` with kind `handelingsplan`, and the coordinator is its `coordinatorId`
- **AND** the learning plans panel on that pupil's profile page lists the plan, and choosing the row opens it

### Requirement: A user opens a plan's earlier versions and sees what changed between them

A learning plan MUST show its version number and link to the version it replaces (`supersedesId`), so a user can walk back through every earlier version. A user MUST be able to see what changed between a version and the one it replaces.

#### Scenario: A coordinator opens the previous version of a plan

<!-- @e2e tests/e2e/learning-plan-previous-version.spec.ts ('"Replaces" opens version 1 with its own goals and measures') -->

- **GIVEN** an active learning plan at version 2 that replaces version 1
- **WHEN** a coordinator opens version 2 and chooses "Replaces" in its versions panel
- **THEN** version 1 opens, read only, with its own goals, support measures and signatures

#### Scenario: A coordinator sees what changed between two versions

<!-- @e2e exclude covered by tests/unit-js/planVersionChanges.test.mjs 'a changed goal and an added support measure are shown, and nothing else' (node unit test, npm run test:js-unit) -->

- **GIVEN** version 2 of a plan changed one goal and added one support measure compared with version 1
- **WHEN** a coordinator asks what changed between version 2 and version 1
- **THEN** the changed goal and the added support measure are shown, and nothing else

### Requirement: The learner's own signature is required and counted when the template asks for it

When a plan's template lists `learner` in `requiredSignerRoles`, activating the plan MUST require a `Signature` with `signerRole: learner` on that version. The sign endpoint MUST grant the `learner` role only to the user whose id is the plan's `learnerId`.

#### Scenario: A plan waits for the learner's own signature

<!-- @e2e exclude covered by LearningPlanSignatureGuardTest::testAPlanWaitsForTheLearnersOwnSignature (phpunit) -->

- **GIVEN** a template requiring `learner`, `parent` and `coordinator`, and a plan signed by the parent and the coordinator only
- **WHEN** the coordinator activates the plan
- **THEN** `LearningPlanSignatureGuard` refuses it and the plan stays `draft`

#### Scenario: The learner signs and the plan can activate

<!-- @e2e exclude covered by LearningPlanSignatureGuardTest::testTheLearnersSignatureIsCounted (phpunit) -->

- **GIVEN** the same plan, and the learner whose user id is the plan's `learnerId` signs it as `learner`
- **WHEN** the coordinator activates the plan
- **THEN** the guard counts the learner's signature and the plan becomes `active`

#### Scenario: Someone else cannot sign as the learner

<!-- @e2e exclude covered by SigningServiceTest::testSomeoneElseCannotSignAsTheLearner (phpunit) -->

- **GIVEN** a signed-in user who is not the plan's learner
- **WHEN** they ask to sign the plan as `learner`
- **THEN** the sign endpoint answers 403 and no Signature is recorded

### Requirement: A coordinator plans a class in ability subgroups with learners assigned to each

A coordinator MUST be able to make a `GroupPlan` for a cohort and subject, and add `GroupPlanSubgroup`s to it. Each subgroup MUST carry a name, an instruction level (`intensief`, `basis`, `verdiept` or `custom`), a goal and an approach, and the learners assigned to it in `learnerIds`. The group plan's page MUST list its subgroups.

#### Scenario: A teacher splits a class into three groups

<!-- @e2e exclude covered by GroupPlanSubgroupRegisterTest::testATeacherSplitsAClassIntoThreeGroups, GroupPlanSubgroupRegisterTest::testThePagesListTheSubgroupsAndShowEach (phpunit) -->

- **GIVEN** a group plan for cohort "Groep 6" and subject "Rekenen"
- **WHEN** the coordinator adds the subgroups "Verlengde instructie" (`intensief`), "Basis" (`basis`) and "Plusgroep" (`verdiept`), each with its own goal, approach and learners
- **THEN** the group plan's page lists the three subgroups
- **AND** each subgroup's page shows its instruction level, goal, approach and its learners

### Requirement: A TLV application is made for a support request and points back to it

Every `TlvApplication` MUST name the `SupportRequest` it comes from in `supportRequestId`, and MUST NOT be saved without it. The support request's page MUST list the TLV applications that point to it and count them.

#### Scenario: A coordinator applies for extra support from a support request

<!-- @e2e exclude covered by SupportRequestLinksTest::testATlvApplicationIsListedOnItsSupportRequestsPage (phpunit) -->

- **GIVEN** a submitted support request for a pupil
- **WHEN** a coordinator creates a TLV application with arrangement type and that support request as `supportRequestId`
- **THEN** the TLV application is stored with that `supportRequestId`
- **AND** the support request's page lists it under TLV applications with its arrangement and decision

#### Scenario: A TLV application without a support request is refused

<!-- @e2e exclude covered by SupportRequestAndVisitReportRegisterTest::testATlvApplicationWithoutASupportRequestIsRefused (phpunit) -->

- **GIVEN** a coordinator creating a TLV application
- **WHEN** they save it without a `supportRequestId`
- **THEN** the save is refused because the field is required

## Standards

Schema.org `EducationalOccupationalProgram` (loosely) — there is no clean schema.org type, so the canonical form is OpenRegister-native; NL Wet Passend Onderwijs / OPP sector templates as a `LearningPlan` profile; eIDAS / DigiD assurance levels for the signing strength.

## Data Model

All in OpenRegister. New: `LearningPlan`, `LearningPlanEvaluation`, `Signature`, `LearningPlanTemplate`. Consumes: `AssessmentResult`, `GradeEntry`, `AttendanceRecord` (as evidence). No PHP service classes — fully declarative; the only seam is whatever the DigiD signing flow needs, which lives outside scholiq. See `docs/ARCHITECTURE.md`.

## Out of Scope

- The DigiD / eIDAS authentication handshake itself (openconnector / NC auth — see `data-exchange`).
- Sector-wide OPP analytics (launchpad).
- Auto-generation of goals from assessment results (would be an `AiFeature` registration).
- The samenwerkingsverband (SWV) zorgvraag/deliberation/TLV chain itself is now IN scope — see `SupportRequest`,
  `TlvApplication`, `DeliberationRecord` above (`openspec/changes/zorgvraag-swv-tlv-chain`). Still out of scope:
  the SWV's own funding/bekostiging administration for an issued arrangement (Scholiq records the TLV decision,
  it does not administer the resulting funding flow), any TLV adjudication/decision-support logic (the SWV is
  the sole deciding authority — see design.md "TLV decision recorded, never adjudicated"), and a
  `portal-contribution` provider surfacing this chain to parents/pupils (deferred to a follow-up).
