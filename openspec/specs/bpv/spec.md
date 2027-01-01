# bpv Specification

## Purpose
Run a work placement (beroepspraktijkvorming, BPV) from a verified training company to a signed practice agreement. Assessments per work process become grades, visit reports link to the learner's dossier, and the workplace trainer follows along through the portal.

## Requirements

### Requirement: Persist BPV domain objects in OpenRegister
The system MUST persist `Praktijkopleider`, `BpvPlacement`, `Praktijkovereenkomst`, `PokSignature`, `WerkprocesAssessment`, `BpvVisitReport` as OpenRegister objects with `x-openregister-lifecycle` (`BpvPlacement`: proposed → sbb-verification-pending → confirmed → active → completed | terminated; `Praktijkovereenkomst`: draft → pending-signatures → active → completed | terminated; `WerkprocesAssessment`: draft → submitted → confirmed; `BpvVisitReport`: draft → finalized), relations expressed as `$ref` UUID properties (`BpvPlacement`↔`Praktijkopleider`/`LearnerProfile`/`CurriculumPlan`, `Praktijkovereenkomst`↔`BpvPlacement`, `PokSignature`↔`Praktijkovereenkomst`, `WerkprocesAssessment`↔`BpvPlacement`/`CurriculumPlan`, `BpvVisitReport`↔`BpvPlacement`/`LearnerProfile`), and `x-openregister-calculations` (`Praktijkovereenkomst.isFullySigned`, `BpvVisitReport.nextVisitDue`).

#### Scenario: BPV objects persisted in OpenRegister

<!-- @e2e exclude covered by BpvRegisterDeclarationTest::testEveryBpvObjectIsDeclaredWithItsLifecycleRelationsAndCalculations (phpunit) -->
- **GIVEN** the BPV domain schemas are registered
- **WHEN** a coordinator creates a `BpvPlacement`, its `Praktijkovereenkomst` with `PokSignature`s, a `WerkprocesAssessment`, and a `BpvVisitReport`
- **THEN** each is stored as an OpenRegister object carrying its declared lifecycle, `$ref`-based relations, and calculations

### Requirement: BpvPlacement confirmation is gated on verified leerbedrijf status
`BpvPlacement` MUST NOT transition to `confirmed` unless `leerbedrijfVerification.status` is `verified`, enforced by a lifecycle guard (`BpvConfirmationGuard`, an ADR-031 PHP exception).

#### Scenario: Confirmation blocked until the leerbedrijf is verified

<!-- @e2e exclude covered by BpvConfirmationGuardTest::testNonVerifiedStatusesBlockConfirm, BpvConfirmationGuardTest::testVerifiedStatusAllowsConfirm (phpunit) -->

- **GIVEN** a `BpvPlacement` with `leerbedrijfVerification.status` of `unverified`, `pending`, `rejected`, or `expired`
- **WHEN** a coordinator attempts the `confirm` transition
- **THEN** `BpvConfirmationGuard` blocks it
- **AND** once a verification result of `verified` is recorded, the `confirm` transition succeeds

### Requirement: Leerbedrijf verification is a pluggable provider
The SBB erkend-leerbedrijf check MUST be a declared `leerbedrijfVerification.provider` config on `BpvPlacement` resolving to `ProvidesLeerbedrijfVerification`. learniq MUST ship exactly one provider, `IntegriqLeerbedrijfVerification`, which delegates the lookup to integriq and implements no SBB wire protocol itself. Another provider MAY be configured in its place. Without integriq the app MUST still work: the check ends `pending` and the placement cannot confirm, not break.

#### Scenario: Verification resolves to a pluggable provider without a bundled adapter

<!-- @e2e exclude covered by BpvLeerbedrijfVerificationHandlerTest::testConfiguredProviderWritesVerifiedResultBack, ProvidesLeerbedrijfVerificationTest::testOnlyTheIntegriqProviderShipsInTheApp (phpunit) -->

- **GIVEN** a `BpvPlacement` with a `leerbedrijfVerification.provider` config naming a custom adapter
- **WHEN** the config resolves the provider through `ProvidesLeerbedrijfVerification`
- **THEN** the configured adapter returns the verification result and no SBB wire protocol is implemented inside learniq itself

#### Scenario: The integriq provider is the default

<!-- @e2e exclude covered by BpvLeerbedrijfVerificationHandlerTest::testWithoutANamedProviderTheIntegriqProviderChecksAndFailsClosed (phpunit) -->

- **GIVEN** a `BpvPlacement` with no provider configured
- **WHEN** the `checkLeerbedrijf` action runs
- **THEN** `IntegriqLeerbedrijfVerification` handles the check

### Requirement: Three-party POK signing reuses the Signature pattern via PokSignature

`Praktijkovereenkomst` signing MUST use a `PokSignature` schema shaped identically to the `learning-plan` `Signature` schema (`subjectId`, `subjectVersion`, `signerId`, `signerRole`, `signedAt`, `assuranceLevel`, `method`, `evidenceRef`, append-only), with `signerRole` restricted to `student | school | praktijkopleider | parent`. `parent` is a parent or guardian of a student who is under 18, signing next to the student. The existing `Signature` schema MUST NOT be widened (its `subjectId` is hard-`$ref`'d to `LearningPlan`; widening it to a polymorphic subject would violate the fleet's single-schema relation-dialect rule).

#### Scenario: A POK version requires all three roles signed

<!-- @e2e exclude covered by BpvRegisterDeclarationTest::testASignatureIsAppendOnlyAndNamesItsVersionAndRole, PokActivationGuardTest::testAllThreeRolesSignedAllowsActivation (phpunit) -->
- **GIVEN** a `Praktijkovereenkomst` version with a `PokSignature` from `student` and `school` recorded
- **WHEN** the `praktijkopleider` signs (via the portal)
- **THEN** a third `PokSignature` is recorded, append-only, for that version
- **AND** the prior two signatures remain unchanged

#### Scenario: A parent signs a minor's agreement

<!-- @e2e exclude covered by BpvRegisterDeclarationTest::testAParentSignatureIsRecordedUnderTheParentRole, PokActivationGuardTest::testAListedParentsSignatureCompletesIt (phpunit) -->
- **GIVEN** a `Praktijkovereenkomst` for a student aged 17
- **WHEN** a parent listed on the student's learner profile signs on the signing page
- **THEN** a `PokSignature` with `signerRole: parent` is recorded, append-only, for that version

### Requirement: POK activation is gated on every required signature

`Praktijkovereenkomst` MUST NOT transition to `active` unless a `PokSignature` exists for each of `student`, `school`, and `praktijkopleider` on the current version, enforced by `PokActivationGuard` and reflected in the `isFullySigned` calculation. When the student was under 18 on the day of their own signature, or no date of birth is recorded, a `parent` signature MUST exist too, and it MUST count only when its `signerId` is in the student's `LearnerProfile.parentIds`. The guard MUST derive this from the placement's learner and the student's signature itself; it MUST NOT rely on a flag stored on the POK. A student who turns 18 after signing still needs the parent signature, because the age at signing decides.

The POK MUST carry `parentSignatureRequired`, set by the server when signatures are requested and again on activation, from the same rule, so the signing flow can ask for the parent. `isFullySigned` MUST require a parent signature when `parentSignatureRequired` is true.

#### Scenario: Activation blocked until fully signed

<!-- @e2e exclude covered by PokActivationGuardTest::testIncompleteSignaturesBlockActivation, PokActivationGuardTest::testAllThreeRolesSignedAllowsActivation (phpunit) -->
- **GIVEN** a `Praktijkovereenkomst` missing the `praktijkopleider` signature
- **WHEN** an attempt is made to activate it
- **THEN** `PokActivationGuard` blocks the transition and `isFullySigned` is `false`
- **AND** once the missing signature is recorded, `isFullySigned` becomes `true` and activation succeeds

#### Scenario: A minor's agreement waits for a parent

<!-- @e2e exclude covered by PokActivationGuardTest::testAMinorsAgreementWaitsForAParent (phpunit) -->

- **GIVEN** a student born 2009-04-30 who signed on 2025-08-22, and signatures from `student`, `school` and `praktijkopleider`
- **WHEN** the coordinator activates the agreement
- **THEN** the guard refuses and says a parent or guardian listed on the learner profile also signs

#### Scenario: A listed parent's signature completes it

<!-- @e2e exclude covered by PokActivationGuardTest::testAListedParentsSignatureCompletesIt (phpunit) -->

- **GIVEN** the same agreement and a `parent` signature from a user in the student's `parentIds`
- **WHEN** the coordinator activates it
- **THEN** the agreement becomes `active`

#### Scenario: A self-declared parent does not count

<!-- @e2e exclude covered by PokActivationGuardTest::testASelfDeclaredParentDoesNotCount (phpunit) -->

- **GIVEN** the same agreement and a `parent` signature from a user who is not in the student's `parentIds`
- **WHEN** the coordinator activates it
- **THEN** the guard refuses

#### Scenario: An adult's agreement needs no parent

<!-- @e2e exclude covered by PokParentSignatureRuleTest::testAnAdultNeedsNoParent, PokActivationGuardTest::testAllThreeRolesSignedAllowsActivation (phpunit) -->

- **GIVEN** a student aged 19 on the day of signing, and the three signatures
- **WHEN** the coordinator activates the agreement
- **THEN** it becomes `active`

#### Scenario: An unknown date of birth asks for a parent

<!-- @e2e exclude covered by PokActivationGuardTest::testAnUnknownDateOfBirthAsksForAParent (phpunit) -->

- **GIVEN** a student profile without a date of birth, and the three signatures
- **WHEN** the coordinator activates the agreement
- **THEN** the guard refuses and says to record the date of birth when the student is 18 or older

#### Scenario: The signing flow asks for the parent

<!-- @e2e exclude covered by PokParentSignatureRuleTest::testAMinorAtSigningNeedsAParent, PokParentSignatureRuleTest::testWithoutAStudentSignatureTodayDecides (phpunit) -->
- **GIVEN** a `Praktijkovereenkomst` for a student aged 16
- **WHEN** the coordinator requests signatures
- **THEN** the POK carries `parentSignatureRequired: true`
- **AND** the signing page offers the parent or guardian role and says a parent or guardian also signs

### Requirement: WerkprocesAssessment aligns to the kwalificatiedossier and emits a GradeEntry

`WerkprocesAssessment` MUST carry the kwalificatiedossier taxonomy (`kwalificatiedossierCode`,
`kerntaakCode`, `werkprocesCode`, `werkprocesLabel`) alongside an existing `curriculumPlanId`/`componentId`
pair (`kind: "assessment"`), and a confirmed assessment MUST emit (or update) a `GradeEntry` for that
component consumed by the `grading` spec; this schema MUST NOT compute the final grade itself. It MUST
additionally carry a nullable `competencyId` (`$ref: Competency`, from the `competency` capability's
taxonomy) resolved server-side — never accepted as client input, including from the praktijkopleider
portal action — from a `Competency` whose `code` matches `werkprocesCode` under a `CompetencyFramework`
with `sourceAuthority: sbb-kwalificatiedossier`; when resolution fails to find a matching `Competency`
(e.g. no such framework has been authored yet, or the code doesn't match any `Competency.code`),
`competencyId` MUST remain `null` and the existing `kwalificatiedossierCode`/`kerntaakCode`/
`werkprocesCode`/`werkprocesLabel` string fields — unchanged in shape and meaning — remain the sole record
of what was assessed, so grading and the praktijkopleider portal flow are never blocked by a missing or
stale taxonomy mapping. The `confirm` transition MUST fire both the existing
`WerkprocesGradeEmitHandler` and the `competency` capability's `CompetencyAttainmentRollupHandler` (two
independent listeners on the same `ObjectTransitionedEvent`, matching this app's existing multi-listener
idiom) — the former emitting the `GradeEntry` as before, the latter creating or updating the learner's
`CompetencyAttainment` row for `competencyId` when it is set, mapping `beoordeling` onto the framework's
`proficiencyLevels` the same way `WerkprocesGradeEmitHandler` already maps `beoordeling` onto
`GradeEntry.value` (`competent` → the highest declared level, `nog-niet-competent` → the lowest).

#### Scenario: A confirmed werkproces assessment feeds grading

<!-- @e2e exclude Pure backend/data-model + portal-manifest spec; no scholiq DOM surface — covered by the existing WerkprocesGradeEmitHandlerTest plus the new CompetencyAttainmentRollupHandlerTest referenced in tasks.md. -->

- **GIVEN** a `WerkprocesAssessment` reaches the `confirmed` lifecycle state
- **WHEN** it is confirmed
- **THEN** a `GradeEntry` is emitted or updated for its `curriculumPlanId`/`componentId`, consumed by the
  `grading` spec, and this schema computes no final grade itself

#### Scenario: A confirmed werkproces assessment with a resolved competency also updates CompetencyAttainment

<!-- @e2e exclude Backend event-driven roll-up logic; no scholiq DOM surface — covered by the competency capability's PHPUnit CompetencyAttainmentRollupHandlerTest referenced in tasks.md. -->

- **GIVEN** a `WerkprocesAssessment` whose `werkprocesCode` matches a `Competency.code` under an
  `sbb-kwalificatiedossier` `CompetencyFramework`, so `competencyId` was resolved and stored at creation
- **WHEN** the assessment transitions `submitted → confirmed`
- **THEN** both the existing `GradeEntry` emission and the `competency` capability's
  `CompetencyAttainmentRollupHandler` fire, and the learner's `CompetencyAttainment` row for that
  competency reflects the `beoordeling` mapped onto the framework's proficiency scale

#### Scenario: An assessment whose kwalificatiedossier code has no matching Competency still confirms normally

<!-- @e2e exclude Backend fallback/no-op behaviour; no scholiq DOM surface — covered by PHPUnit CompetencyAttainmentRollupHandlerTest::testUnresolvedWerkprocesCompetencyIsNoOp. -->

- **GIVEN** a `WerkprocesAssessment` whose `werkprocesCode` does not match any `Competency.code` in the
  taxonomy (`competencyId` remains `null`)
- **WHEN** it is confirmed
- **THEN** the existing `GradeEntry` emission behaves exactly as before this change
- **AND** `CompetencyAttainmentRollupHandler` performs no write — no `CompetencyAttainment` row is created
  or updated, and confirmation is not blocked

### Requirement: BpvVisitReport links to the learner dossier with a declared reminder
`BpvVisitReport` MUST relate to the learner via `learnerRef` (the same `LearnerProfile` UUID convention used fleet-wide) and MUST declare a `visitDueReminder` notification off `nextVisitDue`, targeting the internal `schoolCoachId` recipient (not the praktijkopleider — no NC-reachable channel exists for them; see design.md).

#### Scenario: A visit report is linked to the dossier and a reminder fires on cadence

<!-- @e2e exclude covered by BpvRegisterDeclarationTest::testAVisitReportIsLinkedToTheLearnerAndRemindsTheCoachOnCadence (phpunit) -->
- **GIVEN** a finalized `BpvVisitReport` for a `BpvPlacement`
- **WHEN** it is viewed from the learner's `LearnerProfile`
- **THEN** it appears linked via `learnerRef`
- **AND WHEN** `nextVisitDue` arrives, a `visitDueReminder` notification fires to `schoolCoachId` via the declared notification mechanism, idempotency-keyed

### Requirement: Praktijkopleider portal access is a direct-scope PortalContributionProvider audience
`lib/Portal/PortalContributionProvider.php` MUST add a `praktijkopleider` audience to `getAudiences()`, scoped by a **direct** match (`praktijkopleiderId == subject.subjectRef` on `BpvPlacement`/`WerkprocesAssessment`/`PokSignature`) — never a reverse join — and MUST return `null` for any subject whose audience it does not recognise (fail-closed, matching the existing `student`/`parent` branches).

#### Scenario: A praktijkopleider sees only their own placements, field-projected
<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testPraktijkopleiderManifestShape (phpunit): the collection is scoped to the subject and its fields exclude schoolCoachId, trainingCompanyVerification and leerbedrijfVerification.raw. The test names the scope field practicalTrainerId, the scenario text says praktijkopleiderId -->
- **GIVEN** a portal subject with `audience: "praktijkopleider"` and `subjectRef` equal to a `Praktijkopleider` object UUID
- **WHEN** `getContribution()` is called
- **THEN** the returned manifest's `bpvPlacements` collection is scoped by `praktijkopleiderId == subjectRef`, and its `fields` whitelist excludes `schoolCoachId` and `leerbedrijfVerification.raw`

### Requirement: Praktijkopleider portal actions never trust client-supplied identity
The `createWerkprocesAssessment` and `signPraktijkovereenkomst` portal actions MUST be `type: "create"` with `scopeField` stamped server-side from `subject.subjectRef` (never accepted from the request body), a strict field whitelist that excludes any grade/status/staff-decision field, and `minTrust: "substantial"`.

#### Scenario: A werkproces assessment is created with a server-stamped assessor
<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testPraktijkopleiderActionsAreDirectScopeStampedAndWhitelisted (phpunit) -->
- **GIVEN** a praktijkopleider portal subject submitting `createWerkprocesAssessment`
- **WHEN** the action runs
- **THEN** `assessorId` is stamped from `subject.subjectRef` server-side, the whitelisted fields are limited to placement/kwalificatiedossier/beoordeling data, and the action requires `minTrust: "substantial"`

### Requirement: Frontend is declarative with one named custom view
The frontend MUST be declarative: `src/manifest.json` index/detail pages for `BpvPlacement`, `Praktijkopleider`, `Praktijkovereenkomst`, `WerkprocesAssessment`, `BpvVisitReport`. The only custom page is `SignPokModal` (`type: "custom"`, mounting the shared `CnSignatureCapture` component — mirroring the existing `SignPlanModal` pattern) for the student/school signing legs inside Scholiq's own UI. No PHP CRUD controllers.

#### Scenario: Pages are manifest-declared with one signing exception
<!-- @e2e exclude covered by tests/unit-js/bpvManifestPages.test.mjs (node unit test, npm run test:js-unit): the BPV record types render from manifest index and detail pages, the only custom page is the signing page mounting the signature capture, and no CRUD controller is routed -->
- **GIVEN** the BPV frontend is configured
- **WHEN** the app renders BpvPlacement, Praktijkopleider, Praktijkovereenkomst, WerkprocesAssessment, and BpvVisitReport screens
- **THEN** index/detail pages come from `src/manifest.json` and the only custom page is `SignPokModal` mounting `CnSignatureCapture`, with no PHP CRUD controllers

### Requirement: BpvPlacement access is enforced, with the school coach and the learner as scopes
`BpvPlacement` MUST declare an `authorization` block. Read MUST be granted to `instructors`, `hr`, `compliance-officers`, `team-leads`, `coordinators` and `administration-managers`, to the user whose id is in `schoolCoachId`, and to the user whose id is in `learnerId`. Create and update MUST be granted to `instructors`, `hr`, `compliance-officers`, `team-leads` and `coordinators`. The block MUST NOT grant delete.

#### Scenario: A coordinator-only stagecoördinator sees the placements

<!-- @e2e exclude covered in part by tests/Unit/Register/BpvAccessBlocksTest.php::testACoordinatorReadsPlacementsAndStaffWriteThem (phpunit: the register grants the coordinators group read, create and update, and no delete). Not asserted: that the index lists the tenant's placements in a browser -->

- **GIVEN** a user in the `coordinators` group and in no other learniq group
- **WHEN** they open the BPV placements index
- **THEN** the placements of their tenant are listed

#### Scenario: The named coach reads their own placement

@e2e tests/e2e/bpv-placement-access.spec.ts
<!-- @e2e exclude covered by tests/Unit/Register/BpvAccessBlocksTest.php::testTheNamedCoachAndTheLearnerReadOnlyTheirOwnPlacement (phpunit: the register matches schoolCoachId to the user, so a placement naming another coach is not matched). Not asserted: the read itself, which OpenRegister enforces -->

- **GIVEN** a `BpvPlacement` whose `schoolCoachId` is user `coach-01`, who is in none of the listed groups
- **WHEN** `coach-01` reads that placement
- **THEN** the read succeeds, and a placement naming another coach stays hidden from them

#### Scenario: A learner reads their own placement only

@e2e tests/e2e/bpv-placement-access.spec.ts
<!-- @e2e exclude covered by tests/Unit/Register/BpvAccessBlocksTest.php::testTheNamedCoachAndTheLearnerReadOnlyTheirOwnPlacement (phpunit: the register matches learnerId to the user and grants no learner group). Not asserted: the list result, which OpenRegister enforces -->

- **GIVEN** two placements, one with `learnerId` `leerling-01` and one for another learner
- **WHEN** `leerling-01` lists placements
- **THEN** only their own placement is returned

### Requirement: Praktijkopleider access is enforced for the BPV staff groups
`Praktijkopleider` MUST declare an `authorization` block. Read MUST be granted to `instructors`, `hr`, `compliance-officers`, `team-leads`, `coordinators` and `administration-managers`; create and update to `instructors`, `hr`, `compliance-officers`, `team-leads` and `coordinators`. It MUST NOT carry a self-match entry, because a praktijkopleider has no Nextcloud account.

#### Scenario: A coordinator registers a workplace supervisor

@e2e tests/e2e/bpv-coordinator-placement.spec.ts
<!-- @e2e exclude covered in part by tests/Unit/Register/BpvAccessBlocksTest.php::testOnlyStaffReadAndRegisterSupervisorsAndNoLearnerSeesContactDetails (phpunit: the register grants the coordinators group create and read on Praktijkopleider). Not asserted: the create and read-back through OpenRegister -->
- **GIVEN** a user in the `coordinators` group
- **WHEN** they create a `Praktijkopleider` for a leerbedrijf
- **THEN** the object is created and they can read it back

#### Scenario: A learner cannot read supervisor contact details

@e2e tests/e2e/bpv-placement-access.spec.ts
<!-- @e2e exclude covered by tests/Unit/Register/BpvAccessBlocksTest.php::testOnlyStaffReadAndRegisterSupervisorsAndNoLearnerSeesContactDetails and ::testASupervisorCarriesNoSelfMatchBecauseTheyHaveNoAccount (phpunit: only the staff groups can read, with no self-match rule). Not asserted: the empty list OpenRegister returns -->
- **GIVEN** a user in no staff group
- **WHEN** they list `Praktijkopleider` objects
- **THEN** no object is returned

### Requirement: A werkproces code resolves inside the assessment's own kwalificatiedossier

Server-side resolution of `WerkprocesAssessment.competencyId` MUST look for the `werkprocesCode` inside the `sbb-kwalificatiedossier` CompetencyFramework whose `sourceRef` equals the assessment's `kwalificatiedossierCode`, in the assessment's tenant. When no framework carries that dossier code, resolution MAY consider every SBB framework of the tenant, but MUST resolve only when exactly one framework has a Competency with that code. When the code is found in more than one framework, or in none, `competencyId` MUST stay `null` and the miss MUST be logged. Resolution MUST NOT take the first of several matches.

#### Scenario: A repeated code resolves to the assessment's own dossier

<!-- @e2e exclude covered by CompetencyAttainmentRollupHandlerTest::testARepeatedCodeResolvesToTheAssessmentsOwnDossier (phpunit) -->

- **GIVEN** SBB frameworks with `sourceRef` `90201` and `90302`, each with a Competency coded `B1-K1-W1`
- **WHEN** a WerkprocesAssessment with `kwalificatiedossierCode: "90302"` and `werkprocesCode: "B1-K1-W1"` is created
- **THEN** its `competencyId` is the Competency under framework `90302`

#### Scenario: An ambiguous code stays unresolved

<!-- @e2e exclude covered by CompetencyAttainmentRollupHandlerTest::testAnAmbiguousCodeStaysUnresolved (phpunit) -->

- **GIVEN** two SBB frameworks without a `sourceRef` matching the assessment, each with a Competency coded `B1-K1-W1`
- **WHEN** a WerkprocesAssessment with `werkprocesCode: "B1-K1-W1"` is created
- **THEN** `competencyId` stays `null`
- **AND** the assessment is saved and confirmable as before

#### Scenario: A code only one framework knows still resolves

<!-- @e2e exclude covered by CompetencyAttainmentRollupHandlerTest::testACodeOnlyOneFrameworkKnowsStillResolves (phpunit) -->

- **GIVEN** no framework carries the assessment's dossier code, and exactly one SBB framework has a Competency coded `B1-K3-W2`
- **WHEN** a WerkprocesAssessment with `werkprocesCode: "B1-K3-W2"` is created
- **THEN** its `competencyId` is that Competency

### Requirement: A week of BPV hours is a record of its own

A student's realised BPV hours MUST be stored per ISO week on a `BpvHourWeek` record that names its placement, and MUST NOT be accumulated onto `BpvPlacement`. The record MUST keep the hours the student submitted and the hours the trainer approved as two values, so a correction is readable afterwards, and MUST name who submitted and who approved, with the moment of each.

#### Scenario: A student submits a week
@e2e tests/e2e/pupil-flows.spec.ts
- GIVEN Daan worked 32 hours in week 39 of his own placement
- WHEN he submits that week from his portal
- THEN a `BpvHourWeek` is stored with `hoursSubmitted: 32`, `submittedBy` his own profile and `lifecycle: submitted`
- @e2e tests/e2e/pupil-flows.spec.ts

#### Scenario: The trainer approves it unchanged
<!-- @e2e exclude covered by PortalHourWeekApprovalTest::testAPlainApprovalKeepsBothNumbers (phpunit): hoursApproved 32, approvedBy her record, lifecycle approved -->
- GIVEN that week is waiting for Karin
- WHEN she approves it
- THEN `hoursApproved` is 32, `approvedBy` is her praktijkopleider record, `approvedAt` is set and `lifecycle` is `approved`
- @e2e tests/e2e/trainer-flows.spec.ts

#### Scenario: The trainer corrects it, and both numbers stay

<!-- @e2e exclude covered by PortalHourWeekApprovalTest::testACorrectionKeepsWhatTheStudentEntered (phpunit) -->

- GIVEN Daan submitted 32 hours and left two hours early on the Thursday
- WHEN Karin approves 30 with a note
- THEN `hoursSubmitted` is still 32, `hoursApproved` is 30, `lifecycle` is `corrected` and the note is stored

#### Scenario: A week of another trainer's student is refused
- GIVEN a placement whose praktijkopleider is somebody else
- WHEN Karin approves a week of it
- THEN the write is refused and nothing is stored
- @e2e exclude a security rule no page can show: the trainer's screens list only her own students' weeks, so the refusal is reachable only by a hand-made request to the endpoint (its unit tests)

### Requirement: Hours are shown against the hours that were agreed

A placement MAY state `agreedHours`. Where it does, the portal and learniq's own screens MUST show hours done against that total; where it does not, they MUST show the hours done alone and MUST NOT invent a total or a percentage.

#### Scenario: A placement with an agreed total
@e2e tests/e2e/trainer-flows.spec.ts
- GIVEN Daan's placement agreed 640 hours and 312 are approved
- WHEN Karin opens her overview
- THEN his card reads 312 of 640
- @e2e tests/e2e/trainer-flows.spec.ts

#### Scenario: A placement without one
- GIVEN Lotte's placement states no agreed hours
- WHEN Karin opens her overview
- THEN her card names the hours approved and shows no progress bar
- @e2e exclude asserted on the page declaration, which is where the decision lives

### Requirement: The hours bar shows approved, waiting and returned hours

A placement MUST carry `hoursWaitingTotal` (the hours submitted on its weeks that are still `submitted`) and `hoursReturnedTotal` (the hours submitted on its `rejected` weeks less what was approved of them) next to `hoursApprovedTotal`, recomputed by the server whenever one of its weeks is written and written only when one of the three moved. The student's hours page MUST open with a `kpi` block with `display: segmented` over her placement: approved, waiting and sent back, against `agreedHours`. The school MUST have its own list of weeks of hours (`/bpv/hours`) and the placement's detail page MUST list its weeks. Design of record: school-design `esdoornveen/preview/MijnLijst.png` ("96 uur goedgekeurd, 16 uur wacht, 8 uur teruggestuurd, nog 360 uur").

#### Scenario: Milan's bar reads the board's numbers

<!-- @e2e exclude covered by HourWeekListenersTest::testWaitingAndReturnedHoursAreKeptBesideTheApprovedOnes, VocationalCollegeExampleSetTest::testTheEsdoornveenStoryIsInTheSet (phpunit) -->

- GIVEN Milan de Groot's placement with weeks 36 to 39 approved at 24 hours, 16 hours of week 40 waiting and 8 hours of week 40 sent back
- WHEN a week of his is written
- THEN the placement holds 96 approved, 16 waiting and 8 returned hours, against 480 agreed

### Requirement: The workplace supervisor is kept on record as a person

A `Praktijkopleider` MUST record the supervisor's given and family name, email, phone, training company name and Chamber of Commerce (KvK) number, and whether they are active. A placement MUST name its supervisor. The BPV staff groups MUST be able to read supervisors, and the other groups MUST NOT.

#### Scenario: A coordinator records a supervisor
@e2e tests/e2e/bpv-coordinator-placement.spec.ts
<!-- @e2e tests/e2e/bpv-coordinator-placement.spec.ts ("linked to the placement, the placement page names Anja Visser") -->

- **GIVEN** a work placement at "Bakkerij De Korenschoof"
- **WHEN** a coordinator adds the supervisor Anja Visser with her email and the company's KvK number, and links her to the placement
- **THEN** the placement page shows Anja Visser as the supervisor

### Requirement: The check stores SBB's answer on the placement

When `checkLeerbedrijf` runs, the system MUST look the company up by `trainingCompanyKvkNumber` (or an erkenningsnummer when one is entered) and store the status, the erkenningsnummer, the recognition's end date and the time of the check in `trainingCompanyVerification`. A recognised company MUST give `verified`; a company SBB does not recognise MUST give `rejected`; a recognition that has ended MUST give `expired`.

#### Scenario: A recognised company

<!-- @e2e exclude covered by IntegriqLeerbedrijfVerificationTest::testARecognisedCompanyIsVerified, BpvLeerbedrijfVerificationHandlerTest::testConfiguredProviderWritesVerifiedResultBack, BpvConfirmationGuardTest::testVerifiedStatusAllowsConfirm (phpunit) -->

- **GIVEN** a placement at a company with KVK number 12345678 that SBB recognises until 2027-08-31
- **WHEN** the coordinator runs "Leerbedrijf controleren"
- **THEN** the placement stores status `verified`, the erkenningsnummer and end date 2027-08-31
- **AND** the coordinator can confirm the placement

#### Scenario: A company SBB does not recognise

<!-- @e2e exclude covered by IntegriqLeerbedrijfVerificationTest::testAnUnlistedCompanyIsRejectedAndAnEndedRecognitionExpired, BpvLeerbedrijfVerificationHandlerTest::testRejectedResultIsWrittenBackWithoutTransition, BpvConfirmationGuardTest::testNonVerifiedStatusesBlockConfirm (phpunit) -->

- **GIVEN** a placement at a company SBB does not list
- **WHEN** the check runs
- **THEN** the placement stores status `rejected` and cannot be confirmed

### Requirement: A missing integration fails closed

When integriq is not installed, has no token configured or has no SBB source, the check MUST store status `pending` with a reason that names what is missing, and the placement MUST NOT confirm.

#### Scenario: integriq has no SBB source

<!-- @e2e exclude covered by IntegriqLeerbedrijfVerificationTest::testIntegriqWithoutAnSbbSourceIsPendingWithTheReason, BpvLeerbedrijfVerificationHandlerTest::testWithoutANamedProviderTheIntegriqProviderChecksAndFailsClosed, BpvConfirmationGuardTest::testNonVerifiedStatusesBlockConfirm (phpunit) -->

- **GIVEN** integriq is installed without an SBB source
- **WHEN** the check runs
- **THEN** the placement stores status `pending` with the reason "integriq has no SBB source configured"
- **AND** the confirm transition is refused

### Requirement: A recognition that ends during the placement is flagged

When the stored recognition end date falls before `periodTo`, the placement MUST show a warning with the end date.

#### Scenario: Recognition ends mid-placement

<!-- @e2e exclude covered by BpvLeerbedrijfVerificationHandlerTest::testARecognitionEndingMidPlacementIsFlagged (phpunit) -->

- **GIVEN** a verified placement running until 2027-06-30 at a company recognised until 2027-01-31
- **WHEN** the coordinator opens the placement
- **THEN** the page warns that the recognition ends on 31 January 2027

### Requirement: A trainer's unfinished assessment is kept apart from the assessments

The trainer's `createWerkprocesAssessment` action MUST declare `draftSchema` naming learniq's `werkproces-assessment-draft` schema, so the portal keeps her unfinished answers there as an OpenRegister draft of hers. That schema MUST hold every field the action asks and the `practicalTrainerId` the portal stamps, and MUST require none of them. Learniq MUST NOT read or act on that schema: only the finished assessment, sent through learniq's endpoint, becomes a `werkproces-assessment`.

#### Scenario: Saved halfway, nothing reaches the school
@e2e tests/e2e/mbo-trainer-flows.spec.ts
- **GIVEN** a trainer fills in the first step of an assessment and saves it for later
- **WHEN** the school's instructor lists the werkproces assessments
- **THEN** the unfinished assessment is not among them
- **AND** the trainer finds it again when she opens the form
- @e2e tests/e2e/mbo-trainer-flows.spec.ts

### Requirement: An invited trainer may sign a praktijkovereenkomst

The portal action `signPraktijkovereenkomst` MUST accept a session at `minTrust: low` and MUST post to learniq's own endpoint, because only a forwarded request carries the assertion that names the session's assurance. The endpoint MUST take the signer from the assertion's claim and MUST write `signerId`, `signerRole`, `signedAt`, `method` and `assuranceLevel` itself; a value sent for any of them MUST be replaced.

#### Scenario: A trainer who signed in from her invitation signs

<!-- @e2e exclude covered by PortalPokSigningTest::testAnInvitedTrainerSignsAndTheRowSaysBasic (phpunit) -->

- GIVEN Karin signed in without eHerkenning, so her session is `low`
- WHEN she signs the praktijkovereenkomst of her own student
- THEN the signature is stored with `assuranceLevel: basic` and her own praktijkopleider record as signer
- @e2e tests/e2e/trainer-flows.spec.ts

#### Scenario: The client cannot claim a stronger signature
- GIVEN the same session sends `assuranceLevel: high` in the body
- WHEN the signature is written
- THEN the stored row says `basic`
- @e2e exclude asserted on the real payload against the shipped schema fragment

#### Scenario: Another student's agreement is refused

<!-- @e2e exclude covered by PortalPokSigningTest::testAnotherStudentsAgreementIsRefused (phpunit) -->

- GIVEN a placement whose praktijkopleider is somebody else
- WHEN Karin signs it
- THEN the signature is refused and nothing is written
- @e2e tests/e2e/trainer-flows.spec.ts

### Requirement: A school may still demand eHerkenning for a praktijkovereenkomst

`bpv_pok_min_assurance` MUST be read on every signature and MUST default to `basic`. A signature whose assurance is below the configured floor MUST be refused, and the refusal MUST name the level required.

#### Scenario: A school that demands substantial

<!-- @e2e exclude covered by PortalPokSigningTest::testASchoolMayStillDemandEherkenning (phpunit) -->

- GIVEN `bpv_pok_min_assurance` is `substantial`
- WHEN Karin signs from a session at `basic`
- THEN the signature is refused, and the answer names `substantial` as what is required
- @e2e tests/e2e/trainer-flows.spec.ts

#### Scenario: The default school

<!-- @e2e exclude covered by PortalPokSigningTest::testTheDefaultAndAnUnknownFloorReadAsBasic (phpunit) -->

- GIVEN the setting was never written
- WHEN Karin signs from a session at `basic`
- THEN the signature is stored

### Requirement: An invited trainer may submit a werkproces assessment

The portal action `createWerkprocesAssessment` MUST accept a session at `minTrust: low`, and MUST post to learniq's own endpoint, because only a forwarded request carries the assertion that names the session's assurance. The endpoint MUST refuse a request whose assertion is missing, forged or of another audience, and MUST take the assessor from the assertion's claim, never from the body. It MUST refuse a placement that is not the trainer's own.

#### Scenario: A trainer who signed in from her invitation assesses
- GIVEN Karin signed in without eHerkenning, so her session is `low`
- WHEN she submits an assessment for her own student
- THEN it is stored, and the answer names the assurance it was stored with
- @e2e exclude portal forward; covered by tests/Unit/Service/Portal/PortalWerkprocesAssessmentTest.php and tests/Unit/Controller/PortalWerkprocesControllerTest.php

#### Scenario: A forged assertion writes nothing
- GIVEN a request whose assertion was signed with another secret
- WHEN it reaches the endpoint
- THEN it is refused and nothing is read or written
- @e2e exclude covered by PortalWerkprocesControllerTest::testAForgedAssertionIsRefused, which runs the real verifier

#### Scenario: Another trainer's placement is refused

<!-- @e2e exclude covered by PortalWerkprocesAssessmentTest::testOnlyHerOwnPlacementIsAccepted (phpunit) -->

- GIVEN a placement whose praktijkopleider is somebody else
- WHEN Karin submits an assessment for it
- THEN it is refused and nothing is written

### Requirement: An assessment records who assessed and how sure the school is

Every werkproces assessment written from the portal MUST carry `assessorId`, `assessorName`, `assessorCompany`, `assessorCompanyKvkNumber` and `assuranceLevel`. The server MUST copy the four identity values from the `Praktijkopleider` record the assertion's subject resolves to, and MUST write `assuranceLevel` from the session: `basic` for a `low` session, `substantial` for a `substantial` one, `high` for `high`. A value a client sends for any of them MUST be dropped. `assuranceLevel` MUST use the same vocabulary as `PokSignature.assuranceLevel`.

#### Scenario: The row says who assessed, for which company

<!-- @e2e exclude covered by PortalWerkprocesAssessmentTest::testAnInvitedTrainerMayAssessAndTheRowSaysWho (phpunit) -->

- GIVEN Karin Smit of Installatiebedrijf Van Dam, KvK 12345678
- WHEN she submits an assessment
- THEN the stored row names her, her company and its KvK number

#### Scenario: A client cannot dress up its own evidence

<!-- @e2e exclude covered by PortalWerkprocesAssessmentTest::testAClientCannotDressUpItsOwnEvidence (phpunit) -->

- GIVEN a submit that sends another assessor, another company and `assuranceLevel: high`
- WHEN the server stores it
- THEN the row names the assertion's trainer and the assurance her session reached

#### Scenario: The stored row passes the shipped schema

<!-- @e2e exclude covered by PortalWerkprocesAssessmentTest::testTheStoredRowPassesTheRealSchema (phpunit) -->

- GIVEN an assessment as the endpoint stores it
- WHEN it is validated against the shipped `werkproces-assessment` fragment
- THEN it is accepted, and the same row with an invented assurance is refused

### Requirement: A school may still demand an eHerkenning sign-in

`bpv_assessment_min_assurance` MUST set the lowest assurance a school accepts for a werkproces assessment, defaulting to `basic`. A submit below the floor MUST be refused before anything is written, and the answer MUST name the level required. An unknown value MUST read as `basic`, never as a stricter floor a school did not set.

#### Scenario: A school that demands eHerkenning

<!-- @e2e exclude covered by PortalWerkprocesAssessmentTest::testASchoolMayStillDemandEherkenning (phpunit) -->

- GIVEN `bpv_assessment_min_assurance` is `substantial`
- WHEN a trainer on a `low` session submits
- THEN the submit is refused, says `substantial` is required, and writes nothing
- AND the same trainer on an eHerkenning session succeeds

### Requirement: A placement has a phase that follows its facts, and says when it is late

A `bpv-placement` MUST carry a phase derived from its company, POK signatures, period, assessments and hour approvals (searching, agreement, running, assessment, rounding-off, done), recomputed whenever one of those changes, and a late line in words when the phase's due date has passed. A manual move on the board MUST be logged with who and when and MUST last until the next fact change.

#### Scenario: The POK is signed

<!-- @e2e exclude covered by PlacementPhaseTest::testTheSignedPokMovesAgreementToRunning (phpunit) -->
- **GIVEN** Milan's placement is in agreement and Bakker Techniek BV signs the POK as the last party
- **WHEN** the signature is saved
- **THEN** the placement moves to running without anyone dragging it

#### Scenario: Late in words

<!-- @e2e exclude covered by PlacementPhaseTest::testAPlacementWithoutACompanyIsSearchingAndLateInWeeks (phpunit) -->

- **GIVEN** a placement still searching two weeks after the BPV period began
- **WHEN** the board shows its card
- **THEN** the card reads "2 weken te laat"

### Requirement: A school coach plans visits, and the company agrees the date

learniq MUST keep a `bpv-visit` per planned company visit with its kind, the proposed or planned moment and its state, and MUST let the coach propose a date that the praktijkopleider accepts or answers from her portal. A placement's visit report MUST link the visit it reports.

#### Scenario: Datum voorstellen
- **GIVEN** Jesse Kok's mid assessment visit has no date
- **WHEN** his coach proposes Tuesday 13 October 10.00
- **THEN** the visit reads proposed, and the praktijkopleider of Van Dijk Machinebouw sees the proposal on her portal
- @e2e exclude cross-audience flow; spec-only proposal

### Requirement: The BPV-begeleider's Today gathers her students

The BPV-begeleider view of Today MUST show her First today (a student without a company in a running period, a visit due this week without a date, hours waiting more than seven days), her visits of the week as day columns, hours waiting per company oldest first with a reminder action, and her students per phase with a link to the board. It MUST count only placements where she is the school coach.

#### Scenario: Daan has no placement
<!-- @e2e exclude partly covered by tests/Unit/Service/Today/ProgrammeFactsTest.php::testAStudentWithoutACompanyWhileThePeriodRuns (phpunit): the fact that Daan has no company while his period runs is pinned, the card sentence itself is not driven -->
- **GIVEN** Daan Smits's BPV period started and he has no company
- **WHEN** Ruud Hermans opens Today as BPV-begeleider
- **THEN** the card reads "Daan Smits (MT2A) heeft nog geen BPV-plek"

### Requirement: A week of BPV hours holds its days

A `bpv-hour-week` MUST hold day lines with date, start and end time, break, hours, description, work process codes and an optional photo, and its submitted hours MUST be the sum of its day lines. A day line's date MUST fall inside the week, and its hours MUST be the time between start and end minus the break.

#### Scenario: Monday 08.00 to 16.30 with 30 minutes break

<!-- @e2e exclude covered by HourWeekListenersTest::testAWeekOfDaysIsTheSumOfItsDays (phpunit) -->

- **GIVEN** Milan's week 41
- **WHEN** he writes Monday 5 October from 08.00 to 16.30 with 30 minutes break
- **THEN** the day reads 8 hours and the week's submitted hours include them
- @e2e tests/e2e/portal-design/esdoornveen.spec.ts

### Requirement: A returned week names the day and the question

When a praktijkopleider returns a week, she MUST name one of its days and write a question; the week MUST record both on that day line, and the student MUST receive a notice from her with the question and a link to change that day.

#### Scenario: The dentist on Tuesday

<!-- @e2e exclude covered by HourReturnSubjectTest::testAReturnedDayIsNamedInFull, HourReturnSubjectTest::testAReturnedWeekLinksToItsHoursPage, HourDayLinesTest::testAQuestionLandsOnTheDayItNames and PortalLabelTranslatorTest::testTheBoardWordsArriveInDutch (phpunit) -->
- **GIVEN** Milan wrote 8 hours on Tuesday 29 September
- **WHEN** Petra returns week 40 naming Tuesday with "Volgens mij ging je om 14.00 uur naar de tandarts"
- **THEN** Milan's messages show "Vraag over je uren van dinsdag 29 september" with "Uren aanpassen", and the day reads "Teruggestuurd"
- @e2e tests/e2e/portal-design/esdoornveen.spec.ts

#### Scenario: A return without a question

<!-- @e2e exclude covered by PortalHourWeekApprovalTest::testAReturnWithoutItsDayOrQuestionIsRefused (phpunit) -->

- **GIVEN** a submitted week
- **WHEN** the trainer returns it with no day or no question
- **THEN** the return is refused in words

### Requirement: The trainer reads whose week it is

A week of BPV hours waiting for the workplace trainer MUST show the student's name and the week's working days in words, next to the hours. The server MUST write both from the week, and from its placement when the week names no student, and replace any value a client sends.

#### Scenario: Petra's weeks to approve
@e2e tests/e2e/portal-design/esdoornveen.spec.ts
<!-- @e2e tests/e2e/portal-design/esdoornveen.spec.ts ("Petra's overview names the student and the days of the waiting week"); also phpunit ReadableCopyStampTest::testAWeekOfHoursNamesItsStudentAndDays -->
- **GIVEN** Milan sent his hours for ISO week 2026-W40
- **WHEN** Petra opens her overview
- **THEN** the waiting week reads "Milan de Groot" and "28 september tot en met 2 oktober"
- Covered by PHPUnit `ReadableCopyStampTest::testAWeekOfHoursNamesItsStudentAndDays` and live by `tests/e2e/portal-design/esdoornveen.spec.ts` ("Petra's overview names the student and the days of the waiting week")

### Requirement: A coordinator links a learner to a training company in a placement

A coordinator MUST be able to create a `BpvPlacement` that names the learner (`learnerId` and `learnerRef`), the training company by name and KvK number, the workplace supervisor (`practicalTrainerId`), the school coach and the period. The placement MUST start as `proposed`. While the student is still looking for a company the placement MAY be saved without the company and its KvK number; the `checkLeerbedrijf` transition MUST be refused until it names both, and the refusal MUST name what is missing. The learner's placement and the supervisor's placements MUST each list it.

#### Scenario: A coordinator places a learner at a company
<!-- @e2e exclude not driven: no test creates a placement as a coordinator and reads it back on the supervisor's page; tests/Unit/Bpv/PlacementPhaseTest.php 'testAKvkNumberCountsAsACompany' only covers how a company and KvK number are read once stored -->

- **GIVEN** a learner "Milan" and a workplace supervisor at "Bakker Techniek BV", KvK 12345678
- **WHEN** a coordinator creates a placement for Milan at Bakker Techniek BV with that supervisor, his school coach and the period September to January
- **THEN** the placement is stored as `proposed` with the company name, KvK number, supervisor, coach and period
- **AND** the supervisor's page lists the placement

#### Scenario: A placement without a company is refused for the leerbedrijf check

<!-- @e2e exclude covered by BpvCompanyNamedGuardTest::testAPlacementWithoutACompanyIsRefusedNamingBoth (phpunit) -->

- **GIVEN** a placement for Noor that is still looking for a company, saved without a training company name or KvK number
- **WHEN** a coordinator sends it to the leerbedrijf check (`checkLeerbedrijf`)
- **THEN** the transition is refused, naming the training company and its KvK number

#### Scenario: A company without its KvK number is refused for the leerbedrijf check

<!-- @e2e exclude covered by BpvCompanyNamedGuardTest::testACompanyWithoutItsKvkNumberIsRefused (phpunit) -->

- **GIVEN** a placement naming "Bakker Techniek BV" without a KvK number
- **WHEN** a coordinator sends it to the leerbedrijf check
- **THEN** the transition is refused, naming the KvK number

### Requirement: A school coach writes up a visit or a three-way conversation for a placement

A school coach MUST be able to record a `BpvVisitReport` for a placement with the date, the kind of visit (`voortgangsbezoek`, `tussentijds-gesprek`, `eindgesprek` or `incident`), the people present by role and name, a narrative and the agreed action points. Finalizing the report MUST move it from `draft` to `finalized`.

#### Scenario: A coach records a three-way conversation

<!-- @e2e exclude covered by SupportRequestAndVisitReportRegisterTest::testACoachRecordsAThreeWayConversation (phpunit) -->

- **GIVEN** an active placement of Jesse at Van Dijk Machinebouw
- **WHEN** his school coach records a `tussentijds-gesprek` on 13 October with Jesse, his workplace supervisor and herself present, a narrative and two action points, and finalizes it
- **THEN** the report is `finalized` with the date, kind, attendees, narrative and action points
- **AND** it is linked to Jesse's placement and to his learner profile
