# exam-board Specification

## Purpose
Let the exam board handle exemption requests and fraud cases, each decided with a rationale. A granted exemption feeds grading, a proven fraud carries a capped sanction and an appeal term the school sets, 42 days by default, and the accused learner does not see the hearing record.
## Requirements
### Requirement: Persist exam-board domain objects in OpenRegister
The system MUST persist `ExemptionCase` and `FraudCase` as OpenRegister objects. `ExemptionCase` has
`x-openregister-lifecycle` `submitted → in-assessment → granted | rejected | withdrawn`. `FraudCase` has
`x-openregister-lifecycle` `reported → hearing-scheduled → heard → decided`, with `dismissed` reachable from
`reported` or `hearing-scheduled`. Both carry `x-openregister-processing` GDPR metadata (`rechtsgrond:
legal-obligation`, per WHW art. 7.13) matching the fleet's `ExternalTrainingRecord` precedent for
sensitive-record schemas.

#### Scenario: Exam-board objects persisted in OpenRegister

<!-- @e2e exclude covered by DomainSchemaPersistenceTest::testExamBoardCasesCarryLifecycleAndProcessing (phpunit) -->

- **GIVEN** the exam-board domain schemas are registered
- **WHEN** a learner creates an `ExemptionCase` and a teacher creates a `FraudCase`
- **THEN** each is stored as an OpenRegister object carrying its declared `x-openregister-lifecycle` and
  `x-openregister-processing` GDPR metadata

### Requirement: ExemptionCase evidence uses OpenRegister file attachments
`ExemptionCase` MUST attach evidence via OpenRegister's native file-attachment mechanism (`@self.files`), not
a bespoke schema property — the same convention `ExternalTrainingVerificationGuard` already reads for
`ExternalTrainingRecord`.

#### Scenario: Evidence attachments are read via the OR attachment list

<!-- @e2e exclude register declaration; covered by ExamCaseEvidenceRegisterTest::testEvidenceIsNotAPropertyOfTheCase (phpunit: neither case schema carries a property that stores files). The dossier view does not list the attachments yet. -->

- **GIVEN** an `ExemptionCase` with one or more uploaded evidence files
- **WHEN** `ExemptionDecisionGuard` or the detail view inspects the case
- **THEN** evidence is read from the object's OpenRegister attachment list (`@self.files`), not a schema
  property that duplicates file storage

### Requirement: ExemptionCase decisions require a rationale and policy reference
`ExemptionCase.grant` and `.reject` MUST NOT succeed unless `decisionRationale` and `policyReference` are set
on the transition payload, enforced by `ExemptionDecisionGuard` (an ADR-031 lifecycle-guard exception —
combines an evidence-completeness precondition with actor-role scoping, neither expressible declaratively).

#### Scenario: Grant or reject blocked without a rationale and policy reference

<!-- @e2e exclude lifecycle guard; covered by ExemptionDecisionGuardTest::testNeitherFieldSetBlocks and ::testBothFieldsSetAllowsTransition (phpunit) -->

- **GIVEN** an `ExemptionCase` in `in-assessment` with no `decisionRationale`/`policyReference` supplied
- **WHEN** an exam-board member attempts `grant` or `reject`
- **THEN** `ExemptionDecisionGuard` blocks the transition
- **AND** once both fields are supplied, the transition succeeds

### Requirement: A granted exemption feeds grading through the existing publish path
On `ExemptionCase.grant`, the system MUST create a `GradeEntry` via `ExemptionGrantHandler` (an
`ObjectTransitionedEvent` listener, the same cross-schema-side-effect shape as `ExcuseApprovalHandler`) with
`sourceKind: exemption`, `value: null`, `curriculumPlanId`/`componentId` copied from the `ExemptionCase`, and
`exemptionCaseId` set to the case's id, then drive that `GradeEntry` through its *existing* `publish`
transition (not a raw field write), so the standard audit trail and `gradePublished` notification fire
unchanged.

#### Scenario: Granting an exemption creates and publishes a GradeEntry

<!-- @e2e exclude server-side transition listener; covered by ExemptionGrantHandlerTest::testGrantedCaseCreatesAndPublishesGradeEntry (phpunit) -->

- **GIVEN** an `ExemptionCase` for `curriculumPlanId`/`componentId` reaches `granted`
- **WHEN** `ExemptionGrantHandler` processes the transition
- **THEN** a `GradeEntry` with `sourceKind: exemption`, `value: null`, and `exemptionCaseId` set is created
  and published via the existing `publish` transition
- **AND** the existing `gradePublished` notification fires exactly as it would for any other published entry

### Requirement: FraudCase links to contested work before or after a GradeEntry exists
`FraudCase` MUST carry the same `sourceKind`/`submissionId`/`assessmentResultId`/`sessionId` shape as
`GradeEntry`, so a case can be filed the moment a submission or result exists, plus an optional nullable
`contestedGradeEntryId` set once a `GradeEntry` exists for the same work.

#### Scenario: A fraud case is filed before any GradeEntry exists
<!-- @e2e exclude covered by ExamBoardCaseRegisterTest::testAFraudCaseIsFiledBeforeAnyGradeEntryExists (phpunit) -->

- **GIVEN** a `Submission` with no associated `GradeEntry` yet
- **WHEN** a teacher files a `FraudCase` with `sourceKind: assignment-submission` and `submissionId` set
- **THEN** the `FraudCase` is created with `contestedGradeEntryId: null`
- **AND WHEN** a `GradeEntry` for that submission is later created, it is possible to set
  `contestedGradeEntryId` to link them

### Requirement: FraudCase decisions require a verdict, rationale, and — when fraud is proven — a capped sanction
`FraudCase.decide` (`heard → decided`) MUST NOT succeed unless `verdict` (`fraud-proven | unfounded`) and
`decisionRationale` are set. When `verdict: fraud-proven`, `sanctionType`, `sanctionDurationMonths` (integer,
maximum 12 — "up to one-year exclusion" per source 6597 / story 10070), and `sanctionScope` MUST also be set.
Enforced by `FraudCaseDecisionGuard` (an ADR-031 lifecycle-guard exception).

#### Scenario: Decide blocked without a verdict and rationale

<!-- @e2e exclude covered by FraudCaseDecisionGuardTest::testMissingVerdictOrRationaleBlocks (phpunit) -->

- **GIVEN** a `FraudCase` in `heard` with no `verdict`/`decisionRationale` supplied
- **WHEN** an exam-board member attempts `decide`
- **THEN** `FraudCaseDecisionGuard` blocks the transition

#### Scenario: A fraud-proven verdict requires a capped sanction

<!-- @e2e exclude covered by FraudCaseDecisionGuardTest::testFraudProvenWithoutSanctionBlocks, FraudCaseDecisionGuardTest::testFraudProvenWithSanctionDurationOverCapBlocks, FraudCaseDecisionGuardTest::testEverySanctionBoundary (phpunit) -->

- **GIVEN** a `FraudCase` in `heard` with `verdict: fraud-proven` and `decisionRationale` set, but no
  sanction fields
- **WHEN** `decide` is attempted
- **THEN** `FraudCaseDecisionGuard` blocks it until `sanctionType`, `sanctionScope`, and a
  `sanctionDurationMonths` of at most 12 are supplied

### Requirement: A decided FraudCase stamps the appeal deadline from the school's appeal term
When `FraudCase.decide` succeeds, `FraudCaseDecisionGuard` MUST stamp `appealDeadline` onto the transition
payload as `decidedAt` plus the school's appeal term in days (app setting `examBoardAppealDays`, default 42, the CBE 6-week appeal window, journey 1745; set on learniq/LqSettings under Examencommissie, decision 333) — a guard-stamped computed
field, the same pattern `ExternalTrainingVerificationGuard` uses for `verifiedBy`/`verifiedAt`, not a
declarative `x-openregister-calculations` expression (this register's calculation DSL has confirmed
precedent only for `today()` comparisons, not date arithmetic).

#### Scenario: Deciding a case stamps the appeal deadline

<!-- @e2e exclude covered by FraudCaseAppealDeadlineActionTest::testDecidedAtAndAppealDeadlineEndUpOnTheSavedObject (phpunit) -->

- **GIVEN** a `FraudCase` in `heard` with a valid decision payload
- **WHEN** `decide` succeeds
- **THEN** `decidedAt` is set to the current time and `appealDeadline` is stamped at `decidedAt` plus the school's appeal term, 42 days by default

#### Scenario: The school sets its own appeal term

<!-- @e2e exclude covered by AppealTermBoundsTest::testTheShortestTermAndLeadingZeros, AppealTermTest::testAStoredValueReadsAsItsTermOrTheDefault, FraudCaseAppealDeadlineActionTest::testTheSchoolsOwnAppealTermSetsTheDeadline (phpunit) -->
- **GIVEN** an administrator sets the appeal term to 28 days on the settings page under Examencommissie
- **WHEN** a case is decided afterwards
- **THEN** `appealDeadline` is `decidedAt + 28 days`, and the case page shows that date; cases decided earlier keep their deadline

### Requirement: A fraud-proven decision invalidates a still-concept contested GradeEntry
The system MUST drive a linked, still-`concept` `GradeEntry` through its new `invalidate` transition
(`concept → invalidated`) when its `FraudCase` completes `decide` with `verdict: fraud-proven`, via
`FraudCaseDecisionHandler` (an `ObjectTransitionedEvent` listener), guarded by `FraudCaseInvalidationGuard`,
which verifies the linked `FraudCase` is `decided` with `verdict: fraud-proven`. This is the terminal path —
invalidated `GradeEntry`s are never published.

#### Scenario: A fraud-proven decision invalidates the blocked, still-concept entry

<!-- @e2e exclude covered by FraudCaseDecisionHandlerTest::testFraudProvenInvalidatesConceptContestedEntry, FraudCaseBlockGuardTest::testOpenFraudCaseBlocksPublish (phpunit) -->
- **GIVEN** a `GradeEntry` in `concept` with `fraudCaseId` set, blocked from publishing by
  `FraudCaseBlockGuard` while its `FraudCase` is open
- **WHEN** the `FraudCase` reaches `decided` with `verdict: fraud-proven`
- **THEN** `FraudCaseDecisionHandler` drives the `GradeEntry` through `invalidate`
- **AND** the `GradeEntry` never becomes `published`

### Requirement: ExemptionCase and FraudCase notifications reach exam-board members and the affected parties
`ExemptionCase` creation MUST notify `groups: [compliance-officers]`, the NC group that is the exam board in this
app (`DashboardRoleService::EXAM_BOARD_GROUP`); `grant`/`reject` MUST notify the requesting learner
(`field: learnerUserId`). `FraudCase` creation MUST notify `groups: [compliance-officers]`; `decide` MUST notify
both the accused learner and the reporter (`field: accusedLearnerUserId`, `field: reporterId`) — the verified
notification dialect only (ADR-031), no imperative dispatch.

#### Scenario: Exam-board members are notified of a new case
@e2e exclude partly covered by tests/Unit/Settings/ExamBoardNewCaseNotificationTest.php::testANewCaseNotifiesTheExamBoard (phpunit: ExemptionCase and FraudCase each declare an enabled notification rule that fires when the case is created, in the app's notification channel, in Dutch and English). The rule reaches the `compliance-officers` group, which is the exam board in the code; the scenario's `examboard` group does not exist, so the scenario's wording needs updating. Delivery to each member is OpenRegister's and is not driven here.
<!-- @e2e exclude covered by ExamBoardCaseRegisterTest::testExamBoardIsNotifiedOfANewCase (phpunit) -->

- **GIVEN** the `compliance-officers` NC group (the exam board) has one or more members
- **WHEN** a learner creates an `ExemptionCase` or a teacher creates a `FraudCase`
- **THEN** every member of `compliance-officers` receives a notification via the declared
  `x-openregister-notifications` rule

#### Scenario: Affected parties are notified of a decision
<!-- @e2e exclude covered by ExamBoardCaseRegisterTest::testAffectedPartiesAreNotifiedOfADecision (phpunit) -->

- **GIVEN** an `ExemptionCase` reaches `granted`/`rejected`, or a `FraudCase` reaches `decided`
- **WHEN** the transition completes
- **THEN** the requesting learner (exemption) or the accused learner and reporter (fraud case) receive a
  notification per the declared rule

### Requirement: FraudCase read access is restricted; hearing/decision internals are withheld by the server
`FraudCase.authorization.read` MUST restrict read access to `instructors`, `compliance-officers`, the accused
learner (`accusedLearnerUserId` match) and the reporter (`reporterId` match), fail-closed for anyone else.
Within that readable set, `hearingRecords`, `decisionRationale`, `sanctionType`, `sanctionDurationMonths` and
`sanctionScope` MUST carry a property `authorization` block that lets only the exam board
(`compliance-officers`) read and update them, so OpenRegister strips them from every response to anyone else,
including the accused and the reporter. `DashboardRoleService::resolveViews()` MUST add `exam-board` for exam
board members and admins, and `ExamCaseDossierView` MUST render the decision forms (start assessment, grant,
reject, schedule hearing, record hearing held, decide, dismiss) and the internals block for `exam-board` only.

#### Scenario: An uninvolved user cannot read a FraudCase at all
<!-- @e2e exclude covered by ExamCaseInternalsWithheldTest::testAnUninvolvedUserCannotReadTheCase (phpunit) -->

- **GIVEN** a user who is not `admin`, not an `instructors` or `compliance-officers` member, not the accused
  learner, and not the reporter
- **WHEN** that user requests the `FraudCase` object
- **THEN** the request is denied (fail-closed)

#### Scenario: The accused learner reads the case without its internals

<!-- @e2e exclude covered by ExamCaseInternalsWithheldTest::testTheAccusedReadsTheCaseWithoutItsInternals (phpunit) -->

- **GIVEN** the accused learner, who has object-level read access to their own `FraudCase`
- **WHEN** they read the object through the OpenRegister object API
- **THEN** the response carries the allegation, the verdict and the appeal deadline
- **AND** it carries no `hearingRecords`, `decisionRationale` or sanction fields

#### Scenario: The reporter reads the case without its internals

<!-- @e2e exclude covered by ExamCaseInternalsWithheldTest::testTheReporterReadsTheCaseWithoutItsInternals (phpunit) -->

- **GIVEN** the instructor who reported the case
- **WHEN** they read the object
- **THEN** the response carries no `hearingRecords`, `decisionRationale` or sanction fields

#### Scenario: Only the exam board gets the decision forms

<!-- @e2e exclude covered by tests/unit-js/examBoard.test.mjs 'the dossier gates its decision forms and internals on the exam board, not on isAdmin' (node unit test, npm run test:js-unit) -->

- **GIVEN** a user whose `dashboardRoles` initial state does not include `exam-board`
- **WHEN** they open `ExamCaseDossierView`
- **THEN** no decision form or decision button renders

### Requirement: Frontend is declarative with one shared custom detail view
The frontend MUST be declarative: `src/manifest.json` index/detail pages for `ExemptionCase` and `FraudCase`.
The only custom page is `ExamCaseDossierView` (`type: "custom"`, tab-switched between the two schemas),
needed because the read-vs-display split in the previous requirement is genuine conditional-rendering logic a
manifest detail page cannot express. No PHP CRUD controllers.

#### Scenario: Pages are manifest-declared with one shared dossier-view exception

<!-- @e2e tests/e2e/spec-coverage/manifest-declarative-surfaces.spec.ts ('exam-board: ExamCaseDossierView is the only custom page, shared by both case types') -->

- **GIVEN** the exam-board frontend is configured
- **WHEN** the app renders `ExemptionCase` and `FraudCase` screens
- **THEN** index/detail pages come from `src/manifest.json` and the only custom page is
  `ExamCaseDossierView`, with no PHP CRUD controllers

### Requirement: A student objects against a result, and the committee decides within its term

learniq MUST keep an `exam-objection` against one grade entry, with the moment it was submitted, the decision deadline from the exam regulation's term in working days, the examiner's response and the committee's decision with a rationale. A decision MUST NOT be saved without a rationale; a decision that changes the result MUST write the new result through the existing grade publish path and MUST leave the old one in the audit trail.

#### Scenario: Engels spreken

<!-- @e2e exclude the deadline is stamped server-side; covered by ExamObjectionDeadlineStampTest::testTheDeadlineIsTenWorkingDaysAfterSubmission (phpunit: filed Friday 25 September, decide by 9 October) and FirstTodayCardTest::testTheExamCommitteeCardsNameTheTermAndTheSittings (phpunit: the card names the day and that the examiner has responded) -->

- **GIVEN** a student of MT3A objected on Friday 25 September, and the term is ten working days
- **WHEN** the committee opens the objection
- **THEN** it reads "beslissen voor vrijdag 9 oktober" and shows the examiner's response

### Requirement: The committee establishes the results of a sitting

The results of an exam sitting MUST stay provisional until the exam committee establishes them; establishing MUST record who and when for all results of the sitting at once, and the committee's Today MUST count the results waiting per sitting.

#### Scenario: Fourteen results

<!-- @e2e exclude covered by tests/Unit/Service/Today/FirstTodayCardTest.php::testTheExamCommitteeCardsNameTheTermAndTheSittings (phpunit: 14 results from 3 sittings on the committee's Today card) -->

- **GIVEN** 14 results from 3 sittings are not established
- **WHEN** a committee member opens Today
- **THEN** "Resultaten vaststellen" reads "14 resultaten uit 3 afnames"

### Requirement: An assessor is linked to an exam sitting by a record

An external assessor's access to an exam MUST come from an `ExamAssessorAssignment` naming the sitting, the assessor, the candidate and the assessor's role. The portal MUST scope every exam list by that assignment, and a sitting without an assignment for the caller MUST resolve nothing — including its documents.

#### Scenario: His day lists only his own candidates
- GIVEN Ruud is assigned to three sittings today and another assessor to a fourth
- WHEN he opens his portal
- THEN he sees his three, each with its time, candidate, exam and room, and not the fourth
- @e2e tests/e2e/assessor-flows.spec.ts

#### Scenario: A sitting he is not assigned to grants nothing
- GIVEN a sitting with no assignment for Ruud
- WHEN he asks for it or for its documents by id
- THEN both are refused
- @e2e tests/e2e/assessor-flows.spec.ts

### Requirement: A practical exam assessment records who assessed and how sure the school is

A `PracticalExamAssessment` MUST record the assessor it came from and the assurance level of the session it was written in, the way a werkproces assessment does. The server MUST write both from the assertion; a value sent for either MUST be replaced.

#### Scenario: An invited assessor fills the form
- GIVEN Ruud signed in with the account the school gave him, so his session is `low`
- WHEN he submits his assessment of Daan
- THEN the row names him and records `assuranceLevel: basic`
- @e2e tests/e2e/assessor-flows.spec.ts

#### Scenario: The form loses nothing when the connection drops
- GIVEN Ruud has filled three of five criteria
- WHEN the connection drops and he returns
- THEN his draft is there, with the three criteria he scored
- @e2e exclude the portal keeps every step as an OpenRegister draft, declared server-side; covered by AssessorSitePagesTest::testEveryStepOfTheAssessmentIsKeptAsADraft (phpunit)

### Requirement: A practical exam result needs both assessors

A practical exam assessment MUST NOT reach the exam board until both the first and the second assessor have signed it, and each signature MUST record the assurance level it was made at.

#### Scenario: One signature is not enough
- GIVEN only the first assessor has signed
- WHEN the exam board asks for the results of the day
- THEN that assessment is not among them
- @e2e exclude asserted from the caller in the exam-board service's unit tests

#### Scenario: Both have signed

<!-- @e2e exclude covered by PracticalExamBoardResultsTest::testOnlyTheAssessmentBothAssessorsSignedReachesTheBoard (phpunit) -->

- GIVEN both assessors have signed the same assessment
- WHEN the exam board asks again
- THEN the result is there, with both signatures and the assurance level of each

### Requirement: A fraud case moves from report to a scheduled and held hearing

A `FraudCase` MUST start in `reported`. Staff MUST be able to schedule the hearing, which MUST be refused without a `hearingDate`, and then record that the hearing was held, moving the case to `heard` so it can be decided.

#### Scenario: A hearing is scheduled and held

<!-- @e2e exclude covered by FraudCaseHearingGuardTest::testAHearingIsScheduledAndThenHeld (phpunit) -->

- **GIVEN** a fraud case in `reported`
- **WHEN** an exam board member schedules the hearing for 14 March and later records that it was held
- **THEN** the case moves to `hearing-scheduled` with that `hearingDate`, and then to `heard`

#### Scenario: A hearing without a date

<!-- @e2e exclude covered by FraudCaseHearingGuardTest::testAHearingWithoutADateIsRefusedInWords (phpunit) -->

- **GIVEN** a fraud case in `reported`
- **WHEN** an exam board member schedules the hearing without a date
- **THEN** the transition is refused with a message that the hearing needs a date
