# governance-four-eyes Specification

## Purpose
A change to data that has already been approved, such as a published grade in a locked report period, needs a second person's approval, and every correction leaves a trail an auditor can read.

## Requirements

### Requirement: Second approver for changes to approved data

The system MUST refuse a publish or republish of a grade entry in a locked report period unless an approved `DataCorrectionRequest` for that grade entry exists whose approver differs from its requester and from the person who publishes. The role override MUST no longer be sufficient on its own.

#### Scenario: A principal cannot override alone

<!-- @e2e exclude covered by ReportPeriodLockGuardTest::testAPrincipalCannotOverrideAlone (phpunit: the guard denies a republish in a locked period without an approved request and the message says a second approver is required) -->

- **GIVEN** a locked report period and a principal who tries to republish a grade entry
- **WHEN** the republish is attempted without a correction request
- **THEN** the transition is denied and the message says a second approver is required

#### Scenario: A second person approves a correction

<!-- @e2e exclude covered by DataCorrectionDecisionGuardTest::testASecondPersonApproves, ReportPeriodLockGuardTest::testASecondPersonsApprovalLetsTheRequesterRepublish and DataCorrectionRequestStampTest::testARequestNamesTheRequesterAndTheValueBefore (phpunit: the second person's approval is allowed, the requester may then republish, and the request records both users) -->

- **GIVEN** a correction request from teacher A for a grade entry
- **WHEN** principal B approves it and teacher A republishes
- **THEN** the republish succeeds and the entry records both users

#### Scenario: The requester cannot approve

<!-- @e2e exclude covered by DataCorrectionDecisionGuardTest::testTheRequesterCannotApprove (phpunit: the guard denies the requester's own approval) -->

- **GIVEN** a correction request by teacher A
- **WHEN** teacher A approves it
- **THEN** the approval is denied

### Requirement: Audit of corrections

Every applied correction MUST keep the requester, the approver, the reason and the before and after values in the object's audit trail.

#### Scenario: An auditor reads the trail

<!-- @e2e exclude covered in part by DataCorrectionRequestTrailTest::testARequestCarriesRequesterApproverReasonAndBothValues and ::testAnAppliedRequestIsNeverHardDeleted, DataCorrectionRequestStampTest::testARequestNamesTheRequesterAndTheValueBefore and CorrectionAppliedHandlerTest::testARepublishOnAnApprovalAppliesIt (phpunit): a request requires its reason and new value, is stamped with the requester and the value before, the approval stamps the approver, applying keeps the approver, and a request is never hard-deleted; the history view an auditor opens is OpenRegister's audit trail and is not run here -->

- **GIVEN** an applied correction
- **WHEN** an auditor opens the grade entry history
- **THEN** the entry shows requester, approver, reason and the changed value
