## MODIFIED Requirements

### Requirement: FraudCase read access is restricted; hearing/decision internals are withheld by the server
`FraudCase.authorization.read` MUST restrict read access to `instructors`, `compliance-officers`, the accused
learner (`accusedLearnerUserId` match) and the reporter (`reporterId` match), fail-closed for anyone else.
Within that readable set, `hearingRecords`, `decisionRationale`, `sanctionType`, `sanctionDurationMonths` and
`sanctionScope` MUST carry a property `authorization` block that lets only the exam board
(`compliance-officers`) read and update them, so OpenRegister strips them from every response to anyone else,
including the accused and the reporter. `DashboardRoleService::resolveViews()` MUST add `exam-board` for exam
board members and admins, and the `ExamCaseDecisions` section on the case detail pages MUST render the decision
forms (start assessment, grant, reject, schedule hearing, record hearing held, decide, dismiss) for `exam-board`
only. Withdrawing an exemption request stays open to staff as well.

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

<!-- @e2e exclude covered by tests/unit-js/examBoard.test.mjs 'the decision section gates its decision forms on the exam board, not on isAdmin' (node unit test, npm run test:js-unit) -->

- **GIVEN** a user whose `dashboardRoles` initial state does not include `exam-board`
- **WHEN** they open an exemption request or a fraud case
- **THEN** no decision form or decision button renders

#### Scenario: An unfounded verdict carries no sanction

<!-- @e2e exclude covered by tests/unit-js/examBoard.test.mjs 'an unfounded decision drops a sanction left in the form' (node unit test, npm run test:js-unit) -->

- **GIVEN** an exam board member who picked a sanction and then set the verdict to unfounded
- **WHEN** they decide the case
- **THEN** the `decide` transition carries the verdict and the rationale and no sanction fields

### Requirement: Frontend is declarative with one shared custom detail view
The frontend MUST be declarative: `src/manifest.json` index and detail pages for `ExemptionCase` and `FraudCase`.
Both case detail pages MUST be `type: "detail"` pages with the shared data and related widgets, and MUST mount
the registered `ExamCaseDecisions` body section for the decision forms. No exam-board page is `type: "custom"`.
No PHP CRUD controllers.

#### Scenario: Pages are manifest-declared and the case pages mount the decision section

<!-- @e2e tests/e2e/spec-coverage/manifest-declarative-surfaces.spec.ts ('exam-board: every page is declared, the case pages mount the decision section') -->

- **GIVEN** the exam-board frontend is configured
- **WHEN** the app renders `ExemptionCase` and `FraudCase` screens
- **THEN** every page under `/exam-board` comes from the manifest as an index or detail page
- **AND** `/exam-board/exemptions/:id` and `/exam-board/fraud-cases/:id` mount the `ExamCaseDecisions` section
- **AND** there are no PHP CRUD controllers

#### Scenario: A case that does not exist shows the shared not-found state

<!-- @e2e exclude the shared detail page renders its own not-found state for an unknown id; covered by the nextcloud-vue CnDetailPage tests -->

- **GIVEN** a case id that does not exist or that the reader may not see
- **WHEN** the reader opens `/exam-board/fraud-cases/<id>`
- **THEN** the shared not-found state renders
