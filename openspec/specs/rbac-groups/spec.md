# rbac-groups Specification

## Purpose
Defines the authorization data model scholiq's `lib/Settings/scholiq_register.json` MUST declare so that OpenRegister's existing RBAC engine (`PermissionHandler`, `MagicRbacHandler`, `OasService`, `GroupProvisioner` — see `openregister/openspec/specs/rbac-scopes/spec.md`) actually gates access to the 118 schemas instead of defaulting every one of them open. This app declares data; OpenRegister enforces it (ADR-023 Rule 1 — apps never roll their own data RBAC). Nothing in this spec introduces new PHP — every requirement below is satisfied by JSON content in the schema register (ADR-031).

## Requirements

### Requirement: REQ-001: The scholiq register declares a role-based authorization cascade, staff-only
The `scholiq` register's `configuration.roles` array SHALL declare a single `read-write` role (`actions: ["read","create","update"]`). The register's own `authorization` block SHALL assign `read-write` to `["instructors","hr","compliance-officers","team-leads"]` and SHALL NOT assign any role, nor any bare action, to `learners`. This cascade SHALL be the effective authorization for every schema that does not declare its own `authorization` block — Tier 2, the **learner-attributed records** population (what a specific person did: e.g. `GradeEntry`, `FinalGrade`, `AssessmentResult`, `ReportCard`, `GradeNotification`, `Enrolment`, `LessonCompletion`, `CompetencyAttainment`, `EngagementScore`, `LearnerEngagement`, `PointAward`, `PortfolioEntry` — 76 schemas after REQ-003's catalogue schemas are carved out into their own tier below). `learners` receiving no blanket grant on THIS population is deliberate, not an oversight — see design.md's "Residual Exposure" section for why a group-level grant is the wrong instrument for learner-attributed data and what closes the resulting gap. This is distinct from, and MUST NOT be confused with, REQ-003's catalogue/definitional population, where `learners` DOES get a wide read grant — see REQ-003.

#### Scenario: A Tier-2 (learner-attributed) schema with no block inherits the register cascade
@e2e exclude partly covered by tests/Unit/Settings/LearnerRecordAccessIsOwnRecordOnlyTest.php::testTheRegisterCascadeGrantsTheFourStaffGroupsOnly (phpunit: the register cascade grants read-write to the four staff groups and Enrolment and GradeEntry let instructors create and update). Enrolment now declares its own block, so it no longer inherits the cascade; the live create is enforced by OpenRegister and is not driven here.
- **GIVEN** schema `Enrolment` (Tier 2 — learner-attributed) has no `authorization` block of its own
- **AND** the register declares the cascade above
- **WHEN** a user in group `instructors` creates an `Enrolment` object
- **THEN** the create succeeds (via the `read-write` role)
- **AND** `Course` is NOT an example of this — `Course` is Tier 3 (catalogue) after REQ-003, not Tier 2; see REQ-003 for why it needs a schema-level block instead of relying on this cascade

#### Scenario: A learner is refused BOTH read and write on a Tier-2 schema under the register cascade
@e2e exclude partly covered by tests/Unit/Settings/LearnerRecordAccessIsOwnRecordOnlyTest.php::testALearnerHasNoGroupGrantOnLearnerAttributedRecords (phpunit: no learners group on Enrolment or GradeEntry, no conditional create, and every non-staff read matches the record's own user). GradeEntry now declares its own block, which opens a read to the learner the record names once it is published; the live 404 and 403 are enforced by OpenRegister and are not driven here.
- **GIVEN** schema `GradeEntry` (Tier 2) has no `authorization` block of its own
- **AND** a user is a member of `learners` only and no other declared group
- **WHEN** that user attempts to `read` or `create` a `GradeEntry` object that a different learner owns
- **THEN** both actions are refused — the register block names no role or action for `learners`, and the block being non-empty means an unlisted group is denied rather than falling through to open-by-default
- **AND** this is the deliberate fix for the lateral-disclosure risk a blanket `learners: read` grant would have created (any learner reading any other learner's grades) — see design.md's Residual Exposure section for how a learner is meant to reach their OWN `GradeEntry` instead

#### Scenario: Delete is admin-only by omission, not by an explicit rule

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testTheRegisterCascadeGrantsNoDeleteAndNamesNoLearnerGroup (phpunit) -->
- **GIVEN** the register's `authorization` block declares only the `read-write` role assignment, with no `delete` key
- **WHEN** a user who is not in the `admin` group and is not the object owner attempts to delete a Tier-2 object
- **THEN** the delete is refused, because `PermissionHandler::hasGroupPermission()` denies any action not explicitly listed once a schema's `authorization` block is non-empty

### Requirement: REQ-002: 21 named Tier-1 schemas declare narrow, individually-assigned authorization
The following 21 schemas hold sensitive personal data about minors or formal compliance/assessment decisions and SHALL each declare its own schema-level `authorization` block — none may rely on the register cascade. Each is assigned to exactly one of four profiles:

- **Profile A — Care & compliance record** (`read`/`create`/`update`: `instructors`, `compliance-officers`): `DossierNote`, `WellbeingCheckIn`, `BehaviourIncident`, `ExcuseRequest`, `AttendanceRecord`, `AttendanceFlag`, `ExemptionCase`, `ProctoringSession`, `FraudCase`
- **Profile B — Formal decision / assessment record** (`read`/`create`/`update`: `compliance-officers`, `team-leads`): `TlvApplication`, `BsaDecision`, `BsaWarning`, `BsaTrajectory`, `ConferenceReport`, `PeerReview`, `SelfAssessment`, `Submission`
- **Profile C — Credential / training record** (`read`/`create`/`update`: `hr`, `compliance-officers`): `Attestation`, `ExternalTrainingRecord`, `Credential`
- **Profile D — Learner profile** (`read`: `instructors`, `hr`, `compliance-officers`; `create`/`update`: `hr`, `compliance-officers`): `LearnerProfile`

No profile lists `delete` — by REQ-001's fail-closed rule, delete is admin-only on every Tier-1 schema by omission. `learners` is not a member of any Tier-1 profile: a learner reads their own record, where applicable, only via the pre-existing object-owner bypass (`PermissionHandler` grants the object's owner full access regardless of group), never via a group grant.

#### Scenario: A non-member is refused READ on a Tier-1 schema (the exposure this change closes)

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testDossierNoteReadIsLimitedToNamedStaffGroups (phpunit) -->
- **GIVEN** schema `DossierNote` (Profile A) declares `authorization.read: ["instructors","compliance-officers"]`
- **AND** an authenticated user who is in neither `instructors` nor `compliance-officers`, and is not the note's `authorId`
- **WHEN** that user sends `GET` for a `DossierNote` object
- **THEN** the read is refused with **404** — 404, not 403 — OpenRegister's `ObjectsController` deliberately remaps a read denial to Not Found so the denial reveals nothing about whether the object exists ("Mirror show(): 404, not 403/500, so denial reveals nothing"). Writes still surface as a true 403. Verified live 2026-08-19.
- **AND** this is the behaviour that did NOT hold before this change: with no `authorization` block, `PermissionHandler::hasGroupPermission()`'s "Default-OPEN behaviour preserved" branch would have returned `true` for this same read, for this same user, unconditionally — `enforce_default_closed` would not have changed this outcome even if enabled, because `read` is never in `DEFAULT_CLOSED_WRITE_ACTIONS`

#### Scenario: A member of the assigned profile is admitted

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testProfileBMembersAreAdmittedToBsaDecision (phpunit) -->
- **GIVEN** schema `BsaDecision` (Profile B) declares `authorization.read: ["compliance-officers","team-leads"]`
- **AND** a user is a member of `compliance-officers`
- **WHEN** that user reads a `BsaDecision` object
- **THEN** the read succeeds

#### Scenario: A user in a Tier-1 schema's non-assigned staff group is still refused

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testCredentialRefusesInstructorsAndNamesOnlyItsProfile (phpunit) -->
- **GIVEN** schema `Credential` (Profile C) declares `authorization.read: ["hr","compliance-officers"]`
- **AND** a user is a member of `instructors` only (a real staff group, just not one this profile names)
- **WHEN** that user reads a `Credential` object
- **THEN** the read is refused — membership in *a* declared group is not membership in *the* declared group for this schema

### Requirement: REQ-003: 21 named Tier-3 catalogue schemas declare wide read, staff-only write across two profiles
Tier 3 is the **catalogue/definitional** population: what is on offer, not what any specific person did. Nothing in this tier is personal data about anyone. Every schema in it SHALL declare a schema-level `authorization` block with `read: ["authenticated"]` — every authenticated user, `learners` included. This is **deliberately wider than the Tier-2 register cascade** (REQ-001), which grants no read to `learners` at all; the two populations are different on purpose (REQ-001 covers learner-ATTRIBUTED data, this covers catalogue data) and this requirement's `read: ["authenticated"]` MUST NOT be read as "matching" or "inheriting" REQ-001's breadth — it is wider than it, stated explicitly because a schema-level block, once present, is exclusive and never merges with the cascade (most-specific-wins).

Write is staff-only, split into two profiles because "staff-only" means different staff depending on who authors the content:

- **Profile 3a — Shared configuration/catalogue** (`create`/`update`: `compliance-officers`, `team-leads` — narrower than the Tier-2 cascade's four-role write grant, because these are shared configuration objects that ordinary `instructors`/`hr` staff should not casually edit): `GradeScale`, `ReportPeriod`, `CompetencyFramework`, `PointRule`, `EngagementLevel`, `Leaderboard`, `CourseTemplate`, `PortfolioTemplate`, `LearningPlanTemplate`, `Regulation`, `ExchangeErrorCode`, `Room`, `FeeItem` (13 schemas)
- **Profile 3b — Course-content catalogue** (`create`/`update`: `instructors`, `hr`, `compliance-officers`, `team-leads` — the SAME four-role write grant as the Tier-2 cascade, because instructors are the actual authors of this content and excluding them would break authoring, not just reading): `Course`, `Lesson`, `Material`, `Programme`, `CurriculumPlan`, `Assignment`, `Assessment`, `ItemBank` (8 schemas)

Profile 3b exists because the object-owner bypass does not make Tier-2's staff-only cascade safe for these 8 schemas: an instructor AUTHORS a `Course`, so `objectOwner` is the instructor, and a learner opening the course catalogue is never the object's owner — under the Tier-2 cascade alone, every learner-facing catalogue view would render empty. A schema-level block here is not decoration; it is the only way to grant `learners` a read that REQ-001 deliberately withholds elsewhere.

**Approximation acknowledged**: `Assignment`, `Assessment`, and `ItemBank` are treated as wholly catalogue at the schema level. If any of these schemas' properties later carry result-bearing data (a score embedded in `Assessment` rather than kept in the separate `AssessmentResult` schema), that data would need property-level `authorization`, not a schema-level widening — out of scope for this change's effort budget, flagged here so a future schema-property audit knows to check.

#### Scenario: A learner reads the catalogue and is refused another learner's own record — both halves on the same actor
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testALearnerReadsTheCatalogueAndIsRefusedAnotherLearnersRecord (phpunit) -->
- **GIVEN** a user is a member of `learners` only
- **AND** schema `Course` (Tier 3, Profile 3b) declares `authorization.read: ["authenticated"]`
- **AND** schema `GradeEntry` (Tier 2, no schema-level block) exists with an object owned by a DIFFERENT learner
- **WHEN** that user `GET`s a `Course` object, and separately `GET`s the `GradeEntry` object
- **THEN** the `Course` read succeeds (catalogue: wide read, learners included)
- **AND** the `GradeEntry` read is refused with **404** and its create with **403** (learner-attributed: no group grant for `learners`, per REQ-001). 404, not 403 — OpenRegister's `ObjectsController` deliberately remaps a read denial to Not Found so the denial reveals nothing about whether the object exists ("Mirror show(): 404, not 403/500, so denial reveals nothing"). Writes still surface as a true 403. Verified live 2026-08-19.
- **AND** this is the corrected rule this change actually implements: not "learners read nothing," but "learners read the catalogue, never another learner's record"

#### Scenario: Write is staff-only in both profiles, but which staff differs

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testWriteStaffDiffersBetweenGradeScaleAndLesson (phpunit) -->
- **GIVEN** schema `GradeScale` (Profile 3a) declares `authorization.update: ["compliance-officers","team-leads"]`
- **AND** schema `Lesson` (Profile 3b) declares `authorization.update: ["instructors","hr","compliance-officers","team-leads"]`
- **AND** a user is a member of `instructors` only
- **WHEN** that user attempts to update a `GradeScale` object, and separately a `Lesson` object
- **THEN** the `GradeScale` update is refused (Profile 3a deliberately excludes `instructors`)
- **AND** the `Lesson` update succeeds (Profile 3b includes `instructors` — they author lesson content)
- **AND** both blocks override the register cascade entirely for their own schema (most-specific-wins — never merged with it)

### Requirement: REQ-004: The register's OAuth2 scope map declares the canonical eight group ids
`lib/Settings/scholiq_register.json`'s `components.securitySchemes.oauth2.flows.authorizationCode.scopes` map SHALL list all eight canonical group ids (`instructors`, `hr`, `compliance-officers`, `team-leads`, `learners`, `coordinators`, `guardians`, `administration-managers`), each with a human-readable description, independent of whether every group appears in every schema's authorization block. Only four of the eight (`instructors`, `hr`, `compliance-officers`, `team-leads`) are referenced by an authorization block this change writes. The other four — `learners` (deliberately excluded from every authorization block per REQ-001's staff-only cascade — see design.md's Residual Exposure section), and `coordinators`/`guardians`/`administration-managers` (not yet assigned any permission, reserved for the sibling `fix-dead-role-gates` change) — are declared SOLELY via the scope map. Declaring a group via the scope map alone, with no authorization-block reference, is a documented, independent path supported by `RbacGroupCollector::fromScopeMap()`.

#### Scenario: The scope map alone yields every group this register depends on

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testScopeMapListsTheEightCanonicalGroupsAndNoReservedPrincipal (phpunit) -->
- **GIVEN** the completed register file
- **WHEN** the scope map is read in isolation, without walking any `authorization` block
- **THEN** all eight group ids are present
- **AND** `admin` and `public` are absent (reserved principals are never provisioned — `RbacGroupCollector::RESERVED_PRINCIPALS`)

#### Scenario: A group declared only in the scope map, referenced by no authorization block, is still provisioned

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testLearnersIsProvisionedFromTheScopeMapOnly (phpunit) -->
- **GIVEN** `learners` appears in the scope map but in no register, schema, or property `authorization` block anywhere in the file (REQ-001 deliberately assigns it no role)
- **WHEN** `RbacGroupCollector::fromDocument()` collects group ids
- **THEN** `learners` is included in the result (via `fromScopeMap()`, unioned with the authorization-derived set)
- **AND** the next import provisions `learners` as a real Nextcloud group, exactly as it would if an authorization block referenced it — the group exists and is ready for object-level scoping to reference later (see design.md's Residual Exposure section), even though no CURRENT authorization block grants it anything

### Requirement: REQ-005: Declaring the authorization blocks and scope map provisions all eight groups as real Nextcloud groups
Once the register declares the blocks in REQ-001 through REQ-004, the next configuration import SHALL cause OpenRegister's `GroupProvisioner` to create every declared group id that does not already exist, as a real Nextcloud group, visible via `OCP\IGroupManager` and the `/cloud/groups` OCS endpoint. Provisioning is create-only: the created groups start with zero members and therefore deny every caller until an administrator populates them — that is OpenRegister's documented contract, not a defect of this change. This holds equally for the four groups this change's authorization blocks reference (`instructors`, `hr`, `compliance-officers`, `team-leads`) and the four declared only via the scope map (`learners`, `coordinators`, `guardians`, `administration-managers`).

#### Scenario: An import that previously created nothing now creates all eight groups
@e2e exclude partly covered by tests/Unit/Settings/RbacGroupsRegisterTest.php::testScopeMapListsTheEightCanonicalGroupsAndNoReservedPrincipal (phpunit: the scope map lists the eight ids). Creating the groups on import is OpenRegister's GroupProvisioner and is not driven in this app.
- **GIVEN** none of the eight canonical group ids exists as a Nextcloud group before import (the measured pre-change state: `GET /cloud/groups` matched zero `/scholiq/i`-adjacent or role-named groups for this app)
- **WHEN** the updated `scholiq_register.json` is imported
- **THEN** a subsequent `GET /cloud/groups` lists all eight group ids
- **AND** each of the eight has zero members immediately after import

#### Scenario: A group deleted by an administrator is restored on the next import, even if content is otherwise unchanged
@e2e exclude partly covered by tests/Unit/Settings/RbacGroupsRegisterTest.php::testLearnersIsProvisionedFromTheScopeMapOnly (phpunit: learners is declared in the scope map, so it is provisioned). Restoring a deleted group before the import skip check is OpenRegister behaviour and is not driven in this app.
- **GIVEN** the register's stored content hash already matches the file (a re-import would otherwise be a no-op)
- **AND** an administrator has since deleted the `learners` Nextcloud group by hand
- **WHEN** the register is imported again
- **THEN** `learners` exists again as a Nextcloud group (OpenRegister provisions declared groups before the import skip check, per `openregister/openspec/specs/rbac-scopes/spec.md`'s "Declared groups MUST be provisioned before the import skip check" requirement)

#### Scenario: A ninth group, `authenticated`, is NOT provisioned: it is a reserved pseudo-principal
@e2e exclude partly covered by tests/Unit/Settings/LearnerRecordAccessIsOwnRecordOnlyTest.php::testTheScopeMapNamesNoPseudoPrincipalAsAGroup (phpunit: the scope map names none of authenticated, public or admin as a group, while the Tier-3 catalogue read still uses authenticated) and RbacGroupsRegisterTest::testScopeMapListsTheEightCanonicalGroupsAndNoReservedPrincipal (the eight ids). That the import creates no such group is OpenRegister's RbacGroupCollector and is not driven in this app.
- **GIVEN** REQ-003's 21 Tier-3 schemas each declare `authorization.read: ["authenticated"]` as a literal string
- **AND** `RbacGroupCollector::RESERVED_PRINCIPALS` is `['admin', 'public', 'authenticated']`, because `PermissionHandler` and `MagicRbacHandler` treat `authenticated` as a pseudo-group (any logged-in user qualifies), never as a real, membership-tested group
- **WHEN** the register is imported
- **THEN** `GET /cloud/groups` lists the eight canonical ids and NO group named `authenticated` (or `public`)
- **AND** this supersedes the earlier behaviour, where `authenticated` was provisioned as an empty ninth group; the collector now skips it like `admin` and `public`

### Requirement: REQ-006: The `x-openregister-authorization` decoy key is removed from every schema that carries it
Twenty schemas carry an `x-openregister-authorization` key that no OpenRegister code path reads (`Schema`, `PermissionHandler`, `OasService`, and `RbacGroupCollector` all read the bare `authorization` key only). This change SHALL remove that key from all twenty: replaced by a real `authorization` block on the 9 that overlap with REQ-002/REQ-003's named schemas (`DossierNote`, `BehaviourIncident`, `ProctoringSession`, `TlvApplication`, `BsaDecision`, `BsaWarning`, `PeerReview`, `ReportPeriod`, `Room` — the Tier-1/Tier-3 overlap), and deleted outright on the remaining 11 (`SovereigntyPolicy`, `XapiStatement`, `Application`, `ExamAccommodation`, `ReportCard`, `SupportRequest`, `DeliberationRecord`, `EngagementRiskThreshold`, `EngagementRiskFlag`, `AccessibilityStatement`, `AccessibilityLimitation`), which fall back cleanly to the Tier-2 register cascade with no schema-level key at all.

#### Scenario: A decoy-only schema has no leftover authorization-shaped key after this change
<!-- @e2e exclude covered by RbacGroupsRegisterTest::testNoSchemaCarriesTheDecoyAuthorizationKey (phpunit) -->
- **GIVEN** schema `SupportRequest` carried `x-openregister-authorization` before this change and is not named in REQ-002 or REQ-003
- **WHEN** the register file is inspected
- **THEN** `SupportRequest` has no `x-openregister-authorization` key
- **AND** the only authorization-shaped key it can carry is the bare `authorization` block OpenRegister enforces (it has one since a later change declared its own grantees)

#### Scenario: A schema that gets a real block has the decoy key removed, not merely superseded

<!-- @e2e exclude covered by RbacGroupsRegisterTest::testNoSchemaCarriesTheDecoyAuthorizationKey (phpunit) -->
- **GIVEN** schema `DossierNote` carried both content that looked like a working `create` rule under `x-openregister-authorization` and this change's real `authorization` block (Profile A)
- **WHEN** the register file is inspected after this change
- **THEN** `DossierNote` has no `x-openregister-authorization` key
- **AND** a reader inspecting the schema sees exactly one authorization-shaped key, and it is the one OpenRegister enforces

### Requirement: An own-group scope kind grants read access via a caller's Nextcloud group membership
`Cohort` SHALL declare an explicit `authorization` block reproducing the register cascade's `read`/`create`/`update` grantees
(`instructors`, `hr`, `compliance-officers`, `team-leads`) plus one additional conditional `read` entry:
`{group: "authenticated", match: {ncGroupId: {"$in": "$user.groups"}}}`. Any authenticated caller who is a member of the
Nextcloud group named by that specific `Cohort` object's own `ncGroupId` property SHALL be granted read, independently of
holding any staff role. This SHALL NOT narrow any grant the register cascade already provided.

#### Scenario: A non-staff member of the cohort's own Nextcloud group can read it
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testANonStaffMemberOfTheCohortsOwnGroupReadsIt (phpunit) -->
- **GIVEN** a `Cohort` with `ncGroupId: "cohort-7a-2026"`
- **AND** a caller who is a member of the Nextcloud group `cohort-7a-2026` but not of `instructors`/`hr`/`compliance-officers`/`team-leads`
- **WHEN** the caller reads that `Cohort`
- **THEN** access is granted via the own-group conditional entry

#### Scenario: Staff access is unchanged
- **GIVEN** a caller in the `instructors` group
- **WHEN** they read, create, or update any `Cohort`
- **THEN** access is granted exactly as before this change

<!-- @e2e exclude Declarative RBAC condition, verified by RbacScopeKindsRegisterTest asserting the exact authorization shape; enforcement itself runs in OpenRegister core (ConditionMatcher/OperatorEvaluator), not learniq PHP. -->

### Requirement: A care-team scope kind grants read access via an array-of-user-ids property
`DossierNote` SHALL gain a `careTeamUserIds` property (array of Nextcloud user ids, default `[]`) and one additional
conditional entry appended to its existing `authorization.read` array: `{group: "authenticated", match: {careTeamUserIds:
{"$contains": "$userId"}}}`. Any Nextcloud user id named in a note's `careTeamUserIds` SHALL be granted read, additive to
the existing instructors/compliance-officers/author grants. `create` and `update` SHALL remain unchanged (staff-only).

#### Scenario: A named care-team member can read a note they did not author
<!-- @e2e exclude covered by ConditionalReadEntriesTest::testANamedCareTeamMemberReadsANoteTheyDidNotAuthor (phpunit) -->

- **GIVEN** a `DossierNote` authored by `mentor-1` with `careTeamUserIds: ["coordinator-3"]`
- **WHEN** `coordinator-3` reads the note
- **THEN** access is granted via the care-team conditional entry, even though `coordinator-3` is neither the author nor
  necessarily in the `instructors`/`compliance-officers` groups

#### Scenario: An uninvolved staff member outside the existing floor is still denied
- **GIVEN** the same note
- **WHEN** a caller who is not in `instructors`/`compliance-officers`, is not the author, and is not named in
  `careTeamUserIds` attempts to read it
- **THEN** access is denied

<!-- @e2e exclude Declarative RBAC condition, verified by RbacScopeKindsRegisterTest asserting the exact authorization shape and the new property's default; enforcement runs in OpenRegister core. -->
