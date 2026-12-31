# mcp-tool-surface Specification

## Purpose
The tools an AI agent can use on learniq. OpenRegister derives them from the `x-openregister-mcp` dialect on
five curated schemas; learniq writes no MCP tool code of its own. The surface reads only, exposes no learner
personal data or exam content, hides draft and archived content from non-admin callers, and offers only
search filters that are real properties of their schema.

## Requirements

### Requirement: Exactly five curated schemas declare the MCP dialect (REQ-001)
Learniq MUST declare `x-openregister-mcp` on exactly five schemas: `course`, `lesson`, `programme`, `assignment`, `regulation`, and MUST NOT declare it on any other schema in the Learniq register. `session` was on the July list and is now OFF: it gained `affectedLearnerIds` and `substituteTeacherId`, and the dialect cannot hide a property. The declaration MUST live at `components.schemas.<schema>.configuration["x-openregister-mcp"]` (the path `SchemaDerivedToolProvider` reads via `$schema->getConfiguration()`), and MUST carry `enabled: true`. Every other schema MUST have no `x-openregister-mcp` key at all, so that it derives no tool.

#### Scenario: The derived catalogue contains only the curated schemas
- GIVEN the Learniq register is imported
- WHEN OpenRegister's `SchemaDerivedToolProvider` builds the tool catalogue for app id `learniq`
- THEN it exposes tools for exactly the schemas `course`, `lesson`, `programme`, `assignment`, `regulation`
- AND no tool exists for `learner-profile`, `enrolment`, `grade-entry`, `attendance-record`, `submission`, `assessment`, `item`, `item-bank`, `cohort`, `material`, or any other schema
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

#### Scenario: A schema without the dialect derives nothing
- GIVEN the `grade-entry` schema has no `configuration["x-openregister-mcp"]` key
- WHEN the derived catalogue is built
- THEN no `learniq.grade-entry.*` tool is registered
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

### Requirement: The MCP surface is read-only — no write verb is declared (REQ-002)
Every declared verb MUST be `search` or `get`, MUST set `scope: "read"`, and MUST set `readOnlyHint: true`. Learniq MUST NOT declare `create`, `update`, or `delete` on any schema. Rationale (binding): `course.lifecycle`, `lesson.lifecycle`, and `assignment.lifecycle` are themselves the gate between draft and learner-visible content, so an `update` verb on any exposed schema is a publish verb; the dialect cannot express a lifecycle-scoped precondition, so no write verb may be declared until it can.

#### Scenario: No derived tool mutates a Learniq object
- GIVEN the derived catalogue for app id `learniq`
- WHEN every tool in it is inspected
- THEN each tool id ends in `.search` or `.get`
- AND no tool id ends in `.create`, `.update`, or `.delete`
- AND every tool declares `scope: "read"` and `readOnlyHint: true`
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

### Requirement: No learner personal data and no exam content is exposed (REQ-003)
Learniq MUST NOT declare the MCP dialect on any schema carrying learner-identifiable data or exam content, at any verb — including `get`. This covers, without limitation: `learner-profile` (holds `bsnEncrypted`, `birthDate`, `parentIds`), `enrolment`, `submission`, `grade-entry`, `final-grade`, `assessment-result`, `competency-attainment`, `attendance-record`, `attendance-flag`, `lesson-completion`, `xapi-statement`, `engagement-score`, `engagement-risk-flag`, `bsa-trajectory`, `bsa-progress-flag`, `bsa-warning`, `bsa-decision`, `fraud-case`, `exemption-case`, `deliberation-record`, `attestation`, `credential`, `external-training-record`, `learning-plan`, `learning-plan-evaluation`, `signature`, `support-request`, `tlv-application`, `grade-notification`, `conference-signup`, `conference-slot`, `conference-report`, `praktijkopleider`, `bpv-placement`, `praktijkovereenkomst`, `pok-signature`, `werkproces-assessment`, `bpv-visit-report`, `teacher-availability`, `session` (holds `affectedLearnerIds` and `substituteTeacherId`), and `cohort` (holds `learnerIds`/`teacherIds` — a class roster). It covers the AVG art. 9 special-category schemas `excuse-request` (absence reasons are health data about a minor) and `proctoring-session` (behavioural exam-surveillance artefacts). It covers the exam-integrity schemas `item` (holds `correctResponse`), `item-bank`, and `assessment` (holds `itemRefs`, `passMark`). It covers `material`, which has no `lifecycle` property and therefore cannot carry the conditional-read rule of REQ-005, while being reachable from `assignment.briefingMaterialIds` — exposing it would route around the `assignment` gate.

#### Scenario: A learner-data schema derives no tool even for a single-object fetch
- GIVEN a caller asks the agent for one pupil's grade by object id
- WHEN the agent searches its tool catalogue
- THEN no `learniq.grade-entry.get` tool exists to call
- AND no `learniq.learner-profile.get` tool exists to call
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

#### Scenario: Exam item banks are unreachable from the agent surface
- GIVEN a student-facing agent session
- WHEN the tool catalogue is enumerated
- THEN no `learniq.item.*`, `learniq.item-bank.*`, or `learniq.assessment.*` tool is present
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

### Requirement: Every declared search filter is a real property of its schema (REQ-004)
Every entry in a `search.filters` list MUST be the name of a property that exists in that schema's `properties` block. OpenRegister's `McpAnnotationValidator::validateFilters()` rejects an unknown filter with `mcp-unknown-filter-property` and fails the register import, so an incorrect list is a hard import failure, not a silent degradation. The declared filters MUST be: `course` → `code`, `level`, `language`, `lifecycle`, `mandatoryTraining`, `regulationSlug`; `lesson` → `courseId`, `contentType`, `lifecycle`, `mandatoryTraining`; `programme` → `code`, `level`, `lifecycle`; `assignment` → `courseId`, `sessionId`, `cohortId`, `lifecycle`; `regulation` → `slug`, `active`, `audienceScope`, `requiresAnnualRenewal`, `lifecycle`.

#### Scenario: The register imports without a dialect validation error
- GIVEN the five curated schemas declare their `search.filters`
- WHEN the Learniq register is imported into OpenRegister
- THEN `McpAnnotationValidator::validate()` returns no `mcp-unknown-filter-property` error
- AND no `mcp-unknown-verb`, `mcp-bad-scope`, `mcp-bad-hint`, or `mcp-missing-enabled` error is returned
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

### Requirement: Draft and archived content is not readable by non-admin callers (REQ-005)
Each exposed schema MUST carry an `authorization.read` list that gives the staff groups allowed to write it unconditional read and restricts every other signed-in user to the schema's live lifecycle values: `course`, `lesson`, `programme` → staff `instructors`, `hr`, `compliance-officers`, `team-leads`, plus `{"group": "authenticated", "match": {"lifecycle": {"$eq": "published"}}}`; `assignment` → the same staff, plus `{"lifecycle": {"$in": ["published", "closed"]}}`; `regulation` → staff `compliance-officers`, `team-leads`, plus `{"lifecycle": {"$eq": "published"}}`. Nextcloud admins keep full read through OpenRegister's admin bypass; `admin` is not a declared group and MUST NOT be listed. This requirement replaces, and MUST land in the same change as, the hand-written non-admin lifecycle gate in `LearniqToolProvider`; the rule is stricter than the old one because it applies to the REST API and the UI as well.

#### Scenario: A non-admin search returns no draft courses
- GIVEN a draft course and a published course exist
- AND the caller is a signed-in user in none of the staff groups
- WHEN `learniq.course.search` is invoked with no filters
- THEN only the published course is returned
- AND the draft course is absent from the result set
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

#### Scenario: A non-admin get on a draft course is denied
- GIVEN a course with `lifecycle: draft`
- AND the caller is a signed-in user in none of the staff groups
- WHEN `learniq.course.get` is invoked with that course's id
- THEN OpenRegister's RBAC read check denies the object
- AND the draft course's existence is not disclosed to the caller
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

#### Scenario: An admin still sees drafts
- GIVEN a course with `lifecycle: draft`
- AND the caller is a Nextcloud admin
- WHEN `learniq.course.search` is invoked
- THEN the draft course is returned
<!-- @e2e exclude MCP tool catalogue and register access rules, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

### Requirement: No hand-written MCP tool code remains in Learniq (REQ-006)
Learniq MUST NOT ship any `IMcpToolProvider` implementation and MUST NOT register an `mcpProvider` alias, because a hand-written provider tool takes precedence over a derived tool and would shadow the dialect surface. Learniq MAY ship curated `#[McpTool]` methods on services listed by an `IMcpScannableServices` implementation registered under `OCA\OpenRegister\Mcp\IMcpScannableServices::learniq`, and MUST do so only for what the derived surface cannot safely provide: governed write actions (REQ-007 to REQ-010) and field-minimised reads (REQ-011). Every curated tool id MUST be 2-segment (`learniq.{toolName}`) so it can never collide with a derived `learniq.{schema}.{verb}` id, and every curated tool MUST declare `scope`, `subject`, `action` and the three hints.

#### Scenario: The derived tools are not shadowed
- GIVEN the learniq register declares the dialect
- WHEN the MCP tool catalogue for app id `learniq` is enumerated
- THEN `learniq.course.search` and `learniq.course.get` are present
- AND `learniq.listCourses` and `learniq.getCourseDetails` are absent
<!-- @e2e exclude Backend catalogue enumeration, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->

#### Scenario: The app registers no tool provider
- GIVEN learniq is installed and enabled
- WHEN the container is asked for `OCA\OpenRegister\Mcp\IMcpToolProvider::learniq`
- THEN no service is registered under that alias
- AND `OCA\OpenRegister\Mcp\IMcpScannableServices::learniq` resolves to `LearniqScannableServices` returning `[LearniqAgentTools::class]`
<!-- @e2e exclude DI registration shape, no UI; pinned by tests/Unit/Service/LearniqAgentToolsTest.php. -->

### Requirement: Write actions are curated tools with declared scope (REQ-007)
Learniq MUST expose exactly three write tools as `#[McpTool]` methods on `LearniqAgentTools`: `learniq.enrolLearner` (subject `enrolment`, action `create`), `learniq.recordAttendance` (subject `attendance`, action `create`) and `learniq.gradeSubmission` (subject `grade`, action `propose`), each with scope `create` and `readOnlyHint: false`. No tool in this change MAY declare scope `update` or `delete`; revoking, un-enrolling and overwriting a grade need their own change. Issuing a credential is not a tool: a credential is signed and leaves the instance the moment it exists, the schema has no draft state a teacher could accept, and decision rule "every AI-assisted action is a draft the teacher accepts" (LANE-RULES-R2) therefore rules it out until the schema gains one.

#### Scenario: The catalogue carries exactly three write tools with honest metadata
- GIVEN the curated tools on `LearniqAgentTools`
- WHEN every tool with a non-read scope is inspected
- THEN exactly `enrolLearner`, `recordAttendance` and `gradeSubmission` are found
- AND each declares scope `create`, `readOnlyHint: false`, a subject and an action
<!-- @e2e exclude Backend catalogue metadata, no UI; pinned by tests/Unit/Service/LearniqAgentToolsTest.php. -->

### Requirement: Every write tool delegates to the existing guarded path and cannot bypass a gate (REQ-008)
Each write tool MUST call `ActionAuthService::requireAction()` with its own action id (`mcp.enrol-learner`, `mcp.record-attendance`, `mcp.grade-submission`, seeded admin-only in `lib/actions.seed.json` per ADR-023) before any read or write, validate its arguments, read every referenced object with the caller's own rights, and write through `ObjectService::saveObject()` in the caller's session with RBAC on: the path the app's own screens use, so every lifecycle guard and register access rule runs unchanged. A write that a guard or an access rule refuses MUST reach the agent as that refusal and MUST store nothing.

#### Scenario: A guard rejection reaches the agent unchanged
- GIVEN a guard refuses the grade (for example, the report period is locked)
- WHEN `learniq.gradeSubmission` is invoked for it
- THEN the tool answers `{ok: false, error: {code: "refused", message: <the guard's message>}}`
- AND no grade-entry object is created
<!-- @e2e exclude Backend gate parity, no UI; pinned by tests/Unit/Service/LearniqAgentToolsTest.php. -->

#### Scenario: The ADR-023 matrix gates the tool before any domain logic
- GIVEN a caller whose groups are not granted the tool's action in the matrix
- WHEN any write tool is invoked
- THEN the tool answers with a refusal
- AND no object is read or written

<!-- @e2e exclude covered by LearniqAgentToolsTest::testActionMatrixGatesBeforeAnyWrite (phpunit): all three write tools answer not-ok, nothing is saved and no object is read -->
### Requirement: An agent grade is a concept a teacher publishes (REQ-009)
`learniq.gradeSubmission` MUST write the grade as a `GradeEntry` in lifecycle `concept`, with `sourceKind: assignment-submission`, exactly as the marking screen does; it MUST NOT publish, revise or invalidate a grade. Only a teacher publishing the concept in the gradebook (the `publish` transition, guarded by `ReportPeriodLockGuard`) makes the grade visible or counts it. Human approval of the tool call itself is hermiq's confirm gate (hermiq agent-guardrails: a confirm-classified tool call waits for an approved, unconsumed Approval); learniq does not stage proposals or verify approval tokens of its own. `enrolLearner` writes a `pending` enrolment and `recordAttendance` writes or corrects one record; both are reversible and not certifying.

#### Scenario: An agent-proposed grade stays invisible until a teacher publishes it
- GIVEN an agent proposes a grade for a handed-in submission
- WHEN the tool completes
- THEN a `GradeEntry` in lifecycle `concept` exists for the learner
- AND the learner does not see it until a teacher publishes it

<!-- @e2e exclude covered in part by LearniqAgentToolsTest::testGradeIsAConceptAndGuardRefusalsPassThrough (phpunit): the saved GradeEntry is a concept; the learner's view of a concept is the register lifecycle and is not asserted here -->
### Requirement: Every agent write says it was made by a tool (REQ-010)
Every write through a curated tool MUST carry, on the record itself, the calling user (`markedBy`, `grader`) and a note naming the tool (`learniq.<tool>`) in the record's reason or comment field. OpenRegister's attribute tool provider records one immutable audit entry per invocation with the tool id and the calling user (REQ-ATTR-004), and hermiq's run log names the agent; learniq does not see the agent identity and does not invent one.

#### Scenario: A grade proposed by an agent is answerable as such
- GIVEN a grade written through `learniq.gradeSubmission`
- WHEN a teacher reads the grade
- THEN its `grader` is the calling user and its comment names `learniq.gradeSubmission`
<!-- @e2e exclude Backend record content, no UI; pinned by tests/Unit/Service/LearniqAgentToolsTest.php. -->

### Requirement: The expiring-credentials read is a closed, minimised projection (REQ-011)
`learniq.listExpiringCredentials` MUST be the only credential-reading tool, scope `read`, and MUST return per row exactly: `credentialId`, `learnerId`, `learnerDisplayName`, `courseId`, `courseTitle`, `expiresAt` and `renewalCourseSlug`. It MUST NOT return `edciPayload`, `openbadges3Payload`, `signature`, `walletAttestationRef`, `verificationUrl`, any wallet field, or any `LearnerProfile` field. The list is closed: adding a field needs a spec change argued against `scholiq-mcp-adoption` REQ-003. Results MUST be read with the caller's own rights, so an agent sees only credentials its human principal may see.

#### Scenario: The renewal sweep works on minimised data alone
- GIVEN credentials expiring before a date exist
- WHEN an agent runs `learniq.listExpiringCredentials(before)` and then `learniq.enrolLearner` per row into the renewal course
- THEN each row carries exactly the seven fields and nothing more
- AND no wallet, signature or payload field crossed the MCP boundary

<!-- @e2e exclude covered in part by LearniqAgentToolsTest::testExpiringCredentialsAreAClosedProjection (phpunit): each row carries exactly the seven fields and no signature or payload; the follow-up enrolLearner call per row is proven by testEnrolIsPendingAndIdempotent -->
#### Scenario: No derived credential tool exists beside the curated read
- GIVEN the learniq register
- WHEN it is inspected for MCP declarations
- THEN the `credential` schema declares none
<!-- @e2e exclude Register shape, no UI; pinned by tests/Unit/Register/McpDialectRegisterTest.php. -->
